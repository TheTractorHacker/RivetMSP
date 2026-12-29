<?php
// A stored integration secret is never reused when its address changes: the shared rule, then the REAL settings handlers on a scratch DB.
// Run: SCRATCH_TABLES="users user_roles user_settings user_client_permissions logs settings platform_settings ai_providers rmm_integrations unifi_integrations mailboxes mail_intake_settings comet_session_cache clients" bash tests/lib/with_scratch_db.sh php tests/msp_sec_integration_retarget.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
require __DIR__ . '/../includes/integration_retarget.php';
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$one = fn (string $s) => ($r = $m->query($s)) && ($x = $r->fetch_row()) ? $x[0] : null;

$ok('rule: other host is a move', integrationRetargeted('https://a.example.com', 'https://evil.example') === true);
$ok('rule: same host, other path or case is not', integrationRetargeted('https://a.example.com/api', 'https://A.example.com/x') === false);
$ok('rule: scheme or port change is a move', integrationRetargeted('https://a.example.com', 'http://a.example.com') && integrationRetargeted('h', 'h', 25, 587));
$ok('rule: a cleared address sends nothing', integrationRetargeted('https://a.example.com', '') === false);

$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@example.test','x',1,1,1)");
$m->query("INSERT INTO settings (company_id) VALUES (1)");
$run = fn (string $h, array $post) => runPostHandler($h, 1, $post, [], 'admin');

// AI provider (literal public addresses: no DNS needed)
$m->query("INSERT INTO ai_providers (ai_provider_id, ai_provider_name, ai_provider_api_url, ai_provider_api_key) VALUES (1,'P','https://8.8.8.8/v1','stored')");
$ai = ['edit_ai_provider' => 1, 'provider_id' => 1, 'provider' => 'P', 'api_key' => ''];
$run('ai_provider.php', $ai + ['url' => 'https://8.8.8.8/v2']);
$ok('AI: same host keeps the key', $one('SELECT ai_provider_api_key FROM ai_providers') === 'stored');
[, $al] = $run('ai_provider.php', $ai + ['url' => 'https://1.1.1.1/v1']);
$ok("AI: a new host drops the key ($al)", $one('SELECT ai_provider_api_key FROM ai_providers') === '' && str_contains($al, 'removed'));

// UniFi
$m->query("INSERT INTO unifi_integrations (id,name,type,host,port,api_key_enc,enabled) VALUES (1,'U','local','8.8.8.8',443,'stored',1)");
$uf = ['save_unifi_integration' => 1, 'integration_id' => 1, 'integration_name' => 'U', 'integration_type' => 'local', 'integration_port' => 443, 'integration_enabled' => 1, 'integration_api_key' => ''];
$run('settings_unifi.php', $uf + ['integration_host' => '8.8.8.8']);
$ok('UniFi: same host keeps the key', $one('SELECT api_key_enc FROM unifi_integrations') === 'stored');
[, $al] = $run('settings_unifi.php', $uf + ['integration_host' => '1.1.1.1']);
$ok("UniFi: a new host drops the key and switches off ($al)", $one('SELECT api_key_enc FROM unifi_integrations') === '' && (int) $one('SELECT enabled FROM unifi_integrations') === 0);

// RMM
$m->query("INSERT INTO rmm_integrations (id,name,type,api_url,api_key_enc,enabled) VALUES (1,'R','tactical_rmm','https://8.8.8.8','stored',1)");
$rmm = ['save_rmm_integration' => 1, 'integration_id' => 1, 'integration_name' => 'R', 'integration_type' => 'tactical_rmm', 'integration_enabled' => 1, 'integration_api_key' => ''];
[, $al] = $run('settings_rmm.php', $rmm + ['integration_api_url' => 'https://1.1.1.1']);
$ok("RMM: a new address without the key saves nothing ($al)", $one('SELECT api_url FROM rmm_integrations') === 'https://8.8.8.8' && str_contains($al, 'Nothing was saved'));
$run('settings_rmm.php', ['integration_api_key' => 'newkey', 'integration_api_url' => 'https://1.1.1.1'] + $rmm);
$ok('RMM: with the key typed again it moves', $one('SELECT api_url FROM rmm_integrations') === 'https://1.1.1.1' && $one('SELECT api_key_enc FROM rmm_integrations') !== 'stored');

