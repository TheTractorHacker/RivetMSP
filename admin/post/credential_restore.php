<?php

/*
 * ITFlow - POST request handler for the Credential Restore tool
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

/**
 * MSP-DS-38: the uploaded db.sql is never executed as-is. An INSERT line is accepted only when, after the
 * table name, it is "(`col`, ...) VALUES (literal, ...), (...);" where every literal is a quoted string, NULL,
 * a number, a hex literal or _binary 'string'. Anything else (INSERT ... SELECT, functions, sub-queries) is dropped.
 */
function credentialRestoreSafeInsertTail(string $tail): bool {
    $len = strlen($tail);
    $i = 0;
    if (preg_match('/\G\((?:`[A-Za-z0-9_]+`(?:, ?)?)+\) /', $tail, $m, 0, $i)) {
        $i += strlen($m[0]);
    }
    if (substr($tail, $i, 7) !== 'VALUES ') {
        return false;
    }
    $i += 7;
    while (true) {
        if (($tail[$i] ?? '') !== '(') {
            return false;
        }
        $i++;
        while (true) {
            // one literal
            $c = $tail[$i] ?? '';
            if ($c === "'") {
                $i++;
                while (true) {
                    if ($i >= $len) {
                        return false;
                    }
                    $c = $tail[$i];
                    if ($c === '\\') {
                        $i += 2;
                        continue;
                    }
                    if ($c === "'") {
                        if (($tail[$i + 1] ?? '') === "'") {
                            $i += 2;
                            continue;
                        }
                        $i++;
                        break;
                    }
                    $i++;
                }
            } elseif (preg_match('/\G(?:NULL|0x[0-9A-Fa-f]+|-?[0-9]+(?:\.[0-9]+)?(?:[eE][-+]?[0-9]+)?)/', $tail, $m, 0, $i)) {
                $i += strlen($m[0]);
            } elseif (substr($tail, $i, 8) === "_binary " && ($tail[$i + 8] ?? '') === "'") {
                $i += 8;
                continue;
            } else {
                return false;
            }
            $c = $tail[$i] ?? '';
            if ($c === ',') {
                $i++;
                if (($tail[$i] ?? '') === ' ') {
                    $i++;
                }
                continue;
            }
            if ($c === ')') {
                $i++;
                break;
            }
            return false;
        }
        $c = $tail[$i] ?? '';
        if ($c === ',') {
            $i++;
            if (($tail[$i] ?? '') === ' ') {
                $i++;
            }
            continue;
        }
        return substr($tail, $i) === ';';
    }
}

/**
 * MSP-DS-38: a CREATE TABLE body line is a column/key definition: no statement text outside quotes, balanced
 * parentheses, no SELECT/UNION/INTO/FROM, and the closing line is only table options.
 */
