<?php
require_once __DIR__ . '/lib/scratch_app.php';   // RT1121-R6: scratchFreePort() (below the ephemeral range, per checkout and process)
// RT1121-R2 DATA lane (MSP-DATA-2 residuals): never-list gaps with the LAN switch on, S3 virtual-hosted bucket host, redirects not followed
// (S3, UniFi, Level), Comet guard + no reflected body, AI provider error text. Offline: IP literals and unresolvable names only.
// Run: SCRATCH_TABLES="platform_settings settings" bash tests/lib/with_scratch_db.sh php tests/msp_rt1121_r2_data_2_outbound.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';
$P = fn (string $url, bool $allow) => rivetOutboundUrlProblem($m, 's3', $url, null, false, $allow);

// ---- never-list with the LAN switch ON
foreach (['http://[fd00:ec2::254]/', 'http://100.100.100.200/', 'http://169.254.169.254/', 'http://[::169.254.169.254]/', 'http://[::a9fe:a9fe]/', 'http://[64:ff9b::a9fe:a9fe]/',
          'http://[2002:a9fe:a9fe::1]/', 'http://[::ffff:169.254.169.254]/', 'http://192.0.0.192/', 'http://168.63.129.16/', 'http://0.0.0.0/', 'http://[fe80::1]/'] as $u) {
    $ok("switch on: $u is never allowed", $P($u, true) !== null);
}
foreach (['http://10.0.0.5:9000/', 'http://192.168.1.10/'] as $u) {
    $ok("switch on: LAN $u still works", $P($u, true) === null);
}
foreach (['http://127.0.0.1:9000/', 'http://[::1]:9000/'] as $u) { $ok("switch on: loopback $u is refused", $P($u, true) !== null); }
$ok('rivetOutboundIpNeverAllowed: a plain public IPv6 and a LAN address are not never-listed', !rivetOutboundIpNeverAllowed('2606:4700::1111') && !rivetOutboundIpNeverAllowed('10.0.0.5') && !rivetOutboundIpNeverAllowed('::1'));

// ---- S3 virtual-hosted bucket host
$ok('path-style never needs the bucket host check', rivetS3VirtualHostProblem($m, 'https://s3.invalid.example', 'bkt', true) === null);
$ok('IP-literal endpoint: SDK addresses it path-style, nothing to resolve', rivetS3VirtualHostProblem($m, 'http://8.8.8.8:9000', 'bkt', false) === null);
$ok('no endpoint (AWS): not applicable', rivetS3VirtualHostProblem($m, '', 'bkt', false) === null);
$ok('virtual-hosted: the <bucket>.<host> name is vetted (an unresolvable / non-public derived host is refused)', rivetS3VirtualHostProblem($m, 'https://s3.invalid.example', 'bkt', false) !== null);
$ok('the refusal does not reflect the host', !str_contains((string) rivetS3VirtualHostProblem($m, 'https://s3.invalid.example', 'bkt', false), 'invalid.example'));
$ok('a bucket that is not DNS-compatible is addressed path-style by the SDK: not applicable', rivetS3VirtualHostProblem($m, 'https://s3.invalid.example', 'My_Bucket', false) === null);
$bk = file_get_contents($root . '/admin/post/backup.php');
$ok('save, test and the unattended upload all call the virtual-host check', substr_count($bk, 'rivetS3VirtualHostProblem(') >= 3);
$ok('the S3 client never follows redirects', str_contains($bk, "'http'                    => ['allow_redirects' => false]"));
// the real client object carries the option
$helper = substr($bk, strpos($bk, 'function backup_s3_client'), 1200);
eval('namespace {' . str_replace("require_once dirname(__DIR__, 2) . '/vendor/autoload.php';", '', substr($helper, 0, strpos($helper, "\n}\n") + 2)) . '}');
$c = backup_s3_client(['endpoint' => 'http://8.8.8.8:9000', 'region' => 'us-east-1', 'access_key' => 'a', 'secret_key' => 'b', 'path_style' => true]);
// runtime: a vetted-looking endpoint answering 302 must not be followed by the S3 client
$port0 = scratchFreePort(); $doc0 = sys_get_temp_dir() . '/r2d2s3_' . bin2hex(random_bytes(3)); mkdir($doc0);
file_put_contents("$doc0/r.php", '<?php if (str_starts_with($_SERVER["REQUEST_URI"], "/internal")) { file_put_contents(' . var_export($doc0 . '/hit', true) . ', "1"); echo "x"; exit; } header("Location: http://127.0.0.1:' . $port0 . '/internal", true, 302);');
$proc0 = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port0", '-t', $doc0, "$doc0/r.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes0);
usleep(700000);
$c = backup_s3_client(['endpoint' => "http://127.0.0.1:$port0", 'region' => 'us-east-1', 'access_key' => 'a', 'secret_key' => 'b', 'path_style' => true]);
try { $c->headBucket(['Bucket' => 'bkt']); } catch (\Throwable $e) {}
proc_terminate($proc0); proc_close($proc0);
$ok('S3 client does not follow a 302 to an internal URL', !is_file("$doc0/hit"));
@unlink("$doc0/hit"); @unlink("$doc0/r.php"); @rmdir($doc0);

