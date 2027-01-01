<?php
// Files uploaded before names became random are called md5(content) plus two characters, and /uploads/ is served without a sign-in,
// so someone who has a file's bytes can find it. This gives those files random names and moves the database references with them.
// Links already sent out (in e-mail, for example) to an old name stop working. Take a backup first.
//
//   sudo -u www-data php scripts/rename_legacy_uploads.php                        preview, changes nothing
//   sudo -u www-data php scripts/rename_legacy_uploads.php --apply --map=<file>   rename; <file> records old and new names
//   sudo -u www-data php scripts/rename_legacy_uploads.php --undo=<file>          put the old names back
//
// Keep <file> outside the application folder. Logs and the audit trail keep the old names: they record what happened.
if (php_sapi_name() !== 'cli') { die("This script can only be run from the command line.\n"); }
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/db_sql_mode.php';
dbUseAppSqlMode($mysqli);
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

$opt = getopt('', ['apply', 'map:', 'undo:']);
$uploads = realpath(__DIR__ . '/../uploads') ?: exit("No uploads folder.\n");
$pattern = '[a-f0-9]{32}[A-Za-z0-9_-]{2}\\.[A-Za-z0-9]+';
$stop = static function (string $why): never { fwrite(STDERR, "$why\n"); exit(1); };

/** Every text column that may hold a file name, without the logs and the audit trail. @return list<array{string,string}> */
function renameColumns(mysqli $db): array
{
    $out = [];
    $r = $db->query("SELECT c.TABLE_NAME, c.COLUMN_NAME FROM information_schema.COLUMNS c
        JOIN information_schema.TABLES t ON t.TABLE_SCHEMA = c.TABLE_SCHEMA AND t.TABLE_NAME = c.TABLE_NAME AND t.TABLE_TYPE = 'BASE TABLE'
        WHERE c.TABLE_SCHEMA = DATABASE() AND c.DATA_TYPE IN ('char','varchar','tinytext','text','mediumtext','longtext','json')");
    while ($row = $r->fetch_row()) {
        if ($row[0] === 'logs' || str_starts_with($row[0], 'audit_') || str_ends_with($row[0], '_log')) { continue; }
        $out[] = [$row[0], $row[1]];
    }

    return $out;
}

function renameReferences(mysqli $db, array $columns, string $from, string $to): void
{
    foreach ($columns as [$t, $c]) {
        $like = $db->real_escape_string(addcslashes($from, '%_\\'));
        $db->query("UPDATE `$t` SET `$c` = REPLACE(`$c`, '" . $db->real_escape_string($from) . "', '" . $db->real_escape_string($to) . "') WHERE `$c` LIKE '%$like%'");
    }
}

/** The new name exists before any reference moves and the old one goes last, so an interrupted run leaves no broken reference. */
function renameOne(mysqli $db, array $columns, string $old, string $new): bool
{
    if (!is_file($new) && !@link($old, $new) && !@copy($old, $new)) { return false; }
    renameReferences($db, $columns, basename($old), basename($new));

    return !is_file($old) || @unlink($old);
}

if (isset($opt['undo'])) {
    $fh = @fopen((string) $opt['undo'], 'r') ?: $stop('Cannot read the map file.');
    $columns = renameColumns($mysqli);
    $n = 0;
    while (($line = fgetcsv($fh, null, ',', '"', '')) !== false) {
        [$old, $new] = $line + [1 => ''];
        if (str_contains("$old$new", '..') || !str_starts_with($old, "$uploads/") || !str_starts_with($new, "$uploads/")) { $stop("Unexpected line in the map file: $old"); }
        if (is_file($new) || is_file($old)) {
            if (!renameOne($mysqli, $columns, $new, $old)) { $stop("Could not restore $old"); }
            $n++;
        }
    }
    echo "$n file(s) restored to their old names.\n";
    exit(0);
}

$files = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS)) as $f) {
    if ($f->isFile() && !$f->isLink() && preg_match("/^$pattern$/", $f->getFilename())) { $files[] = $f->getPathname(); }
}
if (!isset($opt['apply'])) {
    echo count($files) . " file(s) have an old, guessable name. Nothing was changed. To rename them: --apply --map=<file>\n";
    exit(0);
}
if (empty($opt['map'])) { $stop('--apply needs --map=<file>, the record that lets you undo.'); }
$fh = @fopen((string) $opt['map'], 'x') ?: $stop('Cannot create the map file (it must not exist yet).');
$columns = renameColumns($mysqli);
$n = 0;
foreach ($files as $old) {
    $new = dirname($old) . '/' . bin2hex(random_bytes(16)) . '.' . pathinfo($old, PATHINFO_EXTENSION);
    fputcsv($fh, [$old, $new], ',', '"', '');
    fflush($fh);
    if (!renameOne($mysqli, $columns, $old, $new)) { $stop("Could not rename $old. Run again, or undo with --undo={$opt['map']}"); }
    $n++;
}
echo "$n file(s) renamed. Undo: --undo={$opt['map']}\n";
