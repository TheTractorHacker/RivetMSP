<?php

/**
 * One answer to "what state is Wazuh in?" for every Security page, so they cannot disagree: not configured, switched off, configured but never synced,
 * connected, or down with the reason. Scoping is Core's: a client's own connection wins over the company-wide one.
 */

/**
 * @param int $clientId a client, or 0 for the company-wide connection itself
 * @return array{state:string,label:string,kind:string,reason:string,checked_at:?string} state: none|off|never|ok|warn|down
 */
function rivetSecWazuhStatus(\mysqli $mysqli, int $clientId): array
{
    $is = static fn (string $state, string $label, string $kind, string $reason = '', ?string $at = null): array => ['state' => $state, 'label' => $label, 'kind' => $kind, 'reason' => $reason, 'checked_at' => $at];
    $one = static function (string $sql) use ($mysqli): ?array {
        $r = @mysqli_query($mysqli, $sql);
        $row = $r ? mysqli_fetch_assoc($r) : null;

        return is_array($row) ? $row : null;
    };
    $conn = $one("SELECT client_id, enabled, created_at FROM security_integration WHERE provider = 'wazuh' AND client_id IN (0, " . $clientId . ') ORDER BY client_id = ' . $clientId . ' DESC LIMIT 1');
    if ($conn === null) {
        return $is('none', 'Not configured', 'off', 'No Wazuh connection is set up.');
    }
    if (empty($conn['enabled'])) {
        return $is('off', 'Switched off', 'warn', 'The connection is saved but switched off.');
    }
    // The company-wide answer comes from the clients it serves, never from a client that has its own manager.
    $where = $clientId > 0 ? 'client_id = ' . $clientId : "client_id NOT IN (SELECT client_id FROM security_integration WHERE provider = 'wazuh' AND client_id > 0)";
    $h = $one("SELECT status, message, checked_at FROM security_provider_health WHERE provider = 'wazuh' AND " . $where . ' ORDER BY checked_at DESC LIMIT 1');
    $msg = trim((string) ($h['message'] ?? ''));
    $at = $h['checked_at'] ?? null;
    if ($h !== null && !in_array($h['status'], ['ok', 'degraded'], true)) {
        return $is('down', 'Down', 'crit', $msg !== '' ? $msg : 'The manager did not answer.', $at);
    }
    $synced = $one("SELECT last_run_at FROM security_job_run WHERE name = 'wazuh_sync' AND last_run_at >= '" . mysqli_real_escape_string($mysqli, (string) $conn['created_at']) . "'");
    if ($h === null || $synced === null) {
        return $is('never', 'Configured, never synced', 'off', 'The connection is saved; the scheduled sync has not run for it yet.', $at);
    }

    return $h['status'] === 'ok' ? $is('ok', 'Connected', 'ok', '', $at) : $is('warn', 'Connected, with a warning', 'warn', $msg, $at);
}

/**
 * Why the scheduled Security work is not running, one sentence per cause; empty when nothing stops it.
 *
 * @return list<string>
 */
