<?php

/**
 * "Sync now" for a Wazuh connection (the company-wide one, or one client's own): the health check, agent matching and findings import that RivetCore's
 * SecurityScheduler runs from cron (health every 5 minutes, Wazuh every 15), done right away and answered in numbers. Scoping is Core's: a client with its
 * own connection is never served by the company-wide one. No new table: the health answer goes to security_provider_health and the time of a Sync now to
 * security_job_run.
 */

use RivetCore\Security\FindingStatus;
use RivetCore\Security\HealthStatus;
use RivetCore\Security\ProviderHealth;
use RivetCore\Security\SecurityProviderHealthStore;
use RivetCore\Security\SecuritySystemActor;
use RivetCore\Security\Wazuh\WazuhException;

/** The clients a connection serves: the one client, or (0 = company-wide) every client with a computer and no connection of its own. */
function rivetSecWazuhScopeClients(\mysqli $mysqli, int $clientId): array
{
    if ($clientId > 0) {
        return [$clientId];
    }

    return rivetRmmModule($mysqli)->wazuhManagement(true)?->globalScope()?->servedClients() ?? [];
}

/** Stores a health answer for every client the connection serves, so "Last check" is true. Best effort. */
function rivetSecRecordHealth(\mysqli $mysqli, int $clientId, string $status, string $message): void
{
    try {
        $m = rivetRmmModule($mysqli);
        $store = new SecurityProviderHealthStore($m->sql());
        $health = new ProviderHealth(HealthStatus::tryFrom($status) ?? HealthStatus::Unknown, mb_substr($message, 0, 300), new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
        foreach (rivetSecWazuhScopeClients($mysqli, $clientId) as $c) {
            $store->record((int) $c, 'wazuh', $health);
        }
    } catch (\Throwable $e) {
        error_log('Wazuh health record failed: ' . get_class($e));
    }
}

/**
 * Runs the sync for one connection as the signed-in user (Core requires security.manage on every client it touches).
 *
 * @return array{ok:bool,error:string,agents:int,matched:int,findings:?int,why_no_findings:string}  findings null = none were read, see why_no_findings
 */
function rivetSecWazuhSyncNow(\mysqli $mysqli, int $userId, int $clientId): array
{
    $out = ['ok' => false, 'error' => '', 'agents' => 0, 'matched' => 0, 'findings' => null, 'why_no_findings' => 'Findings were not read: the Indexer is not set up or did not answer.'];
    try {
        $m = rivetRmmModule($mysqli);
        $mgmt = $m->wazuhManagement(true);
        $provider = $m->wazuhProvider();
        if ($mgmt === null || $provider === null) {
            $out['error'] = 'Wazuh cannot be used yet: this install has no encryption key file.';

            return $out;
        }
        $clients = rivetSecWazuhScopeClients($mysqli, $clientId);
        if ($clients === []) {
            $out['error'] = 'Nothing to sync yet: no client with an enrolled computer uses this connection.';

            return $out;
        }
        $health = $provider->health((int) $clients[0]);
        rivetSecRecordHealth($mysqli, $clientId, $health->status->value, $health->message);
        // Like the schedule: agents are matched whenever the manager answers; findings are read only from a healthy one.
        $results = $clientId > 0 ? [$mgmt->syncAgents($userId, $clientId)] : $mgmt->syncGlobalAgents($userId);
        $seen = $matched = [];
        foreach ($results as $r) {
            foreach (array_merge(array_keys($r->linked), $r->alreadyLinked) as $id) {
                $seen[(string) $id] = $matched[(string) $id] = true;
            }
            foreach (array_merge(array_keys($r->ambiguous), array_keys($r->unmatched)) as $id) {
                $seen[(string) $id] = true;
            }
        }
        $out['agents'] = count($seen);
        $out['matched'] = count($matched);
        // Findings, the way WazuhScheduledSync imports them: record what the Indexer reports, resolve what it no longer does, and resolve nothing if it could not be read.
        $store = $m->securityFindings();
        if ($health->status !== HealthStatus::Ok) {
            $out['why_no_findings'] = 'Findings were not read: ' . ($health->message !== '' ? $health->message : 'the manager is ' . $health->status->value . '.');
            $clients = [];
        }
        foreach ($clients as $c) {
            $events = $provider->queryEvents((int) $c, new \DateTimeImmutable('-1 hour', new \DateTimeZone('UTC')));
            if ($events === null) {
                continue;
            }
            $out['findings'] ??= 0;
            $reported = [];
            foreach ($events as $finding) {
                $store->record($finding);
                $reported[$finding->externalId] = true;
                ++$out['findings'];
            }
            foreach ($m->sql()->all("SELECT id, external_id FROM security_finding WHERE client_id = ? AND provider = 'wazuh' AND status IN ('open','acknowledged') LIMIT 5000", [(int) $c]) as $f) {
                if (!isset($reported[(string) $f['external_id']])) {
                    $store->setStatus(SecuritySystemActor::instance(), (int) $c, (int) $f['id'], FindingStatus::Resolved);
                }
            }
        }
        $name = 'wazuh_sync_now_' . $clientId;
        $m->sql()->run('INSERT INTO security_job_run (name, last_run_at) VALUES (?, ?) ON DUPLICATE KEY UPDATE last_run_at = VALUES(last_run_at)', [$name, $m->sql()->utcNow()]);
        $out['ok'] = true;
    } catch (\Throwable $e) {
        error_log('Wazuh sync now failed: ' . get_class($e));
        // Core's Wazuh exceptions carry a sentence meant for people (never a credential); anything else is a plain failure.
        $out['error'] = $e instanceof WazuhException ? $e->getMessage() : 'The sync did not finish. See the server log.';
    }

    return $out;
}

/** When this connection was last synced: by the schedule (every connection at once) or by Sync now. UTC 'Y-m-d H:i:s', or null. */
function rivetSecWazuhLastSync(\mysqli $mysqli, int $clientId): ?string
{
    // A scheduled pass from before this connection existed did not sync it.
    $r = @mysqli_query($mysqli, "SELECT MAX(j.last_run_at) FROM security_job_run j JOIN security_integration i ON i.provider = 'wazuh' AND i.client_id = " . $clientId
        . " AND j.last_run_at >= i.created_at WHERE j.name IN ('wazuh_sync', 'wazuh_sync_now_" . $clientId . "')");
    $v = $r ? (mysqli_fetch_row($r)[0] ?? null) : null;

    return is_string($v) && $v !== '' ? $v : null;
}

/** Computers linked to a Wazuh agent among the clients the connection serves. */
function rivetSecWazuhMatched(\mysqli $mysqli, int $clientId): int
{
    try {
        $ids = array_map('intval', rivetSecWazuhScopeClients($mysqli, $clientId));
    } catch (\Throwable) {
        return 0;
    }
    $r = $ids === [] ? null : @mysqli_query($mysqli, 'SELECT COUNT(*) FROM security_wazuh_link WHERE client_id IN (' . implode(',', $ids) . ')');

    return $r ? (int) mysqli_fetch_row($r)[0] : 0;
}
