<?php
// Round 2 of the red-team 2026-11-21 sign-in fixes, END TO END (real login.php / api/v1/auth.php / api/v1/index.php in the scratch app):
//   API lockout keyed on the RESOLVED account (accent/case/display-name variants share ONE bucket, parallel guesses cannot overshoot),
//   MSP-AUTH-1 role step ignores a posted code, MSP-AUTH-8 account ceiling (trusted client gets past it, owner alerted, share cap),
//   MSP-AUTH-7 bounded hash work, MSP-AUTH-10 Throttled once per window and no pad on malformed input, login CSRF (Origin / Sec-Fetch-Site),
//   legacy API keys (valid key not refused, expired key not counted, log rows bounded), keepalive mints no session for an unknown id.
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_auth_counters.php
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$m->set_charset('utf8mb4');
$SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
$PW = 'Tech-Scratch-Pass!42';
$tech = scratchMkUser($app, 'Tech One', 'tech@scratch.test', $PW);
$login = function ($email, $pw, string $ip, array $extra = [], ?string $jar = null, array $hdr = []) use (&$app) {
    return scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw] + $extra, $jar ?? ('j' . $ip), $ip, $hdr);
};
$api = function (array $body, string $ip) use (&$app) {
    $r = scratchHttp($app, 'POST', '/api/v1/auth', json_encode($body), 'api' . $ip, $ip, ['Content-Type: application/json']);
    return [$r[0], json_decode($r[2], true)];
};
$logs = fn (string $type, string $action) => (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='$type' AND log_action='$action'")->fetch_row()[0];

// ---- API: every spelling of one account shares ONE bucket ----
$variants = ['tech@scratch.test', "t\u{e9}ch@scratch.test", 'Tech One', "T\u{ca}CH@scratch.test", "te\u{e7}h@scratch.test"];
$matches = true;
foreach ($variants as $v) { $r = $m->query("SELECT COUNT(*) FROM users WHERE user_email = '" . $m->real_escape_string($v) . "' OR user_name = '" . $m->real_escape_string($v) . "'")->fetch_row(); $matches = $matches && (int) $r[0] === 1; }
$ok('precondition: the database really treats every variant as the same account', $matches);
$sts = [];
foreach ($variants as $v) { $sts[] = $api(['username' => $v, 'password' => 'wrong-' . count($sts)], '127.0.60.1')[0]; }
[$st] = $api(['username' => "te\u{e7}h@scratch.test", 'password' => 'wrong-6'], '127.0.60.1');
$ok('API: 5 wrong guesses through 5 spellings, the 6th (a 6th spelling or the canonical) is 429 from the same address (' . implode(',', $sts) . ",$st)", $sts === [401, 401, 401, 401, 401] && $st === 429);
[$st] = $api(['username' => 'TECH ONE', 'password' => $PW], '127.0.60.1');
$ok("API: and the RIGHT password through yet another spelling is refused too (got $st, want 429)", $st === 429);
[$st, $j] = $api(['username' => 'tech@scratch.test', 'password' => $PW], '127.0.60.2');
$ok("API: the owner from another address is not locked out by that address (got $st)", $st === 200 && !empty($j['token']));
$ok('API (round 3): failed password attempts write API/Login Failed rows, bounded, and NOT Login/Failed rows (they must not feed the web form\'s lockout)', $logs('API', 'Login Failed') >= 1 && $logs('API', 'Login Failed') <= 3 && $logs('Login', 'Failed') === 0);

// ---- API: parallel guesses cannot overshoot the per-address limit ----
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 20; $i++) {
    $ch = curl_init($app['base'] . '/api/v1/auth');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_INTERFACE => '127.0.61.1', CURLOPT_TIMEOUT => 120, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['username' => 'tech@scratch.test', 'password' => 'par-' . $i])]);
    curl_multi_add_handle($mh, $ch); $hs[] = $ch;
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
$codes = array_count_values(array_map(fn ($c) => (int) curl_getinfo($c, CURLINFO_HTTP_CODE), $hs));
$ok('API: 20 PARALLEL wrong guesses from one address: exactly 5 are checked (' . json_encode($codes) . ')', ($codes[401] ?? 0) === 5 && ($codes[429] ?? 0) === 15);

