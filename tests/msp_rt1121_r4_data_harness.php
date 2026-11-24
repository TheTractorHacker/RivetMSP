<?php
// RT1121-R4 DATA lane: test-harness hermeticity. The runners that need a config.php in the checkout (guest/portal) share one flock-coordinated
// stub and no longer race each other; every runner is hermetic about Redis; a skipped test (rc 77) is never counted green; socket / host guards.
// Runs in a temp "checkout" (never writes config.php into this tree), so it is safe next to any other test.
// Run: php tests/msp_rt1121_r4_data_harness.php
$root = dirname(__DIR__);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
require_once $root . '/tests/lib/config_stub.php';
$tmp = sys_get_temp_dir() . '/rt_r4_harness_' . bin2hex(random_bytes(4));
mkdir($tmp);
$stub = $tmp . '/config.php';

// a child that acquires the stub, holds it for $hold ms, then reports whether it still saw its stub, and exits (removing it if last)
$childCode = '<?php require ' . var_export($root . '/tests/lib/config_stub.php', true) . '; $s = rivetConfigStubAcquire($argv[1]); usleep((int) $argv[2] * 1000); echo file_exists($s) && str_contains((string) file_get_contents($s), "RIVETMSP_TEST_CONFIG_STUB") ? "SAW" : "MISSING";';
$childFile = $tmp . '/child.php'; file_put_contents($childFile, $childCode);
$spawn = function (int $holdMs, string $dir) use ($childFile) {
    $p = proc_open([PHP_BINARY, $childFile, $dir, (string) $holdMs], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    return [$p, $pipes];
};
$procs = [];
foreach ([700, 100, 400, 50, 600, 250, 300, 150] as $i => $hold) { $procs[] = $spawn($hold, $tmp); usleep(20000 * ($i % 3)); }
$out = [];
foreach ($procs as [$p, $pipes]) { $o = stream_get_contents($pipes[1]); $e = stream_get_contents($pipes[2]); proc_close($p); $out[] = trim($o . $e); }
$ok('eight overlapping runners all keep their stub the whole time (no sibling removed it, none refused)', $out === array_fill(0, 8, 'SAW'));
$ok('the last runner out removed the stub', !file_exists($stub));

// a real config.php is refused (exit 2) and never removed
file_put_contents($stub, "<?php \$dbhost = 'real';\n");
[$p, $pipes] = $spawn(10, $tmp); $o = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]); $rc = proc_close($p);
$ok('a config.php without the marker is refused with exit 2 and left in place', $rc === 2 && str_contains($o, 'real config.php') && is_file($stub) && str_contains((string) file_get_contents($stub), "'real'"));
unlink($stub);

// the old marker-less stub of a crashed run is not "real": only OUR marker is accepted and removed, so a crash leaves a stub the next runner takes over
file_put_contents($stub, "<?php // RIVETMSP_TEST_CONFIG_STUB\n");
[$p, $pipes] = $spawn(10, $tmp); $o = trim(stream_get_contents($pipes[1])); proc_close($p);
$ok('a leftover stub with the marker is reused and then removed', $o === 'SAW' && !file_exists($stub));

// an exclusive holder (msp_ds2_172) keeps runners out until it exits
$lock = rivetConfigStubExclusive($tmp);
[$p, $pipes] = $spawn(10, $tmp); usleep(400000);
$st = proc_get_status($p);
$ok('a runner waits while a test holds the exclusive stub lock', $st['running'] === true && !file_exists($stub));
flock($lock, LOCK_UN); fclose($lock);
$o = trim(stream_get_contents($pipes[1])); proc_close($p);
$ok('...and proceeds when it lets go', $o === 'SAW');
foreach (glob($tmp . '/*') as $f) { @unlink($f); } @rmdir($tmp);
@unlink(rivetConfigStubLockPath($tmp, 'lock')); @unlink(rivetConfigStubLockPath($tmp, 'meta'));

