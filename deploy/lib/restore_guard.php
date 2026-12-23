<?php

declare(strict_types=1);

/*
 * RivetMSP - restore input checks for PHP (setup wizard, setup_cli.php, restore drill). The bash counterpart is restore_guard.sh.
 */

require_once __DIR__ . '/sql_dump_filter.php';

const RIVET_PINNED_SQL_MODE = 'STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';
/** Marks a database whose setup has started; replaced by the installation's own mark when it completes. */
const RIVET_DATABASE_SETUP_MARK = 'rivetmsp-setup';

/** The oldest database the database update can start from on MySQL (the same rule as dbEngineProblemFor() in includes/db_privileges.php). */
const RIVET_MYSQL_OLDEST_DATABASE = '2.6.137';

/** The database version a backup's dump holds (settings.config_current_database_version), read as text; '' when it cannot be read. */
function rivetDumpDatabaseVersion(string $path): string
{
    $fh = @fopen($path, 'rb');
    if (!$fh) {
        return '';
    }
    $columns = [];      // of CREATE TABLE settings: the INSERTs of mysqldump do not name the columns
    $creating = false;
    $version = '';
    while ($version === '' && ($line = fgets($fh)) !== false) {
        if ($creating) {
            if (preg_match('/^\s*`([A-Za-z0-9_]+)`/', $line, $m)) {
                $columns[] = $m[1];
            } else {
                $creating = !str_starts_with($line, ')');
            }
            continue;
        }
        if (str_starts_with($line, 'CREATE TABLE `settings` (')) {
            [$creating, $columns] = [true, []];
            continue;
        }
        if (!preg_match('/^INSERT INTO `settings`(?: \(([^)]*)\))? VALUES/', $line, $m)) {
            continue;
        }
        $names = isset($m[1]) ? array_map(static fn ($c) => trim($c, ' `'), explode(',', $m[1])) : $columns;
        // a string never holds a raw newline, so ";" at the end of a line closes the statement (rows may be one per line)
        $statement = substr($line, strlen($m[0]));
        while (!str_ends_with(rtrim($statement), ';') && ($more = fgets($fh)) !== false) {
            $statement .= $more;
        }
        preg_match_all("/'(?:[^'\\\\]++|\\\\.|'')*+'|[(),;]|[^'(),;\\s]++/s", $statement, $tokens);
        $row = [];
        $depth = 0;
        foreach ($tokens[0] as $token) {
            if ($token === '(') {
                $depth++;
            } elseif ($token === ')') {
                if (--$depth === 0) {
                    $values = count($row) === count($names) && $names !== [] ? array_combine($names, $row) : [];
                    if (($values['company_id'] ?? '') === '1' && preg_match('/^\d+(\.\d+){1,3}$/', $values['config_current_database_version'] ?? '')) {
                        $version = $values['config_current_database_version'];
                    }
                    $row = [];
                }
            } elseif ($depth > 0 && $token !== ',') {
                $row[] = trim($token, "'");
            }
        }
    }
    fclose($fh);

    return $version;
}

/**
 * Why the dump at $path must not replace a database on the server that reports $server as SELECT VERSION(), or ''. MariaDB takes any backup.
 * Anything else needs MySQL 8.0 or newer, and takes only a backup the database update can bring up to date there (same two rules as
 * dbEngineProblemFor() in includes/db_privileges.php).
 */
function rivetRestoreEngineRefusal(string $server, string $path): string
{
    if (stripos($server, 'mariadb') !== false) {
        return '';
    }
    if (version_compare($server, '8.0', '<')) {
        return "The database server is MySQL $server. RivetMSP needs MariaDB, or MySQL 8.0 or newer. Restore this backup on one of those.";
    }
    $version = rivetDumpDatabaseVersion($path);
    if ($version !== '' && version_compare($version, RIVET_MYSQL_OLDEST_DATABASE, '>=')) {
        return '';
    }
    $have = $version === '' ? 'a database whose version cannot be read' : "database version $version";

    return "This backup holds $have and the database server is MySQL ($server). On MySQL the database can only be updated from version "
        . RIVET_MYSQL_OLDEST_DATABASE . ' (RivetMSP 26.10.53) or newer. Restore this backup on a MariaDB server.';
}

/** The database comment by which an installation knows its own database (same value as restore_database_mark() in restore_guard.sh). */
function rivetDatabaseMark(string $installationId, string $database): string
{
    return 'rivetmsp:' . substr(hash('sha256', "rivetmsp-database-v1|$installationId|$database"), 0, 32);
}

