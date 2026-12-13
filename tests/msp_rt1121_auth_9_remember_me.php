<?php
// MSP-AUTH-9: the remember-me cookie is claimed ATOMICALLY (one conditional UPDATE) and reuse is detected, with a short grace window for the
// browser's own parallel requests. Real secRememberMeClaim() on a scratch DB, with real parallel PHP processes for the race.
// Run: SCRATCH_TABLES="users user_roles user_settings remember_tokens settings security_settings logs" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_9_remember_me.php
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
$mk = fn () => new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';
if (($argv[1] ?? '') === 'child') {   // one racing request: print the claim event
    if (!function_exists('secRememberMeClaim')) { echo "none\n"; exit; }
    $r = secRememberMeClaim($mk(), $argv[2], 30);
    echo $r['event'], ($r['new_token'] !== null ? '+token' : ''), "\n";
    exit;
}
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = $mk(); $m->query("SET SESSION sql_mode=''");
$ok('secRememberMeClaim exists', function_exists('secRememberMeClaim'));
if (!function_exists('secRememberMeClaim')) { echo "the old code rotates with a bare UPDATE ... WHERE token = old and never looks at affected_rows\n"; exit(1); }
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (2, 'Tech', 0), (3, 'Admin', 1)");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_role_id) VALUES (1, 'Tech', 't@x.test', 'x', 1, 1, 2), (2, 'Admin', 'a@x.test', 'x', 1, 1, 3), (3, 'Other', 'o@x.test', 'x', 1, 1, 2)");
$m->query("UPDATE users SET user_token = 'SEED' WHERE user_id = 2");   // admin WITH MFA: a cookie may not stand in for the second factor
$put = function (int $uid, string $raw, string $created = 'NOW()') use ($m) { $h = hash('sha256', $raw); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = $uid, remember_token_created_at = $created"); };
$rows = fn (int $uid) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0];

// 1. a normal use rotates exactly once and keeps the original issue time
$put(1, 'cookie-one', "NOW() - INTERVAL 2 DAY"); $put(1, 'second-device');
$r = secRememberMeClaim($m, 'cookie-one', 30);
$ok('first use: ok, session for user 1, a new cookie value', $r['event'] === 'ok' && $r['uid'] === 1 && is_string($r['new_token']) && strlen($r['new_token']) === 128);
$rot = $m->query("SELECT remember_token_created_at c FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', (string) $r['new_token']) . "'")->fetch_assoc();
$ok('the issue time is preserved (use does not extend the expiry)', $rot && strtotime($rot['c']) < time() - 86400);
$ok('the old value is no longer a live token', (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', 'cookie-one') . "'")->fetch_row()[0] === 0);

// 2. the old cookie again straight away = the same browser's parallel request: a session, no rotation, nothing revoked
$r2 = secRememberMeClaim($m, 'cookie-one', 30);
$ok('replay inside the grace window: session but NO new token, nothing revoked', $r2['event'] === 'grace' && $r2['uid'] === 1 && $r2['new_token'] === null && $rows(1) === 2);

// 3. replay after the grace window = stolen cookie: every token of the account is revoked, and it is logged by the caller
$m->query("UPDATE remember_tokens SET remember_token_token = CONCAT('used:', UNIX_TIMESTAMP() - 120, ':', SUBSTRING_INDEX(remember_token_token, ':', -1)) WHERE remember_token_token LIKE 'used:%'");
$r3 = secRememberMeClaim($m, 'cookie-one', 30);
$ok('replay after the grace window: reuse, no session', $r3['event'] === 'reuse' && $r3['uid'] === 0 && ($r3['reuse_uid'] ?? 0) === 1);
$ok("reuse revokes ALL of the account's remember-me tokens (the other device too)", $rows(1) === 0);
$put(3, 'u3-cookie');
$ok('and the new value that the thief never saw is dead as well', secRememberMeClaim($m, (string) $r['new_token'], 30)['uid'] === 0);
$ok("the other user's cookie still works", secRememberMeClaim($m, 'u3-cookie', 30)['event'] === 'ok');

// 4. the race: 8 processes present ONE cookie at once. Exactly one rotates; the rest are grace; nobody is revoked.
$put(1, 'race-cookie');
$procs = [];
for ($i = 0; $i < 8; $i++) { $procs[] = proc_open([PHP_BINARY, __FILE__, 'child', 'race-cookie'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i]); }
$ev = [];
foreach ($procs as $i => $p) { $ev[] = trim(stream_get_contents($pipes[$i][1])); proc_close($p); }
$cnt = array_count_values($ev);
$ok('race: exactly ONE of 8 parallel requests rotated the token (' . json_encode($cnt) . ')', ($cnt['ok+token'] ?? 0) === 1 && ($cnt['grace'] ?? 0) === 7);
$ok('race: the account still has its single live token (no revocation)', $rows(1) === 1);

// 5. MFA admin: a valid cookie is refused (never a session) and is NOT rotated or revoked
$put(2, 'admin-cookie');
$r5 = secRememberMeClaim($m, 'admin-cookie', 30);
$ok('admin with MFA: refused, cookie kept', $r5['event'] === 'refused' && $r5['uid'] === 0 && $rows(2) === 1);

// 6. unknown and expired cookies are plain "none"
$put(3, 'expired-cookie', 'NOW() - INTERVAL 40 DAY');
$ok('unknown cookie: none', secRememberMeClaim($m, 'never-issued', 30)['event'] === 'none');
$ok('expired cookie: none', secRememberMeClaim($m, 'expired-cookie', 30)['event'] === 'none');

// 7. wiring
$ac = file_get_contents($root . '/includes/auth_check.php');
$ok('auth_check.php uses the claim, logs and audits the reuse, and no longer rotates with a bare UPDATE', str_contains($ac, 'secRememberMeClaim(') && str_contains($ac, "'Remember-me Reuse'") && str_contains($ac, 'auth.remember_me_reuse') && !str_contains($ac, 'WHERE remember_token_token = \'$escaped_hash\''));
$ok("the 'used:' markers are hidden from the token lists", str_contains(file_get_contents($root . '/agent/user/user_security.php'), "NOT LIKE 'used:%'") && str_contains(file_get_contents($root . '/admin/users.php'), "NOT LIKE 'used:%'"));
exit($fail ? 1 : 0);
