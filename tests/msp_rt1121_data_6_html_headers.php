<?php
// MSP-DATA-6 (red team 2026-11-21): the two HTML responses that sent no frame protection now do (CSP frame-ancestors + X-Frame-Options).
// Source-level plus a real render of the API docs page in a child PHP process. Run: php tests/msp_rt1121_data_6_html_headers.php
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
foreach (['api/v1/docs.php', 'admin/compliance_report.php', 'agent/client_compliance_report.php'] as $f) {
    $s = file_get_contents("$root/$f");
    $ok("$f: CSP carries frame-ancestors 'none'", (bool) preg_match('/Content-Security-Policy: default-src \'none\'; style-src \'unsafe-inline\'; frame-ancestors \'none\'/', $s));
    $ok("$f: X-Frame-Options DENY", str_contains($s, "header('X-Frame-Options: DENY')"));
}
$ok('api/v1/docs.php: nosniff', str_contains(file_get_contents("$root/api/v1/docs.php"), "header('X-Content-Type-Options: nosniff')"));
// real render: headers as PHP would send them
// CLI cannot report headers_list(), so serve the real page with PHP's built-in server and read the response headers
require_once __DIR__ . '/lib/scratch_app.php';
$port = scratchFreePort(); $doc = sys_get_temp_dir() . '/rt1121_h6_' . bin2hex(random_bytes(3)); mkdir($doc);
file_put_contents("$doc/r.php", "<?php define('FROM_API', 1); require " . var_export($root . '/api/v1/docs.php', true) . ';');
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $doc], [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
for ($i = 0; $i < 100 && !@fsockopen('127.0.0.1', $port); $i++) { usleep(100000); }   // RT1121-R5: wait until the server is up (was a fixed 600 ms)
$ch = curl_init("http://127.0.0.1:$port/r.php"); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_TIMEOUT => 10]);
$resp = (string) curl_exec($ch); curl_close($ch);
proc_terminate($proc); proc_close($proc); @unlink("$doc/r.php"); @rmdir($doc);
$ok('rendered docs page sent a CSP with frame-ancestors', (bool) preg_match('/^Content-Security-Policy:.*frame-ancestors \'none\'/mi', $resp));
$ok('rendered docs page sent X-Frame-Options: DENY and nosniff', (bool) preg_match('/^X-Frame-Options: DENY/mi', $resp) && (bool) preg_match('/^X-Content-Type-Options: nosniff/mi', $resp));
$ok('rendered docs page still has its content (inline CSS only, so the strict CSP costs nothing)', str_contains($resp, '<style>') && !preg_match('/<script/i', $resp));
$ok('agent/client_compliance_report.php: nosniff', str_contains(file_get_contents("$root/agent/client_compliance_report.php"), "header('X-Content-Type-Options: nosniff')"));
// RT1121-R2: the statically served openapi.yaml carries nosniff too (nginx template, docker nginx, Apache). RT1121-R3: in docker nginx it comes from the server-level
// header set (an add_header in the location would REPLACE the server-level X-Frame-Options/Referrer-Policy/Permissions-Policy), so the location is empty.
$ok('openapi.yaml: nosniff on nginx template, docker nginx and Apache', (bool) preg_match('#location = /api/v1/openapi\.yaml \{[^}]*X-Content-Type-Options nosniff#', file_get_contents("$root/deploy/templates/itflow-locations.conf")) && (bool) preg_match('#^    add_header X-Content-Type-Options "nosniff" always;#m', file_get_contents("$root/docker/nginx.conf")) && (bool) preg_match('#location = /api/v1/openapi\.yaml \{\s*\}#', file_get_contents("$root/docker/nginx.conf")) && str_contains(file_get_contents("$root/api/v1/.htaccess"), 'nosniff'));
exit($fail ? 1 : 0);
