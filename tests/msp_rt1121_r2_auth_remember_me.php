<?php
// Round 2 / MSP-AUTH-9 residuals: the "used" marker records WHICH client rotated a remember-me cookie (address /64 + User-Agent).
//  - another client presenting the old value, even inside the grace window, is a replay: tokens AND sessions are revoked (it used to be a silent session);
//  - the same client presenting it again after the grace window is a lost rotation response, not theft: a fresh token, nothing revoked;
//  - anything else late is reuse, and now revokes the user's sessions too.
// Run: SCRATCH_TABLES="users user_roles user_settings remember_tokens settings security_settings logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_auth_remember_me.php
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
$put = function (string $raw) use ($m) { $h = hash('sha256', $raw); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = 1, remember_token_created_at = NOW()"); };
$live = fn () => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = 1 AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0];
$sess = function () use ($m) { $m->query("DELETE FROM user_sessions"); $m->query("INSERT INTO user_sessions SET session_user_id = 1, session_hash = '" . bin2hex(random_bytes(32)) . "'"); };
$revoked = fn () => (int) $m->query("SELECT COUNT(*) FROM user_sessions WHERE session_user_id = 1 AND session_revoked_at IS NOT NULL")->fetch_row()[0];
$age = function (int $seconds) use ($m) {   // make every marker look $seconds old, keeping its fingerprint
    $res = $m->query("SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%'");
    while ($r = $res->fetch_assoc()) { $p = explode(':', $r['remember_token_token']); $p[1] = (string) (time() - $seconds); $m->query("UPDATE remember_tokens SET remember_token_token = '" . $m->real_escape_string(implode(':', $p)) . "' WHERE remember_token_id = " . (int) $r['remember_token_id']); }
};
$ok('the client fingerprint and the "recovered" window exist', function_exists('secRememberClientFingerprint') && defined('SEC_REMEMBER_RECOVER_SECONDS'));
if (!function_exists('secRememberClientFingerprint')) { exit(1); }
$ok('IPv6 clients are fingerprinted by /64 (two addresses of one /64 match, another /64 does not)',
    (function () use ($as) { $as('2001:db8:1:2::1', 'UA'); $a = secRememberClientFingerprint(); $as('2001:db8:1:2:ffff::9', 'UA'); $b = secRememberClientFingerprint(); $as('2001:db8:1:3::1', 'UA'); return $a === $b && $a !== secRememberClientFingerprint(); })());

// A. the SAME client again inside the grace window: grace (parallel request), nothing revoked
$put('c-a'); $as('203.0.113.5', 'Browser/1'); $sess();
$r = secRememberMeClaim($m, 'c-a', 30);
$ok('rotation by client A', $r['event'] === 'ok');
$ok('same client inside the grace window: grace', secRememberMeClaim($m, 'c-a', 30)['event'] === 'grace' && $live() === 1 && $revoked() === 0);

// B. ANOTHER client inside the grace window: a replay. Tokens and sessions are revoked.
$as('198.51.100.9', 'Browser/1');
$rb = secRememberMeClaim($m, 'c-a', 30);
$ok('round 3: another address inside the grace window (dual stack, Private Relay) is refused without revoking anything', $rb['event'] === 'refused_grace' && $rb['uid'] === 0 && $live() === 1 && $revoked() === 0);
$age(600);
$rb2 = secRememberMeClaim($m, 'c-a', 30);
$ok("the same replay AFTER the grace window is reuse: the account's remember-me tokens AND its sessions are revoked", $rb2['event'] === 'reuse' && $rb2['uid'] === 0 && ($rb2['reuse_uid'] ?? 0) === 1 && $live() === 0 && $revoked() === 1);

