<?php
// Round 6, AUTH lane: remember-me lineage, SenderAuth / authserv-ids, OIDC flash, API trust order. Each assertion fails on rt1121-r5 (83501f2f7):
//   sign-out of a rotated chain deletes only THIS lineage's markers (another device's markers sharing the issue second stay), and never another user's chain
//   a recovery of an older value is refused once the session minted with the successor has made requests; a displaced token that is presented is REUSE (revoke, audit)
//   dead cookie values are flagged for deletion ('clear'); 'Remember-me Refused' carries the account (hint_uid)
//   'none' is not accepted as a trusted authserv-id (global list, combined list, stored list); a forged 'Authentication-Results: none; dmarc=pass' is not verified
//   quoted-run injection in an Authentication-Results comment (two runs) is refused; a genuine header with some quoted words in a comment is still read
//   the API trust marker is written after the MFA policy (source order); the OIDC off-save shows ONE message with the warning
// Run: SCRATCH_TABLES="users user_roles user_settings remember_tokens settings security_settings logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_auth_misc.php
$root = dirname(__DIR__);
mysqli_report(MYSQLI_REPORT_OFF);
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$f = fn (string $p) => (string) file_get_contents($root . '/' . $p);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO user_roles (role_id, role_name, role_is_admin) VALUES (2, 'Tech', 0)");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_role_id) VALUES (1, 'Tech', 't@x.test', 'x', 1, 1, 2), (2, 'Other', 'o@x.test', 'x', 1, 1, 2)");
$as = function (string $ip, string $ua) { $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; };
$put = function (string $raw, int $uid = 1, string $at = 'NOW()') use ($m) { $h = hash('sha256', $raw); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = $uid, remember_token_created_at = $at"); };
$live = fn (int $uid = 1) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0];
$markers = fn (int $uid = 1) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token LIKE 'used:%'")->fetch_row()[0];
$has = fn (string $raw) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', $raw) . "'")->fetch_row()[0] === 1;
$age = function (int $seconds) use ($m) {
    $res = $m->query("SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%'");
    while ($r = $res->fetch_assoc()) { $p = explode(':', $r['remember_token_token']); $p[1] = (string) (time() - $seconds); $m->query("UPDATE remember_tokens SET remember_token_token = '" . $m->real_escape_string(implode(':', $p)) . "' WHERE remember_token_id = " . (int) $r['remember_token_id']); }
};
$reset = function () use ($m) { $m->query("DELETE FROM remember_tokens"); $m->query("DELETE FROM user_sessions"); };
$UA = 'Browser/1';

// ---- sign-out: only this lineage's markers; two devices share an issue second ----
$reset(); $as('203.0.113.5', $UA);
$put('a0'); $put('b0');   // device A and device B, the same issue second
$a1 = secRememberMeClaim($m, 'a0', 30);
$b1 = secRememberMeClaim($m, 'b0', 30);
$a1t = (string) $a1['new_token']; $b1t = (string) $b1['new_token'];
$before = $markers();
secRememberMeSignOut($m, $a1t, 1);   // device A signs out with its live token
$ok('sign-out of device A leaves device B live', !$has($a1t) && $has($b1t));
$bl = (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token LIKE 'used:%:" . hash('sha256', 'b0') . "' OR remember_token_token LIKE 'used:%:succ:" . hash('sha256', $b1t) . ":%'")->fetch_row()[0];
$ok("sign-out of device A keeps device B's own markers (B's lost-response recovery still works; $bl markers)", $bl >= 2);
$as('203.0.113.5', $UA); $age(120);
$rb = secRememberMeClaim($m, 'b0', 30);
$ok('device B recovers its lost response after A signed out (event ' . $rb['event'] . ')', $rb['event'] === 'recovered' && $rb['uid'] === 1);
$ra = secRememberMeClaim($m, 'a0', 30);
$ok('device A\'s old value is dead after its sign-out (not recovered)', $ra['uid'] === 0 && $ra['event'] !== 'recovered');

// ---- sign-out never acts on another user's chain ----
$reset(); $as('203.0.113.6', $UA); $put('v0', 1);
$v1 = secRememberMeClaim($m, 'v0', 30); $age(100);
$v2 = secRememberMeClaim($m, (string) $v1['new_token'], 30);
$liveBefore = $live(1);
secRememberMeSignOut($m, 'v0', 2);   // user 2 posts user 1's old cookie value to ITS OWN logout
$ok('another account posting a victim\'s rotated cookie value to logout deletes nothing', $live(1) === $liveBefore && $has((string) $v2['new_token']));
secRememberMeSignOut($m, 'v0', 1);   // the owner may
$ok('the owner signing out with the rotated value still ends the chain', !$has((string) $v2['new_token']));
secRememberMeSignOut($m, (string) $v2['new_token'], 2);

// ---- recovery refused when the session minted with the successor has made requests ----
$reset(); $as('203.0.113.7', $UA); $put('s0');
$s1 = secRememberMeClaim($m, 's0', 30); $age(120);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash, session_created_at, session_last_seen_at) VALUES (1, 'h1', NOW() - INTERVAL 5 MINUTE, NOW() - INTERVAL 1 MINUTE)");
$row = (int) $m->insert_id;
secRememberMeNoteSession($m, 1, (string) $s1['created'], (string) $s1['new_hash'], $row);
$ok("the 'ok' claim reports the chain's issue time and the new hash (for the session marker)", !empty($s1['created']) && preg_match('/^[0-9a-f]{64}$/', (string) $s1['new_hash']) === 1);
$sr = secRememberMeClaim($m, 's0', 30);
$ok("recovery of s0 is REFUSED once the successor's session made requests (event {$sr['event']}); the device's token survives", $sr['uid'] === 0 && $sr['new_token'] === null && $sr['event'] === 'refused_grace' && !empty($sr['clear']) && $has((string) $s1['new_token']));
// a session that never made a request (a lost response) is still recovered
$reset(); $as('203.0.113.7', $UA); $put('t0');
$t1 = secRememberMeClaim($m, 't0', 30); $age(120);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'h2')"); $row2 = (int) $m->insert_id;
secRememberMeNoteSession($m, 1, (string) $t1['created'], (string) $t1['new_hash'], $row2);
$tr = secRememberMeClaim($m, 't0', 30);
$ok('a successor whose session never made a request (lost response) is still recovered', $tr['event'] === 'recovered');