// Comet
$m->query("UPDATE settings SET config_comet_server_url='https://8.8.8.8:8060', config_comet_admin_pass='stored', config_comet_totp_secret='stored' WHERE company_id=1");
$comet = ['save_comet_settings' => 1, 'config_comet_admin_user' => 'admin', 'config_comet_admin_pass' => '', 'config_comet_totp_secret' => ''];
$run('settings_comet.php', $comet + ['config_comet_server_url' => 'https://8.8.8.8:8060/']);
$ok('Comet: same server keeps both secrets', $one('SELECT CONCAT(config_comet_admin_pass, config_comet_totp_secret) FROM settings') === 'storedstored');
[, $al] = $run('settings_comet.php', $comet + ['config_comet_server_url' => 'https://1.1.1.1:8060']);
$ok("Comet: a new server drops both ($al)", $one('SELECT CONCAT(config_comet_admin_pass, config_comet_totp_secret) FROM settings') === '' && str_contains($al, 'removed'));

// SMTP and IMAP
foreach (['smtp' => 'edit_mail_smtp_settings', 'imap' => 'edit_mail_imap_settings'] as $k => $button) {
    $m->query("UPDATE settings SET config_{$k}_host='mail.example.com', config_{$k}_port=993, config_{$k}_password='stored' WHERE company_id=1");
    $post = [$button => 1, "config_{$k}_provider" => 'standard', "config_{$k}_port" => 993, "config_{$k}_encryption" => 'ssl', "config_{$k}_username" => 'u', "config_{$k}_password" => '', 'config_mail_oauth_client_id' => '', 'config_mail_oauth_tenant_id' => ''];
    $run('settings_mail.php', $post + ["config_{$k}_host" => 'MAIL.example.com']);
    $ok("$k: same server keeps the password", $one("SELECT config_{$k}_password FROM settings") === 'stored');
    [, $al] = $run('settings_mail.php', $post + ["config_{$k}_host" => 'other.example.net']);
    $ok("$k: a new server drops the password ($al)", $one("SELECT config_{$k}_password FROM settings") === '' && str_contains($al, 'removed'));
}

// per-mailbox IMAP password
$m->query("INSERT INTO mailboxes (mailbox_id,mailbox_name,mailbox_email,mailbox_type,mailbox_imap_host,mailbox_imap_port,mailbox_imap_encryption,mailbox_imap_username,mailbox_imap_password_enc,mailbox_active) VALUES (1,'M','m@example.test','standard_imap','mail.example.com',993,'ssl','u','stored',1)");
$mb = ['edit_mailbox' => 1, 'mailbox_id' => 1, 'mailbox_name' => 'M', 'mailbox_email' => 'm@example.test', 'mailbox_type' => 'standard_imap', 'mailbox_imap_port' => '993', 'mailbox_imap_encryption' => 'ssl', 'mailbox_imap_username' => 'u', 'mailbox_imap_password' => '', 'mailbox_active' => 1];
$run('mailbox.php', $mb + ['mailbox_imap_host' => 'mail.example.com']);
$ok('mailbox: same server keeps the password', $one('SELECT mailbox_imap_password_enc FROM mailboxes') === 'stored');
[, $al] = $run('mailbox.php', $mb + ['mailbox_imap_host' => 'other.example.net']);
$ok("mailbox: a new server drops it and switches off ($al)", $one('SELECT mailbox_imap_password_enc FROM mailboxes') === null && (int) $one('SELECT mailbox_active FROM mailboxes') === 0);
exit($fail ? 1 : 0);
