<?php
// Round 6, AUTH lane: sign-in guards, END TO END where possible (real login.php / api/v1/auth.php in the scratch app). Each assertion fails on rt1121-r5 (83501f2f7):
//   L  a /48 or account-ceiling refusal on the web form is the SAME 401 body as a wrong password after the 1.0 s floor (it was an instant 429 that told trusted from untrusted)
//   L  a GET of the sign-in page no longer uses up the POST's lockout-scan slot (GET then POST was never locked)
//   L  'Client Login / Failed' rows (portal off, SSO account) count toward the per-address lockout like a wrong password
//   L  trust markers live under their own prefix (not wiped by 'Clear rate-limit counters'), are keyed on the /48, are set only after a COMPLETE sign-in, are cleared on a password change
//   L  the mobile API /48 bucket also covers an IPv4 address; a refused request is not counted
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules audit_events audit_chain_head" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r6_auth_guards.php
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = fn (string $p) => (string) file_get_contents($root . '/' . $p);
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$m->set_charset('utf8mb4');
putenv('RIVETMSP_REDIS_HOST=127.0.0.1'); putenv('RIVETMSP_REDIS_PORT=' . $app['redis_port']); putenv('RIVETMSP_REDIS_ENV_FILE=/nonexistent');
$GLOBALS['mysqli'] = $m; $GLOBALS['installation_id'] = 'scratchinstallation000000000000001';
require_once $root . '/includes/redis_guards.php';
require_once $root . '/vendor/autoload.php';
$ok('the scratch Redis answers through the guards', rivetFailClient() !== null);
$PW = 'Tech-Scratch-Pass!42';
$login = function ($email, $pw, string $ip, array $extra = [], ?string $jar = null, array $hdr = []) use (&$app) {
    return scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw] + $extra, $jar ?? ('j' . $ip), $ip, $hdr);
};

// ===== trust markers (guard level) =====
$p64 = fn (string $p48, int $i, int $h = 1) => sprintf('%s:%x::%x', $p48, $i, $h);
rivetTrustSet('web', 'u501', $p64('2001:db8:1111', 1));
$ok('trust (R7 two levels): another /64 of the same /48 is trusted only at the /48 level, never at the exact level; another /48 and another account are not',
    rivetTrustHas('web', 'u501', $p64('2001:db8:1111', 77), true) && !rivetTrustHas('web', 'u501', $p64('2001:db8:1111', 77)) && !rivetTrustHas('web', 'u501', $p64('2001:db8:2222', 1), true) && !rivetTrustHas('web', 'u502', $p64('2001:db8:1111', 1)) && !rivetTrustHas('api', 'u501', $p64('2001:db8:1111', 1)));
require_once $root . '/src/Redis/RedisSettings.php';
$matchesClear = false;
foreach (\RivetMSP\Redis\RedisSettings::clearable() as $g) { foreach ($g['patterns'] as $pat) { if (fnmatch($pat, rivetTrustKey('web', 'u501', $p64('2001:db8:1111', 1)))) { $matchesClear = true; } } }
$ok("trust: the marker's key is NOT matched by any 'Clear rate-limit counters' pattern", !$matchesClear);
rivetTrustSet('api', 'u501', '203.0.113.9'); rivetTrustSet('web', 'u503', '203.0.113.9');
rivetTrustClearForUser(501);
$ok('trust: rivetTrustClearForUser removes every marker of that account (web and API) and nobody else\'s', !rivetTrustHas('web', 'u501', $p64('2001:db8:1111', 1)) && !rivetTrustHas('api', 'u501', '203.0.113.9') && rivetTrustHas('web', 'u503', '203.0.113.9'));

// ===== /48 bucket: IPv4 on the API, refusals not counted =====
$ok('API /48 bucket counts an IPv4 address too; the web one still does not', rivetIp48Add('api', '198.51.100.20')[0] === 1 && rivetIp48Add('api', '198.51.100.20')[0] === 2 && rivetIp48Add('login', '198.51.100.20') === [0, 0]);
rivetIp48Refund('api', '198.51.100.20');
$ok('API /48 bucket: a refund gives one back for IPv4', rivetFailPeek('api-ip48:198.51.100.20')[0] === 1);
for ($i = 1; $i <= 130; $i++) { rivetLoginThrottle('uspray' . $i, $p64('2001:db8:cccc', $i)); }
$ok('a request the /48 bucket refuses is not counted (130 requests, the counter is ' . rivetFailPeek('login-ip48:' . rivetIpAggregateKey($p64('2001:db8:cccc', 1)))[0] . ')', rivetFailPeek('login-ip48:' . rivetIpAggregateKey($p64('2001:db8:cccc', 1)))[0] <= 101);

