<?php
// Round 5, AUTH lane: the /48 guards. Each assertion fails on rt1121-r4 (f946a188a) and passes after the fixes:
//   M  the /48 ceiling is answered as by='agg' and a trusted client (owner in the attacker's /48) gets through (rivetLoginThrottle, the real flow)
//   M  an identity-INDEPENDENT failure-only per-/48 bucket ('login-ip48:'): 100+ guesses over many identities from one /48 are refused; a success is given back
//   L  a success gives back the /48 / IPv4 'agg' increment even when it did not 'contribute' to the account count (5 typos then N sign-ins)
//   L  the Throttled-row claim and cap are keyed on the /48; the failure-row cap of the mobile API too
//   I  the trusted-client scan stops at the first match
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules audit_events audit_chain_head" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_auth_guards.php
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = fn (string $p) => (string) file_get_contents($root . '/' . $p);
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
putenv('RIVETMSP_REDIS_HOST=127.0.0.1'); putenv('RIVETMSP_REDIS_PORT=' . $app['redis_port']); putenv('RIVETMSP_REDIS_ENV_FILE=/nonexistent');
$GLOBALS['mysqli'] = $m; $GLOBALS['installation_id'] = 'scratchinstallation000000000000001';
require_once $root . '/includes/redis_guards.php';
require_once $root . '/vendor/autoload.php';
$ok('the scratch Redis answers through the guards', rivetFailClient() !== null && rivetFailAdd('r5probe', 60) === 1);
$p64 = fn (string $p48, int $i, int $h = 1) => sprintf('%s:%x::%x', $p48, $i, $h);

// ===== Medium: the agg refusal is by='agg' and a trusted client gets through the REAL flow =====
$victim = 'u101';
for ($i = 1; $i <= 20; $i++) { rivetAuthFailReserve('web', $victim, $p64('2001:db8:aaaa', $i), 10, 40, 5); }   // the attacker's 20 guesses from 20 /64s of one /48
$by = rivetLoginThrottle($victim, $p64('2001:db8:aaaa', 99));
$ok("MED: the /48 ceiling answers by='agg' (not 'addr') for a stranger: " . $by['by'], $by['wait'] > 0 && $by['by'] === 'agg');
$trusted = rivetLoginThrottle($victim, $p64('2001:db8:aaaa', 100), fn () => true);
$ok('MED: the same /48 for a TRUSTED client (valid remember-me / earlier sign-in) is let through (by bypass)', $trusted['wait'] === 0 && $trusted['by'] === 'bypass');
$ok('MED: the per-/64 refusal is still NOT bypassable (a /64 over its own 10 attempts)', (function () use ($p64) {
    for ($i = 0; $i < 10; $i++) { rivetAuthFailReserve('web', 'u102', $p64('2001:db8:bbbb', 1), 10, 40, 5); }
    $r = rivetLoginThrottle('u102', $p64('2001:db8:bbbb', 1), fn () => true);
    return $r['wait'] > 0 && $r['by'] === 'addr';
})());
$bypassCalls = 0;
rivetLoginThrottle('u103', '203.0.113.50', function () use (&$bypassCalls) { $bypassCalls++; return true; });
$ok('the trusted-client check is not even evaluated when nothing refuses (no logs scan on the happy path)', $bypassCalls === 0);