/** The first column of the first row, or null when the query fails. */
function rivetDatabaseValue(mysqli $db, string $sql): ?string
{
    try {
        $result = $db->query($sql);
        $row = $result instanceof mysqli_result ? $result->fetch_row() : null;

        return $row ? (string) $row[0] : null;
    } catch (mysqli_sql_exception $e) {
        return null;
    }
}

/** A database of the server itself: never a restore target, whatever name was typed. */
function rivetDatabaseIsSystem(string $database): bool
{
    return in_array(strtolower($database), ['mysql', 'sys', 'information_schema', 'performance_schema'], true);
}

/**
 * Lower-case names of the tables the application under $root can create: db.sql, its own code, the numbered updates and RivetCore.
 *
 * @return array<string,true>
 */
function rivetDatabaseKnownTables(string $root): array
{
    $files = ["$root/db.sql"];
    foreach (['admin', 'agent', 'api/v1', 'client', 'cron', 'includes', 'scripts', 'src', 'vendor/rivet/rivet-core/src'] as $dir) {
        if (!is_dir("$root/$dir")) {
            continue;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$dir", FilesystemIterator::SKIP_DOTS)) as $f) {
            if (preg_match('/\.(php|sql)$/', $f->getFilename())) {
                $files[] = $f->getPathname();
            }
        }
    }
    $known = [];
    foreach ($files as $file) {
        if (is_file($file) && preg_match_all('/CREATE\b[^;(\'"]{0,200}?\b(?:TABLE|VIEW)\s+(?:IF\s+NOT\s+EXISTS\s+)?`?([A-Za-z0-9_]+)/i', (string) file_get_contents($file), $m)) {
            foreach ($m[1] as $name) {
                $known[strtolower($name)] = true;
            }
        }
    }

    return $known;
}

/**
 * The names in $tables that the application under $root does not create.
 *
 * @param list<string> $tables
 * @return list<string>
 */
function rivetDatabaseUnknownNames(array $tables, string $root): array
{
    $known = rivetDatabaseKnownTables($root);

    return array_values(array_filter($tables, static fn (string $t): bool => $t !== '' && !isset($known[strtolower($t)])));
}

/** @return list<string> the tables of the connected database that are not this application's */
function rivetDatabaseUnknownTables(mysqli $db, ?string $root = null): array
{
    $names = [];
    $result = $db->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type <> \'VIEW\' ORDER BY table_name');
    while ($row = $result->fetch_row()) {
        $names[] = (string) $row[0];
    }

    return rivetDatabaseUnknownNames($names, $root ?? dirname(__DIR__, 2));
}

/**
 * True when the connected database may be overwritten without asking: it holds nothing, or it carries this installation's mark (or the mark
 * of a setup that did not finish). A database that holds tables of something else, one of the server itself, or one that cannot be read, never.
 */
function rivetDatabaseIsOwnOrEmpty(mysqli $db, string $installationId): bool
{
    $name = (string) rivetDatabaseValue($db, 'SELECT DATABASE()');
    if ($name === '' || rivetDatabaseIsSystem($name)) {
        return false;
    }
    $objects = rivetDatabaseValue($db, 'SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE())'
        . ' + (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = DATABASE())'
        . ' + (SELECT COUNT(*) FROM information_schema.events WHERE event_schema = DATABASE())');
    if ($objects === '0') {
        return true;
    }
    if (rivetDatabaseUnknownTables($db) !== []) {
        return false;
    }
    $comment = (string) rivetDatabaseValue($db, 'SELECT schema_comment FROM information_schema.schemata WHERE schema_name = DATABASE()');

    return $objects !== null && ($comment === RIVET_DATABASE_SETUP_MARK || ($installationId !== '' && $comment === rivetDatabaseMark($installationId, $name)));
}

/** Writes the mark on the connected database; a server without database comments (MySQL) is left unmarked. */
function rivetDatabaseSetMark(mysqli $db, string $mark): void
{
    $name = (string) rivetDatabaseValue($db, 'SELECT DATABASE()');
    try {
        $db->query('ALTER DATABASE `' . str_replace('`', '``', $name) . "` COMMENT = '" . $db->real_escape_string($mark) . "'");
    } catch (mysqli_sql_exception $e) {
        error_log('Could not mark the database: ' . $e->getMessage());
    }
}

/**
 * Marks the connected database as this installation's when it carries no mark at all (an installation set up before marks were written). Call
 * only after a database update that succeeded. Only a database with the application's own core tables and nothing foreign is marked.
 */
