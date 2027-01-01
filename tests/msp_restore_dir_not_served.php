<?php
// The Docker restore flow keeps the backup and its passphrase file in ./restore/, which is inside the web root (the checkout). None of the shipped
// web server rules may serve it, nor /.env. Run: php tests/msp_restore_dir_not_served.php
require __DIR__ . '/lib/throwaway_nginx.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);

preg_match('/RedirectMatch 404 (\S+)/', file_get_contents("$root/.htaccess"), $m);
foreach (['/restore/passphrase', '/restore/backup-x.tar.gz.enc', '/restore'] as $p) { $ok(".htaccess blocks $p", preg_match('#' . str_replace('#', '\#', $m[1]) . '#', $p) === 1); }

$files = ['restore/passphrase' => 'dummy', 'restore/backup-x.tar.gz.enc' => 'dummy', '.env' => 'dummy', 'img/a.txt' => 'dummy'];
foreach (['docker', 'deploy'] as $variant) {
    throwaway_nginx($variant, $files, function (callable $code) use ($ok, $variant) {
        foreach (['/restore/passphrase', '/restore/backup-x.tar.gz.enc', '/restore/', '/restore', '//restore/passphrase', '/%72estore/passphrase', '/.env'] as $p) {
            $c = $code($p);
            $ok("$variant nginx refuses $p (got $c)", $c === 404 || $c === 403);
        }
        $ok("$variant nginx still serves an ordinary file", $code('/img/a.txt') === 200);
    });
}
exit($fail + ($GLOBALS['nginx_fail'] ?? 0) > 0 ? 1 : 0);
