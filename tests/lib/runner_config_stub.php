<?php
declare(strict_types=1);
// Round 4: one safe way for the test runners that need a config.php in the checkout (client/ and guest/ entry files require ../config.php).
//  - a REAL config.php (no marker) is never used: the runner refuses, because the code would run against that install's database;
//  - the stub is created and removed under an exclusive lock held for the life of the runner, so parallel runners cannot delete each other's stub
//    (the "stub race" behind the flaky msp_ds2_150 / msp_ds2_172).
function runnerConfigStub(string $root, string $marker): void
{
    $stub = $root . '/config.php';
    $lock = fopen(sys_get_temp_dir() . '/rivetmsp_runner_config_' . substr(hash('sha256', $root), 0, 12) . '.lock', 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        fwrite(STDERR, "refusing: could not lock the config.php stub\n");
        exit(2);
    }
    $made = !file_exists($stub);
    if (!$made && !str_contains((string) file_get_contents($stub), $marker)) {
        fwrite(STDERR, "refusing: $stub is a real config.php (the code would use its database); run this test in a checkout without one\n");
        exit(2);
    }
    if ($made) {
        file_put_contents($stub, "<?php // $marker\n\$config_https_only = false; \$config_base_url = 'localhost'; \$config_enable_setup = 0; \$repo_branch = 'test';\n");
    }
    register_shutdown_function(static function () use ($stub, $made, $lock) {
        if ($made) { @unlink($stub); }
        flock($lock, LOCK_UN);
        fclose($lock);
    });
}
