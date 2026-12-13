<?php
// Round 3, AUTH lane (red team 2026-11-21, peer review of round 2). Each assertion here fails on rt1121-r2 (c26054629) and passes after the fixes:
//   M6 / MSP-AUTH-12 Entra: no first-binder-wins (approved directories), OIDC link of a contact moved to Microsoft, admin reset
//   M8 / MSP-AUTH-10: IPv6 /64 keys for the lockout, Blocked/Cross-site claims, malformed credentials bounded, Throttled by address, trusted address by /64
//   MSP-AUTH-7: no real row dropped past the hash budget, the floor covers every refusal after a correct password
//   login CSRF behind a Host-rewriting proxy, API existence oracle (DB collation fold), API failure rows do not feed the web lockout,
//   MSP-AUTH-9 remember-me (see msp_rt1121_r2_auth_remember_me.php), keepalive 'N;/path', logout without a token in the URL, install-scoped Redis keys,
//   /48 aggregation of the account ceiling, reauth with its own counter.
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r3_auth.php
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = fn (string $p) => (string) file_get_contents($root . '/' . $p);
$app = scratchAppStart();
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$m->set_charset('utf8mb4');
$PW = 'Tech-Scratch-Pass!42';
$tech = scratchMkUser($app, 'Tech One', 'tech@scratch.test', $PW);
$login = function ($email, $pw, string $ip, array $extra = [], ?string $jar = null, array $hdr = []) use (&$app) {
    return scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw] + $extra, $jar ?? ('j' . $ip), $ip, $hdr);
};
$logs = fn (string $type, string $action) => (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='$type' AND log_action='$action'")->fetch_row()[0];
require_once $root . '/includes/redis_guards.php';
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';

// ============ M6: Entra, no first-binder-wins ============
$tidA = '11111111-2222-3333-4444-555555555555'; $tidB = '99999999-2222-3333-4444-555555555555'; $tidAtk = '66666666-2222-3333-4444-555555555555';
$oidA = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'; $oidB = 'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee'; $oidAtk = 'cccccccc-bbbb-cccc-dddd-eeeeeeeeeeee';
$m->query("INSERT INTO clients (client_id, client_name) VALUES (21, 'Acme'), (22, 'Other')");
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (300, 'Ann', 'ann@acme.test', 'x', 2, 1, 'azure'), (301, 'Bob', 'bob@acme.test', 'x', 2, 1, 'azure'), (302, 'Cy', 'cy@acme.test', 'x', 2, 1, 'azure'), (303, 'Di', 'di@acme.test', 'x', 2, 1, 'oidc')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (3000, 'Ann', 'ann@acme.test', 21, 300), (3001, 'Bob', 'bob@acme.test', 21, 301), (3002, 'Cy', 'cy@acme.test', 21, 302), (3003, 'Di', 'di@acme.test', 22, 303)");
$ok('M6: with nothing pinned or approved, an attacker tenant holding the UPN of an unbound contact cannot claim it (no trust on first use)', secPortalEntraBind($m, 300, $tidAtk, $oidAtk) === false
    && (string) $m->query("SELECT COALESCE(user_oidc_subject,'') FROM users WHERE user_id = 300")->fetch_row()[0] === '');
secSettingSet($m, 'portal_entra_allowed_tids', "$tidA, $tidB\n" . strtoupper($tidA) . ' not-a-guid');
$ok('M6: the approved list is normalised (GUIDs only, unique, lower case)', secSetting('portal_entra_allowed_tids') === "$tidA,$tidB");
$ok('M6: an approved directory binds', secPortalEntraBind($m, 300, $tidA, $oidA) === true);
$ok('M6: the attacker directory is STILL refused for another contact of the client that already has a bound contact', secPortalEntraBind($m, 301, $tidAtk, $oidAtk) === false);
$ok('M6: a second APPROVED directory binds another contact of the same client (multi-tenant client, no first-binder-wins)', secPortalEntraBind($m, 302, $tidB, $oidB) === true);
$m->query("UPDATE users SET user_oidc_issuer = NULL, user_oidc_subject = NULL WHERE user_id = 302");
secSettingSet($m, 'portal_entra_allowed_tids', '');
secSettingSet($m, 'portal_entra_tenant', $tidB);
$ok('M6: a GUID tenant pin approves exactly that tenant', secPortalEntraBind($m, 302, $tidA, $oidA . '') === false && secPortalEntraBind($m, 302, $tidB, $oidB) === true);
secSettingSet($m, 'portal_entra_tenant', 'contoso.onmicrosoft.com');
$ok('M6: a domain pin is enforced by the Entra authority, so any tid that signs in through it binds', secPortalEntraBind($m, 301, $tidAtk, $oidAtk) === true);
secSettingSet($m, 'portal_entra_tenant', '');
// a contact switched from generic OIDC to Microsoft
$m->query("UPDATE users SET user_oidc_issuer = 'https://idp.example', user_oidc_subject = 'sub-1', user_auth_method = 'azure' WHERE user_id = 303");
secSettingSet($m, 'portal_entra_allowed_tids', $tidA);
$ok('AUTH-12 (switch from OIDC): an azure account that still carries a generic OIDC link is treated as unbound and binds', secPortalEntraBind($m, 303, $tidA, 'dddddddd-bbbb-cccc-dddd-eeeeeeeeeeee') === true);
$m->query("UPDATE users SET user_oidc_issuer = 'https://idp.example', user_oidc_subject = 'sub-1' WHERE user_id = 303");
secPortalEntraUnbind($m, 303, 'oidc');
$ok('AUTH-12: an e-mail fix on an account that stays on OIDC keeps its generic OIDC link', (string) $m->query("SELECT user_oidc_issuer FROM users WHERE user_id = 303")->fetch_row()[0] === 'https://idp.example');
secPortalEntraUnbind($m, 303, 'azure');
$ok('AUTH-12: moving the account to Microsoft clears the OIDC link', $m->query("SELECT user_oidc_subject FROM users WHERE user_id = 303")->fetch_row()[0] === null);
$dirs = secPortalEntraBoundDirectories($m);
$ok('M6: the admin page can list the bound directories', $dirs !== [] && isset($dirs[0]['tid'], $dirs[0]['n']));
$n = secPortalEntraResetDirectory($m, $tidA);
$ok("M6: reset unbinds every contact of one directory (reset $n)", $n >= 1 && (int) $m->query("SELECT COUNT(*) FROM users WHERE user_oidc_issuer = 'entra:$tidA'")->fetch_row()[0] === 0);
$ok('M6: the admin form and handler for the approved list and the reset exist', str_contains($f('admin/identity_provider.php'), 'name="portal_entra_allowed_tids"') && str_contains($f('admin/post/identity_provider.php'), 'reset_entra_directory'));
$ok('OIDC issuer: a new issuer URL is vetted at save time (public https host unless the LAN switch is on)', str_contains($f('admin/post/identity_provider.php'), "rivetOutboundUrlProblem(\$mysqli, 'oidc'") && str_contains($f('admin/identity_provider.php'), "rivetOutboundAllowPrivate(\$mysqli, 'oidc')"));
$ok('OIDC issuer: the transport error no longer carries the curl errno', !str_contains($f('includes/oidc_portal.php'), "curl_errno(\$ch) : 'HTTP '"));

// ============ M8: IPv6 /64 keys, per-address controls ============
$ok('the /48 aggregate: addresses of one /48 share it, another /48 does not, IPv4 is itself', rivetIpAggregateKey('2001:db8:1:2::1') === rivetIpAggregateKey('2001:db8:1:ffff::9') && rivetIpAggregateKey('2001:db8:1:2::1') !== rivetIpAggregateKey('2001:db8:2:2::1') && rivetIpAggregateKey('203.0.113.9') === '203.0.113.9');
for ($i = 1; $i <= 16; $i++) { $m->query("INSERT INTO logs SET log_type='Login', log_action='Failed', log_description='x', log_ip='2001:db8:cd:1::" . dechex($i) . "', log_user_agent='t', log_created_at=UTC_TIMESTAMP()"); }
$m->query("INSERT INTO logs SET log_type='Login', log_action='Failed', log_description='x', log_ip='2001:db8:cd:2::1', log_user_agent='t', log_created_at=UTC_TIMESTAMP()");
$cnt6 = rivetLogCountByIpKey($m, '2001:db8:cd:1:abcd::7', "log_type = 'Login' AND log_action IN ('Failed', 'MFA Failed') AND log_created_at > (NOW() - INTERVAL 10 MINUTE)");
$ok("M8: failures spread over 16 addresses of ONE /64 count as one address key ($cnt6, want 16), another /64's row does not", $cnt6 === 16 && rivetLogCountByIpKey($m, '2001:db8:cd:3::1', "log_type = 'Login' AND log_action = 'Failed'") === 0);
$ok('M8: IPv4 stays an exact match', rivetLogCountByIpKey($m, '203.0.113.50', "log_type = 'Login'") === 0);
$lg = $f('login.php');
$ok('M8: the login lockout, the Blocked row, the Cross-site claim and the trusted address are all per address KEY', str_contains($lg, "rivetLogCountByIpKey(\$mysqli, \$session_ip, \"log_type IN ('Login', 'Client Login') AND log_action IN ('Failed', 'MFA Failed')")
    && str_contains($lg, "rivetFailClaim('login-blocked:' . \$login_ip_key") && str_contains($lg, "rivetFailClaim('login-csrf:' . \$login_ip_key")
    && !str_contains($lg, "rivetLogCountByIpKey(\$mysqli, \$login_ip, \"log_type IN ('Login', 'Client Login')"));   // R7 superseded the logs-table trusted-address scan (trust is a Redis marker only; see msp_rt1121_r7_auth_guards)

// malformed credentials: bounded rows and rate limit (IPv4 here; the key is the same function)
$f0 = $logs('Login', 'Failed');
$codes = [];
for ($i = 0; $i < 70; $i++) { $codes[] = scratchHttp($app, 'POST', '/login.php', 'login=1&email[]=x&password[]=y', 'mal', '127.0.81.1', ['Content-Type: application/x-www-form-urlencoded'])[0]; }
$rows = $logs('Login', 'Failed') - $f0;
$ok("M8: 70 malformed-credential posts from one address wrote $rows Failed row(s) (at most 3), and their own limiter (round 4: 60 per 5 minutes, separate from the sign-in budget) answers 429 (" . implode(',', array_count_values($codes) ? array_keys(array_count_values($codes)) : []) . ')', $rows <= 3 && in_array(429, $codes, true));

// per-address limiter refusal: cycling e-mails writes ONE Throttled row per address key per window (MSP-AUTH-10 residual)
// (the logs-table lockout would stop the flood after 15 failures first, so its 5-second scan claim is taken in advance: this isolates the Redis limiter)
require_once $root . '/vendor/autoload.php';
$rd = new Predis\Client(['host' => '127.0.0.1', 'port' => $app['redis_port']]);
$rd->set('rivetmsp:claim:' . substr(hash('sha256', 'rivet-fail-scope|scratchinstallation000000000000001'), 0, 8) . ':login-ip-scan:127.0.82.1', '1', 'EX', 600);
$mh = curl_multi_init(); $hs = [];
for ($i = 0; $i < 44; $i++) {
    $ch = curl_init($app['base'] . '/login.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_INTERFACE => '127.0.82.1', CURLOPT_TIMEOUT => 120, CURLOPT_POSTFIELDS => http_build_query(['login' => 1, 'email' => "cycle$i@scratch.test", 'password' => 'x'])]);
    curl_multi_add_handle($mh, $ch); $hs[] = $ch;
}
do { curl_multi_exec($mh, $run); curl_multi_select($mh, 0.2); } while ($run > 0);
$c429 = count(array_filter($hs, fn ($c) => curl_getinfo($c, CURLINFO_HTTP_CODE) === 429));
$thr = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Throttled' AND log_ip='127.0.82.1'")->fetch_row()[0];
$ok("M8/AUTH-10: 44 sign-ins with 44 different e-mails: $c429 refused by the address limiter, and $thr Throttled row(s) (want <= 2), not one per e-mail", $c429 >= 10 && $thr <= 2 && $thr >= 1);

// ============ MSP-AUTH-7: no row dropped, floor on every refusal after a correct password ============
$m->query("INSERT INTO clients (client_id, client_name) VALUES (30, 'Multi')");
for ($i = 0; $i < 5; $i++) {
    $uid = 400 + $i; $h = $m->real_escape_string(secPasswordHash("Row-Pass-$i-x"));
    $m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES ($uid, 'Multi $i', 'multi5@scratch.test', '$h', 2, 1, 'local')");
    $m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (" . (4000 + $i) . ", 'Multi $i', 'multi5@scratch.test', 30, $uid)");
}
$sts = []; foreach ([0, 3, 4] as $i) { $sts[$i] = $login('multi5@scratch.test', "Row-Pass-$i-x", '127.0.83.' . (1 + $i), [], 'm5' . $i)[0]; }
$ok('AUTH-7: the passwords of the 1st, the 4th and the 5th account on one e-mail all sign in (' . json_encode($sts) . ')', $sts === [0 => 302, 3 => 302, 4 => 302]);
$ok('AUTH-7: the failure floor is 1.0 s', str_contains($f('includes/redis_guards.php'), 'float $seconds = 1.0'));
$m->query("UPDATE settings SET config_client_portal_enable = 0 WHERE company_id = 1");
$t0 = microtime(true); [$st] = $login('pat5@scratch.test', 'x-wrong', '127.0.84.1'); $d_wrong = microtime(true) - $t0;
$t0 = microtime(true); [$st2] = $login('multi5@scratch.test', 'Row-Pass-0-x', '127.0.84.2'); $d_right = microtime(true) - $t0;
$ok(sprintf('AUTH-7: portal switched off: a CORRECT password is refused no faster than a wrong one (right %.2f s, wrong %.2f s, both >= 0.95)', $d_right, $d_wrong), $st2 === 401 && $d_right >= 0.95 && $d_wrong >= 0.95);
$m->query("UPDATE settings SET config_client_portal_enable = 1 WHERE company_id = 1");
$h = $m->real_escape_string(secPasswordHash('Sso-Local-Hash-1'));
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (450, 'Sso', 'sso5@scratch.test', '$h', 2, 1, 'azure')");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id) VALUES (4500, 'Sso', 'sso5@scratch.test', 30, 450)");
$t0 = microtime(true); [$st3] = $login('sso5@scratch.test', 'Sso-Local-Hash-1', '127.0.84.3'); $d_sso = microtime(true) - $t0;
$ok(sprintf('AUTH-7: a contact on Microsoft sign-in with an old local hash: the correct password is refused (401) and takes %.2f s (>= 0.95)', $d_sso), $st3 === 401 && $d_sso >= 0.95);

// ============ login CSRF behind a proxy that rewrites Host ============
[$st] = $login('tech@scratch.test', $PW, '127.0.85.1', [], 'c1', ['Origin: https://portal.msp.example:8443', 'Sec-Fetch-Site: same-origin']);
$ok("CSRF: a browser that says Sec-Fetch-Site: same-origin signs in even when the app sees another Host (got $st, want 302)", $st === 302);
[$st] = $login('tech@scratch.test', $PW, '127.0.85.2', [], 'c2', ['Origin: ' . $app['base'], 'Sec-Fetch-Site: same-site']);
$ok("CSRF: Sec-Fetch-Site: same-site (another sub-domain) is refused (got $st, want 403)", $st === 403);
[$st] = $login('tech@scratch.test', $PW, '127.0.85.3', [], 'c3', ['Origin: https://evil.example']);
$ok("CSRF: without Sec-Fetch-Site a foreign Origin is still refused (got $st, want 403)", $st === 403);

// ============ API: existence oracle and web-lockout independence ============
$api = function (array $body, string $ip) use (&$app) { $r = scratchHttp($app, 'POST', '/api/v1/auth', json_encode($body), 'api' . $ip, $ip, ['Content-Type: application/json']); return $r[0]; };
$ghost = 'ghost@scratch.test';
$kReal = rivetAuthIdentityKey(null, "t\u{ff45}ch@scratch.test", $m); $kReal2 = rivetAuthIdentityKey(null, 'tech@scratch.test', $m);
$ok('API oracle: an unknown identifier is folded by the DATABASE collation: full-width letters do NOT equal ASCII ones (they do not in the DB), ss-like equivalents do', $kReal !== $kReal2
    && rivetAuthIdentityKey(null, "gho\u{df}t@scratch.test", $m) === rivetAuthIdentityKey(null, 'ghost@scratch.test', $m));
$rowsDb = (int) $m->query("SELECT COUNT(*) FROM users WHERE user_email = 'tech\u{ff45}h@scratch.test'")->fetch_row()[0];
for ($i = 0; $i < 5; $i++) { $api(['username' => 'tech@scratch.test', 'password' => "w$i"], '127.0.86.1'); $api(['username' => $ghost, 'password' => "w$i"], '127.0.86.2'); }
$sReal = $api(['username' => "t\u{ff45}ch@scratch.test", 'password' => 'w'], '127.0.86.1');   // full-width e
$sGhost = $api(['username' => "gh\u{ff4f}st@scratch.test", 'password' => 'w'], '127.0.86.2');
$ok("API oracle: after 5 failures, a full-width probe answers the same for a real account ($sReal) and a missing one ($sGhost)", $sReal === $sGhost);
$ok('API: failures wrote API/Login Failed rows only (no Login/Failed), once per address and account', $logs('API', 'Login Failed') >= 2 && $logs('API', 'Login Failed') <= 4 && (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type='Login' AND log_action='Failed' AND log_ip LIKE '127.0.86.%'")->fetch_row()[0] === 0);
for ($i = 0; $i < 20; $i++) { $api(['username' => "nobody$i@scratch.test", 'password' => 'w'], '127.0.87.1'); }
[$st] = $login('tech@scratch.test', $PW, '127.0.87.1', [], 'after-api');
$ok("API: 20 failed mobile sign-ins from an office address do not lock the WEB sign-in for it (got $st, want 302)", $st === 302);

// ============ keepalive 'N;/path' layout ============
$sd = '/dev/shm/rt-r3-ka-' . bin2hex(random_bytes(3)); $sid = bin2hex(random_bytes(13));
mkdir($sd . '/' . $sid[0] . '/' . $sid[1], 0777, true);
$sf = $sd . '/' . $sid[0] . '/' . $sid[1] . '/sess_' . $sid; file_put_contents($sf, 'a|i:1;'); touch($sf, time() - 3600);
$wrap = $sd . '/run.php'; file_put_contents($wrap, "<?php\n\$_COOKIE[session_name()] = '$sid'; \$_SERVER['REQUEST_METHOD']='GET'; require " . var_export($root . '/keepalive.php', true) . ";\n");
exec(escapeshellarg(PHP_BINARY) . ' -d ' . escapeshellarg('session.save_path="2;' . $sd . '"') . '  ' . escapeshellarg($wrap) . ' 2>&1', $kao);
if ($kao) { echo '     keepalive output: ' . implode(' | ', $kao) . "\n"; }
clearstatcache();
$ok('keepalive: with session.save_path "2;/path" the hashed-directory session file is found and refreshed', filemtime($sf) > time() - 60);
exec('rm -rf ' . escapeshellarg($sd));

// ============ logout flag, install-scoped keys, reauth counter ============
$_SESSION = ['csrf_token' => 'tok', 'force_logout' => time()];
$_SERVER['REQUEST_METHOD'] = 'GET'; $_GET = [];
$ok('logout: a server-decided logout uses a one-time flag, no token in the URL: authorised once', secLogoutAuthorized() === true && secLogoutAuthorized() === false && !isset($_SESSION['force_logout']));
$_SESSION = ['csrf_token' => 'tok', 'force_logout' => time() - 600];
$ok('logout: a stale flag is not honoured', secLogoutAuthorized() === false);
$ok('logout: no server redirect carries csrf_token in the URL any more', !str_contains($f('client/post.php'), 'post.php?logout&csrf_token') && !str_contains($f('agent/user/post/profile.php'), 'post.php?logout&csrf_token'));
$GLOBALS['installation_id'] = 'inst-one';
require_once $root . '/src/Redis/RedisSettings.php';
$pat = \RivetMSP\Redis\RedisSettings::clearable()['rate_limits']['patterns'] ?? [];
$ok('Redis clear: the rate-limit patterns are install-scoped (clearing one install no longer wipes another sharing the database)', count($pat) === 5 && !in_array('rivetmsp:fail:*', $pat, true) && str_starts_with($pat[3], 'rivetmsp:fail:') && strlen($pat[3]) > strlen('rivetmsp:fail:*') && str_starts_with($pat[1], 'rivetmsp:') && str_ends_with($pat[1], 'rl:*') && strlen($pat[1]) > strlen('rivetmsp:rl:*'));   // round 5: the MCP tool limiter carries the install scope in its key prefix
$ok('rivetRateLimit keys carry the install scope (and the login limiter is no longer keyed on a bare address)', str_contains($f('includes/redis_guards.php'), 'rivetFailScope() . $bucket, $limit') && str_contains($f('api/v1/includes/api_ratelimit.php'), "rivetFailScope() . \$bucket"));
$sp = $f('includes/security_policy.php');
$ok('reauth: the vault step-up and account re-checks have their own Redis counter, so a stolen session cannot lock the owner\'s two-factor sign-in', str_contains($sp, "'reauth:' . \$userType . ':' . \$userId") && str_contains($sp, 'rivetRedisGuardsOn()'));

exit($fail ? 1 : 0);
