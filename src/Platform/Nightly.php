<?php

declare(strict_types=1);

namespace RivetMSP\Platform;

use RivetMSP\Assets\StaleAssets;
use RivetMSP\Audit\AuditChain;
use RivetMSP\Audit\AuditSink;
use RivetMSP\Links\EntityTypes;
use RivetMSP\Recovery\RecoveryAlerts;

/**
 * Work the main cron does for the platform features, safe to call on every tick:
 *   every tick  - seal any audit rows that no writer sealed (AuditChain), copy them to the sink;
 *   once a day  - verify the audit hash chain (alert on a break), send document review reminders, auto-retire stale RMM assets (when
 *                 switched on), remove entity links whose record no longer exists.
 * Each task is separate: one failing never stops the others.
 */
final class Nightly
{
    /** @return array<string,mixed> what happened (for the cron log line) */
    public static function run(\mysqli $db, string $appRoot, bool $force = false): array
    {
        $out = [];
        try {
            $chain = new AuditChain($db);
            $switchOn = PlatformSettings::bool($db, 'audit_chain_seal_enabled');
            // R5: while the anchor is missing (after restore.sh, a host move, or an upgrade before the one-time step) the switch is the only thing that decides, so a
            // database writer could still switch the off-database copy off silently: with a key and audit rows on record it is reported and the sink copy keeps running
            $inUse = $chain->inUse();
            if (!$switchOn && $inUse) {
                // R4: the switch is an unsigned database row: with a signed anchor in place it no longer stops sealing, and switching it off is reported
                RecoveryAlerts::raise($db, 'audit_chain.seal_switch_off', 'Audit trail sealing was switched off in the database',
                    'The setting audit_chain_seal_enabled is off although the audit chain is in use (a signed anchor file exists, or this install has a key and audit entries). The audit copy keeps running. Somebody with database access changed it: check who can write to the database.',
                    'audit.chain_late_seal', ['cause' => 'seal_switch_off'], '/admin/audit_trail.php');
            } elseif ($switchOn) {
                RecoveryAlerts::clear($db, 'audit_chain.seal_switch_off');
            }
            if ($switchOn || $inUse) {
                // R7: never seal without the chain lock (an administrator's Re-anchor holds it for a long backlog; sealing next to it forks the chain for good): skip this tick
                $locked = $chain->lock(5);
                if (!$locked) {
                    $out['sealed'] = 0;
                    $out['seal_skipped'] = 'The audit chain is locked by another writer (a Re-anchor or a busy request); the next run seals.';
                } else {
                    try {
                        $sealed = $chain->sealForSink(5000);
                    } finally {
                        $chain->unlock();
                    }
                    AuditSink::write($db, $sealed, $appRoot);
                    $out['sealed'] = $chain->lastSealedCount();
                }
                if ($chain->sealBlockedReason() !== null) {
                    $out['seal_blocked'] = $chain->sealBlockedReason();   // M4-6: no signed anchor file, nothing was sealed
                }
            }
        } catch (\Throwable $e) {
            $out['sealed'] = 'error: ' . $e->getMessage();
        }

        $today = gmdate('Y-m-d');
        if (!$force && PlatformSettings::get($db, 'nightly_last_run', '') === $today) {
            return $out;
        }
        PlatformSettings::set($db, 'nightly_last_run', $today);

        foreach (['sealed_keys' => 'checkSealedKeys', 'audit_chain' => 'verifyAuditChain', 'document_reviews' => 'documentReviews', 'stale_assets' => 'staleAssets', 'orphan_links' => 'orphanLinks'] as $key => $method) {
            try {
                $out[$key] = self::$method($db);
            } catch (\Throwable $e) {
                $out[$key] = 'error: ' . $e->getMessage();
                if (function_exists('logApp')) {
                    logApp('Cron', 'error', "Platform task $key failed: " . $e->getMessage());
                }
            }
        }

        return $out;
    }

