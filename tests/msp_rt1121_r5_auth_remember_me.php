<?php
// Round 5, AUTH lane: remember-me lineage. Each assertion fails on rt1121-r4 (f946a188a) and passes after the fixes:
//   R4#54  an old value whose successor was already used (C0 -> C1 -> C2, then C0) is refused and never evicts the device's live token
//   R4#55/#65/#68  signing out while holding a rotated-away value ends the chain (the stale value cannot be recovered afterwards)
//   R4#72  a recovery deletes only the token minted from THAT value, never another device's token that shares the issue second
//   R4#62  recoveries are capped per value; a token a recovery replaced is told apart from an unknown value (refused_grace, logged), not silently cleared
// Run: SCRATCH_TABLES="users user_roles user_settings remember_tokens settings security_settings logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_auth_remember_me.php
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (2, 'Tech', 0)");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_role_id) VALUES (1, 'Tech', 't@x.test', 'x', 1, 1, 2)");
$as = function (string $ip, string $ua) { $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; };
$put = function (string $raw, string $at = 'NOW()') use ($m) { $h = hash('sha256', $raw); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = 1, remember_token_created_at = $at"); };
$live = fn () => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = 1 AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0];
$has = fn (string $raw) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', $raw) . "'")->fetch_row()[0] === 1;
$age = function (int $seconds) use ($m) {
    $res = $m->query("SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%'");
    while ($r = $res->fetch_assoc()) { $p = explode(':', $r['remember_token_token']); $p[1] = (string) (time() - $seconds); $m->query("UPDATE remember_tokens SET remember_token_token = '" . $m->real_escape_string(implode(':', $p)) . "' WHERE remember_token_id = " . (int) $r['remember_token_id']); }
};
$reset = function () use ($m) { $m->query("DELETE FROM remember_tokens"); $m->query("DELETE FROM user_sessions"); };
$UA = 'Browser/1';

// ---- #54: C0 -> C1 -> C2, then C0 ----
$reset(); $as('203.0.113.5', $UA); $put('c0');
$r1 = secRememberMeClaim($m, 'c0', 30); $age(100);
$c1 = (string) $r1['new_token'];
$r2 = secRememberMeClaim($m, $c1, 30); $age(100);   // the browser DID receive C1 and rotated it
$c2 = (string) $r2['new_token'];
$stale = secRememberMeClaim($m, 'c0', 30);
$ok('#54: the stale C0 (its successor C1 was rotated again) is refused, not recovered', $stale['uid'] === 0 && $stale['new_token'] === null && $stale['event'] === 'refused_grace');
$ok('#54: the legitimate device\'s current token C2 survives and still works', $has($c2) && secRememberMeClaim($m, $c2, 30)['event'] === 'ok');

// ---- the lost-response recovery still works (successor never presented) ----
$reset(); $as('203.0.113.5', $UA); $put('d0');
$d1 = secRememberMeClaim($m, 'd0', 30); $age(120);
$rec = secRememberMeClaim($m, 'd0', 30);
$ok('lost response: the same client recovers with ONE fresh token, one live token', $rec['event'] === 'recovered' && is_string($rec['new_token']) && $live() === 1 && !$has((string) $d1['new_token']));
$age(120);
$rec2 = secRememberMeClaim($m, 'd0', 30);
$ok('a second lost response (the recovery token never used) is recovered again, still ONE live token', $rec2['event'] === 'recovered' && $live() === 1);

// ---- #62: the replaced token is recognised; recoveries are capped ----
$age(120);
$disp = secRememberMeClaim($m, (string) $rec['new_token'], 30);
$ok('#62 (round 6): a token a recovery replaced is REUSE of the lineage: revoked and attributed to the account, not silently unknown', $disp['uid'] === 0 && $disp['event'] === 'reuse' && ($disp['reuse_uid'] ?? 0) === 1 && $live() === 0);
$reset(); $as('203.0.113.5', $UA); $put('e0'); secRememberMeClaim($m, 'e0', 30);
$ev = [];
for ($i = 0; $i < 5; $i++) { $age(120); $ev[] = secRememberMeClaim($m, 'e0', 30)['event']; }
$ok('#62: at most 3 recoveries per old value (' . implode(',', $ev) . ')', array_count_values($ev)['recovered'] === 3 && $ev[3] === 'refused_grace' && $live() === 1);

// ---- #55/#65/#68: sign-out with a rotated-away value ends the chain ----
$reset(); $as('203.0.113.5', $UA); $put('f0');
$f1 = secRememberMeClaim($m, 'f0', 30);   // rotation; the response is "lost"
$g = secRememberMeClaim($m, 'f0', 30);    // grace request: a session but the browser still holds f0
$ok('setup: the grace request got a session without a new cookie', $g['event'] === 'grace' && $g['new_token'] === null);
secRememberMeSignOut($m, 'f0');           // the user signs out holding the stale value
$ok('#55/#65/#68: sign-out with the stale value deletes the live successor', !$has((string) $f1['new_token']) && $live() === 0);
$age(30);
$after = secRememberMeClaim($m, 'f0', 30);
$ok('#55/#65/#68: the stale value is not recovered after Sign out', $after['uid'] === 0 && $after['new_token'] === null && $live() === 0);

// ---- #72: another device with the same issue second is untouched ----
$reset(); $put('a0', "'2026-01-01 00:00:00'"); $put('b0', "'2026-01-01 00:00:00'"); $m->query("UPDATE remember_tokens SET remember_token_created_at = NOW()");
$as('203.0.113.5', $UA);
$ra = secRememberMeClaim($m, 'a0', 30); $age(120);
$rr = secRememberMeClaim($m, 'a0', 30);
$ok('#72: A recovers', $rr['event'] === 'recovered');
$ok('#72: device B (same issue second, never involved) keeps its token and is not signed out', $has('b0') && secRememberMeClaim($m, 'b0', 30)['event'] === 'ok');
$reset(); $put('a0'); $put('b0'); $as('203.0.113.5', $UA);
secRememberMeClaim($m, 'a0', 30);
secRememberMeSignOut($m, 'a0');
$ok('#72: sign-out of A (rotated value) does not touch device B', $has('b0'));

// ---- legacy (pre-round-5) marker without a successor still recovers by the round-4 chain rule ----
$reset(); $as('203.0.113.5', $UA); $put('h-live');
$fp = secRememberClientFingerprint(); $old = hash('sha256', 'h-old');
$m->query("INSERT INTO remember_tokens SET remember_token_token = '" . $m->real_escape_string('used:' . (time() - 120) . ':' . $fp . ':' . $old) . "', remember_token_user_id = 1, remember_token_created_at = NOW()");
$lg = secRememberMeClaim($m, 'h-old', 30);
$ok('legacy marker (no successor) recovers while the chain has a live token', $lg['event'] === 'recovered' && $live() === 1);
echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
