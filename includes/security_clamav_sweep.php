<?php

/*
 * ClamAV status sweep (called by cron/cron.php after the RMM housekeeping). RivetCore queues scheduled SCANS (clamav_schedule) but never a status read, so a computer
 * that nobody pressed "Check now" for stayed "Not checked yet" for ever. While the Security module and its ClamAV switch are on, this asks every enrolled computer
 * for its ClamAV status (a signed clamav_status job the agent answers at its next check-in): computers never checked first, then those whose last report is older
 * than $staleHours. At most $limit per pass; a computer with a status job already waiting is skipped by Core, so a pass is cheap and repeatable.
 */

require_once __DIR__ . '/rmm_bootstrap.php';

/** @return int the number of status jobs queued */
function rivetSecClamavSweep(\mysqli $mysqli, int $limit = 100, int $staleHours = 24): int
{
    if (!rivetRmmFeatureOn('security_config', $mysqli) || !rivetRmmFeatureOn('clamav', $mysqli)) {
        return 0;
    }
    $cut = gmdate('Y-m-d H:i:s', time() - $staleHours * 3600);
    $r = mysqli_query($mysqli, "SELECT d.device_id FROM endpoint_agent_devices d
        LEFT JOIN security_device_state s ON s.device_id = d.device_id AND s.client_id = d.client_id AND s.provider = 'clamav'
        WHERE d.revoked_at IS NULL AND d.retired_at IS NULL AND d.client_id > 0 AND (s.device_id IS NULL OR s.last_seen IS NULL OR s.last_seen < '" . mysqli_real_escape_string($mysqli, $cut) . "')
        ORDER BY s.last_seen IS NULL DESC, s.last_seen, d.device_id LIMIT " . max(1, min(500, $limit)));
    $ids = [];
    while ($r && ($row = mysqli_fetch_row($r))) {
        $ids[] = (int) $row[0];
    }
    // Core's status request has no system path (only scans do: requestScheduledScan), so the jobs are queued as the oldest administrator, source "schedule".
    $a = mysqli_query($mysqli, 'SELECT u.user_id FROM users u JOIN user_roles r ON r.role_id = u.user_role_id WHERE r.role_is_admin = 1 AND u.user_archived_at IS NULL AND u.user_status = 1 ORDER BY u.user_id LIMIT 1');
    $actor = $a ? (int) (mysqli_fetch_row($a)[0] ?? 0) : 0;
    if ($actor < 1 || $ids === []) {
        return 0;
    }
    $queued = 0;
    $module = rivetRmmModule($mysqli);
    foreach ($ids as $id) {
        try {
            $dev = $module->devices()->find($id);
            if ($dev === null) {
                continue;
            }
            $res = $module->clamAv()->requestStatus($dev, $actor, 'schedule');
            if (!empty($res['ok']) && !isset($res['skipped'])) {
                ++$queued;
            }
        } catch (\Throwable $e) {
            error_log('ClamAV status sweep: ' . get_class($e) . ' for device ' . $id);
        }
    }

    return $queued;
}
