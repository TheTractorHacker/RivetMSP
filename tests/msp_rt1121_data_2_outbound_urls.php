<?php
// MSP-DATA-2 (red team 2026-11-21): admin-supplied outbound URLs (S3 endpoint, AI provider, RMM, UniFi) are vetted when saved, with a
// per-integration "allow private (LAN) address" switch (default off); an unchanged stored LAN value keeps working; no curl/SDK text is shown.
// Run: SCRATCH_TABLES="users user_roles user_settings logs platform_settings ai_providers rmm_integrations unifi_integrations settings clients" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_data_2_outbound_urls.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';
if (!function_exists('rivetOutboundUrlProblem')) { $ok('rivetOutboundUrlProblem exists', false); exit(1); }
$P = fn (string $kind, string $url, ?string $cur = null, bool $https = false, ?bool $allow = null) => rivetOutboundUrlProblem($m, $kind, $url, $cur, $https, $allow);

// ---- the policy
$ok('a public address is accepted (literal public IP; no DNS needed)', $P('s3', 'https://8.8.8.8:9000') === null);
$ok('blank (AWS default) is accepted', $P('s3', '') === null);
foreach (['http://127.0.0.1:9000', 'http://10.0.0.5:9000', 'https://192.168.1.10', 'http://172.16.0.1', 'http://169.254.169.254/latest/meta-data/', 'http://[::1]/', 'http://[fd00::1]/', 'http://[::ffff:10.0.0.1]/',
          'http://localhost:9000', 'http://2130706433/', 'http://127.1/', 'http://0x7f.0.0.1/', 'http://100.64.0.1/', 'http://0.0.0.0/'] as $u) {
    $ok("default (switch off): $u is refused", $P('s3', $u) !== null);
}
$ok('userinfo / backslash / whitespace tricks are refused', $P('s3', 'http://8.8.8.8@127.0.0.1/') !== null && $P('s3', "http://8.8.8.8\\@127.0.0.1/") !== null && $P('s3', "http://8.8.8.8/ x") !== null);
$ok('non-http schemes are refused', $P('s3', 'file:///etc/passwd') !== null && $P('s3', 'gopher://8.8.8.8/') !== null && $P('s3', 'ftp://8.8.8.8/') !== null);
$ok('https-only integrations refuse plain http', $P('rmm', 'http://8.8.8.8/', null, true) !== null && $P('rmm', 'https://8.8.8.8/', null, true) === null);
$ok('the refusal text is fixed and reflects nothing', !str_contains((string) $P('s3', 'http://10.1.2.3:9000/x?secret=1'), '10.1.2.3'));
// ---- the per-integration switch
$ok('the switch defaults to off', rivetOutboundAllowPrivate($m, 's3') === false);
rivetSetOutboundAllowPrivate($m, 's3', true);
$ok('switch on: a LAN address is accepted', $P('s3', 'http://10.0.0.5:9000') === null && $P('s3', 'http://192.168.1.10') === null);
$ok('switch on: loopback is STILL refused', $P('s3', 'http://127.0.0.1:9000') !== null && $P('s3', 'http://localhost:9000') !== null && $P('s3', 'http://[::1]/') !== null && $P('s3', 'http://[::ffff:127.0.0.1]/') !== null);
$ok('a stored loopback value, unchanged, keeps working', $P('s3', 'http://127.0.0.1:9000', 'http://127.0.0.1:9000') === null);
$ok('switch on: link-local / cloud metadata, this-network, multicast and reserved are STILL refused', $P('s3', 'http://169.254.169.254/') !== null && $P('s3', 'http://0.0.0.0/') !== null && $P('s3', 'http://224.0.0.1/') !== null && $P('s3', 'http://[fe80::1]/') !== null && $P('s3', 'http://[::ffff:169.254.169.254]/') !== null && $P('s3', 'http://240.0.0.1/') !== null);
$ok('the switch is per integration: ai is still off', rivetOutboundAllowPrivate($m, 'ai') === false && $P('ai', 'http://10.0.0.5/v1') !== null);
$ok('an explicit override beats the stored value (form submitted with the box ticked)', $P('ai', 'http://10.0.0.5/v1', null, false, true) === null && $P('s3', 'http://10.0.0.5/', null, false, false) !== null);
rivetSetOutboundAllowPrivate($m, 's3', false);
// ---- upgrade safety: an unchanged stored LAN value is not re-judged
$ok('UPGRADE: the stored LAN endpoint, re-saved unchanged (switch off), is accepted', $P('s3', 'http://10.0.0.5:9000', 'http://10.0.0.5:9000') === null && $P('s3', 'HTTP://10.0.0.5:9000/', 'http://10.0.0.5:9000') === null);
$ok('UPGRADE: a CHANGED LAN endpoint is judged', $P('s3', 'http://10.0.0.6:9000', 'http://10.0.0.5:9000') !== null);
$ok('UPGRADE: a stored value is not a loophole for a different host', $P('s3', 'http://169.254.169.254/', 'http://10.0.0.5:9000') !== null);