function credentialRestoreSafeCreateLine(string $line, bool $last): bool {
    if ($last) {
        return (bool) preg_match('/^\) ENGINE=\w+(?: (?:AUTO_INCREMENT|DEFAULT CHARSET|CHARSET|COLLATE|ROW_FORMAT)=\w+| DEFAULT CHARSET=\w+)*;?$/', $line);
    }
    $stripped = preg_replace("/'(?:[^'\\\\]|\\\\.|'')*'/s", "''", $line);
    if ($stripped === null || !preg_match('/^[\w\s`(),.\-:=\']*$/', $stripped)) {
        return false;
    }
    if (preg_match('/\b(SELECT|UNION|INTO|FROM|INSERT|DELETE|DROP|GRANT)\b/i', $stripped)) {
        return false;
    }
    // MSP-DATA-7: the character allow-list above is not a grammar. A parenthesis after DEFAULT or AS is an EXPRESSION (DEFAULT (sleep(30)),
    // GENERATED ALWAYS AS (benchmark(...)), DEFAULT (load_file(...))) that the server evaluates on every insert/select of the staging
    // table. Legit dumps only have literals, NULL and current_timestamp() there. Backticked identifiers are blanked first so a column
    // named `default(` cannot confuse the scan.
    $bare = preg_replace('/`[^`]*`/', '``', $stripped);
    if ($bare === null || preg_match('/\b(?:DEFAULT|AS)\s*\(/i', $bare)) {
        return false;
    }
    // Any other name followed by "(" must be a column type, a key clause or current_timestamp() - never a function call.
    if (preg_match_all('/\b([A-Za-z_]\w*)\s*\(/', $bare, $fm)) {
        foreach ($fm[1] as $fn) {
            if (!in_array(strtolower($fn), ['int', 'tinyint', 'smallint', 'mediumint', 'bigint', 'integer', 'varchar', 'char', 'varbinary', 'binary', 'decimal', 'numeric',
                'float', 'double', 'bit', 'datetime', 'timestamp', 'time', 'year', 'enum', 'set', 'key', 'index', 'current_timestamp', 'unique', 'primary', 'fulltext'], true)) {
                return false;
            }
        }
    }
    $depth = 0;
    foreach (str_split($stripped) as $ch) {
        if ($ch === '(') {
            $depth++;
        } elseif ($ch === ')') {
            $depth--;
            if ($depth < 0) {
                return false;
            }
        }
    }
    return $depth === 0;
}

/**
 * RT1121-R2 (MSP-DATA-7): the CREATE TABLE statement validated as ONE unit (the lines joined), by a real tokenizer and a small grammar, not
 * line by line. An expression can start on one line and continue on the next, so the per-line check above cannot see it. Only plain column
 * definitions (name, type, optional (n[,m]) or enum values, UNSIGNED/ZEROFILL, CHARACTER SET/COLLATE, NULL/NOT NULL, DEFAULT NULL | a quoted
 * literal | a number | current_timestamp([n]), AUTO_INCREMENT, ON UPDATE current_timestamp([n]), COMMENT 'x') and plain key definitions
 * ([PRIMARY|UNIQUE|FULLTEXT|SPATIAL] KEY [name] (col[(n)] [ASC|DESC], ...)) are accepted. GENERATED / AS / VIRTUAL / PERSISTENT / STORED / CHECK
 * / functions / sub-selects are not in the grammar, so they are refused wherever they hide.
 *
 * @param string[] $bodyLines the lines between "CREATE TABLE ... (" and the closing ") ENGINE=..." line
 */
