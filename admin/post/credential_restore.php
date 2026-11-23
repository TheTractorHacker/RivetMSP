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
 * Pull the CREATE TABLE and INSERT INTO statements for $table out of a
 * mysqldump-style db.sql, split into lines.
 *
 * @return array{0: string[], 1: string[]} [create table lines, insert statement lines]
 */
function credentialRestoreExtractTable(array $lines, string $table): array {
    $create = [];
    $inserts = [];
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
        if (strncmp($line, $prefix, strlen($prefix)) === 0 && credentialRestoreSafeInsertTail(substr($line, strlen($prefix)))) {
            $inserts[] = $line;
        }
    }

    return [$create, $inserts];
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

    foreach ($tables as $table => $staging) {

        [$create, $inserts] = credentialRestoreExtractTable($lines, $table);

        if (empty($create)) {
            flash_alert("Could not find a `$table` table in the uploaded db.sql", "error");
            redirect();
        }

        $createSql = credentialRestoreBuildStagingCreate($create, $table, $staging);

        if ($createSql === '') {
            flash_alert("The `$table` table definition in the uploaded db.sql contains unexpected SQL and was refused", "error");
            redirect();
        }

        // MSP-DATA-7: with mysqli exceptions on, a rejected statement used to end in an uncaught exception (HTTP 500 with the server's
        // text); answer with one generic message and keep the details out of the page.
        try {
            mysqli_query($mysqli, "DROP TABLE IF EXISTS `$staging`");

            if (!mysqli_query($mysqli, $createSql)) {
                throw new \RuntimeException('create failed');
            }

            foreach ($inserts as $insertLine) {
                $insertSql = preg_replace('/^INSERT INTO `' . preg_quote($table, '/') . '`/', "INSERT INTO `$staging`", $insertLine, 1);
                mysqli_query($mysqli, $insertSql);
            }
        } catch (\Throwable $e) {
            error_log('credential_restore: staging load failed for ' . $table . ': ' . $e->getMessage());
            @mysqli_query($mysqli, "DROP TABLE IF EXISTS `$staging`");
            flash_alert("The `$table` table in the uploaded db.sql could not be loaded into the staging area, so the backup was refused", "error");
            redirect();
        }
    }

    // The staging tables above are rebuilt straight from the uploaded mysqldump, so we
    // can't add an ownership column to them without rewriting every INSERT tuple. Instead,
    // track who currently owns the staged backup in a small dedicated table so that only
    // the admin who uploaded it can browse/restore from it (see admin/credential_restore.php
    // and the restore_credential handler below).
    mysqli_query($mysqli, "DROP TABLE IF EXISTS `credential_restore_staging_meta`");
    mysqli_query($mysqli, "CREATE TABLE `credential_restore_staging_meta` (
        uploaded_by_user_id INT NOT NULL,
        uploaded_at DATETIME NOT NULL
    )");
    mysqli_query($mysqli, "INSERT INTO `credential_restore_staging_meta` (uploaded_by_user_id, uploaded_at) VALUES (" . intval($session_user_id) . ", NOW())");

    $_SESSION['credential_restore_backup_name'] = $_FILES['backup_zip']['name'];

    logAction("Credential", "Restore", "$session_name uploaded a backup (" . sanitizeInput($_FILES['backup_zip']['name']) . ") for the Credential Restore tool");

    flash_alert("Backup loaded - you can now decrypt and browse its credentials below");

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
