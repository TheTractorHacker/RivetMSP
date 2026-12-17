<?php
// The Security tab of a computer (asset page) over HTTP on a SCRATCH database: profiles, validate, publish, approval rule, scope, switch off.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_device_tab_http.php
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
$feat(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true, 'wazuh' => true]);
foreach (['ada', 'tess', 'vic', 'lee'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/config_profiles.php?client_id=5', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$act = function (string $who, array $f, string $page = 'config_profiles') use (&$app, $csrfOf) {
    return scratchHttp($app, 'POST', '/agent/post/config_mgmt.php', ['csrf_token' => $csrfOf($who), 'return' => "/agent/$page.php?client_id=5"] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . "/agent/$page.php", 'Accept: application/json']);
};

$m->query("INSERT INTO modules SET module_name = 'module_support', module_description = 'Support'"); $sup = (int) $m->insert_id;
foreach ([2, 4, 5] as $rl) { $m->query("INSERT INTO user_role_permissions SET user_role_id = $rl, module_id = $sup, user_role_permission_level = 1"); }
$m->query("INSERT INTO assets SET asset_id = 31, asset_type = 'Desktop', asset_make = '', asset_name = 'alpha-pc', asset_client_id = 5, asset_created_at = NOW()");
$m->query("INSERT INTO assets SET asset_id = 32, asset_type = 'Desktop', asset_make = '', asset_name = 'beta-pc', asset_client_id = 6, asset_created_at = NOW()");
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 12, install_id = UUID(), hostname = 'alpha-pc', os = 'linux', client_id = 5, asset_id = 31, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP(), first_seen_at = NOW()");
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 13, install_id = UUID(), hostname = 'beta-pc', os = 'linux', client_id = 6, asset_id = 32, link_state = 'linked', last_checkin_at = UTC_TIMESTAMP(), first_seen_at = NOW()");
$m->query("INSERT INTO rmm_device_state SET device_id = 12, platform = 'linux'"); $m->query("INSERT INTO rmm_device_state SET device_id = 13, platform = 'linux'");
$m->query("INSERT INTO asset_rmm_links SET asset_id = 31, integration_id = 0, tactical_agent_id = 'rivetit:12', hostname = 'alpha-pc'"); $m->query("INSERT INTO asset_rmm_links SET asset_id = 32, integration_id = 0, tactical_agent_id = 'rivetit:13', hostname = 'beta-pc'");
$page = fn (string $who, int $a) => scratchHttp($app, 'GET', "/agent/asset_details.php?asset_id=$a", null, $who);
[$st, , $b] = $page('ada', 31);
$ok("asset page opens with the RMM panel ($st)", $st === 200 && str_contains($b, 'id="rmm-panel"'));
$ok('Security tab shown; computer not covered yet', str_contains($b, 'id="rmm-tab-security"') && str_contains($b, 'No security tool reports for this computer yet'));
$m->query("INSERT INTO security_device_state SET client_id = 5, device_id = 12, provider = 'clamav', installed_version = '1.4.1', service_health = 'degraded', signatures_updated_at = DATE_SUB(NOW(), INTERVAL 10 DAY), last_seen = NOW(), updated_at = NOW()");
$m->query("INSERT INTO security_finding SET client_id = 5, device_id = 12, provider = 'wazuh', external_id = 'k1', severity = 'high', kind = 'vulnerability', title = 'CVE-2026-0001 <b>openssl</b>', ref_url = 'https://wazuh.example/x', status = 'open', first_seen = NOW(), last_seen = NOW(), status_by = NULL");
$m->query("INSERT INTO security_finding SET client_id = 5, device_id = 12, provider = 'wazuh', external_id = 'k2', severity = 'info', kind = 'vulnerability', title = 'Beta-only secret title', ref_url = '', status = 'resolved', first_seen = NOW(), last_seen = NOW()");
[, , $b] = $page('ada', 31);
$ok('provider row, stale signatures, finding escaped', str_contains($b, '1.4.1') && str_contains($b, 'Stale') && str_contains($b, 'CVE-2026-0001 &lt;b&gt;openssl') && !str_contains($b, 'CVE-2026-0001 <b>'));
$ok('resolved finding not listed', !str_contains($b, 'Beta-only secret title'));
[$st, , $b] = $page('tess', 31);
$ok("technician in scope sees the tab ($st)", str_contains($b, 'id="rmm-tab-security"'));
[$st, , $b] = $page('tess', 32);
$ok("technician: asset of another client has no Security tab ($st)", !str_contains($b, 'id="rmm-tab-security"') && !str_contains($b, 'rmm-pane-security'));
[, , $b] = $page('vic', 31);
$ok('viewer sees the read-only tab', str_contains($b, 'id="rmm-tab-security"'));
$feat(['security_config' => true, 'security_providers' => true, 'config_management' => true]);
[, , $b] = $page('ada', 31);
$ok('providers on but wazuh/clamav off still shows (tab is security_config)', str_contains($b, 'id="rmm-tab-security"'));
$feat(['jobs' => true]);
[, , $b] = $page('ada', 31);
$ok('security_config off: no tab, panel still works', str_contains($b, 'id="rmm-panel"') && !str_contains($b, 'rmm-tab-security'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
