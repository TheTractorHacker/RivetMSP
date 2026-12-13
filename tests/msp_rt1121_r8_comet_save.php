<?php
// Comet "Save & Test Connection" with the integration off posts no connection fields (disabled fieldset); it must not blank what is saved.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r8_comet_save.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/handler_run.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$row = fn (): array => (array) $m->query("SELECT config_comet_server_url u, config_comet_admin_user a, config_comet_verify_ssl v, config_comet_auto_ticket t, config_comet_webhook_secret w FROM settings WHERE company_id=1")->fetch_assoc();
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (1,'Admin',1)");
$m->query("INSERT INTO users (user_id,user_name,user_email,user_password,user_role_id,user_type,user_status) VALUES (1,'Adm','a@x.test','x',1,1,1)");
$m->query("INSERT INTO settings (company_id, config_comet_server_url, config_comet_admin_user, config_comet_verify_ssl, config_comet_auto_ticket, config_comet_webhook_secret) VALUES (1,'https://comet.example','svc',1,1,'ENCSECRET')");
$before = $row();
// What the browser sends when the fieldset is disabled: the token and the button only
[$out, $alert] = runPostHandler('settings_comet.php', 1, ['save_comet_settings' => 1, 'csrf_token' => 'x'], [], 'admin');
$ok('disabled-form save leaves URL, user, TLS check, auto-ticket and webhook secret untouched', $row() === $before);
[$out, $alert] = runPostHandler('settings_comet.php', 1, ['save_comet_settings' => 1, 'csrf_token' => 'x', 'config_comet_server_url' => 'https://93.184.216.34', 'config_comet_admin_user' => 'svc2', 'config_comet_webhook_secret' => 'abc'], [], 'admin');
$after = $row();
$ok('a normal save still writes the posted fields', $after['u'] === 'https://93.184.216.34' && $after['a'] === 'svc2');
$ok('a normal save with the boxes unticked turns TLS check and auto-ticket off (as before)', (int) $after['v'] === 0 && (int) $after['t'] === 0);
exit($fail ? 1 : 0);
