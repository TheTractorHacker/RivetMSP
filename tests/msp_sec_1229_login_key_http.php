<?php
// Security review 2026-12-29: a required login key that cannot be read (lost key file) must not be satisfied by an empty ?key=,
// and there is a command-line way back in. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_sec_1229_login_key_http.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$pw = 'Correct-Horse-9-Battery';
scratchMkUser($app, 'Staff', 'staff@scratch.test', $pw);
$lost = 'v3:gone:' . base64_encode(str_repeat('x', 48));   // sealed with a key the key file does not hold
$m->query("UPDATE settings SET config_login_key_required = 1, config_login_key_secret = '$lost' WHERE company_id = 1");

$signedIn = function (string $jar, string $query) use (&$app, $pw): bool {
    scratchHttp($app, 'POST', "/login.php$query", ['login' => 1, 'email' => 'staff@scratch.test', 'password' => $pw], $jar);
    [$s] = scratchHttp($app, 'GET', '/agent/user/user_details.php', null, $jar);

    return $s === 200;
};
$ok('empty key is refused when the stored key cannot be read', !$signedIn('a', '?key='));
$ok('no key is refused too', !$signedIn('b', ''));

exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($app['dir'] . '/scripts/login_key_off.php') . ' 2>&1', $out, $rc);
$ok('the command-line switch succeeds', $rc === 0 && (int) $m->query('SELECT config_login_key_required FROM settings')->fetch_row()[0] === 0);
$ok('the stored key is kept', $m->query('SELECT config_login_key_secret FROM settings')->fetch_row()[0] === $lost);
$ok('staff can sign in again', $signedIn('c', ''));
if ($fail) { echo implode("\n", $out), "\n"; }

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
