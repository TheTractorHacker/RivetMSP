<?php

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

/*
 * Administration > Endpoint agent: form handlers. CSRF, the Referer-based dispatch of admin/post.php, $_POST extraction and flash messages are
 * RivetMSP's; every validation, authorization decision, database write and audit entry is RivetCore\Rmm (rivet/rivet-core): RmmAdmin for the
 * settings, binaries, releases, installers and signing key, TechnicianActions for devices and enrollment tokens.
 */

require_once dirname(__DIR__, 2) . '/includes/rmm_bootstrap.php';

use RivetCore\Rmm\Technician\ActionResult;

mysqli_report(MYSQLI_REPORT_OFF);

// 26.10.32: the page is tabs. A form posts the tab it sits in (ea_tab); a plain redirect() goes back to that tab (the hash is not sent in a Referer).
if (isset($_POST['ea_tab']) && is_string($_POST['ea_tab']) && preg_match('/^(overview|updates|checks|remote|inventory|patching|software|hypervisor|security)$/', $_POST['ea_tab'])) {
    $_SERVER['HTTP_REFERER'] = 'settings_endpoint_agent.php#tab-' . $_POST['ea_tab'];
}

/** Whole-number field clamped to a range. */
function ea_post_int(string $k, int $min, int $max, int $default): int
{
    $v = $_POST[$k] ?? null;
    return is_numeric($v) ? max($min, min($max, (int) $v)) : $default;
}

/** Flash the outcome of an action and return to the page. */
function ea_flash_result(ActionResult $r, ?string $okText = null): void
{
    flash_alert(nullable_htmlentities($r->ok ? ($okText ?? $r->message) : $r->message), $r->ok ? 'success' : 'error');
    redirect();
}

$rmm = rivetRmmModule();
$ea_admin = $rmm->admin();
$ea_tech = $rmm->technician();
$ea_who = rivetRmmPrincipal((int) $session_user_id, (string) $session_name);

// The module switch (Administration > Endpoint agent > RMM module). The module is OPTIONAL and OFF by default: it is on only when BOTH the edition
// kill switch (settings.config_core_rmm_enabled) and the module's master switch (endpoint_agent_settings.enabled) are on, and this card sets
// them together. Works while the module is off: turning it on is one of its operations.
if (isset($_POST['rmm_module_switch'])) {
    validateCSRFToken($_POST['csrf_token']);
    $ea_on = ($_POST['rmm_module_switch'] ?? '') === 'on';
    if ($ea_on) {
        // Kept although RmmAdmin::enable() now answers a failed result when sealing a NEW signing key fails (RivetCore 1.0.0-rc.5): when a sealed key
        // already exists enable() never calls encrypt(), so without $config_settings_enc_key it would switch on a module that cannot read its own key.
        if (!\RivetMSP\Core\Adapter\Endpoint\EndpointSecretBox::keyConfigured()) {
            flash_alert('The RMM module cannot be switched on yet: the settings encryption key is not set. Add $config_settings_enc_key to config.php (a long random string; keep a copy, like config.php itself), then try again. The module seals its signing key with it and will not store the key unencrypted.', 'error');
            redirect();
        }
        // The edition flag first, so the state file that enable() writes already says "on".
        mysqli_query($mysqli, "UPDATE settings SET config_core_rmm_enabled = 1 WHERE company_id = 1");
        $r = $ea_admin->enable($ea_who);
        if (!$r->ok) {
            mysqli_query($mysqli, "UPDATE settings SET config_core_rmm_enabled = 0 WHERE company_id = 1");
            $rmm->syncState();
        }
        if ($r->ok && !empty($_POST['feature_preset'])) {
            $p = $ea_admin->applyFeaturePreset($ea_who, (string) $_POST['feature_preset']);
            if (!$p->ok) {
                ea_flash_result($p);
            }
        }
    } else {
        $r = $ea_admin->disable($ea_who);
        mysqli_query($mysqli, "UPDATE settings SET config_core_rmm_enabled = 0 WHERE company_id = 1");
    }
    // The edition flag is not something Core can observe: make the zero-database state file agree with it.
    if (!$rmm->syncState() && rivetRmmStateDir() !== null) {
        flash_alert('The module state file could not be written (' . nullable_htmlentities((string) rivetRmmStateDir()) . '). Make that directory writable by the web server user, then save the switch again.', 'warning');
    }
    ea_flash_result($r, $ea_on ? 'RMM module switched on.' : 'RMM module switched off. Nothing was deleted; enrolled agents back off and come back by themselves when it is switched on again.');
}

