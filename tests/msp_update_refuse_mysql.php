<?php
// Refused before the database update changes anything: MySQL older than 8.0, and any MySQL with a database older than 2.6.137. MariaDB is not.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_update_refuse_mysql.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
require dirname(__DIR__) . '/includes/db_privileges.php';
$fail = 0;
$ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
foreach (['5.7.44-log', '5.7.44-48 Percona', '5.6.51'] as $v) {
    $p = dbEngineProblemFor($v, '2.6.137');
    $ok("MySQL $v is refused, with the reason and the version", str_contains($p, 'MySQL 8.0') && str_contains($p, $v));
}
// Steps below 2.6.137 are written for MariaDB only: on any MySQL a database that old would stop half way.
foreach (['8.0.46-0ubuntu0.24.04.1', '8.4.13', '8.0.36-28 Percona'] as $v) {
    foreach (['2.6.133', '2.6.136', '0.2.0', ''] as $old) {
        $p = dbEngineProblemFor($v, $old);
        $ok("MySQL $v with database '$old' is refused, naming 2.6.137", str_contains($p, '2.6.137') && str_contains($p, $v));
    }
    foreach (['2.6.137', '2.6.153', '2.7.0'] as $new) {
        $ok("MySQL $v with database $new is not refused", dbEngineProblemFor($v, $new) === '');
    }
}
foreach (['11.8.9-MariaDB-ubu2404', '10.11.6-MariaDB-0+deb12u1', '5.5.5-10.6.18-MariaDB-log'] as $v) {
    $ok("$v is not refused at an old database version", dbEngineProblemFor($v, '2.6.133') === '' && dbEngineProblemFor($v, '') === '');
}
$ok('a server version that cannot be told is a refusal', dbEngineProblemFor('', '2.6.153') !== '');
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$ok('the real MariaDB test server passes', dbEngineProblem($db) === '');
$dead = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$dead->close();
$ok('a failed version question is a refusal', dbEngineProblem($dead) !== '');

$root = dirname(__DIR__);
$src = fn (string $f): string => (string) file_get_contents("$root/$f");
$updates = $src('admin/database_updates.php');
$guard = strpos($updates, 'dbEngineProblem($mysqli)');
$ok('database_updates.php checks before its first step', $guard !== false && $guard < strpos($updates, "== '0.2.0'"));
$ok('the check before Update Database includes it', (bool) preg_match('/function updatePreflight\([^}]*dbEngineProblem\(\$db\)/s', $src('includes/db_privileges.php')));
$ok('update_cli.php checks before a pull too', substr_count($src('scripts/update_cli.php'), 'dbEngineProblem($mysqli)') >= 1);
$post = $src('admin/post/update.php');
$ok('Update App from the page checks before it changes anything', ($a = strpos($post, 'dbEngineProblem($mysqli)')) !== false && $a < strpos($post, 'updateHelperRun('));
$ok('the Update page says it before the click', str_contains($src('admin/update.php'), 'dbEngineProblem($mysqli)'));
exit($fail ? 1 : 0);