// ---- web: IPv6 /64 key, share cap ----
require_once __DIR__ . '/../includes/redis_guards.php';
$ok('rivetIpKey: IPv4 as is, IPv6 reduced to its /64, an IPv4-mapped address is an IPv4 address', rivetIpKey('203.0.113.7') === '203.0.113.7' && rivetIpKey('2001:db8:1:2::1') === rivetIpKey('2001:db8:1:2:aaaa:bbbb:cccc:dddd') && rivetIpKey('2001:db8:1:2::1') !== rivetIpKey('2001:db8:1:3::1') && rivetIpKey('::ffff:203.0.113.7') === '203.0.113.7');
$ok('identity key: a known account is keyed by id (spellings agree), unknown names are folded', rivetAuthIdentityKey(5, 'A@x') === rivetAuthIdentityKey(5, "\u{e0}@x") && rivetAuthIdentityKey(null, 'Caf' . "\u{e9}@x.test") === rivetAuthIdentityKey(null, 'cafe@X.test'));

// ---- web account-wide ceiling: reaching it takes MANY addresses; a trusted client still gets in; the owner is told once ----
$t2 = scratchMkUser($app, 'Owner Two', 'owner2@scratch.test', $PW);
[$st] = $login('owner2@scratch.test', $PW, '127.0.70.20', [], 'known');   // an earlier successful sign-in from this address
$ok("web: setup sign-in from the owner's usual address works ($st)", $st === 302);
for ($a = 1; $a <= 4; $a++) { for ($i = 0; $i < 5; $i++) { $login('owner2@scratch.test', "guess-$a-$i", "127.0.70.$a", [], "g$a"); } }
[$st] = $login('owner2@scratch.test', $PW, '127.0.70.30', [], 'fresh0');
$ok("web: 4 addresses x 5 failures (20 of the ceiling's 40) do NOT lock the owner out from a new address (got $st, want 302)", $st === 302);
for ($a = 5; $a <= 8; $a++) { for ($i = 0; $i < 5; $i++) { $login('owner2@scratch.test', "guess-$a-$i", "127.0.70.$a", [], "g$a"); } }
$st = []; for ($i = 0; $i < 6; $i++) { $st[] = $login('owner2@scratch.test', $PW, '127.0.70.31', [], 'fresh1')[0]; }
$ok('web: 8 addresses reach the account ceiling: a NEW address with the right password is refused (' . implode(',', $st) . '; round 6: answered as a wrong password (401 after the floor), not a 429 that tells trusted from untrusted)', $st[0] === 401);
$ok('web: and the repeated refusals wrote ONE Throttled row (once per window), not one per request', $logs('Login', 'Throttled') === 1);
$ok('web: the owner was alerted once (Account Throttled)', $logs('Login', 'Account Throttled') === 1);
[$st] = $login('owner2@scratch.test', $PW, '127.0.70.20', [], 'known2');
$ok("web: the owner's usual address (an earlier sign-in) still gets in past the ceiling (got $st, want 302)", $st === 302);
$m->query("INSERT INTO remember_tokens SET remember_token_user_id = $t2, remember_token_token = '" . hash('sha256', 'trusted-cookie') . "'");
[$st] = $login('owner2@scratch.test', $PW, '127.0.70.32', [], 'rm', ['Cookie: rememberme=trusted-cookie']);
$ok("web: a valid remember-me cookie from a new address gets in past the ceiling (got $st, want 302)", $st === 302);
[$st] = $login('owner2@scratch.test', $PW, '127.0.70.33', [], 'rm2', ['Cookie: rememberme=forged-cookie']);
$ok("web: a forged remember-me cookie does not (got $st, want 401: round 6 uniform refusal)", $st === 401);

// ---- MSP-AUTH-1: the role step ignores a code ----
$dualPw = 'Dual-Scratch-Pass!42';
$dual = scratchMkUser($app, 'Dual Agent', 'dual@scratch.test', $dualPw, 1, $SECRET);
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$h = $m->real_escape_string(secPasswordHash($dualPw));
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (90, 'Dual Portal', 'dual@scratch.test', '$h', 2, 1, 'local')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (91, 'Dual Portal', 'dual@scratch.test', 7, 90)");
[$st, $hd, $b] = $login('dual@scratch.test', $dualPw, '127.0.71.1', [], 'dual');
preg_match('/name=.pending_login_token.\s+value=.([0-9a-f]+)/', $b, $t);
$ok('AUTH-1: a dual-role account gets the role choice screen', $st === 200 && !empty($t[1]));
$mfaFailed0 = $logs('Login', 'MFA Failed');
[$st] = scratchHttp($app, 'POST', '/login.php', ['role_choice' => 'agent', 'pending_login_token' => $t[1] ?? '', 'current_code' => scratchTotp($SECRET, 0)], 'dual', '127.0.71.1');
$ok("AUTH-1: the role step does NOT accept a second-factor code (even a right one): no session (got $st, want 200 = the MFA form)", $st === 200);
$cnt = (int) $m->query("SELECT user_failed_login_count FROM users WHERE user_id = $dual")->fetch_row()[0];
$ok("AUTH-1: and it spent nothing and logged no MFA failure (counter $cnt)", $cnt === 0 && $logs('Login', 'MFA Failed') === $mfaFailed0);

