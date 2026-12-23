<?php

/*
 * Is a backup's database version supported by the installed code? Reads the dump as text: nothing is imported or executed.
 *
 * Used by deploy/lib/version_check.sh (CLI) and by the setup wizard (require this file).
 *
 *   php backup_version.php <dump.sql> <app-dir>/includes/database_version.php   (installed Core migration ids on stdin, one per line)
 *
 * Prints verdict (newer|older|same|unknown), the backup's version, what the installed code supports and, for unknown, what could not be read.
 */

require_once __DIR__ . '/restore_guard.php';   // rivetDumpDatabaseVersion()

/** @return list<string> the RivetCore migration ids the dump records as applied */
function backupCoreMigrations(string $dump): array
{
    $ids = [];
    $fh = @fopen($dump, 'rb');
    if (!$fh) {
        return $ids;
    }
    while (($line = fgets($fh)) !== false) {
        if (!str_starts_with($line, 'INSERT INTO `rivet_core_migrations`')) {
            continue;
        }
        // rows may be one per line; a value never holds a raw newline, so ";" at the end of a line closes the statement
        $statement = $line;
        while (!str_ends_with(rtrim($statement), ';') && ($more = fgets($fh)) !== false) {
            $statement .= $more;
        }
        preg_match_all("/'(\\d{4}_[A-Za-z0-9_]+)'/", $statement, $m);
        $ids = array_merge($ids, $m[1]);
    }
    fclose($fh);

    return $ids;
}

/** LATEST_DATABASE_VERSION of includes/database_version.php, read as text (the file is never executed here); '' when unreadable. */
function backupVersionOfCode(string $file): string
{
    return preg_match('/LATEST_DATABASE_VERSION[\'"]\s*,\s*[\'"](\d+(?:\.\d+){1,3})[\'"]/', (string) @file_get_contents($file), $m) ? $m[1] : '';
}

/**
 * @param list<string> $codeCore ids the installed rivet-core knows; empty when that list could not be read
 * @return array{verdict: string, backup: string, code: string, why: string}
 */
function backupVersionCompare(string $dump, string $versionFile, array $codeCore): array
{
    $db = rivetDumpDatabaseVersion($dump);
    $core = backupCoreMigrations($dump);
    $code = backupVersionOfCode($versionFile);
    $unknownCore = $codeCore === [] ? [] : array_values(array_diff($core, $codeCore));
    if ($unknownCore !== [] || ($db !== '' && $code !== '' && version_compare($db, $code, '>'))) {
        $verdict = 'newer';
    } elseif ($db === '' || $code === '' || ($core !== [] && $codeCore === [])) {
        $verdict = 'unknown';
    } else {
        $verdict = version_compare($db, $code, '<') || array_diff($codeCore, $core) !== [] ? 'older' : 'same';
    }
    $why = '';
    if ($verdict === 'unknown') {
        $why = $db === '' ? "the backup's database version cannot be read"
            : ($code === '' ? "the installed code's database version cannot be read"
                : "the installed code's list of RivetCore migrations cannot be read (check vendor/), so the backup's migrations cannot be checked");
    }

    return [
        'verdict' => $verdict,
        'backup' => 'database version ' . ($db ?: 'unreadable') . ($unknownCore === [] ? '' : ', Core migration(s) ' . implode(' ', $unknownCore)),
        'code' => 'database version ' . ($code ?: 'unreadable') . ($codeCore === [] ? ', Core migration list unreadable' : ''),
        'why' => $why,
    ];
}

/**
 * The setup wizard's check, before the restore changes anything.
 *
 * @return array{refusal: string, warning: string} refusal: why not to restore ('' to go on); warning: what to say afterwards
 */
function backupVersionGate(string $dump, string $appDir, bool $unknownOk): array
{
    $codeCore = [];
    if (class_exists(\RivetCore\Migration\CoreMigrations::class)) {
        foreach (\RivetCore\Migration\CoreMigrations::all() as $migration) {
            $codeCore[] = $migration->id();
        }
    }
    $v = backupVersionCompare($dump, $appDir . '/includes/database_version.php', $codeCore);
    $both = "Backup: {$v['backup']}. Installed code: {$v['code']}.";
    if ($v['verdict'] === 'newer') {
        return ['refusal' => "this backup is newer than the installed code. $both There is no override, because older code does not work with a newer database. Install the beta branch, or a newer release, then restore again.", 'warning' => ''];
    }
    if ($v['verdict'] === 'unknown' && !$unknownOk) {
        return ['refusal' => "the version cannot be compared, because {$v['why']}. $both It is refused because a backup newer than the code would not work here, and that cannot be ruled out. To override, if you know this backup is not newer, tick \"Restore even if the version is unknown\" and send it again.", 'warning' => ''];
    }
    if ($v['verdict'] === 'same') {
        return ['refusal' => '', 'warning' => ''];
    }
    $what = $v['verdict'] === 'older' ? 'This backup is older than the installed code.' : "The backup's version was not compared.";

    return ['refusal' => '', 'warning' => "$what $both Run the database update now: cd $appDir/scripts && sudo -u www-data php update_cli.php --update_db"];
}

if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__) {
    $codeCore = array_values(array_filter(array_map('trim', (array) file('php://stdin'))));
    echo implode("\n", backupVersionCompare($argv[1] ?? '', $argv[2] ?? '', $codeCore)), "\n";
}
