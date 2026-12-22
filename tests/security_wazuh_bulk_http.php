<?php
// "Link all matching computers" with 300 suggestions against RivetCore's FakeWazuhServer: batches, refusals, a changed manager, restart. SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_wazuh_bulk_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$q = function (string $sql) use ($m): void { if (!$m->query($sql)) { throw new RuntimeException($m->error . ' in ' . $sql); } };
$one = fn (string $sql) => (int) $m->query($sql)->fetch_row()[0];
// agents 001-300 = pc001..pc300 (150 at each client), 301 = dc01 (both clients have a dc01). The manager can change under the page's feet.
$state = $app['dir'] . '/.fake_wazuh.json';
$fleet = static fn (array $o = []): string => json_encode($o + ['registered' => '2026-01-01T00:00:00Z', 'renamed' => [], 'twin' => '']);
file_put_contents($state, $fleet());
file_put_contents($app['dir'] . '/config.php', "\nrequire_once __DIR__ . '/vendor/autoload.php';\n\$f = json_decode((string) file_get_contents(__DIR__ . '/.fake_wazuh.json'), true);\n\$w = new \\RivetCore\\Testing\\FakeWazuhServer();\n"
    . "for (\$i = 1; \$i <= 300; \$i++) { \$id = sprintf('%03d', \$i); \$w->addAgent(\$id, \$f['renamed'][\$id] ?? sprintf('pc%03d', \$i), '10.' . intdiv(\$i, 250) . '.0.' . (\$i % 250), 'active', 'Wazuh v5.0.0', ['default'], \$f['registered']); }\n"
    . "\$w->addAgent('301', 'dc01', '10.9.0.1', 'active', 'Wazuh v5.0.0', ['default'], \$f['registered']);\n"
    . "if (\$f['twin'] !== '') { \$w->addAgent('999', \$f['twin'], '10.9.9.9', 'active', 'Wazuh v5.0.0', ['default'], \$f['registered']); }\n\$GLOBALS['rivet_test_wazuh_transport'] = \$w;\n", FILE_APPEND);
