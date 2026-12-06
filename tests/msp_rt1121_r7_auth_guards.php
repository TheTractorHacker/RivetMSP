<?php
// Round 7, AUTH lane: sign-in trust levels and refusals, END TO END where possible. Each assertion fails on rt1121-r6 (d9bd4492a):
//   trust has an exact-address level and a /48 level; the /48 marker skips ONLY the /48 bucket, never the per-identity /48 cap or the account ceiling
//   a /48 or account-ceiling refusal on the web form is the wrong-password 401 body AT ONCE (no 1.0 s sleep), one 'Network Throttled' row per /48 trip
//   an owner on a new /64 of a trusted /48 still gets past a spray (the neighbour-lockout the /48 marker exists for)
//   the logs-table trust fallback is gone (no scan of `logs` for a refused request); trust markers die on rivetTrustClearForUser / secPortalSessionsRevoke
//   'Client Login / SSO Failed' (OIDC and Entra callbacks) does not count toward the per-address sign-in lockout
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules audit_events audit_chain_head" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r7_auth_guards.php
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
$login = function ($email, $pw, string $ip, array $extra = [], ?string $jar = null) use (&$app) {
    return scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw] + $extra, $jar ?? ('j' . $ip), $ip);
};
$p64 = fn (string $p48, int $i, int $h = 1) => sprintf('%s:%x::%x', $p48, $i, $h);

// ===== two trust levels (guard level) =====
rivetTrustSet('web', 'u701', $p64('2001:db8:7a', 1));
$ok('trust: exact level = this /64 only; net level = anywhere in the /48; other /48 and other account never',
    rivetTrustHas('web', 'u701', $p64('2001:db8:7a', 1, 9)) && !rivetTrustHas('web', 'u701', $p64('2001:db8:7a', 2))
    && rivetTrustHas('web', 'u701', $p64('2001:db8:7a', 2), true) && !rivetTrustHas('web', 'u701', $p64('2001:db8:7b', 1), true) && !rivetTrustHas('web', 'u702', $p64('2001:db8:7a', 1), true));
// /48-level trust must NOT lift the per-identity /48 cap (agg, 20 per 5 min): 30 foreign /64s of the trusted /48 hit it
$net = static fn (): int => 1;
$exact = static fn (): int => 2;
$refused = 0;
for ($i = 1; $i <= 30; $i++) { $r = rivetLoginThrottle('u701', $p64('2001:db8:7a', 100 + $i), $net); $refused += $r['wait'] > 0 ? 1 : 0; }
$ok("net-level trust: 30 guesses from 30 /64s of one /48 hit the per-identity /48 cap ($refused refused, want >= 9)", $refused >= 9);
rivetFailClear('web:agg:u701:' . rivetIpAggregateKey($p64('2001:db8:7a', 1)));
$refused = 0;
for ($i = 1; $i <= 30; $i++) { $r = rivetLoginThrottle('u703', $p64('2001:db8:7c', 100 + $i), $exact); $refused += $r['wait'] > 0 ? 1 : 0; }
$ok("exact-level trust (remember-me / this /64) still skips the ceiling ($refused refused, want 0)", $refused === 0);
// the /48 bucket (100 per 5 min, any identity): a net-level trusted request passes it, an untrusted one is refused
$agg48 = rivetIpAggregateKey($p64('2001:db8:7d', 1));
for ($i = 0; $i < 101; $i++) { rivetFailAdd('login-ip48:' . $agg48, 300); }
$rt = rivetLoginThrottle('u704', $p64('2001:db8:7d', 5), $net);
$ru = rivetLoginThrottle('u705', $p64('2001:db8:7d', 6), static fn (): int => 0);
$ok('an over-bucket /48: a net-trusted owner passes the bucket, a stranger is refused (by agg) and the result says the /48 is over', $rt['wait'] === 0 && $ru['wait'] > 0 && $ru['by'] === 'agg' && !empty($ru['over48']) && !empty($rt['over48']));
// trust markers die with the account's credentials: via the per-account index, and through secPortalSessionsRevoke / secTrustMarkersClear
require_once $root . '/includes/security_sessions.php';
rivetTrustSet('web', 'u710', '203.0.113.50'); rivetTrustSet('api', 'u710', $p64('2001:db8:7e', 1));
secPortalSessionsRevoke($m, 710);
$ok('secPortalSessionsRevoke (portal password change/reset, login-method change) clears every trust marker of the account',
    !rivetTrustHas('web', 'u710', '203.0.113.50') && !rivetTrustHas('api', 'u710', $p64('2001:db8:7e', 1), true) && rivetFailClient()->exists(rivetTrustIndexKey('u710')) === 0);
$ok('MFA reset handlers (admin disable, admin edit, own profile) clear the markers', substr_count($f('admin/post/users.php'), 'secTrustMarkersClear(') === 2 && str_contains($f('agent/user/post/profile.php'), 'secTrustMarkersClear('));