function credentialRestoreSafeCreateStatement(array $bodyLines): bool {
    $text = implode("\n", $bodyLines);
    if ($text === '' || strlen($text) > 200000) {
        return false;
    }
    // tokenize
    $tokens = [];
    $n = strlen($text);
    $i = 0;
    while ($i < $n) {
        $c = $text[$i];
        if (ctype_space($c)) {
            $i++;
            continue;
        }
        if ($c === "'") {
            if (!preg_match("/\G'(?:[^'\\\\]|\\\\.|'')*'/s", $text, $m, 0, $i)) {
                return false;
            }
            $tokens[] = ['s', $m[0]];
            $i += strlen($m[0]);
        } elseif ($c === '`') {
            if (!preg_match('/\G`(?:[^`]|``)+`/', $text, $m, 0, $i)) {
                return false;
            }
            $tokens[] = ['i', $m[0]];
            $i += strlen($m[0]);
        } elseif (preg_match('/\G-?\d+(?:\.\d+)?/', $text, $m, 0, $i)) {
            $tokens[] = ['n', $m[0]];
            $i += strlen($m[0]);
        } elseif (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*/', $text, $m, 0, $i)) {
            $tokens[] = ['w', strtolower($m[0])];
            $i += strlen($m[0]);
        } elseif (strpos('(),=', $c) !== false) {
            $tokens[] = ['p', $c];
            $i++;
        } else {
            return false;   // ; . - + * / @ # { } etc. never occur in a plain column or key definition
        }
    }
    // split into definitions at top-level commas
    $defs = [[]];
    $depth = 0;
    foreach ($tokens as $t) {
        if ($t[0] === 'p' && $t[1] === '(') {
            $depth++;
        } elseif ($t[0] === 'p' && $t[1] === ')') {
            if (--$depth < 0) {
                return false;
            }
        }
        if ($depth === 0 && $t[0] === 'p' && $t[1] === ',') {
            $defs[] = [];
            continue;
        }
        $defs[count($defs) - 1][] = $t;
    }
    if ($depth !== 0) {
        return false;
    }
    $types = ['int', 'tinyint', 'smallint', 'mediumint', 'bigint', 'integer', 'varchar', 'char', 'varbinary', 'binary', 'decimal', 'numeric', 'float',
        'double', 'real', 'bit', 'bool', 'boolean', 'datetime', 'timestamp', 'time', 'date', 'year', 'enum', 'set', 'text', 'tinytext', 'mediumtext',
        'longtext', 'blob', 'tinyblob', 'mediumblob', 'longblob'];
    $isW = static fn (?array $t, string $w): bool => $t !== null && $t[0] === 'w' && $t[1] === $w;
    foreach ($defs as $d) {
        $k = count($d);
        if ($k < 2) {
            return false;   // empty definition (stray comma) or a bare word
        }
        $p = 0;
        $isKey = false;
        if ($d[0][0] === 'w' && in_array($d[0][1], ['primary', 'unique', 'fulltext', 'spatial'], true)) {
            $p = 1;
            $isKey = true;
        }
        if ($d[$p][0] === 'w' && in_array($d[$p][1], ['key', 'index'], true)) {
            $isKey = true;
            $p++;
        } elseif ($isKey) {
            return false;
        }
        if ($isKey) {
            if (($d[$p][0] ?? '') === 'i') {
                $p++;   // key name
            }
            if (!isset($d[$p]) || $d[$p] !== ['p', '(']) {
                return false;
            }
            $p++;
            while (true) {
                if (($d[$p][0] ?? '') !== 'i') {
                    return false;
                }
                $p++;
                if (isset($d[$p]) && $d[$p] === ['p', '(']) {   // prefix length: `col`(10)
                    if (($d[$p + 1][0] ?? '') !== 'n' || ($d[$p + 2] ?? null) !== ['p', ')']) {
                        return false;
                    }
                    $p += 3;
                }
                if ($isW($d[$p] ?? null, 'asc') || $isW($d[$p] ?? null, 'desc')) {
                    $p++;
                }
                if (isset($d[$p]) && $d[$p] === ['p', ',']) {
                    $p++;
                    continue;
                }
                if (isset($d[$p]) && $d[$p] === ['p', ')']) {
                    $p++;
                    break;
                }
                return false;
            }
            while ($p < $k) {   // USING BTREE|HASH, COMMENT 'x'
                if ($isW($d[$p], 'using') && isset($d[$p + 1]) && $d[$p + 1][0] === 'w' && in_array($d[$p + 1][1], ['btree', 'hash'], true)) {
                    $p += 2;
                } elseif ($isW($d[$p], 'comment') && ($d[$p + 1][0] ?? '') === 's') {
                    $p += 2;
                } else {
                    return false;
                }
            }
            continue;
        }
        // column definition
        if ($d[0][0] !== 'i' || ($d[1][0] ?? '') !== 'w' || !in_array($d[1][1], $types, true)) {
            return false;
        }
        $p = 2;
        if (isset($d[$p]) && $d[$p] === ['p', '(']) {
            $p++;
            while (true) {
                if (!isset($d[$p]) || !in_array($d[$p][0], ['n', 's'], true)) {
                    return false;
                }
                $p++;
                if (isset($d[$p]) && $d[$p] === ['p', ',']) {
                    $p++;
                    continue;
                }
                if (isset($d[$p]) && $d[$p] === ['p', ')']) {
                    $p++;
                    break;
                }
                return false;
            }
        }
        $ts = static function (int &$q) use ($d, $isW): bool {   // current_timestamp or current_timestamp(n)
            if (!$isW($d[$q] ?? null, 'current_timestamp')) {
                return false;
            }
            $q++;
            if (isset($d[$q]) && $d[$q] === ['p', '(']) {
                if (isset($d[$q + 1]) && $d[$q + 1][0] === 'n' && ($d[$q + 2] ?? null) === ['p', ')']) {
                    $q += 3;
                } elseif (($d[$q + 1] ?? null) === ['p', ')']) {
                    $q += 2;
                } else {
                    return false;
                }
            }
            return true;
        };
        while ($p < $k) {
            $t = $d[$p];
            if ($t[0] !== 'w') {
                return false;
            }
            switch ($t[1]) {
                case 'unsigned': case 'zerofill': case 'binary': case 'auto_increment': case 'null':
                    $p++;
                    break;
                case 'not':
                    if (!$isW($d[$p + 1] ?? null, 'null')) {
                        return false;
                    }
                    $p += 2;
                    break;
                case 'character':
                    if (!$isW($d[$p + 1] ?? null, 'set') || ($d[$p + 2][0] ?? '') !== 'w') {
                        return false;
                    }
                    $p += 3;
                    break;
                case 'charset': case 'collate':
                    if (($d[$p + 1][0] ?? '') !== 'w') {
                        return false;
                    }
                    $p += 2;
                    break;
                case 'comment':
                    if (($d[$p + 1][0] ?? '') !== 's') {
                        return false;
                    }
                    $p += 2;
                    break;
                case 'default':
                    $p++;
                    $v = $d[$p] ?? null;
                    if ($v === null) {
                        return false;
                    }
                    if ($isW($v, 'null') || $v[0] === 's' || $v[0] === 'n') {
                        $p++;
                    } elseif ($isW($v, 'current_timestamp')) {
                        if (!$ts($p)) {
                            return false;
                        }
                    } elseif ($isW($v, 'b') && ($d[$p + 1][0] ?? '') === 's') {
                        $p += 2;   // b'0'
                    } else {
                        return false;
                    }
                    break;
                case 'on':
                    if (!$isW($d[$p + 1] ?? null, 'update')) {
                        return false;
                    }
                    $p += 2;
                    if (!$ts($p)) {
                        return false;
                    }
                    break;
                default:
                    return false;   // generated, always, as, virtual, persistent, stored, check, references, invisible, with, ...
            }
        }
    }
    return true;
}