// ===== Medium: identity-independent per-/48 bucket =====
$refused = 0; $allowedN = 0;
for ($i = 1; $i <= 130; $i++) {   // 130 different identities, each ONE guess, from 130 different /64s of one /48
    $r = rivetLoginThrottle('uspray' . $i, $p64('2001:db8:cccc', $i));
    if ($r['wait'] > 0) { $refused++; $by2 = $r['by']; } else { $allowedN++; }
}
$ok("MED: spraying 130 identities from one /48 is refused after 100 ($allowedN allowed, $refused refused, by '" . ($by2 ?? '') . "')", $allowedN === 100 && $refused === 30 && ($by2 ?? '') === 'agg');
$ok('MED: another /48 and an IPv4 address are not affected', rivetLoginThrottle('uspray1', '2001:db8:dddd:1::1')['wait'] === 0 && rivetLoginThrottle('uspray1', '203.0.113.77')['wait'] === 0);
$ok('MED: a trusted client in the sprayed /48 is not locked out by it', rivetLoginThrottle('uowner', $p64('2001:db8:cccc', 500), fn () => true)['wait'] === 0);
rivetLoginAddressRefund($p64('2001:db8:eeee', 1));
$n0 = rivetFailPeek('login-ip48:' . rivetIpAggregateKey($p64('2001:db8:eeee', 1)))[0];
rivetLoginThrottle('ux', $p64('2001:db8:eeee', 1)); rivetLoginThrottle('ux', $p64('2001:db8:eeee', 2));
$n1 = rivetFailPeek('login-ip48:' . rivetIpAggregateKey($p64('2001:db8:eeee', 1)))[0];
rivetLoginAddressRefund($p64('2001:db8:eeee', 1));
$n2 = rivetFailPeek('login-ip48:' . rivetIpAggregateKey($p64('2001:db8:eeee', 1)))[0];
$ok("a success gives its attempt back to the /48 bucket ($n0 -> $n1 -> $n2)", $n1 === 2 && $n2 === 1);
$ok('IPv4 has no /48 bucket (the per-address bucket is the same key)', rivetIp48Add('login', '198.51.100.9') === [0, 0]);

// ===== Low: successes give back the agg increment =====
$r = null;
for ($i = 0; $i < 5; $i++) { $r = rivetLoginThrottle('ushared', '203.0.113.60'); }   // 5 typos from one office address
$res = [];
for ($i = 0; $i < 25; $i++) {
    $r = rivetLoginThrottle('ushared', '203.0.113.60');
    $res[] = $r['wait'] === 0;
    if ($r['wait'] === 0) { rivetLoginAddressRefund('203.0.113.60'); rivetAuthFailRefund('web', 'ushared', '203.0.113.60', $r['contributed'], $r['agg_added']); }
}
$ok('LOW: 5 typos then 25 correct sign-ins from one IPv4 address are never refused (agg is given back)', !in_array(false, $res, true));
$res6 = [];
for ($i = 0; $i < 5; $i++) { rivetLoginThrottle('ushared6', $p64('2001:db8:ffff', $i + 1)); }
for ($i = 0; $i < 25; $i++) {
    $r = rivetLoginThrottle('ushared6', $p64('2001:db8:ffff', 1));
    $res6[] = $r['wait'] === 0;
    if ($r['wait'] === 0) { rivetLoginAddressRefund($p64('2001:db8:ffff', 1)); rivetAuthFailRefund('web', 'ushared6', $p64('2001:db8:ffff', 1), $r['contributed'], $r['agg_added']); }
}
$ok('LOW: the same on an IPv6 /48 (agg and the /48 bucket are given back)', !in_array(false, $res6, true));
$ok('a bypassed attempt (skipAccount) did not add to agg, so it gives nothing back', rivetAuthFailReserve('web', 'u200', '203.0.113.61', 10, 40, 5, true)['agg_added'] === false && rivetAuthFailReserve('web', 'u200', '203.0.113.61', 10, 40, 5)['agg_added'] === true);

// ===== HTTP flow (IPv4 loopback): real login.php and the mobile API =====
$PW = 'Tech-Scratch-Pass!42';
scratchMkUser($app, 'Tech One', 'tech@scratch.test', $PW);
$login = fn ($email, $pw, string $ip) => scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw], 'j' . $ip . $email, $ip);
$c = []; for ($i = 0; $i < 5; $i++) { $c[] = $login('tech@scratch.test', 'wrong' . $i, '127.0.71.1')[0]; }
for ($i = 0; $i < 16; $i++) { $c[] = $login('tech@scratch.test', $PW, '127.0.71.1')[0]; }
$ok('HTTP: 5 typos then 16 correct sign-ins from one address are never 429 (' . implode(',', array_unique($c)) . ')', !in_array(429, $c, true) && count(array_filter($c, fn ($x) => $x === 302)) === 16);
$api = fn (array $body, string $ip) => scratchHttp($app, 'POST', '/api/v1/auth', json_encode($body), 'api' . $ip, $ip, ['Content-Type: application/json'])[0];
$a = []; for ($i = 0; $i < 3; $i++) { $a[] = $api(['username' => 'tech@scratch.test', 'password' => 'bad' . $i], '127.0.72.1'); }
$ak = $m->query("SELECT 1")->fetch_row();   // the API requires an agent (user_type 1) with a role; the scratch tech has one
for ($i = 0; $i < 8; $i++) { $a[] = $api(['username' => 'tech@scratch.test', 'password' => $PW], '127.0.72.1'); }
$ok('HTTP API: 3 typos then 8 correct sign-ins from one address are never 429 (' . implode(',', array_unique($a)) . ')', !in_array(429, $a, true));

