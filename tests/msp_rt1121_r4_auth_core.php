<?php
// Round 4, AUTH lane (red team 2026-11-21, review round 3). Each assertion fails on rt1121-r3 (4488b6d5c) and passes after the fixes:
//   HIGH /48 rotation: one IPv6 /48 rotating /64s gets a refusal (by 'addr') once the /48 passes its ceiling; IPv4, other /48s and the trusted bypass are unaffected
//   AUTH-12: the approved Entra directory list holds 20 tenants (TEXT storage), a bad entry saves nothing
//   legacy X-Api-Key: a live key is never refused for its address's failure history
//   mobile API sign-in failures reach the audit chain again; the per-address limiter is given back on success; a correct password refused later keeps the counter
//   OIDC trailing-dot host / loopback issuer; SenderAuth (comment first token, quote in comment, public suffix); IPv6 lockout counting past 500 noise rows
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules audit_events audit_chain_head" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r4_auth_core.php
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
require_once $root . '/includes/security_policy.php';
require_once $root . '/includes/security_sessions.php';
require_once $root . '/includes/net_guards.php';
require_once $root . '/vendor/autoload.php';
require_once $root . '/src/Mail/SenderAuth.php';
$rd = new Predis\Client(['host' => '127.0.0.1', 'port' => $app['redis_port']]);
$ok('the scratch Redis answers through the guards', rivetFailClient() !== null && rivetFailAdd('r4probe', 60) === 1);

// ===== HIGH: /48 rotation =====
$by = [];
for ($i = 0; $i < 30; $i++) {   // 30 different /64s of ONE /48, the same account
    $r = rivetAuthFailReserve('web', 'u7', sprintf('2001:db8:abcd:%x::1', $i + 1), 10, 40, 5);
    $by[] = $r['wait'] > 0 ? $r['by'] : '';
}
$allowed = count(array_filter($by, fn ($x) => $x === ''));
$ok("HIGH: rotating 30 /64s inside one /48 is refused after 20 attempts ($allowed allowed), by 'agg' (round 5; was 'addr') not 'acct'", $allowed === 20 && $by[20] === 'agg' && !in_array('acct', $by, true));
$ok('HIGH: another /48, an IPv4 address and another account are not affected', rivetAuthFailReserve('web', 'u7', '2001:db8:beef:1::1', 10, 40, 5)['wait'] === 0 && rivetAuthFailReserve('web', 'u7', '203.0.113.9', 10, 40, 5)['wait'] === 0 && rivetAuthFailReserve('web', 'u8', '2001:db8:abcd:1::1', 10, 40, 5)['wait'] === 0);
$ok('HIGH: the trusted-client bypass (skipAccount) is not refused by the attacker /48 count', rivetAuthFailReserve('web', 'u7', '2001:db8:abcd:99::1', 10, 40, 5, true)['wait'] === 0);
$v4 = 0; for ($i = 0; $i < 12; $i++) { $v4 += rivetAuthFailReserve('web', 'u9', '198.51.100.7', 10, 40, 5)['wait'] > 0 ? 1 : 0; }
$ok('HIGH: IPv4 keeps its per-address limit (10), the /48 ceiling never trips first', $v4 === 2);
$ok('HIGH: the API channel gets the same bound (2 x 5 = 10 per /48)', (function () { $n = 0; for ($i = 0; $i < 14; $i++) { $n += rivetAuthFailReserve('api', 'u7', sprintf('2001:db8:aaaa:%x::1', $i + 1), 5, 40, 3)['wait'] === 0 ? 1 : 0; } return $n === 10; })());