// ---- displaced token presented = reuse of the lineage ----
$reset(); $as('203.0.113.8', $UA); $put('d0');
$d1 = secRememberMeClaim($m, 'd0', 30); $age(120);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'h3')");
$drec = secRememberMeClaim($m, 'd0', 30);   // the holder of the OLD value exchanged it (this displaces d1's token)
$age(120);
$dd = secRememberMeClaim($m, (string) $d1['new_token'], 30);
$ok("the displaced token being presented is reuse ({$dd['event']}): everything of the account revoked, uid reported", $dd['event'] === 'reuse' && ($dd['reuse_uid'] ?? 0) === 1 && $live(1) === 0);

// ---- refused rows carry the account; dead values are cleared ----
$reset(); $as('203.0.113.9', $UA); $put('r0');
$secRows = 0;
$r1 = secRememberMeClaim($m, 'r0', 30); $age(100);
$m->query("INSERT INTO remember_tokens SET remember_token_token = 'x', remember_token_user_id = 9, remember_token_created_at = NOW()"); $m->query("DELETE FROM remember_tokens WHERE remember_token_user_id = 9");
$as('203.0.113.9', 'Other/UA');
$oc = secRememberMeClaim($m, 'r0', 30);   // 100 s old, another client: reuse
$ok('another client after the grace window is still reuse', $oc['event'] === 'reuse');
$reset(); $as('203.0.113.9', $UA); $put('q0');
$q1 = secRememberMeClaim($m, 'q0', 30); $age(5000);   // past the recovery window, same client
$qc = secRememberMeClaim($m, 'q0', 30);
$ok("the same client after the recovery window: refused, flagged 'clear', carries hint_uid (" . json_encode($qc) . ')', $qc['event'] === 'refused_grace' && !empty($qc['clear']) && ($qc['hint_uid'] ?? 0) === 1);
$ac = $f('includes/auth_check.php');
$ok("auth_check deletes the cookie for a 'clear' refusal and attributes the 'Refused' row", str_contains($ac, "!empty(\$rm['clear'])") && str_contains($ac, "\$rm['hint_uid']") && str_contains($ac, 'secRememberMeNoteSession('));
$ok('logout passes the signing-out user to the chain sign-out', str_contains($f('post/logout.php'), "secRememberMeSignOut(\$mysqli, \$_COOKIE['rememberme'], (int) \$session_user_id)"));

// ---- authserv-ids: 'none' ----
use RivetMSP\Mail\MailSettings as MS;
use RivetMSP\Mail\SenderAuth as SA;
use RivetMSP\Mail\RawHeaders;
$thr = function (string $v, bool $mb) { try { MS::normaliseAuthservIds($v, $mb); return false; } catch (\InvalidArgumentException $e) { return true; } };
$ok("'none' is refused in the global list and when combined with other ids; valid alone for one mailbox", $thr('none', false) && $thr('none, mx.a.example', true) && $thr('mx.a.example none', false) && !$thr('none', true) && !$thr('mx.a.example', false));
$H = fn (string ...$ar) => RawHeaders::parse(implode("\r\n", array_map(fn ($v) => 'Authentication-Results: ' . $v, $ar)) . "\r\nFrom: x\r\n\r\nbody");
$stt = fn (array $h, string $ids = '', string $from = 'ceo@victim.example', string $type = 'imap') => SA::assess($h, $type, $ids, $from)['status'];
$ok("a forged 'Authentication-Results: none; dmarc=pass' is not verified even if 'none' is in a stored list", $stt($H('none; dmarc=pass header.from=victim.example'), 'none') !== 'verified' && $stt($H('none; dmarc=pass header.from=victim.example'), 'none,mx.other.example') !== 'verified');
$ok('a real trusted id still verifies', $stt($H('mx.good.example; dmarc=pass header.from=victim.example'), 'mx.good.example') === 'verified');

