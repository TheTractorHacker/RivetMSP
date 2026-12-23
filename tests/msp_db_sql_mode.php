<?php
// The app's queries are written for MariaDB's defaults. MySQL also switches on ONLY_FULL_GROUP_BY (and NO_ZERO_DATE / NO_ZERO_IN_DATE),
// which rejects list pages such as Clients and Assets, so each connection to MySQL drops those three.
// Run: SCRATCH_TABLES="settings" bash tests/lib/with_scratch_db.sh php tests/msp_db_sql_mode.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0;
$ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };
$root = dirname(__DIR__);

require $root . '/includes/db_sql_mode.php';

$ok('MariaDB is left alone', dbSqlModeStatement('11.8.3-MariaDB-ubu2404') === '' && dbSqlModeStatement('5.5.5-10.11.6-MariaDB') === '');
$ok('MySQL gets a statement', dbSqlModeStatement('8.0.46') !== '' && dbSqlModeStatement('8.4.13') !== '');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$mode = function () use ($db): array { return explode(',', (string) $db->query('SELECT @@SESSION.sql_mode')->fetch_row()[0]); };

// The statement itself, run on a server: the three go wherever they stand in the list, everything else stays.
foreach ([
    'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION',
    'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY',
    'STRICT_TRANS_TABLES',
] as $start) {
    $db->query("SET SESSION sql_mode='" . $start . "'");
    $before = $mode();
    $db->query(dbSqlModeStatement('8.4.13'));
    $want = array_values(array_diff($before, ['ONLY_FULL_GROUP_BY', 'NO_ZERO_DATE', 'NO_ZERO_IN_DATE']));
    $ok("from $start: only the three are removed", $mode() === $want);
}

$db->query("SET SESSION sql_mode='ONLY_FULL_GROUP_BY'");
dbUseAppSqlMode($db);
$isMaria = stripos($db->server_info, 'mariadb') !== false;
$ok('dbUseAppSqlMode applies it to MySQL and not to MariaDB', in_array('ONLY_FULL_GROUP_BY', $mode(), true) === $isMaria);

// Wiring: both places that open the app's connection, and no page with a grouped query that connects some other way.
$ok('functions.php applies it', str_contains((string) file_get_contents($root . '/functions.php'), 'dbUseAppSqlMode($mysqli)'));
$ok('includes/db.php applies it', str_contains((string) file_get_contents($root . '/includes/db.php'), 'dbUseAppSqlMode($mysqli)'));
$missed = [];
$scanned = 0;
$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    fn($f) => !($f->isDir() && in_array($f->getFilename(), ['vendor', 'plugins', 'tests', '.git', 'uploads'], true))));
foreach ($walk as $file) {
    if ($file->getExtension() !== 'php') continue;
    $src = (string) file_get_contents($file->getPathname());
    if (!preg_match('~^\s*(?:require|include)(?:_once)?\b[^;\n]*config\.php~m', $src)) continue;
    $scanned++;
    if (stripos($src, 'group by') !== false && !preg_match('~^\s*(?:require|include)(?:_once)?\b[^;\n]*(?:functions\.php|includes/db\.php|inc_all\w*\.php|check_login\.php)~m', $src)) {
        $missed[] = substr($file->getPathname(), strlen($root) + 1);
    }
}
$ok('no file connects from config.php and runs a grouped query without it' . ($missed ? ': ' . implode(', ', $missed) : ''), $scanned > 20 && $missed === []);

echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