// ===== AUTH-12: approved directories beyond 6 =====
$tids = []; for ($i = 1; $i <= 20; $i++) { $tids[] = sprintf('%08x-2222-3333-4444-555555555555', $i); }
$saved = secSettingSet($m, 'portal_entra_allowed_tids', implode("\n", $tids));
$ok('AUTH-12: 20 approved directories save (they used to fail past 6 with a 500)', $saved === true && count(secPortalEntraTidList(secSetting('portal_entra_allowed_tids', $m))) === 20);
$ok('AUTH-12: the 20th is approved, an unlisted one is not', secPortalEntraTidApproved($tids[19], $m) && !secPortalEntraTidApproved('99999999-2222-3333-4444-555555555555', $m));
$ok('AUTH-12: the list lives in platform_settings (TEXT), not security_settings (varchar 255)', (int) $m->query("SELECT COUNT(*) FROM platform_settings WHERE setting_key = 'portal_entra_allowed_tids'")->fetch_row()[0] === 1);
$ip = $f('admin/post/identity_provider.php');
$ok('AUTH-12: the handler validates the list BEFORE the first UPDATE and reports a failed save instead of a 500', strpos($ip, 'Nothing was saved.') !== false && strpos($ip, 'Nothing was saved.') < strpos($ip, 'UPDATE settings SET config_azure_client_id') && str_contains($ip, 'could not be saved'));
// a legacy value in security_settings (installed before the upgrade) still applies until the list is saved again
$m->query("DELETE FROM platform_settings WHERE setting_key = 'portal_entra_allowed_tids'");
$m->query("INSERT INTO security_settings (setting_key, setting_value) VALUES ('portal_entra_allowed_tids', '" . $tids[0] . "') ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
secSettingsAll($m, true);
$ok('AUTH-12: a value stored before the upgrade (security_settings) still applies', secPortalEntraTidApproved($tids[0], $m));

// ===== legacy X-Api-Key =====
$staff = scratchMkUser($app, 'Admin', 'admin@scratch.test', 'Adm-Pass-1234567!x', 1);
$key = bin2hex(random_bytes(20));
$m->query("INSERT INTO api_keys (api_key_name, api_key_secret, api_key_decrypt_hash, api_key_expire, api_key_client_id, api_key_permission) VALUES ('k', '" . hash('sha256', $key) . "', '', NOW() + INTERVAL 1 DAY, 0, 'write')");
$st = []; for ($i = 0; $i < 26; $i++) { $st[] = scratchHttp($app, 'GET', '/api/v1/clients', null, 'ak', '127.0.55.1', ['X-Api-Key: wrong' . $i])[0]; }
$ok('legacy key: wrong keys are 401, then 429 past 20', $st[0] === 401 && $st[25] === 429);
$good = scratchHttp($app, 'GET', '/api/v1/clients', null, 'ak', '127.0.55.1', ['X-Api-Key: ' . $key])[0];
$ok("legacy key: the LIVE key from an address that failed 26 times is not refused ($good)", !in_array($good, [401, 429], true));
$gk = rivetFailKey('apikey:good:' . '127.0.55.1');
$ok('legacy key: no "good address" marker is needed (nothing to lapse)', !str_contains($f('api/v1/index.php'), "apikey:good:"));

// ===== mobile API failures: audit + bounded rows =====
$m->query("UPDATE settings SET config_core_audit_enabled = 1 WHERE company_id = 1");
$api = fn (array $body, string $ip) => scratchHttp($app, 'POST', '/api/v1/auth', json_encode($body), 'api' . $ip, $ip, ['Content-Type: application/json'])[0];
for ($i = 0; $i < 4; $i++) { $api(['username' => 'admin@scratch.test', 'password' => 'bad' . $i], '127.0.56.1'); }
$ev = (int) $m->query("SELECT COUNT(*) FROM audit_events WHERE event_type = 'auth.login_failed'")->fetch_row()[0];
$rows = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type = 'API' AND log_action = 'Login Failed'")->fetch_row()[0];
$web = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type = 'Login' AND log_action = 'Failed'")->fetch_row()[0];
$ok("API sign-in failure: an auth.login_failed audit event exists ($ev), one log row per window ($rows), none in the web lockout rows ($web)", $ev >= 1 && $rows === 1 && $web === 0);
for ($i = 0; $i < 12; $i++) { $api(['username' => "who$i@scratch.test", 'password' => 'bad'], '127.0.57.1'); }
$rows2 = (int) $m->query("SELECT COUNT(*) FROM logs WHERE log_type = 'API' AND log_action = 'Login Failed' AND log_ip = '127.0.57.1'")->fetch_row()[0];
$ok("API sign-in failure: varying the user name from one address writes at most 5 rows ($rows2)", $rows2 >= 1 && $rows2 <= 5);

// ===== web sign-in =====
$PW = 'Tech-Scratch-Pass!42';
$tech = scratchMkUser($app, 'Tech One', 'tech@scratch.test', $PW);
$login = fn ($email, $pw, string $ip) => scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw], 'j' . $ip . $email, $ip);
$codes = []; for ($i = 0; $i < 34; $i++) { $codes[] = $login('tech@scratch.test', $PW, '127.0.58.1')[0]; }
$ok('web: 34 successful sign-ins from one address are not refused by the 30-per-5-minutes address limiter (they are given back)', !in_array(429, $codes, true) && count(array_filter($codes, fn ($c) => $c === 302 || $c === 200)) === 34);
// a correct password whose portal contact is then refused (portal off) must not clear the per-address counter
$m->query("UPDATE settings SET config_client_portal_enable = 0 WHERE company_id = 1");
$pu = scratchMkUser($app, 'Portal P', 'portal@scratch.test', $PW, 2);
for ($i = 0; $i < 3; $i++) { $login('portal@scratch.test', 'wrong' . $i, '127.0.59.1'); }
$aip = rivetFailKey('web:aip:u' . $pu . ':' . rivetIpKey('127.0.59.1'));
$before = (int) $rd->get($aip);
$res = $login('portal@scratch.test', $PW, '127.0.59.1');
$after = (int) $rd->get($aip);
$ok("web: a correct password refused afterwards (portal off: {$res[0]}) does not reset the per-address counter ($before -> $after)", $res[0] === 401 && $before === 3 && $after === 4);
$m->query("UPDATE settings SET config_client_portal_enable = 1 WHERE company_id = 1");