// ---- lint: all runners use the shared helper, and every runner/launcher is hermetic about Redis
foreach (['run_guest_post.php', 'run_portal_gate.php', 'run_portal_request.php'] as $f) {
    $s = file_get_contents("$root/tests/lib/$f");
    $ok("$f: shared stub helper, no private config.php writer, scratch-DB guard", str_contains($s, "config_stub.php") && str_contains($s, 'rivetConfigStubAcquire($root)') && !str_contains($s, "file_put_contents(\$stub") && str_contains($s, 'rivetConfigStubGuardScratch()'));
}
foreach (['run_guest_post.php', 'run_portal_gate.php', 'run_portal_request.php', 'run_post_handler.php'] as $f) {
    $s = file_get_contents("$root/tests/lib/$f");
    $ok("$f: never reaches the host Redis", str_contains($s, "RIVETMSP_REDIS_HOST=127.0.0.1") && str_contains($s, 'RIVETMSP_REDIS_PORT=1') && str_contains($s, 'RIVETMSP_REDIS_ENV_FILE=/nonexistent'));
}
foreach (['with_scratch_db.sh', 'run_suite.sh'] as $f) {
    $s = file_get_contents("$root/tests/lib/$f");
    $ok("$f exports the hermetic Redis environment", str_contains($s, 'export RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=1 RIVETMSP_REDIS_ENV_FILE=/nonexistent'));
}
$sa = file_get_contents($root . '/tests/lib/scratch_app.php');
// round 5: the child is PINNED (its own scratch Redis port, or the closed port 1 when it has none), never left to resolve the default 127.0.0.1:6380 or /etc/rivetmsp/redis.env
$ok('scratch_app.php: its own php -S child is pinned to its scratch Redis (or the closed port 1), never unset', !str_contains($sa, 'env -u RIVETMSP_REDIS') && str_contains($sa, "env RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=' . (\$app['redis_port'] > 0 ? (int) \$app['redis_port'] : 1) . ' RIVETMSP_REDIS_ENV_FILE=/nonexistent"));
$ds = file_get_contents($root . '/tests/msp_ds2_172.php');
$ok('msp_ds2_172 (writes its own config.php) takes the exclusive stub lock', str_contains($ds, 'rivetConfigStubExclusive($root)'));

// ---- skips are not green
$od = file_get_contents($root . '/tests/lib/old_db_sql.php');
$ok('old_db_sql.php skips with exit code 77, not 0', str_contains($od, 'exit(77)') && !str_contains($od, 'exit(0)'));
$rs = file_get_contents($root . '/tests/lib/run_suite.sh');
$ok('run_suite.sh counts rc 77 as skipped and is red on a skip unless ALLOW_SKIP=1', str_contains($rs, "grep -c '^77 '") && str_contains($rs, 'ALLOW_SKIP') && str_contains($rs, 'skipped"'));
// run the summary logic on a fake summary
$sum = tempnam(sys_get_temp_dir(), 'sm'); file_put_contents($sum, "0 a.php\n77 b.php\n0 c.php\n");
$calc = trim((string) shell_exec('skip=$(grep -c "^77 " ' . escapeshellarg($sum) . '); fail=$(grep -vc "^\\(0\\|77\\) " ' . escapeshellarg($sum) . '); echo "$skip $fail"'));
$ok('summary arithmetic: one skip, no failure', $calc === '1 0');
file_put_contents($sum, "0 a.php\n77 b.php\n1 c.php\n"); $calc = trim((string) shell_exec('skip=$(grep -c "^77 " ' . escapeshellarg($sum) . '); fail=$(grep -vc "^\\(0\\|77\\) " ' . escapeshellarg($sum) . '); echo "$skip $fail"'));
$ok('summary arithmetic: a skip and a failure are counted apart', $calc === '1 1'); unlink($sum);
$tmpg = sys_get_temp_dir() . '/rt_r4_nogit_' . bin2hex(random_bytes(3)); mkdir($tmpg);
$rc = 0; $o = [];
exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg('require ' . var_export($root . '/tests/lib/old_db_sql.php', true) . '; rivetOldDbSql("0000000000000000000000000000000000000000");') . ' 2>&1', $o, $rc);
$ok('rivetOldDbSql with a missing history object prints SKIP and exits 77', $rc === 77 && str_contains(implode("\n", $o), 'SKIP')); @rmdir($tmpg);

// ---- socket and host guards
$m141 = file_get_contents($root . '/tests/msp_ds2_migration_141.php');
$ok("msp_ds2_migration_141 compares the resolved socket path, not the substring '/run/mysqld'", !str_contains($m141, "str_contains(\$sock, '/run/mysqld')") && str_contains($m141, 'realpath($sock)'));
$ws = file_get_contents($root . '/tests/lib/with_scratch_db.sh');
$ok('with_scratch_db.sh refuses a TCP database host and a server reporting the host name', str_contains($ws, 'RIVETMSP_TEST_DB_HOST') && str_contains($ws, 'SELECT @@hostname'));
$ok('security_behaviour_scratch.php no longer honours RIVETMSP_TEST_DB_HOST', !str_contains(file_get_contents($root . '/tests/security_behaviour_scratch.php'), "getenv('RIVETMSP_TEST_DB_HOST') ?: 'localhost'"));
$xs = file_get_contents($root . '/tests/msp_ds_xss_test.php');
$ok('msp_ds_xss_test.php: the DB part accepts RIVETMSP_TEST_DB* and the file has a Run: line', str_contains($xs, "'RIVETMSP' : 'RIVETIT'") && str_contains($xs, "// Run: bash tests/lib/with_scratch_db.sh php tests/msp_ds_xss_test.php"));
exit($fail ? 1 : 0);