/**
 * Pull the CREATE TABLE and INSERT INTO statements for $table out of a
 * mysqldump-style db.sql, split into lines.
 *
 * @return array{0: string[], 1: string[]} [create table lines, insert statement lines]
 */
function credentialRestoreExtractTable(array $lines, string $table): array {
    $create = [];
    $inserts = [];
    $rejected = 0;   // RT1121-R5: INSERT statements for this table that were seen but not accepted (multi-line VALUES from mariadb-dump 11.x, or unsafe text)
    $inCreate = false;

    foreach ($lines as $line) {
        $line = rtrim($line, "\r\n");

        if (!$inCreate && preg_match('/^CREATE TABLE `' . preg_quote($table, '/') . '` \(/', $line)) {
            $inCreate = true;
            $create[] = $line;
            continue;
        }

        if ($inCreate) {
            $create[] = $line;
            if (preg_match('/^\) ENGINE=/', $line)) {
                $inCreate = false;
            }
            continue;
        }

        $prefix = 'INSERT INTO `' . $table . '` ';
        if (strncmp($line, $prefix, strlen($prefix)) === 0) {
            if (credentialRestoreSafeInsertTail(substr($line, strlen($prefix)))) {
                $inserts[] = $line;
            } else {
                $rejected++;
            }
        } elseif (preg_match('/^(INSERT(\s+IGNORE)?|REPLACE)\s+INTO\s+`?' . preg_quote($table, '/') . '`?(\s|\(|$)/i', $line)) {
            // RT1121-R6: INSERT IGNORE / REPLACE INTO (mariadb-dump --insert-ignore / --replace), an unquoted table name or a lower-case keyword
            // used to match neither branch and staged zero rows while the page still said "Backup loaded".
            $rejected++;
        }
    }

    return [$create, $inserts, $rejected];
}

