<?php
// Configuration management Deployments and Drift pages and handler over HTTP on a SCRATCH database: profiles, validate, publish, approval rule, scope, switch off.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_config_deploy_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 5, role_name = 'Lead', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO modules SET module_name = 'module_rmm_scripts', module_description = 'Scripts'"); $mods = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mods, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mod, user_role_permission_level = 2");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 5, module_id = $mods, user_role_permission_level = 3");
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$lead = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 5 WHERE user_id = $lead");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5), ($view, 5), ($lead, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1, config_rmm_approve_scripts_lvl3 = 1");
$feat = fn (array $f) => $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode($f)) . "' WHERE id = 1") && @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
$feat(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true, 'jobs' => true]);
foreach (['ada', 'tess', 'vic', 'lee'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = function (string $who, array $f, string $page = 'config_profiles') use (&$app, $csrfOf) {
    return scratchHttp($app, 'POST', '/agent/post/config_mgmt.php', ['csrf_token' => $csrfOf($who), 'return' => "/admin/$page.php?client_id=5"] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . "/admin/$page.php", 'Accept: application/json']);
};

foreach ([[12, 'alpha-pc', 5], [13, 'alpha-2', 5], [14, 'beta-pc', 6]] as [$id, $h, $c]) { $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
$page = fn (string $who, string $u) => scratchHttp($app, 'GET', $u, null, $who);
[, , $b] = $act('ada', ['action' => 'config_profile_create', 'client_id' => 5, 'name' => 'Base', 'provider' => 'clamav', 'body' => '{"clamd.MaxThreads": 8}']);
$pid = (int) $m->query("SELECT id FROM security_config_profile WHERE client_id = 5 LIMIT 1")->fetch_row()[0];
$act('ada', ['action' => 'config_profile_publish', 'client_id' => 5, 'profile_id' => $pid], 'config_editor');
$rid = (int) $m->query("SELECT id FROM security_config_revision WHERE profile_id = $pid LIMIT 1")->fetch_row()[0];
[$st, , $b] = $page('lee', '/admin/config_deployments.php?client_id=5');
$ok("manager sees Deployments with the create form ($st)", $st === 200 && str_contains($b, 'No deployments yet') && str_contains($b, 'config_deployment_create') && str_contains($b, 'alpha-pc') && !str_contains($b, 'beta-pc'));
[, , $b] = $page('tess', '/admin/config_deployments.php?client_id=5');
$ok('technician is refused on Deployments', !str_contains($b, 'config_deployment_create') && !str_contains($b, 'alpha-pc'));
[, , $b] = $act('tess', ['action' => 'config_deployment_create', 'client_id' => 5, 'revision_id' => $rid, 'device_ids' => [12]], 'config_deployments');
$ok('technician cannot create a deployment', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_deployment_create', 'client_id' => 5, 'revision_id' => $rid, 'device_ids' => [14]], 'config_deployments');
$ok('a computer of another client is refused', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_deployment_create', 'client_id' => 5, 'revision_id' => $rid], 'config_deployments');
$ok('no computer chosen is refused', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_deployment_create', 'client_id' => 5, 'revision_id' => $rid, 'device_ids' => [12, 13], 'test_device_ids' => [12]], 'config_deployments');
$ok('manager creates a draft deployment (' . trim(substr($b, 0, 110)) . ')', str_contains($b, '"success":true'));
$did = (int) ($m->query("SELECT id FROM security_config_deployment WHERE client_id = 5 LIMIT 1")->fetch_row()[0] ?? 0);
$ok('deployment stored', $did > 0);
[, , $b] = $page('lee', "/admin/config_deployments.php?client_id=5&deployment_id=$did");
$ok('detail lists both computers with waves and a Start button', str_contains($b, 'alpha-pc') && str_contains($b, 'alpha-2') && str_contains($b, 'Test') && str_contains($b, 'config_deployment_start'));
[, , $b] = $page('lee', '/admin/config_deployments.php?client_id=5');
$ok('list shows the deployment', str_contains($b, 'Base') && str_contains($b, 'Draft'));
[, , $b] = $page('tess', "/admin/config_deployments.php?client_id=5&deployment_id=$did");
$ok('technician is refused on a deployment detail', !str_contains($b, 'alpha-pc') && !str_contains($b, 'config_deployment_start'));
[, , $b] = $act('tess', ['action' => 'config_deployment_start', 'client_id' => 5, 'deployment_id' => $did], 'config_deployments');
$ok('technician cannot start', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_deployment_retry', 'client_id' => 5, 'deployment_id' => $did], 'config_deployments');
$ok('retry without a computer is refused', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_deployment_cancel', 'client_id' => 5, 'deployment_id' => $did], 'config_deployments');
$ok('manager cancels (' . trim(substr($b, 0, 110)) . ')', str_contains($b, '"success":true'));
[, , $b] = $page('lee', "/admin/config_deployments.php?client_id=5&deployment_id=$did");
$ok('state shows Canceled', str_contains($b, 'Canceled'));
[$st, , $b] = $page('lee', "/admin/config_deployments.php?client_id=5&deployment_id=999999");
$ok("unknown deployment: an error, not a crash ($st)", $st === 200 && str_contains($b, 'alert-danger'));
// Drift
$m->query("INSERT INTO security_config_drift SET client_id = 5, device_id = 12, profile_id = $pid, revision_id = $rid, expected_hash = '" . str_repeat('a', 64) . "', reported_hash = '" . str_repeat('b', 64) . "', status = 'open', first_seen = NOW(), last_seen = NOW()");
$dr = (int) $m->insert_id;
[, , $b] = $page('lee', '/admin/config_drift.php?client_id=5');
$ok('drift lists the open item with Accept and Ignore', str_contains($b, 'alpha-pc') && str_contains($b, 'config_drift_accept') && str_contains($b, 'config_drift_ignore'));
// Which file differs, and what it should hold, from the computer's per-file fingerprints.
$want = str_repeat('a', 64);
foreach ([['clamd.conf', str_repeat('b', 64), true], ['freshclam.conf', $want, true]] as $i => [$file, $h, $present]) {
    $jid = sprintf('11111111-1111-4111-8111-%012d', $i + 1);
    $out = $m->real_escape_string(json_encode(['v' => 1, 'ok' => true, 'file' => $file, 'effective_hash' => $h, 'present' => $present]));
    $m->query("INSERT INTO endpoint_agent_jobs SET job_id = '$jid', device_id = 12, type = 'sec_config_hash', state = 'succeeded', output = '$out', created_at = UTC_TIMESTAMP()");
    $m->query("INSERT INTO security_config_job SET job_id = '$jid', batch = '$jid', client_id = 5, device_id = 12, kind = 'hash', profile_id = $pid, file = '$file', created_at = UTC_TIMESTAMP()");
}
[, , $db2] = $page('lee', '/admin/config_drift.php?client_id=5');
$ok('drift says which file changed and which matches', str_contains($db2, 'clamd.conf changed') && !str_contains($db2, 'freshclam.conf changed') && str_contains($db2, 'Changed on the computer') && str_contains($db2, '>Matches<'));
$ok('and what the changed file should hold, without claiming to see the computer\'s values', str_contains($db2, 'MaxThreads') && str_contains($db2, 'Deployed value') && str_contains($db2, 'fingerprint of each file, not its contents'));
[, , $dp] = $page('lee', '/admin/config_deployments.php?client_id=5');
$ok('deployment picker lists each computer with Include and Test first', str_contains($dp, 'data-dp-inc') && str_contains($dp, 'data-dp-test') && str_contains($dp, 'alpha-pc') && str_contains($dp, 'alpha-2') && !str_contains($dp, 'beta-pc'));
[, , $b] = $page('tess', '/admin/config_drift.php?client_id=5');
$ok('technician is refused on Drift', !str_contains($b, 'alpha-pc') && !str_contains($b, 'config_drift_accept'));
[, , $b] = $act('tess', ['action' => 'config_drift_accept', 'client_id' => 5, 'drift_id' => $dr], 'config_drift');
$ok('technician cannot resolve drift', str_contains($b, '"success":false'));
[, , $b] = $act('lee', ['action' => 'config_drift_accept', 'client_id' => 5, 'drift_id' => $dr], 'config_drift');
$ok('manager accepts drift (' . trim(substr($b, 0, 100)) . ')', str_contains($b, '"success":true'));
[, , $b] = $page('lee', '/admin/config_drift.php?client_id=5');
$ok('open list is empty now', str_contains($b, 'No drift'));
[, , $b] = $page('lee', '/admin/config_drift.php?client_id=5&status=accepted');
$ok('accepted list has it', str_contains($b, 'alpha-pc') && str_contains($b, 'Accepted'));
[, , $b] = $page('vic', '/admin/config_drift.php?client_id=5&status=bogus');
$ok('viewer is refused on Drift', !str_contains($b, 'config_drift_accept') && !str_contains($b, 'alpha-pc'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
