<?php
// A dump that cannot be written (full disk) fails the backup instead of leaving a cut dump that counts as good. SCRATCH database.
// Run: bash tests/lib/with_scratch_db.sh php tests/msp_backup_dump_write_check.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
define('FROM_POST_HANDLER', true);
chdir("$root/admin");
require "$root/vendor/autoload.php";
require "$root/functions.php";
require "$root/admin/post/backup.php";
$fail = 0; $ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

$good = tempnam(sys_get_temp_dir(), 'dumpok_');
dump_database_streaming($mysqli, $good);
$ok('a writable file gets the whole dump', str_contains((string) file_get_contents($good), "COMMIT;"));
unlink($good);
$threw = '';
try { @dump_database_streaming($mysqli, '/dev/full'); } catch (RuntimeException $e) { $threw = $e->getMessage(); }
$ok('a file that takes no more bytes fails the dump, with the reason', str_contains($threw, 'could not be written'));
$src = (string) file_get_contents("$root/admin/post/backup.php");
$ok('the uploads zip is checked when it is closed', (bool) preg_match('~if \(!\$zip->close\(\)\)\s*\{\s*throw new RuntimeException~', $src));
$ok('a failed dump or uploads zip removes its temp files and records the failure', (bool) preg_match('~zip_uploads\([^\n]*\n\s*\} catch \(\\\\Throwable \$e\) \{~', $src));
$cron = (string) file_get_contents("$root/cron/cron.php");
$ok('every caller takes a failed backup as that: a message, and cron goes on', substr_count($src, 'catch (RuntimeException $e)') >= 3 && (bool) preg_match('~build_backup\(\$mysqli, \'auto\'.*?catch \(RuntimeException \$e\).*?\$result = null;~s', $cron));
// Not enough room is said before anything is written.
$tmp = sys_get_temp_dir() . '/bk-' . bin2hex(random_bytes(4)); mkdir("$tmp/uploads", 0700, true); mkdir("$tmp/out");
$ok('plenty of room: no objection', backup_space_problem(1000, 1000, $tmp, "$tmp/out", fn () => 1e12) === '');
$said = backup_space_problem(500000000, 500000000, $tmp, "$tmp/out", fn () => 100.0);
$ok('too little room is refused, with the numbers', str_contains($said, 'Not enough free disk space') && str_contains($said, 'MB'));
$ok('a server that will not say how much is free is not refused', backup_space_problem(1000, 1000, $tmp, "$tmp/out", fn () => false) === '');

// The finished zip is checked before it counts.
$mk = function (string $file, string $sql) use ($tmp): string { $z = new ZipArchive(); $z->open("$tmp/$file", ZipArchive::CREATE);
    foreach (['db.sql' => $sql, 'uploads.zip' => 'u', 'version.txt' => 'v'] as $n => $d) { $z->addFromString($n, $d); $z->setEncryptionName($n, ZipArchive::EM_AES_256, 'pass-for-the-test-1234'); } $z->close(); return "$tmp/$file"; };
$whole = "SET AUTOCOMMIT = 0;\n" . str_repeat("INSERT INTO `t` VALUES (1);\n", 20000) . "COMMIT;\n";
$ok('a whole zip passes', backup_zip_problem($mk('a.zip', $whole), 'pass-for-the-test-1234') === '');
$ok('a dump without its end line does not', str_contains(backup_zip_problem($mk('b.zip', substr($whole, 0, -40)), 'pass-for-the-test-1234'), 'end line'));
$cut = $mk('c.zip', $whole); file_put_contents($cut, substr((string) file_get_contents($cut), 0, (int) (filesize($cut) / 2)));
$ok('a cut zip does not', backup_zip_problem($cut, 'pass-for-the-test-1234') !== '');
$ok('nor one that the passphrase does not open', backup_zip_problem("$tmp/a.zip", 'another') !== '');

// A backup that fails leaves no file, keeps the older ones and is recorded as failed.
$mysqli->query("SET SESSION sql_mode=''");
$mysqli->query('INSERT IGNORE INTO settings SET company_id = 1');
$GLOBALS['config_backup_passphrase'] = 'pass-for-the-test-1234'; $GLOBALS['config_settings_enc_key'] = bin2hex(random_bytes(16));
file_put_contents("$tmp/out/itflow_20200101000000_auto.zip", 'an older good backup');
$GLOBALS['backup_free_space'] = fn () => 10.0;
$threw = '';
try { build_backup($mysqli, 'manual', "$tmp/out"); } catch (RuntimeException $e) { $threw = $e->getMessage(); }
$left = array_map('basename', glob("$tmp/out/{,.}*.{zip,partial}", GLOB_BRACE) ?: []);
$ok('refused for space: nothing new on disk, the older backup untouched', str_contains($threw, 'Not enough free disk space') && $left === ['itflow_20200101000000_auto.zip']);
$run = $mysqli->query('SELECT run_ok, run_error FROM backup_runs ORDER BY run_id DESC LIMIT 1')->fetch_assoc();
$ok('the run is recorded as failed, with the reason', $run && (int) $run['run_ok'] === 0 && str_contains((string) $run['run_error'], 'Not enough free disk space'));
unset($GLOBALS['backup_free_space']);
$r = build_backup($mysqli, 'manual', "$tmp/out");
$ok('with room, the backup is made under its final name and no partial file stays', is_file($r['path']) && (glob("$tmp/out/.*.partial") ?: []) === [] && backup_zip_problem($r['path'], 'pass-for-the-test-1234') === '');
// What a killed or timed-out run left behind is removed by the next run: only its own names, only after a day.
$old = time() - 2 * 86400;
$mine = ['.itflow_20200102030405_auto.partial', '.itflow_20200102030406_manual.partial', '.itflow_20200102030406_manual.partial.a1B2c3'];
$kept = ['.itflow_20200102030407_auto.partial' /* fresh */, 'itflow_20200102030405_auto.zip', '.other.partial', '.itflow_notes.partial', 'x.itflow_20200102030405_auto.partial', '.itflow_20200102030405_auto.partial.keep-this'];
foreach (array_merge($mine, $kept) as $n) { file_put_contents("$tmp/out/$n", 'x'); if ($n !== $kept[0]) { touch("$tmp/out/$n", $old); } }
build_backup($mysqli, 'manual', "$tmp/out");
$ok('old leftovers of its own are removed', array_filter($mine, fn ($n) => file_exists("$tmp/out/$n")) === []);
$ok('a fresh one, other files and finished backups stay', array_filter($kept, fn ($n) => !file_exists("$tmp/out/$n")) === []);

shell_exec('rm -rf ' . escapeshellarg($tmp));

echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