// ===== OIDC =====
$ok('OIDC: a trailing-dot host is refused (curl would skip the DNS pin)', rivetOutboundUrlProblem($m, 'oidc', 'https://127.0.0.1.:8443/', '', true, true) !== null && rivetOutboundFetchTarget($m, 'oidc', 'https://example.com./', true) === null && !portalOidcIssuerValidProbe());
function portalOidcIssuerValidProbe(): bool { require_once dirname(__DIR__) . '/includes/oidc_portal.php'; return portalOidcIssuerValid('https://idp.example.com./'); }
$ok('OIDC: loopback is refused even with the LAN switch on; a LAN address is allowed', rivetOutboundUrlProblem($m, 'oidc', 'https://127.0.0.1/', '', true, true) !== null && rivetOutboundUrlProblem($m, 'oidc', 'https://192.168.1.5/', '', true, true) === null && rivetOutboundFetchTarget($m, 'oidc', 'https://[::1]/', true) === null);
$ok('OIDC: the save handler no longer grandfathers an unchanged issuer', str_contains($f('admin/post/identity_provider.php'), "rivetOutboundUrlProblem(\$mysqli, 'oidc', \$oidc_issuer, ''"));

// ===== SenderAuth =====
$H = fn (string $v) => ['authentication-results' => [$v]];
$sa = fn (string $v, string $from = 'ceo@acme-dental.test') => \RivetMSP\Mail\SenderAuth::assess($H($v), 'google_oauth', '', $from)['status'];
$ok('SenderAuth: a quoted string inside a comment no longer makes a trusted header unparseable', $sa('mx.google.com; spf=pass (google.com: domain of "a b"@acme-dental.test designates 1.2.3.4 as permitted sender) smtp.mailfrom=ceo@acme-dental.test') === 'verified');
$ok('SenderAuth: a ")" hidden inside a quoted run of a comment stays hidden (no smuggled dmarc=pass)', $sa('mx.google.com; spf=fail (x: domain of "a) dmarc=pass header.from=acme-dental.test (b"@evil.test)') !== 'verified');
$ok('SenderAuth: an unbalanced quote inside a comment is still refused (unverified from a trusted server)', $sa('mx.google.com (x"y) ; dmarc=pass header.from=acme-dental.test') === 'unverified');
$ok('SenderAuth: a comment after the first token still yields the id for the fail-closed fallback', $sa('mx.google.com (note "q) ; dmarc=pass header.from=acme-dental.test') === 'unverified');
$ok('SenderAuth: a public suffix is not an aligned parent (dkim header.d=co.uk for victim.co.uk)', $sa('mx.google.com; dkim=pass header.d=co.uk', 'a@victim.co.uk') !== 'verified' && $sa('mx.google.com; dkim=pass header.d=victim.co.uk', 'a@victim.co.uk') === 'verified');

