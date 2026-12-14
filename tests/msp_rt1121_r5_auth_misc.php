<?php
// Round 5, AUTH lane, the rest. Each assertion fails on rt1121-r4 (f946a188a) and passes after the fixes.
// Run: SCRATCH_TABLES="$(cat tests/lib/rt1121_auth_tables.txt) api_keys modules audit_events audit_chain_head user_client_permissions payment_providers client_payment_provider client_saved_payment_methods" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r5_auth_misc.php
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$f = fn (string $p) => (string) file_get_contents($root . '/' . $p);
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db'];
$GLOBALS['mysqli'] = $m;
require_once $root . '/vendor/autoload.php';
require_once $root . '/functions.php';
require_once $root . '/includes/security_policy.php';
require_once $root . '/src/Mail/SenderAuth.php';

// ===== SenderAuth =====
$H = fn (string $v) => ['authentication-results' => [$v]];
$sa = fn (string $v, string $from = 'ceo@acme-dental.test', string $ids = '') => \RivetMSP\Mail\SenderAuth::assess($H($v), 'google_oauth', $ids, $from)['status'];
$ok('#59: a quoted run in a comment whose closing quote is not followed by @ is refused (the A3 injection)', $sa('mx.google.com; spf=pass (google.com: domain of "x") ; dmarc=pass header.from=acme-dental.test ; ("y"@evil.test designates 1.2.3.4)') === 'unverified');
$ok('#59: an envelope local-part in a comment still reads fine', $sa('mx.google.com; spf=pass (google.com: domain of "a b"@acme-dental.test designates 1.2.3.4 as permitted sender) smtp.mailfrom=ceo@acme-dental.test') === 'verified');
foreach (['pages.dev', 'onmicrosoft.com', 'ac.jp', 'co.ke', 'gov.pl', 'workers.dev', 'vercel.app'] as $suffix) {
    $ok("#116: public suffix $suffix is not an aligned parent", $sa("mx.google.com; dkim=pass header.d=$suffix", "a@victim.$suffix") !== 'verified' && $sa("mx.google.com; dkim=pass header.d=victim.$suffix", "a@victim.$suffix") === 'verified');
}
$ok('#116: an ordinary parent still aligns (mail.acme.test / acme.test)', $sa('mx.google.com; dkim=pass header.d=acme.test', 'a@mail.acme.test') === 'verified');
$ok('#60: a mailbox list of "none" opts out of the global list', str_contains($f('src/Mail/SenderAuth.php'), "=== 'none'") && str_contains($f('admin/modals/mailbox/mailbox_edit.php'), '<code>none</code>'));

// ===== restricted technicians =====
$m->query("INSERT INTO clients (client_id, client_name) VALUES (1, 'A'), (2, 'B')");
$r = scratchMkUser($app, 'Restricted', 'r@scratch.test', 'Aaaa-1111-bbbb-2222'); $u = scratchMkUser($app, 'Free', 'f@scratch.test', 'Aaaa-1111-bbbb-2222'); $p = scratchMkUser($app, 'Portal', 'p@scratch.test', 'Aaaa-1111-bbbb-2222', 2);
$m->query("INSERT INTO user_client_permissions (user_id, client_id) VALUES ($r, 1)");
$ok('#20: a technician restricted to client 1 may work client 1, not client 2', staffMayWorkClient($m, $r, 1) && !staffMayWorkClient($m, $r, 2));
$ok('#20: an unrestricted technician may work any client; a portal user and an unknown id never', staffMayWorkClient($m, $u, 2) && !staffMayWorkClient($m, $p, 1) && !staffMayWorkClient($m, 99999, 1));
$tk = $f('agent/post/ticket.php');
$ok('#20: edit, assign, quick assign, bulk assign and add technician all check it (R6 added the bulk asset-ticket creator and both schedule handlers; R7 adds change-client: the count is pinned)', substr_count($tk, 'staffMayWorkClient(') === 11);   // integration: tenant's 10 + the ticket_techs detach in change_client_ticket

// ===== Entra count =====
$m->query("UPDATE settings SET config_client_portal_enable = 1");
$a1 = scratchMkUser($app, 'Az1', 'az1@scratch.test', 'Aaaa-1111-bbbb-2222', 2); $a2 = scratchMkUser($app, 'Az2', 'az2@scratch.test', 'Aaaa-1111-bbbb-2222', 2);
$m->query("UPDATE users SET user_auth_method = 'azure' WHERE user_id IN ($a1, $a2)");
$m->query("UPDATE users SET user_oidc_issuer = 'entra:11111111-2222-3333-4444-555555555555', user_oidc_subject = 'oid-1' WHERE user_id = $a1");
$ok('#8: the unpinned-azure count includes only contacts not yet bound to a directory', secPortalEntraUnpinnedAzureUsers($m) === 1);

// ===== OIDC disable with a bad issuer =====
$ip = $f('admin/post/identity_provider.php');
$ok('#58: a failing issuer vet only blocks the save while OIDC is being ENABLED', str_contains($ip, 'if ($oidc_enabled === 1) {') && strpos($ip, 'if ($oidc_enabled === 1) {') < strpos($ip, 'UPDATE settings SET config_oidc_enabled'));

