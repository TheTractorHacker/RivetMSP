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
exit($fail ? 1 : 0);