// ===== IPv6 lockout counting past the first page of noise =====
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (9001, 'n', 'n@x.test', 'x', 1, 1)");
$vals = [];
for ($i = 0; $i < 16; $i++) { $vals[] = "('Login', 'Failed', 'x', '2001:db8:77:1::" . dechex($i + 1) . "', 'ua', NOW())"; }
for ($i = 0; $i < 1300; $i++) { $vals[] = "('Login', 'Failed', 'x', '2001:db8:88:" . dechex($i % 60 + 1) . "::" . dechex($i + 1) . "', 'ua', NOW())"; }
$m->query("INSERT INTO logs (log_type, log_action, log_description, log_ip, log_user_agent, log_created_at) VALUES " . implode(',', $vals));
$cnt = rivetLogCountByIpKey($m, '2001:db8:77:1::99', "log_type = 'Login' AND log_action = 'Failed' AND log_created_at > (NOW() - INTERVAL 10 MINUTE)", 500, 15);
$ok("lockout count: 16 failures of one /64 are found under 1300 newer rows of other /64s ($cnt)", $cnt >= 15);

// ===== remember-me sign-out, staff pickers, harness =====
$sessions = $f('includes/security_sessions.php');
$ok('remember-me: logout removes the chain markers', str_contains($f('post/logout.php'), 'secRememberMeSignOut(') && function_exists('secRememberMeSignOut'));
$m->query("DELETE FROM remember_tokens");
$_SERVER['REMOTE_ADDR'] = '203.0.113.5'; $_SERVER['HTTP_USER_AGENT'] = 'B/1';
$m->query("INSERT INTO remember_tokens SET remember_token_token = '" . hash('sha256', 'c-so') . "', remember_token_user_id = $staff, remember_token_created_at = NOW()");
$r1 = secRememberMeClaim($m, 'c-so', 30);   // rotated: c-so is now a used marker, the successor is the live token
$m->query("UPDATE remember_tokens SET remember_token_token = CONCAT('used:', UNIX_TIMESTAMP() - 120, ':', SUBSTRING_INDEX(SUBSTRING_INDEX(remember_token_token, ':', 3), ':', -1), ':', SUBSTRING_INDEX(remember_token_token, ':', -1)) WHERE remember_token_token LIKE 'used:%'");
secRememberMeSignOut($m, (string) $r1['new_token']);   // the user signs out with the NEW cookie
$r2 = secRememberMeClaim($m, 'c-so', 30);
$ok("remember-me: after sign-out the pre-rotation cookie can not bring the session back ({$r2['event']})", $r2['uid'] === 0 && $r2['new_token'] === null && (int) $m->query("SELECT COUNT(*) FROM remember_tokens WHERE remember_token_user_id = $staff AND remember_token_token NOT LIKE 'used:%'")->fetch_row()[0] === 0);
$tk = $f('agent/post/ticket.php') . $f('agent/post/task.php') . $f('agent/post/project.php');
$ok('staff pickers: add_ticket_tech, schedule techs, the specific approver and the project manager go through staffUserIdOrZero', substr_count($tk, 'staffUserIdOrZero') >= 6);
$ok('harness: the portal runners use the marked, locked config.php stub', str_contains($f('tests/lib/run_portal_gate.php'), 'rivetConfigStub') && str_contains($f('tests/lib/run_portal_request.php'), 'rivetConfigStub') && str_contains($f('tests/lib/scratch_app.php'), 'env RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=') && !str_contains($f('tests/lib/scratch_app.php'), 'env -u RIVETMSP_REDIS'));   // round 5: the child is pinned (its scratch Redis or the closed port 1), never unset (R4 review #48)
echo $fail ? "\n$fail FAILED\n" : "\nALL PASSED\n";
exit($fail ? 1 : 0);