// ===== API key entropy =====
$ak = $f('admin/post/api_keys.php');
$ok('#56/#64: a typed key with fewer than 12 distinct characters is refused at creation', str_contains($ak, 'strlen(count_chars($secret_raw, 3)) < 12') && strlen(count_chars(str_repeat('a', 32), 3)) < 12 && strlen(count_chars(randomString(32), 3)) >= 12);
$ix = $f('api/v1/index.php');
$ok('#1/#29: the legacy-key counter and its log rows are per /48', str_contains($ix, '$legacy_ipk = rivetIpAggregateKey($legacy_ip)'));

// ===== API actor =====
$au = $f('api/v1/auth.php');
$ok('#66: the API failure row has no actor (the targeted account is the entity)', !str_contains($au, '$session_user_id = $user ? (int) $user[\'user_id\'] : 0;') && str_contains($au, "\$session_user_id = 0;   // round 5"));

// ===== uploads =====
$ok('#18: the guest quote upload and the KB PDF import check the content, not only the extension', str_contains($f('guest/guest_post.php'), "checkImageUpload(\$single_file, ['pdf'], false)") && str_contains($f('agent/post/kb_article.php'), "checkImageUpload(\$pdf_file, ['pdf'])"));

// ===== saved card provider =====
$ok('#27: the saved-card query joins the customer row of the card\'s own provider (web and agent)', str_contains($f('client/post.php'), 'client_payment_provider.payment_provider_id = saved_payment_provider_id') && str_contains($f('agent/post/payment.php'), 'client_payment_provider.payment_provider_id = saved_payment_provider_id'));
// real query on the scratch DB: card on provider 92, customer rows on 91 and 92
$m->query("INSERT INTO payment_providers (payment_provider_id, payment_provider_name, payment_provider_active, payment_provider_threshold) VALUES (91, 'P91', 1, 0), (92, 'P92', 0, 100)");
$m->query("INSERT INTO client_payment_provider (client_id, payment_provider_id, payment_provider_client) VALUES (1, 91, 'cus_91'), (1, 92, 'cus_92')");
$m->query("INSERT INTO client_saved_payment_methods (saved_payment_id, saved_payment_client_id, saved_payment_provider_id, saved_payment_provider_method) VALUES (1, 1, 92, 'pm_x')");
$q = mysqli_fetch_assoc(mysqli_query($m, "SELECT * FROM client_saved_payment_methods LEFT JOIN payment_providers ON saved_payment_provider_id = payment_provider_id LEFT JOIN client_payment_provider ON client_payment_provider.client_id = saved_payment_client_id AND client_payment_provider.payment_provider_id = saved_payment_provider_id WHERE saved_payment_id = 1 AND saved_payment_client_id = 1 LIMIT 1"));
$ok('#27: the row is the card\'s provider (92) with ITS customer (cus_92)', (int) $q['payment_provider_id'] === 92 && $q['payment_provider_client'] === 'cus_92');

// ===== login body oracle =====
$PW = 'Tech-Scratch-Pass!42';
$pu = scratchMkUser($app, 'Portal P', 'portal@scratch.test', $PW, 2);
$m->query("UPDATE settings SET config_client_portal_enable = 0 WHERE company_id = 1");
$login = fn ($email, $pw, string $ip) => scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => $email, 'password' => $pw], 'j' . $ip . $email, $ip);
$wrong = $login('portal@scratch.test', 'definitely-wrong', '127.0.80.1');
$right = $login('portal@scratch.test', $PW, '127.0.80.2');
$norm = fn (string $b) => preg_replace('/name="csrf_token" value="[^"]*"|value="[^"]*"/', '', $b);
$ok('#35: a correct password for a portal-off account gets a body of the same length as a wrong one (' . strlen($wrong[2]) . ' / ' . strlen($right[2]) . ')', $wrong[0] === 401 && $right[0] === 401 && strlen($norm($wrong[2])) === strlen($norm($right[2])));
$m->query("UPDATE settings SET config_client_portal_enable = 1 WHERE company_id = 1");
$m->query("UPDATE users SET user_auth_method = 'azure' WHERE user_id = $pu");
$right2 = $login('portal@scratch.test', $PW, '127.0.80.3');
$wrong2 = $login('nobody@scratch.test', 'definitely-wrong', '127.0.80.4');   // same page settings (portal on) as the SSO case
$ok('#35: and for an SSO-method contact (' . strlen($right2[2]) . ')', $right2[0] === 401 && strlen($norm($wrong2[2])) === strlen($norm($right2[2])));

// ===== MCP scope, GET scan, harness =====
$ok('#31: the MCP tool limiter carries the install scope and the clear pattern matches it', str_contains($f('src/Mcp/McpPipeline.php'), "'rivetmsp:' . \$scope") && str_contains($f('src/Redis/RedisSettings.php'), "'rivetmsp:' . \$scope . 'rl:*'"));
$ok('#61: a plain GET reads one page of the lockout scan, a POST up to 20', str_contains($f('login.php'), "=== 'POST' ? 20 : 1") && str_contains($f('includes/redis_guards.php'), 'int $maxPages = 20'));
echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