    /** Stored secrets that name a key the key file no longer holds cannot be opened: say so while an older copy of the file may still exist. @return array<string,int> */
    public static function checkSealedKeys(\mysqli $db): array
    {
        $missing = (new \RivetMSP\Crypto\RewrapService($db))->missingKeys();
        $state = \RivetMSP\Crypto\KeyStore::load();
        // A key file that cannot be read (or is not there) is not a removed key: nothing in it or in the database is to be repaired.
        if ($state->source === 'file-error' || ($state->source !== 'file' && $missing !== [])) {
            RecoveryAlerts::raise($db, 'crypto.key_file', 'The key file cannot be used',
                ($state->error ?? 'The key file ' . (string) $state->path . ' is not there.') . ' The web server must be able to read it: owner root, group of the web server, mode 0640, '
                . 'in a folder it can enter. Put the file or its permissions back; do not repair or retire keys for this.', 'crypto.key_missing', ['path' => (string) $state->path], '/admin/settings_security.php');

            return $missing;
        }
        RecoveryAlerts::clear($db, 'crypto.key_file');
        if ($missing === []) {
            RecoveryAlerts::clear($db, 'crypto.key_missing');

            return [];
        }
        RecoveryAlerts::raise($db, 'crypto.key_missing', 'Stored secrets cannot be opened: a key is missing',
            array_sum($missing) . ' stored value(s) are sealed with a key that is not in the key file (' . implode(', ', array_keys($missing)) . '). The repair comes with the key tool (next update). Keep every '
            . 'keys.json.bak file until then, and don\'t change keys. See docs/KEY_MANAGEMENT.md, "Repairing a removed key".', 'crypto.key_missing', ['kids' => array_keys($missing), 'values' => array_sum($missing)], '/admin/settings_security.php');

        return $missing;
    }

    /** @return array<string,mixed> */
    public static function verifyAuditChain(\mysqli $db, bool $manual = false): array
    {
        $chain = new AuditChain($db);
        $res = $chain->verify();
        $chain->record($res);
        if ($res['status'] === 'broken' && ($res['cause'] ?? '') === 'anchor_missing') {
            // M3-16: an install upgraded from 26.10.12 has no anchor file yet. Say what to do instead of crying tampering (which trains admins to press Re-anchor).
            $what = 'The audit trail has no anchor file. Right after an update from 26.10.54 or older this is expected once: set it up under Administration > Audit trail. At any other time it means the file was removed; look into it before you set it up again.';
            // A database restore leaves setup's own anchor behind: keep the check's explanation, which says to use Re-anchor.
            $detail = str_contains($res['reason'], 'restored from a backup') ? "\n\n" . $res['reason'] : '';
            RecoveryAlerts::raise($db, 'audit_chain.broken', 'The audit trail has no anchor file. Expected once after an update from 26.10.54 or older: set it up under Administration > Audit trail. Otherwise look into it first.', $what . $detail, 'audit.chain_broken', ['status' => 'broken', 'cause' => 'anchor_missing'], '/admin/audit_trail.php');
        } elseif ($res['status'] === 'broken') {
            RecoveryAlerts::raise($db, 'audit_chain.broken', 'Audit trail tampering suspected', $res['reason'] . ' Review Administration > Audit trail and restore from a backup if the change was not yours.',
                'audit.chain_broken', ['status' => 'broken', 'audit_id' => $res['broken_at']], '/admin/audit_trail.php');
        } elseif ($res['status'] === 'unsealed_below_head') {
            // R5 MONEY-9: sealed rows verify, but unsealed rows sit below the head (forged or gap rows seal() never reaches)
            // R6: the dedupe row lives in the database the forger controls (a planted recovery_alerts row with a near-future send time would keep a fixed key silent), so the
            // key carries a random part (one alert per nightly run while the condition lasts) and the detection is also written to error_log, the off-database copy
            error_log('AUDIT CHAIN: unsealed entries below the chain head: ' . (string) $res['reason']);
            // R7: a manual 'Verify now' only records and logs: every click used to create a new alert row, e-mail and audit.chain_broken event (it pages on-call)
            if (!$manual) {
                RecoveryAlerts::raise($db, 'audit_chain.unsealed_below_head.' . bin2hex(random_bytes(4)), 'Audit entries the chain does not cover', (string) $res['reason'], 'audit.chain_broken', ['status' => 'unsealed_below_head'], '/admin/audit_trail.php');
            }
            RecoveryAlerts::clear($db, 'audit_chain.broken');
            RecoveryAlerts::clear($db, 'audit_chain.key');
        } elseif (in_array($res['status'], ['key_changed', 'key_unavailable'], true)) {
            RecoveryAlerts::raise($db, 'audit_chain.key', 'Audit trail chain cannot be verified', $res['reason'], 'audit.chain_broken', ['status' => $res['status']], '/admin/audit_trail.php');
        } else {
            RecoveryAlerts::clear($db, 'audit_chain.broken');
            RecoveryAlerts::clear($db, 'audit_chain.key');
        }
        if ($res['status'] !== 'unsealed_below_head') {
            @mysqli_query($db, "DELETE FROM recovery_alerts WHERE alert_key LIKE 'audit\\_chain.unsealed\\_below\\_head%'");   // the fixed key of earlier releases and every random-suffix one
        }
        // R4: its own event (audit.chain_warning): audit.chain_broken is the tamper event that webhooks and rules page on-call for
        // R3: an oldest entry that retention does not explain was only visible on the audit page; raise it once (cleared when the warning goes away)
        if (($res['warning'] ?? '') === 'unexplained_cut') {
            RecoveryAlerts::raise($db, 'audit_chain.unexplained_cut', 'Oldest audit entries are missing', (string) ($res['warning_text'] ?? ''), 'audit.chain_warning', ['status' => 'warning', 'cause' => 'unexplained_cut'], '/admin/audit_trail.php');
        } else {
            RecoveryAlerts::clear($db, 'audit_chain.unexplained_cut');
        }

        return ['status' => $res['status'], 'checked' => $res['checked'], 'broken_at' => $res['broken_at']];
    }

