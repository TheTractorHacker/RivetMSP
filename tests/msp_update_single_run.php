<?php
// One update at a time across Update Database, Update App and update_cli.php. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_update_single_run.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
set_time_limit(120);
require_once dirname(__DIR__) . '/includes/update_lock.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''");
$conn = static fn (): mysqli => new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$dir = $app['dir']; $run = sys_get_temp_dir() . '/upd_run_' . bin2hex(random_bytes(4)); mkdir($run); @mkdir("$dir/uploads");

$a = $conn(); $b = $conn();
$ok('the first run gets the lock', rivetUpdateLockTake($a, $dir, false, $run) === '');
$msg = rivetUpdateLockTake($b, $dir, false, $run);
$ok("the second is told when the first started [$msg]", preg_match('/already running, started at \d{4}-\d\d-\d\d \d\d:\d\d/', $msg) === 1);
$ok('looking without taking says the same', (rivetUpdateBusy($b, $dir, $run) ?? '') === $msg);
$a->close();
$ok('the lock goes with the connection that held it', rivetUpdateLockTake($b, $dir, false, $run) === '');
$b->close();

$note = rivetUpdateRootNote($dir, $run);
$stat = (string) file_get_contents('/proc/self/stat');
$start = preg_split('/\s+/', trim(substr($stat, strrpos($stat, ')') + 1)))[19];
file_put_contents($note, getmypid() . " $start " . time() . "\n");
$c = $conn();
$ok('a running root update blocks the web side', str_contains(rivetUpdateLockTake($c, $dir, false, $run), 'already running'));
$ok('the steps of that root update itself go ahead', rivetUpdateLockTake($c, $dir, true, $run) === '');
$c->close();
file_put_contents($note, "999999999 1 " . time() . "\n");
$c = $conn();
$ok('the note of a finished or killed update is ignored', rivetUpdateLockTake($c, $dir, false, $run) === '');
$c->close(); @unlink($note);

// the start-time file sits in web-writable uploads/: a named pipe or a link there must not hang or mislead the check
$since = rivetUpdateSinceFile($dir); @unlink($since); $h = $conn(); rivetUpdateLockTake($h, $dir, false, $run); @unlink($since); posix_mkfifo($since, 0666);
$d2 = $conn(); $t0 = microtime(true); $msg = (string) rivetUpdateBusy($d2, $dir, $run);
$ok('a named pipe there neither hangs the check nor gives a time', microtime(true) - $t0 < 2 && $msg === 'An update is already running. Nothing was done.');
unlink($since); $d2->close(); $h->close();

// update_cli.php and the browser's Update Database, with a database step waiting and another run holding the lock
$version = static fn (): string => (string) $m->query('SELECT config_current_database_version FROM settings WHERE company_id = 1')->fetch_row()[0];
$m->query("UPDATE settings SET config_current_database_version = '2.6.1' WHERE company_id = 1");
$holder = $conn(); $ok('another run holds the lock', rivetUpdateLockTake($holder, $dir, false) === '');
$cli = static function (string $args) use ($dir): array { $out = []; $rc = 1; exec('cd ' . escapeshellarg("$dir/scripts") . ' && ' . escapeshellarg(PHP_BINARY) . " update_cli.php $args 2>&1", $out, $rc); return [$rc, implode("\n", $out)]; };
foreach (['--update_db', '--update', '--lock_check'] as $args) {
    [$rc, $out] = $cli($args);
    $ok("update_cli $args is refused and does nothing [$rc]", $rc === 4 && str_contains($out, 'already running') && $version() === '2.6.1');
}
$pw = 'Correct-Horse-9-Battery';
$m->query("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$id = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $id");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
[, , $page] = scratchHttp($app, 'GET', '/admin/update.php', null, 'ada');
preg_match('/post\.php\?update&csrf_token=([^"&]+)/', $page, $t) || preg_match('/csrf_token"? *(?:value=|content=)"([^"]+)"/', $page, $t) || preg_match('/csrf_token=([A-Za-z0-9%_-]{16,})/', $page, $t);
foreach (['update_db', 'update'] as $what) {
    scratchHttp($app, 'GET', "/admin/post.php?$what&csrf_token=" . ($t[1] ?? '') . '&no_backup=1', null, 'ada', '127.0.0.1', ["Referer: {$app['base']}/admin/update.php"]);
    [, , $after] = scratchHttp($app, 'GET', '/admin/update.php', null, 'ada');
    $ok("the browser's $what is refused with the message and does nothing", str_contains($after, 'already running, started at') && $version() === '2.6.1');
}
$holder->close();
array_map('unlink', glob("$run/*") ?: []); rmdir($run);
echo $fail ? "\n$fail FAILED\n" : "\nALL OK\n";
exit($fail ? 1 : 0);
