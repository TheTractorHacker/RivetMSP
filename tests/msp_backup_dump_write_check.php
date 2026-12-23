<?php
// A dump that cannot be written (full disk) fails the backup instead of leaving a cut dump that counts as good. SCRATCH database.
// Run: SCRATCH_TABLES="settings users" bash tests/lib/with_scratch_db.sh php tests/msp_backup_dump_write_check.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$root = dirname(__DIR__);
$mysqli = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
define('FROM_POST_HANDLER', true);
chdir("$root/admin");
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
$ok('a failed dump or uploads zip removes its temp files and records the failure', (bool) preg_match('~dump_database_streaming\(\$mysqli, \$sqlFile\);\s*zip_uploads\([^\n]*\n\s*\} catch \(\\\\Throwable \$e\) \{~', $src));
$cron = (string) file_get_contents("$root/cron/cron.php");
$ok('every caller takes a failed backup as that: a message, and cron goes on', substr_count($src, 'catch (RuntimeException $e)') >= 3 && (bool) preg_match('~build_backup\(\$mysqli, \'auto\'.*?catch \(RuntimeException \$e\).*?\$result = null;~s', $cron));
echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