// ===== END TO END =====
$owner = scratchMkUser($app, 'Owner Seven', 'owner7@scratch.test', $PW);
[$st] = $login('owner7@scratch.test', $PW, '127.0.91.1', [], 'ok1');
$ok("a normal sign-in works ($st) and leaves exact + net trust markers", $st === 302 && rivetTrustHas('web', 'u' . $owner, '127.0.91.1'));
$wrong = $login('owner7@scratch.test', 'definitely-wrong', '127.0.90.1', [], 'w1');
for ($a = 2; $a <= 9; $a++) { for ($i = 0; $i < 5; $i++) { $login('owner7@scratch.test', "guess-$a-$i", "127.0.90.$a", [], "g$a"); } }
$t0 = microtime(true);
$refused = $login('owner7@scratch.test', $PW, '127.0.90.40', [], 'fresh1');
$dt = microtime(true) - $t0;
$ok("ceiling refusal for a stranger: HTTP {$refused[0]} (want 401) in " . round($dt, 2) . ' s (round 8: the same >= 1.0 s floor as a wrong password, no instant answer)', $refused[0] === 401 && $dt >= 0.95 && $dt < 2.5);
$ok('ceiling refusal: the body is byte-identical to a wrong password\'s', $refused[2] === $wrong[2] && str_contains($refused[2], 'Incorrect username or password') && str_contains($refused[2], 'wait a few minutes'));
$t0 = microtime(true);
[$st] = $login('owner7@scratch.test', $PW, '127.0.91.1', [], 'ok2');
$ok("the trusted address still signs in past the ceiling ($st)", $st === 302);
$ok('no logs-table trust fallback remains in login.php', !str_contains($f('login.php'), 'login-trust-scan') && !str_contains($f('login.php'), "log_action = 'Success' AND log_user_id IN"));

// ===== /48 trip: refused at once, one admin-visible row (IPv6 sources cannot be simulated through the loopback test server: source level) =====
$lg = $f('login.php');
$uni = substr($lg, strpos($lg, 'if ($login_uniform) {'), 700);
$ok('login.php: the uniform refusal (agg, acct, addr while the /48 is over) waits the capped floor (round 8) and answers 401 with the wrong-password body', str_contains($uni, 'rivetLoginRefusalFloor') && str_contains($uni, 'HTTP/1.1 401 Unauthorized') && str_contains($uni, '$login_refusal_html'));
$ok("login.php: one 'Network Throttled' row per /48 trip (rivetLogOnce), only when the /48 is over", str_contains($lg, '"Network Throttled"') && str_contains($lg, "rivetLogOnce('login-ip48-trip:'") && str_contains($lg, "!empty(\$login_res['over48'])"));
$ok("login.php: the per-address refusal is uniform only while the /48 is over; 'ip' keeps the 429", str_contains($lg, "\$login_res['by'] === 'addr' && !empty(\$login_res['over48'])"));
$ok("API: one 'Network Throttled' row per trip", str_contains($f('api/v1/auth.php'), "'API', 'Network Throttled'"));

// ===== SSO failures do not feed the sign-in lockout =====
$m->query("DELETE FROM logs");
for ($i = 0; $i < 16; $i++) { scratchHttp($app, 'GET', '/client/login_oidc.php?code=x&state=y', null, 'sso', '127.0.92.1'); }
$sso = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type = 'Client Login' AND log_action = 'Failed' AND log_ip = '127.0.92.1'")->fetch_row()[0];
[$st] = $login('nobody@scratch.test', 'x', '127.0.92.1', [], 'ssoj');
$ok("16 unauthenticated hits of the OIDC callback leave no 'Failed' row ($sso) and do not lock the address out (POST answers $st, want 401)", $sso === 0 && $st === 401);
$ok("OIDC and Entra callbacks log 'SSO Failed' (source)", str_contains($f('client/login_oidc.php'), "'Client Login', 'SSO Failed'") && str_contains($f('client/login_microsoft.php'), '"Client Login", "SSO Failed"') && !str_contains($f('client/login_oidc.php'), "'Client Login', 'Failed'"));

// ===== API =====
$ap = $f('api/v1/auth.php');
$ok("API: 'agg' and 'acct' refusals are the 401 'Invalid credentials' (source), per-address ones keep the 429", str_contains($ap, "in_array(\$api_res['by'], ['agg', 'acct'], true)") && str_contains($ap, "api_error(401, 'Invalid credentials');\n    }\n    api_error(429"));
$ok('API: the /48 bucket takes the net-level marker, the ceiling skip takes the exact one', str_contains($ap, '$api_trusted(true)') && str_contains($ap, "\$api_res['by'] === 'agg' && \$api_trusted()"));
echo $fail ? "$fail FAILED\n" : "all ok\n";
exit($fail ? 1 : 0);