function rivetDatabaseAdopt(mysqli $db, string $installationId): void
{
    $name = (string) rivetDatabaseValue($db, 'SELECT DATABASE()');
    if ($installationId === '' || $name === '' || rivetDatabaseIsSystem($name)) {
        return;
    }
    $core = rivetDatabaseValue($db, 'SELECT (SELECT COUNT(*) FROM settings WHERE config_current_database_version IS NOT NULL AND config_current_database_version <> \'\') > 0'
        . ' AND (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN (\'users\', \'tickets\')) = 2');
    if ($core !== '1' || rivetDatabaseUnknownTables($db) !== []) {
        return;
    }
    if (rivetDatabaseValue($db, 'SELECT schema_comment FROM information_schema.schemata WHERE schema_name = DATABASE()') === '') {
        rivetDatabaseSetMark($db, rivetDatabaseMark($installationId, $name));
    }
}

/** A filter that judges a dump against the schemas and version of the server $db is connected to. */
function rivetDumpFilter(mysqli $db): RivetSqlDumpFilter
{
    $deny = [];
    $result = $db->query('SHOW DATABASES');
    while ($row = $result->fetch_row()) {
        $deny[] = (string) $row[0];
    }
    $filter = new RivetSqlDumpFilter($deny, (string) $db->server_info);
    $filter->setOwnSchema((string) rivetDatabaseValue($db, 'SELECT DATABASE()'));

    return $filter;
}

/** Why the dump at $path does not pass the restore input checks, or null. */
function rivetDumpRefusal(mysqli $db, string $path): ?string
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return 'the dump cannot be read';
    }
    try {
        rivetDumpFilter($db)->run($fh);

        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    } finally {
        fclose($fh);
    }
}

/** Why the account $db is connected as cannot create everything in the dump at $path, or null. */
function rivetDumpRightsRefusal(mysqli $db, string $path): ?string
{
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return 'the dump cannot be read';
    }
    try {
        $filter = rivetDumpFilter($db);
        $filter->run($fh);
    } finally {
        fclose($fh);
    }
    $grants = [];
    $result = $db->query('SHOW GRANTS');
    while ($row = $result->fetch_row()) {
        $grants[] = (string) $row[0];
    }
    $definers = $filter->definers();
    $why = rivetImportRefusal($grants, (string) rivetDatabaseValue($db, 'SELECT DATABASE()'), (string) rivetDatabaseValue($db, 'SELECT CURRENT_USER()'),
        (string) $db->server_info, (string) rivetDatabaseValue($db, "SELECT CONCAT(@@global.log_bin, '\t', @@global.log_bin_trust_function_creators)"),
        $definers, $filter->neededPrivileges(), $definers);

    return $why === '' ? null : $why;
}

/** rivetRestoreEngineRefusal() for the server $db is connected to. */
function rivetDumpEngineRefusal(mysqli $db, string $path): string
{
    return rivetRestoreEngineRefusal((string) rivetDatabaseValue($db, 'SELECT VERSION()'), $path);
}

/** Why a statement of the dump at $path is too long for the server $db is connected to, or null. */
function rivetDumpPacketRefusal(mysqli $db, string $path): ?string
{
    $max = (int) rivetDatabaseValue($db, 'SELECT @@max_allowed_packet');
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return 'the dump cannot be read';
    }
    try {
        $filter = rivetDumpFilter($db);
        $filter->setStatementLengthSink(static function (): void {
        });
        $filter->setSinkMaxBytes(max(1, $max - 2));   // the server takes a statement of at most max_allowed_packet - 2 bytes
        $filter->run($fh);

        return null;
    } catch (RuntimeException $e) {
        return $e->getMessage();
    } finally {
        fclose($fh);
    }
}

/**
 * Imports a checked dump through $db, one statement at a time, split by the checker's own scan so that what runs is what was checked.
 * Throws RuntimeException when the dump is refused or a statement fails.
 */
function rivetDumpImport(mysqli $db, string $path): void
{
    if (($why = rivetDumpRefusal($db, $path)) !== null) {
        throw new RuntimeException('the dump did not pass the restore input checks: ' . $why);
    }
    $db->query("SET SESSION sql_mode='" . RIVET_PINNED_SQL_MODE . "'");
    $filter = rivetDumpFilter($db);
    $filter->setStatementSink(static function (string $sql) use ($db): void {
        if ($sql !== '' && $db->query($sql) === false) {
            throw new RuntimeException('SQL error: ' . $db->error);
        }
    });
    $fh = fopen($path, 'rb');
    $done = false;
    try {
        $filter->run($fh);
        $done = true;
    } finally {
        fclose($fh);
        // the in-app dump switches autocommit off and ends with COMMIT; never leave the connection in a transaction
        $db->query($done ? 'COMMIT' : 'ROLLBACK');
        $db->query('SET autocommit = 1');
    }
}

