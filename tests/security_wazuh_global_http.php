<?php
// Company-wide Wazuh connection (RivetCore rc.88) against a stub manager. Real pages and handler over HTTP on a SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/security_wazuh_http.php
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
$proc = proc_open(['python3', '-I', __DIR__ . '/support/wazuh_stub.py', $ip, (string) $port, "$dir/c.pem", "$dir/k.pem"], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $pipes);
register_shutdown_function(function () use ($proc, $dir) { proc_terminate($proc); proc_close($proc); array_map('unlink', glob("$dir/*")); @rmdir($dir); });
for ($i = 0; $i < 50 && !@fsockopen($ip, $port, $e1, $e2, 0.2); $i++) { usleep(100000); }
$pem = (string) file_get_contents("$dir/c.pem"); $url = "https://$ip:$port"; $net = preg_replace('/\.\d+$/', '.0/24', $ip);

$csrfOf = function (string $who) use (&$app, $page) { [, , $pb] = scratchHttp($app, 'GET', $page, null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$post = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => $GLOBALS['page'] . '?client_id=' . ($f['client_id'] ?? 0)] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . $GLOBALS['page']]);
$grow = fn () => $m->query("SELECT * FROM security_integration WHERE client_id = 0 AND provider = 'wazuh'")->fetch_assoc();