// ---- no reflected curl/SDK/remote text
$msgs = ["cURL error: Failed to connect to 10.9.8.7 port 9000 after 3 ms: Connection refused", "UniFi API HTTP 500: {\"internal\":\"secret-body-7\"}", "Tactical RMM API returned HTTP 502: <html>upstream 10.1.1.1</html>",
         "cURL error: SSL certificate problem: self-signed certificate (10.4.4.4)", "Tactical RMM API: 401 Unauthorized — check API key", "Error executing \"HeadBucket\" on \"http://10.0.0.5/b\"; AWS HTTP error: cURL error 7"];
foreach ($msgs as $msg) {
    $out = rivetSafeIntegrationError(new RuntimeException($msg));
    $ok('fixed text for: ' . substr($msg, 0, 40), $out !== '' && !preg_match('/10\.\d+\.\d+\.\d+|secret-body|<html|cURL|upstream|HeadBucket/', $out));
}
$ok('a 401 still tells the admin to check the key', str_contains(rivetSafeIntegrationError(new RuntimeException('Tactical RMM API: 401 Unauthorized')), 'credentials'));

// ---- the real handlers
$hash = password_hash('x', PASSWORD_DEFAULT);
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','$hash',1,1,1)");
$m->query("INSERT INTO settings (company_id) VALUES (1) ON DUPLICATE KEY UPDATE company_id = 1");
$run = fn (string $h, array $post) => runPostHandler($h, 1, $post, [], 'admin');
// AI provider
[$o, $al] = $run('ai_provider.php', ['add_ai_provider' => 1, 'provider' => 'Evil', 'url' => 'http://169.254.169.254/latest', 'api_key' => 'k']);
$ok("AI add: metadata URL refused ($al)", (int) $one("SELECT COUNT(*) FROM ai_providers") === 0 && str_contains($al, 'not allowed'));
[$o, $al] = $run('ai_provider.php', ['add_ai_provider' => 1, 'provider' => 'Lan', 'url' => 'http://10.0.0.9:11434/v1', 'api_key' => 'k']);
$ok("AI add: private URL refused while the switch is off ($al)", (int) $one("SELECT COUNT(*) FROM ai_providers") === 0);
[$o, $al] = $run('ai_provider.php', ['add_ai_provider' => 1, 'provider' => 'Lan', 'url' => 'http://10.0.0.9:11434/v1', 'api_key' => 'k', 'outbound_allow_private_present' => 1, 'outbound_allow_private' => 1]);
$ok("AI add: private URL accepted with the switch ticked, and the switch is stored ($al)", (int) $one("SELECT COUNT(*) FROM ai_providers") === 1 && $one("SELECT setting_value FROM platform_settings WHERE setting_key='outbound_allow_private_ai'") === '1');
[$o, $al] = $run('ai_provider.php', ['add_ai_provider' => 1, 'provider' => 'Pub', 'url' => 'https://8.8.8.8/v1', 'api_key' => 'k', 'outbound_allow_private_present' => 1]);
$ok("AI add: public URL accepted and un-ticking the box switches it off ($al)", (int) $one("SELECT COUNT(*) FROM ai_providers") === 2 && $one("SELECT setting_value FROM platform_settings WHERE setting_key='outbound_allow_private_ai'") === '0');
$id = (int) $one("SELECT ai_provider_id FROM ai_providers WHERE ai_provider_name='Lan'");
[$o, $al] = $run('ai_provider.php', ['edit_ai_provider' => 1, 'provider_id' => $id, 'provider' => 'Lan renamed', 'url' => 'http://10.0.0.9:11434/v1']);
$ok("AI edit: renaming a provider whose stored LAN URL is unchanged still works with the switch off ($al)", $one("SELECT ai_provider_name FROM ai_providers WHERE ai_provider_id=$id") === 'Lan renamed');
[$o, $al] = $run('ai_provider.php', ['edit_ai_provider' => 1, 'provider_id' => $id, 'provider' => 'Lan renamed', 'url' => 'http://169.254.169.254/x']);
$ok("AI edit: pointing it at the metadata address is refused ($al)", $one("SELECT ai_provider_api_url FROM ai_providers WHERE ai_provider_id=$id") === 'http://10.0.0.9:11434/v1');
// RMM
$m->query("INSERT INTO rmm_integrations (id, name, type, api_url, web_url, api_key_enc, enabled) VALUES (5, 'Tac', 'tactical_rmm', 'https://10.0.0.20', 'https://10.0.0.20', 'x', 1)");
[$o, $al] = $run('settings_rmm.php', ['save_rmm_integration' => 1, 'integration_id' => 5, 'integration_name' => 'Tac2', 'integration_type' => 'tactical_rmm', 'integration_api_url' => 'https://10.0.0.20', 'integration_web_url' => 'https://10.0.0.20', 'integration_enabled' => 1]);
$ok("RMM edit: unchanged on-prem Tactical URL keeps saving with the switch off ($al)", $one("SELECT name FROM rmm_integrations WHERE id=5") === 'Tac2');
[$o, $al] = $run('settings_rmm.php', ['save_rmm_integration' => 1, 'integration_id' => 5, 'integration_name' => 'Tac3', 'integration_type' => 'tactical_rmm', 'integration_api_url' => 'https://169.254.169.254', 'integration_web_url' => '', 'integration_enabled' => 1]);
$ok("RMM edit: a new metadata URL is refused ($al)", $one("SELECT name FROM rmm_integrations WHERE id=5") === 'Tac2' && $one("SELECT api_url FROM rmm_integrations WHERE id=5") === 'https://10.0.0.20');
[$o, $al] = $run('settings_rmm.php', ['save_rmm_integration' => 1, 'integration_id' => 0, 'integration_name' => 'New', 'integration_type' => 'tactical_rmm', 'integration_api_url' => 'https://10.0.0.21', 'integration_api_key' => 'k', 'integration_enabled' => 1]);
$ok("RMM add: a new LAN URL needs the switch ($al)", (int) $one("SELECT COUNT(*) FROM rmm_integrations") === 1);
[$o, $al] = $run('settings_rmm.php', ['save_rmm_integration' => 1, 'integration_id' => 0, 'integration_name' => 'New', 'integration_type' => 'tactical_rmm', 'integration_api_url' => 'https://10.0.0.21', 'integration_api_key' => 'k', 'integration_enabled' => 1, 'outbound_allow_private_present' => 1, 'outbound_allow_private' => 1]);
$ok("RMM add: with the switch ticked it is accepted ($al)", (int) $one("SELECT COUNT(*) FROM rmm_integrations") === 2);
// UniFi
$m->query("INSERT INTO unifi_integrations (id, name, type, host, port, verify_ssl, api_key_enc, enabled) VALUES (7, 'UDM', 'local', '10.1.0.30', 443, 0, 'x', 1)");
[$o, $al] = $run('settings_unifi.php', ['save_unifi_integration' => 1, 'integration_id' => 7, 'integration_name' => 'UDM2', 'integration_type' => 'local', 'integration_host' => '10.1.0.30', 'integration_port' => 443, 'integration_enabled' => 1]);
$ok("UniFi edit: unchanged LAN controller keeps saving with the switch off ($al)", $one("SELECT name FROM unifi_integrations WHERE id=7") === 'UDM2');
[$o, $al] = $run('settings_unifi.php', ['save_unifi_integration' => 1, 'integration_id' => 7, 'integration_name' => 'UDM3', 'integration_type' => 'local', 'integration_host' => '10.1.0.31', 'integration_port' => 443, 'integration_enabled' => 1]);
$ok("UniFi edit: a different LAN host is refused until the switch is ticked ($al)", $one("SELECT host FROM unifi_integrations WHERE id=7") === '10.1.0.30');
[$o, $al] = $run('settings_unifi.php', ['save_unifi_integration' => 1, 'integration_id' => 7, 'integration_name' => 'UDM3', 'integration_type' => 'local', 'integration_host' => '10.1.0.31', 'integration_port' => 443, 'integration_enabled' => 1, 'outbound_allow_private_present' => 1, 'outbound_allow_private' => 1]);
$ok("UniFi edit: ... and accepted once it is ($al)", $one("SELECT host FROM unifi_integrations WHERE id=7") === '10.1.0.31');
[$o, $al] = $run('settings_unifi.php', ['save_unifi_integration' => 1, 'integration_id' => 7, 'integration_name' => 'UDM3', 'integration_type' => 'local', 'integration_host' => '169.254.169.254', 'integration_port' => 80, 'integration_enabled' => 1, 'outbound_allow_private_present' => 1, 'outbound_allow_private' => 1]);
$ok("UniFi edit: metadata is refused even with the switch on ($al)", $one("SELECT host FROM unifi_integrations WHERE id=7") === '10.1.0.31');
[$o, $al] = $run('settings_unifi.php', ['save_unifi_integration' => 1, 'integration_id' => 0, 'integration_name' => 'Cloud', 'integration_type' => 'cloud', 'integration_api_key' => 'k', 'integration_enabled' => 1]);
$ok("UniFi cloud connection (fixed api.ui.com) is untouched ($al)", (int) $one("SELECT COUNT(*) FROM unifi_integrations WHERE type='cloud'") === 1);
// the S3 handler: source-level (it needs the AWS SDK and a bucket to run)
$bk = file_get_contents($root . '/admin/post/backup.php');
$ok('S3 save: endpoint judged before the UPDATE', strpos($bk, "rivetOutboundUrlProblem(\$mysqli, 's3'") !== false && strpos($bk, "rivetOutboundUrlProblem(\$mysqli, 's3'") < strpos($bk, 'UPDATE settings SET $set WHERE company_id = 1', strpos($bk, 'save_backup_s3_settings')));
$ok('S3 test: saved secret is only used with the saved endpoint', str_contains($bk, 'rivetOutboundNormalizeUrl($test_endpoint) === rivetOutboundNormalizeUrl((string) $config_backup_s3_endpoint)'));
$ok('S3 test: SDK message is not echoed', !str_contains($bk, "nullable_htmlentities(\$e->getMessage())") && str_contains($bk, 'rivetSafeIntegrationError($e)'));
$rm = file_get_contents($root . '/admin/post/settings_rmm.php'); $un = file_get_contents($root . '/admin/post/settings_unifi.php');
$ok('settings_rmm.php: the connection test does not echo exception text', !str_contains($rm, "'error' => \$e->getMessage()"));
$ok('settings_unifi.php: test / load sites / sync do not echo exception text (only the two fixed api.ui.com cloud inspectors still do)', substr_count($un, "'error' => \$e->getMessage()") === 2 && substr_count($un, 'rivetSafeIntegrationError(') === 3);
$ok('AI: curl text is not shown', !str_contains(file_get_contents($root . '/includes/ai_functions.php'), "\$result['error'] = 'AI request failed: ' . curl_error"));
exit($fail ? 1 : 0);
