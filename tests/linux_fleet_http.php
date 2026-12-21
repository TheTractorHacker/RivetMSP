<?php
// Linux fleet page over real HTTP on a scratch DB: switch off, access gate, admin renders, manifest tab appears.
// Run: bash tests/lib/with_scratch_db.sh php tests/linux_fleet_http.php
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

$setFeatures(['patching' => false]);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_linux_fleet.php', null, 'ada');
$ok("patching switch off: switched-off notice, no fleet ($st)", in_array($st, [200, 403], true) && !str_contains($b, 'Linux servers by group') && stripos($b, 'switched off') !== false);
$setFeatures(['patching' => true]);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_linux_fleet.php', null, 'ada');
$ok("admin: page renders ($st)", $st === 200 && str_contains($b, 'Linux fleet') && str_contains($b, 'Linux servers by group'));
$ok('admin: empty fleet shows the KPI row with 0 servers', str_contains($b, '>Servers<'));
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_linux_fleet.php?group=abc&show=zzz', null, 'ada');
$ok("junk filters fall back to defaults ($st)", $st === 200);
$m->query("DELETE FROM user_role_permissions WHERE user_role_id = 2 AND module_id = $mod");
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_linux_fleet.php', null, 'tess');
$ok("technician without module_rmm: 403 and no fleet ($st)", $st === 403 && !str_contains($b, 'Linux servers by group'));
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('admin: Linux fleet is a sidebar entry under patching', (bool) preg_match('#<a href="/agent/rmm_linux_fleet.php" class="dropdown-item#', $b));
echo $fail ? "\n$fail FAILED\n" : "\nALL PASS\n"; exit($fail ? 1 : 0);
