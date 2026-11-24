<?php
// RT1121-R7 data lane: local-use NAT64 (64:ff9b:1::/48) judged under every RFC 6052 layout; run_suite / with_scratch_db hardening (see the second half).
// Run: php tests/msp_rt1121_r7_data_1.php
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/vendor/autoload.php';
require_once $root . '/includes/net_guards.php';
$never = fn (string $ip) => rivetOutboundIpNeverAllowed($ip);
$ok('/48 layout, non-zero suffix: 64:ff9b:1:a9fe:a9:fe00:100:: is refused', $never('64:ff9b:1:a9fe:a9:fe00:100::'));
$ok('/48 layout, non-zero u octet: 64:ff9b:1:a9fe:ffa9:fe00:: is refused', $never('64:ff9b:1:a9fe:ffa9:fe00::'));
$ok('/56 layout of 169.254.169.254 is refused', $never('64:ff9b:1:a9:fe:a9fe::'));
$ok('/64 layout of 168.63.129.16 (Azure wire server) is refused', $never('64:ff9b:1:0:a8:3f81:1000:0'));
$ok('/56 layout of 100.100.100.200 (Alibaba) is refused', $never('64:ff9b:1:64:64:64c8::'));
$ok('/96 layout of 169.254.169.254 is still refused', $never('64:ff9b:1::a9fe:a9fe'));
$ok('64:ff9b:1:: (all-zero reading) is not read as 0.0.0.0', !in_array('0.0.0.0', rivetOutboundIpCandidates('64:ff9b:1::'), true));
$ok('a correctly encoded public address is still allowed (/48 and /96)', !$never('64:ff9b:1:3412:1:100::') && !$never('64:ff9b:1::34d8:101'));
$ok('a /96 sub-prefix (64:ff9b:1:e000::/96) is not read as 224.0.0.0', !$never('64:ff9b:1:e000:0:0:3412:101'));

// ---- harness: run_suite.sh fails closed; the host key ring is refused by canonical path
$sock = (string) getenv('RIVETMSP_PRIVATE_SOCKET');
if ($sock === '' || !is_readable(dirname($sock))) { echo "note: no private socket, harness checks skipped\n"; exit($fail ? 1 : 0); }
$tmp = sys_get_temp_dir() . '/r7h_' . bin2hex(random_bytes(4));
mkdir("$tmp/tests/lib", 0777, true);
foreach (['run_suite.sh', 'with_scratch_db.sh'] as $f) { copy("$root/tests/lib/$f", "$tmp/tests/lib/$f"); }
file_put_contents("$tmp/tests/msp_r7fail.php", "<?php\n// Run: php tests/msp_r7fail.php\nexit(1);\n");
file_put_contents("$tmp/tests/msp_r7pass.php", "<?php\n// Run: php tests/msp_r7pass.php\nexit(0);\n");
file_put_contents("$tmp/tests/msp_r7env.php", "<?php\n// Run: php tests/msp_r7env.php\nexit(78);\n");
$env = 'RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' RIVETMSP_KEYFILE=/nonexistent/k.json ';
$run = function (string $pat, string $extra = '') use ($tmp, $env): array { $o = []; exec("cd " . escapeshellarg($tmp) . " && $extra{$env}bash tests/lib/run_suite.sh $pat 2>&1", $o, $rc); return [$rc, implode("\n", $o)]; };
mkdir("$tmp/ro", 0555);
[$rc, $o] = $run('tests/msp_r7fail.php', 'RIVET_SUITE_OUT=' . escapeshellarg("$tmp/ro") . ' ');
$ok('a failing test with an unwritable output directory is still red (exit 1, counted)', $rc === 1 && str_contains($o, 'SUITE: 1 tests, 1 failed'));
[$rc, $o] = $run('tests/msp_r7nomatch_*.php');
$ok('a pattern that runs no test is not green', $rc === 1 && str_contains($o, 'SUITE: 0 tests'));
[$rc, $o] = $run('tests/msp_r7env.php');
$ok('rc 78 is reported as an environment failure, apart from failures, and is not green', $rc === 1 && str_contains($o, '1 environment failures') && str_contains($o, ' 0 failed'));
[$rc, $o] = $run('tests/msp_r7pass.php');
$ok('a passing test is green', $rc === 0 && str_contains($o, 'SUITE: 1 tests, 0 failed'));
foreach (['/etc//rivetmsp/keys.json', '/etc/rivetmsp/../rivetmsp/keys.json'] as $kf) {
    $o = []; exec('RIVETMSP_KEYFILE=' . escapeshellarg($kf) . ' RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' bash ' . escapeshellarg("$tmp/tests/lib/with_scratch_db.sh") . ' echo RAN 2>&1', $o, $rc);
    $ok("with_scratch_db refuses $kf (canonical path)", $rc === 2 && !in_array('RAN', $o, true));
    $o = []; exec('RIVETMSP_KEYFILE=' . escapeshellarg($kf) . ' RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' bash ' . escapeshellarg("$tmp/tests/lib/run_suite.sh") . ' tests/msp_r7pass.php 2>&1', $o, $rc);
    $ok("run_suite refuses $kf (canonical path)", $rc === 2);
}
$link = "$tmp/ring-link.json";
if (@symlink('/etc/rivetmsp/keys.json', $link)) {
    $o = []; exec('RIVETMSP_KEYFILE=' . escapeshellarg($link) . ' RIVETMSP_PRIVATE_SOCKET=' . escapeshellarg($sock) . ' bash ' . escapeshellarg("$tmp/tests/lib/with_scratch_db.sh") . ' echo RAN 2>&1', $o, $rc);
    $ok('with_scratch_db refuses a symlink to the host ring', $rc === 2 && !in_array('RAN', $o, true));
}
$sx = (string) file_get_contents("$root/tests/msp_ds2_172.php");
$ok('msp_ds2_172: the setup child gets RIVETMSP_KEYFILE in its explicit environment', str_contains($sx, "'RIVETMSP_KEYFILE'"));
chmod("$tmp/ro", 0755);
shell_exec('rm -rf ' . escapeshellarg($tmp));
exit($fail ? 1 : 0);