// ---- MSP-AUTH-7: bounded hash work, constant failure time ----
$bc = $m->real_escape_string(password_hash('Portal-Pass-Correct-1', PASSWORD_BCRYPT, ['cost' => 12]));
for ($i = 0; $i < 4; $i++) {
    $uid = 100 + $i;
    $m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES ($uid, 'Multi $i', 'multi@scratch.test', '$bc', 2, 1, 'local')");
    $m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (" . (200 + $i) . ", 'Multi $i', 'multi@scratch.test', 7, $uid)");
}
$time = function (string $email, string $ip) use ($login) { $t0 = microtime(true); $login($email, 'x-wrong-password', $ip); return microtime(true) - $t0; };
// Round 5: wall-clock timing is load-sensitive (at -j4 the 4-row case took 2.3 s against 1.0 s for an unknown e-mail), so the property is measured up to 3 times
// (fresh addresses each time) and holds when ANY round is quiet enough; a real regression (a hash per row beyond the cap) fails every round.
$best = null;
for ($try = 0; $try < 3; $try++) {
    $d = ['unknown' => $time('nobody@scratch.test', "127.0.72." . (10 + $try * 4)), 'agent' => $time('tech@scratch.test', "127.0.72." . (11 + $try * 4)), 'dual' => $time('dual@scratch.test', "127.0.72." . (12 + $try * 4)), 'multi' => $time('multi@scratch.test', "127.0.72." . (13 + $try * 4))];
    $good = min($d) >= 0.95 && max($d) - min($d) < 0.35;
    if ($best === null || $good) { $best = $d; }
    if ($good) { break; }
}
$d = $best;
$ok(sprintf('AUTH-7: every failure takes at least 0.95 s and an address on 4 accounts costs no more than an unknown one (unknown %.2f agent %.2f dual %.2f multi(4 bcrypt-12 rows) %.2f)', ...array_values($d)),
    min($d) >= 0.95 && max($d) - min($d) < 0.35);
$ok('AUTH-7: a correct password still works for an address with several rows', $login('multi@scratch.test', 'Portal-Pass-Correct-1', '127.0.72.5')[0] === 302);

// ---- MSP-AUTH-10 / -7: malformed input answers at once, unthrottled ----
$t0 = microtime(true); [$st] = $login('', '', '127.0.73.1'); $dt = microtime(true) - $t0;
$ok(sprintf('AUTH-10: an empty form answers 401 at once (no 0.4 s pad): %.2f s', $dt), $st === 401 && $dt < 0.3);