// ---- redirects: UniFi and Level
foreach (['includes/class_unifi.php' => 2, 'includes/class_level_rmm.php' => 1] as $f => $n) {
    $s = file_get_contents("$root/$f");
    $ok("$f: no request follows redirects", substr_count($s, 'CURLOPT_FOLLOWLOCATION => false') >= $n && !str_contains($s, 'CURLOPT_FOLLOWLOCATION => true') && !str_contains($s, 'CURLOPT_MAXREDIRS'));
}
// runtime proof with a local server: a 302 is NOT followed by the cURL options the clients use
$port = scratchFreePort(); $doc = sys_get_temp_dir() . '/r2d2_' . bin2hex(random_bytes(3)); mkdir($doc);
file_put_contents("$doc/r.php", '<?php if (($_SERVER["REQUEST_URI"] ?? "") === "/hop") { header("Location: http://127.0.0.1:' . $port . '/internal", true, 302); exit; } echo "INTERNAL-ONLY-MARKER";');
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $doc, "$doc/r.php"], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
usleep(700000);
// the exact option block of class_level_rmm.php request(): extract and apply it
$lv = file_get_contents($root . '/includes/class_level_rmm.php');
preg_match('/curl_setopt_array\(\$ch, \[(.*?)\n        \]\);/s', $lv, $mm);
$opts = eval('return [' . str_replace(['$this->api_key'], ["'k'"], $mm[1]) . '];');
$ch = curl_init("http://127.0.0.1:$port/hop"); curl_setopt_array($ch, $opts); $raw = (string) curl_exec($ch); $st = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
proc_terminate($proc); proc_close($proc); @unlink("$doc/r.php"); @rmdir($doc);
$ok('Level request options: a 302 to an internal URL is not followed (status 302, no internal body)', $st === 302 && !str_contains($raw, 'INTERNAL-ONLY-MARKER'));

// ---- Comet
$ct = file_get_contents($root . '/admin/post/settings_comet.php');
$ok('Comet save vets the server URL (a new address must be public unless the switch is on)', str_contains($ct, "rivetOutboundUrlProblem(\$mysqli, 'comet'"));
$cm = file_get_contents($root . '/includes/comet.php');
$ok('Comet never reflects the response body or curl text', !str_contains($cm, 'substr($resp, 0, 200))') && !preg_match('/last_error\("[^"]*\$curl_err/', $cm) && !preg_match("/last_error\\([^;]*\\['Message'\\]/", $cm));
$ok('Comet page offers the LAN switch', str_contains(file_get_contents($root . '/admin/settings_integrations.php'), "rivetOutboundAllowPrivate(\$mysqli, 'comet')"));

// ---- AI provider error text
$ai = file_get_contents($root . '/includes/ai_functions.php');
$ok('aiChat does not return the provider body message', !str_contains($ai, "= \$decoded['error']['message'] ??") && str_contains($ai, 'AI provider error (HTTP'));
exit($fail ? 1 : 0);
