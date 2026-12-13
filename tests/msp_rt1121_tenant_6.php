<?php
// MSP-TENANT-6 (red team 2026-11-21): portal create_stripe_checkout is POST + CSRF token, and stripe_save_card (a Stripe return redirect that cannot carry the token)
// only accepts the one-time state value its own return URL was given. Runs the REAL client/post.php against a scratch DB.
// Run: SCRATCH_TABLES="settings users clients contacts companies logs payment_providers client_payment_provider" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_tenant_6.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
require_once $root . '/includes/security_sessions.php';
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
$m->query("INSERT INTO settings (company_id, config_client_portal_enable) VALUES (1, 1)");
$m->query("INSERT INTO companies (company_id, company_name, company_locale, company_currency, company_country) VALUES (1, 'MSP', 'en_US', 'USD', 'US')");
$m->query("INSERT INTO clients (client_id, client_name) VALUES (7, 'Acme')");
$hash = password_hash('portal-pass-1', PASSWORD_DEFAULT);
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status) VALUES (20, 'Pat', 'pat@acme.test', '$hash', 2, 1)");
$m->query("INSERT INTO contacts (contact_id, contact_name, contact_email, contact_client_id, contact_user_id, contact_primary) VALUES (30, 'Pat', 'pat@acme.test', 7, 20, 1)");
$s = ['client_logged_in' => true, 'client_id' => 7, 'user_id' => 20, 'contact_id' => 30, 'user_type' => 2, 'csrf_token' => 'tok-abc'];
secPortalSessionBegin($s, null, $m, 20);
$run = function (array $session, array $get, array $post = [], string $method = 'GET') {
    $p = proc_open([PHP_BINARY, __DIR__ . '/lib/run_portal_request.php', json_encode(['session' => $session, 'get' => $get, 'post' => $post, 'method' => $method])], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    $out = stream_get_contents($pipes[1]); stream_get_contents($pipes[2]); proc_close($p);

    return preg_match('/^(.*)::END::(\d+):(.*):(\d+)$/ms', $out, $x) ? ['body' => trim($x[1]), 'code' => (int) $x[2], 'alert' => $x[3], 'states' => (int) $x[4]] : ['body' => $out, 'code' => 0, 'alert' => '', 'states' => 0];
};
$chk = ['create_stripe_checkout' => ''];
$r = $run($s, $chk);
$ok("create_stripe_checkout over GET (a cross-site link or image) is refused with 405 ({$r['code']})", $r['code'] === 405 && !str_contains($r['body'], 'Stripe provider'));
$r = $run($s, $chk, [], 'POST');
$ok("POST without a CSRF token is refused with 403 ({$r['code']})", $r['code'] === 403 && str_contains($r['body'], 'CSRF'));
$r = $run($s, $chk, ['csrf_token' => 'wrong'], 'POST');
$ok('POST with a wrong CSRF token is refused with 403', $r['code'] === 403);
$r = $run($s, $chk, ['csrf_token' => 'tok-abc'], 'POST');
$ok("POST with the session's token passes the gate (reaches the provider check: {$r['body']})", $r['code'] === 400 && str_contains($r['body'], 'Stripe provider not configured'));
$r = $run($s, ['create_stripe_checkout' => '', 'csrf_token' => 'tok-abc'], [], 'GET');
$ok('the token in the query string over GET is still refused (POST only)', $r['code'] === 405);

// stripe_save_card: needs the one-time state from its own return URL
$r = $run($s, ['stripe_save_card' => '', 'session_id' => 'cs_x']);
$ok("stripe_save_card with no state is refused before Stripe is contacted ({$r['alert']})", str_contains($r['alert'], 'not valid any more'));
$r = $run($s, ['stripe_save_card' => '', 'session_id' => 'cs_x', 'state' => 'guess']);
$ok('stripe_save_card with a guessed state is refused', str_contains($r['alert'], 'not valid any more'));
$s2 = $s; $s2['stripe_setup_states'] = ['aaaa1111', 'bbbb2222'];
$r = $run($s2, ['stripe_save_card' => '', 'session_id' => 'cs_x', 'state' => 'bbbb2222']);
$ok("stripe_save_card with a state this session was given passes the gate ({$r['alert']}) and the state is consumed", str_contains($r['alert'], 'Stripe provider not configured') && $r['states'] === 1);
$ok('create_stripe_checkout stores a one-time state in the return URL it gives Stripe', (bool) preg_match('/stripe_setup_states.*return_url = "https:\/\/\$config_base_url\/client\/post\.php\?stripe_save_card&state=\$setup_state&session_id=/s', (string) file_get_contents($root . '/client/post.php')));
foreach (['js/autopay_setup_stripe.js', 'agent/js/autopay_setup_stripe.js'] as $js) {
    $src = (string) file_get_contents("$root/$js");
    $ok("$js sends the CSRF token in a POST body", str_contains($src, 'method: "POST"') && str_contains($src, 'csrf_token') && str_contains($src, 'stripe_csrf_token'));
}
$ok('the saved-payment-methods page renders the token input the script reads', str_contains((string) file_get_contents($root . '/client/saved_payment_methods.php'), 'id="stripe_csrf_token"'));
exit($fail ? 1 : 0);
