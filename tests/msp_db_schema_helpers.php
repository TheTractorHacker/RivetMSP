<?php
// Database steps add columns and indexes through one helper: MySQL has no "ADD COLUMN IF NOT EXISTS" / "ADD INDEX IF NOT EXISTS", so a step
// written that way stops there half way. Steps up to 2.6.137 are history and are not checked.
// Run: SCRATCH_TABLES="settings" bash tests/lib/with_scratch_db.sh php tests/msp_db_schema_helpers.php
if (getenv('RIVETMSP_TEST_DB') !== '1' || !preg_match('/scratch/i', (string) getenv('RIVETMSP_TEST_DB_NAME'))) { fwrite(STDERR, "scratch DB only\n"); exit(2); }
$fail = 0;
$ok = function (string $n, bool $c) use (&$fail) { echo ($c ? 'ok   ' : 'FAIL ') . $n . "\n"; $fail += $c ? 0 : 1; };

// The check on the steps themselves.
$src = (string) file_get_contents(__DIR__ . '/../admin/database_updates.php');
$from = strpos($src, "== '2.6.137'");
$code = preg_replace('~^\s*//.*$~m', '', substr($src, (int) $from));
$bad = '~\b(?:ADD|DROP|MODIFY|CHANGE)\s+(?:COLUMN\s+|UNIQUE\s+)?(?:KEY\s+|INDEX\s+)?(?:`[^`]*`\s+)?IF\s+(?:NOT\s+)?EXISTS\b|\bCREATE\s+(?:UNIQUE\s+)?INDEX\s+IF\s+NOT\s+EXISTS\b~i';
preg_match_all($bad, $code, $m);
$ok('steps after 2.6.137 use no MariaDB-only IF [NOT] EXISTS on columns or indexes (use dbAddMissing)' . ($m[0] ? ': ' . implode(' | ', array_slice($m[0], 0, 4)) : ''), $from !== false && $m[0] === []);
$ok('the check itself finds each form', preg_match($bad, 'ADD COLUMN IF NOT EXISTS `a`') && preg_match($bad, 'ADD INDEX IF NOT EXISTS `a`') && preg_match($bad, 'ADD UNIQUE KEY IF NOT EXISTS `a`') && preg_match($bad, 'CREATE INDEX IF NOT EXISTS a') && preg_match($bad, 'DROP COLUMN IF EXISTS a') && !preg_match($bad, 'CREATE TABLE IF NOT EXISTS `a`'));

$ok('text made from a number names its collation before it is compared (MySQL 8 refuses otherwise)', !preg_match('~=\\s*CAST\\([^)]*AS CHAR\\)~i', $code));

require __DIR__ . '/../includes/db_schema_helpers.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli('localhost', getenv('RIVETMSP_TEST_DB_USER'), getenv('RIVETMSP_TEST_DB_PASS'), getenv('RIVETMSP_TEST_DB_NAME'));
$db->query('DROP TABLE IF EXISTS `helper_t`');
$db->query('CREATE TABLE `helper_t` (`id` int NOT NULL, `name` varchar(20) DEFAULT NULL, KEY `idx_name` (`name`))');
$cols = ['first' => "varchar(10) NOT NULL DEFAULT '' AFTER `id`", 'second' => 'datetime DEFAULT NULL AFTER `first`', 'name' => 'varchar(99)'];
$idx = ['idx_name' => ['id'], 'idx_first' => ['first', 'second']];
dbAddMissing($db, 'helper_t', $cols, $idx);
$schema = (string) $db->query('SHOW CREATE TABLE `helper_t`')->fetch_row()[1];
$ok('missing columns are added in order', (bool) preg_match('/`id`.*`first`.*`second`.*`name`/s', $schema));
$ok('an existing column is left as it is', str_contains($schema, '`name` varchar(20)'));
$ok('a missing index is added over its columns', str_contains($schema, 'KEY `idx_first` (`first`,`second`)'));
$ok('an existing index is left as it is', str_contains($schema, 'KEY `idx_name` (`name`)'));
dbAddMissing($db, 'helper_t', $cols, $idx);
$ok('a second run changes nothing', (string) $db->query('SHOW CREATE TABLE `helper_t`')->fetch_row()[1] === $schema);
$db->query('DROP TABLE `helper_t`');
exit($fail ? 1 : 0);
