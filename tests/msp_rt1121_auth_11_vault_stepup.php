<?php
// MSP-AUTH-11: the vault reveal step-up goes through the ACCOUNT's counted re-authentication (users.user_failed_login_count, audited), so a second
// session / a new login cannot reset the guess counter the way the PHP-session counter could. Real vaultRevealRequest-style handler on a scratch DB.
// Run: SCRATCH_TABLES="users user_roles user_settings logs security_settings credentials user_client_permissions clients" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_11_vault_stepup.php
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$src = file_get_contents($root . '/includes/vault_reveal.php');
$ok('vault_reveal.php verifies the step-up password with secReauthPasswordResult (no bare password_verify on the user row)', str_contains($src, 'secReauthPasswordResult(') && !str_contains($src, 'password_verify($pw,'));
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/vault_reveal.php';
$h = $m->real_escape_string(secPasswordHash('Vault-User-Pass-123'));
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (1, 'V', 'v@x.test', '$h', 1, 1)");
$m->query("INSERT INTO credentials (credential_id, credential_name, credential_client_id, credential_username, credential_password) VALUES (9, 'Cred', 0, '', '')");
$cnt = fn () => (int) $m->query("SELECT user_failed_login_count FROM users WHERE user_id = 1")->fetch_row()[0];
$actor = ['id' => 1, 'name' => 'V', 'is_admin' => true, 'perm' => 3, 'has_password' => true];
$st = [];
for ($i = 0; $i < 7; $i++) {
    $fresh = [];   // a NEW PHP session every time: the old session-scoped counter never reached its limit this way
    $st[] = vaultReveal($m, $fresh, $actor, ['credential_id' => 9, 'field' => 'password', 'mode' => 'reveal', 'stepup_password' => "wrong-$i"])['status'];
}
$ok('seven wrong step-up passwords from seven fresh sessions: 401 x5 then 429 (' . implode(',', $st) . ')', $st === [401, 401, 401, 401, 401, 429, 429]);
$ok('the failures are on the ACCOUNT counter (' . $cnt() . ')', $cnt() === 5);
$fresh = [];
$r = vaultReveal($m, $fresh, $actor, ['credential_id' => 9, 'field' => 'password', 'mode' => 'reveal', 'stepup_password' => 'Vault-User-Pass-123']);
$ok('while the account is locked even the right password is 429 stepup_locked (' . $r['status'] . ')', $r['status'] === 429 && ($r['body']['error'] ?? '') === 'stepup_locked');
$m->query("UPDATE users SET user_failed_login_at = UTC_TIMESTAMP() - INTERVAL 6 MINUTE WHERE user_id = 1");
$fresh = [];
$r = vaultReveal($m, $fresh, $actor, ['credential_id' => 9, 'field' => 'password', 'mode' => 'reveal', 'stepup_password' => 'Vault-User-Pass-123']);
$ok('after the window the right password passes the step-up (status ' . $r['status'] . ', not 401/429) and resets the counter', !in_array($r['status'], [401, 429], true) && $cnt() === 0);
$ok('secReauthPassword() keeps its bool contract', secReauthPassword($m, 1, 'nope') === false && secReauthPassword($m, 1, 'Vault-User-Pass-123') === true);
exit($fail ? 1 : 0);