/**
 * The mysql client options every import of a backup uses (see mysql_require_sandbox in restore_guard.sh). Throws when the client cannot
 * switch its commands off.
 *
 * @return list<string>
 */
function rivetMysqlSandboxArgs(string $bin): array
{
    $help = (string) shell_exec(escapeshellarg($bin) . ' --help 2>/dev/null');
    $args = str_contains($help, '--sandbox') ? ['--sandbox'] : (str_contains($help, '--commands') ? ['--commands=OFF'] : []);
    if ($args === [] || !str_contains($help, '--binary-mode')) {
        throw new RuntimeException('this mysql client cannot switch its commands off (--sandbox / --binary-mode), which importing a backup needs');
    }

    return array_merge($args, ['--binary-mode', '--local-infile=0', "--init-command=SET SESSION sql_mode='" . RIVET_PINNED_SQL_MODE . "'"]);
}

/** Above this many other accounts no account commands are printed. */
const RIVET_PRINTED_ACCOUNTS_MAX = 10;

/**
 * For restore.sh, before anything is dropped: why the account that imports cannot create what the dump holds, with the commands that allow it,
 * or ''. $definers are the dump's DEFINER accounts (user@host), $needs the schema privileges its statements need.
 *
 * @param list<string> $grants   SHOW GRANTS of the account
 * @param list<string> $definers
 * @param list<string> $needs
 * @param list<string> $existing accounts of $definers that already exist and must not be given anything by a printed command; "?" = unknown
 */
