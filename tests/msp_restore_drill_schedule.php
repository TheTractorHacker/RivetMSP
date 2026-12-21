<?php
// Run: SCRATCH_TABLES="recovery_settings restore_drill_log" bash tests/lib/with_scratch_db.sh php tests/msp_restore_drill_schedule.php
// The nightly restore drill is scheduled from the application's own cron.php and configured in the UI: no server cron line, no file edits.
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
mysqli_report(MYSQLI_REPORT_OFF);
$root = dirname(__DIR__);
require_once $root . '/vendor/autoload.php';
$db = new mysqli(null, getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'), 0, getenv('RIVETMSP_PRIVATE_SOCKET') ?: null);
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
use RivetMSP\Recovery\RecoverySettings; use RivetMSP\Recovery\RestoreDrill;
$f = fn ($p) => (string) file_get_contents("$root/$p");

$ok('default: the drill starts at 03:00', RecoverySettings::get($db, 'drill_hour') === '3');
$ok('the hour can be saved', RecoverySettings::set($db, 'drill_hour', '5') && RecoverySettings::get($db, 'drill_hour') === '5');

RecoverySettings::set($db, 'drill_enabled', '0');
$ok("off: nothing is started ('off')", RestoreDrill::runIfDue($db, $root) === 'off');

RecoverySettings::set($db, 'drill_enabled', '1');
$h = (int) mysqli_fetch_row(mysqli_query($db, 'SELECT HOUR(NOW())'))[0];
if ($h < 23) {
    RecoverySettings::set($db, 'drill_hour', (string) ($h + 1));
    $ok("before the chosen hour: 'not-yet'", RestoreDrill::runIfDue($db, $root) === 'not-yet');
}
RecoverySettings::set($db, 'drill_hour', '0');
$ok('nothing has run today yet', RestoreDrill::ranToday($db) === false);
$ok("due, but the drill account is not set up: 'not-set-up' (no run, no crash)", RestoreDrill::runIfDue($db, $root) === 'not-set-up');

mysqli_query($db, "INSERT INTO restore_drill_log (drill_started_at, drill_trigger, drill_status) VALUES (NOW(), 'cron', 'error')");
$ok('a run today (even a failed one) counts', RestoreDrill::ranToday($db) === true);
$ok("once today's drill started it is not started again ('done-today')", RestoreDrill::runIfDue($db, $root) === 'done-today');
mysqli_query($db, "UPDATE restore_drill_log SET drill_started_at = NOW() - INTERVAL 1 DAY");
$ok('yesterday\'s run does not count today', RestoreDrill::ranToday($db) === false);

// overlap: while one drill holds the lock (its own database connection), a second one returns 'busy' and records nothing
$other = new mysqli(null, getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'), 0, getenv('RIVETMSP_PRIVATE_SOCKET') ?: null);
$other->query("SELECT GET_LOCK('rivetmsp_restore_drill', 0)");
$rows = fn () => (int) mysqli_fetch_row(mysqli_query($db, 'SELECT COUNT(*) FROM restore_drill_log'))[0];
$before = $rows();
$second = (new RestoreDrill($db, $root, ['trigger' => 'cron']))->run();
$ok('a second drill while one is running: busy, no new record', !empty($second['busy']) && $rows() === $before);
$other->close();
$c = $f('cron/cron.php');
$ok('cron.php (the existing hourly job) starts the drill', str_contains($c, 'RestoreDrill::runIfDue($mysqli, dirname(__DIR__))') && strpos($c, 'RestoreDrill::runIfDue') < strpos($c, 'RECOVERY WATCH'));
$s = $f('cron/restore_drill.php');
$ok('the standalone script skips when the drill already ran today (old server cron lines cannot double it)', str_contains($s, 'RestoreDrill::ranToday($mysqli)') && strpos($s, 'ranToday') < strpos($s, '$drillOpts = '));
$p = $f('admin/backup_recovery_panel.php'); $q = $f('admin/post/backup_recovery.php');
$ok('the UI has the hour selector and no longer talks about a cron script', str_contains($p, 'name="drill_hour"') && !str_contains($p, '(cron <code>restore_drill.php</code>)') && str_contains($q, "'drill_hour', \$clamp('drill_hour', 0, 23)"));
exit($fail ? 1 : 0);