// ---- login CSRF ----
$sc = $logs('Login', 'Cross-site Refused');
[$st] = $login('tech@scratch.test', $PW, '127.0.74.1', [], 'csrf1', ['Origin: https://evil.example']);
$ok("CSRF: a sign-in POST with a foreign Origin is refused (got $st, want 403)", $st === 403);
[$st] = $login('tech@scratch.test', $PW, '127.0.74.2', [], 'csrf2', ['Sec-Fetch-Site: cross-site']);
$ok("CSRF: Sec-Fetch-Site: cross-site is refused (got $st, want 403)", $st === 403);
[$st] = $login('tech@scratch.test', $PW, '127.0.74.3', [], 'csrf3', ['Origin: ' . $app['base'], 'Sec-Fetch-Site: same-origin']);
$ok("CSRF: the same origin signs in (got $st, want 302)", $st === 302);
[$st] = $login('tech@scratch.test', $PW, '127.0.74.4', [], 'csrf4');
$ok("CSRF: a client that sends neither header still signs in (got $st, want 302)", $st === 302);
$ok('CSRF: the refusal does not count toward the visitor\'s own IP lockout (not logged as Failed)', $logs('Login', 'Cross-site Refused') >= $sc && (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_ip='127.0.74.1' AND log_action='Failed'")->fetch_row()[0] === 0);

// ---- last_visited never points at a logout ----
[$st, $hd] = scratchHttp($app, 'POST', '/login.php?last_visited=' . base64_encode('/agent/user/post.php?logout&csrf_token=dead'), ['login' => 1, 'email' => 'tech@scratch.test', 'password' => $PW], 'lv', '127.0.75.1');
$ok("last_visited: a post.php?logout return URL is ignored (Location: " . trim((string) (preg_match('/^Location:\s*(.*)$/mi', $hd, $mm) ? $mm[1] : '')) . ')', $st === 302 && !str_contains($hd, 'logout'));

// ---- legacy API keys ----
$validRaw = bin2hex(random_bytes(16)); $expiredRaw = bin2hex(random_bytes(16));
$m->query("INSERT INTO api_keys (api_key_name, api_key_secret, api_key_decrypt_hash, api_key_expire, api_key_permission) VALUES ('valid', '" . hash('sha256', $validRaw) . "', 'x', CURDATE() + INTERVAL 30 DAY, 'read'), ('old', '" . hash('sha256', $expiredRaw) . "', 'x', CURDATE() - INTERVAL 30 DAY, 'read')");
[$st] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k', '127.0.76.1', ['X-Api-Key: ' . $validRaw]);
$ok("legacy key: a valid key authenticates (got $st, not 401/429)", $st !== 429 && $st !== 401);
for ($i = 0; $i < 24; $i++) { scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k', '127.0.76.1', ['X-Api-Key: wrong-' . $i]); }
[$st] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k', '127.0.76.1', ['X-Api-Key: ' . $validRaw]);
$ok("legacy key: a VALID key from an address that presented it before and then failed 24 times is not refused (got $st, not 401/429)", $st !== 429 && $st !== 401);
for ($i = 0; $i < 24; $i++) { scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k4', '127.0.76.4', ['X-Api-Key: wrong-' . $i]); }
[$st] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k4', '127.0.76.4', ['X-Api-Key: ' . $validRaw]);
$ok("legacy key (round 4): a LIVE key is never refused for its address's failure history, even when that address never presented a valid key before and failed 24 times (got $st): refusing before the lookup let a same-egress attacker lock the key holder out; wrong values are still 429 past 20", $st !== 429 && $st !== 401);
$s = []; for ($i = 0; $i < 25; $i++) { $s[] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k2', '127.0.76.2', ['X-Api-Key: ' . $expiredRaw])[0]; }
$ok('legacy key (round 3): an expired key is answered like an unknown one and counted: 401 until the limit, then 429 (' . implode(',', array_unique($s)) . ')', array_values(array_unique($s)) === [401, 429]);
[, , $bodyExpired] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k5', '127.0.76.5', ['X-Api-Key: ' . $expiredRaw]);
[, , $bodyUnknown] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k6', '127.0.76.6', ['X-Api-Key: never-issued-key']);
$ok('legacy key (round 3): the 401 body of an expired key equals the unknown key\'s (no "API key expired" confirmation)', $bodyExpired === $bodyUnknown && !str_contains($bodyExpired, 'expired'));
$rows = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='API' AND log_action='Failed' AND log_ip='127.0.76.1'")->fetch_row()[0];
$ok("legacy key: 24 wrong keys wrote $rows API/Failed rows (first one and the one that reaches the limit, not one each)", $rows >= 1 && $rows <= 3);
[$st, $hd] = scratchHttp($app, 'GET', '/api/v1/tickets?api_key=' . $validRaw, null, 'k3', '127.0.76.3');
$ok('legacy key: a key in the URL is accepted but flagged with a Deprecation header', stripos($hd, 'Deprecation: true') !== false);

// ---- keepalive mints no session for an id the server does not know ----
[$st, $hd] = scratchHttp($app, 'GET', '/keepalive.php', null, 'ka', '127.0.77.1', ['Cookie: PHPSESSID=' . bin2hex(random_bytes(16))]);
$ok('keepalive: an unknown (well-formed) session id gets no Set-Cookie', stripos($hd, 'set-cookie') === false);

// ---- passkey challenge table heals itself ----
$m->query("DROP TABLE IF EXISTS api_passkey_challenges");
[$st, $hd, $b] = scratchHttp($app, 'GET', '/api/v1/auth', null, 'pk', '127.0.78.1');
$ok("passkey: GET /api/v1/auth with the table missing creates it and answers 200 (got $st)", $st === 200 && str_contains($b, 'challengeToken'));
exit($fail ? 1 : 0);