if (isset($_POST['save_feature_preset'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_flash_result($ea_admin->applyFeaturePreset($ea_who, (string) ($_POST['feature_preset'] ?? '')));
}

if (isset($_POST['save_agent_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    // The on/off switch is the RMM module card (rmm_module_switch below); this form never changes it.
    $in = [];
    foreach (['service_url', 'check_in_interval_s', 'collect_interval_s', 'offline_after_s', 'stale_after_s', 'failure_debounce', 'recovery_debounce', 'retention_days',
        'job_retention_days', 'job_output_max_bytes', 'job_default_timeout_s', 'job_max_timeout_s', 'job_expiry_s', 'job_ack_timeout_s', 'job_max_attempts',
        'enroll_max_ttl_h', 'unmatched_policy', 'coexistence_policy', 'ca_pem'] as $k) {
        if (isset($_POST[$k])) {
            $in[$k] = is_string($_POST[$k]) ? $_POST[$k] : '';
        }
    }
    // 26.10.29: the check schedule arrives as plain options (cs[...]), never as JSON text. A `checks_json` field in the request is ignored.
    if (isset($_POST['cs'])) {
        require_once dirname(__DIR__, 2) . '/includes/rmm_checks_simple.php';
        $csPost = is_array($_POST['cs']) ? $_POST['cs'] : [];
        [$csList, $csErr, $csTyped, $csReset] = RivetChecksSimple::compose($csPost, $rmm->settings()->checks());
        if ($csList === null) {
            $_SESSION['ea_checks_draft'] = ['errors' => $csErr, 'state' => $csTyped, 'at' => time()];
            flash_alert('The settings were not saved: ' . nullable_htmlentities(implode(' ', $csErr)), 'error');
            redirect();
        }
        unset($_SESSION['ea_checks_draft']);
        $in['checks_json'] = $csReset ? '' : json_encode(\RivetCore\Rmm\Settings\ChecksValidator::toWire($csList));
    }
    ea_flash_result($ea_admin->saveSettings($ea_who, $in));
}

// 26.10.38 (RivetCore rc.24): "Clean up checks that no longer apply". Removes the check rows of checks a device is no longer given (the other OS's checks, checks taken off the schedule)
// and resolves their open alerts ("This check no longer applies to the device", by the system, no ticket). Administrators only, CSRF, audited, idempotent: a second press finds nothing to do.
if (isset($_POST['reconcile_checks'])) {
    validateCSRFToken($_POST['csrf_token']);
    $denied = $rmm->authorizer()->check((int) $session_user_id, \RivetCore\Rmm\Authz\RmmAbility::ADMIN, 0, false);
    if ($denied !== null) {
        flash_alert(nullable_htmlentities($denied), 'error');
        redirect();
    }
    try {
        $r = $rmm->reconcileChecks();
    } catch (\Throwable $e) {
        error_log('RMM reconcileChecks failed: ' . get_class($e));
        logAction('RMM', 'Settings Changed', "$session_name tried to clean up checks that no longer apply: failed");
        flash_alert('The clean-up could not run. See the server log.', 'error');
        redirect();
    }
    logAction('RMM', 'Settings Changed', "$session_name cleaned up checks that no longer apply (" . (int) $r['removed'] . ' removed on ' . (int) $r['devices'] . ' devices)');
    flash_alert((int) $r['removed'] === 0 ? 'Nothing to clean up: every device already has only the checks that apply to it.'
        : (int) $r['removed'] . ' ' . ((int) $r['removed'] === 1 ? 'check that no longer applies was' : 'checks that no longer apply were') . ' removed and their alerts resolved.', 'success');
    redirect();
}

// 26.10.38: "Allow Linux devices to enroll" (settings.config_rmm_allow_linux, default ON). Administrators only, CSRF, audited. Core's enrollment check reads it through the bootstrap.
if (isset($_POST['save_allow_linux'])) {
    validateCSRFToken($_POST['csrf_token']);
    $denied = $rmm->authorizer()->check((int) $session_user_id, \RivetCore\Rmm\Authz\RmmAbility::ADMIN, 0, false);
    if ($denied !== null) {
        flash_alert(nullable_htmlentities($denied), 'error');
        redirect();
    }
    $want = !empty($_POST['allow_linux_enroll']) ? 1 : 0;
    mysqli_query($mysqli, "UPDATE settings SET config_rmm_allow_linux = $want WHERE company_id = 1");
    logAction('RMM', 'Settings Changed', "$session_name turned \"Allow Linux devices to enroll\" " . ($want ? 'on' : 'off'));
    flash_alert('Linux devices ' . ($want ? 'may now enroll.' : 'can no longer enroll. Devices already enrolled are not affected.'), 'success');
    redirect();
}

// 26.10.38 (RivetCore rc.22): the change_monitor switch. Core (ChangeActions::updateSettings) checks rmm.admin, refuses to turn it on without the storage acknowledgement and audits.
if (isset($_POST['save_change_monitor'])) {
    validateCSRFToken($_POST['csrf_token']);
    $want = !empty($_POST['change_monitor']);
    $cur = $rmm->readModel()->settingsSummary();
    if ($want === !empty($cur['features']['change_monitor'])) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    $r = $rmm->changeActions()->updateSettings($ea_who, ['features' => ['change_monitor' => $want], 'accept_change_storage' => !empty($_POST['accept_change_storage'])]);
    if ($r->ok) {
        logAction('RMM', 'Settings Changed', "$session_name turned change monitoring " . ($want ? 'on' : 'off'));
    }
    ea_flash_result($r, 'Change monitoring is now ' . ($want ? 'on' : 'off') . '.');
}

// Software inventory switch and the two history limits (RivetCore 1.0.0-rc.9). RmmAdmin validates and audits; only values that changed are written, so an install on
// the legacy feature defaults (features_json NULL) or the default limits stays that way until an administrator actually changes something here.
if (isset($_POST['save_inventory_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $in = [];
    $want = !empty($_POST['inventory_software']);
    if ($want !== !empty($cur['features']['inventory_software'])) {
        $features = $cur['features'];
        $features['inventory_software'] = $want;
        $in['features_json'] = $features;
    }
    $stored = is_string($cur['limits_json'] ?? null) && $cur['limits_json'] !== '' ? json_decode($cur['limits_json'], true) : [];
    $stored = is_array($stored) ? $stored : [];
    $changed = false;
    foreach (['check_history_days' => [0, 365], 'software_history_days' => [1, 3650]] as $k => [$lo, $hi]) {
        if (!isset($_POST[$k]) || !is_numeric($_POST[$k])) {
            continue;
        }
        $v = max($lo, min($hi, (int) $_POST[$k]));
        if ($v !== (int) ($cur['limits'][$k] ?? -1)) {
            $stored[$k] = $v;
            $changed = true;
        }
    }
    // 26.10.38 (RivetCore rc.25): the "Send extra health details" switch (limit metrics_extended, 0 or 1, default 1)
    if (isset($_POST['metrics_extended_present'])) {
        $mx = !empty($_POST['metrics_extended']) ? 1 : 0;
        if ($mx !== (int) ($cur['limits']['metrics_extended'] ?? 1)) {
            $stored['metrics_extended'] = $mx;
            $changed = true;
        }
    }
    if ($changed) {
        $in['limits_json'] = $stored;
    }
    if ($in === []) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    ea_flash_result($ea_admin->saveSettings($ea_who, $in), 'Software inventory settings saved.');
}

// RMM Phase 2 and 3 (RivetCore 1.0.0-rc.10): the three sub-switches (policies, scripts, alerting), the approval and alerting settings, the escalation contact and
// the script/approval limits. RmmAdmin validates and audits the switches and limits; only values that changed are written, so an install on the legacy feature
// defaults (features_json NULL) stays that way until an administrator actually changes something here.
if (isset($_POST['save_automation_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $in = [];
    $features = $cur['features'];
    $changedFeature = false;
    foreach (['policies', 'scripts', 'alerting'] as $f) {
        $want = !empty($_POST['feature_' . $f]);
        if ($want !== !empty($features[$f])) {
            $features[$f] = $want;
            $changedFeature = true;
        }
    }
    if ($changedFeature) {
        $in['features_json'] = $features;
    }
    $stored = is_string($cur['limits_json'] ?? null) && $cur['limits_json'] !== '' ? json_decode($cur['limits_json'], true) : [];
    $stored = is_array($stored) ? $stored : [];
    $changedLimit = false;
    foreach (['approval_bulk_threshold' => [0, 100000], 'approval_expiry_h' => [1, 720], 'schedule_batch' => [10, 5000], 'bulk_run_max' => [1, 100000]] as $k => [$lo, $hi]) {
        if (!isset($_POST[$k]) || !is_numeric($_POST[$k])) {
            continue;
        }
        $v = max($lo, min($hi, (int) $_POST[$k]));
        if ($v !== (int) ($cur['limits'][$k] ?? -1)) {
            $stored[$k] = $v;
            $changedLimit = true;
        }
    }
    if ($changedLimit) {
        $in['limits_json'] = $stored;
    }
    $messages = [];
    if ($in !== []) {
        $r = $ea_admin->saveSettings($ea_who, $in);
        if (!$r->ok) {
            ea_flash_result($r);
        }
        $messages[] = 'Switches and limits saved.';
    }
    // The two settings RivetMSP keeps itself: who besides an administrator may approve, and who is told when an alert has nobody assigned.
    $lvl3 = !empty($_POST['approve_scripts_lvl3']) ? 1 : 0;
    $contactRaw = trim((string) ($_POST['escalation_contact'] ?? ''));
    $contacts = [];
    foreach (preg_split('/[\s,;]+/', $contactRaw) ?: [] as $c) {
        if ($c === '') {
            continue;
        }
        if (ctype_digit($c)) {
            $u = mysqli_fetch_row(mysqli_query($mysqli, 'SELECT user_id FROM users WHERE user_type = 1 AND user_status = 1 AND user_archived_at IS NULL AND user_id = ' . (int) $c));
            if (!$u) {
                flash_alert('The escalation contact "' . nullable_htmlentities($c) . '" is not an active user id. Use an email address or the id of an active user.', 'error');
                redirect();
            }
        } elseif (!filter_var($c, FILTER_VALIDATE_EMAIL)) {
            flash_alert('The escalation contact "' . nullable_htmlentities($c) . '" is neither an email address nor a user id.', 'error');
            redirect();
        }
        $contacts[$c] = $c;
    }
    if (count($contacts) > 10) {
        flash_alert('At most 10 escalation contacts.', 'error');
        redirect();
    }
    $contactSql = mysqli_real_escape_string($mysqli, implode(', ', $contacts));
    $before = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT config_rmm_approve_scripts_lvl3 AS a, config_rmm_escalation_contact AS c FROM settings WHERE company_id = 1')) ?: ['a' => 0, 'c' => ''];
    if ((int) $before['a'] !== $lvl3 || (string) $before['c'] !== implode(', ', $contacts)) {
        mysqli_query($mysqli, "UPDATE settings SET config_rmm_approve_scripts_lvl3 = $lvl3, config_rmm_escalation_contact = " . ($contacts === [] ? 'NULL' : "'$contactSql'") . ' WHERE company_id = 1');
        logAction('RMM', 'Settings Changed', "$session_name changed the RMM approval and escalation settings (level 3 script users may approve: " . ($lvl3 ? 'yes' : 'no') . '; escalation contact: ' . ($contacts === [] ? 'none' : implode(', ', $contacts)) . ')');
        $messages[] = 'Approval and escalation settings saved.';
    }
    // Storm control (rmm.admin; Core validates and audits).
    $storm = [];
    foreach (['storm_global_max', 'storm_global_window_s', 'storm_client_max', 'storm_client_window_s'] as $k) {
        if (isset($_POST[$k]) && is_numeric($_POST[$k])) {
            $storm[$k] = (int) $_POST[$k];
        }
    }
    if ($storm !== []) {
        $now = $rmm->alertingActions()->settings($ea_who);
        $curStorm = (array) ($now->data['storm'] ?? []);
        $diff = array_filter($storm, static fn ($v, $k) => ($curStorm[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
        if ($diff !== []) {
            $r = $rmm->alertingActions()->updateSettings($ea_who, $diff);
            if (!$r->ok) {
                ea_flash_result($r);
            }
            $messages[] = 'Storm control saved.';
        }
    }
    if ($messages === []) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    ea_flash_result(ActionResult::ok('Saved.'), implode(' ', $messages));
}

// RMM Phase 4 (RivetCore 1.0.0-rc.20): patch management. The `patching` sub-switch (off by default) and its limits. RmmAdmin validates and audits both; only values that
// changed are written. Turning LIVE installs on (patch_live_install = 1, the scheduler may then queue real installs) is a separate, deliberate step: it needs its own
// confirmation box, because until then the scheduler only ever queues dry runs.
if (isset($_POST['save_patching_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $in = [];
    $features = $cur['features'];
    $want = !empty($_POST['feature_patching']);
    if ($want !== !empty($features['patching'])) {
        $features['patching'] = $want;
        $in['features_json'] = $features;
    }
    $stored = is_string($cur['limits_json'] ?? null) && $cur['limits_json'] !== '' ? json_decode($cur['limits_json'], true) : [];
    $stored = is_array($stored) ? $stored : [];
    $changedLimit = false;
    $hours = isset($_POST['patch_scan_hours']) && is_numeric($_POST['patch_scan_hours']) ? max(1, min(168, (int) $_POST['patch_scan_hours'])) * 3600 : null;
    $wanted = ['patch_scan_interval_s' => $hours, 'patch_overdue_days' => isset($_POST['patch_overdue_days']) && is_numeric($_POST['patch_overdue_days']) ? max(1, min(365, (int) $_POST['patch_overdue_days'])) : null,
        'patch_max_installs' => isset($_POST['patch_max_installs']) && is_numeric($_POST['patch_max_installs']) ? max(1, min(10000, (int) $_POST['patch_max_installs'])) : null,
        'patch_max_installs_per_client' => isset($_POST['patch_max_installs_per_client']) && is_numeric($_POST['patch_max_installs_per_client']) ? max(1, min(1000, (int) $_POST['patch_max_installs_per_client'])) : null,
        'patch_history_days' => isset($_POST['patch_history_days']) && is_numeric($_POST['patch_history_days']) ? max(30, min(3650, (int) $_POST['patch_history_days'])) : null];
    foreach ($wanted as $k => $v) {
        if ($v !== null && $v !== (int) ($cur['limits'][$k] ?? -1)) {
            $stored[$k] = $v;
            $changedLimit = true;
        }
    }
    $live = !empty($_POST['patch_live_install']) ? 1 : 0;
    if ($live !== (int) ($cur['limits']['patch_live_install'] ?? 0)) {
        if ($live === 1 && empty($_POST['patch_live_confirm'])) {
            flash_alert('To allow live installs, tick the confirmation box as well.', 'error');
            redirect();
        }
        $stored['patch_live_install'] = $live;
        $changedLimit = true;
    }
    if ($changedLimit) {
        $in['limits_json'] = $stored;
    }
    if ($in === []) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    $r = $ea_admin->saveSettings($ea_who, $in);
    if ($r->ok) {
        logAction('RMM', 'Settings Changed', "$session_name changed the patch management settings (" . implode(', ', array_keys($in)) . '; live installs ' . (($stored['patch_live_install'] ?? 0) ? 'on' : 'off') . ')');
    }
    ea_flash_result($r, 'Patch management settings saved.');
}

// RMM Phase 5 (RivetCore 1.0.0-rc.21): software deployment and reporting. The `software_deploy` sub-switch (off by default) and its limits. RmmAdmin validates and audits both; only
// values that changed are written. Turning LIVE installs on (software_live_install = 1, the scheduler may then install and remove software on devices by itself) is a separate,
// deliberate step with its own acknowledgement, because until then the scheduler only ever queues dry runs. The list of hosts installers may be downloaded from is NOT here: it is
// an administrator-only list on the Software catalog page (Core checks rmm.admin on every change).
if (isset($_POST['save_software_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $in = [];
    $features = $cur['features'];
    $want = !empty($_POST['feature_software_deploy']);
    if ($want !== !empty($features['software_deploy'])) {
        $features['software_deploy'] = $want;
        $in['features_json'] = $features;
    }
    $stored = is_string($cur['limits_json'] ?? null) && $cur['limits_json'] !== '' ? json_decode($cur['limits_json'], true) : [];
    $stored = is_array($stored) ? $stored : [];
    $changedLimit = false;
    $num = static fn (string $k, int $lo, int $hi): ?int => isset($_POST[$k]) && is_string($_POST[$k]) && preg_match('/^\d{1,9}$/', trim($_POST[$k])) === 1 ? max($lo, min($hi, (int) trim($_POST[$k]))) : null;
    $hours = $num('software_detect_hours', 1, 168);
    $wanted = ['software_detect_interval_s' => $hours === null ? null : $hours * 3600, 'software_max_installs' => $num('software_max_installs', 1, 10000),
        'software_max_installs_per_client' => $num('software_max_installs_per_client', 1, 1000), 'software_deploy_history_days' => $num('software_deploy_history_days', 30, 3650)];
    foreach ($wanted as $k => $v) {
        if ($v !== null && $v !== (int) ($cur['limits'][$k] ?? -1)) {
            $stored[$k] = $v;
            $changedLimit = true;
        }
    }
    $live = !empty($_POST['software_live_install']) ? 1 : 0;
    if ($live !== (int) ($cur['limits']['software_live_install'] ?? 0)) {
        if ($live === 1 && empty($_POST['software_live_confirm'])) {
            flash_alert('To allow live installs, tick the confirmation box as well.', 'error');
            redirect();
        }
        $stored['software_live_install'] = $live;
        $changedLimit = true;
    }
    if ($changedLimit) {
        $in['limits_json'] = $stored;
    }
    if ($in === []) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    $r = $ea_admin->saveSettings($ea_who, $in);
    if ($r->ok) {
        logAction('RMM', 'Settings Changed', "$session_name changed the software deployment settings (" . implode(', ', array_keys($in)) . '; live installs ' . (($stored['software_live_install'] ?? 0) ? 'on' : 'off') . ')');
    }
    ea_flash_result($r, 'Software deployment settings saved.');
}

// Hypervisor visibility (RivetCore 1.0.0-rc.29, migration 0036): the `hypervisor` sub-switch (off by default), the collection intervals and retention,
// the alert thresholds and the six per-class alert switches. RmmAdmin validates and audits both; only values that changed are written. There is no
// live-install concept here: this feature only reads what a Proxmox VE or Hyper-V host already reports.
if (isset($_POST['save_hypervisor_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $in = [];
    $features = $cur['features'];
    $want = !empty($_POST['feature_hypervisor']);
    if ($want !== !empty($features['hypervisor'])) {
        $features['hypervisor'] = $want;
        $in['features_json'] = $features;
    }
    $stored = is_string($cur['limits_json'] ?? null) && $cur['limits_json'] !== '' ? json_decode($cur['limits_json'], true) : [];
    $stored = is_array($stored) ? $stored : [];
    $changedLimit = false;
    $num = static fn (string $k, int $lo, int $hi): ?int => isset($_POST[$k]) && is_string($_POST[$k]) && preg_match('/^\d{1,9}$/', trim($_POST[$k])) === 1 ? max($lo, min($hi, (int) trim($_POST[$k]))) : null;
    $wanted = ['hypervisor_full_interval_s' => $num('hypervisor_full_interval_s', 300, 86400), 'hypervisor_summary_interval_s' => $num('hypervisor_summary_interval_s', 60, 600),
        'hypervisor_max_vms' => $num('hypervisor_max_vms', 1, 1000), 'hypervisor_retention_days' => $num('hypervisor_retention_days', 1, 3650),
        'hypervisor_history_per_vm' => $num('hypervisor_history_per_vm', 1, 500), 'hypervisor_snapshot_days' => $num('hypervisor_snapshot_days', 1, 365),
        'hypervisor_backup_days' => $num('hypervisor_backup_days', 1, 365), 'hypervisor_storage_warn_pct' => $num('hypervisor_storage_warn_pct', 1, 100),
        'hypervisor_storage_crit_pct' => $num('hypervisor_storage_crit_pct', 1, 100), 'hypervisor_vm_down_resolve_h' => $num('hypervisor_vm_down_resolve_h', 1, 720)];
    foreach (['hypervisor_alert_vm_down', 'hypervisor_alert_backup', 'hypervisor_alert_snapshot', 'hypervisor_alert_storage', 'hypervisor_alert_pool', 'hypervisor_alert_quorum'] as $flag) {
        $wanted[$flag] = !empty($_POST[$flag]) ? 1 : 0;
    }
    foreach ($wanted as $k => $v) {
        if ($v !== null && $v !== (int) ($cur['limits'][$k] ?? -1)) {
            $stored[$k] = $v;
            $changedLimit = true;
        }
    }
    if ($changedLimit) {
        $in['limits_json'] = $stored;
    }
    if ($in === []) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    $r = $ea_admin->saveSettings($ea_who, $in);
    if ($r->ok) {
        logAction('RMM', 'Settings Changed', "$session_name changed the hypervisor visibility settings (" . implode(', ', array_keys($in)) . ')');
    }
    ea_flash_result($r, 'Hypervisor visibility settings saved.');
}

// Security module (RivetCore 1.0.0-rc.86, migrations 0066-0072): the five switches, all off by default. `security_config` is the parent; the others need it (and Wazuh and
// ClamAV also need `security_providers`), which RmmSettings::validateFeatures enforces again. Turning a parent off turns its children off in the same save, so the stored
// value never says "on" under an "off" parent. Only a changed value is written; RmmAdmin validates and audits.
if (isset($_POST['save_security_module'])) {
    validateCSRFToken($_POST['csrf_token']);
    $cur = $rmm->readModel()->settingsSummary();
    $features = $cur['features'];
    $secKeys = ['security_config', 'security_providers', 'config_management', 'wazuh', 'clamav'];
    $want = [];
    foreach ($secKeys as $f) {
        $want[$f] = !empty($_POST['feature_' . $f]);
    }
    if (!$want['security_config']) {
        $want = array_fill_keys($secKeys, false);
    } elseif (!$want['security_providers']) {
        $want['wazuh'] = false;
        $want['clamav'] = false;
    }
    $changed = false;
    foreach ($want as $f => $v) {
        if ($v !== !empty($features[$f])) {
            $features[$f] = $v;
            $changed = true;
        }
    }
    if (!$changed) {
        flash_alert('No change to save.', 'info');
        redirect();
    }
    $r = $ea_admin->saveSettings($ea_who, ['features_json' => $features]);
    if ($r->ok) {
        logAction('RMM', 'Settings Changed', "$session_name changed the Security module switches (" . implode(', ', array_keys(array_filter($want))) . ')');
    }
    ea_flash_result($r, 'Security module settings saved.');
}

// ---------------------------------------------------------------- agent binaries and per-client installers

/**
 * The uploaded agent files as a list of [name, tmp_name, error], whether the form sent one file (agent_binary) or several (agent_binary[]).
 *
 * @return list<array{name:string,tmp_name:string,error:int}>
 */
function ea_uploaded_binaries(): array
{
    $f = $_FILES['agent_binary'] ?? null;
    if (!is_array($f) || !isset($f['error'])) {
        return [];
    }
    $out = [];
    foreach (is_array($f['error']) ? array_keys($f['error']) : [null] as $i) {
        $pick = static fn (string $k) => $i === null ? ($f[$k] ?? null) : ($f[$k][$i] ?? null);
        $err = (int) ($pick('error') ?? UPLOAD_ERR_NO_FILE);
        if ($err === UPLOAD_ERR_NO_FILE && $i !== null) {
            continue;   // an empty slot of a multi-file input
        }
        $out[] = ['name' => (string) ($pick('name') ?? ''), 'tmp_name' => (string) ($pick('tmp_name') ?? ''), 'error' => $err];
    }

    return $out;
}

/** The version in an agent file name (rivetit-agent-1.4.2-windows-amd64.exe or .msi, v1.4.2, 1.4.2-rc.1), or ''. */
function ea_detect_version(string $fileName): string
{
    return preg_match('/(?:^|[^0-9])v?(\d+\.\d+\.\d+(?:-(?:rc|alpha|beta|pre|dev)[.0-9]*)?)/i', preg_replace('/\.(exe|msi)$/i', '', $fileName), $m) === 1 ? rtrim($m[1], '.') : '';
}

/** The architecture in an agent file name (amd64 / x64 / x86_64, arm64 / aarch64), or ''. */
function ea_detect_arch(string $fileName): string
{
    $n = strtolower($fileName);
    if (preg_match('/arm64|aarch64/', $n)) {
        return 'arm64';
    }

    return preg_match('/amd64|x86[-_]?64|x64/', $n) ? 'amd64' : '';
}

if (isset($_POST['upload_agent_binary'])) {
    validateCSRFToken($_POST['csrf_token']);
    $files = ea_uploaded_binaries();
    $limit = $rmm->binaryStore()->effectiveUploadLimit();
    if ($files === []) {
        flash_alert('Choose the agent program to upload.', 'error');
        redirect();
    }
    $ring = (string) ($_POST['release_ring'] ?? '');
    // RivetCore rc.30: the platform the files are for, windows (a PE .exe, the default) or linux (an ELF agent for self-update); Core checks the file matches it.
    $os = ($_POST['os'] ?? 'windows') === 'linux' ? 'linux' : 'windows';
    $opts = ['activate' => $os === 'windows' && isset($_POST['activate']), 'release_ring' => in_array($ring, ['pilot', 'stable'], true) ? $ring : null, 'rollout_pct' => ea_post_int('rollout_pct', 0, 100, 10), 'os' => $os];
    // version[] / arch[] are positional with the files (the form's rows); a single version / arch field (an older form, a script) applies to its one file.
    $versions = isset($_POST['version']) ? array_values((array) $_POST['version']) : [];
    $arches = isset($_POST['arch']) ? array_values((array) $_POST['arch']) : [];
    $ok = 0;
    $messages = [];
    foreach (array_values($files) as $n => $f) {
        $label = count($files) > 1 ? ($f['name'] !== '' ? $f['name'] : 'File ' . ($n + 1)) . ': ' : '';
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            $messages[] = $label . (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
                ? 'The file is larger than the limit of ' . \RivetCore\Rmm\Binaries\BinaryStore::human($limit) . ' (PHP upload_max_filesize ' . ini_get('upload_max_filesize') . ', post_max_size ' . ini_get('post_max_size') . '). Raise them in php.ini or upload with scripts/endpoint_agent_publish.php.'
                : 'The upload failed (PHP error ' . $f['error'] . ').');
            continue;
        }
        $version = trim((string) ($versions[$n] ?? ''));
        $version = $version !== '' ? $version : ea_detect_version($f['name']);
        $arch = (string) ($arches[$n] ?? '');
        $arch = in_array($arch, ['amd64', 'arm64'], true) ? $arch : ea_detect_arch($f['name']);
        if ($version === '' || $arch === '') {
            $messages[] = $label . 'Could not tell the ' . ($version === '' ? 'version' : 'architecture') . ' from the file name. Enter it and upload again.';
            continue;
        }
        $r = $ea_admin->uploadBinary($ea_who, $f['tmp_name'], $version, $arch, $opts);
        $messages[] = $label . $r->message;
        $ok += $r->ok ? 1 : 0;
    }
    flash_alert(nullable_htmlentities(implode(' ', $messages)), $ok === count($files) ? 'success' : ($ok > 0 ? 'warning' : 'error'));
    redirect();
}

// Whole-version action (Agent binaries card): the browser sends only the version and the action; the builds of that version are read here from the
// database and each goes through the same binaryAction() as a single-build click (ability, platform and audit checks per build). No client-supplied ids.
if (isset($_POST['version_action'])) {
    validateCSRFToken($_POST['csrf_token']);
    $va = (string) $_POST['version_action'];
    $vv = (string) ($_POST['version'] ?? '');
    $vRing = (string) ($_POST['release_ring'] ?? 'pilot');
    $vPct = ea_post_int('rollout_pct', 0, 100, 10);
    if (!in_array($va, ['make_current', 'offer_update', 'deactivate', 'activate'], true) || $vv === '') {
        flash_alert('Nothing changed.', 'error');
        redirect();
    }
    $done = 0; $failed = []; $skipped = 0;
    foreach ($rmm->readModel()->binaries(200) as $vb) {
        if ((string) $vb['version'] !== $vv) { continue; }
        // activate touches only inactive builds; the others only active ones; Make current is a Windows installer concept (as on the per-build button)
        if (($va === 'activate') === (bool) $vb['active'] || ($va === 'make_current' && ($vb['os'] ?? 'windows') !== 'windows')) { $skipped++; continue; }
        $vr = $ea_admin->binaryAction($ea_who, (int) $vb['binary_id'], $va, $vRing, $vPct);
        if ($vr->ok) { $done++; } else { $failed[] = ($vb['os'] === 'linux' ? 'Linux ' : 'Windows ') . $vb['arch'] . ': ' . $vr->message; }
    }
    $label = ['make_current' => 'made current', 'offer_update' => 'offered to the ' . $vRing . ' ring', 'deactivate' => 'deactivated', 'activate' => 'reactivated'][$va];
    if ($failed) {
        flash_alert(nullable_htmlentities("Version $vv: $done build(s) $label, " . count($failed) . ' failed. ' . implode(' ', $failed)), $done > 0 ? 'warning' : 'error');
    } elseif ($done === 0) {
        flash_alert(nullable_htmlentities("Version $vv: nothing to change."), 'warning');
    } else {
        flash_alert(nullable_htmlentities("Version $vv: $done build(s) $label."), 'success');
    }
    redirect();
}

if (isset($_POST['binary_action'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_flash_result($ea_admin->binaryAction($ea_who, intval($_POST['binary_id'] ?? 0), (string) $_POST['binary_action'], (string) ($_POST['release_ring'] ?? 'pilot'), ea_post_int('rollout_pct', 0, 100, 10)));
}

// MSI templates (RivetCore 1.0.0-rc.16): the unstamped Windows Installer package new MSI installers are built from (a COPY with the per-client payload appended, never the stored file).
// RmmAdmin::uploadMsiTemplate() validates it (OLE compound file, size window, not already stamped, platform from its summary information) and audits; msiTemplateAction() changes one.
if (isset($_POST['upload_msi_template'])) {
    validateCSRFToken($_POST['csrf_token']);
    $f = $_FILES['msi_template'] ?? null;
    if (!is_array($f) || !isset($f['error'], $f['tmp_name']) || is_array($f['error']) || (int) $f['error'] === UPLOAD_ERR_NO_FILE) {
        flash_alert('Choose the .msi template to upload.', 'error');
        redirect();
    }
    if ((int) $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
        $limit = $rmm->binaryStore()->effectiveUploadLimit();
        flash_alert(in_array((int) $f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The file is larger than the limit of ' . \RivetCore\Rmm\Binaries\BinaryStore::human($limit) . ' (PHP upload_max_filesize ' . ini_get('upload_max_filesize') . ', post_max_size ' . ini_get('post_max_size') . '). Raise them in php.ini, or use scripts/endpoint_agent_publish.php --msi.'
            : 'The upload failed (PHP error ' . (int) $f['error'] . ').', 'error');
        redirect();
    }
    $name = (string) ($f['name'] ?? '');
    $version = trim((string) ($_POST['version'] ?? ''));
    $version = $version !== '' ? $version : ea_detect_version($name);
    $arch = (string) ($_POST['arch'] ?? '');
    $arch = in_array($arch, ['amd64', 'arm64'], true) ? $arch : ea_detect_arch($name);
    if ($version === '' || $arch === '') {
        flash_alert('Could not tell the ' . ($version === '' ? 'version' : 'architecture') . ' from the file name. Enter it and upload again.', 'error');
        redirect();
    }
    ea_flash_result($ea_admin->uploadMsiTemplate($ea_who, (string) $f['tmp_name'], $version, $arch, ['activate' => isset($_POST['activate'])]));
}

if (isset($_POST['msi_template_action'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_flash_result($ea_admin->msiTemplateAction($ea_who, intval($_POST['template_id'] ?? 0), (string) $_POST['msi_template_action']));
}

/**
 * Hosted Linux files (ported from RivetIT): upload install-linux.sh / the Linux agent / the tarballs by hand, make one current, delete one that is not
 * current. Same ability as publishing a Windows binary (rmm.binary.publish, RmmAbility::BINARY_PUBLISH) — no new ability is added. LinuxStore::store() does
 * not authorize or audit itself (it is a raw storage primitive shared with the build host and GitHub-Publish paths), so both are done here.
 */
if (isset($_POST['upload_linux_files']) || isset($_POST['linux_file_action'])) {
    validateCSRFToken($_POST['csrf_token']);
    require_once dirname(__DIR__, 2) . '/includes/rmm_linux_store.php';
    $lxDenied = $rmm->authorizer()->check((int) $session_user_id, \RivetCore\Rmm\Authz\RmmAbility::BINARY_PUBLISH, 0, false);
    if ($lxDenied !== null) {
        flash_alert(nullable_htmlentities($lxDenied), 'error');
        redirect();
    }
    if (isset($_POST['linux_file_action'])) {
        $lxId = intval($_POST['file_id'] ?? 0);
        $lxRow = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT * FROM endpoint_agent_linux_files WHERE file_id = ' . $lxId));
        $lxAction = (string) $_POST['linux_file_action'];
        if (!$lxRow || !in_array($lxAction, ['make_current', 'delete', 'add_to_core'], true)) {
            flash_alert('That file is not stored.', 'error');
            redirect();
        }
        if ($lxAction === 'add_to_core') {
            // RivetCore rc.30: a Linux agent program hosted before this release (or one whose Core copy failed) is published into Core's agent binaries with
            // os=linux, not offered yet: the Agent binaries card then offers it to a ring like any other binary. uploadBinary() authorizes, validates and audits.
            $lxPath = \RivetMsp\AgentFeed\LinuxStore::path($lxRow);
            $lxCore = $lxPath !== null && is_file($lxPath) && hash_equals((string) $lxRow['sha256'], (string) hash_file('sha256', $lxPath))
                ? \RivetMsp\AgentFeed\LinuxStore::publishToCore($ea_admin, $ea_who, $lxPath, (string) $lxRow['name'], (string) $lxRow['version'])
                : ['ok' => false, 'message' => 'The hosted file is missing or no longer matches its recorded SHA-256.'];
            if ($lxCore === null) {
                flash_alert('Only the Linux agent programs are agent updates; install-linux.sh and the tarballs are used for installing.', 'error');
            } else {
                flash_alert(nullable_htmlentities($lxCore['ok'] ? $lxCore['message'] . ' Offer it to a ring under Agent binaries.' : $lxCore['message']), $lxCore['ok'] ? 'success' : 'error');
            }
        } elseif ($lxAction === 'make_current') {
            $lxOk = \RivetMsp\AgentFeed\LinuxStore::setCurrent($mysqli, $lxId);
            if ($lxOk) {
                logAction('Endpoint Agent', 'Linux File Made Current', "$session_name made {$lxRow['name']} {$lxRow['version']} the current hosted Linux file");
            }
            flash_alert($lxOk ? nullable_htmlentities($lxRow['name'] . ' ' . $lxRow['version'] . ' is now the current one.') : 'That file cannot be made current.', $lxOk ? 'success' : 'error');
        } else {
            $lxErr = \RivetMsp\AgentFeed\LinuxStore::delete($mysqli, $lxId);
            if ($lxErr === null) {
                logAction('Endpoint Agent', 'Linux File Deleted', "$session_name deleted hosted {$lxRow['name']} {$lxRow['version']}");
            }
            flash_alert($lxErr === null ? 'The file was deleted.' : nullable_htmlentities($lxErr), $lxErr === null ? 'success' : 'error');
        }
        redirect();
    }
    $lxUp = $_FILES['linux_files'] ?? null;
    $lxFiles = [];
    if (is_array($lxUp) && is_array($lxUp['name'] ?? null)) {
        foreach (array_keys($lxUp['name']) as $i) {
            $lxFiles[] = ['name' => basename((string) $lxUp['name'][$i]), 'tmp' => (string) $lxUp['tmp_name'][$i], 'error' => (int) $lxUp['error'][$i]];
        }
    }
    $lxFiles = array_slice(array_values(array_filter($lxFiles, static fn (array $f): bool => $f['error'] !== UPLOAD_ERR_NO_FILE)), 0, 5);
    $lxVersion = trim((string) ($_POST['version'] ?? ''));
    $lxRing = (string) ($_POST['release_ring'] ?? '');
    if ($lxFiles === [] || preg_match(\RivetMsp\AgentFeed\LinuxStore::VERSION_RE, $lxVersion) !== 1) {
        flash_alert($lxFiles === [] ? 'Choose the Linux file(s) to upload.' : 'Type the version, for example 1.2.0.', 'error');
        redirect();
    }
    $lxDone = [];
    $lxFailed = [];
    foreach ($lxFiles as $f) {
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp'])) {
            $lxFailed[] = $f['name'] . ': the upload failed or is larger than the PHP limit (upload_max_filesize ' . ini_get('upload_max_filesize') . ', post_max_size ' . ini_get('post_max_size') . ')';
            continue;
        }
        $lr = \RivetMsp\AgentFeed\LinuxStore::store($mysqli, $f['tmp'], $f['name'], $lxVersion, (int) $session_user_id, ['activate' => isset($_POST['activate']), 'ring' => in_array($lxRing, ['pilot', 'stable'], true) ? $lxRing : null,
            'pct' => ea_post_int('rollout_pct', 0, 100, 10), 'source' => 'upload', 'notes' => 'Uploaded by ' . $session_name]);
        if ($lr['ok']) {
            $lxDone[] = $f['name'];
            logAction('Endpoint Agent', 'Linux File Uploaded', "$session_name uploaded {$f['name']} $lxVersion (sha256 {$lr['sha256']}, {$lr['size']} bytes)" . ($lr['current'] ? ', now current' : ''));
            // RivetCore rc.30: an agent program is also published into Core with os=linux (self-update for enrolled Linux devices), offered to the ring chosen here.
            $lxCore = \RivetMsp\AgentFeed\LinuxStore::publishToCore($ea_admin, $ea_who, $f['tmp'], $f['name'], $lxVersion, in_array($lxRing, ['pilot', 'stable'], true) ? $lxRing : null, ea_post_int('rollout_pct', 0, 100, 10));
            if ($lxCore !== null && !$lxCore['ok']) {
                $lxFailed[] = $f['name'] . ' is hosted for installing, but not available as a Linux self-update: ' . $lxCore['message'];
            }
        } else {
            $lxFailed[] = (string) $lr['error'];
        }
    }
    if ($lxDone !== []) {
        flash_alert(nullable_htmlentities('Hosted on this server: ' . implode(', ', $lxDone) . '.'), 'success');
    }
    if ($lxFailed !== []) {
        flash_alert(nullable_htmlentities('Not stored: ' . implode(' | ', $lxFailed)), 'error');
    }
    redirect();
}

if (isset($_POST['download_installer']) || isset($_POST['show_deploy_commands'])) {
    validateCSRFToken($_POST['csrf_token']);
    $arch = (string) ($_POST['arch'] ?? 'amd64');
    $args = [intval($_POST['client_id'] ?? 0), intval($_POST['location_id'] ?? 0), (string) ($_POST['ring'] ?? 'stable'), ea_post_int('ttl_hours', 1, 720, 72),
        ea_post_int('max_uses', 1, 5000, 25), trim((string) ($_POST['label'] ?? '')), $arch, ($_POST['install_mesh_agent'] ?? '') === '1',   // also install the MeshCentral agent (rc.12), off unless ticked
        (string) ($_POST['format'] ?? 'exe')];   // the installer format (rc.16): exe (default) or msi; Core refuses anything else, in words
    if (isset($_POST['show_deploy_commands'])) {
        $r = $ea_admin->deploymentCommands($ea_who, ...$args);
        if (!$r->ok) {
            ea_flash_result($r);
        }
        // Shown once, on the next page load, like a plain enrollment token.
        $_SESSION['ea_new_token'] = ['token' => $r->data['token_plain'], 'id' => (int) $r->data['token']['token_id'], 'deploy' => ['arch' => $arch, 'department' => $r->data['department'],
            'expires_at' => $r->data['token']['expires_at'], 'max_uses' => (int) $r->data['token']['max_uses'], 'commands' => $r->data['commands']]];
        flash_alert('Enrollment token created. Copy the commands now: the token is shown only once.');
        redirect();
    }
    $r = $ea_admin->downloadInstaller($ea_who, ...$args);
    if (!$r->ok) {
        ea_flash_result($r);
    }
    (new \RivetCore\Rmm\Http\SapiEmitter())->emit($r->data['download']);   // streamed with exact length after the size and SHA-256 check
    exit;
}

if (isset($_POST['rotate_signing_key'])) {
    validateCSRFToken($_POST['csrf_token']);
    $r = $ea_admin->rotateSigningKey($ea_who);
    flash_alert(nullable_htmlentities($r->message), $r->ok ? 'warning' : 'error');
    redirect();
}

if (isset($_POST['create_enroll_token'])) {
    validateCSRFToken($_POST['csrf_token']);
    $r = $ea_tech->createToken($ea_who, intval($_POST['client_id'] ?? 0), intval($_POST['location_id'] ?? 0), (string) ($_POST['ring'] ?? 'stable'),
        ea_post_int('ttl_hours', 1, 720, 24), ea_post_int('max_uses', 1, 5000, 1), trim((string) ($_POST['label'] ?? '')));
    if ($r->ok) {
        $_SESSION['ea_new_token'] = ['token' => $r->data['token'], 'id' => $r->data['token_id']];   // shown once, on the next page load
    }
    ea_flash_result($r);
}

if (isset($_POST['revoke_enroll_token'])) {
    validateCSRFToken($_POST['csrf_token']);
    $r = $ea_tech->revokeToken($ea_who, intval($_POST['token_id'] ?? 0));
    if ($r->ok) {
        flash_alert('Enrollment token revoked.');
    }
    redirect();
}

if (isset($_POST['device_action'])) {
    validateCSRFToken($_POST['csrf_token']);
    $id = intval($_POST['device_id'] ?? 0);
    $r = null;
    switch ((string) $_POST['device_action']) {
        case 'approve_link':
            $r = $ea_tech->resolvePending($ea_who, $id, 'link', intval($_POST['asset_id'] ?? 0)); break;
        case 'approve_create':
            $r = $ea_tech->resolvePending($ea_who, $id, 'create_asset'); break;
        case 'reject':
            $r = $ea_tech->resolvePending($ea_who, $id, 'reject'); break;
        case 'revoke':
            $r = $ea_tech->revoke($ea_who, $id, 'revoked by ' . $session_name); break;
        case 'rotate':
            $r = $ea_tech->rotateCredential($ea_who, $id); break;
        case 'retire':
            $r = $ea_tech->retire($ea_who, $id); break;
        case 'allow_reenroll':
            $r = $ea_tech->allowReenroll($ea_who, $id); break;
        case 'set_ring':
            $r = $ea_tech->setRing($ea_who, $id, (string) ($_POST['ring'] ?? '')); break;
        case 'clear_update_failures':
            $r = $ea_tech->clearUpdateFailures($ea_who, $id); break;
        case 'transfer':
            $r = $ea_tech->transfer($ea_who, $id, intval($_POST['client_id'] ?? 0), 0); break;
    }
    if ($r === null) {
        flash_alert('Nothing changed.', 'error');
        redirect();
    }
    ea_flash_result($r);
}

if (isset($_POST['add_agent_release'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_flash_result($ea_admin->addExternalRelease($ea_who, trim((string) ($_POST['version'] ?? '')), trim((string) ($_POST['url'] ?? '')), trim((string) ($_POST['sha256'] ?? '')),
        trim((string) ($_POST['min_version'] ?? '0.0.0')) ?: '0.0.0', (string) ($_POST['ring'] ?? 'stable'), ea_post_int('rollout_pct', 0, 100, 0), trim((string) ($_POST['notes'] ?? '')),
        ($_POST['os'] ?? 'windows') === 'linux' ? 'linux' : 'windows'));   // RivetCore rc.30: the platform the package is for (Core refuses anything but windows/linux)
}

if (isset($_POST['update_agent_release'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_flash_result($ea_admin->updateRelease($ea_who, intval($_POST['release_id'] ?? 0), ea_post_int('rollout_pct', 0, 100, 0), isset($_POST['active'])));
}

if (isset($_POST['save_mesh_settings']) || isset($_POST['test_mesh'])) {
    validateCSRFToken($_POST['csrf_token']);
    $in = [];
    foreach (['mesh_url', 'mesh_domain', 'mesh_account_template', 'mesh_policy', 'mesh_token_ttl_s', 'mesh_login_key'] as $k) {
        if (isset($_POST[$k])) {
            $in[$k] = is_string($_POST[$k]) ? $_POST[$k] : '';
        }
    }
    $in['mesh_enabled'] = isset($_POST['mesh_enabled']) ? 1 : 0;
    // RivetCore 1.0.0-rc.12: the install settings of the optional MeshCentral agent ride along when the form carries them (mesh_install_fields). Core validates them first and writes
    // NOTHING when any is invalid; the refusal is shown in the MeshCentral card with what the person typed put back. The pin is never filled in by this handler.
    require_once dirname(__DIR__, 2) . '/includes/rmm_mesh_admin.php';
    require_once dirname(__DIR__, 2) . '/includes/rmm_scale_admin.php';   // rivetRmmScaleMsg()
    [$ea_mesh_fields, $ea_mesh_errors, $ea_mesh_old] = rivetRmmMeshInstallRead($_POST);
    if ($ea_mesh_errors !== []) {
        rivetRmmScaleMsg('mesh', 'error', implode(' ', $ea_mesh_errors), $ea_mesh_old);
        redirect('settings_endpoint_agent.php#mesh');
    }
    $r = $ea_admin->saveMesh($ea_who, $in + $ea_mesh_fields, isset($_POST['test_mesh']));
    $rmm->syncState();   // the remote sub-switch follows mesh_enabled
    if (!$r->ok && $r->code === 'invalid' && $ea_mesh_old !== []) {
        rivetRmmScaleMsg('mesh', 'error', $r->message, $ea_mesh_old);
        redirect('settings_endpoint_agent.php#mesh');
    }
    // RivetCore 1.0.0-rc.15: Core saved anyway but has something to say (today: a pasted download address for a host other than the saved MeshCentral address). Show it in the Mesh card.
    $ea_mesh_warnings = $r->ok && is_array($r->data['warnings'] ?? null) ? array_values(array_filter($r->data['warnings'], 'is_string')) : [];
    if ($ea_mesh_warnings !== []) {
        rivetRmmScaleMsg('mesh', 'warning', 'Saved, with a warning: ' . implode(' ', $ea_mesh_warnings));
        flash_alert(nullable_htmlentities($r->message), 'success');
        redirect('settings_endpoint_agent.php#mesh');
    }
    ea_flash_result($r);
}

// RivetCore 1.0.0-rc.12: "Read it from the server". Connects to the SAVED MeshCentral address through the network policy and only PROPOSES a pin (trust on first use): the
// proposal is shown once on the next page load, and nothing is saved by this request (no setting, no field).
if (isset($_POST['probe_mesh_pin'])) {
    validateCSRFToken($_POST['csrf_token']);
    $r = $rmm->remoteActions()->updateMeshSettings($ea_who, ['probe_pin' => true]);
    $_SESSION['rmm_mesh_pin_probe'] = $r->ok && is_array($r->data['pin_probe'] ?? null) ? $r->data['pin_probe'] : ['ok' => false, 'error' => $r->ok ? 'The certificate could not be read.' : $r->message];
    redirect('settings_endpoint_agent.php#mesh');
}

// ================================================================================================================================================================
// RivetCore 1.0.0-rc.11: remote tools, file transfer, log collection, scale settings, partitioning and the external metric store. Core validates, authorizes and
// audits (RemoteActions::updateSettings, RmmSettings::update through RmmAdmin::saveSettings); this file only reads the form, shows Core's refusal text in the card
// it belongs to (an aria-live region, kept after the redirect) and keeps what the person typed when something was refused. Only values that changed are written.
// ================================================================================================================================================================

require_once dirname(__DIR__, 2) . '/includes/rmm_scale_admin.php';

use RivetCore\Rmm\Authz\RmmAbility;

/** Go back to a card on the settings page. */
function ea_scale_back(string $anchor): void
{
    redirect('settings_endpoint_agent.php#' . $anchor);
}

/** Lines of a textarea: trimmed, empty ones dropped. @return list<string> */
function ea_scale_lines($v): array
{
    $out = [];
    foreach (preg_split('/\R/', is_string($v) ? $v : '') ?: [] as $l) {
        $l = trim($l);
        if ($l !== '') {
            $out[] = $l;
        }
    }

    return $out;
}

/** A whole number from the form, or null (and an error in $errors) when it is not one. Nothing is clamped: Core's range message is what the person should see. */
function ea_scale_whole(string $key, string $label, array &$errors, ?int $default = null): ?int
{
    $v = $_POST[$key] ?? null;
    if ($v === null || (is_string($v) && trim($v) === '')) {
        return $default;
    }
    if (is_string($v) && preg_match('/^\s*-?\d{1,12}\s*$/', $v) === 1) {
        return (int) trim($v);
    }
    $errors[] = $label . ' must be a whole number.';

    return null;
}

/** A number-plus-unit field (name and name_unit) as a whole number of base units, or null with an error. @param array<string,int> $units */
function ea_scale_unit_whole(string $key, string $label, array $units, array &$errors): ?int
{
    $v = $_POST[$key] ?? null;
    if (!is_string($v) || trim($v) === '') {
        return null;
    }
    $unit = (string) ($_POST[$key . '_unit'] ?? '');
    if (!isset($units[$unit]) || preg_match('/^\s*\d{1,9}(\.\d{1,3})?\s*$/', $v) !== 1) {
        $errors[] = $label . ' must be a number (for example 50) with a unit.';

        return null;
    }

    return (int) round((float) trim($v) * $units[$unit]);
}

/** The administrator check every write below makes on the server (Core repeats it for its own operations). */
function ea_scale_require_admin($rmm, int $userId, string $anchor): void
{
    $denied = $rmm->authorizer()->check($userId, RmmAbility::ADMIN, 0, false);
    if ($denied !== null) {
        rivetRmmScaleMsg($anchor, 'error', $denied);
        ea_scale_back($anchor);
    }
}

/** The limits an administrator stored (without the defaults), as the array RmmSettings::update() takes back. @return array<string,int> */
function ea_scale_stored_limits($rmm): array
{
    $raw = $rmm->settings()->get(true)['limits_json'] ?? null;
    $d = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];

    return is_array($d) ? $d : [];
}

// ---------------------------------------------------------------- Remote tools

if (isset($_POST['save_remote_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'remote-tools');
    $rmm->settings()->refresh();
    $msgs = [];
    $want = !empty($_POST['feature_remote_tools']);
    if ($want !== $rmm->settings()->features()['remote_tools']) {
        $r = $rmm->remoteActions()->updateSettings($ea_who, ['features' => ['remote_tools' => $want]]);
        if (!$r->ok) {
            rivetRmmScaleMsg('remote-tools', 'error', $r->message);
            ea_scale_back('remote-tools');
        }
        $msgs[] = 'Remote tools switched ' . ($want ? 'on.' : 'off.');
    }
    $lvl3 = !empty($_POST['remote_manage_lvl3']) ? 1 : 0;
    $beforeRow = mysqli_fetch_assoc(mysqli_query($mysqli, 'SELECT config_rmm_remote_manage_lvl3 AS v FROM settings WHERE company_id = 1')) ?: ['v' => 0];
    if ((int) $beforeRow['v'] !== $lvl3) {
        mysqli_query($mysqli, "UPDATE settings SET config_rmm_remote_manage_lvl3 = $lvl3 WHERE company_id = 1");
        rivetRmmForgetAccess();
        logAction('RMM', 'Settings Changed', "$session_name changed the remote tools setting (level 3 script users with remote access may use them: " . ($lvl3 ? 'yes' : 'no') . ')');
        $msgs[] = 'Level 3 setting saved.';
    }
    $rmm->syncState();
    rivetRmmScaleMsg('remote-tools', $msgs === [] ? 'info' : 'success', $msgs === [] ? 'No change to save.' : implode(' ', $msgs));
    ea_scale_back('remote-tools');
}

// ---------------------------------------------------------------- File transfer

if (isset($_POST['save_filetransfer_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'file-transfer');
    $rmm->settings()->refresh();
    $rs = $rmm->remoteSettings();
    $rs->refresh();
    $errors = [];
    $in = [];
    $old = ['allow_linux' => (string) ($_POST['allow_linux'] ?? ''), 'allow_windows' => (string) ($_POST['allow_windows'] ?? ''), 'feature_filetransfer' => !empty($_POST['feature_filetransfer']) ? 1 : 0,
        'transfer_max_bytes' => $_POST['transfer_max_bytes'] ?? '', 'transfer_max_bytes_unit' => $_POST['transfer_max_bytes_unit'] ?? '', 'transfer_ttl_s' => $_POST['transfer_ttl_s'] ?? '', 'transfer_ttl_s_unit' => $_POST['transfer_ttl_s_unit'] ?? '',
        'transfer_store_max_bytes' => $_POST['transfer_store_max_bytes'] ?? '', 'transfer_store_max_bytes_unit' => $_POST['transfer_store_max_bytes_unit'] ?? ''];
    $want = !empty($_POST['feature_filetransfer']);
    if ($want !== $rmm->settings()->features()['filetransfer']) {
        $in['features'] = ['filetransfer' => $want];
        if ($want) {
            $in['accept_filetransfer_risk'] = !empty($_POST['accept_filetransfer_risk']);
        }
    }
    $allow = ['linux' => ea_scale_lines($_POST['allow_linux'] ?? ''), 'windows' => ea_scale_lines($_POST['allow_windows'] ?? '')];
    if ($allow !== $rs->allowRoots()) {
        $in['transfer_allow'] = $allow;
    }
    $limits = [];
    $bytes = ['KB' => 1024, 'MB' => 1048576, 'GB' => 1073741824];
    foreach (['transfer_max_bytes' => ['The largest file', $bytes], 'transfer_ttl_s' => ['How long a transfer is kept', ['minutes' => 60, 'hours' => 3600, 'days' => 86400]],
        'transfer_store_max_bytes' => ['The space for stored transfers', $bytes]] as $k => [$label, $units]) {
        $v = ea_scale_unit_whole($k, $label, $units, $errors);
        if ($v !== null && $v !== $rs->limits()[$k]) {
            $limits[$k] = $v;
        }
    }
    if ($limits !== []) {
        $in['limits'] = $limits;
    }
    if ($errors !== []) {
        rivetRmmScaleMsg('file-transfer', 'error', implode(' ', $errors), $old);
        ea_scale_back('file-transfer');
    }
    if ($in === []) {
        rivetRmmScaleMsg('file-transfer', 'info', 'No change to save.');
        ea_scale_back('file-transfer');
    }
    $r = $rmm->remoteActions()->updateSettings($ea_who, $in);
    $rmm->syncState();
    if (!$r->ok) {
        rivetRmmScaleMsg('file-transfer', 'error', $r->message, $old);
    } else {
        $bits = [];
        if (isset($in['features'])) {
            $bits[] = 'File transfer switched ' . ($want ? 'on' : 'off');
        }
        if (isset($in['transfer_allow'])) {
            $bits[] = 'allowed folders saved';
        }
        if (isset($in['limits'])) {
            $bits[] = 'limits saved';
        }
        rivetRmmScaleMsg('file-transfer', 'success', ucfirst(implode(', ', $bits)) . '.');
    }
    ea_scale_back('file-transfer');
}

if (isset($_POST['create_transfer_folder'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'file-transfer');
    $r = rivetRmmTransferDirCreate();
    logAction('RMM', 'Settings Changed', "$session_name asked to create the file transfer folder: " . ($r['ok'] ? ($r['created'] ? 'created' : 'already there') : 'refused'));
    rivetRmmScaleMsg('file-transfer', $r['ok'] ? 'success' : 'error', $r['message']);
    ea_scale_back('file-transfer');
}

// ---------------------------------------------------------------- Log collection

if (isset($_POST['save_logs_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'log-collection');
    $rmm->settings()->refresh();
    $rs = $rmm->remoteSettings();
    $rs->refresh();
    $errors = [];
    $in = [];
    $win = [];
    $lin = [];
    $winRows = [];
    $linRows = [];
    foreach (is_array($_POST['log_win'] ?? null) ? $_POST['log_win'] : [] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $ch = trim((string) ($row['channel'] ?? ''));
        $levels = array_values(array_filter(array_map('strval', is_array($row['levels'] ?? null) ? $row['levels'] : [])));
        $ids = [];
        foreach (preg_split('/[\s,;]+/', (string) ($row['event_ids'] ?? '')) ?: [] as $t) {
            if ($t !== '') {
                $ids[] = ctype_digit($t) && strlen($t) < 8 ? (int) $t : $t;
            }
        }
        $contains = ea_scale_lines($row['contains'] ?? '');
        $winRows[] = ['channel' => $ch, 'levels' => $levels, 'event_ids' => (string) ($row['event_ids'] ?? ''), 'contains' => (string) ($row['contains'] ?? '')];
        if ($ch === '') {
            continue;
        }
        $win[] = ['kind' => 'eventlog', 'channel' => $ch, 'levels' => $levels === [] ? ['critical', 'error', 'warning'] : $levels, 'event_ids' => $ids, 'contains' => $contains];
    }
    foreach (is_array($_POST['log_lin'] ?? null) ? $_POST['log_lin'] : [] as $row) {
        if (!is_array($row)) {
            continue;
        }
        $units = preg_split('/[\s,;]+/', trim((string) ($row['units'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $idents = preg_split('/[\s,;]+/', trim((string) ($row['identifiers'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $contains = ea_scale_lines($row['contains'] ?? '');
        $min = (string) ($row['min_level'] ?? 'warning');
        $linRows[] = ['units' => (string) ($row['units'] ?? ''), 'identifiers' => (string) ($row['identifiers'] ?? ''), 'min_level' => $min, 'contains' => (string) ($row['contains'] ?? ''), 'keep' => !empty($row['keep']) ? 1 : 0];
        if ($units === [] && $idents === [] && $contains === [] && empty($row['keep'])) {
            continue;
        }
        $lin[] = ['kind' => 'journal', 'units' => $units, 'identifiers' => $idents, 'min_level' => $min, 'contains' => $contains];
    }
    // RivetCore 1.0.0-rc.54: the compliance-baseline preset checklist. Only ids from SecurityLogPresets::catalog() are accepted; an empty posted list is a
    // valid explicit choice ("none"), which is why 'presets' is always included below (never gated on "did anything change").
    $wasChosen = $rs->logPresetsChosen();
    $postedPresets = array_values(array_intersect(array_map('strval', is_array($_POST['presets'] ?? null) ? $_POST['presets'] : []), \RivetCore\Rmm\Logs\SecurityLogPresets::ids()));
    $old = ['feature_logs' => !empty($_POST['feature_logs']) ? 1 : 0, 'win' => $winRows, 'lin' => $linRows, 'presets' => $postedPresets];
    foreach (['logs_retention_days', 'logs_device_max_rows', 'logs_fleet_max_rows', 'logs_rate_per_min', 'logs_interval_s'] as $k) {
        $old[$k] = $_POST[$k] ?? '';
    }
    $want = !empty($_POST['feature_logs']);
    if ($want !== $rmm->settings()->features()['logs']) {
        $in['features'] = ['logs' => $want];
        if ($want) {
            $in['accept_logs_storage'] = !empty($_POST['accept_logs_storage']);
            // First enable (RivetCore 1.0.0-rc.54 compliance baseline): while nobody has ever chosen presets, ask Core to store the baseline if this save
            // does not already choose one. Never sent once a choice exists, and this never turns the switch on by itself (the admin already did, above).
            if (!$wasChosen) {
                $in['compliance_baseline_if_unset'] = true;
            }
        }
    }
    $sources = ['linux' => $lin, 'windows' => $win, 'presets' => $postedPresets];
    $curSources = ['linux' => $rs->logSources('linux'), 'windows' => $rs->logSources('windows'), 'presets' => $rs->logPresets()];
    if (json_encode($sources) !== json_encode($curSources)) {
        $in['logs_collect'] = $sources;
    }
    $limits = [];
    $labels = ['logs_retention_days' => 'Keep entries for (days)', 'logs_device_max_rows' => 'Entries kept per device', 'logs_fleet_max_rows' => 'Entries kept for the whole fleet',
        'logs_rate_per_min' => 'Entries one device may send per minute', 'logs_interval_s' => 'How often a device sends (seconds)'];
    foreach ($labels as $k => $label) {
        $v = ea_scale_whole($k, $label, $errors);
        if ($v !== null && $v !== $rs->limits()[$k]) {
            $limits[$k] = $v;
        }
    }
    if ($limits !== []) {
        $in['limits'] = $limits;
    }
    if ($errors !== []) {
        rivetRmmScaleMsg('log-collection', 'error', implode(' ', $errors), $old);
        ea_scale_back('log-collection');
    }
    if ($in === []) {
        rivetRmmScaleMsg('log-collection', 'info', 'No change to save.');
        ea_scale_back('log-collection');
    }
    $r = $rmm->remoteActions()->updateSettings($ea_who, $in);
    $rmm->syncState();
    if (!$r->ok) {
        rivetRmmScaleMsg('log-collection', 'error', $r->message, $old);
    } else {
        $bits = [];
        if (isset($in['features'])) {
            $bits[] = 'Log collection switched ' . ($want ? 'on' : 'off');
        }
        if (isset($in['logs_collect'])) {
            $bits[] = 'sources saved';
        }
        if (isset($in['limits'])) {
            $bits[] = 'limits saved';
        }
        rivetRmmScaleMsg('log-collection', 'success', ucfirst(implode(', ', $bits)) . '.');
    }
    ea_scale_back('log-collection');
}

if (isset($_POST['apply_log_preset_baseline'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'log-collection');
    $rmm->settings()->refresh();
    $rmm->remoteSettings()->refresh();
    $logsOn = !empty($rmm->settings()->features()['logs']);
    $before = $rmm->remoteSettings()->logPresets();
    $r = $rmm->remoteActions()->applyLogPresetBaseline($ea_who);
    $rmm->syncState();
    if (!$r->ok) {
        rivetRmmScaleMsg('log-collection', 'error', $r->message);
    } else {
        $after = (array) ($r->data['logs_collect']['presets'] ?? []);
        $added = array_values(array_diff($after, $before));
        $msg = $added === [] ? 'The compliance baseline was already fully chosen; nothing to add.' : 'Added to the chosen presets: ' . implode(', ', $added) . '.';
        if (!$logsOn) {
            $msg .= ' Log collection is still off, so nothing is collected yet; turn the switch on above when you are ready.';
        }
        rivetRmmScaleMsg('log-collection', 'success', $msg);
    }
    ea_scale_back('log-collection');
}

// ---------------------------------------------------------------- Scale settings (cache, ingest, herd control, check touch, partition shape)

if (isset($_POST['save_scale_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'scale');
    $rmm->settings()->refresh();
    $cur = $rmm->settings()->limits();
    $errors = [];
    $want = [];
    $labels = ['cache_fresh_s' => 'Cache fresh time', 'cache_stale_s' => 'Cache extra stale time', 'ingest_max_running' => 'Most ingest jobs running at once', 'ingest_batch' => 'Ingest jobs per worker pass',
        'check_touch_s' => 'Check "last seen" refresh', 'partition_span_days' => 'Days per partition', 'partition_ahead' => 'Partitions created ahead',
        'warm_start_pct' => 'Warm start share', 'warm_quiet_s' => 'Warm start quiet gap', 'warm_start_s' => 'Warm start length', 'client_bucket_burst' => 'Client burst', 'client_bucket_per_min' => 'Client check-ins per minute'];
    $old = [];
    foreach ($labels as $k => $label) {
        $old[$k] = $_POST[$k] ?? '';
        $v = ea_scale_whole($k, $label, $errors);
        if ($v !== null) {
            $want[$k] = $v;
        }
    }
    $old['warm_on'] = !empty($_POST['warm_on']) ? 1 : 0;
    $old['bucket_on'] = !empty($_POST['bucket_on']) ? 1 : 0;
    if (isset($_POST['warm_on']) || isset($_POST['herd_form'])) {
        if (!$old['warm_on']) {
            $want['warm_start_s'] = 0;
            unset($want['warm_start_pct'], $want['warm_quiet_s']);
        } elseif (($want['warm_start_s'] ?? 0) <= 0) {
            $want['warm_start_s'] = 600;
        }
        if (!$old['bucket_on']) {
            $want['client_bucket_burst'] = 0;
            $want['client_bucket_per_min'] = 0;
        } else {
            $sg = rivetRmmScaleBucketSuggestion($mysqli, (int) ($rmm->settings()->get()['check_in_interval_s'] ?? 300));
            if (($want['client_bucket_per_min'] ?? 0) <= 0) {
                $want['client_bucket_per_min'] = $sg['per_min'];
            }
            if (($want['client_bucket_burst'] ?? 0) <= 0) {
                $want['client_bucket_burst'] = $sg['burst'];
            }
        }
    }
    if ($errors !== []) {
        rivetRmmScaleMsg('scale', 'error', implode(' ', $errors), $old);
        ea_scale_back('scale');
    }
    $changed = array_filter($want, static fn ($v, $k) => ($cur[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH);
    if ($changed === []) {
        rivetRmmScaleMsg('scale', 'info', 'No change to save.');
        ea_scale_back('scale');
    }
    $r = $ea_admin->saveSettings($ea_who, ['limits_json' => array_merge(ea_scale_stored_limits($rmm), $changed)]);
    if (!$r->ok) {
        rivetRmmScaleMsg('scale', 'error', $r->message, $old);
        ea_scale_back('scale');
    }
    $rmm->syncState();
    logAction('RMM', 'Settings Changed', "$session_name changed the RMM scale settings (" . implode(', ', array_map(static fn ($k, $v) => "$k=$v", array_keys($changed), $changed)) . ')');
    rivetRmmScaleMsg('scale', 'success', 'Scale settings saved (' . count($changed) . ' value' . (count($changed) === 1 ? '' : 's') . ' changed).');
    ea_scale_back('scale');
}

// ---------------------------------------------------------------- Partitioning

// MariaDB-only (RivetCore 1.0.0-rc.39/40 UPGRADING.md): PostgreSQL manages its own partitions via
// housekeeping, so probing/converting/disabling MariaDB's time-partitioning tool makes no sense once the
// hot tables are on PostgreSQL. Refused here, not just hidden in the UI (a stale page tab, or anyone who
// crafts the POST directly, must not be able to run a MariaDB-specific DDL tool against the wrong store).
if (isset($_POST['partition_probe']) || isset($_POST['partition_enable']) || isset($_POST['partition_disable'])) {
    if ($rmm->settings()->dataStore() !== \RivetCore\Rmm\Store\RmmDataStoreKind::MARIADB) {
        validateCSRFToken($_POST['csrf_token']);
        rivetRmmScaleMsg('partitioning', 'error', 'The data store is PostgreSQL - MariaDB\'s own partitioning tool does not apply. PostgreSQL manages its own partitions.');
        ea_scale_back('partitioning');
    }
}

if (isset($_POST['partition_probe'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'partitioning');
    $probe = $rmm->partitions()->probe();   // really creates, partitions and drops a one-column scratch table; nothing else is touched
    $w = rivetRmmScaleProbeWords($probe);
    rivetRmmScaleMsg('partitioning', $w['can'] || $w['all'] ? 'success' : 'warning', $w['summary']);
    ea_scale_back('partitioning');
}

if (isset($_POST['partition_enable'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'partitioning');
    if (empty($_POST['confirm_partition'])) {
        rivetRmmScaleMsg('partitioning', 'error', 'Tick the box to confirm that you understand the table is copied once and writers wait while it is. Nothing was changed.');
        ea_scale_back('partitioning');
    }
    $probe = $rmm->partitions()->probe();   // always asked again: the answer on the screen may be old
    $w = rivetRmmScaleProbeWords($probe);
    if ($w['all']) {
        rivetRmmScaleMsg('partitioning', 'info', 'Every history table is already partitioned.');
        ea_scale_back('partitioning');
    }
    if (!$w['can']) {
        rivetRmmScaleMsg('partitioning', 'error', 'Not enabled. ' . $w['summary']);
        ea_scale_back('partitioning');
    }
    @set_time_limit(0);
    ignore_user_abort(true);
    $lim = $rmm->settings()->limits();
    // RivetMSP writes all three history tables, so each one that can be converted is converted now (one at a time, each under Core's named lock); one that cannot is left
    // as it is and named in the answer. Housekeeping then keeps the partitions of every table that is partitioned.
    $done = [];
    $failed = [];
    $kept = [];
    foreach ($w['tables'] as $tbl => $tw) {
        if ($tw['state'] === 'convertible') {
            $c = $rmm->partitions()->convert($tbl, (int) $lim['partition_span_days'], (int) $lim['partition_ahead']);
            if ($c['ok']) {
                $done[] = $tw['label'];
            } else {
                $failed[] = $tw['label'] . ': ' . $c['message'];
            }
        } elseif ($tw['state'] !== 'partitioned') {
            $kept[] = $tw['label'];
        }
    }
    $rmm->partitions()->probe();   // so the answer kept for the page says "already done" instead of the one from before the copy
    if ($done === []) {
        logAction('RMM', 'Settings Changed', "$session_name tried to enable table partitioning: failed");
        rivetRmmScaleMsg('partitioning', 'error', 'No table could be converted: ' . implode(' ', $failed) . ' Nothing was switched on.');
        ea_scale_back('partitioning');
    }
    $r = $ea_admin->saveSettings($ea_who, ['limits_json' => array_merge(ea_scale_stored_limits($rmm), ['partitioning' => 1])]);
    logAction('RMM', 'Settings Changed', "$session_name enabled table partitioning (" . implode(', ', $done) . ')');
    rivetRmmScaleMsg('partitioning', $r->ok && $failed === [] ? 'success' : 'warning', 'Partitioning is on. Converted: ' . implode(', ', $done) . '.'
        . ($failed !== [] ? ' Not converted: ' . implode(' ', $failed) : '') . ($kept !== [] ? ' Left as plain tables: ' . implode(', ', $kept) . '.' : '') . ($r->ok ? '' : ' The setting itself was not saved: ' . $r->message));
    ea_scale_back('partitioning');
}

if (isset($_POST['partition_disable'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'partitioning');
    $r = $ea_admin->saveSettings($ea_who, ['limits_json' => array_merge(ea_scale_stored_limits($rmm), ['partitioning' => 0])]);
    logAction('RMM', 'Settings Changed', "$session_name turned off automatic table partitioning");
    rivetRmmScaleMsg('partitioning', $r->ok ? 'success' : 'error', $r->ok ? 'Automatic partitioning is off. Tables that are already partitioned stay partitioned and keep being maintained; see the note below to convert one back.' : $r->message);
    ea_scale_back('partitioning');
}

// ---------------------------------------------------------------- External metric store

if (isset($_POST['save_extstore'])) {
    validateCSRFToken($_POST['csrf_token']);
    ea_scale_require_admin($rmm, (int) $session_user_id, 'ext-store');
    $flags = rivetRmmExtStoreFlags($mysqli);
    $enabled = !empty($_POST['extstore_enabled']);
    $new = [];
    $errors = [];
    foreach (['write_url' => ['write', 'write address'], 'read_url' => ['read', 'read address']] as $f => [$flag, $label]) {
        $v = trim((string) ($_POST['extstore_' . $f] ?? ''));
        if (!empty($_POST['extstore_clear_' . $f])) {
            $new[$f] = null;
        } elseif ($v !== '') {
            $why = rivetRmmExtStoreUrlProblem($mysqli, $v);
            if ($why !== null) {
                $errors[] = 'The ' . $label . ' is not accepted: ' . $why;
            } else {
                $new[$f] = $v;
            }
        }
    }
    $tok = (string) ($_POST['extstore_token'] ?? '');
    if (!empty($_POST['extstore_clear_token'])) {
        $new['token'] = null;
    } elseif ($tok !== '') {
        if (strlen($tok) > 500 || preg_match('/[\x00-\x1f\x7f]/', $tok) === 1) {
            $errors[] = 'The token is too long or contains control characters.';
        } else {
            $new['token'] = $tok;
        }
    }
    $hasWrite = array_key_exists('write_url', $new) ? $new['write_url'] !== null : $flags['write'];
    if ($enabled && !$hasWrite && $errors === []) {
        $errors[] = 'The external store needs a write address before it can be switched on.';
    }
    if ($errors !== []) {
        rivetRmmScaleMsg('ext-store', 'error', implode(' ', $errors));
        ea_scale_back('ext-store');
    }
    $sets = ['config_rmm_extstore_enabled = ' . ($enabled ? 1 : 0)];
    foreach (['write_url' => 'config_rmm_extstore_write_url', 'read_url' => 'config_rmm_extstore_read_url', 'token' => 'config_rmm_extstore_token'] as $f => $col) {
        if (array_key_exists($f, $new)) {
            $sets[] = "$col = " . ($new[$f] === null ? 'NULL' : "'" . mysqli_real_escape_string($mysqli, encryptSetting($new[$f])) . "'");
        }
    }
    $changed = $enabled !== $flags['enabled'] || count($sets) > 1;
    if (!$changed) {
        rivetRmmScaleMsg('ext-store', 'info', 'No change to save.');
        ea_scale_back('ext-store');
    }
    mysqli_query($mysqli, 'UPDATE settings SET ' . implode(', ', $sets) . ' WHERE company_id = 1');
    $what = [];
    foreach (['write_url' => 'write address', 'read_url' => 'read address', 'token' => 'token'] as $f => $label) {
        if (array_key_exists($f, $new)) {
            $what[] = $label . ($new[$f] === null ? ' removed' : ' replaced');
        }
    }
    logAction('RMM', 'Settings Changed', "$session_name changed the external metric store settings (" . ($enabled ? 'on' : 'off') . ($what ? '; ' . implode(', ', $what) : '') . '; values are not logged)');
    rivetRmmScaleMsg('ext-store', 'success', 'External metric store settings saved (' . ($enabled ? 'switched on' : 'switched off') . '). Run "Test connection" to check them.');
    ea_scale_back('ext-store');
}

if (isset($_POST['test_extstore'])) {
    $json = stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false;
    $okToken = is_string($_POST['csrf_token'] ?? null) && hash_equals($_POST['csrf_token'], (string) $_SESSION['csrf_token']);
    $denied = $okToken ? $rmm->authorizer()->check((int) $session_user_id, RmmAbility::ADMIN, 0, false) : 'The page security token is no longer valid. Reload the page and try again.';
    if ($denied !== null) {
        if ($json) {
            http_response_code($okToken ? 403 : 400);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'status' => 'denied', 'message' => $denied]);
            exit;
        }
        $okToken ? ea_scale_require_admin($rmm, (int) $session_user_id, 'ext-store') : validateCSRFToken('');
    }
    // What is typed is tested; what is left empty falls back to the saved value (which is never sent to the browser).
    $saved = rivetRmmExtStoreStored($mysqli);
    $w = trim((string) ($_POST['extstore_write_url'] ?? ''));
    $rd = trim((string) ($_POST['extstore_read_url'] ?? ''));
    $tk = (string) ($_POST['extstore_token'] ?? '');
    $res = rivetRmmExtStoreTest($mysqli, $w !== '' ? $w : $saved['write'], $rd !== '' ? $rd : ($w !== '' ? '' : $saved['read']), $tk !== '' ? $tk : $saved['token']);
    logAction('RMM', 'Settings Changed', "$session_name tested the external metric store connection: " . $res['status']);
    if ($json) {
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        echo json_encode($res);
        exit;
    }
    rivetRmmScaleMsg('ext-store', $res['ok'] ? 'success' : 'error', $res['message']);
    ea_scale_back('ext-store');
}
// ---------------------------------------------------------------- Agent updates (26.10.28): the public agent releases on GitHub (includes/rmm_agent_feed.php)
// Administrators only (the administration area, and the explicit ability check below), CSRF on every write. GitHub is contacted only through RivetMsp\AgentFeed\FeedHttp
// (GitHub hosts over https, size caps, time limits, no redirect off those hosts). Publishing stores nothing before the file's SHA-256 matches the release checksums, and then uses
// RmmAdmin::uploadBinary() / uploadMsiTemplate(), the code of the upload form, which authorizes and audits.
require_once dirname(__DIR__, 2) . '/includes/rmm_agent_feed.php';
require_once dirname(__DIR__, 2) . '/includes/rmm_agent_build.php';   // 26.10.31: Build a new version

// ---------------------------------------------------------------- Build on my build host (26.10.33; includes/rmm_agent_localbuild.php)
// Administrators only, CSRF on every write. Every id is cast to an integer and looked up; a token is created here, kept in the session for ONE page view and never logged.
require_once dirname(__DIR__, 2) . '/includes/rmm_agent_localbuild.php';
$bhKeys = ['agent_bh_add', 'agent_bh_enable', 'agent_bh_disable', 'agent_bh_rotate', 'agent_bh_delete', 'agent_bh_request', 'agent_bh_cancel', 'agent_bh_publish'];
if (array_filter($bhKeys, static fn (string $k): bool => isset($_POST[$k])) !== []) {
    validateCSRFToken($_POST['csrf_token'] ?? '');
    ea_scale_require_admin($rmm, (int) $session_user_id, 'agent-updates');
    $feed = new \RivetMsp\AgentFeed\Feed($mysqli);
    $lb = \RivetMsp\AgentFeed\rivetLocalBuild($mysqli, $rmm);
    if (!$feed->ready() || !$lb->ready()) {
        rivetRmmScaleMsg('agent-updates', 'error', 'Run the database update first (DB 2.6.99).');
        ea_scale_back('agent-localbuild');
    }
    $bhId = is_string($_POST['bh_id'] ?? null) && ctype_digit($_POST['bh_id']) && strlen($_POST['bh_id']) < 10 ? (int) $_POST['bh_id'] : 0;
    $bhJob = is_string($_POST['bh_job'] ?? null) && ctype_digit($_POST['bh_job']) && strlen($_POST['bh_job']) < 10 ? (int) $_POST['bh_job'] : 0;
    $res = ['ok' => false, 'message' => 'Nothing was done.'];
    if (isset($_POST['agent_bh_add'])) {
        $res = $lb->addHost(is_string($_POST['bh_name'] ?? null) ? $_POST['bh_name'] : '', (int) $session_user_id);
        if ($res['ok']) {
            $_SESSION['rmm_bh_token'] = ['name' => trim((string) $_POST['bh_name']), 'token' => $res['token'], 'at' => time(), 'rotated' => false];
            $res['message'] = 'The build host was added. Copy its token below: it is shown once.';
        }
    } elseif (isset($_POST['agent_bh_rotate'])) {
        $res = $lb->rotate($bhId);
        if ($res['ok']) {
            $_SESSION['rmm_bh_token'] = ['name' => (string) ($lb->host($bhId)['host_name'] ?? ''), 'token' => $res['token'], 'at' => time(), 'rotated' => true];
            $res['message'] = 'A new token was created. Copy it below: it is shown once, and the old one no longer works.';
        }
    } elseif (isset($_POST['agent_bh_enable']) || isset($_POST['agent_bh_disable'])) {
        $res = $lb->setEnabled($bhId, isset($_POST['agent_bh_enable']));
    } elseif (isset($_POST['agent_bh_delete'])) {
        $res = $lb->deleteHost($bhId);
    } elseif (isset($_POST['agent_bh_cancel'])) {
        $res = $lb->cancel($bhJob, (string) $session_name);
    } elseif (isset($_POST['agent_bh_publish'])) {
        $denied = $rmm->authorizer()->check((int) $session_user_id, \RivetCore\Rmm\Authz\RmmAbility::BINARY_PUBLISH, 0, false);
        if ($denied !== null) {
            $res = ['ok' => false, 'message' => $denied];
        } else {
            @set_time_limit(600);
            $res = $lb->publish($bhJob, \RivetMsp\AgentFeed\rivetLocalBuildPublisher($rmm, $ea_who, (int) $session_user_id));
        }
    } else {
        $kind = is_string($_POST['bh_ref_kind'] ?? null) ? $_POST['bh_ref_kind'] : 'main';
        $ref = $kind === 'tag' ? trim(is_string($_POST['bh_ref_tag'] ?? null) ? $_POST['bh_ref_tag'] : '') : 'main';
        $feed->refresh(false, 6);
        $cache = $feed->cached();
        $bg = (new \RivetMsp\AgentFeed\Build($feed))->display();
        $res = $lb->request(is_string($_POST['bh_version'] ?? null) ? $_POST['bh_version'] : '', [
            'auto' => ($_POST['bh_auto'] ?? '') === '1', 'ring' => is_string($_POST['bh_ring'] ?? null) ? $_POST['bh_ring'] : '', 'pct' => ea_post_int('bh_pct', 0, 100, 10),
            'activate' => ($_POST['bh_activate'] ?? '') === '1', 'msi' => true, 'ref' => $ref,
        ], (int) $session_user_id, (string) $session_name, $cache['items'] ?? [], $bg !== null && $bg['active'] ? (string) $bg['version'] : null, $feed->published()['highest']);
    }
    rivetRmmScaleMsg('agent-updates', $res['ok'] ? 'success' : 'error', (string) $res['message']);
    ea_scale_back('agent-localbuild');
}

if (isset($_POST['agent_feed_refresh']) || isset($_POST['agent_feed_settings']) || isset($_POST['publish_agent_release']) || isset($_POST['agent_build_token_save']) || isset($_POST['agent_build_token_test'])
    || isset($_POST['agent_build_token_remove']) || isset($_POST['agent_build_start'])) {
    validateCSRFToken($_POST['csrf_token'] ?? '');
    ea_scale_require_admin($rmm, (int) $session_user_id, 'agent-updates');
    $feed = new \RivetMsp\AgentFeed\Feed($mysqli);
    if (!$feed->ready()) {
        rivetRmmScaleMsg('agent-updates', 'error', 'Run the database update first (DB 2.6.98).');
        ea_scale_back('agent-updates');
    }

    if (isset($_POST['agent_feed_refresh'])) {
        $r = $feed->refresh(true);
        logAction('Endpoint Agent', 'Agent Releases Checked', "$session_name checked " . $feed->repo() . ' for agent releases: ' . ($r['ok'] ? 'ok' : 'failed') . ' (' . $r['message'] . ')');
        rivetRmmScaleMsg('agent-updates', $r['ok'] ? 'success' : ($r['rate_limited'] || $r['from_cache'] ? 'warning' : 'error'), $r['message']);
        ea_scale_back('agent-updates');
    }

    if (isset($_POST['agent_feed_settings'])) {
        $err = $feed->setRepo((string) ($_POST['feed_repo'] ?? ''));
        if ($err === null) {
            $feed->setBadge(($_POST['feed_badge'] ?? '') === '1');
            logAction('Endpoint Agent', 'Agent Feed Settings Changed', "$session_name set the agent release repository to " . $feed->repo() . ' (badge ' . ($feed->badgeOn() ? 'on' : 'off') . ')');
        }
        rivetRmmScaleMsg('agent-updates', $err === null ? 'success' : 'error', $err ?? 'Saved. Press Check for updates to read the releases.');
        ea_scale_back('agent-updates');
    }

    // 26.10.31: Build a new version. The token field is read once, stored encrypted and never echoed; nothing below puts it in a message, a log row or the page.
    if (isset($_POST['agent_build_token_save']) || isset($_POST['agent_build_token_test']) || isset($_POST['agent_build_token_remove']) || isset($_POST['agent_build_start'])) {
        $bld = new \RivetMsp\AgentFeed\Build($feed, static function (string $a, string $t) use ($session_name): void {
            logAction('Endpoint Agent', $a, ($a === 'Agent Build Token Tested' ? "$session_name: " : '') . $t);
        });
        if (isset($_POST['agent_build_token_save'])) {
            $tokIn = is_string($_POST['gh_token'] ?? null) ? $_POST['gh_token'] : '';
            unset($_POST['gh_token']);
            $err = $bld->saveToken($tokIn);
            unset($tokIn);
            if ($err === null) {
                logAction('Endpoint Agent', 'Agent Build Token Saved', "$session_name saved the GitHub build token for " . $feed->repo());
                $t = $bld->testToken();
                rivetRmmScaleMsg('agent-updates', $t['ok'] ? 'success' : 'warning', 'The token was saved (encrypted). ' . $t['message']);
            } else {
                rivetRmmScaleMsg('agent-updates', 'error', $err);
            }
        } elseif (isset($_POST['agent_build_token_remove'])) {
            $bld->removeToken();
            logAction('Endpoint Agent', 'Agent Build Token Removed', "$session_name removed the GitHub build token");
            rivetRmmScaleMsg('agent-updates', 'success', 'The token was removed.');
        } elseif (isset($_POST['agent_build_token_test'])) {
            $t = $bld->testToken();
            rivetRmmScaleMsg('agent-updates', $t['ok'] ? 'success' : 'error', $t['message']);
        } else {
            $ring = is_string($_POST['build_ring'] ?? null) ? $_POST['build_ring'] : '';
            $r = $bld->start(is_string($_POST['build_version'] ?? null) ? $_POST['build_version'] : '', (string) $session_name, [
                'auto' => ($_POST['build_auto'] ?? '') === '1', 'ring' => $ring, 'pct' => ea_post_int('build_pct', 0, 100, 10), 'activate' => ($_POST['build_activate'] ?? '') === '1', 'by_id' => (int) $session_user_id,
            ]);
            rivetRmmScaleMsg('agent-updates', $r['ok'] ? 'success' : 'error', $r['message']);
        }
        ea_scale_back('agent-updates');
    }

    // publish_agent_release
    $tag = is_string($_POST['tag'] ?? null) ? $_POST['tag'] : '';
    $ring = is_string($_POST['release_ring'] ?? null) ? $_POST['release_ring'] : '';
    $denied = $rmm->authorizer()->check((int) $session_user_id, RmmAbility::BINARY_PUBLISH, 0, false);
    if ($denied !== null) {
        rivetRmmScaleMsg('agent-updates', 'error', $denied);
        ea_scale_back('agent-updates');
    }
    @set_time_limit(600);
    $res = $feed->publish($ea_admin, $ea_who, $tag, [
        'ring' => in_array($ring, ['pilot', 'stable'], true) ? $ring : '',
        'pct' => ea_post_int('rollout_pct', 0, 100, 10),
        'activate' => ($_POST['activate'] ?? '') === '1',
        'max_bytes' => $rmm->binaryStore()->maxBytes(),
        'service_ready' => ($rmm->readModel()->settingsSummary()['service_base'] ?? null) !== null,
    ]);
    logAction('Endpoint Agent', 'Agent Release Downloaded', "$session_name published agent release $tag from " . $feed->repo() . ' (ring ' . ($ring !== '' ? $ring : 'none') . '): ' . ($res['ok'] ? 'ok' : 'not completely') . ' - ' . $res['message']);
    $_SESSION['rmm_feed_steps'] = $res['steps'];
    rivetRmmScaleMsg('agent-updates', $res['ok'] ? 'success' : 'error', $res['message']);
    ea_scale_back('agent-updates');
}

// ================================================================================================================================================================
// RivetCore 1.0.0-rc.40/41 RMM data store (phase 4 of #89; docs/rmm/POSTGRES.md section 13-15): Administration > RMM > Data store (includes/
// rmm_data_store_ui.php). Core's RivetCore\Rmm\Store\DataStoreSwitch / RmmStoreMigrator do every validation, connection test, authorization decision
// and audit entry (EndpointAudit, already wired into rivetRmmModule()); this file only reads the form, shows what they answer in the card it belongs
// to, and runs the LONG migration commands (migrate/resume/cutover/rollback/purge-old) as a job detached from this request (rivetRmmDsLaunchJob(),
// includes/rmm_data_store_ui.php) - never inside the web request, per POSTGRES.md section 14's own warning. Abort and the status poll are plain
// database reads/writes and run in-process.
// ================================================================================================================================================================
require_once dirname(__DIR__, 2) . '/includes/rmm_data_store_ui.php';

if (isset($_POST['rmm_ds_migrate_status'])) {
    // AJAX poll target for the progress panel. No CSRF needed (read-only), but still admin-only (admin/post.php's own gate).
    header('Content-Type: application/json');
    try {
        $m = $rmm->storeMigrator()->status();
        $active = $m !== null && in_array((string) $m['state'], ['copying', 'dual_write', 'verified', 'failed'], true);
        // Plain fields, not pre-rendered HTML: this page's own convention (js/rmm_scale.js's header comment) is that server text reaching the
        // client is written with textContent only, never innerHTML, so the JS builds the DOM itself from these.
        echo json_encode(['active' => $active, 'run' => $m === null ? null : ['state' => (string) $m['state'], 'from_store' => (string) $m['from_store'], 'to_store' => (string) $m['to_store'],
            'phase' => $m['phase'] ?? null, 'updated_at' => (string) $m['updated_at'], 'dual_faults' => (int) ($m['dual_faults'] ?? 0), 'last_error' => $m['last_error'] ?? null],
            'log' => rivetRmmDsJobLogTail(40)], JSON_UNESCAPED_SLASHES);
    } catch (\Throwable) {
        echo json_encode(['active' => false, 'run' => null, 'log' => '']);
    }
    exit;
}

if (isset($_POST['rmm_ds_test_connection'])) {
    validateCSRFToken($_POST['csrf_token']);
    header('Content-Type: application/json');
    $in = [];
    foreach (['host', 'port', 'database', 'user', 'password', 'sslmode', 'schema'] as $k) {
        if (isset($_POST[$k]) && is_string($_POST[$k]) && $_POST[$k] !== '') {
            $in[$k] = $k === 'port' ? (int) $_POST[$k] : $_POST[$k];
        }
    }
    // GAP-01/rc.48: the explicit, audit-logged "I accept an unencrypted connection" checkbox (see includes/rmm_data_store_ui.php).
    // DataStoreSwitch itself writes the audit row (rmm.data_store.insecure_transport_ack) only when it actually needed the override.
    if (($_POST[\RivetCore\Rmm\Store\DataStoreSwitch::ACK_INSECURE_KEY] ?? '') === '1') {
        $in[\RivetCore\Rmm\Store\DataStoreSwitch::ACK_INSECURE_KEY] = true;
    }
    try {
        $r = $rmm->dataStoreSwitch()->testConnection($in === [] ? null : $in);
    } catch (\Throwable) {
        $r = ['ok' => false, 'checks' => [['name' => 'error', 'ok' => false, 'message' => 'Unexpected error while testing the connection.']], 'warnings' => [], 'server_version' => null, 'timescale' => false, 'storage_mode' => null, 'schema' => ['exists' => false, 'pending' => []]];
    }
    echo json_encode($r, JSON_UNESCAPED_SLASHES);
    exit;
}

/** The connection fields of the Data store form, as DataStoreSwitch::saveConnection()/testConnection() expect them. Port is cast to int; a blank field (other than password, which is deliberately kept as '') is omitted so it falls back to the stored value. */
function ea_ds_conn_in(): array
{
    $in = [];
    foreach (['host', 'port', 'database', 'user', 'password', 'sslmode', 'schema'] as $k) {
        if (!isset($_POST[$k]) || !is_string($_POST[$k])) {
            continue;
        }
        if ($k !== 'password' && $_POST[$k] === '') {
            continue;
        }
        $in[$k] = $k === 'port' ? (int) $_POST[$k] : $_POST[$k];
    }
    // GAP-01/rc.48: the explicit, audit-logged "I accept an unencrypted connection" checkbox (see includes/rmm_data_store_ui.php).
    // DataStoreSwitch itself writes the audit row (rmm.data_store.insecure_transport_ack) only when it actually needed the override.
    if (($_POST[\RivetCore\Rmm\Store\DataStoreSwitch::ACK_INSECURE_KEY] ?? '') === '1') {
        $in[\RivetCore\Rmm\Store\DataStoreSwitch::ACK_INSECURE_KEY] = true;
    }

    return $in;
}

if (isset($_POST['rmm_ds_save_connection'])) {
    validateCSRFToken($_POST['csrf_token']);
    $in = ea_ds_conn_in();
    $errors = $rmm->dataStoreSwitch()->saveConnection($in);
    $old = $in;
    $old['password'] = '';   // never put the typed password back into the form, saved or refused
    // Show DataStoreSwitch's own error text verbatim: never re-worded or summarized.
    if ($errors !== []) {
        rivetRmmScaleMsg('data-store', 'error', implode(' ', $errors), $old);
    } else {
        rivetRmmScaleMsg('data-store', 'success', 'Connection settings saved.');
    }
    ea_scale_back('data-store');
}

// "Change password" (the Data store card's dedicated rotation action, separate from the general connection form's password field above):
// the new password is TESTED against the real, already-stored host/port/role/database/schema BEFORE it ever replaces the stored sealed
// value - DataStoreSwitch::saveConnection() is only reached once testConnection() has already said ok=true, so a wrong new password
// never overwrites a working credential. On success, an edition-owned audit row (who, when - never the value) is written so the card
// can show "Credential last changed" and its 90-day warning (DB 2.6.115, rmm_pg_credential_rotations; never a column on Core's own
// rmm_data_store_connection table). Never logs or echoes the typed value anywhere.
if (isset($_POST['rmm_ds_rotate_password'])) {
    validateCSRFToken($_POST['csrf_token']);
    $newPassword = isset($_POST['rotate_password']) && is_string($_POST['rotate_password']) ? $_POST['rotate_password'] : '';
    $stored = $rmm->dataStoreSwitch()->connectionSettings();
    if ($stored === null) {
        rivetRmmScaleMsg('data-store', 'error', 'Save a connection first.');
    } elseif ($newPassword === '') {
        rivetRmmScaleMsg('data-store', 'error', 'Enter the new password. This action never stores a blank password - to switch to no stored password (peer authentication), use the connection form above instead.');
    } else {
        // Same target the connection is already stored for: this action rotates the password, never the host/port/role/database/schema
        // (changing those is still the general "Save connection" form's job, and it already requires retyping the password itself).
        $testIn = ['host' => $stored['host'], 'port' => $stored['port'], 'database' => $stored['database'], 'user' => $stored['user'], 'sslmode' => $stored['sslmode'], 'schema' => $stored['schema'], 'password' => $newPassword];
        if ($stored['sslrootcert'] !== null) {
            $testIn['sslrootcert'] = $stored['sslrootcert'];
        }
        $test = $rmm->dataStoreSwitch()->testConnection($testIn);
        if ($test['ok'] !== true) {
            $failed = array_values(array_filter($test['checks'], static fn (array $c): bool => !$c['ok']));
            rivetRmmScaleMsg('data-store', 'error', 'The new password failed its connection test' . ($failed === [] ? '.' : ': ' . $failed[0]['message']) . ' The stored password was NOT changed.');
        } else {
            $errs = $rmm->dataStoreSwitch()->saveConnection($testIn);
            if ($errs !== []) {
                rivetRmmScaleMsg('data-store', 'error', implode(' ', $errs));
            } else {
                rivetRmmPgCredentialRecordRotation($mysqli, (string) $session_name, 'Password rotated via Administration > RMM > Data store.');
                $rmm->dataStoreSwitch()->testConnection();   // re-stamp tested_at/test_ok/server_version against the now-stored (new) password, so the card's "Last test" reflects it instead of showing stale/none
                rivetRmmScaleMsg('data-store', 'success', 'The new password was tested and saved.');
            }
        }
    }
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_switch_to']) && in_array($_POST['rmm_ds_switch_to'], \RivetCore\Rmm\Store\RmmDataStoreKind::ALL, true)) {
    validateCSRFToken($_POST['csrf_token']);
    $to = (string) $_POST['rmm_ds_switch_to'];
    $r = $rmm->dataStoreSwitch()->switchTo($to, ['acknowledge_no_data_move' => ($_POST['acknowledge_no_data_move'] ?? '') === '1', 'actor' => (string) $session_name]);
    if ($r['errors'] !== []) {
        rivetRmmScaleMsg('data-store', 'error', implode(' ', $r['errors']));
    } else {
        rivetRmmScaleMsg('data-store', 'success', $r['notice'] ?? ('The RMM data store is now ' . \RivetCore\Rmm\Store\DataStoreSwitch::label($to) . '.'));
    }
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_start']) || isset($_POST['rmm_ds_migrate_dry_run'])) {
    validateCSRFToken($_POST['csrf_token']);
    $to = ($_POST['rmm_ds_migrate_to'] ?? '') === 'mariadb' ? \RivetCore\Rmm\Store\RmmDataStoreKind::MARIADB : \RivetCore\Rmm\Store\RmmDataStoreKind::POSTGRES;
    $flags = ['--to=' . $to, '--actor=' . (string) $session_name];
    if (isset($_POST['rmm_ds_migrate_dry_run'])) {
        $flags[] = '--dry-run';
    }
    $started = rivetRmmDsLaunchJob($flags);
    rivetRmmScaleMsg('data-store', $started ? 'success' : 'error', $started
        ? (isset($_POST['rmm_ds_migrate_dry_run']) ? 'Dry run started in the background; refresh in a moment to see its result in the log below.' : 'Migration started in the background. This card polls its progress.')
        : 'Could not start the migration job (no PHP CLI binary was found, or proc_open is disabled on this server).');
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_resume'])) {
    validateCSRFToken($_POST['csrf_token']);
    $started = rivetRmmDsLaunchJob(['--to=' . (string) $rmm->settings()->dataStore(), '--resume', '--actor=' . (string) $session_name]);
    rivetRmmScaleMsg('data-store', $started ? 'success' : 'error', $started ? 'Resuming the migration in the background.' : 'Could not start the resume job.');
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_cutover'])) {
    validateCSRFToken($_POST['csrf_token']);
    $started = rivetRmmDsLaunchJob(['--to=' . (string) $rmm->settings()->dataStore(), '--resume', '--cutover', '--actor=' . (string) $session_name]);
    rivetRmmScaleMsg('data-store', $started ? 'success' : 'error', $started ? 'Cutting over in the background.' : 'Could not start the cut-over job.');
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_abort'])) {
    // A DB-row flag flip (RmmStoreMigrator::abort()): quick, safe to run inline. A still-running background job notices this cooperatively (it checks
    // the run's state between batches) and stops itself; nothing here kills a process by PID.
    validateCSRFToken($_POST['csrf_token']);
    try {
        $rmm->storeMigrator()->abort((string) $session_name);
        rivetRmmScaleMsg('data-store', 'success', 'Migration aborted. Rows already copied stay in the target store until you purge them.');
    } catch (\Throwable $e) {
        rivetRmmScaleMsg('data-store', 'error', $e->getMessage());
    }
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_rollback'])) {
    validateCSRFToken($_POST['csrf_token']);
    $started = rivetRmmDsLaunchJob(['--rollback', '--actor=' . (string) $session_name]);
    rivetRmmScaleMsg('data-store', $started ? 'success' : 'error', $started ? 'Rolling back in the background.' : 'Could not start the rollback job.');
    ea_scale_back('data-store');
}

if (isset($_POST['rmm_ds_migrate_purge'])) {
    validateCSRFToken($_POST['csrf_token']);
    if (($_POST['rmm_ds_purge_confirm'] ?? '') !== 'PURGE') {
        rivetRmmScaleMsg('data-store', 'error', 'Typed confirmation did not match "PURGE" - nothing was deleted.');
        ea_scale_back('data-store');
    }
    $started = rivetRmmDsLaunchJob(['--purge-old', '--yes', '--actor=' . (string) $session_name]);
    rivetRmmScaleMsg('data-store', $started ? 'success' : 'error', $started ? 'Purging the old store in the background.' : 'Could not start the purge job.');
    ea_scale_back('data-store');
}