// ===== END TO END: the account ceiling is refused as a wrong password =====
$owner = scratchMkUser($app, 'Owner Six', 'owner6@scratch.test', $PW);
[$st] = $login('owner6@scratch.test', $PW, '127.0.81.1', [], 'ok1');
$ok("a normal sign-in works ($st) and leaves a trust marker for this address", $st === 302 && rivetTrustHas('web', 'u' . $owner, '127.0.81.1'));
$wrong = $login('owner6@scratch.test', 'definitely-wrong', '127.0.80.1', [], 'w1');
for ($a = 2; $a <= 9; $a++) { for ($i = 0; $i < 5; $i++) { $login('owner6@scratch.test', "guess-$a-$i", "127.0.80.$a", [], "g$a"); } }
$t0 = microtime(true);
$refused = $login('owner6@scratch.test', $PW, '127.0.80.40', [], 'fresh1');
$dt = microtime(true) - $t0;
$ok("ceiling refusal for a stranger: HTTP {$refused[0]} (want 401, the wrong-password status) after " . round($dt, 2) . ' s (floor 1.0 s)', $refused[0] === 401 && $dt >= 0.9);
$ok('ceiling refusal: the body is byte-identical to a wrong password\'s', $refused[2] === $wrong[2] && str_contains($refused[2], 'Incorrect username or password'));
$ok('ceiling refusal: no session was created (a correct password from an untrusted address is refused)', !str_contains($refused[1], 'Location:'));
$unk = $login('nobody-here@scratch.test', $PW, '127.0.80.41', [], 'fresh2');
$ok('an unknown e-mail from the same kind of address gets the same status', $unk[0] === 401);

// ===== END TO END: the trust marker comes from a complete sign-in only =====
[$st] = $login('owner6@scratch.test', $PW, '127.0.81.1', [], 'ok2');
$ok("the trusted address still signs in past the ceiling ($st)", $st === 302);
$SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
$mfa = scratchMkUser($app, 'Mfa Six', 'mfa6@scratch.test', $PW, 1, $SECRET);
$r = scratchHttp($app, 'POST', '/api/v1/auth', json_encode(['username' => 'mfa6@scratch.test', 'password' => $PW]), 'apimfa', '127.0.82.1', ['Content-Type: application/json']);
$ok('API: a correct PASSWORD alone (requires_2fa) leaves NO trust marker', str_contains($r[2], 'requires_2fa') && !rivetTrustHas('api', 'u' . $mfa, '127.0.82.1'));
$tot = scratchTotp($SECRET, 0);
if ($tot !== '') {
    $r = scratchHttp($app, 'POST', '/api/v1/auth', json_encode(['username' => 'mfa6@scratch.test', 'password' => $PW, 'totp_code' => $tot]), 'apimfa', '127.0.82.1', ['Content-Type: application/json']);
    $ok('API: a complete sign-in (password + code) leaves the marker', str_contains($r[2], '"token"') && rivetTrustHas('api', 'u' . $mfa, '127.0.82.1'));
}

// ===== END TO END: lockout scan =====
$m->query("DELETE FROM logs");
for ($i = 0; $i < 15; $i++) { $m->query("INSERT INTO logs SET log_type='Login', log_action='Failed', log_description='x', log_ip='127.0.83.1', log_created_at=NOW()"); }
scratchHttp($app, 'GET', '/login.php', null, 'gp', '127.0.83.1');
[$st] = $login('nobody@scratch.test', 'x', '127.0.83.1', [], 'gp');
$ok("GET then POST from a locked address: the POST is still refused ($st, want 429)", $st === 429);
$m->query("DELETE FROM logs");
for ($i = 0; $i < 15; $i++) { $m->query("INSERT INTO logs SET log_type='Client Login', log_action='Failed', log_description='x', log_ip='127.0.83.2', log_created_at=NOW()"); }
[$st] = $login('nobody@scratch.test', 'x', '127.0.83.2', [], 'gq');
$ok("15 'Client Login / Failed' rows lock the address like 15 wrong passwords ($st, want 429)", $st === 429);

// ===== source: password change clears the markers; logonce directory is private =====
$ok('secSessionsOnPasswordChange clears the trust markers', str_contains($f('includes/security_sessions.php'), 'rivetTrustClearForUser($userId)'));
$ok('rivetLogOnce file fallback uses a private 0700 directory (no loose /tmp files)', str_contains($f('includes/redis_guards.php'), '@mkdir($dir, 0700)') && !str_contains($f('includes/redis_guards.php'), "'/rivet_logonce_' . substr(hash('sha256', rivetFailScope()), 0, 8) . '_'"));
echo $fail ? "$fail FAILED\n" : "all ok\n";
exit($fail ? 1 : 0);