$pw = 'Correct-Horse-9-Battery';
$q("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$q("REPLACE INTO user_roles SET role_id = 2, role_name = 'Tech', role_is_admin = 0, role_description = ''");
$q("INSERT INTO modules SET module_name = 'module_rmm', module_description = ''"); $mod = (int) $m->insert_id;
$q("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $q("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
foreach ([5 => 'Alpha Co', 6 => 'Beta Co'] as $c => $n) { $q("INSERT INTO clients SET client_id = $c, client_name = '$n', client_created_at = NOW()"); $q("INSERT INTO endpoint_agent_devices SET device_id = " . (900 + $c) . ", install_id = UUID(), hostname = 'dc01', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
for ($i = 1; $i <= 300; $i++) { $q("INSERT INTO endpoint_agent_devices SET device_id = $i, install_id = UUID(), hostname = '" . sprintf('pc%03d', $i) . "', client_id = " . ($i <= 150 ? 5 : 6) . ", link_state = 'linked', first_seen_at = NOW()"); }
$q("UPDATE settings SET config_core_rmm_enabled = 1, config_enable_cron = 1");
$q("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '" . $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'wazuh' => true])) . "' WHERE id = 1");
@unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach (['ada', 'tess'] as $w) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$w@scratch.test", 'password' => $pw], $w); }
$conn = '/admin/settings_security_connections.php?client_id=0';
$get = fn (string $p, string $who = 'ada') => scratchHttp($app, 'GET', $p, null, $who);
preg_match('/name="csrf_token" value="([^"]+)"/', $get($conn)[2], $cc); $csrf = $cc[1] ?? '';
preg_match('/name="csrf_token" value="([^"]+)"/', $get('/agent/security.php', 'tess')[2], $tc); $tcsrf = $tc[1] ?? '';
$post = function (array $f, string $who = 'ada') use (&$app, $csrf, $tcsrf, $conn): array { return scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $who === 'ada' ? $csrf : $tcsrf, 'return' => "$conn&view=bulk"] + $f, $who, '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . $conn]); };
$picks = function () use ($get, $conn): array { preg_match_all('/name="pick\[\]" value="(\d+:[0-9a-f]{40})"/', $get("$conn&view=bulk")[2], $x); return $x[1]; };

$x = $post(['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'wazuh-wui', 'secret_api_password' => 'api-pass'])[2];
$ok('connection saved', str_contains($x, '"success":true'));
$x = $post(['action' => 'wazuh_sync_now', 'client_id' => 0])[2];
$ok('suggestions for 300 computers and both dc01', $one("SELECT COUNT(*) FROM security_wazuh_suggestion WHERE state = 'pending'") === 302);
$b = $get("$conn&view=suggestions")[2];
$ok('To confirm offers the bulk link for 300', str_contains($b, 'Link all matching computers (300)'));
[$s, , $b] = $get("$conn&view=bulk");
$list = $picks();
$ok("the list shows client, computer, agent and address, all ticked, one button ($s)", $s === 200 && count($list) === 300 && substr_count($b, 'class="form-check-input wz-pick" name="pick[]"') === 300 && substr_count($b, ' checked aria-label="Link pc') === 300
    && str_contains($b, 'Alpha Co') && str_contains($b, 'pc300') && str_contains($b, '10.1.0.50') && substr_count($b, 'data-rmm-confirm=') === 1);
$ok('no computer with a name two clients share is in it, and the two are counted as left', !str_contains($b, '>dc01<') && str_contains($b, '2 other suggestions'));
$x = $post(['action' => 'wazuh_bulk_start', 'pick' => $list], 'tess')[2];
$ok('a technician cannot run it', str_contains($x, '"success":false') && $one('SELECT COUNT(*) FROM security_wazuh_link') === 0);
$ok('a technician does not see the list', !str_contains($get("$conn&view=bulk", 'tess')[2], 'wz-pick'));
// between loading the list and confirming: the manager is rebuilt (all registered anew), two agents are now other computers, and a second agent takes a name
file_put_contents($state, $fleet(['registered' => '2026-12-01T00:00:00Z', 'renamed' => ['007' => 'other-pc', '151' => 'another-pc'], 'twin' => 'pc010']));
$x = $post(['action' => 'wazuh_bulk_start', 'pick' => $list])[2];
$first = $one('SELECT COUNT(*) FROM security_wazuh_link');
$ok("the first batch is a part of the list ($first linked; $x)", str_contains($x, '"success":true') && $first > 0 && $first <= 50);
$b = $get("$conn&view=bulk")[2];
$ok('the page shows progress and carries on by itself', str_contains($b, 'to go (of 300)') && str_contains($b, 'value="wazuh_bulk_continue"') && str_contains($b, 'requestSubmit'));
// stop halfway, then start again from a new list
$post(['action' => 'wazuh_bulk_stop']);
$again = $picks();
$ok('started again, the list holds only what is still open (' . count($again) . ')', $first + count($again) === 298);
$x = $post(['action' => 'wazuh_bulk_start', 'pick' => $again])[2];
$batches = 1;
while (!str_contains($x, ' 0 to go') && $batches < 40) { $x = $post(['action' => 'wazuh_bulk_continue'])[2]; $batches++; }
$ok("batches to the end ($batches; $x)", str_contains($x, ' 0 to go') && $batches > 1);
$ok('297 computers linked; the two renamed and the twice-named one are not', $one('SELECT COUNT(*) FROM security_wazuh_link WHERE suspended_at IS NULL') === 297 && $one('SELECT COUNT(*) FROM security_wazuh_link WHERE device_id IN (7, 151, 10, 905, 906)') === 0);
$ok('every link is one audit entry of its own', $one("SELECT COUNT(*) FROM audit_events WHERE event_type = 'security.wazuh.suggestion_confirmed'") === 297);
// a row Core itself refuses is reported with Core's reason, and the others still go through
$q("DELETE FROM security_wazuh_link WHERE device_id IN (20, 21)");
$q("DELETE FROM security_job_run");
$post(['action' => 'wazuh_bulk_stop']);
file_put_contents($state, $fleet(['registered' => '2026-12-01T00:00:00Z']));
$post(['action' => 'wazuh_sync_now', 'client_id' => 0]);
$two = $picks();
$ok('the two freed computers are offered again (' . count($two) . ')', count($two) >= 2);
file_put_contents($state, $fleet(['registered' => '2026-12-01T00:00:00Z', 'twin' => 'pc020']));
$x = $post(['action' => 'wazuh_bulk_start', 'pick' => $two])[2];
$b = $get("$conn&view=bulk")[2];
$ok("Core's refusal is shown with its reason and the other row is linked ($x)", $one('SELECT COUNT(*) FROM security_wazuh_link WHERE device_id = 21') === 1 && $one('SELECT COUNT(*) FROM security_wazuh_link WHERE device_id = 20') === 0 && str_contains($b, 'Refused') && str_contains($b, 'pc020') && str_contains($b, 'not shown to be the same computer'));
// Core hands out at most 500 suggestions at a time: the page says so, and that closing the tab stops a run
$post(['action' => 'wazuh_bulk_stop']);
$key = (string) $m->query('SELECT connection_key FROM security_wazuh_link LIMIT 1')->fetch_row()[0];
for ($i = 1000; $i < 1510; $i++) { $q("INSERT INTO security_wazuh_suggestion SET connection_key = '$key', agent_id = '$i', agent_name = 'x$i', client_id = 5, device_id = $i, state = 'pending', created_at = NOW()"); }
$b = $get("$conn&view=bulk")[2];
$ok('more than 500 waiting: the page says it shows the first 500', str_contains($b, 'Showing the first 500, run it again for the rest'));
$q("DELETE FROM security_wazuh_suggestion WHERE agent_name LIKE 'x1%'");
$q("DELETE FROM security_wazuh_link WHERE device_id = 30"); $post(['action' => 'wazuh_sync_now', 'client_id' => 0]); $q("DELETE FROM security_job_run"); $post(['action' => 'wazuh_sync_now', 'client_id' => 0]);
$b = $get("$conn&view=bulk")[2];
$ok('a short list does not say that, and warns that closing the tab stops the run', !str_contains($b, 'Showing the first 500') && str_contains($b, 'Closing the tab stops the run'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