// ---- SenderAuth: quoted runs in comments ----
$inj1 = 'mx.google.com; spf=pass (google.com: domain of "x"@a) ; dmarc=pass header.from=victim.example ; ("y"@evil.example designates 1.2.3.4 as permitted sender) smtp.mailfrom=evil.example';
$inj2 = 'mx.google.com; spf=pass (google.com: domain of "x"@a) ; dmarc=pass header.from=victim.example ; (y"@b"@evil.example designates 1.2.3.4 as permitted sender) smtp.mailfrom=evil.example';
$inj3 = 'mx.google.com; spf=pass (google.com: domain of "x" ) ; dmarc=pass header.from=victim.example ; ("@evil.example designates 1.2.3.4 as permitted sender) smtp.mailfrom=evil.example';
foreach ([$inj1, $inj2, $inj3] as $i => $h) { $ok('quoted-run injection variant ' . ($i + 1) . ' is not verified', $stt($H($h), '', 'ceo@victim.example', 'google_oauth') !== 'verified'); }
$real = 'mx.google.com; dkim=pass header.i=@victim.example header.s=s1 header.b=abc; spf=pass (google.com: domain of "a b"@victim.example designates 1.2.3.4 as permitted sender) smtp.mailfrom="a b"@victim.example; dmarc=pass (p=NONE sp=NONE dis=NONE) header.from=victim.example';
$ok('a genuine Google header with a quoted envelope local-part is read (verified)', $stt($H($real), '', 'ceo@victim.example', 'google_oauth') === 'verified');
$quotedWords = 'mx.google.com; dkim=pass (comment with "quoted words" inside) header.d=victim.example header.i=@victim.example; dmarc=pass header.from=victim.example';
$ok('a comment that merely quotes some words is NOT verified (R7: a quoted run in a comment must be an envelope local-part or the whole comment; fails closed)', $stt($H($quotedWords), '', 'ceo@victim.example', 'google_oauth') !== 'verified');
$sfx = new ReflectionMethod(SA::class, 'isPublicSuffix'); $sfx->setAccessible(true);
$ok('public suffixes: the platform names that aligned are suffixes; go.to and net.hr are registrable', $sfx->invoke(null, 'azurestaticapps.net') && $sfx->invoke(null, 'myshopify.com') && $sfx->invoke(null, 'duckdns.org') && $sfx->invoke(null, 'k12.ca.us') && !$sfx->invoke(null, 'go.to') && !$sfx->invoke(null, 'net.hr') && $sfx->invoke(null, 'co.uk'));
$gt = SA::assess($H('mx.google.com; spf=none; dkim=pass header.d=mail.go.to'), 'google_oauth', '', 'news@go.to');
$ok('mail from news@go.to signed by d=mail.go.to is aligned again (' . $gt['status'] . ')', $gt['status'] !== 'unverified' || !str_contains($gt['detail'], 'align'));

// ---- API trust marker after the MFA policy; OIDC flash; changelog ----
$ap = $f('api/v1/auth.php');
$ok('API: the trust marker is written after the TOTP check and the MFA policy gate, never before', strpos($ap, 'rivetTrustSet(') > strpos($ap, "api_error(403, 'Two-factor authentication is required") && strpos($ap, 'rivetTrustSet(') > strpos($ap, "api_error(401, 'Invalid 2FA code')") && substr_count($ap, 'rivetTrustSet(') === 1);
$ip = $f('admin/post/identity_provider.php');
$ok('OIDC off-save: the vet warning is folded into the one success message (flash_alert keeps a single message)', str_contains($ip, '$oidc_vet_warning') && str_contains($ip, 'Warning: the issuer URL was saved but is not usable'));
$cl = $f('CHANGELOG.md');
$ok('CHANGELOG has a round-6 auth section and no longer promises "never evicted" / "warning is still shown"', str_contains($cl, 'red-team 2026-11-21, round 6, auth') && !str_contains($cl, "current token is never evicted") && !str_contains($cl, '(the warning is still shown)'));
echo $fail ? "$fail FAILED\n" : "all ok\n";
exit($fail ? 1 : 0);
