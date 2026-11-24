<?php
// Red-team 2026-11-21, ONE counter scheme for MSP-AUTH-2, -5, -8, -1 (plus -6, -7, -10 on the same sign-in code), proven END TO END: the real login.php and
// api/v1/auth.php run in a hard-linked copy of this tree (php -S, scratch config, own Redis, scratch DB; tests/lib/scratch_app.php).
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt)" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_counters.php
// Prove it fails on the old code: SCRATCH_APP_SRC=<git archive of 180f33889> in front of the same command.
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
$mfa  = scratchMkUser($app, 'Mfa Agent', 'mfa@scratch.test', 'Mfa-Scratch-Pass!42', 1, $SECRET);
$tech = scratchMkUser($app, 'Tech One', 'tech@scratch.test', 'Tech-Scratch-Pass!42');
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$bc = $m->real_escape_string(password_hash('Portal-Pass-Correct-1', PASSWORD_BCRYPT, ['cost' => 12]));   // an old portal hash (bcrypt)
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (40, 'Pat', 'pat@acme.test', '$bc', 2, 1, 'local')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (50, 'Pat', 'pat@acme.test', 7, 40)");
$cnt = fn (int $id) => (int) $m->query("SELECT user_failed_login_count FROM users WHERE user_id = $id")->fetch_row()[0];
$login = function ($email, $pw, string $ip, array $extra = [], string $jar = null) use (&$app) {
    return scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw] + $extra, $jar ?? ('j' . $ip), $ip);
};
$api = function (array $body, string $ip) use (&$app) {
    $r = scratchHttp($app, 'POST', '/api/v1/auth', json_encode($body), 'api' . $ip, $ip, ['Content-Type: application/json']);
    return [$r[0], json_decode($r[2], true)];
};

// --- sanity: the legitimate paths work ---
[$st] = $login('tech@scratch.test', 'Tech-Scratch-Pass!42', '127.0.1.1');
$ok('web: a correct password signs in (302)', $st === 302);
[$st, $j] = $api(['username' => 'tech@scratch.test', 'password' => 'Tech-Scratch-Pass!42'], '127.0.1.2');
$ok('api: a correct password gets a token', $st === 200 && !empty($j['token']));
[$st, $j] = $api(['username' => 'mfa@scratch.test', 'password' => 'Mfa-Scratch-Pass!42'], '127.0.1.3');
$ok('api: MFA account without a code asks for it (requires_2fa)', $st === 200 && !empty($j['requires_2fa']) && $cnt($mfa) === 0);
[$st, $j] = $api(['username' => 'mfa@scratch.test', 'password' => 'Mfa-Scratch-Pass!42', 'totp_code' => scratchTotp($SECRET)], '127.0.1.4');
$ok('api: password + right code gets a token, counter back to 0', $st === 200 && !empty($j['token']) && $cnt($mfa) === 0);

// --- MSP-AUTH-2: an unauthenticated caller cannot lock an MFA agent out of the web sign-in or re-authentication ---
for ($i = 0; $i < 6; $i++) { $api(['username' => 'mfa@scratch.test', 'password' => "guess-$i"], '127.0.2.1'); }
$ok('AUTH-2: API wrong-password flood leaves the account second-factor counter at 0', $cnt($mfa) === 0);
$jar = 'victim';
[$st, $h, $b] = $login('mfa@scratch.test', 'Mfa-Scratch-Pass!42', '127.0.2.2', [], $jar);
preg_match('/name=.pending_mfa_token.\s+value=.([0-9a-f]+)/', $b, $t);
[$st, $h, $b] = scratchHttp($app, 'POST', '/login.php', ['mfa_login' => 1, 'pending_mfa_token' => $t[1] ?? '', 'current_code' => scratchTotp($SECRET, 1)], $jar, '127.0.2.2');
$ok("AUTH-2: the victim's right password + right code still signs in after the flood (got $st, want 302)", $st === 302);
require_once __DIR__ . '/../includes/security_policy.php';
$ok('AUTH-2: password re-authentication is not refused after the flood', secReauthPasswordResult($m, $mfa, 'Mfa-Scratch-Pass!42') === 'ok');

