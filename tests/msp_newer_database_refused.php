<?php
// Older code does not run its database update against a newer database: update_cli.php and the Update Database button refuse, naming both
// versions, and change nothing. SCRATCH database only.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_newer_database_refused.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require_once __DIR__ . '/lib/scratch_app.php';
set_time_limit(120);
require_once dirname(__DIR__) . '/includes/db_privileges.php';
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
mysqli_report(MYSQLI_REPORT_OFF);
$app = scratchAppStart(false);
register_shutdown_function(function () use (&$app) { scratchAppStop($app); });
$m = $app['db']; $m->query("SET SESSION sql_mode=''"); $dir = $app['dir'];
preg_match('/"([0-9.]+)"/', (string) file_get_contents("$dir/includes/database_version.php"), $v); $code = $v[1];
$newer = '99.0.0';

$ok('an equal or older database goes on', updateNewerDatabaseProblem($code, $dir) === '' && updateNewerDatabaseProblem('2.6.1', $dir) === '');
$set = static fn (string $to) => $m->query("UPDATE settings SET config_current_database_version = '$to' WHERE company_id = 1");
$version = static fn (): string => (string) $m->query('SELECT config_current_database_version FROM settings WHERE company_id = 1')->fetch_row()[0];
$set($newer);

$out = []; $rc = 0;
exec('cd ' . escapeshellarg("$dir/scripts") . ' && ' . escapeshellarg(PHP_BINARY) . ' update_cli.php --update_db 2>&1', $out, $rc);
$out = implode("\n", $out);
$ok("update_cli --update_db exits non-zero and names both versions [$rc]", $rc === 3 && str_contains($out, "database version $newer") && str_contains($out, "supports $code") && $version() === $newer);

$pw = 'Correct-Horse-9-Battery';
$m->query("REPLACE INTO user_roles SET role_id = 3, role_name = 'Admin', role_is_admin = 1, role_description = ''");
$id = scratchMkUser($app, 'Ada', 'ada@scratch.test', $pw); $m->query("UPDATE users SET user_role_id = 3 WHERE user_id = $id");
scratchHttp($app, 'POST', '/login.php', ['login' => 1, 'email' => 'ada@scratch.test', 'password' => $pw], 'ada');
[, , $page] = scratchHttp($app, 'GET', '/admin/update.php', null, 'ada');
preg_match('/csrf_token=([A-Za-z0-9%_-]{16,})/', $page, $t) || preg_match('/csrf_token"? *(?:value=|content=)"([^"]+)"/', $page, $t);
scratchHttp($app, 'GET', '/admin/post.php?update_db&csrf_token=' . ($t[1] ?? '') . '&no_backup=1', null, 'ada', '127.0.0.1', ["Referer: {$app['base']}/admin/update.php"]);
[, , $after] = scratchHttp($app, 'GET', '/admin/update.php', null, 'ada');
$ok('the Update Database button is refused with both versions and does nothing', str_contains($after, "database version $newer") && str_contains($after, "supports $code") && $version() === $newer);
// --update --update_db in one run: a newer database must not stop the pull that brings the newer code. A small repository stands in for the
// release: only the two files the updater reads are tracked. (The app copy is hard linked, so a file is removed before it is written.)
$git = static function (string $in, string $args): void {
    exec('git -C ' . escapeshellarg($in) . ' -c user.name=t -c user.email=t@example.test ' . $args . ' 2>&1', $o, $rc);
    if ($rc !== 0) { throw new RuntimeException("git $args: " . implode("\n", $o)); }
};
$write = static function (string $file, string $text): void { @unlink($file); file_put_contents($file, $text); };
$release = static fn (string $to): string => "<?php\nDEFINE(\"LATEST_DATABASE_VERSION\", \"$to\");\n";
$upstream = sys_get_temp_dir() . '/upstream_' . bin2hex(random_bytes(4));
register_shutdown_function(static fn () => exec('rm -rf -- ' . escapeshellarg($upstream)));
$write("$dir/includes/database_version.php", $release($code));
$write("$dir/composer.json", (string) file_get_contents("$dir/composer.json"));
$git($dir, 'init -q -b master');
$git($dir, 'add includes/database_version.php composer.json');
$git($dir, 'commit -qm installed');
exec('git clone -q ' . escapeshellarg($dir) . ' ' . escapeshellarg($upstream));
$git($dir, 'remote add fork ' . escapeshellarg($upstream));
$publish = static function (string $to) use ($upstream, $git, $release): void {
    file_put_contents("$upstream/includes/database_version.php", $release($to));
    $git($upstream, 'commit -qam ' . escapeshellarg("release $to"));
};
$both = static function () use ($dir): array {
    $o = []; $rc = 0;
    exec('cd ' . escapeshellarg("$dir/scripts") . ' && ' . escapeshellarg(PHP_BINARY) . ' update_cli.php --update --update_db 2>&1', $o, $rc);
    return [$rc, implode("\n", $o)];
};
$installed = static fn (): string => (string) file_get_contents("$dir/includes/database_version.php");

$publish('98.0.0');
$set($newer);
[$rc, $out] = $both();
$ok("--update --update_db pulls first, then refuses a database still newer [$rc]", $rc === 3 && str_contains($installed(), '98.0.0')
    && str_contains($out, "database version $newer") && str_contains($out, 'supports 98.0.0') && $version() === $newer);
$publish($newer);
[$rc, $out] = $both();
$ok("--update --update_db goes on when the pull brings code for that database [$rc]", $rc === 0 && str_contains($installed(), $newer) && $version() === $newer);
if ($fail) { echo $out, "\n"; }
exit($fail ? 1 : 0);
