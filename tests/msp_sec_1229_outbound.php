<?php
// Security review 2026-12-29: integration requests judge the destination again when they are made, not only when the setting was saved.
// No database. Run: php tests/msp_sec_1229_outbound.php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/net_guards.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$run = function (string $url): array {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 3, CURLOPT_PROXY => '']);
    $allowed = rivetGuardOutboundCurl($ch);
    $body = $allowed ? false : curl_exec($ch);

    return [$allowed, $body, (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL), curl_errno($ch)];
};

foreach (['http://169.254.169.254/latest/meta-data/', 'https://[fe80::1]/api', 'http://0.0.0.0/', 'https://168.63.129.16/x', 'http://[::ffff:169.254.169.254]/'] as $url) {
    [$allowed, $body, $effective, $errno] = $run($url);
    $ok("refused: $url", !$allowed && $body === false && $errno !== 0 && str_contains($effective, 'blocked.invalid'));
}
// a LAN or local integration keeps working: the address policy of the save form is not changed here
foreach (['https://10.1.2.3:8443/api', 'http://192.168.1.10/api', 'http://127.0.0.1:8080/api', 'https://[fd00::5]/api'] as $url) {
    [$allowed, , $effective] = $run($url);
    $ok("allowed: $url", $allowed && $effective === $url);
}
// every client that talks to an administrator-entered address calls the guard before each request
foreach (['includes/ai_functions.php', 'includes/class_action1_rmm.php', 'includes/class_level_rmm.php', 'includes/class_tactical_rmm.php', 'includes/class_unifi.php', 'includes/comet.php'] as $file) {
    $src = (string) file_get_contents(__DIR__ . '/../' . $file);
    $execs = preg_match_all('/\bcurl_exec\(/', $src);
    $guards = preg_match_all('/\brivetGuardOutboundCurl\(\$ch\);\s*\n[^\n]*\bcurl_exec\(\$ch\)/', $src);
    $ok("$file guards every request ($guards of $execs)", $execs > 0 && $execs === $guards);
}

echo $fail ? "$fail FAILED\n" : "ALL PASS\n";
exit($fail ? 1 : 0);