    /**
     * A document whose review date has arrived: one in-app notification (and an event for webhooks / rules), once per date.
     * Changing the date re-arms it (the edit handler clears document_review_reminded_at).
     */
    public static function documentReviews(\mysqli $db): int
    {
        if (!PlatformSettings::bool($db, 'doc_review_reminders')) {
            return 0;
        }
        $n = 0;
        $res = $db->query("SELECT d.document_id, d.document_name, d.document_client_id, d.document_review_at, c.client_name
            FROM documents d LEFT JOIN clients c ON c.client_id = d.document_client_id
            WHERE d.document_archived_at IS NULL AND d.document_review_at IS NOT NULL AND d.document_review_at <= CURDATE()
              AND (d.document_review_reminded_at IS NULL OR d.document_review_reminded_at < d.document_review_at)
            ORDER BY d.document_review_at LIMIT 200");
        $rows = [];
        while ($res && ($r = $res->fetch_assoc())) {
            $rows[] = $r;
        }
        foreach ($rows as $r) {
            $id = (int) $r['document_id'];
            $db->query("UPDATE documents SET document_review_reminded_at = CURDATE(), document_updated_at = document_updated_at WHERE document_id = $id");
            if ($db->affected_rows < 1) {
                continue;
            }
            $client = (int) $r['document_client_id'];
            $what = "Document \"{$r['document_name']}\"" . ($r['client_name'] ? " for {$r['client_name']}" : '') . " is due for review (review date {$r['document_review_at']})";
            if (function_exists('appNotify')) {
                appNotify('Document Review Due', $what, "/agent/document_details.php?client_id=$client&document_id=$id", $client, $id);
            }
            if (function_exists('rivetEmitEvent')) {
                try {
                    rivetEmitEvent('document.review_due', ['document_id' => $id, 'document_name' => $r['document_name'], 'client_id' => $client, 'review_at' => $r['document_review_at']]);
                } catch (\Throwable $e) {
                    // a reminder is not lost to a webhook problem
                }
            }
            $n++;
        }

        return $n;
    }

    /** @return array<string,mixed> */
    public static function staleAssets(\mysqli $db): array
    {
        return (new StaleAssets($db))->run();
    }

    /** Links whose record was deleted (archived records keep their links). */
    public static function orphanLinks(\mysqli $db): int
    {
        $removed = 0;
        foreach (EntityTypes::all() as $type => $spec) {
            foreach (['src', 'dst'] as $end) {
                $db->query("DELETE l FROM entity_links l LEFT JOIN {$spec['table']} t ON t.{$spec['pk']} = l.{$end}_id WHERE l.{$end}_type = '$type' AND t.{$spec['pk']} IS NULL");
                $removed += max(0, $db->affected_rows);
            }
        }

        return $removed;
    }
}
