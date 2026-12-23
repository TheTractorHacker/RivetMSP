<?php
declare(strict_types=1);
// Update App on a server too slow for git: every time limit that is hit must say so in plain words, and nothing may change.
// A stand-in "git" early in PATH delays one command at a time. Temporary repositories only, no database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
define('UPDATE_CHECK_GIT_SECONDS', 1);
define('UPDATE_FETCH_SECONDS', 1);
require_once __DIR__ . '/../includes/release_channel.php';
require_once __DIR__ . '/../includes/update_checks.php';
$fail = 0;
$ok = function (string $n, bool $c, string $got = '') use (&$fail): void { echo ($c ? 'ok   ' : 'FAIL ') . $n . (!$c && $got !== '' ? "  [$got]" : '') . "\n"; $fail += $c ? 0 : 1; };

$root = sys_get_temp_dir() . '/gitslow_' . bin2hex(random_bytes(4));
mkdir($root . '/bin', 0700, true);
$real = trim((string) shell_exec('command -v git'));
$mode = $root . '/mode';
file_put_contents($root . '/bin/git', "#!/bin/sh\nslow=\$(cat " . escapeshellarg($mode) . " 2>/dev/null)\nfor a in \"\$@\"; do [ -n \"\$slow\" ] && [ \"\$a\" = \"\$slow\" ] && exec sleep 5; done\nexec " . escapeshellarg($real) . " \"\$@\"\n");
chmod($root . '/bin/git', 0700);
$git = static function (string $dir, string $args) use ($real): void {
    exec(escapeshellarg($real) . ' -C ' . escapeshellarg($dir) . ' -c user.name=t -c user.email=t@example.test -c init.defaultBranch=master ' . $args . ' 2>&1', $o, $rc);
    if ($rc !== 0) { fwrite(STDERR, "test setup: git $args failed: " . implode(' ', $o) . "\n"); exit(2); }
};
$server = $root . '/server'; mkdir($server);
$git($server, 'init -q');
file_put_contents($server . '/a.txt', "one\n");
$git($server, 'add a.txt'); $git($server, 'commit -qm one');
$app = $root . '/app';
$git($root, 'clone -q ' . escapeshellarg($server) . ' ' . escapeshellarg($app));
$git($app, 'remote add ' . RELEASE_REMOTE . ' ' . escapeshellarg($server));
$git($app, 'fetch -q ' . RELEASE_REMOTE);
file_put_contents($server . '/a.txt', "two\n");
$git($server, 'commit -qam two');
putenv('PATH=' . $root . '/bin:' . getenv('PATH'));
$slow = static function (string $what) use ($mode): void { file_put_contents($mode, $what); };
$head = static fn(): string => trim((string) shell_exec(escapeshellarg($real) . ' -C ' . escapeshellarg($app) . ' rev-parse HEAD'));
$before = $head();
$find = static function (array $checks, string $id): ?array { foreach ($checks as $c) { if ($c['id'] === $id) { return $c; } } return null; };
$plain = static fn(string $m): bool => str_contains($m, 'The server was too slow') && str_contains($m, 'Nothing was changed');

$slow('');
$usual = array_column(array_filter(updateChecks($app), static fn($x) => $x['status'] === 'fail'), 'id');   // e.g. no vendor/ in this toy repository
foreach (['rev-parse', 'status', '--version'] as $cmd) {
    $slow($cmd);
    $checks = updateChecks($app);
    $c = $find($checks, 'slow');
    $ok("Checks: slow git $cmd is reported as a slow server", $c !== null && $c['status'] === 'fail' && $plain($c['detail']), (string) json_encode($checks));
    $bad = array_filter($checks, static fn($x) => $x['status'] === 'fail' && $x['id'] !== 'slow' && !in_array($x['id'], $usual, true));
    $ok("Checks: and blames nothing else for it ($cmd)", $bad === [], (string) json_encode(array_values($bad)));
}
$slow('');
$ok('Checks: no slow line on a normal server', $find(updateChecks($app), 'slow') === null);

foreach ([false, true] as $force) {
    $slow('fetch');
    $r = releaseApplyUpdate($app, 'production', $force);
    $label = $force ? 'force update' : 'update';
    $ok("$label: a fetch that hits the limit says so", !$r['ok'] && $plain($r['message']) && str_contains($r['message'], 'within 1 seconds'), $r['message']);
    $ok("$label: and changes nothing", $head() === $before);
}

// a fetch that fails must stop there, or a force update resets to the old refs and reports success
$slow('');
$git($app, 'remote set-url ' . RELEASE_REMOTE . ' ' . escapeshellarg($root . '/gone'));
$r = releaseApplyUpdate($app, 'production', true);
$ok('force update with an unreachable source is not a success', !$r['ok'] && str_contains($r['message'], 'gone') && $head() === $before, $r['message']);
$git($app, 'remote set-url ' . RELEASE_REMOTE . ' ' . escapeshellarg($server));

// the file-changing step is never run under a time limit: killing it half way would leave a mixed tree
$slow('pull');
$r = releaseApplyUpdate($app, 'production', false);
$ok('after the fetch no second trip to the server is needed', $r['ok'] && $head() !== $before, $r['message']);

$src = (string) file_get_contents(__DIR__ . '/../admin/post/update.php');
$ok('the button stops on a slow server', str_contains($src, "'treewrite', 'slow'"));
$ok('both buttons finish even when the web server stops waiting', substr_count($src, 'ignore_user_abort(true)') >= 2);
$ok('an unreadable byte cannot blank the message', !preg_match('/htmlspecialchars\(substr\(\$update\[\'message\'\], 0, 400\), ENT_QUOTES\)/', $src));
$ok('with other users\' processes hidden, "no git running" is not believed', str_contains((string) file_get_contents(__DIR__ . '/../includes/release_channel.php'), "/proc/1/comm"));

$done = strpos($src, 'The database already matches the installed version ');
$ok('Update Database with nothing to apply does not claim a successful update', $done !== false && $done < strpos($src, 'Database structure update successful'));

// tracked files under vendor/ and plugins/vendor/ that an install rewrote are put back and named; nothing else is touched
foreach (['vendor/composer', 'plugins/vendor/x'] as $d) { mkdir($server . '/' . $d, 0700, true); }
foreach (['vendor/autoload.php', 'vendor/composer/installed.php', 'plugins/vendor/x/y.php', 'mine.txt'] as $f) { file_put_contents($server . '/' . $f, "released\n"); }
$git($server, 'add -A'); $git($server, 'commit -qm vendor');
$r = releaseApplyUpdate($app, 'production', false);
foreach (['vendor/autoload.php', 'vendor/composer/installed.php', 'plugins/vendor/x/y.php', 'mine.txt'] as $f) { file_put_contents($app . '/' . $f, "local\n"); }
file_put_contents($server . '/vendor/autoload.php', "newer\n"); $git($server, 'commit -qam newer');
$r = releaseApplyUpdate($app, 'production', false);
$ok('a rewritten vendor/autoload.php does not stop the update', $r['ok'] && file_get_contents($app . '/vendor/autoload.php') === "newer\n", $r['message']);
$restored = $r['restored'] ?? [];
sort($restored);
$ok('and the restored files are named', $restored === ['plugins/vendor/x/y.php', 'vendor/autoload.php', 'vendor/composer/installed.php'], implode(',', $restored));
$ok('a change outside vendor/ is left alone', file_get_contents($app . '/mine.txt') === "local\n");

exec('rm -rf ' . escapeshellarg($root));
exit($fail ? 1 : 0);
