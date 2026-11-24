<?php
// RT1121-R2 DATA lane (MSP-DATA-3 residuals): upload directories get an index file (no autoindex listing), expense/contract names are 128-bit random.
// Run: php tests/msp_rt1121_r2_data_3_uploads.php   (no database)
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);
$src = file_get_contents($root . '/functions.php');
preg_match('/function mkdirMissing\(\$dir\) \{.*?\n\}\n/s', $src, $m);
eval($m[0]);
$d = sys_get_temp_dir() . '/r2d3_' . bin2hex(random_bytes(3));
mkdirMissing($d);
$ok('mkdirMissing creates the directory with a 403 index.php', is_dir($d) && is_file("$d/index.php") && str_contains(file_get_contents("$d/index.php"), 'http_response_code(403)'));
mkdirMissing($d);   // idempotent, also repairs a legacy directory without one
@unlink("$d/index.php"); mkdirMissing($d);
$ok('a pre-existing directory without an index gets one on the next use', is_file("$d/index.php"));
@unlink("$d/index.php"); @rmdir($d);
$ok('expense receipts via the API use 128 random bits and no timestamp', str_contains(file_get_contents($root . '/api/v1/expenses.php'), "\$filename = bin2hex(random_bytes(16)) . '.' . \$ext;"));
$ok('contract documents use 128 random bits', str_contains(file_get_contents($root . '/agent/post/contract.php'), "\$stored   = bin2hex(random_bytes(16)) . '.' . \$ext;"));
$ok('contract upload dir gets an index file', str_contains(file_get_contents($root . '/agent/post/contract.php'), '$upload_dir/index.php'));
foreach (['.htaccess', 'uploads/.htaccess'] as $f) {
    $ok("$f: Options -Indexes", (bool) preg_match('/^Options\s+.*-Indexes/m', file_get_contents("$root/$f")));
}
exit($fail ? 1 : 0);
