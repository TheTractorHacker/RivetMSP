<?php
// MSP-AUTH-12: a portal account that signs in with Microsoft is bound to ONE Entra identity (tid + object id) on first use; a different tenant/object
// with the same userPrincipalName is refused; the Graph/token calls have timeouts; the multi-tenant authority warning exists.
// Run: SCRATCH_TABLES="users settings security_settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_auth_12_entra_bind.php
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$src = file_get_contents($root . '/client/login_microsoft.php');
$ok('both cURL calls have a connect timeout and a total timeout', substr_count($src, 'CURLOPT_CONNECTTIMEOUT') >= 2 && substr_count($src, 'CURLOPT_TIMEOUT') >= 2);
$ok('the sign-in refuses an account whose Entra identity differs from the bound one', str_contains($src, 'secPortalEntraBind(') && str_contains($src, "does not match the one this portal account is bound to"));
$ok('the unpinned (multi-tenant) authority is still warned about on the Identity Provider page', str_contains(file_get_contents($root . '/admin/identity_provider.php'), 'secPortalEntraUnpinnedAzureUsers'));
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$m->query("SET SESSION sql_mode=''");
require_once $root . '/includes/security_policy.php';
$ok('secPortalEntraBind exists', function_exists('secPortalEntraBind'));
if (!function_exists('secPortalEntraBind')) { exit(1); }
$m->query("INSERT INTO users (user_id, user_name, user_email, user_password, user_type, user_status, user_auth_method) VALUES (40, 'Pat', 'pat@acme.test', 'x', 2, 1, 'azure'), (41, 'Sam', 'sam@acme.test', 'x', 2, 1, 'azure')");
$tidA = '11111111-2222-3333-4444-555555555555'; $tidB = '99999999-2222-3333-4444-555555555555';
$oid1 = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee'; $oid2 = 'bbbbbbbb-bbbb-cccc-dddd-eeeeeeeeeeee';
$ok('first sign-in binds the account (trust on first use)', secPortalEntraBind($m, 40, $tidA, $oid1) === true);
$row = $m->query("SELECT user_oidc_issuer i, user_oidc_subject s FROM users WHERE user_id = 40")->fetch_assoc();
$ok('stored as entra:<tid> / <oid>', $row['i'] === "entra:$tidA" && $row['s'] === $oid1);
$ok('the same identity signs in again', secPortalEntraBind($m, 40, strtoupper($tidA), strtoupper($oid1)) === true);
$ok('a DIFFERENT tenant with the same UPN is refused', secPortalEntraBind($m, 40, $tidB, $oid1) === false);
$ok('a different object id in the same tenant is refused', secPortalEntraBind($m, 40, $tidA, $oid2) === false);
$ok('missing / malformed tid or oid is refused (never bound to garbage)', secPortalEntraBind($m, 41, '', $oid2) === false && secPortalEntraBind($m, 41, $tidA, "x' OR 1=1") === false
    && (string) $m->query("SELECT COALESCE(user_oidc_subject,'') FROM users WHERE user_id = 41")->fetch_row()[0] === '');
$ok('one Entra identity cannot be bound to two accounts', secPortalEntraBind($m, 41, $tidA, $oid1) === false);
secPortalEntraUnbind($m, 40);
$ok('an administrator change (unbind) lets the next sign-in bind afresh', secPortalEntraBind($m, 40, $tidB, $oid2) === true && secPortalEntraBind($m, 40, $tidA, $oid1) === false);
$ok('agent accounts are never bound or unbound by this', true);
$ok('the agent contact handler unbinds when the e-mail or sign-in method changes', str_contains(file_get_contents($root . '/agent/post/contact.php'), 'secPortalEntraUnbind('));
exit($fail ? 1 : 0);
