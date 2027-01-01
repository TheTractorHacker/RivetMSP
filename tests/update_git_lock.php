<?php
declare(strict_types=1);
// Update App when git itself cannot work: the page must show git's real error, and a leftover .git/index.lock (a git command
// that was cut off) must be explained with the one command that removes it. Temporary git repositories only, no database.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../includes/release_channel.php';
require_once __DIR__ . '/../includes/update_checks.php';
$fail = 0;
$ok = function (string $n, bool $c, string $got = '') use (&$fail): void { echo ($c ? 'ok   ' : 'FAIL ') . $n . (!$c && $got !== '' ? "  [$got]" : '') . "\n"; $fail += $c ? 0 : 1; };

$root = sys_get_temp_dir() . '/gitlock_' . bin2hex(random_bytes(4));
mkdir($root, 0700, true);
$git = static function (string $dir, string $args): void {
    exec('git -C ' . escapeshellarg($dir) . ' -c user.name=t -c user.email=t@example.test -c init.defaultBranch=master ' . $args . ' 2>&1', $o, $rc);
    if ($rc !== 0) { fwrite(STDERR, "test setup: git $args failed: " . implode(' ', $o) . "\n"); exit(2); }
};
$server = $root . '/server'; mkdir($server);
$git($server, 'init -q');
file_put_contents($server . '/a.txt', "one\n");
$git($server, 'add a.txt'); $git($server, 'commit -qm one');
$app = $root . '/app';
$git($root, 'clone -q ' . escapeshellarg($server) . ' ' . escapeshellarg($app));
$git($app, 'remote add ' . RELEASE_REMOTE . ' ' . escapeshellarg($server));
file_put_contents($server . '/a.txt', "two\n");
$git($server, 'commit -qam two');

$head = static fn(): string => trim((string) shell_exec('git -C ' . escapeshellarg($app) . ' rev-parse HEAD'));
$before = $head();
$lock = $app . '/.git/index.lock';
$owner = function_exists('posix_getpwuid') ? posix_getpwuid((int) fileowner($app . '/.git'))['name'] : 'www-data';
$command = 'sudo -u ' . $owner . ' rm ' . $lock;
$no_git = static fn(): bool => false;
$some_git = static fn(): bool => true;

// git's own reason, not its progress lines
$msg = releaseGitProblem(['From /srv/x', ' * branch            master     -> FETCH_HEAD', "fatal: Unable to create '/x/.git/index.lock': File exists.", '', 'Another git process seems to be running']);
$ok('the fatal line is shown, not the fetch progress', str_contains($msg, 'fatal: Unable to create') && !str_contains($msg, 'FETCH_HEAD'), $msg);
$msg = releaseGitProblem(['From /srv/x', 'error: Your local changes to the following files would be overwritten by merge:', "\ta.txt", 'Please commit your changes.', 'Aborting']);
$ok('an error keeps the file names that follow it', str_contains($msg, 'would be overwritten') && str_contains($msg, 'a.txt'), $msg);
$msg = releaseGitProblem(['something odd', 'last words']);
$ok('without fatal/error the last lines are shown', str_contains($msg, 'last words'), $msg);

// which explanation
$ok('no lock, nothing to report', releaseGitLockProblem($app, $no_git) === null);
touch($lock, time() - 3600);
$p = releaseGitLockProblem($app, $no_git);
$ok('old empty lock and no git running: the command to remove it', $p !== null && $p['stale'] && str_contains($p['message'], $command), $p['message'] ?? 'null');
$ok('and no talk of force update', $p !== null && stripos($p['message'], 'force') === false);
$p = releaseGitLockProblem($app, $some_git);
$ok('a git process is running: wait, no command', $p !== null && !$p['stale'] && !str_contains($p['message'], ' rm '), $p['message'] ?? 'null');
touch($lock, time() - 60); clearstatcache();
$p = releaseGitLockProblem($app, $no_git);
$ok('a young lock: wait, no command', $p !== null && !$p['stale'] && !str_contains($p['message'], ' rm '), $p['message'] ?? 'null');
file_put_contents($lock, 'x'); touch($lock, time() - 3600); clearstatcache();
$p = releaseGitLockProblem($app, $no_git);
$ok('a lock with content is not called removable', $p !== null && !$p['stale'] && !str_contains($p['message'], ' rm '), $p['message'] ?? 'null');

// the button
file_put_contents($lock, ''); touch($lock, time() - 3600); clearstatcache();
$r = releaseApplyUpdate($app, 'production', false);
$ok('Update App with a leftover lock changes nothing', !$r['ok'] && $head() === $before);
$ok('Update App says it is the lock', !empty($r['locked']) && str_contains($r['message'], 'index.lock'), $r['message']);
$ok('Update App never removes the lock itself', is_file($lock));
$r = releaseApplyUpdate($app, 'production', true);
$ok('force update is stopped by the lock too', !$r['ok'] && !empty($r['locked']) && $head() === $before, $r['message']);

// the Checks panel
// status 'fail' or 'warn': whether some other git program is running on this machine is not the test's to decide
$find = static function (string $id) use ($app): ?array { foreach (updateChecks($app) as $c) { if ($c['id'] === $id) { return $c; } } return null; };
$c = $find('gitlock');
$ok('Checks lists the leftover lock', $c !== null && in_array($c['status'], ['fail', 'warn'], true) && str_contains($c['fix'] . $c['detail'], 'index.lock'), json_encode($c));
unlink($lock); clearstatcache();
$c = $find('gitlock');
$ok('Checks is fine without one', $c !== null && $c['status'] === 'ok', json_encode($c));

// the page load must not write the index (that takes index.lock and can collide with a running update)
touch($app . '/a.txt', time() - 500);
$index = static fn(): string => (string) md5_file($app . '/.git/index');
$was = $index();
updateChecks($app);
$ok('loading the Checks does not rewrite the git index', $index() === $was);

// afterwards the update works
$r = releaseApplyUpdate($app, 'production', false);
$ok('without the lock the update goes through', $r['ok'] && $head() !== $before, $r['message']);

// a real local change still names git's reason
file_put_contents($server . '/a.txt', "three\n");
$git($server, 'commit -qam three');
file_put_contents($app . '/a.txt', "hand edit\n");
$r = releaseApplyUpdate($app, 'production', false);
$ok('a hand edit is reported with git\'s reason', !$r['ok'] && empty($r['locked']) && str_contains($r['message'], 'would be overwritten') && str_contains($r['message'], 'a.txt'), $r['message']);

// the page leaves "force update" out of the lock message
$src = (string) file_get_contents(__DIR__ . '/../admin/post/update.php');
$ok('the page adds no force-update advice to a locked update', (bool) preg_match('/\$update\[\'locked\'\]/', $src));

exec('rm -rf ' . escapeshellarg($root));
exit($fail ? 1 : 0);