// C. the same client later (rotation response lost): recovered, nothing revoked, a working fresh token
$m->query("DELETE FROM remember_tokens"); $put('c-c'); $as('203.0.113.5', 'Browser/1'); $sess();
$rc = secRememberMeClaim($m, 'c-c', 30);
$age(120);
$rc2 = secRememberMeClaim($m, 'c-c', 30);
$ok('same client 2 minutes later: recovered with a fresh token (not theft)', $rc2['event'] === 'recovered' && $rc2['uid'] === 1 && is_string($rc2['new_token']));
$ok('nothing was revoked and the fresh token works', $revoked() === 0 && secRememberMeClaim($m, (string) $rc2['new_token'], 30)['event'] === 'ok');
// round 5: the old value is recovered again ONLY while the token minted from it is still unused. Here the browser already used the recovery token (the
// claim above rotated it), so the old value is a stale cookie: refused, and the legitimate device's current token is NOT evicted (R4 review #54).
$age(60);   // past the 10-second grace of the recovery itself
$liveBefore = $live();
$rc3 = secRememberMeClaim($m, 'c-c', 30);
$ok('round 5: the old value after its recovery token was used is refused (not recovered again) and the current token survives', $rc3['event'] === 'refused_grace' && $rc3['uid'] === 0 && $live() === $liveBefore && $revoked() === 0);
$ok('round 4: the recovery window is an hour', SEC_REMEMBER_RECOVER_SECONDS === 3600);
// a parallel request of the recovery itself (inside the grace window of the recovery) gets a session but no second token
$m->query("DELETE FROM remember_tokens"); $put('c-c2'); $as('203.0.113.5', 'Browser/1'); $sess();
secRememberMeClaim($m, 'c-c2', 30); $age(120);
$ra = secRememberMeClaim($m, 'c-c2', 30);
$rb3 = secRememberMeClaim($m, 'c-c2', 30);
$ok('round 3: a parallel request right after the recovery gets a session without a second token (round 4: the chain keeps exactly one live token)', $ra['event'] === 'recovered' && $rb3['event'] === 'grace' && $rb3['uid'] === 1 && $rb3['new_token'] === null && $live() === 1 && $revoked() === 0);

// D. another client after the grace window: reuse
$m->query("DELETE FROM remember_tokens"); $put('c-d'); $as('203.0.113.5', 'Browser/1'); $sess();
secRememberMeClaim($m, 'c-d', 30); $age(600);
$as('203.0.113.5', 'Other-UA/2');
$ok('same address, different User-Agent, later: reuse', secRememberMeClaim($m, 'c-d', 30)['event'] === 'reuse' && $revoked() === 1);

// E. same client but long after the recovery window: reuse
$m->query("DELETE FROM remember_tokens"); $put('c-e'); $as('203.0.113.5', 'Browser/1'); $sess();
secRememberMeClaim($m, 'c-e', 30); $age(SEC_REMEMBER_RECOVER_SECONDS + 600);
// round 4: the SAME client beyond the window is refused without revoking everything (a long outage is not proof of theft)
$re = secRememberMeClaim($m, 'c-e', 30);
$ok('same client beyond the recovery window: refused, nothing revoked (round 4)', $re['event'] === 'refused_grace' && $re['uid'] === 0 && $revoked() === 0);

// F. a marker written before the upgrade (no fingerprint) keeps the old behaviour
$m->query("DELETE FROM remember_tokens"); $put('c-f'); $as('203.0.113.5', 'Browser/1');
secRememberMeClaim($m, 'c-f', 30);
$m->query("UPDATE remember_tokens SET remember_token_token = CONCAT('used:', UNIX_TIMESTAMP(), ':', SUBSTRING_INDEX(remember_token_token, ':', -1)) WHERE remember_token_token LIKE 'used:%'");
$ok('legacy marker inside the grace window: grace', secRememberMeClaim($m, 'c-f', 30)['event'] === 'grace');
$m->query("UPDATE remember_tokens SET remember_token_token = CONCAT('used:', UNIX_TIMESTAMP() - 120, ':', SUBSTRING_INDEX(remember_token_token, ':', -1)) WHERE remember_token_token LIKE 'used:%'");
$ok('legacy marker after the grace window: reuse', secRememberMeClaim($m, 'c-f', 30)['event'] === 'reuse');

// G. read-only validity check used by the sign-in form
$m->query("DELETE FROM remember_tokens"); $put('c-g');
$ok('secRememberMeValidFor: a live cookie is valid for its user only, a wrong one is not', secRememberMeValidFor($m, [1], 'c-g', 30) && !secRememberMeValidFor($m, [2], 'c-g', 30) && !secRememberMeValidFor($m, [1], 'nope', 30) && !secRememberMeValidFor($m, [], 'c-g', 30));
$ac = file_get_contents($root . '/includes/auth_check.php');
$ok('the reuse alert row carries the address and User-Agent', preg_match('/\$session_ip = sanitizeInput\(getIP\(\)\);.*Remember-me Reuse/s', $ac) === 1);
exit($fail ? 1 : 0);
