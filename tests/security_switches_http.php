<?php
// Security module switches (Administration > Endpoint agent > Security module): off by default, saved through RmmAdmin, children follow the parent.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_switches_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode(['policies' => true])) . "' WHERE id = 1");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
$feat = function () use ($m) { $r = $m->query("SELECT features_json FROM endpoint_agent_settings WHERE id = 1")->fetch_row()[0]; return json_decode((string) $r, true) ?: []; };
$page = '/admin/settings_endpoint_agent.php';
[$st, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
preg_match('/name="csrf_token" value="([^"]+)"/', $b, $c); $csrf = $c[1] ?? '';
$ok("settings page renders with the Security module card ($st)", $st === 200 && str_contains($b, 'id="secmodule"') && str_contains($b, 'name="save_security_module"') && $csrf !== '');
$ok('all five switches are unchecked by default', !preg_match('/name="feature_(security_config|security_providers|wazuh|clamav|config_management)" value="1" checked/', $b));
$post = fn (array $f) => scratchHttp($app, 'POST', '/admin/post.php', ['csrf_token' => $csrf, 'save_security_module' => '1'] + $f, 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . $page]);
$post(['feature_wazuh' => '1']);
$ok('a child without its parent saves as off (nothing turns on)', empty($feat()['wazuh']) && empty($feat()['security_config']));
$post(['feature_security_config' => '1', 'feature_security_providers' => '1', 'feature_wazuh' => '1']);
$f = $feat();
$ok('parent + providers + wazuh saved on, clamav and config stay off', !empty($f['security_config']) && !empty($f['security_providers']) && !empty($f['wazuh']) && empty($f['clamav']) && empty($f['config_management']) && !empty($f['policies']));
[, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok('the page shows the saved switches', (bool) preg_match('/name="feature_wazuh" value="1" checked/', $b) && !preg_match('/name="feature_clamav" value="1" checked/', $b));
$post(['feature_security_config' => '1', 'feature_config_management' => '1']);
$f = $feat();
$ok('providers off turns wazuh off, config management is independent of providers', !empty($f['security_config']) && empty($f['security_providers']) && empty($f['wazuh']) && !empty($f['config_management']));
$post([]);
$f = $feat();
$ok('parent off turns every child off, other switches untouched', empty($f['security_config']) && empty($f['config_management']) && empty($f['wazuh']) && !empty($f['policies']));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