function rivetSecSchedulerBlockers(\mysqli $mysqli): array
{
    $out = [];
    $r = @mysqli_query($mysqli, 'SELECT s.config_core_rmm_enabled AS module, s.config_enable_cron AS cron, a.enabled AS agent FROM settings s LEFT JOIN endpoint_agent_settings a ON a.id = 1 WHERE s.company_id = 1');
    $row = $r ? mysqli_fetch_assoc($r) : null;
    if (!is_array($row)) {
        return $out;
    }
    if (empty($row['module']) || empty($row['agent'])) {
        $out[] = 'The endpoint agent is switched off.';
    }
    foreach (['security_config' => 'Security', 'security_providers' => 'Provider connections and findings', 'wazuh' => 'Wazuh'] as $switch => $label) {
        if (!rivetRmmFeatureOn($switch, $mysqli)) {
            $out[] = 'The "' . $label . '" switch is off.';
        }
    }
    if (empty($row['cron'])) {
        $out[] = 'Cron is switched off (Administration > Settings).';
    } elseif ($out === []) {
        // Everything is on: has the job actually run lately? A connection gets 20 minutes before this is said.
        $q = @mysqli_query($mysqli, "SELECT (SELECT MAX(last_run_at) FROM security_job_run WHERE name IN ('health', 'wazuh_sync')) >= UTC_TIMESTAMP() - INTERVAL 1 HOUR AS ran,
            EXISTS (SELECT 1 FROM security_integration WHERE enabled = 1 AND created_at < UTC_TIMESTAMP() - INTERVAL 20 MINUTE) AS due");
        $x = $q ? mysqli_fetch_assoc($q) : null;
        if (is_array($x) && !empty($x['due']) && empty($x['ran'])) {
            $out[] = 'The scheduled tasks have not run in the last hour. Check that the server runs cron/cron.php.';
        }
    }

    return $out;
}

/** The status with its reason, and what stops the schedule; $actionsHtml is the link or button that fixes it. */
function rivetSecWazuhStatusBox(\mysqli $mysqli, int $clientId, string $actionsHtml = ''): string
{
    $s = rivetSecWazuhStatus($mysqli, $clientId);
    if ($s['state'] === 'none') {
        return '';   // the page's own "not connected" empty state says it
    }
    $o = '<div class="card mb-3 rmmx-wazuh-status" data-wazuh-state="' . $s['state'] . '"><div class="card-body d-flex flex-wrap align-items-center" style="gap:.75rem"><div class="me-auto">'
        . '<div class="d-flex flex-wrap align-items-center" style="gap:.5rem"><strong>Wazuh</strong> ' . rivetRmmUiPill($s['kind'], $s['label']) . ($s['checked_at'] !== null ? '<span class="small text-muted">checked ' . rmmxWhen($s['checked_at'] . ' UTC') . '</span>' : '') . '</div>'
        . ($s['reason'] !== '' ? '<div class="small mt-1">' . rmmH($s['reason']) . '</div>' : '') . '</div>' . $actionsHtml . '</div></div>';
    $why = rivetSecSchedulerBlockers($mysqli);
    if ($why !== []) {
        $o .= '<div class="alert alert-warning" role="status"><strong>Scheduled checks and syncs are not running.</strong><ul class="mb-0">' . implode('', array_map(static fn (string $w): string => '<li>' . rmmH($w) . '</li>', $why)) . '</ul></div>';
    }

    return $o;
}

/**
 * Which of five groups a computer is in for ClamAV; each computer is in exactly one: healthy, problem (installed, but not ok or its signatures are out of date),
 * missing (it answered: not installed), unchecked (its agent can answer, it never has) or update (its agent cannot report ClamAV).
 */
function rivetSecClamavBucket(bool $reported, ?string $version, ?string $health, bool $agentCanReport, bool $stale = false): string
{
    if ($reported && $version !== null && $version !== '') {
        return $health === 'ok' && !$stale ? 'healthy' : 'problem';
    }
    if ($reported) {
        return 'missing';
    }

    return $agentCanReport ? 'unchecked' : 'update';
}

/**
 * The computers of the given clients with their ClamAV state and group, the installed ones first. The one source of every ClamAV number on these pages.
 *
 * @param list<int> $clientIds only clients the person may see
 * @return list<array<string,mixed>>
 */
function rivetSecClamavComputers(\mysqli $mysqli, array $clientIds): array
{
    $ids = implode(',', array_map('intval', $clientIds));
    if ($ids === '') {
        return [];
    }
    $r = mysqli_query($mysqli, "SELECT d.device_id, d.hostname, d.os, d.asset_id, s.device_id IS NOT NULL AS reported, s.installed_version, s.service_health, s.last_seen,
            TIMESTAMPDIFF(SECOND, s.signatures_updated_at, UTC_TIMESTAMP()) AS sig_age,
            EXISTS (SELECT 1 FROM rmm_device_state c WHERE c.device_id = d.device_id AND c.capabilities_json LIKE '%\"clamav:status\"%') AS can_report,
            EXISTS (SELECT 1 FROM rmm_device_state c WHERE c.device_id = d.device_id AND c.capabilities_json LIKE '%\"clamav:scan\"%') AS can_scan
        FROM endpoint_agent_devices d LEFT JOIN security_device_state s ON s.device_id = d.device_id AND s.client_id = d.client_id AND s.provider = 'clamav'
        WHERE d.client_id IN ($ids) AND d.revoked_at IS NULL AND d.retired_at IS NULL AND d.link_state <> 'panel'
        ORDER BY (s.installed_version IS NULL OR s.installed_version = ''), d.hostname, d.device_id");
    $out = [];
    while ($r && ($x = mysqli_fetch_assoc($r))) {
        $age = $x['sig_age'] === null ? null : max(0, (int) $x['sig_age']);
        $out[] = ['device_id' => (int) $x['device_id'], 'hostname' => (string) $x['hostname'], 'os' => (string) $x['os'], 'asset_id' => (int) $x['asset_id'],
            'reported' => (bool) $x['reported'], 'version' => $x['installed_version'] === '' ? null : $x['installed_version'], 'health' => (string) ($x['service_health'] ?? 'unknown'), 'sig_age' => $age,
            'last_seen' => !empty($x['last_seen']) ? $x['last_seen'] . ' UTC' : '',
            'can_status' => (bool) $x['can_report'], 'can_scan' => (bool) $x['can_scan'],
            'bucket' => rivetSecClamavBucket((bool) $x['reported'], $x['installed_version'], $x['service_health'], (bool) $x['can_report'], $age !== null && $age > 259200)];
    }

    return $out;
}

/**
 * @param list<array<string,mixed>> $computers from rivetSecClamavComputers()
 * @return array{total:int,installed:int,healthy:int,problem:int,missing:int,unchecked:int,update:int}
 */
function rivetSecClamavCounts(array $computers): array
{
    $out = ['total' => count($computers), 'installed' => 0, 'healthy' => 0, 'problem' => 0, 'missing' => 0, 'unchecked' => 0, 'update' => 0];
    foreach ($computers as $c) {
        ++$out[$c['bucket']];
    }
    $out['installed'] = $out['healthy'] + $out['problem'];

    return $out;
}

/** The headline and the groups, as one line of text. */
function rivetSecClamavLine(array $b): string
{
    if ($b['total'] === 0) {
        return '';
    }
    $parts = [];
    foreach (['healthy' => 'healthy', 'problem' => 'installed with a problem', 'missing' => 'not installed', 'unchecked' => 'never checked', 'update' => 'need an agent update'] as $k => $label) {
        if ($b[$k] > 0) {
            $parts[] = $b[$k] . ' ' . ($k === 'update' && $b[$k] === 1 ? 'needs an agent update' : $label);
        }
    }

    return '<p class="mb-3 rmmx-clamav-line"><strong>ClamAV is installed on ' . $b['installed'] . ' of ' . $b['total'] . ' computers.</strong> <span class="text-muted">' . rmmH(implode(' · ', $parts)) . '</span></p>';
}

/**
 * Computers some security tool actually covers. A ClamAV row that says "not installed" covers nothing.
 *
 * @param list<int> $clientIds
 */
function rivetSecCoveredComputers(\mysqli $mysqli, array $clientIds): int
{
    $ids = implode(',', array_map('intval', $clientIds));
    if ($ids === '') {
        return 0;
    }
    $r = mysqli_query($mysqli, "SELECT COUNT(DISTINCT s.device_id) FROM security_device_state s JOIN endpoint_agent_devices d ON d.device_id = s.device_id AND d.client_id = s.client_id
        WHERE s.client_id IN ($ids) AND d.revoked_at IS NULL AND d.retired_at IS NULL AND d.link_state <> 'panel' AND NOT (s.provider = 'clamav' AND COALESCE(s.installed_version, '') = '')");

    return $r ? (int) mysqli_fetch_row($r)[0] : 0;
}
