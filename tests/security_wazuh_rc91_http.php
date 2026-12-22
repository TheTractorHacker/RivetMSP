<?php
// Wazuh sync state, matches, group mapping, hidden links, the held connection and the All clients view (RivetCore rc.91) against a stub manager. Real pages and handler over HTTP on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_wazuh_rc91_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 4, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO user_role_permissions SET user_role_id = 2, module_id = $mod, user_role_permission_level = 2");   // technician: rmm 2 (manage)
$m->query("INSERT INTO user_role_permissions SET user_role_id = 4, module_id = $mod, user_role_permission_level = 1");   // view only: rmm 1
foreach ([[5, 'Alpha Co'], [6, 'Beta Co']] as [$id, $n]) { $m->query("INSERT INTO clients SET client_id = $id, client_name = '$n', client_created_at = NOW()"); }
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);                                    // role 2, restricted to client 5
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 4 WHERE user_id = $view");
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($tech, 5)");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1");
$setFeatures = function (array $f) use ($m, &$app) { $j = $m->real_escape_string(json_encode($f)); $m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json'); };
foreach (['ada', 'tess', 'vic'] as $n) { scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => "$n@scratch.test", 'password' => $pw], $n); }
$secLink = fn (string $b) => (bool) preg_match('#<a href="/agent/security(_wazuh)?.php" class="nav-link#', $b);
$page = '/admin/settings_security_connections.php';   // the connection settings (Administration)
$agentPage = '/agent/security_wazuh.php';   // the read-only status tab
$setFeatures(['security_config' => true, 'security_providers' => true, 'wazuh' => true]);
$page = '/admin/settings_security_connections.php';

// ---- a stub Wazuh manager on this box's LAN address (loopback is never allowed by the SSRF guard)
$ip = trim((string) shell_exec("ip -4 -o addr show scope global | awk '{print \$4}' | cut -d/ -f1 | head -1"));
if ($ip === '') { fwrite(STDERR, "no LAN address for the stub manager\n"); exit(2); }
$dir = sys_get_temp_dir() . '/wazuh-stub-' . getmypid(); mkdir($dir, 0700);
shell_exec('openssl req -x509 -newkey rsa:2048 -nodes -days 1 -subj /CN=stub -addext ' . escapeshellarg("subjectAltName=IP:$ip") . ' -keyout ' . escapeshellarg("$dir/k.pem") . ' -out ' . escapeshellarg("$dir/c.pem") . ' 2>/dev/null');
$sock = stream_socket_server('tcp://0.0.0.0:0', $en, $es); $port = (int) explode(':', stream_socket_get_name($sock, false))[1]; fclose($sock);
$proc = proc_open(['python3', '-I', __DIR__ . '/support/wazuh_stub.py', $ip, (string) $port, "$dir/c.pem", "$dir/k.pem", 'v5.0.0'], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc, $dir) { proc_terminate($proc); proc_close($proc); array_map('unlink', glob("$dir/*")); @rmdir($dir); });
for ($i = 0; $i < 50 && !@fsockopen($ip, $port, $e1, $e2, 0.2); $i++) { usleep(100000); }
$pem = (string) file_get_contents("$dir/c.pem"); $url = "https://$ip:$port"; $net = preg_replace('/\.\d+$/', '.0/24', $ip);