// --- MSP-AUTH-5: the API lockout is the same for a real account, a display name and an unknown name ---
$seq = function (string $user, string $ip) use ($api) { $o = []; for ($i = 0; $i < 8; $i++) { $o[] = $api(['username' => $user, 'password' => "wrong-$i"], $ip)[0]; } return implode(',', $o); };
$real = $seq('tech@scratch.test', '127.0.3.1'); $name = $seq('Tech One', '127.0.3.2'); $unknown = $seq('nobody@scratch.test', '127.0.3.3');
$ok("AUTH-5: real e-mail and unknown e-mail give the identical status sequence ($real | $unknown)", $real === $unknown);
$ok("AUTH-5: a display name gives the same sequence too ($name)", $name === $unknown);
$ok('AUTH-5: and it does lock after the limit (the 6th wrong try is 429)', str_starts_with($unknown, '401,401,401,401,401,429'));
[$st] = $api(['username' => 'tech@scratch.test', 'password' => 'Tech-Scratch-Pass!42'], '127.0.3.9');
$ok("AUTH-5/2: the account's owner from ANOTHER address is not locked out by the flood (got $st)", $st === 200);

// --- MSP-AUTH-8: failures only, per account + address; one address cannot lock the owner out of the web form ---
for ($i = 0; $i < 12; $i++) { $last = $login('tech@scratch.test', "nope-$i", '127.0.4.1')[0]; }
$ok("AUTH-8: the attacking address itself is throttled (12th wrong try -> $last)", $last === 429);
[$st] = $login('tech@scratch.test', 'Tech-Scratch-Pass!42', '127.0.4.2');
$ok("AUTH-8: the owner's correct sign-in from another address still works (got $st, want 302)", $st === 302);
$before = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Throttled'")->fetch_row()[0];
for ($i = 0; $i < 4; $i++) { $login('tech@scratch.test', 'Tech-Scratch-Pass!42', '127.0.4.3', [], 'ok' . $i); }
$ok('AUTH-8: successful sign-ins are never counted against the account (4 in a row from one address, no Throttled rows)', (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Throttled'")->fetch_row()[0] === $before);

// --- MSP-AUTH-6: malformed (array) credentials are the same 401 for a real and an unknown account, and are logged ---
$f0 = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Failed'")->fetch_row()[0];
$a = $login('mfa@scratch.test', ['x'], '127.0.5.1')[0]; $b2 = $login('nobody@scratch.test', ['x'], '127.0.5.2')[0]; $c = $login(['mfa@scratch.test'], 'x', '127.0.5.3')[0];
$ok("AUTH-6: password[]=x -> 401 for a real account ($a) and an unknown one ($b2); email[]=x -> $c", $a === 401 && $b2 === 401 && $c === 401);
$ok('AUTH-6: each malformed attempt wrote a Failed row (so the IP lockout counts them)', (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Failed'")->fetch_row()[0] >= $f0 + 3);

// --- MSP-AUTH-7: a failed sign-in takes a constant minimum time; portal hashes move to Argon2id ---
$t0 = microtime(true); $login('nobody@scratch.test', 'x-wrong-password', '127.0.6.1'); $d_unknown = microtime(true) - $t0;
$t0 = microtime(true); $login('tech@scratch.test', 'x-wrong-password', '127.0.6.2'); $d_agent = microtime(true) - $t0;
$t0 = microtime(true); $login('pat@acme.test', 'x-wrong-password', '127.0.6.3'); $d_portal = microtime(true) - $t0;
$ok(sprintf('AUTH-7: every failed sign-in takes at least 0.38 s (unknown %.2f, agent %.2f, portal %.2f)', $d_unknown, $d_agent, $d_portal), min($d_unknown, $d_agent, $d_portal) >= 0.38);
[$st] = $login('pat@acme.test', 'Portal-Pass-Correct-1', '127.0.6.4');
$h = (string) $m->query("SELECT user_password FROM users WHERE user_id = 40")->fetch_row()[0];
// round 2: portal hashes are NOT rehashed at sign-in any more (a portal session pins the stored hash, so a rehash signed the contact's other sessions out);
// the timing difference is closed by the fixed hash budget and the 0.75 s floor on every failed sign-in
$ok("AUTH-7: a successful portal sign-in (got $st) leaves the bcrypt hash alone (no surprise sign-out of the contact's other sessions)", $st === 302 && str_starts_with($h, '$2y$'));

// --- MSP-AUTH-10: one Blocked row per address per window, not one per request ---
for ($i = 0; $i < 16; $i++) { $m->query("INSERT INTO logs SET log_type='Login', log_action='Failed', log_description='x', log_ip='127.0.7.1', log_user_agent='t', log_created_at=UTC_TIMESTAMP()"); }   // the app's MySQL session zone is UTC (settings.config_timezone); }
echo '     (seeded ', (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_ip='127.0.7.1' AND log_action='Failed' AND log_created_at > (UTC_TIMESTAMP() - INTERVAL 10 MINUTE)")->fetch_row()[0], " failed rows; db error: ", $m->error, ")\n";
for ($i = 0; $i < 25; $i++) { scratchHttp($app, 'GET', '/login.php', null, 'b', '127.0.7.1'); }
$blocked = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Blocked' AND log_ip='127.0.7.1'")->fetch_row()[0];
$ok("AUTH-10: 25 requests from a locked-out address wrote $blocked Blocked row(s) (want 1)", $blocked === 1);
[$st] = scratchHttp($app, 'GET', '/login.php', null, 'b', '127.0.7.1');
$ok('AUTH-10: the lockout itself still answers 429', $st === 429);

// --- MSP-AUTH-1: a code sent WITH the password is counted per account in the DATABASE, with Redis down ---
foreach ($app['pids'] as $i => $pid) { if ($i === 0 && $app['redis_port']) { @posix_kill($pid, SIGTERM); } }
usleep(500000);
$m->query("UPDATE users SET user_failed_login_count = 0, user_failed_login_at = NULL WHERE user_id = $mfa");
for ($i = 0; $i < 10; $i++) { $login('mfa@scratch.test', 'Mfa-Scratch-Pass!42', "127.0.8." . (10 + $i), [], 'nocode' . $i); }
$ok('AUTH-1: step-1 requests that carry NO code cost nothing (10 of them, counter ' . $cnt($mfa) . ')', $cnt($mfa) === 0);
for ($i = 0; $i < 10; $i++) { $login('mfa@scratch.test', 'WRONG-password', "127.0.8." . (30 + $i), ['current_code' => '123456'], 'nopw' . $i); }
$ok('AUTH-1: wrong password + a code does not spend the account\'s attempts (counter ' . $cnt($mfa) . ')', $cnt($mfa) === 0);
$sts = [];
for ($i = 0; $i < 7; $i++) { $sts[] = $login('mfa@scratch.test', 'Mfa-Scratch-Pass!42', "127.0.8." . (50 + $i), ['current_code' => '11111' . $i], 'guess' . $i)[0]; }
$ok('AUTH-1: seven wrong step-1 codes with the right password (Redis down, seven different addresses): the 6th and 7th are refused 429 (' . implode(',', $sts) . ')', $sts[5] === 429 && $sts[6] === 429 && $sts[0] !== 429);
[$st] = $login('mfa@scratch.test', 'Mfa-Scratch-Pass!42', '127.0.8.99', ['current_code' => scratchTotp($SECRET, 1)], 'good');
$ok("AUTH-1: even the right code is refused while the account is out of attempts (got $st, want 429)", $st === 429);
$m->query("UPDATE users SET user_failed_login_at = UTC_TIMESTAMP() - INTERVAL 6 MINUTE WHERE user_id = $mfa");
sleep(31);   // the code store only accepts a time step newer than the last one used, and the check window is +/-1 step
[$st] = $login('mfa@scratch.test', 'Mfa-Scratch-Pass!42', '127.0.8.98', ['current_code' => scratchTotp($SECRET, 1)], 'good2');
$ok("AUTH-1: after the window the right code signs in (got $st, want 302) and the counter is reset", $st === 302 && $cnt($mfa) === 0);
exit($fail ? 1 : 0);
