<?php
// RivetCore rc.83 bump: the Core migration catch-up applies 0058-0064 on a database built from db.sql, and is idempotent.
$root = dirname(__DIR__); require "$root/vendor/autoload.php";
$f = 0; $ok = function (bool $c, string $m) use (&$f) { echo ($c ? "ok   " : "FAIL ") . $m . "\n"; if (!$c) $f++; };
$m = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$run = function () use ($m) {
    (new \RivetCore\Migration\MigrationRunner(new \RivetMSP\Core\Adapter\Database\MysqliDatabaseAdapter($m), \RivetCore\Migration\CoreMigrations::all(), new \RivetCore\Support\SystemClock()))->run();
};
$ids = fn() => array_column(mysqli_fetch_all(mysqli_query($m, "SELECT migration_id FROM rivet_core_migrations"), MYSQLI_NUM), 0);
$all = array_map(fn($x) => $x->id(), \RivetCore\Migration\CoreMigrations::all());
$before = $ids();
echo "pending before: " . count(array_diff($all, $before)) . "\n";
$run();
$after = $ids();
$ok(array_diff($all, $after) === [], 'every Core migration is recorded after the catch-up');
$ok(count(preg_grep('/^006[0-4]_/', $after)) >= 5, '0060-0064 recorded');
$run(); $ok(count($ids()) === count($after), 'second run is a no-op');
echo $f ? "FAILED $f\n" : "ALL PASS\n"; exit($f ? 1 : 0);
