<?php
// MSP-AUTH-15 (a, b, c, d, e): failed legacy API keys are counted, throttled and logged, posted keys must be 32+ characters; the passkey challenge endpoint is capped;
// wrong-typed JSON fields are 4xx not 500; keepalive.php runs in strict mode and mints no session; /mcp has a coarse per-address limit.
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys user_client_permissions" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_15_hardening.php
require_once __DIR__ . '/lib/scratch_app.php';
require_once __DIR__ . '/lib/handler_run.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$jsonPost = function (string $path, $body, string $ip, array $h = []) use (&$app) { return scratchHttp($app, 'POST', $path, is_string($body) ? $body : json_encode($body), 'j' . $ip, $ip, array_merge(['Content-Type: application/json'], $h)); };

// (a) legacy X-Api-Key: failures are counted per address, then 429, and logged as API / Failed
$codes = [];
for ($i = 0; $i < 24; $i++) { $codes[] = scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k', '127.0.20.1', ['X-Api-Key: wrong-key-' . $i])[0]; }
$cc = array_count_values($codes);
$ok('(a) 24 wrong keys from one address: 20 x 401 then 429 (' . json_encode($cc) . ')', ($cc[401] ?? 0) === 20 && ($cc[429] ?? 0) === 4);
$logged = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type = 'API' AND log_action = 'Failed'")->fetch_row()[0];
$ok("(a) the wrong keys are logged as API / Failed, ONCE per window and once more at the limit, not once per request ($logged rows)", $logged >= 1 && $logged <= 3);
$ok('(a) another address is not affected', scratchHttp($app, 'GET', '/api/v1/tickets', null, 'k2', '127.0.20.2', ['X-Api-Key: wrong'])[0] === 401);
$src = file_get_contents(__DIR__ . '/../admin/post/api_keys.php');
$ok('(a) the add-key handler refuses a key shorter than 32 characters', str_contains($src, 'strlen($secret_raw) < 32'));

// (c) the anonymous passkey challenge endpoint
$c = [];
for ($i = 0; $i < 13; $i++) { $c[] = scratchHttp($app, 'GET', '/api/v1/auth', null, 'c', '127.0.21.1')[0]; }
$cc = array_count_values($c);
$ok('(c) 13 challenge requests from one address: the per-address cap (10/min) kicks in (' . json_encode($cc) . ')', ($cc[429] ?? 0) >= 1);
$s = file_get_contents(__DIR__ . '/../api/v1/auth.php');
$ok('(c) the purge DELETE is rate-claimed, and a missing table heals itself (CREATE + retry), no Redis claim gates the CREATE', str_contains($s, "rivetFailClaim('api-passkey-challenges-purge'") && !str_contains($s, "rivetFailClaim('api-passkey-challenges-table'") && str_contains($s, '1146'));

// (d) wrong-typed JSON fields
$r1 = $jsonPost('/api/v1/auth', ['username' => ['x'], 'password' => 'p'], '127.0.22.1')[0];
$r2 = $jsonPost('/api/v1/auth', ['username' => 'tech@scratch.test', 'password' => ['a' => 1]], '127.0.22.2')[0];
$r3 = $jsonPost('/api/v1/auth', ['passkey_response' => 'x', 'challenge_token' => ['a']], '127.0.22.3')[0];
$r4 = $jsonPost('/api/v1/auth', ['passkey_response' => ['id' => ['x'], 'response' => []], 'challenge_token' => 'abc'], '127.0.22.4')[0];
$r5 = scratchHttp($app, 'GET', '/api/v1/tickets?api_key[]=x', null, 'd', '127.0.22.5')[0];
$r6 = $jsonPost('/api/v1/tickets', ['api_key' => ['x']], '127.0.22.6')[0];
$r7 = $jsonPost('/api/v1/auth', '"just a string"', '127.0.22.7')[0];
$ok("(d) array username/password, passkey fields, api_key[] and a non-object body are all 4xx, never 500 ($r1 $r2 $r3 $r4 $r5 $r6 $r7)", max($r1, $r2, $r3, $r4, $r5, $r6, $r7) < 500 && min($r1, $r2, $r3, $r4, $r5, $r6, $r7) >= 400);
$resetSrc = file_get_contents(__DIR__ . '/../client/login_reset.php');
$ok('(d) the portal reset form takes strings only', str_contains($resetSrc, '$reset_post_ok'));

// (e) keepalive.php: strict mode, and no session minted for a caller without a session cookie
$evil = 'attackerchosen' . bin2hex(random_bytes(6));
[$st, $hd] = scratchHttp($app, 'GET', '/keepalive.php', null, 'ka-none', '127.0.23.1');
$ok('(e) no session cookie sent: no Set-Cookie issued', stripos($hd, 'set-cookie') === false);
$sessFile = rtrim((string) (session_save_path() ?: sys_get_temp_dir()), '/') . '/sess_' . $evil;
scratchHttp($app, 'GET', '/keepalive.php', null, 'ka-evil', '127.0.23.2', ['Cookie: PHPSESSID=' . $evil]);
$ok('(e) a session id the server never issued is NOT adopted (no session file created under that id)', !file_exists($sessFile));
@unlink($sessFile);

// (b) /mcp
$mcp = file_get_contents(__DIR__ . '/../mcp_server/index.php');
$ok('(b) /mcp has a per-address limiter in front of the unauthenticated methods', str_contains($mcp, "rivetRateLimit('mcp:ip:'") && strpos($mcp, "rivetRateLimit('mcp:ip:'") < strpos($mcp, 'switch ($method)'));
exit($fail ? 1 : 0);
