<?php
// Round 7, AUTH lane: remember-me lineage, SenderAuth comment shapes, ticket/MCP assignee rules. Each assertion fails on rt1121-r6 (d9bd4492a):
//   an unthrottled 'seen' marker (the successor session's SECOND request) refuses recovery of an older value even when session_last_seen_at was never touched
//   a displaced token being presented revokes only THAT device's lineage (the recovery's token and sessions); other tokens/sessions of the account stay
//   SenderAuth: injection through an un-escaping provider (early close, depth-0 absorb, orphaned smtp.mailfrom=) is refused; the genuine google/rspamd shapes still parse
// Run: SCRATCH_TABLES="users user_roles user_settings remember_tokens settings security_settings logs user_sessions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_auth_misc.php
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
$UA = 'UA/1';
$as = function (string $ip, string $ua) { $_SERVER['REMOTE_ADDR'] = $ip; $_SERVER['HTTP_USER_AGENT'] = $ua; };
$put = function (string $raw, int $uid = 1) use ($m) { $h = hash('sha256', $raw); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$h', remember_token_user_id = $uid, remember_token_created_at = NOW()"); };
$has = fn (string $raw) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token = '" . hash('sha256', $raw) . "'")->fetch_row()[0] === 1;
$live = fn (int $uid = 1) => (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $uid AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0];
$revokedSessions = fn () => (int) $m->query("SELECT COUNT(*) FROM user_sessions WHERE session_revoked_at IS NOT NULL")->fetch_row()[0];
$age = function (int $seconds) use ($m) {
    $res = $m->query("SELECT remember_token_id, remember_token_token FROM remember_tokens WHERE remember_token_token LIKE 'used:%'");
    while ($r = $res->fetch_assoc()) { $p = explode(':', $r['remember_token_token']); $p[1] = (string) (time() - $seconds); $m->query("UPDATE remember_tokens SET remember_token_token = '" . $m->real_escape_string(implode(':', $p)) . "' WHERE remember_token_id = " . (int) $r['remember_token_id']); }
};
$reset = function () use ($m) { $m->query("DELETE FROM remember_tokens"); $m->query("DELETE FROM user_sessions"); };

// ---- 'seen' marker: the session's second request, not the 60 s last_seen write ----
$reset(); $as('203.0.113.7', $UA); $put('s0');
$s1 = secRememberMeClaim($m, 's0', 30); $age(120);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'h1')"); $row = (int) $m->insert_id;   // last_seen == created: round 6 sees no request
$_SESSION = []; $_SERVER['REQUEST_TIME_FLOAT'] = 1000.5;
secRememberMeNoteSession($m, 1, (string) $s1['created'], (string) $s1['new_hash'], $row);
$_SESSION['sec_row'] = $row; $_SESSION['sec_seen_db'] = time();
$_SESSION['user_id'] = 1;
secSessionTrack($m, 1);   // the SAME request: no marker yet
$none = (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token LIKE 'used:%:seen:%'")->fetch_row()[0];
$_SERVER['REQUEST_TIME_FLOAT'] = 1001.7;
$h = $m->real_escape_string(hash('sha256', 'unused'));
$m->query("UPDATE user_sessions SET session_hash = '" . $m->real_escape_string(secSessionHash()) . "' WHERE session_row_id = $row");
secSessionTrack($m, 1);   // the second request
$seen = (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token LIKE 'used:%:seen:%'")->fetch_row()[0];
$ok("the session's second request writes ONE unthrottled 'seen' marker (same request: $none, second: $seen)", $none === 0 && $seen === 1);
$sr = secRememberMeClaim($m, 's0', 30);
$ok("recovery of s0 is refused as soon as the second request was seen, with last_seen untouched (event {$sr['event']}); the device's token survives", $sr['uid'] === 0 && $sr['event'] === 'refused_grace' && !empty($sr['clear']) && $has((string) $s1['new_token']));

// ---- Round 8: the cookie is the proof of receipt (multi-tab restore: the minting session never makes a second request) ----
$reset(); $as('203.0.113.7', $UA); $put('m0');
$m1 = secRememberMeClaim($m, 'm0', 30); $age(120);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'tabS2')"); $rowS2 = (int) $m->insert_id;
$_SESSION = ['sec_row' => $rowS2, 'sec_seen_db' => time(), 'user_id' => 1];   // ANOTHER session (S2): it was never the one that minted the token
$_SERVER['REQUEST_TIME_FLOAT'] = 2000.5; $_COOKIE['rememberme'] = (string) $m1['new_token'];
secSessionTrack($m, 1);
$seenN = (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token LIKE 'used:%:seen:" . hash('sha256', (string) $m1['new_token']) . "'")->fetch_row()[0];
$ok("a request that presents the successor's cookie writes the 'seen' marker even from a session that did not mint it ($seenN)", $seenN === 1);
$mr = secRememberMeClaim($m, 'm0', 30);
$ok("recovery of the older value is refused once the device is seen on its cookie (event {$mr['event']})", $mr['uid'] === 0 && $mr['event'] === 'refused_grace');
secSessionTrack($m, 1); $_SESSION['rm_cookie_seen'] = 1;
$ok('the marker is written once, not per request', (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_token LIKE 'used:%:seen:" . hash('sha256', (string) $m1['new_token']) . "'")->fetch_row()[0] === 1);
unset($_COOKIE['rememberme']);

// ---- displaced token presented: only that lineage ----
$reset(); $as('203.0.113.8', $UA); $put('d0'); $put('other-device', 1);
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'other-sess')"); $otherRow = (int) $m->insert_id;
$d1 = secRememberMeClaim($m, 'd0', 30); $age(120);
$drec = secRememberMeClaim($m, 'd0', 30);   // the holder of the OLD value exchanged it: d1's token is displaced, a new one is minted
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'recov-sess')"); $recRow = (int) $m->insert_id;
secRememberMeNoteSession($m, 1, (string) $drec['created'], (string) $drec['new_hash'], $recRow);
$age(120);
$dd = secRememberMeClaim($m, (string) $d1['new_token'], 30);
$ok("displaced token presented: reuse, but scoped (event {$dd['event']}): the recovery's token and its session are gone, the other device's token and session stay",
    $dd['event'] === 'reuse' && ($dd['reuse_uid'] ?? 0) === 1 && !empty($dd['scoped']) && !$has((string) $drec['new_token']) && $has('other-device')
    && (int) $m->query("SELECT session_revoked_at IS NOT NULL FROM user_sessions WHERE session_row_id = $recRow")->fetch_row()[0] === 1
    && (int) $m->query("SELECT session_revoked_at IS NULL FROM user_sessions WHERE session_row_id = $otherRow")->fetch_row()[0] === 1);
// Round 8: the holder rotated the recovered token before the device presented its displaced one: the live DESCENDANT (and its session) must go too
$reset(); $as('203.0.113.8', $UA); $put('e0'); $put('other-device', 1);
$e1 = secRememberMeClaim($m, 'e0', 30); $age(120);
$erec = secRememberMeClaim($m, 'e0', 30);                      // recovery: T3 minted, T2 (e1) displaced
$age(120);
$esucc = secRememberMeClaim($m, (string) $erec['new_token'], 30);   // the holder presents T3 normally: rotates to T4
$m->query("INSERT INTO user_sessions (session_user_id, session_hash) VALUES (1, 'desc-sess')"); $descRow = (int) $m->insert_id;
if (!empty($esucc['new_token'])) { secRememberMeNoteSession($m, 1, (string) $esucc['created'], (string) $esucc['new_hash'], $descRow); }
$age(120);
$de = secRememberMeClaim($m, (string) $e1['new_token'], 30);
$ok("displaced token after the holder rotated once: the descendant token and its session are revoked too (event {$de['event']})",
    $de['event'] === 'reuse' && !empty($esucc['new_token']) && !$has((string) $esucc['new_token']) && !$has((string) $erec['new_token']) && $has('other-device')
    && (int) $m->query("SELECT session_revoked_at IS NOT NULL FROM user_sessions WHERE session_row_id = $descRow")->fetch_row()[0] === 1);
// Round 8: a lineage longer than the walk's hard cap (70 hops) fails closed: the whole account is revoked, not just the part the walk reached
$reset(); $as('203.0.113.8', $UA); $put('other-device', 1);
$H = fn (string $x) => hash('sha256', $x);
$mk = function (string $newH, string $oldH) use ($m) { $v = $m->real_escape_string('used:' . (time() - 300) . ':succ:' . $newH . ':' . $oldH); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$v', remember_token_user_id = 1, remember_token_created_at = NOW()"); };
$mk($H('disp'), $H('c0'));
$dv = $m->real_escape_string('used:' . (time() - 300) . ':displaced:' . $H('disp')); $m->query("INSERT INTO remember_tokens SET remember_token_token = '$dv', remember_token_user_id = 1, remember_token_created_at = NOW()");   // the recovery's tombstone for it                                   // the displaced value (what the device presents) was minted from c0
for ($i = 0; $i < 70; $i++) { $mk($H('c' . ($i + 1)), $H('c' . $i)); }   // the holder rotated 70 times: c0 -> c1 -> ... -> c70
$put('c10'); $put('c70');                                // a live token early in the chain (inside the cap, so the walk deletes something) and the holder's newest one beyond it
$long = secRememberMeClaim($m, 'disp', 30);
$ok("a 70-hop lineage exceeds the walk cap: fail closed, the whole account is revoked (event {$long['event']}, scoped " . json_encode($long['scoped'] ?? null) . ')',
    ($long['event'] ?? '') === 'reuse' && empty($long['scoped']) && !$has('c70') && !$has('other-device'));
$ok("a cookie replay by ANOTHER client after the grace window still revokes the whole account", (function () use ($reset, $as, $put, $m, $live, $age, $UA) {
    $reset(); $as('203.0.113.9', $UA); $put('z0'); $put('z-other', 1);
    secRememberMeClaim($m, 'z0', 30); $age(100);
    $as('203.0.113.9', 'Thief/UA');
    $r = secRememberMeClaim($m, 'z0', 30);
    return $r['event'] === 'reuse' && empty($r['scoped']) && $live(1) === 0;
})());
$ok('auth_check logs the scoped reuse differently', str_contains($f('includes/auth_check.php'), "\$rm_scoped"));

// ---- SenderAuth ----
$P = fn (string $v) => \RivetMSP\Mail\SenderAuth::parse($v);
$g = $P('mx.google.com; spf=pass (google.com: domain of "a b"@x.com designates 1.2.3.4 as permitted sender) smtp.mailfrom="a b"@x.com; dkim=pass header.i=@x.com');
$ok('genuine google header with a quoted local-part (comment echo + property) still parses', $g !== null && ($g['methods']['spf'][0]['result'] ?? '') === 'pass');
$ok('rspamd-style comment that is only a quoted string parses', $P('mx; dkim=pass ("arc ok") header.d=x.com') !== null);
$ok('whole-comment quoted string plus a quoted local-part echo parses (two runs, two shapes)', $P('mx; dkim=pass ("arc ok") header.d=x.com; spf=pass (domain of "a"@x.com designates y) smtp.mailfrom=x.com') !== null);
$ok('injection, early close then a NEW comment with an echo-shaped run: refused', $P('mx; spf=fail (domain of "a"@x.com ) ; spf=pass smtp.mailfrom=victim.com ("x"@evil.com designates y) smtp.mailfrom=evil.com') === null);
$ok('injection, early close with a non-echo shape: refused', $P('mx; spf=fail (domain of "a" ) ; spf=pass smtp.mailfrom=victim.com ( "@evil.com designates x) smtp.mailfrom=evil.com') === null);
$ok('injection, depth-0 quote absorbing the closing quote: refused', $P('mx; spf=fail (domain of "a"@x.com ) ; spf=pass smtp.mailfrom=v.com "@evil.com designates x) ') === null);
$ok('orphaned smtp.mailfrom= segment left by an early close: refused', $P('mx; spf=fail (c) ; smtp.mailfrom=victim.com; dkim=pass header.d=x.com') === null);
$ok('backslash inside a comment: refused', $P('mx; spf=pass (domain of a\\"b designates y) smtp.mailfrom=x.com') === null);
$ok("'none' result segment (no '=') is still ignored, not refused", $P('mx; none') !== null);
$sa = $f('src/Mail/SenderAuth.php');
$ok('netlify.com, squarespace.com, weebly.com are not built-in public suffixes', !str_contains($sa, "'netlify.com'") && !str_contains($sa, "'squarespace.com'") && !str_contains($sa, "'weebly.com'"));

// ---- tickets / MCP ----
$cl = $f('agent/post/client.php');
$ok('bulk_add_client_ticket re-checks the assignee per client', str_contains($cl, 'staffMayWorkClient($mysqli, $assigned_to_requested, $client_id)') || str_contains($cl, 'resolveTicketAssignee($bulk_assigned_to, $client_id)'));   // integration: the tenant lane's per-client resolver (which itself calls staffMayWorkClient) is the one kept
// Round 8: every selected client and the picked project are checked BEFORE the first ticket is created (a refusal mid-loop left a partial run)
$bk = substr($cl, (int) strpos($cl, "isset(\$_POST['bulk_add_client_ticket'])"));
$pre = strpos($bk, "childBelongsToClient(\$mysqli, 'project', \$project_id, \$pre_client_id)"); $mk = strpos($bk, 'INSERT INTO tickets');
$ok('bulk_add_client_ticket validates all clients and the project before creating any ticket', $pre !== false && $mk !== false && $pre < $mk);
$tk = $f('agent/post/ticket.php');
$ok('change_client_ticket unassigns / detaches technicians who may not work the new client', str_contains($tk, 'RT1121-R7: a technician who may not work the NEW client') && str_contains($tk, 'DELETE FROM ticket_techs WHERE tech_id'));
$ok('MCP agentMayWorkClient has the administrator exemption', str_contains($f('src/Mcp/McpWriteActions.php'), 'role_is_admin') && str_contains($f('src/Mcp/McpWriteActions.php'), "(int) \$r[0]['is_admin'] === 1"));
echo $fail ? "$fail FAILED\n" : "all ok\n";
exit($fail ? 1 : 0);
