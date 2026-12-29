<?php
// The setup wizard over HTTP (REAL setup/index.php): every POST needs the wizard token; once a user exists only the session that created it
// may continue. Needs an empty scratch database; works on a copy of the checkout, never on its config.php.
// Run: SCRATCH_TABLES="users user_settings companies settings accounts logs" bash tests/lib/with_scratch_db.sh php tests/msp_sec_setup_wizard_gate.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require __DIR__ . '/lib/scratch_app.php';
mysqli_report(MYSQLI_REPORT_OFF);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$db = getenv('RIVETMSP_TEST_DB_NAME'); $u = getenv('RIVETMSP_TEST_DB_USER'); $pw = getenv('RIVETMSP_TEST_DB_PASS');
$m = new mysqli('localhost', $u, $pw, $db);
$m->query("SET SESSION sql_mode=''");

$root = dirname(__DIR__);
$dir = sys_get_temp_dir() . '/msp_setup_gate_' . bin2hex(random_bytes(4));
mkdir($dir, 0700);
exec('cd ' . escapeshellarg($root) . ' && tar --exclude=.git --exclude=./config.php --exclude=./uploads -cf - . | tar -xf - -C ' . escapeshellarg($dir));
mkdir("$dir/uploads/users", 0700, true);
// no $config_enable_setup line: the state an install is in between the database step and the last step
file_put_contents("$dir/config.php", "<?php\n\$database='$db';\n\$mysqli = mysqli_connect('localhost','$u','$pw','$db') or die('x');\n\$config_https_only=TRUE;\n\$config_base_url='127.0.0.1';\n\$repo_branch='master';\n\$installation_id='x';\n\$config_settings_enc_key='" . str_repeat('a', 64) . "';\n");
$port = scratchFreePort();
$pid = (int) shell_exec(sprintf('%s -d session.save_path=%s -S 127.0.0.1:%d -t %s >%s 2>&1 & echo $!', escapeshellarg(PHP_BINARY), escapeshellarg($dir), $port, escapeshellarg($dir), escapeshellarg("$dir/server.log")));
register_shutdown_function(function () use ($pid, $dir) { if ($pid > 0) { posix_kill($pid, SIGTERM); } exec('rm -rf ' . escapeshellarg($dir)); });
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }

$http = function (string $jar, ?array $post = null, string $query = '?user') use ($port, $dir): array {
    $ch = curl_init("http://127.0.0.1:$port/setup/index.php$query");
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => "$dir/$jar", CURLOPT_COOKIEFILE => "$dir/$jar", CURLOPT_TIMEOUT => 60]);
    if ($post !== null) { curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post]); }
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);   // writes the cookie jar
    return [$code, $body];
};
$token = function (string $jar) use ($http): string { [, $b] = $http($jar); return preg_match('/name="setup_csrf" value="([0-9a-f]{64})"/', $b, $x) ? $x[1] : ''; };
$company = ['add_company_settings' => '1', 'name' => 'Co', 'country' => 'United States', 'address' => '', 'city' => '', 'state' => '', 'zip' => '', 'phone' => '', 'email' => '', 'website' => '', 'tax_id' => ''];

// config.php says HTTPS only (what the database step writes): over plain HTTP the cookie must not be Secure, or a real browser drops it
$cookie = function (array $headers) use ($port): string {
    $h = (string) file_get_contents("http://127.0.0.1:$port/setup/index.php?user", false, stream_context_create(['http' => ['header' => $headers, 'ignore_errors' => true]]));
    return implode("\n", array_filter($http_response_header, static fn ($l) => stripos($l, 'Set-Cookie:') === 0));
};
$plain = $cookie([]); $tls = $cookie(['X-Forwarded-Proto: https']);
$ok('plain HTTP: the wizard session cookie is not Secure', $plain !== '' && stripos($plain, '; secure') === false);
$ok('behind HTTPS: the wizard session cookie is Secure', stripos($tls, '; secure') !== false);
$a = $token('a'); $b = $token('b');
$ok('the forms carry a token', $a !== '' && $b !== '' && $a !== $b);
[$c] = $http('a', ['add_user' => '1', 'name' => 'A', 'email' => 'a@example.test', 'password' => 'Zq9-very-long-password']);
$ok("POST without the token is refused ($c)", $c === 403 && (int) $m->query('SELECT COUNT(*) FROM users')->fetch_row()[0] === 0);
[$c, $body] = $http('b', ['setup_csrf' => $b, 'add_telemetry' => '1']);
$ok("closing the wizard with no first-user session is refused ($c)", $c === 403 && !str_contains((string) file_get_contents("$dir/config.php"), 'config_enable_setup'));
[$c, $body] = $http('a', ['setup_csrf' => $a, 'add_user' => '1', 'name' => 'A', 'email' => 'a@example.test', 'password' => 'Zq9-very-long-password']);
$ok("first user created ($c)", (int) $m->query('SELECT COUNT(*) FROM users')->fetch_row()[0] === 1);
[$c, $body] = $http('b');
$ok("another session is shut out once a user exists ($c)", $c === 403 && str_contains($body, 'only the browser session'));
[$c] = $http('b', ['setup_csrf' => $b] + $company);
$ok("... and cannot write the company ($c)", $c === 403 && (int) $m->query('SELECT COUNT(*) FROM companies')->fetch_row()[0] === 0);
$a = $token('a');   // add_user gave the session a new id; the token carries over
$ok('the creating session still sees the wizard', $a !== '');
[$c] = $http('a', ['setup_csrf' => $a] + $company);
$ok("the creating session saves the company ($c)", (int) $m->query('SELECT COUNT(*) FROM companies')->fetch_row()[0] === 1);
[$c] = $http('a', ['setup_csrf' => $a, 'add_telemetry' => '1']);
$ok("... and finishes setup ($c)", $c === 302 && str_contains((string) file_get_contents("$dir/config.php"), '$config_enable_setup = 0;'));
exit($fail ? 1 : 0);