// ===== source wiring =====
$lg = $f('login.php'); $au = $f('api/v1/auth.php'); $rg = $f('includes/redis_guards.php');
$ok("Throttled rows: the claim and the cap use the /48 key for 'agg' and 'acct' refusals", str_contains($lg, "in_array(\$login_res['by'], ['agg', 'acct'], true) ? rivetIpAggregateKey(\$login_ip)") && str_contains($lg, "'login-throttled-n:' . \$throttle_key"));
$ok('mobile API: the failure-row cap is per /48', str_contains($au, "'api-login-failed-n:' . rivetIpAggregateKey(\$api_ip)"));
$ok('trusted-client check (r7): rivetTrustHas is a marker lookup, no log-table scan in login.php', str_contains($rg, 'function rivetTrustHas(') && !str_contains($lg, 'AND log_created_at > (NOW() - INTERVAL 30 DAY)'));
$ok('web success: the refund passes agg_added', str_contains($lg, "!empty(\$login_res['agg_added'])"));
$ok("Lua: the /48 ceiling returns code 3 (by 'agg')", str_contains($rg, "return {3, redis.call('ttl', KEYS[3])}") && str_contains($rg, "3 => 'agg'"));
// ===== Round 8: uniform refusals take the same minimum latency as a wrong password, capped per /48 =====
$ip8 = '2001:db8:8888:1::5';
$t = microtime(true); rivetLoginRefusalFloor($t, $ip8, 'login'); $el = microtime(true) - $t;
$ok(sprintf('a refusal waits the floor (%.2fs, >= 1.0 s) like a wrong password', $el), $el >= 0.99 && $el < 1.5);
$ok('the in-flight slot is released afterwards', (int) rivetFailClient()->get(rivetFailKey('refuse-inflight:login:' . rivetIpAggregateKey($ip8))) === 0);
rivetFailClient()->set(rivetFailKey('refuse-inflight:login:' . rivetIpAggregateKey($ip8)), 8);   // eight refusals already waiting on this /48
$t = microtime(true); rivetLoginRefusalFloor($t, $ip8, 'login'); $el = microtime(true) - $t;
$ok(sprintf('past the cap the refusal is answered at once (%.3fs) so workers are not tied up', $el), $el < 0.2);
$ok('and the over-cap call released only its own slot (counter back to 8)', (int) rivetFailClient()->get(rivetFailKey('refuse-inflight:login:' . rivetIpAggregateKey($ip8))) === 8);
$ok('web and API refusals both use the floor', str_contains($lg, "rivetLoginRefusalFloor(\$login_t0") && str_contains($au, "rivetLoginRefusalFloor(\$api_t0"));
// Round 8: the owner-alert claim is taken first and given back when the network is over its cap
$k8 = 'login-agg-alert:u8888';
$ok('claim taken once', rivetFailClaim($k8, 3600) === true && rivetFailClaim($k8, 3600) === false);
rivetFailRelease($k8);
$ok('a released claim can be taken again (an over-cap network does not burn the owner\'s hourly alert)', rivetFailClaim($k8, 3600) === true);
$ok('login.php claims before it counts the network cap', preg_match("/rivetFailClaim\\(.*?login-agg-alert:.*?rivetFailAdd\\('login-agg-alert-n:.*?rivetFailRelease\\('login-agg-alert:'/s", $lg) === 1);
echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