$csrfOf = function (string $who) use (&$app) { [, , $pb] = scratchHttp($app, 'GET', '/agent/security_wazuh.php?client_id=5', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); if (!isset($cc[1])) { [, , $pb] = scratchHttp($app, 'GET', '/admin/settings_security_connections.php', null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); } return $cc[1] ?? ''; };
$act = function (string $who, array $f) use (&$app, $csrfOf) { [$s, , $b] = scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/agent/security_wazuh.php'] + $f, $who, '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . '/agent/security_wazuh.php']); return [$s, $b]; };
$get = fn (string $who, string $path) => scratchHttp($app, 'GET', $path, null, $who)[2];
$m->query("UPDATE settings SET config_enable_cron = 1");
// Alpha has alpha-pc; Beta's computer carries the other agent's name
foreach ([[12, 'alpha-pc', 5], [14, 'nomatch-pc', 6]] as [$id, $h, $c]) { $m->query("INSERT INTO endpoint_agent_devices SET device_id = $id, install_id = UUID(), hostname = '$h', client_id = $c, link_state = 'linked', first_seen_at = NOW()"); }
[$s, $b] = $act('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => $url, 'api_user' => 'wazuh-wui', 'secret_api_password' => 'Gl0bal-PW', 'ca_pem' => $pem, 'allowed_networks' => $net]);
$ok("administrator connects company-wide ($s)", $s === 200);
$conn = '/admin/settings_security_connections.php?client_id=0';

[$s, $b] = $act('ada', ['action' => 'wazuh_sync_now', 'client_id' => 0]);
$ok("Sync now, company-wide: answered ($s " . substr($b, 0, 160) . ')', $s === 200 && str_contains($b, 'Agents were synced'));   // this stub has no Indexer
[$s, $b] = $act('ada', ['action' => 'wazuh_sync_now', 'client_id' => 0]);
$ok('a second one inside a minute says why', str_contains($b, '"success":false') && str_contains($b, 'Try again'));
$ok('auto-match is off: nothing was linked by name', (int) $m->query('SELECT COUNT(*) FROM security_wazuh_link')->fetch_row()[0] === 0);
$b = $get('ada', "$conn&view=suggestions");
$ok('suggested matches list both pairs with client and computer', str_contains($b, 'alpha-pc') && str_contains($b, 'Beta Co') && str_contains($b, 'value="wazuh_suggestion_confirm"') && str_contains($b, 'value="wazuh_suggestion_reject"'));
$sid = fn (string $n) => (int) $m->query("SELECT id FROM security_wazuh_suggestion WHERE agent_name = '$n'")->fetch_row()[0];
[$s, $x] = $act('tess', ['action' => 'wazuh_suggestion_confirm', 'suggestion_id' => $sid('alpha-pc')]);
$ok('a technician cannot confirm', str_contains($x, '"success":false') && (int) $m->query('SELECT COUNT(*) FROM security_wazuh_link')->fetch_row()[0] === 0);
[$s, $x] = $act('ada', ['action' => 'wazuh_suggestion_confirm', 'suggestion_id' => $sid('alpha-pc')]);
$ok("administrator confirms ($x)", str_contains($x, '"success":true') && (int) $m->query('SELECT COUNT(*) FROM security_wazuh_link WHERE device_id = 12')->fetch_row()[0] === 1);
[$s, $x] = $act('ada', ['action' => 'wazuh_suggestion_reject', 'suggestion_id' => $sid('nomatch-pc')]);
$b = $get('ada', "$conn&view=suggestions");
$ok('a rejected pair is listed and can be confirmed later', str_contains($x, '"success":true') && str_contains($b, 'Rejected or unlinked') && str_contains($b, 'nomatch-pc'));
[$s, $x] = $act('ada', ['action' => 'wazuh_group_map', 'group' => 'default', 'map_client' => 5]);
$b = $get('ada', "$conn&view=groups");
$ok("group mapping saved and listed ($x)", str_contains($x, '"success":true') && str_contains($b, 'value="wazuh_group_map"') && str_contains($b, 'Alpha Co'));
[$s, $x] = $act('ada', ['action' => 'wazuh_group_map', 'group' => 'default', 'map_client' => 0]);
$ok('and removed', str_contains($x, '"success":true') && (int) $m->query('SELECT COUNT(*) FROM security_wazuh_group_map')->fetch_row()[0] === 0);

// hidden link: numbers only for others, names and actions for the administrator
$m->query("UPDATE security_wazuh_link SET suspended_at = UTC_TIMESTAMP(), suspended_reason = 'identity' WHERE device_id = 12");
$b = $get('tess', '/agent/security_wazuh.php?client_id=5');
$ok('technician: the hidden link is counted in words', str_contains($b, '1 agent link is hidden'));
$b = $get('ada', "$conn&view=hidden");
$ok('administrator: hidden link with restore and discard', str_contains($b, 'alpha-pc') && str_contains($b, 'value="wazuh_link_restore"') && str_contains($b, 'value="wazuh_link_discard"'));
[$s, $x] = $act('tess', ['action' => 'wazuh_link_restore', 'client_id' => 5, 'device_id' => 12]);
$ok('technician cannot restore', str_contains($x, '"success":false'));
[$s, $x] = $act('ada', ['action' => 'wazuh_link_restore', 'client_id' => 5, 'device_id' => 12]);
$ok("administrator restores ($x)", str_contains($x, '"success":true') && $m->query('SELECT suspended_at FROM security_wazuh_link WHERE device_id = 12')->fetch_row()[0] === null);

// held connection
$m->query("UPDATE security_wazuh_sync_state SET hold_reason = 'rebuilt', hold_since = UTC_TIMESTAMP(), hold_count = 7 WHERE client_id = 0");
foreach (['ada' => ['/agent/security.php', '/agent/security_wazuh.php?client_id=5', '/agent/security_wazuh.php?client_id=0', $conn], 'tess' => ['/agent/security.php?client_id=5', '/agent/security_wazuh.php?client_id=5']] as $who => $paths) {
    foreach ($paths as $p) {
        $b = $get($who, $p);
        $ok("$who $p: held warning" . ($who === 'ada' ? ' with the accept button' : ', no accept button'), str_contains($b, 'looks restored or rebuilt') && str_contains($b, 'value="wazuh_accept_rebuild"') === ($who === 'ada'));
    }
}
$ok('a limited technician is not told how big the change was', !str_contains($get('tess', '/agent/security_wazuh.php?client_id=5'), '7 agent links'));
[$s, $x] = $act('tess', ['action' => 'wazuh_accept_rebuild', 'client_id' => 0]);
$ok('technician cannot accept', str_contains($x, '"success":false'));
[$s, $x] = $act('ada', ['action' => 'wazuh_accept_rebuild', 'client_id' => 0]);
$ok("administrator accepts ($x)", str_contains($x, '"success":true') && !str_contains($get('ada', $conn), 'looks restored or rebuilt'));

// All clients, and nothing of another client for the limited technician
$b = $get('ada', '/agent/security_wazuh.php?client_id=0');
$ok('All clients: one row per client', str_contains($b, 'id="sec-wazuh-all"') && str_contains($b, 'Alpha Co') && str_contains($b, 'Beta Co'));
foreach (['/agent/security_wazuh.php?client_id=0', '/agent/security_wazuh.php?client_id=6', '/agent/security_wazuh.php?client_id=5', '/agent/security_agents.php?client_id=5', '/agent/security.php', $conn . '&view=suggestions', $conn . '&view=hidden', $conn . '&view=groups'] as $p) {
    $b = $get('tess', $p);
    $ok("limited technician $p: no other client's name, computer or agent", !str_contains($b, 'Beta Co') && !str_contains($b, 'nomatch-pc'));
}
$b = $get('ada', '/agent/security_agents.php?client_id=5');
$ok('agents page offers Sync now and Unlink', str_contains($b, 'value="wazuh_sync_now"') && str_contains($b, 'value="wazuh_unlink"'));
[$s, $x] = $act('ada', ['action' => 'wazuh_unlink', 'client_id' => 5, 'device_id' => 12]);
$ok("unlink ($x)", str_contains($x, '"success":true') && (int) $m->query('SELECT COUNT(*) FROM security_wazuh_link WHERE device_id = 12')->fetch_row()[0] === 0);
[$s, , $b] = scratchHttp($app, 'GET', $conn, null, 'ada');
$ok('the connection form carries its version', str_contains($b, 'name="version"'));
[$s, $x] = $act('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'version' => 999, 'enabled' => 1, 'manager_url' => $url, 'api_user' => 'other', 'ca_pem' => $pem, 'allowed_networks' => $net]);
$ok('saving over a newer version is refused', str_contains($x, 'Somebody else changed this connection'));
$setFeatures(['security_config' => true, 'security_providers' => true]);
foreach (['/agent/security_wazuh.php?client_id=0', "$conn&view=suggestions"] as $p) { $ok("Wazuh switched off: $p shows nothing", !str_contains($get('ada', $p), 'wazuh_sync_now')); }
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
