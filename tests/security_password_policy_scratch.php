<?php
// Password floor and two-factor grace on a SCRATCH database. Run: bash tests/lib/with_scratch_db.sh php tests/security_password_policy_scratch.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require $root . '/includes/security_policy.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO settings (company_id, config_timezone) VALUES (1, 'Pacific/Auckland')");
$m->query("INSERT INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$m->query("REPLACE INTO security_settings (setting_key, setting_value) VALUES ('password_min_length', '8'), ('mfa_policy', 'all'), ('mfa_policy_since', '2020-01-01 00:00:00'), ('mfa_grace_days', '7')");
$ok('a stored minimum below 12 reads as 12', secSettingInt('password_min_length', $m) === 12);
$ok('11 characters are refused for a new password', str_contains((string) secPasswordPolicyError('Xk7!qLm2#vR', [], $m), 'at least 12'));
$ok('12 characters are accepted', secPasswordPolicyError('Xk7!qLm2#vR9', [], $m) === null);
$short = secPasswordHash('Xk7!qLm2');
$ok('an existing shorter password still verifies', password_verify('Xk7!qLm2', $short));
date_default_timezone_set('America/New_York');
$m->query("INSERT INTO users SET user_name = 'Zed', user_email = 'zed@scratch.test', user_password = 'x', user_type = 1, user_role_id = 3, user_status = 1, user_auth_method = 'local', user_token = '', user_created_at = '2026-03-01 12:00:00'");
$st = secMfaEnforcementState($m, (int) $m->insert_id);
$want = (new DateTimeImmutable('2026-03-01 12:00:00', new DateTimeZone('Pacific/Auckland')))->getTimestamp() + 7 * 86400;
$ok('the grace period is counted in the company time zone, whatever PHP runs with', $st['grace_ends'] === $want);
echo $fail ? "FAILED $fail\n" : "ALL PASS\n"; exit($fail ? 1 : 0);