// ---- the page: Company-wide is the default for a super administrator
[$st, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok("super admin: opens on the company-wide connection ($st)", $st === 200 && str_contains($b, 'Serves every client without its own') && str_contains($b, 'name="scope" value="global"') && str_contains($b, 'Not connected'));
$ok('the chooser offers Company-wide and the clients', str_contains($b, 'Company-wide (default)') && str_contains($b, 'Alpha Co') && str_contains($b, 'Beta Co'));

// ---- save the company-wide connection
$f = ['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => $url, 'api_user' => 'wazuh-wui', 'secret_api_password' => 'Gl0bal-PW', 'ca_pem' => $pem, 'allowed_networks' => $net];
$post('ada', $f);
$g = $grow();
$ok('admin saves the company-wide connection: one row, client 0, sealed password', $g !== null && str_contains((string) $g['settings_json'], $ip) && !str_contains((string) json_encode($g), 'Gl0bal-PW') && str_starts_with((string) $g['secrets_enc'], 'v3:'));
$post('ada', array_merge($f, ['api_user' => 'wazuh-two', 'secret_api_password' => '']));
$g2 = $grow();
$ok('saving again updates the same row and keeps the secret', (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE provider = 'wazuh'")->fetch_row()[0] === 1 && str_contains((string) $g2['settings_json'], 'wazuh-two') && $g2['secrets_enc'] === $g['secrets_enc']);
[, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok('the page shows it, says the password is set, never prints it', str_contains($b, 'wazuh-two') && str_contains($b, 'Set. Leave empty to keep it.') && !str_contains($b, 'Gl0bal-PW') && str_contains($b, 'Test connection'));

// ---- a client without its own row uses it
[, , $b] = scratchHttp($app, 'GET', $page . '?client_id=5', null, 'ada');
$ok('client page: no own connection, the company-wide one is named and linked', str_contains($b, 'uses the company-wide Wazuh connection') && str_contains($b, 'client_id=0') && str_contains($b, 'This client has no connection of its own'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_wazuh.php?client_id=5', null, 'tess');
$ok('technician: the Wazuh tab shows the company-wide connection (no address, user, secrets or form)', str_contains($b, 'Company-wide connection') && !str_contains($b, $ip) && !str_contains($b, 'wazuh-two') && !str_contains($b, 'name="manager_url"') && !str_contains($b, 'Gl0bal-PW'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php?client_id=5', null, 'ada');
$ok('the stub manager answered through the company-wide connection (Core\'s own words, not "not allowed")', !str_contains($b, 'address is not allowed'));
// Core lists only agents linked to the client's own computers under a company-wide connection; none is linked yet, so the list is empty (never the other clients' agents) but the connection counts.
$ok('Managed agents of a client without its own row use the company-wide connection (no "no connection" state, no foreign agents)', !str_contains($b, 'No Wazuh connection for this client') && !str_contains($b, 'alpha-pc') && str_contains($b, 'No agents'));

// ---- a client row overrides it, even a disabled one
$post('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 6, 'enabled' => 0, 'manager_url' => 'https://other.example.test:55000', 'api_user' => 'own', 'secret_api_password' => 'x']);
$ok('a client row is saved next to the company-wide one', (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 6")->fetch_row()[0] === 1);
[, , $b] = scratchHttp($app, 'GET', $page . '?client_id=6', null, 'ada');
$ok('client with its own row: no inherited notice, its own form', !str_contains($b, 'uses the company-wide') && str_contains($b, 'own'));
[, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php?client_id=6', null, 'ada');
$ok('the client row wins: Alpha Co\'s agents are not shown for Beta Co', !str_contains($b, 'alpha-pc'));

// ---- Test connection (global) answers with a sentence and never the password
$post('ada', ['action' => 'test_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0]);
[, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok('the company-wide test leaves no secret on the page', !str_contains($b, 'Gl0bal-PW'));

// ---- only a super administrator; technicians and viewers are refused on the page and the handler
[$st, , $b] = scratchHttp($app, 'GET', $page . '?client_id=0', null, 'tess');
$ok("technician: the page is refused ($st)", $st === 403 || str_contains($b, 'Your role does not have admin access'));
$before = (string) $g2['settings_json'];
foreach (['tess', 'vic'] as $who) {
    $post($who, ['action' => 'save_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0, 'enabled' => 1, 'manager_url' => 'https://evil.example.test:55000', 'api_user' => 'x', 'secret_api_password' => 'y']);
    $post($who, ['action' => 'delete_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0]);
}
$g3 = $grow();
$ok('technician and viewer cannot change or delete the company-wide connection', $g3 !== null && (string) $g3['settings_json'] === $before);

// ---- link by hand answers a non-administrator the same way whether or not the computer is linked
$m->query("INSERT INTO security_wazuh_link SET client_id = 6, device_id = 4242, agent_id = '001'");
preg_match('/name="csrf_token" value="([^"]+)"/', scratchHttp($app, 'GET', '/agent/security_wazuh.php?client_id=5', null, 'tess')[2], $tc); $techCsrf = $tc[1] ?? '';
$byHand = function (int $device) use (&$app, $techCsrf): string {
    return scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $techCsrf, 'return' => '/agent/security_wazuh.php', 'action' => 'wazuh_link_by_hand', 'client_id' => 6, 'device_id' => $device, 'agent_id' => '002'], 'tess', '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . '/agent/security_wazuh.php'])[2];
};
$linked = $byHand(4242); $none = $byHand(4243);
$ok("a technician cannot tell a linked computer from an unlinked one ($linked)", str_contains($linked, 'Only an administrator') && $linked === $none);

// ---- "Check all" for a client the technician cannot see answers the same with or without computers there
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 4244, install_id = UUID(), hostname = 'hidden-pc', client_id = 6, link_state = 'linked', first_seen_at = NOW()");
$checkAll = function (int $client) use (&$app, $techCsrf): string {
    return scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $techCsrf, 'return' => '/agent/security_wazuh.php', 'action' => 'clamav_status_all', 'client_id' => $client], 'tess', '127.0.0.1', ['Accept: application/json', 'Referer: ' . $app['base'] . '/agent/security_wazuh.php'])[2];
};
$with = $checkAll(6); $without = $checkAll(7);
$ok("check all: the same refusal for a client out of reach, computers or not ($with / $without)", str_contains($with, 'not available to you') && $with === $without);

// ---- removing it
$post('ada', ['action' => 'delete_integration', 'provider' => 'wazuh', 'scope' => 'global', 'client_id' => 0]);
$ok('admin removes the company-wide connection; the client row stays', $grow() === null && (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 6")->fetch_row()[0] === 1);
[, , $b] = scratchHttp($app, 'GET', '/agent/security_agents.php?client_id=5', null, 'ada');
$ok('afterwards a client without its own row shows no connection', str_contains($b, 'No Wazuh connection for this client'));
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
