<?php
declare(strict_types=1);
// RT1121-R4: one shared way to give a runner child the throwaway config.php that guest/, client/ and setup code require from the checkout root.
//  - Several runners (and tests/msp_ds2_172.php, which makes its own config.php) can run at the same time in one checkout. They coordinate with
//    flock: a runner holds a SHARED lock on the whole-checkout lock file for its lifetime; the stub is created under a short exclusive "meta"
//    lock and removed only by the last runner out (an exclusive non-blocking try on the main lock succeeds only when nobody else holds it).
//    rivetConfigStubExclusive() lets a test that writes its own config.php take the main lock exclusively, so it never sees a sibling's stub.
//  - Only a stub carrying RIVETMSP_TEST_CONFIG_STUB is ever accepted or removed; any other config.php is a real install and refuses the run (exit 2).
//  - rivetConfigStubGuardScratch() makes the child fail (exit 3) when the handler replaced the scratch connection with another database.
const RIVET_CONFIG_STUB_MARK = 'RIVETMSP_TEST_CONFIG_STUB';

function rivetConfigStubLockPath(string $root, string $kind): string
{
    return '/dev/shm/rivetmsp-cfgstub-' . substr(md5(realpath($root) ?: $root), 0, 12) . '.' . $kind;
}

/**
 * RT1121-R6: open and lock a lock file that the last runner out may delete (no litter in /dev/shm): after the lock is won, the path must still be
 * the same inode we hold, otherwise the file was removed under us and the lock is worthless, so open again.
 */
function rivetConfigStubLockOpen(string $path, int $op)
{
    for ($i = 0; $i < 50; $i++) {
        $h = fopen($path, 'c');
        if (!$h) { return false; }
        if (!flock($h, $op)) { fclose($h); return false; }
        $a = @fstat($h); clearstatcache(true, $path); $b = @stat($path);
        if ($a && $b && $a['ino'] === $b['ino'] && $a['dev'] === $b['dev']) { return $h; }
        flock($h, LOCK_UN); fclose($h);
    }

    return false;
}

/** Acquire the shared stub for the lifetime of this process. Returns the config.php path. */
function rivetConfigStubAcquire(string $root): string
{
    $stub = $root . '/config.php';
    $main = rivetConfigStubLockOpen(rivetConfigStubLockPath($root, 'lock'), LOCK_SH);
    $meta = $main ? rivetConfigStubLockOpen(rivetConfigStubLockPath($root, 'meta'), LOCK_EX) : false;
    if (!$main || !$meta) { fwrite(STDERR, "cannot open the config stub lock files\n"); exit(2); }
    if (file_exists($stub)) {
        if (!str_contains((string) file_get_contents($stub), RIVET_CONFIG_STUB_MARK)) {
            flock($meta, LOCK_UN);
            fwrite(STDERR, "refusing: $stub is a real config.php (the handler would use its database); run this test in a checkout without one\n");
            exit(2);
        }
    } else {
        file_put_contents($stub, "<?php // " . RIVET_CONFIG_STUB_MARK . "\n\$config_https_only = false; \$config_base_url = 'localhost'; \$config_enable_setup = 0; \$repo_branch = 'test';\n");
    }
    flock($meta, LOCK_UN);
    register_shutdown_function(static function () use ($stub, $main, $meta, $root) {
        flock($meta, LOCK_EX);
        flock($main, LOCK_UN);                                   // drop our shared hold; the last one out removes the stub and both lock files
        if (flock($main, LOCK_EX | LOCK_NB)) {
            if (is_file($stub) && str_contains((string) @file_get_contents($stub), RIVET_CONFIG_STUB_MARK)) { @unlink($stub); }
            @unlink(rivetConfigStubLockPath($root, 'lock')); @unlink(rivetConfigStubLockPath($root, 'meta'));
            flock($main, LOCK_UN);
        }
        flock($meta, LOCK_UN);
    });

    return $stub;
}

/** For a test that writes its own config.php: block until no runner is active and keep everyone else out until this process exits. */
function rivetConfigStubExclusive(string $root)
{
    $main = rivetConfigStubLockOpen(rivetConfigStubLockPath($root, 'lock'), LOCK_EX);
    if (!$main) { fwrite(STDERR, "cannot take the config stub lock\n"); exit(2); }
    // RT1121-R5: no runner can hold the shared lock now, so a config.php carrying the stub marker is provably stale (the last runner out lost its
    // non-blocking exclusive try to us between dropping its shared lock and winning the exclusive one): remove it. A real config.php is never touched.
    $stub = rtrim($root, '/') . '/config.php';
    if (is_file($stub) && str_contains((string) @file_get_contents($stub), RIVET_CONFIG_STUB_MARK)) { @unlink($stub); }

    return $main;   // keep the handle alive in the caller
}

/** Shutdown guard: the connection the handler left in $GLOBALS['mysqli'] must still be the scratch database. */
function rivetConfigStubGuardScratch(): void
{
    register_shutdown_function(static function () {
        $m = $GLOBALS['mysqli'] ?? null;
        $want = (string) getenv('RIVETMSP_TEST_DB_NAME');
        if (!($m instanceof mysqli)) { return; }
        try { $r = @$m->query('SELECT DATABASE()'); $db = $r ? (string) ($r->fetch_row()[0] ?? '') : ''; } catch (Throwable $e) { return; }   // closed by the handler
        if ($db !== '' && $db !== $want) {
            fwrite(STDERR, "SCRATCH VIOLATION: the handler is connected to '$db', not '$want'\n");
            exit(3);
        }
    });
}
