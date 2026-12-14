<?php
// RT1121-R7 data lane: the global "Mail intake settings" save is all-or-nothing (MailSettings::setMany) and a legacy global "none" authserv-id is not trusted nor blocking.
// Run: SCRATCH_TABLES="mail_intake_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_data_2_mail_settings.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/vendor/autoload.php';
use RivetMSP\Mail\MailSettings;
MailSettings::set($m, 'sender_auth_mode', 'enforce');
MailSettings::set($m, 'rate_cap_per_hour', '50');
$before = MailSettings::all($m);
$threw = false;
try { MailSettings::setMany($m, ['sender_auth_mode' => 'off', 'rate_cap_per_hour' => '9999', 'sender_auth_authserv_ids' => 'none']); } catch (\InvalidArgumentException $e) { $threw = true; }
MailSettings::flush();
$after = MailSettings::all($m);
$ok('a refused authserv list refuses the whole save', $threw);
$ok('...and nothing else was stored (mode and rate cap unchanged)', $after['sender_auth_mode'] === 'enforce' && $after['rate_cap_per_hour'] === $before['rate_cap_per_hour']);
$threw = false;
try { MailSettings::setMany($m, ['sender_auth_mode' => 'bogus']); } catch (\InvalidArgumentException $e) { $threw = true; }
$ok('an invalid mode refuses the save', $threw);
$stored = MailSettings::setMany($m, ['sender_auth_mode' => 'warn', 'rate_cap_per_hour' => '60', 'sender_auth_authserv_ids' => 'mx.example.com']);
MailSettings::flush();
$all = MailSettings::all($m);
$ok('a valid save stores every key', $stored['sender_auth_mode'] === 'warn' && $all['sender_auth_mode'] === 'warn' && $all['rate_cap_per_hour'] === '60' && $all['sender_auth_authserv_ids'] === 'mx.example.com');
$m->query("REPLACE INTO mail_intake_settings (setting_key, setting_value) VALUES ('sender_auth_authserv_ids', 'none,mx.example.com')");
MailSettings::flush();
$ok('a legacy global list containing none is read without the none', MailSettings::get($m, 'sender_auth_authserv_ids') === 'mx.example.com');
$m->query("REPLACE INTO mail_intake_settings (setting_key, setting_value) VALUES ('sender_auth_authserv_ids', 'none')");
MailSettings::flush();
$ok('a legacy global "none" reads as empty, so the form can be saved again', MailSettings::get($m, 'sender_auth_authserv_ids') === '');
$h = file_get_contents($root . '/admin/post/mailbox.php');
$ok('the handler uses the all-or-nothing save', str_contains($h, 'MailSettings::setMany($mysqli, $posted_settings)'));
exit($fail ? 1 : 0);
