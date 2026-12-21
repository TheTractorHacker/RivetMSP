<?php
// Configuration management through the API follows the pages' rule; a credential with no password reads back empty. SCRATCH database, real HTTP.
// Run: bash tests/lib/with_scratch_db.sh php tests/api_config_permission_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("INSERT INTO user_roles SET role_id = 5, role_name = 'Lead', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO modules SET module_name = 'module_rmm', module_description = 'RMM'"); $mod = (int) $m->insert_id;
$m->query("INSERT INTO modules SET module_name = 'module_rmm_scripts', module_description = 'Scripts'"); $mods = (int) $m->insert_id;
$m->query("INSERT INTO modules SET module_name = 'module_credential', module_description = 'Credentials'"); $modc = (int) $m->insert_id;
foreach ([[2, $mod, 2], [2, $mods, 2], [5, $mod, 2], [5, $mods, 3], [2, $modc, 2]] as [$r, $md, $l]) { $m->query("INSERT INTO user_role_permissions SET user_role_id = $r, module_id = $md, user_role_permission_level = $l"); }
$m->query("INSERT INTO clients SET client_id = 5, client_name = 'Alpha Co', client_created_at = NOW()");
$admin = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $admin");
$tech = scratchMkUser($app, 'Tess', 'tess@scratch.test', $pw);
$lead = scratchMkUser($app, 'Lee', 'lee@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 5 WHERE user_id = $lead");
$m->query("UPDATE settings SET config_core_rmm_enabled = 1, config_rmm_approve_scripts_lvl3 = 1");
$j = $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true]));
$m->query("UPDATE endpoint_agent_settings SET enabled = 1, service_url = 'https://s.example.test', features_json = '$j' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
foreach ([$admin, $tech, $lead] as $u) { $m->query("INSERT INTO api_tokens (token_user_id, token_hash) VALUES ($u, SHA2('tok$u', 256))"); }
$api = fn (int $u, string $method, string $path, ?array $body = null) => scratchHttp($app, $method, "/api/v1/$path", $body === null ? null : json_encode($body), "api$u", '127.0.0.1', ["Authorization: Bearer tok$u", 'Content-Type: application/json']);
$make = fn (int $u, string $name) => $api($u, 'POST', 'endpoint_devices/security_config/profiles?client_id=5', ['client_id' => 5, 'provider' => 'clamav', 'format' => 'json', 'name' => $name, 'body' => '{"clamd.MaxThreads": 4}']);
$count = fn () => (int) $m->query('SELECT COUNT(*) FROM security_config_profile')->fetch_row()[0];
[$st] = $make($tech, 'T'); $ok("technician cannot create a profile ($st)", $st === 403 && $count() === 0);
[$st, , $b] = $make($lead, 'L'); $ok("manager can ($st " . substr($b, 0, 80) . ')', $st < 300 && $count() === 1);
[$st] = $make($admin, 'A'); $ok("administrator can ($st)", $st < 300 && $count() === 2);
$pid = (int) $m->query('SELECT id FROM security_config_profile ORDER BY id LIMIT 1')->fetch_row()[0];
[$st] = $api($tech, 'DELETE', "endpoint_devices/security_config/profiles/$pid?client_id=5"); $ok("technician cannot delete one ($st)", $st === 403 && $count() === 2);
[$st] = $api($tech, 'GET', 'endpoint_devices/security_config/profiles?client_id=5'); $ok("technician cannot read configuration either ($st)", $st === 403);
[$st] = $api($lead, 'GET', 'endpoint_devices/security_config/profiles?client_id=5'); $ok("manager reads it ($st)", $st === 200);
$m->query("INSERT INTO credentials SET credential_id = 9, credential_name = 'No password', credential_username = NULL, credential_password = NULL, credential_client_id = 5");
$m->query("INSERT INTO security_config_revision SET client_id = 5, profile_id = 99999, number = 1, provider = 'clamav', schema_version = 1, format = 'json', layer = 'client', layer_ref = '', body = '{}', content_hash = '" . str_repeat('e', 64) . "', created_by = $tech, created_by_role = 'technician', created_at = NOW()");
$gone = (int) $m->insert_id;
$m->query("INSERT INTO security_config_approval SET client_id = 5, revision_id = $gone, status = 'pending', requested_by = $tech, requested_role = 'technician', created_at = NOW()");
[$st] = $api($admin, 'POST', "endpoint_devices/security_config/revisions/$gone/approve", ['client_id' => 5]);
$ok("approving a revision of a deleted profile is refused through the API too ($st)", $st === 409 && (string) $m->query("SELECT status FROM security_config_approval WHERE revision_id = $gone")->fetch_row()[0] === 'pending');

// ClamAV requests through the API: read-only RMM users are refused, technicians are not.
$m->query("INSERT INTO user_roles SET role_id = 6, role_name = 'ViewOnly', role_is_admin = 0, role_description = ''");
$m->query("INSERT INTO user_role_permissions SET user_role_id = 6, module_id = $mod, user_role_permission_level = 1");
$view = scratchMkUser($app, 'Vic', 'vic@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 6 WHERE user_id = $view");
$m->query("INSERT INTO api_tokens (token_user_id, token_hash) VALUES ($view, SHA2('tok$view', 256))");
$m->query("INSERT INTO endpoint_agent_devices SET device_id = 12, install_id = UUID(), hostname = 'alpha-pc', client_id = 5, link_state = 'linked', first_seen_at = NOW()");
$m->query("INSERT INTO rmm_device_state SET device_id = 12, capabilities_json = '[\"clamav:status\"]'");
$m->query("UPDATE endpoint_agent_settings SET features_json = '" . $m->real_escape_string(json_encode(['security_config' => true, 'security_providers' => true, 'config_management' => true, 'clamav' => true, 'jobs' => true])) . "' WHERE id = 1"); @unlink($app['dir'] . '/backups/rmm-state/rmm_state.json');
$jobs = fn () => (int) $m->query('SELECT COUNT(*) FROM clamav_job')->fetch_row()[0];
[$st] = $api($view, 'POST', 'endpoint_devices/clamav/devices/12/status', []); $ok("read-only user cannot queue a status check ($st)", $st === 403 && $jobs() === 0);
[$st] = $api($view, 'GET', 'endpoint_devices/clamav/scans?client_id=5'); $ok("and can still read the history ($st)", $st === 200);
[$st] = $api($tech, 'POST', 'endpoint_devices/clamav/devices/12/status', []); $ok("a technician can ($st)", $st < 300 && $jobs() === 1);

// a credential read needs the phone's biometric proof: register a test key and sign a fresh challenge
$key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048]);
$pem = $m->real_escape_string((string) openssl_pkey_get_details($key)['key']);
$m->query("INSERT INTO api_biometric_keys SET user_id = $admin, device_public_key_pem = '$pem'");
$challenge = random_bytes(32);
$m->query('CREATE TABLE IF NOT EXISTS api_passkey_challenges (challenge_token VARCHAR(64) NOT NULL PRIMARY KEY, challenge_b64u VARCHAR(100) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');   // created lazily by auth.php
$m->query("INSERT INTO api_passkey_challenges SET challenge_token = 'chal1', challenge_b64u = '" . rtrim(strtr(base64_encode($challenge), '+/', '-_'), '=') . "', created_at = NOW()");
openssl_sign($challenge, $sig, $key, OPENSSL_ALGO_SHA256);
[$st, , $b] = scratchHttp($app, 'GET', '/api/v1/credentials/9', null, "api$admin", '127.0.0.1', ["Authorization: Bearer tok$admin", 'X-Biometric-Challenge-Token: chal1', 'X-Biometric-Signature: ' . base64_encode($sig)]);
$d = json_decode($b, true);
$ok("a credential without a password reads back empty ($st)", $st === 200 && ($d['data']['password'] ?? $d['password'] ?? null) === '');
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
