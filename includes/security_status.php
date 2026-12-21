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