/**
 * Rebuild a CREATE TABLE statement under a new (staging) table name, stripping
 * any FOREIGN KEY/CONSTRAINT clauses that may reference tables that won't exist
 * in the staging area.
 */
function credentialRestoreBuildStagingCreate(array $createLines, string $oldTable, string $stagingTable): string {
    if (count($createLines) < 3 || $createLines[0] !== 'CREATE TABLE `' . $oldTable . '` (') {
        return '';
    }
    foreach (array_slice($createLines, 1) as $idx => $l) {
        if (!credentialRestoreSafeCreateLine($l, $idx === count($createLines) - 2)) {
            return '';
        }
    }
    // RT1121-R2: and the statement as a whole (what the server will actually parse), after the FOREIGN KEY lines the rebuild drops
    $wholeBody = array_values(array_filter(array_slice($createLines, 1, -1), fn ($l) => !preg_match('/^\s*(CONSTRAINT `.*` )?FOREIGN KEY/i', $l)));
    if ($wholeBody) {
        $wholeBody[count($wholeBody) - 1] = preg_replace('/,\s*$/', '', $wholeBody[count($wholeBody) - 1]);
    }
    if (!credentialRestoreSafeCreateStatement($wholeBody)) {
        return '';
    }
    $first = preg_replace('/^CREATE TABLE `' . preg_quote($oldTable, '/') . '`/', "CREATE TABLE `$stagingTable`", $createLines[0], 1);
    $last = $createLines[count($createLines) - 1];
    $body = array_slice($createLines, 1, -1);

    $body = array_values(array_filter($body, function ($l) {
        return !preg_match('/^\s*(CONSTRAINT `.*` )?FOREIGN KEY/i', $l);
    }));

    if (!empty($body)) {
        $lastIndex = count($body) - 1;
        $body[$lastIndex] = preg_replace('/,\s*$/', '', $body[$lastIndex]);
    }

    return implode("\n", array_merge([$first], $body, [$last]));
}

