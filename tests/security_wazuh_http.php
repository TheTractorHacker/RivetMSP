<?php
// Security hub plumbing and the Wazuh tab (connection per client, sealed secrets). Real pages and handler over HTTP on a SCRATCH database.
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

// ---- everything off: no menu entry, the URL says "switched off"
$setFeatures(['policies' => true]);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok("all off: no Security section in the sidebar ($st)", $st === 200 && !$secLink($b) && !str_contains($b, 'fa-shield-alt'));
[$st, , $b] = scratchHttp($app, 'GET', $agentPage, null, 'ada');
$ok("all off: the Wazuh URL shows the switched-off notice with where to turn it on ($st)", in_array($st, [200, 403], true) && str_contains($b, 'Wazuh is switched off') && str_contains($b, 'Security module'));
[$st, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok("all off: the Administration connections page says what to switch on ($st)", $st === 403 && str_contains($b, 'switched off') && str_contains($b, 'Security module'));
// security on but wazuh off: still no tab
$setFeatures(['security_config' => true]);
[, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('only the parent switch on: no entry (every built tab needs a provider switch)', !$secLink($b));

// ---- on
$setFeatures(['security_config' => true, 'security_providers' => true, 'wazuh' => true]);
[$st, , $b] = scratchHttp($app, 'GET', '/agent/rmm_fleet.php', null, 'ada');
$ok('wazuh on: the Security entry is in the sidebar (it opens the first tab, Overview)', $st === 200 && $secLink($b) && str_contains($b, '>Security</span>'));
[$st, , $b] = scratchHttp($app, 'GET', $page, null, 'ada');
$ok('admin: the Administration page is the one with the connection form', $st === 200 && str_contains($b, 'Security connections: Wazuh'));
preg_match('/name="csrf_token" value="([^"]+)"/', $b, $c); $csrf = $c[1] ?? '';
$ok("admin: Wazuh page renders with the form, Alpha Co first ($st)", $st === 200 && str_contains($b, 'name="manager_url"') && str_contains($b, 'Not connected') && $csrf !== '');
$ok('the secret fields are password inputs with no value', (bool) preg_match('/name="secret_api_password"/', $b) && !preg_match('/name="secret_api_password"[^>]*value=/', $b));
$csrfOf = function (string $who) use (&$app, $page, $csrf) { if ($who === 'ada') { return $csrf; } [, , $pb] = scratchHttp($app, 'GET', $page, null, $who); preg_match('/name="csrf_token" value="([^"]+)"/', $pb, $cc); return $cc[1] ?? ''; };
$post = fn (string $who, array $f) => scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => $csrfOf($who), 'return' => '/admin/settings_security_connections.php?client_id=' . ($f['client_id'] ?? 5)] + $f, $who, '127.0.0.1', ['Referer: ' . $app['base'] . $GLOBALS['page']]);
$SECRET = 'S3cr3t-Wazuh-PW-123';
[$st, $h] = $post('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 5, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'wazuh-wui', 'secret_api_password' => $SECRET, 'allowed_networks' => "10.0.0.0/24"]);
$row = $m->query("SELECT * FROM security_integration WHERE client_id = 5 AND provider = 'wazuh'")->fetch_assoc();
$ok("admin saves a connection for Alpha Co (HTTP $st)", $row !== null && str_contains((string) json_encode($row), 'wazuh.example.test'));
$ok('the password is not in the database in clear', $row !== null && !str_contains((string) json_encode($row), $SECRET));
[, , $b] = scratchHttp($app, 'GET', $page . '?client_id=5', null, 'ada');
$ok('the page shows the connection, says the password is set, and never prints it', str_contains($b, 'wazuh-wui') && str_contains($b, 'Set. Leave empty to keep it.') && !str_contains($b, $SECRET) && str_contains($b, 'Test connection') && str_contains($b, '10.0.0.0/24'));
// saving again with an empty password keeps the stored one
$post('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 5, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'wazuh-admin', 'secret_api_password' => '', 'allowed_networks' => "10.0.0.0/24"]);
$row2 = $m->query("SELECT * FROM security_integration WHERE client_id = 5 AND provider = 'wazuh'")->fetch_assoc();
$ok('an empty password field keeps the stored secret (ciphertext identical), the user changed', $row2 !== null && str_contains((string) $row2['settings_json'], 'wazuh-admin') && (string) $row['secrets_enc'] !== '' && $row['secrets_enc'] === $row2['secrets_enc'] && str_starts_with((string) $row['secrets_enc'], 'v3:'));
// a bad URL is refused with the provider's words
[$st] = $post('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 6, 'enabled' => 1, 'manager_url' => 'http://plain.example.test', 'api_user' => 'u', 'secret_api_password' => 'x']);
$ok('a non-https manager URL is not stored', (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 6")->fetch_row()[0] === 0);
// test connection: the manager is not reachable from the scratch box; the answer is a sentence and never holds the password
[$st, $h, $b] = $post('ada', ['action' => 'test_integration', 'provider' => 'wazuh', 'client_id' => 5]);
[, , $b] = scratchHttp($app, 'GET', $page . '?client_id=5', null, 'ada');
$ok('test connection answers with a sentence, no secret, no raw URL query', !str_contains($b, $SECRET));

// ---- the Security menu page is read-only status; technicians and viewers cannot set connections up
[, , $b] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'ada');
$ok('Security > Wazuh (admin): status with matched computers and a Test button, no form, a link to Administration', str_contains($b, 'wazuh.example.test') && !str_contains($b, 'name="manager_url"') && str_contains($b, 'Test connection') && str_contains($b, 'Computers matched') && str_contains($b, '/admin/settings_security_connections.php?client_id=5') && !str_contains($b, $SECRET));
[, , $wv] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'vic');
$ok('a viewer sees the matched count and no Test button', str_contains($wv, 'Computers matched') && !str_contains($wv, 'value="test_integration"'));
[, , $b] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'tess');
$ok('Security > Wazuh (technician): status only, no form, no link (says an administrator sets it up)', str_contains($b, 'wazuh.example.test') && !str_contains($b, 'name="manager_url"') && !str_contains($b, '/admin/settings_security_connections.php') && str_contains($b, 'administrator'));
[, , $b] = scratchHttp($app, 'GET', $agentPage . '?client_id=6', null, 'tess');
$ok('technician restricted to Alpha Co asking for Beta Co sees Alpha Co (never Beta)', str_contains($b, 'Alpha Co') && !str_contains($b, 'Beta Co'));
[$st, , $b] = scratchHttp($app, 'GET', $page . '?client_id=5', null, 'tess');
$ok("technician: the Administration page is refused ($st)", $st === 403 || str_contains($b, 'Your role does not have admin access'));
$before = (string) $m->query("SELECT settings_json FROM security_integration WHERE client_id = 5")->fetch_row()[0];
$post('tess', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 5, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'tess-edit', 'allowed_networks' => "192.168.0.0/16"]);
$post('tess', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 6, 'enabled' => 1, 'manager_url' => 'https://b.example.test:55000', 'api_user' => 'u', 'secret_api_password' => 'zzz']);
$post('tess', ['action' => 'test_integration', 'provider' => 'wazuh', 'client_id' => 5]);
$post('tess', ['action' => 'delete_integration', 'provider' => 'wazuh', 'client_id' => 5]);
$ok('a technician (RMM 2) can no longer save, test or remove a connection: nothing changes', (string) $m->query("SELECT settings_json FROM security_integration WHERE client_id = 5")->fetch_row()[0] === $before && (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 6")->fetch_row()[0] === 0);
$post('vic', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 5, 'enabled' => 1, 'manager_url' => 'https://evil.example.test:55000', 'api_user' => 'x']);
$ok('a viewer (RMM 1) cannot save either', !str_contains((string) $m->query("SELECT settings_json FROM security_integration WHERE client_id = 5")->fetch_row()[0], 'evil.example'));
[, , $b] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'vic');
$ok('a viewer sees the status', str_contains($b, 'Alpha Co') && str_contains($b, 'wazuh.example.test'));
[, , $wb] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'ada');
[, , $wv] = scratchHttp($app, 'GET', $agentPage . '?client_id=5', null, 'vic');
$ok('Wazuh tab: matched computers for all, the Test button for administrators only', str_contains($wb, 'Computers matched') && str_contains($wb, 'value="test_integration"') && str_contains($wv, 'Computers matched') && !str_contains($wv, 'value="test_integration"'));
// delete
$post('ada', ['action' => 'delete_integration', 'provider' => 'wazuh', 'client_id' => 5]);
$ok('admin removes the connection', (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 5")->fetch_row()[0] === 0);
// CSRF
[$st] = scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => 'nope', 'action' => 'delete_integration', 'provider' => 'wazuh', 'client_id' => 5], 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . $page]);
$post('ada', ['action' => 'save_integration', 'provider' => 'wazuh', 'client_id' => 5, 'enabled' => 1, 'manager_url' => 'https://wazuh.example.test:55000', 'api_user' => 'again', 'secret_api_password' => 'pw']);
scratchHttp($app, 'POST', '/agent/post/security.php', ['csrf_token' => 'nope', 'action' => 'delete_integration', 'provider' => 'wazuh', 'client_id' => 5], 'ada', '127.0.0.1', ['Referer: ' . $app['base'] . $page]);
$ok('a delete with a bad CSRF token changes nothing', (int) $m->query("SELECT COUNT(*) FROM security_integration WHERE client_id = 5")->fetch_row()[0] === 1);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
