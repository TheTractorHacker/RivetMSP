<?php
// Scheduled backup jobs that still run from the application folder are found, and the administrator is told (page text, notification,
// e-mail), as is a last automatic backup that failed or is overdue.
// Run: SCRATCH_TABLES="backup_runs recovery_alerts recovery_settings" bash tests/lib/with_scratch_db.sh php tests/msp_backup_units.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
mysqli_report(MYSQLI_REPORT_OFF);
require_once __DIR__ . '/../vendor/autoload.php';
$GLOBALS['notes'] = []; $GLOBALS['mails'] = [];
function appNotify($type, $details, $action = null) { $GLOBALS['notes'][] = (string) $details; }
function addToMailQueue($q) { $GLOBALS['mails'] = array_merge($GLOBALS['mails'], $q); }
function rivetEmitEvent($event, $payload = []) {}
function logApp($cat, $type, $details) {}
use RivetMSP\Recovery\BackupStatus;
use RivetMSP\Recovery\BackupUnits;
use RivetMSP\Recovery\RecoverySettings;

$schema = (string) file_get_contents(__DIR__ . '/../db.sql');
foreach (['backup_runs', 'recovery_alerts', 'recovery_settings'] as $t) {
    preg_match('/CREATE TABLE (?:IF NOT EXISTS )?`' . $t . '` \(.*?\) ENGINE=[^;]*;/s', $schema, $mm) || exit("FAIL no DDL for $t\n");
    $mysqli->query("DROP TABLE IF EXISTS `$t`");
    $mysqli->query($mm[0]) || exit("FAIL create $t: {$mysqli->error}\n");
}
$mysqli->query('CREATE TEMPORARY TABLE users (user_id int, user_email varchar(200), user_type int, user_status int, user_archived_at datetime, user_role_id int, user_created_at datetime)') || exit("FAIL temp users\n");
$mysqli->query('CREATE TEMPORARY TABLE user_roles (role_id int, role_is_admin int)') || exit("FAIL temp roles\n");
$mysqli->query('CREATE TEMPORARY TABLE companies (company_id int, company_created_at datetime)') || exit("FAIL temp companies\n");
$mysqli->query('CREATE TEMPORARY TABLE settings (company_id int, config_mail_from_email varchar(200), config_mail_from_name varchar(200))');
$mysqli->query("INSERT INTO users VALUES (1,'admin@example.com',1,1,NULL,1,NOW() - INTERVAL 30 DAY)");
$mysqli->query('INSERT INTO user_roles VALUES (1,1)');
$mysqli->query("INSERT INTO settings VALUES (1,'from@example.com','Test')");

$fail = 0;
$ok = function (bool $c, string $l) use (&$fail): void { echo ($c ? 'ok    ' : 'FAIL  ') . $l . "\n"; if (!$c) { $fail++; } };

$tmp = sys_get_temp_dir() . '/bu-' . bin2hex(random_bytes(4));
$app = "$tmp/app"; $units = "$tmp/units"; $crond = "$tmp/cron.d"; $backups = "$app/backups";
foreach (["$app/deploy", $units, $crond, $backups] as $d) { mkdir($d, 0700, true); }
$unit = fn (string $dir, string $script = 'backup.sh') => "[Unit]\nDescription=RivetMSP encrypted backup ($app)\n[Service]\nExecStart=/usr/bin/env bash $dir/$script --app-dir=$app --passphrase-file=/etc/itflow/backup-passphrase\n";
$find = fn (): array => BackupUnits::fromAppFolder($app, $units, $crond);

$ok($find() === [], 'no units: nothing to report');
file_put_contents("$units/rivetmsp-backup-a.service", $unit('/usr/local/lib/rivetmsp-deploy'));
$ok($find() === [], 'a unit that runs the root-owned copy is fine');
file_put_contents("$units/rivetmsp-backup-a.service", $unit("$app/deploy"));
$ok($find() === ["$units/rivetmsp-backup-a.service"], 'a unit that runs from the app folder is found');
mkdir("$units/rivetmsp-backup-a.service.d");
file_put_contents("$units/rivetmsp-backup-a.service.d/10-x.conf", "[Service]\nExecStart=\nExecStart=/usr/bin/env bash /usr/local/lib/rivetmsp-deploy/backup.sh --app-dir=$app\n");
$ok($find() === [], 'a drop-in that replaces the command is what counts');
file_put_contents("$units/rivetmsp-backup-a.service", $unit('/usr/local/lib/rivetmsp-deploy'));
file_put_contents("$units/rivetmsp-backup-a.service.d/10-x.conf", "[Service]\nExecStart=\nExecStart=/usr/bin/env bash $app/deploy/backup.sh --app-dir=$app\n");
$ok($find() === ["$units/rivetmsp-backup-a.service"], 'a drop-in that points back into the app folder is found');
unlink("$units/rivetmsp-backup-a.service.d/10-x.conf");
file_put_contents("$units/other-backup.service", $unit('/var/www/another/deploy'));
$ok($find() === [], 'another installation is not reported here');
file_put_contents("$units/rivetmsp-restore-drill-a.service", $unit("$app/deploy", 'restore_drill.sh'));
$ok($find() === ["$units/rivetmsp-restore-drill-a.service"], 'the restore drill unit counts too');
unlink("$units/rivetmsp-restore-drill-a.service");
file_put_contents("$crond/nightly", "# $app/deploy/backup.sh commented out\n0 2 * * * root $app/deploy/backup.sh --app-dir=$app\n");
$ok($find() === ["$crond/nightly"], 'a root cron job that runs it is found, a commented line is not counted alone');
file_put_contents("$crond/nightly", "# 0 2 * * * root $app/deploy/backup.sh\n");
$ok($find() === [], 'only commented out: nothing');

