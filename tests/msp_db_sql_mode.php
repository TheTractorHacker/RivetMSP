<?php
// The app's queries are written for MariaDB's defaults. MySQL also switches on ONLY_FULL_GROUP_BY and NO_ZERO_DATE,
// which reject list pages such as Clients and Assets and the asset import, so each connection to MySQL drops those two.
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
    'NO_ZERO_DATE,STRICT_ALL_TABLES,NO_ZERO_IN_DATE',
    'STRICT_TRANS_TABLES,ONLY_FULL_GROUP_BY',
    'STRICT_TRANS_TABLES',
] as $start) {
    $db->query("SET SESSION sql_mode='" . $start . "'");
    $before = $mode();
    $db->query(dbSqlModeStatement('8.4.13'));
    $want = array_values(array_diff($before, ['ONLY_FULL_GROUP_BY', 'NO_ZERO_DATE']));
    $ok("from $start: only the two are removed, strict mode stays", $mode() === $want);
}

$db->query("SET SESSION sql_mode='ONLY_FULL_GROUP_BY'");
dbUseAppSqlMode($db);
$isMaria = stripos($db->server_info, 'mariadb') !== false;
$ok('dbUseAppSqlMode applies it to MySQL and not to MariaDB', in_array('ONLY_FULL_GROUP_BY', $mode(), true) === $isMaria);

// Wiring: every file that opens the app's connection sets the mode, directly or through functions.php / includes/db.php.
$missed = [];
$scanned = 0;
$walk = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
    fn($f) => !($f->isDir() && in_array($f->getFilename(), ['vendor', 'plugins', 'tests', '.git', 'uploads'], true))));
$connects = '~^\s*(?:(?:require|include)(?:_once)?\b[^;\n]*(?:config\.php|includes/db\.php)|\$\w+\s*=\s*@?(?:mysqli_connect\(\$|new \\\\?mysqli\(\$))~m';
$sets = '~^\s*(?:require|include)(?:_once)?\b[^;\n]*(?:functions\.php|includes/db\.php|inc_all\w*\.php|check_login\.php)|dbUseAppSqlMode\(~m';
foreach ($walk as $file) {
    if ($file->getExtension() !== 'php') continue;
    $src = (string) file_get_contents($file->getPathname());
    $path = substr($file->getPathname(), strlen($root) + 1);
    if (!preg_match($connects, $src, $m, PREG_OFFSET_CAPTURE)) continue;
    $scanned++;
    // includes/db.php is checked above. table_snapshot.php runs from the installed tools against any app version and only counts rows.
    if ($path !== 'includes/db.php' && $path !== 'deploy/lib/table_snapshot.php' && !preg_match($sets, substr($src, $m[0][1]))) {
        $missed[] = $path;
    }
}
$ok('functions.php applies it', str_contains((string) file_get_contents($root . '/functions.php'), 'dbUseAppSqlMode($mysqli)'));
$ok('includes/db.php applies it', str_contains((string) file_get_contents($root . '/includes/db.php'), 'dbUseAppSqlMode($mysqli)'));
$ok('the restore drill sets it on its own connection', str_contains((string) file_get_contents($root . '/src/Recovery/RestoreDrill.php'), 'dbUseAppSqlMode($m)'));
$ok('every file that connects sets the mode' . ($missed ? ': ' . implode(', ', $missed) : ''), $scanned > 40 && $missed === []);

echo $fail ? "$fail FAILED\n" : "ALL PASSED\n";
exit($fail ? 1 : 0);