function rivetImportRefusal(array $grants, string $database, string $account, string $server, string $binlog, array $definers, array $needs, array $existing = []): string
{
    $global = [];
    $held = [];
    $entries = [];
    foreach ($grants as $line) {
        if (!preg_match('/^GRANT (.+?) ON (\*\.\*|`((?:[^`]|``)+)`\.\*) TO /', $line, $m)) {
            continue;
        }
        $privileges = array_map(static fn ($p) => strtoupper(trim($p)), explode(',', $m[1]));
        if ($m[2] === '*.*') {
            $global = array_merge($global, $privileges);
            continue;
        }
        $pattern = str_replace('``', '`', $m[3]);
        preg_match_all('/\\\\.|./su', $pattern, $chars);
        $re = '';
        $literal = 0;
        $wild = false;
        foreach ($chars[0] as $c) {
            if ($c === '%' || $c === '_') {
                $wild = true;
                $re .= $c === '%' ? '.*' : '.';
                continue;
            }
            $re .= preg_quote(strlen($c) > 1 && $c[0] === '\\' ? substr($c, 1) : $c, '/');
            $literal += $wild ? 0 : 1;
        }
        if (preg_match('/^' . $re . '$/ui', $database)) {
            $entries[] = [$wild ? $literal : PHP_INT_MAX, $pattern, $privileges];
        }
    }
    // MariaDB uses only the most specific database entry that matches.
    $entry = null;
    foreach ($entries as $e) {
        if ($entry === null || $e[0] > $entry[0]) {
            $entry = $e;
        } elseif ($e[0] === $entry[0]) {
            $entry[2] = array_merge($entry[2], $e[2]);
        }
    }
    $held = array_merge($global, $entry[2] ?? []);
    $quote = static fn (string $v): string => '`' . str_replace('`', '``', $v) . '`';
    $plain = static fn (string $a): bool => preg_match('/^[A-Za-z0-9_.$-]+@[A-Za-z0-9_.%:-]+$/', $a) === 1;
    $who = static function (string $a) use ($quote): string {
        $at = (int) strrpos($a, '@');

        return $quote(substr($a, 0, $at)) . '@' . $quote(substr($a, $at + 1));
    };
    $lower = static function (string $a): string {
        $at = (int) strrpos($a, '@');

        return substr($a, 0, $at + 1) . strtolower(substr($a, $at + 1));
    };
    if (!$plain($account) || !preg_match('/^[A-Za-z0-9_.$-]+$/', $database)) {
        $account = '';
    }
    $sql = static fn (string $statement): string => "  sudo mysql -e '$statement'";
    $out = [];

    if (in_array('CREATE VIEW', $needs, true)) {
        $needs[] = 'SHOW VIEW';   // without it the next backup cannot read the views back
    }
    $missing = in_array('ALL PRIVILEGES', $held, true) ? [] : array_values(array_unique(array_diff($needs, $held)));
    if ($missing) {
        $out[] = 'It lacks ' . implode(', ', $missing) . " on '$database'. On the database server, run:";
        $out[] = $account === '' ? '  (grant these to the account in config.php)'
            : $sql('GRANT ' . implode(', ', $missing) . ' ON ' . $quote($entry[1] ?? addcslashes($database, '_%\\')) . '.* TO ' . $who($account) . ';');
    }

    $mariadb = stripos($server, 'mariadb') !== false;
    $definerRight = $mariadb ? 'SET USER' : (version_compare(preg_replace('/[^0-9.].*$/', '', $server), '8.2.0', '>=') ? 'SET_ANY_DEFINER' : 'SET_USER_ID');
    $others = array_values(array_filter($definers, static fn (string $d): bool => $d !== '' && ($account === '' || $d !== $lower($account))));
    if ($others && !array_intersect(['SUPER', 'SET USER', 'SET_USER_ID', 'SET_ANY_DEFINER', 'ALL PRIVILEGES'], $global)) {
        // An account that is already there (or a system account) is never given anything by a printed command.
        $taken = array_values(array_filter($others, static fn (string $d): bool => in_array('?', $existing, true) || in_array($d, $existing, true)
            || preg_match('/^(root|mysql[.a-z_]*|mariadb[.a-z_]*|debian-sys-maint)@/i', $d) === 1));
        if ($taken) {
            return 'This backup uses the database account ' . implode(', ', array_map(static fn ($d) => preg_replace('/[^\x20-\x7e]/', '?', substr($d, 0, 120)), array_slice($taken, 0, 3)))
                . ". Restore it only if you know this backup. No command is printed for it: to go on, do it by hand (deploy/README.md, \"Objects of another database account\").";
        }
        $out[] = 'It holds objects of another database account (' . implode(', ', array_map(static fn ($d) => preg_replace('/[^\x20-\x7e]/', '?', $d), array_slice($others, 0, 3)))
            . '). Creating them needs that account to exist and ' . $definerRight . '. On the database server, run:';
        if (count($others) > RIVET_PRINTED_ACCOUNTS_MAX) {
            $out[] = '  (' . count($others) . ' accounts, too many to print as commands: deploy/README.md, "Objects of another database account")';
        } elseif ($account !== '' && array_filter($others, $plain) === $others) {
            foreach ($others as $d) {
                $out[] = $sql('CREATE USER IF NOT EXISTS ' . $who($d) . ' ACCOUNT LOCK; GRANT ALL PRIVILEGES ON ' . $quote(addcslashes($database, '_%\\')) . '.* TO ' . $who($d) . ';');
            }
            $out[] = $sql("GRANT $definerRight ON *.* TO " . $who($account) . ';');
            $out[] = 'and take the last one back once the restore is done:';
            $out[] = $sql("REVOKE $definerRight ON *.* FROM " . $who($account) . ';');
            $out[] = 'Keep the locked account: views or triggers in this backup belong to it and stop working without it.';
        } else {
            $out[] = "  (the account names cannot be put into a command: grant $definerRight by hand)";
        }
    }

    if ($binlog === "1\t0" && array_intersect(['TRIGGER', 'CREATE ROUTINE'], $needs) && !in_array('SUPER', $global, true)) {
        $out[] = 'The server has the binary log on, so it does not let this account create triggers or functions. Run:';
        $out[] = $sql('SET GLOBAL log_bin_trust_function_creators=1;');
    }

    return implode("\n", $out);
}

// restore_guard.sh: SHOW GRANTS on standard input.
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__ && ($argv[1] ?? '') === 'rights' && count($argv) === 9) {
    $lines = static fn (string $f): array => array_values(array_filter((array) file($f, FILE_IGNORE_NEW_LINES), 'strlen'));
    echo rivetImportRefusal(preg_split('/\r?\n/', (string) stream_get_contents(STDIN)), $argv[2], $argv[3], $argv[4], $argv[5], $lines($argv[6]), $lines($argv[7]), $lines($argv[8]));
}

// restore_guard.sh: the server's version and the dump as arguments.
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__ && ($argv[1] ?? '') === 'engine' && count($argv) === 4) {
    echo rivetRestoreEngineRefusal($argv[2], $argv[3]);
}

// restore_guard.sh: table names on standard input, the application folder as argument; prints those that are not the application's.
if (PHP_SAPI === 'cli' && realpath($argv[0] ?? '') === __FILE__ && ($argv[1] ?? '') === 'unknown') {
    foreach (rivetDatabaseUnknownNames(preg_split('/\r?\n/', (string) stream_get_contents(STDIN), -1, PREG_SPLIT_NO_EMPTY), (string) ($argv[2] ?? '')) as $name) {
        echo preg_replace('/[^A-Za-z0-9_$-]/', '?', $name), "\n";
    }
}
