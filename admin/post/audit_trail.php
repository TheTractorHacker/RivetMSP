<?php
defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

/*
 * Administration > Audit trail: verify the hash chain now, and the optional copy of every entry to a JSON-lines file / syslog.
 * See src/Audit/AuditChain.php and src/Audit/AuditSink.php.
 */

if (isset($_POST['verify_audit_chain'])) {
    validateCSRFToken($_POST['csrf_token']);

    $verify = \RivetMSP\Platform\Nightly::verifyAuditChain($mysqli, true);
    logAction('Settings', 'Edit', "$session_name ran the audit trail hash chain check: " . $verify['status']);
    if ($verify['status'] === 'ok' || $verify['status'] === 'empty') {
        flash_alert('Audit trail checked: ' . ($verify['status'] === 'ok' ? number_format($verify['checked']) . ' entries, the chain is intact' : 'nothing sealed yet'));
    } else {
        flash_alert('Audit trail check: ' . htmlspecialchars((string) $verify['status'], ENT_QUOTES, 'UTF-8') . '. See the Integrity panel.', 'error');
    }

    redirect();
}

// M3-16: the one-time setup for an install upgraded from 26.10.12 (keyed chain, no anchor file yet) is the same step with a strict precondition
$audit_anchor_legacy = isset($_POST['setup_audit_anchor']);
if (isset($_POST['reanchor_audit_chain']) || $audit_anchor_legacy) {
    validateCSRFToken($_POST['csrf_token']);

    // MRR-21: accepting the current rows as the new baseline hides a cut if misused, so it needs the administrator's password again
    if (!secReauthPassword($mysqli, (int) $session_user_id, (string) ($_POST['admin_current_password'] ?? ''))) {
        flash_alert('Your current password is required (and must be correct) to re-anchor the audit trail.', 'error');
        redirect();
    }
    $audit_new_chain = isset($_POST['confirm_new_chain']) && (string) $_POST['confirm_new_chain'] === '1';   // M4-6: explicit "start a new chain from here"
    $re = (new \RivetMSP\Audit\AuditChain($mysqli))->reanchor($audit_anchor_legacy, $audit_new_chain);
    if (!empty($re['sink_rows'])) {
        \RivetMSP\Audit\AuditSink::write($mysqli, $re['sink_rows'], dirname(__DIR__, 2));   // R6: the rows Re-anchor sealed reach the off-database copy too
    }
    logAction('Settings', 'Edit', "$session_name " . ($audit_anchor_legacy ? 'ran the one-time audit trail anchor setup' : 're-anchored the audit trail hash chain') . " (previous: " . $re['previous'] . '; new head ' . ($re['head_id'] !== null ? '#' . $re['head_id'] : 'none') . ', ' . $re['checked'] . ' entries' . ($re['upgraded'] ? ', plain chain upgraded to keyed' : '') . (!empty($re['accepted_unsealed']) ? ', accepted ' . count($re['accepted_unsealed']) . ' unsealed entr' . (count($re['accepted_unsealed']) === 1 ? 'y' : 'ies') . ' below the head (#' . implode(', #', array_slice($re['accepted_unsealed'], 0, 20)) . (count($re['accepted_unsealed']) > 20 ? ' ...' : '') . ')' : '') . (!empty($re['accepted_changed']) ? ', accepted entries that were CHANGED or removed since they were accepted and were not accepted again: #' . implode(', #', array_slice($re['accepted_changed'], 0, 20)) : '') . (!empty($re['backlog_remaining']) ? ', the rest of the backlog is sealed by the cron job' : '') . (!empty($re['new_chain']) ? ', NEW CHAIN STARTED from the existing unsealed entries (confirmed by the administrator; nothing before this point is vouched for)' : '') . ')' . ($re['ok'] ? '' : ': refused, ' . $re['reason']));
    if ($re['ok']) {
        \RivetMSP\Recovery\RecoveryAlerts::clear($mysqli, 'audit_chain.broken');
        \RivetMSP\Recovery\RecoveryAlerts::clear($mysqli, 'audit_chain.key');
        flash_alert('Audit trail re-anchored: ' . number_format($re['checked']) . ' entries accepted as the new baseline. Who, when and the previous head are in the audit log.');
    } else {
        flash_alert('The audit trail was not re-anchored: ' . htmlspecialchars((string) $re['reason'], ENT_QUOTES, 'UTF-8'), 'error');
    }

    redirect();
}

if (isset($_POST['save_audit_sink'])) {
    validateCSRFToken($_POST['csrf_token']);

    $sink_path = trim((string) ($_POST['audit_sink_path'] ?? ''));
    $sink_syslog = isset($_POST['audit_sink_syslog']) ? '1' : '0';
    $problem = \RivetMSP\Audit\AuditSink::pathProblem($sink_path, dirname(__DIR__, 2));

    if ($problem !== null) {
        flash_alert('The audit copy file was not saved: ' . htmlspecialchars($problem, ENT_QUOTES, 'UTF-8'), 'error');
    } else {
        \RivetMSP\Platform\PlatformSettings::set($mysqli, 'audit_sink_path', $sink_path);
        \RivetMSP\Platform\PlatformSettings::set($mysqli, 'audit_sink_syslog', $sink_syslog);
        logAction('Settings', 'Edit', "$session_name set the audit trail copy: file " . ($sink_path === '' ? 'off' : $sink_path) . ', syslog ' . ($sink_syslog === '1' ? 'on' : 'off'));
        flash_alert('Audit trail copy settings saved');
    }

    redirect();
}