if (isset($_POST['upload_backup'])) {

    validateCSRFToken($_POST['csrf_token']);

    $secureFilename = checkFileUpload($_FILES['backup_zip'] ?? ['name' => '', 'tmp_name' => '', 'size' => 0], ['zip']);

    if (!$secureFilename || !is_string($secureFilename)) {
        flash_alert("Please upload a valid .zip backup file (max 500 MB)", "error");
        redirect();
    }

    $zip = new ZipArchive();
    if ($zip->open($_FILES['backup_zip']['tmp_name']) !== true) {
        flash_alert("Could not open the uploaded zip file", "error");
        redirect();
    }
    // In-app backups are AES-256 encrypted with the saved backup passphrase (older ones are plain; harmless there).
    if (!empty($config_backup_passphrase)) {
        $zip->setPassword((string) $config_backup_passphrase);
    }

    $sqlContent = $zip->getFromName('db.sql');
    if ($sqlContent === false) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (basename($name) === 'db.sql') {
                $sqlContent = $zip->getFromIndex($i);
                break;
            }
        }
    }
    $zip->close();

    if ($sqlContent === false) {
        flash_alert("Could not read db.sql from the uploaded zip. If the backup is encrypted, the saved backup passphrase must match the one it was made with.", "error");
        redirect();
    }

    $lines = explode("\n", $sqlContent);
    unset($sqlContent);

    $tables = [
        'credentials' => 'credential_restore_staging',
        'clients' => 'credential_restore_staging_clients',
    ];

    // RT1121-R2: validate BOTH tables first, then load into temporary names and swap them in together, so a refusal at any point leaves the
    // previously staged backup (and its owner row) exactly as it was - never a half-staged refused backup under another admin's ownership.
    $prepared = [];
    $stagedCounts = [];
    foreach ($tables as $table => $staging) {

        [$create, $inserts, $rejectedInserts] = credentialRestoreExtractTable($lines, $table);

        if (empty($create)) {
            flash_alert("Could not find a `$table` table in the uploaded db.sql", "error");
            redirect();
        }

        // RT1121-R5: never report "loaded" for a table whose rows could not be read (a mariadb-dump 11.x file writes one tuple per line after a bare
        // 'INSERT INTO `t` VALUES'; this reader accepts one-line statements only).
        if ($rejectedInserts > 0) {
            flash_alert("The uploaded db.sql has $rejectedInserts INSERT statement(s) for `$table` that could not be read (multi-line or unexpected SQL), so nothing was loaded. Use a backup made by the in-app backup, or a dump made with --skip-extended-insert / --extended-insert=false.", "error");
            redirect();
        }

        $createSql = credentialRestoreBuildStagingCreate($create, $table, $staging . '_new');

        if ($createSql === '') {
            flash_alert("The `$table` table definition in the uploaded db.sql contains unexpected SQL and was refused", "error");
            redirect();
        }
        $prepared[$table] = [$staging, $createSql, $inserts];
        $stagedCounts[$table] = count($inserts);
    }

    // RT1121-R4: the *_new / *_old table names are fixed, so two uploads running at once destroyed each other's tables and could pair one admin's owner row with the
    // other's rows. One upload at a time: the load and the swap run under a named lock (released below, and by the server if this connection dies).
    $restoreLock = mysqli_fetch_row(mysqli_query($mysqli, "SELECT GET_LOCK(CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10)), 0)"));
    if (!$restoreLock || (int) $restoreLock[0] !== 1) {
        flash_alert("Another backup upload is being loaded right now. Wait a moment and upload again.", "error");
        redirect();
    }

    $newNames = [];
    // MSP-DATA-7: with mysqli exceptions on, a rejected statement used to end in an uncaught exception (HTTP 500 with the server's
    // text); answer with one generic message and keep the details out of the page.
    try {
        foreach ($prepared as $table => [$staging, $createSql, $inserts]) {
            $new = $staging . '_new';
            @mysqli_query($mysqli, "DROP TABLE IF EXISTS `$new`");
            $newNames[] = $new;

            if (!mysqli_query($mysqli, $createSql)) {
                throw new \RuntimeException('create failed');
            }

            foreach ($inserts as $insertLine) {
                $insertSql = preg_replace('/^INSERT INTO `' . preg_quote($table, '/') . '`/', "INSERT INTO `$new`", $insertLine, 1);
                mysqli_query($mysqli, $insertSql);
            }
        }
        // RT1121-R3: the owner row is written for the NEW upload before anything is swapped, and the data tables and the owner row change places
        // in ONE atomic RENAME TABLE, so there is never a moment with no staging, or with admin B's rows under admin A's owner row.
        $metaNew = 'credential_restore_staging_meta_new';
        $newNames[] = $metaNew;
        @mysqli_query($mysqli, "DROP TABLE IF EXISTS `$metaNew`");
        if (!mysqli_query($mysqli, "CREATE TABLE `$metaNew` (uploaded_by_user_id INT NOT NULL, uploaded_at DATETIME NOT NULL)")
            || !mysqli_query($mysqli, "INSERT INTO `$metaNew` (uploaded_by_user_id, uploaded_at) VALUES (" . intval($session_user_id) . ", NOW())")) {
            throw new \RuntimeException('meta failed');
        }
        $swap = [];
        $oldNames = [];
        $pairs = [];
        foreach ($prepared as [$staging]) {
            $pairs[] = $staging;
        }
        $pairs[] = 'credential_restore_staging_meta';
        foreach ($pairs as $live) {
            $oldNames[] = $live . '_old';
            @mysqli_query($mysqli, "DROP TABLE IF EXISTS `{$live}_old`");
            $r = mysqli_query($mysqli, "SHOW TABLES LIKE '$live'");
            if ($r && mysqli_num_rows($r) > 0) {
                $swap[] = "`$live` TO `{$live}_old`";
            }
            $swap[] = "`{$live}_new` TO `$live`";
        }
        if (!mysqli_query($mysqli, 'RENAME TABLE ' . implode(', ', $swap))) {
            throw new \RuntimeException('rename failed');
        }
        foreach ($oldNames as $old) {
            @mysqli_query($mysqli, "DROP TABLE IF EXISTS `$old`");
        }
        @mysqli_query($mysqli, "DO RELEASE_LOCK(CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10)))");
    } catch (\Throwable $e) {
        error_log('credential_restore: staging load failed: ' . $e->getMessage());
        try {
            foreach ($newNames as $new) {
                @mysqli_query($mysqli, "DROP TABLE IF EXISTS `$new`");
            }
            // The swap is one atomic RENAME, so a failure leaves the previously staged backup and its owner row exactly as they were.
        } catch (\Throwable $e2) {
            error_log('credential_restore: cleanup failed: ' . $e2->getMessage());
        }
        try {
            @mysqli_query($mysqli, "DO RELEASE_LOCK(CONCAT('rivet_credential_restore:', LEFT(MD5(DATABASE()), 10)))");
        } catch (\Throwable $e3) {
            // the server releases it when the connection closes
        }
        flash_alert("The uploaded backup could not be loaded into the staging area, so it was refused", "error");
        redirect();
    }

    // Ownership of the staged backup (credential_restore_staging_meta) was written for this upload and swapped in with the data tables above
    // (the staging tables are rebuilt straight from the uploaded mysqldump, so there is no owner column to add to them).

    $_SESSION['credential_restore_backup_name'] = $_FILES['backup_zip']['name'];

    logAction("Credential", "Restore", "$session_name uploaded a backup (" . sanitizeInput($_FILES['backup_zip']['name']) . ") for the Credential Restore tool");

    $stagedSummary = [];
    foreach ($stagedCounts as $tbl => $n) { $stagedSummary[] = $n . ' INSERT statement' . ($n === 1 ? '' : 's') . " for `$tbl`"; }
    flash_alert("Backup loaded (" . implode(', ', $stagedSummary) . ") - you can now decrypt and browse its credentials below");

    redirect();

}

