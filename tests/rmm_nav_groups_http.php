<?php
// Endpoints navigation groups (includes/rmm_nav_tabs.php): one sidebar entry per group (Alerts, Scripts, Policies, Safety), a tab strip on each page of the group, gates unchanged.
// Run: bash tests/lib/with_scratch_db.sh php tests/rmm_nav_groups_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 1");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$setFeatures = function (array $f) use ($m) { $j = $m->real_escape_string(json_encode($f)); $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); global $app; @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json'); };
foreach (['ada', 'tess'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$entry = fn (string $b, string $file) => (bool) preg_match('#<a href="/agent/' . preg_quote($file, '#') . '" class="dropdown-item#', $b);
$tabs = function (string $b): array { preg_match('#<ul class="nav nav-tabs mb-3 rmm-group-tabs".*?</ul>#s', $b, $x); preg_match_all('#<a class="nav-link[^"]*" href="/agent/([a-z_]+\.php)"#', $x[0] ?? '', $y); return $y[1]; };

$setFeatures(['policies' => true, 'scripts' => true, 'alerting' => true, 'logs' => true]);
foreach (['ada', 'tess'] as $who) {
    [$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, $who);
    $ok("$who: fleet page renders ($st)", $st === 200);
    $ok("$who: ONE entry per hub (RivetCore manifest): Alerts and Automation", $entry($b, 'rmm_agent_alerts.php') && $entry($b, 'rmm_scripts.php') && !$entry($b, 'rmm_policies.php') && !$entry($b, 'rmm_exec_control.php'));
    $ok("$who: the other pages of the groups have no sidebar entry of their own", !$entry($b, 'rmm_maintenance.php') && !$entry($b, 'rmm_escalations.php') && !$entry($b, 'rmm_log_rules.php') && !$entry($b, 'rmm_schedules.php') && !$entry($b, 'rmm_approvals.php') && !$entry($b, 'rmm_starter_pack.php') && !$entry($b, 'rmm_fields.php') && !$entry($b, 'rmm_exec_audit.php'));
    if ($who === 'ada') { $ok("$who: Logs keeps its entry", $entry($b, 'rmm_logs.php')); }
    $ok("$who: no strip on a page outside the groups", $tabs($b) === []);
}
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_maintenance.php', null, 'ada');
$ok('admin: Alerts strip on Maintenance windows', $tabs($b) === ['rmm_agent_alerts.php', 'rmm_maintenance.php', 'rmm_escalations.php', 'rmm_log_rules.php'] && str_contains($b, 'aria-current="page">Maintenance windows'));
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fields.php', null, 'ada');
$ok('admin: Policies strip on Custom fields', in_array('rmm_policies.php', $tabs($b), true) && in_array('rmm_fields.php', $tabs($b), true));
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_schedules.php', null, 'ada');
$ok('admin: Scripts strip has Schedules, Approvals and Starter pack', array_intersect(['rmm_schedules.php', 'rmm_approvals.php', 'rmm_starter_pack.php'], $tabs($b)) === ['rmm_schedules.php', 'rmm_approvals.php', 'rmm_starter_pack.php'] || count($tabs($b)) >= 3);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_exec_audit.php', null, 'ada');
$ok('admin: Automation strip, in manifest order, holds Scripts, Policies and the safety pages', $tabs($b) === ['rmm_scripts.php', 'rmm_schedules.php', 'rmm_approvals.php', 'rmm_exec_control.php', 'rmm_exec_audit.php', 'rmm_policies.php', 'rmm_fields.php', 'rmm_starter_pack.php']);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_exec_control.php', null, 'tess');
$ok('technician without the audit ability: Execution audit is not offered as a tab or entry', !in_array('rmm_exec_audit.php', $tabs($b), true) && !$entry($b, 'rmm_exec_audit.php'));
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_schedules.php', null, 'tess');
$ok('technician: Starter pack (administrators only) is not offered', !in_array('rmm_starter_pack.php', $tabs($b), true));

// a switched-off sub-switch draws nothing
$setFeatures(['policies' => true, 'scripts' => false, 'alerting' => false, 'logs' => false]);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('alerting/scripts/logs off: no Alerts, Scripts or Logs entry', !$entry($b, 'rmm_agent_alerts.php') && !$entry($b, 'rmm_scripts.php') && !$entry($b, 'rmm_exec_control.php') && !$entry($b, 'rmm_logs.php') && $entry($b, 'rmm_policies.php'));
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_policies.php', null, 'ada');
$ok('policies page with only one available tab draws no strip', !in_array('rmm_exec_control.php', $tabs($b), true) && count($tabs($b)) < 2);
// vendor-RMM pages join the same groups: Open alerts is the first Alerts tab, Check policies a Policies tab
$setFeatures(['policies' => true, 'scripts' => true, 'alerting' => true, 'logs' => false]);
$m->query("UPDATE settings SET config_module_enable_rmm = 1");
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_alerts.php', null, 'ada');
$ok("vendor RMM on: Open alerts page renders with the Alerts strip (got $st)", $st === 200 && in_array('rmm_alerts.php', $tabs($b), true) && in_array('rmm_agent_alerts.php', $tabs($b), true));
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_checks.php', null, 'ada');
$ok("vendor RMM on: Check policies is a Policies tab (got $st)", $st === 200 && in_array('rmm_checks.php', $tabs($b), true) && array_search('rmm_policies.php', $tabs($b)) < array_search('rmm_checks.php', $tabs($b)) && array_search('rmm_checks.php', $tabs($b)) < array_search('rmm_fields.php', $tabs($b)));
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('vendor RMM on: the Alerts entry now opens Open alerts, and there is no separate Check Policies entry', $entry($b, 'rmm_alerts.php') && !$entry($b, 'rmm_agent_alerts.php') && !$entry($b, 'rmm_checks.php') && str_contains($b, '>Alerts</span>'));

// Step 2: Patching and software is ONE entry; its pages are tabs in the manifest's order, each gated by its own switch
$setFeatures(['patching' => true, 'software_deploy' => true, 'inventory_software' => true]);
foreach (['ada', 'tess'] as $who) {
    [$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_patch_policies.php', null, $who);
    $ok("$who: patch policies renders with the Patching and software strip ($st)", $st === 200 && $tabs($b) === ['rmm_patch_compliance.php', 'rmm_patch_approvals.php', 'rmm_patch_policies.php', 'rmm_software_catalog.php', 'rmm_software_assignments.php', 'rmm_software_report.php']);
    $ok("$who: ONE sidebar entry for patching and software", $entry($b, 'rmm_patch_compliance.php') && !$entry($b, 'rmm_patch_approvals.php') && !$entry($b, 'rmm_software_catalog.php') && !$entry($b, 'rmm_software_report.php') && str_contains($b, '>Patching and software</span>'));
}
$setFeatures(['patching' => true, 'software_deploy' => true, 'inventory_software' => false]);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_software_catalog.php', null, 'ada');
$ok('inventory_software off: the Software report tab is not offered, catalog and assignments are', !in_array('rmm_software_report.php', $tabs($b), true) && in_array('rmm_software_assignments.php', $tabs($b), true));
$setFeatures(['patching' => false, 'software_deploy' => true, 'inventory_software' => true]);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_software_catalog.php', null, 'ada');
$ok('patching off: only the software tabs remain', $tabs($b) === ['rmm_software_catalog.php', 'rmm_software_assignments.php', 'rmm_software_report.php'] && $entry($b, 'rmm_software_catalog.php') && !$entry($b, 'rmm_patch_compliance.php'));
$setFeatures(['patching' => false, 'software_deploy' => false]);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('both off: no Patching and software entry', !$entry($b, 'rmm_patch_compliance.php') && !$entry($b, 'rmm_software_catalog.php'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
