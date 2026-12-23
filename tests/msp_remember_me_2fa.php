<?php
// A remember-me cookie alone (no password) never signs in an account that has two-factor, unless "Allow remember-me to skip two-factor" is on.
// Run: SCRATCH_TABLES="users user_roles user_settings user_role_permissions modules remember_tokens settings security_settings logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_remember_me_2fa.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (2, 'Tech', 0)");
// An ordinary account: not an administrator, no vault access.
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_role_id) VALUES (1, 'Tech', 't@x.test', 'x', 1, 1, 2)");
$_SERVER['REMOTE_ADDR'] = '203.0.113.5'; $_SERVER['HTTP_USER_AGENT'] = 'Browser/1';
$claim = function (string $raw) use ($m): array {
    $h = hash('sha256', $raw);
    $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = 1, remember_token_created_at = NOW()");

    return secRememberMeClaim($m, $raw, 30);
};
$ok('the account is one that may skip the second factor at the password step', secRememberMeMaySkipMfa($m, 1));
$ok('without two-factor the cookie signs in', $claim('a')['uid'] === 1);
$m->query("UPDATE users SET user_token = 'SEED' WHERE user_id = 1");
$r = $claim('b');
$ok('with two-factor and the setting off the cookie does not sign in', $r['uid'] === 0 && $r['event'] === 'refused');
$ok('and the cookie is kept for the password step', (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', 'b') . "'")->fetch_row()[0] === 1);
$m->query("INSERT INTO security_settings (setting_key, setting_value) VALUES ('remember_me_skips_mfa', '1')");
secSettingsAll($m, true);
$ok('with "Allow remember-me to skip two-factor" on it signs in', $claim('c')['uid'] === 1);
echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