if (isset($_POST['restore_credential'])) {

    validateCSRFToken($_POST['csrf_token']);

    // Only the admin who uploaded the currently-staged backup may restore from it -
    // otherwise any admin could restore/overwrite credentials from a backup someone
    // else uploaded, just by guessing a credential_id and a master key.
    $staging_owner_result = mysqli_query($mysqli, "SELECT uploaded_by_user_id FROM credential_restore_staging_meta LIMIT 1");
    $staging_owner = $staging_owner_result ? mysqli_fetch_assoc($staging_owner_result) : false;
    if (!$staging_owner || intval($staging_owner['uploaded_by_user_id']) !== intval($session_user_id)) {
        flash_alert("No backup uploaded by you is currently staged. Please upload a backup first.", "error");
        redirect();
    }

    $credential_id = intval($_POST['credential_id']);
    $master_key = (string) ($_POST['master_key'] ?? '');

    $old = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM credential_restore_staging WHERE credential_id = $credential_id"));

    if (!$old || $master_key === '') {
        flash_alert("Could not find backup record or master key missing", "error");
        redirect();
    }

    // A field of a backup taken with the credential vault v3 flag on is a v3 value bound to this credential's id: it opens with the vault data key
    // held in this administrator's session (the backup's master key is then not needed), never with the legacy master key.
    $restore_open = function ($blob, string $field) use ($master_key, $credential_id) {
        if ($blob === null || $blob === '') {
            return '';
        }
        if (\RivetMSP\Crypto\VaultV3::isV3Field((string) $blob)) {
            $dek = \RivetMSP\Crypto\VaultV3::sessionDek();
            return $dek === null ? false : \RivetMSP\Crypto\VaultV3::openField((string) $blob, $dek, $credential_id, $field);
        }
        return openssl_decrypt(substr($blob, 16), 'aes-128-cbc', $master_key, 0, substr($blob, 0, 16));
    };

    $plain_password = $restore_open($old['credential_password'], 'password');
    if ($plain_password === false) {
        flash_alert("Decryption failed - master key is incorrect (or this backup holds vault v3 values and your session does not hold the vault data key: sign in again with your password)", "error");
        redirect();
    }
    $plain_username = $restore_open($old['credential_username'], 'username');
    if ($plain_username === false) {
        flash_alert("Decryption failed - master key is incorrect", "error");
        redirect();
    }

    $new_ciphertext = encryptCredentialEntry($plain_password);
    $esc_password = mysqli_real_escape_string($mysqli, $new_ciphertext);
    $esc_username = mysqli_real_escape_string($mysqli, encryptCredentialEntry($plain_username));

    $live = mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT credential_id FROM credentials WHERE credential_id = $credential_id"));

    if ($live) {

        mysqli_query($mysqli, "UPDATE credentials SET credential_username = '$esc_username', credential_password = '$esc_password' WHERE credential_id = $credential_id");
        \RivetMSP\Crypto\VaultV3::finalizeCredential($mysqli, $credential_id);   // vault v3 on: the fields just written become v3 (no-op otherwise)

    } else {

        $esc_name = mysqli_real_escape_string($mysqli, $old['credential_name']);
        $esc_description = mysqli_real_escape_string($mysqli, $old['credential_description'] ?? '');
        $esc_category = mysqli_real_escape_string($mysqli, $old['credential_category'] ?? '');
        $esc_uri = mysqli_real_escape_string($mysqli, $old['credential_uri'] ?? '');
        $esc_uri_2 = mysqli_real_escape_string($mysqli, $old['credential_uri_2'] ?? '');
        $esc_otp = mysqli_real_escape_string($mysqli, $old['credential_otp_secret'] ?? '');
        $esc_note = mysqli_real_escape_string($mysqli, $old['credential_note'] ?? '');

        mysqli_query($mysqli, "INSERT INTO credentials SET
            credential_id = $credential_id,
            credential_name = '$esc_name',
            credential_description = '$esc_description',
            credential_category = '$esc_category',
            credential_uri = '$esc_uri',
            credential_uri_2 = '$esc_uri_2',
            credential_username = '$esc_username',
            credential_password = '$esc_password',
            credential_otp_secret = '$esc_otp',
            credential_note = '$esc_note',
            credential_important = " . intval($old['credential_important']) . ",
            credential_favorite = " . intval($old['credential_favorite']) . ",
            credential_folder_id = " . intval($old['credential_folder_id']) . ",
            credential_contact_id = " . intval($old['credential_contact_id']) . ",
            credential_asset_id = " . intval($old['credential_asset_id']) . ",
            credential_vendor_id = " . intval($old['credential_vendor_id']) . ",
            credential_software_id = " . intval($old['credential_software_id']) . ",
            credential_client_id = " . intval($old['credential_client_id']) . "
        ");
        \RivetMSP\Crypto\VaultV3::finalizeCredential($mysqli, $credential_id);   // vault v3 on: the fields just written become v3 (no-op otherwise)

    }

    logAction("Credential", "Restore", "$session_name restored credential " . sanitizeInput($old['credential_name']) . " from an uploaded backup", intval($old['credential_client_id']), $credential_id);

    flash_alert("Credential <strong>" . nullable_htmlentities($old['credential_name']) . "</strong> restored from backup");

    redirect();

}
