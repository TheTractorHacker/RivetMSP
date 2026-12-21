<?php
declare(strict_types=1);
/*
 * RivetIT issue #95, RivetMSP side: pending RivetCore migrations run on every database update, whatever the database version number, and a failure says why.
 *
 *   DSC_SOCK=<private mariadb socket> DSC_USER=root DSC_DB=i95_scratch php tests/core_pending_migrations_i95.php
 *
 * Creates the DSC_DB database itself (and drops it first). Needs vendor/ (composer install).
 */
$root = dirname(__DIR__);
// Under tests/lib/run_suite.sh the private server is RIVETMSP_PRIVATE_SOCKET; the test creates its own database on it.
$db = getenv('DSC_DB') ?: (getenv('RIVETMSP_PRIVATE_SOCKET') ? 'i95_scratch' : ''); $sock = getenv('DSC_SOCK') ?: (string) getenv('RIVETMSP_PRIVATE_SOCKET');
if (!str_contains($db, 'scratch') || $sock === '') { fwrite(STDERR, "Refusing: DSC_SOCK (private server) and DSC_DB containing 'scratch' are required.\n"); exit(1); }
if (!is_file("$root/vendor/autoload.php")) { echo "SKIP vendor/ is not installed\n"; exit(77); }
if (in_array(realpath($sock), ['/run/mysqld/mysqld.sock'], true)) { fwrite(STDERR, "Refusing: that is the host's own database server.\n"); exit(1); }
require_once "$root/vendor/autoload.php";
require_once "$root/includes/core_migrations.php";

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$user = getenv('DSC_USER') ?: 'root'; $pass = getenv('DSC_PASS') ?: '';
$admin = new mysqli(null, $user, $pass, '', 0, $sock);
$admin->query("DROP DATABASE IF EXISTS `$db`");
$admin->query("CREATE DATABASE `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
$admin->select_db($db);
$f = 0; $ok = function (bool $c, string $msg) use (&$f) { echo ($c ? 'PASS  ' : 'FAIL  ') . $msg . "\n"; if (!$c) { $f++; } };

// The schema of a real install: db.sql first, then Core's migrations on top.
$admin->multi_query((string) file_get_contents("$root/db.sql"));
do { if ($r = $admin->store_result()) { $r->free(); } } while ($admin->more_results() && $admin->next_result());

$run = function (mysqli $c): array {
    try {
        return ['ok' => true, 'applied' => (new \RivetCore\Migration\MigrationRunner(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($c), \RivetCore\Migration\CoreMigrations::all(), new \RivetCore\Support\SystemClock()))->run(), 'message' => ''];
    } catch (\Throwable $e) {
        return ['ok' => false, 'applied' => [], 'message' => $e->getMessage()];
    }
};
// RivetMSP's db.sql ships the complete schema and Core ledger, so a fresh load has nothing waiting.
$ok(rivetmspCoreMigrationsPending($admin) === [], 'a fresh schema has no pending Core migrations');
$r = $admin->query('SELECT migration_id FROM rivet_core_migrations ORDER BY migration_id DESC LIMIT 1')->fetch_row();
$last = (string) $r[0];
$admin->query("DELETE FROM rivet_core_migrations WHERE migration_id = '" . $admin->real_escape_string($last) . "'");
$ok(rivetmspCoreMigrationsPending($admin) === [$last], 'one missing ledger row is reported as pending (Core bump with no numbered step)');
$lim = 'i95_limited';
$admin->query("CREATE OR REPLACE USER '$lim'@'localhost' IDENTIFIED BY 'i95-scratch'");
$admin->query("GRANT SELECT ON `$db`.* TO '$lim'@'localhost'");
$bad = $run(new mysqli(null, $lim, 'i95-scratch', $db, 0, $sock));
$ok(!$bad['ok'] && stripos($bad['message'], 'denied') !== false, 'a failed migration reports the reason');
$ok(rivetmspCoreMigrationsPending($admin) === [$last], 'and stays pending');
$ok($run($admin)['applied'] === [$last], 'running again after the fix applies it');

// Wiring: the Update page offers the button for pending Core migrations, and every caller reports a throwing step.
$page = (string) file_get_contents("$root/admin/update.php");
$ok(str_contains($page, 'rivetmspCoreMigrationsPending($mysqli)') && str_contains($page, "\$db_update_pending = \$db_cmp > 0 || (\$db_cmp === 0 && \$core_pending !== []);"), 'the Update page counts pending Core migrations as a database update');
foreach (['admin/post/update.php', 'scripts/update_cli.php'] as $file) {
    $src = (string) file_get_contents("$root/$file");
    $ok(preg_match('/try \{\s*require_once \(?[\'"][^\'"]*database_updates\.php/', $src) === 1, "$file catches a failing database update step");
}

$admin->query("DROP USER '$lim'@'localhost'");
$admin->query("DROP DATABASE `$db`");
exit($f ? 1 : 0);