// Alert: notification and e-mail, once a day, cleared when fixed.
file_put_contents("$units/rivetmsp-backup-a.service", $unit("$app/deploy"));
BackupUnits::$unitDir = $units; BackupUnits::$cronDir = $crond;
$ok(BackupUnits::watch($mysqli, $app) === 'from_app_folder' && count($GLOBALS['notes']) === 1 && count($GLOBALS['mails']) === 1, 'the watcher raises a notification and an e-mail');
$ok(str_contains($GLOBALS['mails'][0]['body'] ?? '', 'docs/UPDATING.md') && str_contains($GLOBALS['mails'][0]['body'] ?? '', 'rivetmsp-backup-a.service'), 'the e-mail names the job and the documentation');
BackupUnits::watch($mysqli, $app);
$ok(count($GLOBALS['mails']) === 1, 'not repeated within the day');
file_put_contents("$units/rivetmsp-backup-a.service", $unit('/usr/local/lib/rivetmsp-deploy'));
$ok(BackupUnits::watch($mysqli, $app) === 'ok', 'fixed: ok');
$ok((int) $mysqli->query("SELECT COUNT(*) FROM recovery_alerts WHERE alert_key='backup.units'")->fetch_row()[0] === 0, 'fixed: the alert is cleared');

// A job the installer switched off because a second installation belongs to another account: this app says so.
file_put_contents("$units/rivetmsp-backup-a.service", "[Service]\nUser=root\n# was: ExecStart=/usr/bin/env bash $app/deploy/backup.sh\nExecStart=/usr/bin/env bash -c 'echo \"RivetMSP: not run. " . realpath($app) . " belongs to another account than the recorded web user\" >&2; exit 1'\n");
$ok(BackupUnits::switchedOff($app, $units) === ["$units/rivetmsp-backup-a.service"] && $find() === [], 'a switched-off job of this installation is found');
$ok(BackupUnits::switchedOff("$tmp/appx", $units) === [], 'another installation\'s is not');
symlink($app, "$tmp/linked");
file_put_contents("$units/rivetmsp-backup-a.service", str_replace(realpath($app), "$tmp/linked", (string) file_get_contents("$units/rivetmsp-backup-a.service")));
$ok(BackupUnits::switchedOff($app, $units) === ["$units/rivetmsp-backup-a.service"] && BackupUnits::switchedOff("$tmp/linked", $units) !== [], 'found when the unit names the app folder through a link, from either path');
$said = implode(' ', BackupUnits::warnings($mysqli, $app, true));
$ok(str_contains($said, 'switched off') && str_contains($said, 'rivetmsp-backup-a.service') && str_contains($said, 'same account'), 'the Backup page says why there is no scheduled backup');
file_put_contents("$units/rivetmsp-backup-a.service", $unit('/usr/local/lib/rivetmsp-deploy'));

// The warning on Admin > Backup and Admin > Update.
$run = function (string $kind, int $okFlag, int $hoursAgo) use ($mysqli) {
    $mysqli->query("INSERT INTO backup_runs (run_kind, run_started_at, run_finished_at, run_ok) VALUES ('$kind', NOW() - INTERVAL $hoursAgo HOUR, NOW() - INTERVAL $hoursAgo HOUR, $okFlag)");
};
$warn = fn (bool $scheduled): string => implode(' | ', BackupUnits::warnings($mysqli, $app, $scheduled));
$run('script', 1, 2);
$ok($warn(true) === '', 'a recent good backup and a fixed unit: no warning');
$run('script', 0, 1);
$ok(str_contains($warn(true), 'last automatic backup failed'), 'a failed last automatic backup is said');
$run('app_manual', 1, 0);
$ok(str_contains($warn(true), 'last automatic backup failed'), 'a manual backup does not hide it');
$mysqli->query('TRUNCATE backup_runs');
$run('app_auto', 1, 60);
$ok(str_contains($warn(true), 'overdue'), 'an old newest backup is overdue');
$mysqli->query('TRUNCATE backup_runs');
$ok(str_contains($warn(true), 'overdue'), 'scheduled, old install, no backup at all: overdue');
$ok($warn(false) === '', 'no automatic backups set up: no overdue warning');
file_put_contents("$units/rivetmsp-backup-a.service", $unit("$app/deploy"));
$ok(str_contains($warn(false), 'from the application folder'), 'a job in the app folder is warned about');

exec('rm -rf ' . escapeshellarg($tmp));
echo $fail ? "$fail failed\n" : "all passed\n";
exit($fail ? 1 : 0);
