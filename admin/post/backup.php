<?php

/*
 * ITFlow - Backup POST/GET handler
 * Actions: backup_download_fresh, backup_save, backup_serve, backup_delete,
 *          save_backup_settings, backup_master_key
 */

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

require_once "../includes/app_version.php";

@set_time_limit(0);
@ini_set('memory_limit', '1024M');

$BACKUP_DIR = $_SERVER['DOCUMENT_ROOT'] . '/backups';

// ── Shared helpers ─────────────────────────────────────────────────────────────

function fwrite_ln($fh, string $s): void {
    $line = $s . PHP_EOL;
    // a full disk writes part of a line, or nothing: that dump must not pass for a backup
    if (fwrite($fh, $line) !== strlen($line)) {
        throw new RuntimeException('The database dump could not be written (is the disk full?); no backup was made.');
    }
}

/**
 * MSP-DS-141/DS-39 (re-review MRR1): names of STORED/VIRTUAL generated columns of a table. A generated column accepts only DEFAULT in
 * an INSERT (MariaDB 1906 / MySQL 3105 in strict mode), so the dump must leave it out; the CREATE TABLE recomputes it on restore.
 * Detected generically from information_schema (never a hard-coded list). MySQL's DEFAULT_GENERATED (an expression DEFAULT) is a
 * normal insertable column and is NOT matched.
 *
 * @return string[]
 */
function backup_generated_columns(mysqli $mysqli, string $table): array {
    $out = [];
    $t = $mysqli->real_escape_string($table);
    $r = $mysqli->query("SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t'
        AND (EXTRA LIKE '%VIRTUAL GENERATED%' OR EXTRA LIKE '%STORED GENERATED%' OR (GENERATION_EXPRESSION IS NOT NULL AND GENERATION_EXPRESSION <> ''))");
    if ($r) {
        while ($c = $r->fetch_row()) { $out[] = $c[0]; }
        $r->close();
    }
    return $out;
}

function dump_database_streaming(mysqli $mysqli, string $sqlFile): void {
    $fh = fopen($sqlFile, 'wb');
    if (!$fh) { http_response_code(500); exit("Cannot open dump file"); }

    fwrite_ln($fh, "-- RivetMSP DB Dump | Generated: " . date('Y-m-d H:i:s'));
    fwrite_ln($fh, "SET NAMES 'utf8mb4';");
    fwrite_ln($fh, "SET FOREIGN_KEY_CHECKS = 0;");
    fwrite_ln($fh, "SET UNIQUE_CHECKS = 0;");
    fwrite_ln($fh, "SET AUTOCOMMIT = 0;");
    fwrite_ln($fh, "");

    $tables = []; $views = [];
    $res = $mysqli->query("SHOW FULL TABLES");
    while ($row = $res->fetch_array(MYSQLI_NUM)) {
        strtoupper($row[1] ?? '') === 'VIEW' ? ($views[] = $row[0]) : ($tables[] = $row[0]);
    }
    $res->close();

    foreach ($tables as $table) {
        $cr = $mysqli->query("SHOW CREATE TABLE `{$mysqli->real_escape_string($table)}`");
        if (!$cr) continue;
        $createSQL = array_values($cr->fetch_assoc())[1] ?? '';
        $cr->close();
        fwrite_ln($fh, "DROP TABLE IF EXISTS `{$table}`;");
        fwrite_ln($fh, $createSQL . ";");
        fwrite_ln($fh, "");
        $generated = array_flip(backup_generated_columns($mysqli, $table));
        $dr = $mysqli->query("SELECT * FROM `{$mysqli->real_escape_string($table)}`", MYSQLI_USE_RESULT);
        if ($dr) {
            while ($row = $dr->fetch_assoc()) {
                if ($generated) { $row = array_diff_key($row, $generated); }
                if (!$row) { continue; }
                $cols = array_map(fn($c) => '`' . $mysqli->real_escape_string($c) . '`', array_keys($row));
                $vals = array_map(fn($v) => is_null($v) ? 'NULL' : "'" . $mysqli->real_escape_string($v) . "'", array_values($row));
                fwrite_ln($fh, "INSERT INTO `{$table}` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");");
            }
            $dr->close();
            fwrite_ln($fh, "");
        }
    }

    foreach ($views as $view) {
        $vr = $mysqli->query("SHOW CREATE VIEW `{$mysqli->real_escape_string($view)}`");
        if ($vr) {
            $row = $vr->fetch_assoc();
            $sql = $row['Create View'] ?? '';
            $vr->close();
            fwrite_ln($fh, "DROP VIEW IF EXISTS `{$view}`;");
            fwrite_ln($fh, $sql . ";");
            fwrite_ln($fh, "");
        }
    }

    $tr = $mysqli->query("SHOW TRIGGERS");
    if ($tr) {
        while ($t = $tr->fetch_assoc()) {
            $cr2 = $mysqli->query("SHOW CREATE TRIGGER `{$mysqli->real_escape_string($t['Trigger'])}`");
            if ($cr2) {
                $row = $cr2->fetch_assoc();
                $sql = $row['SQL Original Statement'] ?? ($row['Create Trigger'] ?? '');
                $cr2->close();
                fwrite_ln($fh, "DROP TRIGGER IF EXISTS `{$t['Trigger']}`;");
                fwrite_ln($fh, $sql . ";");
                fwrite_ln($fh, "");
            }
        }
        $tr->close();
    }

    fwrite_ln($fh, "SET FOREIGN_KEY_CHECKS = 1;");
    fwrite_ln($fh, "SET UNIQUE_CHECKS = 1;");
    fwrite_ln($fh, "COMMIT;");
    if (!fclose($fh)) {
        throw new RuntimeException('The database dump could not be written (is the disk full?); no backup was made.');
    }
}

function zip_uploads(string $uploadsPath, string $zipFilePath): void {
    $zip = new ZipArchive();
    if ($zip->open($zipFilePath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500); exit("Cannot create uploads zip");
    }
    $real = realpath($uploadsPath);
    if (!$real || !is_dir($real)) { $zip->close(); return; }
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    foreach ($it as $file) {
        if ($file->isDir() || $file->isLink()) continue;
        $fp = $file->getRealPath();
        if (!$fp || strpos($fp, $real . DIRECTORY_SEPARATOR) !== 0) continue;
        $zip->addFile($fp, substr($fp, strlen($real) + 1));
    }
    if (!$zip->close()) {
        throw new RuntimeException('The uploaded files could not be packed (is the disk full?); no backup was made.');
    }
}

/** Raised when a backup is requested without a usable backup passphrase. Callers show message(); cron logs it. */
class BackupPassphraseRequired extends RuntimeException {}

/**
 * Raised when the in-app zip would be built without the audit-logged "allow unencrypted" override (rc.53 GAP-11:
 * compliance now reads real backup encryption - see src/Compliance/Backup/RivetMspBackupFactsProvider.php).
 */
class BackupUnencryptedNotAllowed extends RuntimeException {}

/**
 * Refuses (throws) unless the admin explicitly turned on config_backup_allow_unencrypted_override (Admin > Backup >
 * Scheduled Backups). The in-app builder's zip holds db.sql and uploads.zip as plain zip content: only the manifest
 * inside it (backup-manifest.json.enc, carrying the settings key) is passphrase-encrypted - see
 * build_backup_manifest()'s own doc comment. deploy/backup.sh encrypts the WHOLE archive and needs no override.
 */
function backup_require_unencrypted_override(): void {
    if ((int) ($GLOBALS['config_backup_allow_unencrypted_override'] ?? 0) === 1) {
        return;
    }
    throw new BackupUnencryptedNotAllowed(
        'In-app backups are refused: the zip this builder produces holds the database dump and uploaded files as plain, '
        . 'unencrypted zip content (only the small manifest carrying the settings key is passphrase-encrypted). '
        . 'Either turn on "Allow unencrypted in-app backups" under Maintenance > Backup > Scheduled Backups (the choice is '
        . 'recorded in the audit log), or use deploy/backup.sh instead, which encrypts the whole archive before it touches disk.'
    );
}

/** Shortest backup passphrase the app accepts (the key that unlocks the settings key and every secret in a restore). */
const BACKUP_PASSPHRASE_MIN_LENGTH = 16;

/**
 * The saved backup passphrase if it is usable (set and at least BACKUP_PASSPHRASE_MIN_LENGTH characters), else null.
 * Reads the decrypted global (admin pages load it through load_global_settings; cron through backup_cron_settings).
 */
function backup_passphrase_or_null(): ?string {
    $p = (string) ($GLOBALS['config_backup_passphrase'] ?? '');
    return strlen($p) >= BACKUP_PASSPHRASE_MIN_LENGTH ? $p : null;
}

/** Refuses (throws) when no usable passphrase is configured. Every backup path goes through build_backup(), which calls this. */
function backup_require_passphrase(): string {
    $p = backup_passphrase_or_null();
    if ($p === null) {
        throw new BackupPassphraseRequired(
            'A backup passphrase of at least ' . BACKUP_PASSPHRASE_MIN_LENGTH . ' characters is required before any backup can be built. '
            . 'Set one under Maintenance > Backup > Backup encryption passphrase, and store it somewhere other than this server.'
        );
    }
    return $p;
}

/** Short, non-reversible identifier for the settings key, written to manifests so a restore can tell which key a backup needs. */
function backup_settings_key_fingerprint(string $key): string {
    return $key === '' ? '' : substr(hash('sha256', 'rivetit-settings-key-fingerprint|v1|' . $key), 0, 16);
}

/**
 * The one thing db.sql + uploads.zip never carried: config.php's $config_settings_enc_key. Without
 * it, restoring this backup onto a different config.php (a fresh install's own freshly generated
 * key) leaves every SMTP/IMAP password, RMM/webhook secret and the wrapped credentials-vault master
 * key in db.sql undecryptable - the backup has the bytes but isn't actually restorable.
 *
 * The key is written ONLY inside the passphrase-encrypted manifest (backup-manifest.json.enc). A
 * manifest that cannot be encrypted (no passphrase passed) carries a key FINGERPRINT only, never the
 * key itself; a restore from such a manifest needs the operator to supply the key. build_backup()
 * never takes that path (it refuses to run without a passphrase); it exists for callers and tests.
 * Same shape as deploy/backup.sh's own manifest (schema_version, db_name, installation_id,
 * backup_timestamp), so deploy/restore.sh's key-recovery step can read either tool's file, and the
 * same admin-set passphrase decrypts either.
 *
 * @return array{name: string, path: string} the temp file to add to the zip, and its entry name
 *         (backup-manifest.json.enc, or backup-manifest.json when $passphrase is empty)
 */
function build_backup_manifest(mysqli $mysqli, string $baseName, ?string $passphrase, ?array $rmmDescriptor = null): array {
    $manifestFile = tempnam(sys_get_temp_dir(), $baseName . '_man_');
    @chmod($manifestFile, 0600);

    $dbNameRow = $mysqli->query('SELECT DATABASE() AS db')?->fetch_assoc();
    $settingsKey = (string) ($GLOBALS['config_settings_enc_key'] ?? '');
    $encrypted   = $passphrase !== null && $passphrase !== '';
    $data = [
        'schema_version'               => 2,
        'db_name'                      => $dbNameRow['db'] ?? 'N/A',
        'installation_id'              => $GLOBALS['installation_id'] ?? 'N/A',
        'settings_enc_key_fingerprint' => backup_settings_key_fingerprint($settingsKey),
        'backup_timestamp'             => date('YmdHis'),
    ];
    // RivetCore 1.0.0-rc.40/41 RMM data store (docs/rmm/POSTGRES.md section 8.4): which store this backup's
    // RMM history is in, and (postgres only) the connection it was dumped from — NEVER the password; a
    // restore reconnects using whatever connection is stored in the (just-restored) control database.
    if ($rmmDescriptor !== null) {
        $data['rmm_data_store'] = $rmmDescriptor['kind'];
        if ($rmmDescriptor['needs_dump']) {
            $data['rmm_data_store_connection'] = $rmmDescriptor['connection'];
        }
    }
    // The key file's keys by kid and fingerprint (no key material): lets a restore see which key file the secrets in this backup need.
    if (class_exists(\RivetMSP\Crypto\KeyStore::class)) {
        $ks = \RivetMSP\Crypto\KeyStore::load();
        if ($ks->source === 'file' && $ks->ring->hasActive()) {
            $data['keyring'] = [];
            foreach ($ks->ring->kids() as $kid) {
                $data['keyring'][$kid] = $ks->ring->fingerprint($kid);
            }
            $data['keyring_active'] = $ks->ring->activeKid();
        }
    }
    // The key itself only ever goes into a manifest that is about to be encrypted.
    if ($encrypted) {
        $data['settings_enc_key'] = $settingsKey;
    }
    file_put_contents($manifestFile, json_encode($data, JSON_PRETTY_PRINT));

    if (!$encrypted) {
        return ['name' => 'backup-manifest.json', 'path' => $manifestFile];
    }

    // Same scheme as deploy/backup.sh: openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass file:<tmp>.
    // Shelling out to the real openssl binary (rather than reimplementing its salted-header +
    // PBKDF2 framing in PHP) is what guarantees deploy/restore.sh's `openssl enc -d` can decrypt
    // this exact file with the exact same command it already uses.
    $passFile = tempnam(sys_get_temp_dir(), $baseName . '_pass_');
    @chmod($passFile, 0600);
    file_put_contents($passFile, $passphrase);
    $encFile = $manifestFile . '.enc';
    $cmd = sprintf(
        'openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -in %s -out %s -pass file:%s 2>&1',
        escapeshellarg($manifestFile),
        escapeshellarg($encFile),
        escapeshellarg($passFile)
    );
    exec($cmd, $out, $exitCode);
    @unlink($passFile);
    @unlink($manifestFile);
    if ($exitCode !== 0 || !is_file($encFile)) {
        // Never silently fall back to plaintext when the admin explicitly opted into encryption -
        // fail the whole backup instead, the same way a failed mysqli/zip open does above.
        error_log('Backup: openssl manifest encryption failed: ' . implode(' ', $out));
        http_response_code(500); exit('Cannot encrypt backup manifest');
    }
    @chmod($encFile, 0600);
    return ['name' => 'backup-manifest.json.enc', 'path' => $encFile];
}

/**
 * Build a complete backup zip. Returns path to the zip (caller must delete temp files).
 * $type: 'manual' or 'auto'
 */
/**
 * '' when there is room for a backup, else why not. The dump and the uploads zip are made in the temp folder, the final zip (and ZipArchive's
 * own working copy) in the backups folder. A server that will not say how much is free is not refused: the writes are checked anyway.
 */
function backup_space_problem(int $dbBytes, int $uploadBytes, string $tmpDir, string $backupDir, ?callable $free = null): string {
    $free ??= static fn (string $dir) => function_exists('disk_free_space') ? @disk_free_space($dir) : false;
    $one = $dbBytes + $uploadBytes + 20 * 1048576;
    $sameDisk = (@stat($tmpDir)['dev'] ?? 0) === (@stat($backupDir)['dev'] ?? -1);
    foreach ($sameDisk ? [$backupDir => 2 * $one] : [$tmpDir => $one, $backupDir => $one] as $dir => $need) {
        $has = $free($dir);
        if ($has !== false && $has < $need) {
            return 'Not enough free disk space for a backup in ' . $dir . ': about ' . (int) ceil($need / 1048576) . ' MB are needed, '
                . (int) floor($has / 1048576) . ' MB are free. No backup was made.';
        }
    }

    return '';
}

/** Database and uploaded files, in bytes, as the space check counts them. @return array{0:int,1:int} */
function backup_source_bytes(mysqli $mysqli, string $uploadsPath): array {
    $r = $mysqli->query('SELECT COALESCE(SUM(data_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()');
    $db = $r ? (int) ($r->fetch_row()[0] ?? 0) : 0;
    $files = 0;
    $real = realpath($uploadsPath);
    if ($real !== false && is_dir($real)) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($real, FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && !$f->isLink()) { $files += (int) $f->getSize(); }
        }
    }

    return [$db, $files];
}

/** '' when the finished zip opens, every entry reads back whole and the database dump ends with its last line; else what is wrong. */
function backup_zip_problem(string $path, string $passphrase): string {
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) {
        return 'the zip does not open';
    }
    $zip->setPassword($passphrase);
    $why = $zip->locateName('db.sql') === false ? 'it holds no database dump' : '';
    for ($i = 0; $why === '' && $i < $zip->numFiles; $i++) {
        $stat = $zip->statIndex($i);
        $name = (string) ($stat['name'] ?? '');
        $in = @$zip->getStream($name);
        if ($in === false) {
            $why = "$name cannot be read";
            break;
        }
        $read = 0;
        $tail = '';
        while (!feof($in)) {
            $chunk = @fread($in, 1 << 20);
            if ($chunk === false || $chunk === '') { break; }
            $read += strlen($chunk);
            $tail = substr($tail . substr($chunk, -64), -64);
        }
        fclose($in);
        if ($read !== (int) ($stat['size'] ?? -1)) {
            $why = "$name is cut short";
        } elseif ($name === 'db.sql' && !str_ends_with(rtrim($tail), 'COMMIT;')) {
            $why = 'the database dump has no end line';
        }
    }
    $zip->close();

    return $why;
}

/** The database version for version.txt. The cron jobs do not load CURRENT_DATABASE_VERSION, so it is read from the settings table there. */
function backup_database_version(mysqli $mysqli): string {
    if (defined('CURRENT_DATABASE_VERSION')) {
        return (string) CURRENT_DATABASE_VERSION;
    }
    $r = $mysqli->query('SELECT config_current_database_version FROM settings WHERE company_id = 1 LIMIT 1');
    $version = $r ? (string) ($r->fetch_row()[0] ?? '') : '';

    return $version === '' ? 'N/A' : $version;
}

/**
 * Removes what a killed or timed-out backup run left in the backups folder: its hidden partial zip (and ZipArchive's working copy of it), which
 * holds backup data and fills the disk. Only names this file writes, and only after a day, so a run that is still going is never touched.
 */
function backup_remove_stale_partials(string $backupDir): void {
    foreach (@scandir($backupDir) ?: [] as $name) {
        $path = $backupDir . '/' . $name;
        if (preg_match('/^\.itflow_\d{14}_(manual|auto)\.partial(\.[A-Za-z0-9]{6})?$/D', $name) && is_file($path) && !is_link($path)
            && (int) @filemtime($path) < time() - 86400) {
            @unlink($path);
        }
    }
}

function build_backup(mysqli $mysqli, string $type, string $backupDir): array {
    // Refuse before any temp file or dump is created. Throws BackupPassphraseRequired or BackupUnencryptedNotAllowed.
    $passphrase   = backup_require_passphrase();
    backup_remove_stale_partials($backupDir);   // first: the room they take is room this run may need
    // Status record (Recovery): a failed or interrupted run is alerted, see src/Recovery/BackupStatus.php.
    $statusId     = \RivetMSP\Recovery\BackupStatus::begin($mysqli, $type === 'auto' ? 'app_auto' : 'app_manual');
    $timestamp    = date('YmdHis');
    $baseName     = "itflow_{$timestamp}_{$type}";
    $sqlFile      = tempnam(sys_get_temp_dir(), $baseName . '_sql_');
    $uploadsZip   = tempnam(sys_get_temp_dir(), $baseName . '_upl_');
    $versionFile  = tempnam(sys_get_temp_dir(), $baseName . '_ver_');
    $finalZip     = $backupDir . "/{$baseName}.zip";
    // written under a name the list and the retention do not see, and renamed only once it has been read back
    $partZip      = $backupDir . "/.{$baseName}.partial";

    foreach ([$sqlFile, $uploadsZip, $versionFile] as $f) @chmod($f, 0600);

    try {
        [$dbBytes, $uploadBytes] = backup_source_bytes($mysqli, dirname(__DIR__, 2) . '/uploads');
        $noRoom = backup_space_problem($dbBytes, $uploadBytes, sys_get_temp_dir(), $backupDir, $GLOBALS['backup_free_space'] ?? null);
        if ($noRoom !== '') {
            throw new RuntimeException($noRoom);
        }
        dump_database_streaming($mysqli, $sqlFile);
        zip_uploads(dirname(__DIR__, 2) . '/uploads', $uploadsZip);
    } catch (\Throwable $e) {
        foreach ([$sqlFile, $uploadsZip, $versionFile] as $f) { @unlink($f); }
        \RivetMSP\Recovery\BackupStatus::finish($mysqli, $statusId, ['ok' => false, 'error' => $e->getMessage()]);
        throw $e;
    }

    // RivetCore 1.0.0-rc.40/41 RMM data store, PostgreSQL case only (docs/rmm/POSTGRES.md section 8.4):
    // a SECOND database, dumped in the same run via RivetCore\Rmm\Store\BackupHook's exact command (never
    // a password on the command line; PGPASSWORD is set only for this one proc_open, never logged). A
    // dump failure fails the WHOLE backup (same policy as a failed mysqldump above) rather than silently
    // shipping a backup that is missing the RMM history.
    $rmmDescriptor = null;
    $rmmPgDump     = null;
    try {
        require_once dirname(__DIR__, 2) . '/includes/rmm_bootstrap.php';
        $rmm  = rivetRmmModule($mysqli);
        $kind = $rmm->settings()->dataStore();
        if ($kind === \RivetCore\Rmm\Store\RmmDataStoreKind::POSTGRES) {
            $pgConfig = $rmm->dataStoreSwitch()->postgresConfig();
            if ($pgConfig === null) {
                throw new \RuntimeException('the RMM data store is "postgres" but no PostgreSQL connection is stored (Administration > RMM > Data store)');
            }
            $rmmDescriptor = \RivetCore\Rmm\Store\BackupHook::describe($kind, $pgConfig);
            $cmd = \RivetCore\Rmm\Store\BackupHook::command($kind, $pgConfig, dirname(__DIR__, 2) . '/vendor/rivet/rivet-core');
            $rmmPgDumpScript = (string) $cmd['argv'][0];   // vendor/rivet/rivet-core/scripts/rmm-postgres-backup.sh, resolved by BackupHook — not user input
            $rmmPgDump = tempnam(sys_get_temp_dir(), $baseName . '_pg_');
            @chmod($rmmPgDump, 0600);
            $env = $cmd['env'] + ['PGPASSWORD' => $pgConfig->password(), 'PATH' => getenv('PATH') ?: '/usr/bin:/bin'];
            // Literal array argv ([$rmmPgDumpScript]): proc_open runs the program directly, no shell (tests/no_unsafe_shell.php).
            $proc = @proc_open([$rmmPgDumpScript], [0 => ['pipe', 'r'], 1 => ['file', $rmmPgDump, 'w'], 2 => ['pipe', 'w']], $pipes, null, $env);
            if (!is_resource($proc)) {
                throw new \RuntimeException('could not start rmm-postgres-backup.sh');
            }
            fclose($pipes[0]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[2]);
            $rc = proc_close($proc);
            if ($rc !== 0) {
                throw new \RuntimeException('rmm-postgres-backup.sh failed (exit ' . $rc . '): ' . trim((string) $stderr));
            }
        } else {
            $rmmDescriptor = \RivetCore\Rmm\Store\BackupHook::describe($kind);
        }
    } catch (\Throwable $e) {
        if ($rmmPgDump !== null) { @unlink($rmmPgDump); }
        error_log('Backup: RMM PostgreSQL dump failed: ' . $e->getMessage());
        http_response_code(500);
        exit('Cannot back up the RMM PostgreSQL store (' . $e->getMessage() . '). Fix the connection in Administration > RMM > Data store, or switch back to MariaDB, then retry the backup.');
    }

    $commitHash = trim(@shell_exec('git log -1 --format=%H 2>/dev/null') ?: 'N/A');
    $dbSha      = hash_file('sha256', $sqlFile) ?: 'N/A';
    $upSha      = hash_file('sha256', $uploadsZip) ?: 'N/A';

    $meta  = "RivetMSP Backup Metadata\n";
    $meta .= "Generated: " . date('Y-m-d H:i:s') . "\n";
    $meta .= "Type: $type\n";
    $meta .= "Git Commit: $commitHash\n";
    $meta .= "RivetMSP Version: " . (defined('APP_VERSION') ? APP_VERSION : 'N/A') . "\n";
    $meta .= "DB Version: " . backup_database_version($mysqli) . "\n";
    $meta .= "SHA256 db.sql: $dbSha\n";
    $meta .= "SHA256 uploads.zip: $upSha\n";

    $manifest   = build_backup_manifest($mysqli, $baseName, $passphrase, $rmmDescriptor);
    $meta      .= "Manifest: {$manifest['name']} (encrypted with the saved backup passphrase)\n";
    if ($rmmPgDump !== null) { $meta .= "RMM data store: postgres (rmm-postgres.dump included)\n"; }
    file_put_contents($versionFile, $meta);

    $final = new ZipArchive();
    if ($final->open($partZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        http_response_code(500); exit("Cannot create backup zip");
    }
    $final->addFile($sqlFile,     'db.sql');
    $final->addFile($uploadsZip,  'uploads.zip');
    $final->addFile($versionFile, 'version.txt');
    $final->addFile($manifest['path'], $manifest['name']);
    if ($rmmPgDump !== null) { $final->addFile($rmmPgDump, 'rmm-postgres.dump'); }
    $snapshotFile = \RivetMSP\Recovery\TableSnapshot::attach($final, $mysqli, $baseName);   // restore-drill row counts (no secrets)
    // Encrypt EVERY entry (db.sql, uploads.zip, version.txt, manifest, snapshot, pg dump) with the backup passphrase: zip AES-256.
    // A zip that cannot be fully encrypted is never written (the same refusal as a missing passphrase), so no plain backup ever lands on disk.
    for ($i = 0; $i < $final->numFiles; $i++) {
        if (!$final->setEncryptionIndex($i, ZipArchive::EM_AES_256, $passphrase)) {
            @$final->close();
            @unlink($partZip);
            foreach ([$sqlFile, $uploadsZip, $versionFile, $manifest['path'], $rmmPgDump, $snapshotFile] as $tmp) { if ($tmp) { @unlink($tmp); } }
            throw new RuntimeException('Could not encrypt the backup zip (AES-256); no backup was written.');
        }
    }
    $zipClosed = @$final->close();
    $problem = $zipClosed ? backup_zip_problem($partZip, $passphrase) : 'it could not be written out (is the disk full?)';
    if ($problem === '') {
        @chmod($partZip, 0640);
        if (!@rename($partZip, $finalZip)) {
            $problem = 'it could not be given its name in the backups folder';
        }
    }

    @unlink($sqlFile); @unlink($uploadsZip); @unlink($versionFile); @unlink($manifest['path']);
    if ($rmmPgDump !== null) { @unlink($rmmPgDump); }
    if ($snapshotFile !== null) { @unlink($snapshotFile); }
    if ($problem !== '') {
        @unlink($partZip);
        $error = "The backup zip is not usable: $problem. No backup was made.";
        \RivetMSP\Recovery\BackupStatus::finish($mysqli, $statusId, ['ok' => false, 'error' => $error]);
        throw new RuntimeException($error);
    }
    \RivetMSP\Recovery\BackupStatus::finishFromZip($mysqli, $statusId, $finalZip, true);

    return ['path' => $finalZip, 'name' => basename($finalZip)];
}

function prune_backups(string $backupDir, int $retainCount): void {
    $files = glob($backupDir . '/itflow_*.zip') ?: [];
    usort($files, fn($a, $b) => filemtime($b) - filemtime($a)); // newest first
    foreach (array_slice($files, $retainCount) as $old) {
        @unlink($old);
    }
}

function safe_backup_filename(string $name): string {
    // Strip any directory traversal and ensure it matches expected pattern
    $base = basename($name);
    if (!preg_match('/^itflow_\d{14}_(manual|auto)\.zip$/', $base)) return '';
    return $base;
}

// ── Remote Storage (S3-compatible) ──────────────────────────────────────────

/**
 * Builds an S3Client from an explicit config array (not globals), so the
 * same code path serves both the real save/upload flow (already-persisted
 * settings) and "Test Connection" (whatever is currently in the form,
 * possibly not saved yet). $cfg keys: endpoint, region, access_key,
 * secret_key, path_style.
 */
function backup_s3_client(array $cfg): \Aws\S3\S3Client {
    require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

    $args = [
        'version'                 => 'latest',
        'region'                  => $cfg['region'] ?: 'us-east-1',
        'credentials'             => [
            'key'    => $cfg['access_key'] ?? '',
            'secret' => $cfg['secret_key'] ?? '',
        ],
        'use_path_style_endpoint' => !empty($cfg['path_style']),
        // RT1121-R2: a vetted endpoint must not be able to bounce the (signed) request to an internal address with a 3xx
        'http'                    => ['allow_redirects' => false],
    ];
    // Only AWS itself resolves without one - a self-hosted service (RustFS,
    // MinIO, etc.) always needs its own API URL here.
    if (!empty($cfg['endpoint'])) {
        $args['endpoint'] = $cfg['endpoint'];
    }

    return new \Aws\S3\S3Client($args);
}

/**
 * Uploads one backup zip to the configured S3-compatible bucket. Reads the
 * already-saved, already-decrypted config_backup_s3_* globals (loaded by
 * includes/load_global_settings.php) - not meant for "Test Connection",
 * which builds its own $cfg from the submitted form instead. Returns true
 * on success, null when the off-site copy is off or has no bucket (nothing was
 * attempted), false when it was attempted and failed; $GLOBALS['backup_s3_last_reason']
 * then holds a short reason that names no endpoint, bucket or key. Failures are
 * logged, never thrown - a broken remote-storage config must not stop the local
 * backup that already succeeded.
 */
function backup_upload_to_s3(string $filePath, string $fileName): ?bool {
    global $mysqli, $config_backup_s3_enabled, $config_backup_s3_endpoint, $config_backup_s3_region,
           $config_backup_s3_bucket, $config_backup_s3_access_key, $config_backup_s3_secret_key,
           $config_backup_s3_path_style, $config_backup_s3_prefix;

    $GLOBALS['backup_s3_last_reason'] = '';
    if (empty($config_backup_s3_enabled) || empty($config_backup_s3_bucket)) {
        \RivetMSP\Recovery\RecoveryAlerts::clear($mysqli, \RivetMSP\Recovery\BackupStatus::OFFSITE_KEY_APP);   // switched off: a later failure alerts at once
        return null;
    }

    try {
        // RT1121-R2: the bucket-prefixed host of virtual-hosted addressing is vetted too (also for the unattended cron upload)
        if ($vh_problem = rivetS3VirtualHostProblem($mysqli, (string) $config_backup_s3_endpoint, (string) $config_backup_s3_bucket, !empty($config_backup_s3_path_style))) {
            $GLOBALS['backup_s3_last_reason'] = 'the storage address was refused by the outbound address check';
            logApp('Backup', 'error', "Off-site copy FAILED for $fileName: $vh_problem");
            \RivetMSP\Recovery\BackupStatus::noteOffsite($mysqli, $fileName, "failed: $vh_problem", \RivetMSP\Recovery\BackupStatus::OFFSITE_KEY_APP, $GLOBALS['backup_s3_last_reason']);
            return false;
        }
        $client = backup_s3_client([
            'endpoint'    => $config_backup_s3_endpoint,
            'region'      => $config_backup_s3_region,
            'access_key'  => $config_backup_s3_access_key,
            'secret_key'  => $config_backup_s3_secret_key,
            'path_style'  => $config_backup_s3_path_style,
        ]);

        $key = ltrim(($config_backup_s3_prefix ?: '') . $fileName, '/');

        $client->putObject([
            'Bucket'     => $config_backup_s3_bucket,
            'Key'        => $key,
            'SourceFile' => $filePath,
        ]);

        logApp('Backup', 'info', "Uploaded backup $fileName to S3 bucket {$config_backup_s3_bucket} (key: $key)");
        \RivetMSP\Recovery\BackupStatus::noteOffsite($mysqli, $fileName, "ok: s3://{$config_backup_s3_bucket}/$key", \RivetMSP\Recovery\BackupStatus::OFFSITE_KEY_APP);
        return true;
    } catch (\Throwable $e) {
        $GLOBALS['backup_s3_last_reason'] = \RivetMSP\Recovery\OffsiteStatus::failureReason($e);
        logApp('Backup', 'error', "Off-site copy FAILED for $fileName: {$GLOBALS['backup_s3_last_reason']} (" . $e->getMessage() . ')');
        \RivetMSP\Recovery\BackupStatus::noteOffsite($mysqli, $fileName, 'failed: ' . strtok($e->getMessage(), "\n"), \RivetMSP\Recovery\BackupStatus::OFFSITE_KEY_APP, $GLOBALS['backup_s3_last_reason']);
        return false;
    }
}

// ── Download fresh backup (stream to browser) ─────────────────────────────────
if (isset($_GET['backup_download_fresh'])) {
    validateCSRFToken($_GET['csrf_token']);

    try {
        $result = build_backup($mysqli, 'manual', sys_get_temp_dir());
    } catch (BackupPassphraseRequired | BackupUnencryptedNotAllowed $e) {
        flash_alert(htmlspecialchars($e->getMessage(), ENT_QUOTES), 'error');
        redirect();
    } catch (RuntimeException $e) {
        flash_alert(htmlspecialchars($e->getMessage(), ENT_QUOTES), 'error');
        redirect();
    }
    register_shutdown_function(function() use ($result) { @unlink($result['path']); });

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $result['name'] . '"');
    header('Content-Length: ' . filesize($result['path']));
    header('Pragma: public');
    header('Cache-Control: must-revalidate');
    readfile($result['path']);

    logAction('System', 'Backup Download', "$session_name downloaded a manual backup");
    exit;
}

// ── Save backup to server ─────────────────────────────────────────────────────
if (isset($_GET['backup_save'])) {
    validateCSRFToken($_GET['csrf_token']);
    try {
        $result = build_backup($mysqli, 'manual', $BACKUP_DIR);
    } catch (BackupPassphraseRequired | BackupUnencryptedNotAllowed $e) {
        flash_alert(htmlspecialchars($e->getMessage(), ENT_QUOTES), 'error');
        redirect();
    } catch (RuntimeException $e) {
        flash_alert(htmlspecialchars($e->getMessage(), ENT_QUOTES), 'error');
        redirect();
    }
    logAction('System', 'Backup Save', "$session_name saved backup {$result['name']} to server");
    $s3_ok = backup_upload_to_s3($result['path'], $result['name']);
    $s3_note = $s3_ok === null ? '' : ($s3_ok ? ' and uploaded to remote storage' : ' (remote storage upload failed - check Admin > Backup)');
    flash_alert("Backup <strong>{$result['name']}</strong> saved to server$s3_note");
    redirect();
}

// ── Serve stored backup file ──────────────────────────────────────────────────
if (isset($_GET['backup_serve'])) {
    validateCSRFToken($_GET['csrf_token']);
    $safe = safe_backup_filename($_GET['backup_serve'] ?? '');
    if (!$safe) { flash_alert('Invalid backup filename', 'error'); redirect(); }
    $path = $BACKUP_DIR . '/' . $safe;
    if (!is_file($path)) { flash_alert('Backup file not found', 'error'); redirect(); }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $safe . '"');
    header('Content-Length: ' . filesize($path));
    header('Pragma: public');
    header('Cache-Control: must-revalidate');
    readfile($path);
    logAction('System', 'Backup Download', "$session_name re-downloaded stored backup $safe");
    exit;
}

// ── Delete stored backup ──────────────────────────────────────────────────────
if (isset($_GET['backup_delete'])) {
    validateCSRFToken($_GET['csrf_token']);
    $safe = safe_backup_filename($_GET['backup_delete'] ?? '');
    if (!$safe) { flash_alert('Invalid backup filename', 'error'); redirect(); }
    $path = $BACKUP_DIR . '/' . $safe;
    if (is_file($path)) {
        @unlink($path);
        logAction('System', 'Backup Delete', "$session_name deleted backup $safe");
        flash_alert("Backup <strong>$safe</strong> deleted", 'error');
    }
    redirect();
}

// ── Save backup settings ──────────────────────────────────────────────────────
if (isset($_POST['save_backup_settings'])) {
    validateCSRFToken($_POST['csrf_token']);
    $auto    = isset($_POST['config_backup_auto_enabled']) ? 1 : 0;
    $freq    = in_array($_POST['config_backup_frequency'] ?? '', ['daily','weekly']) ? $_POST['config_backup_frequency'] : 'daily';
    $retain  = max(1, min(90, intval($_POST['config_backup_retain_count'] ?? 7)));
    $set = "config_backup_auto_enabled = $auto, config_backup_frequency = '$freq', config_backup_retain_count = $retain";
    // Blank = keep whatever is already saved (same convention as the S3 secret key below it on this form).
    if (trim($_POST['config_backup_passphrase'] ?? '') !== '') {
        $new_passphrase = trim($_POST['config_backup_passphrase']);
        if (strlen($new_passphrase) < BACKUP_PASSPHRASE_MIN_LENGTH) {
            flash_alert('The backup passphrase must be at least ' . BACKUP_PASSPHRASE_MIN_LENGTH . ' characters. Nothing was saved.', 'error');
            redirect();
        }
        $passphrase = mysqli_real_escape_string($mysqli, encryptSetting($new_passphrase));
        $set .= ", config_backup_passphrase = '$passphrase'";
    }
    mysqli_query($mysqli, "UPDATE settings SET $set WHERE company_id = 1");
    logAction('Settings', 'Edit', "$session_name updated backup settings");
    flash_alert('Backup settings saved');
    redirect();
}

// ── Save Remote Storage (S3) settings ──────────────────────────────────────────
if (isset($_POST['save_backup_s3_settings'])) {
    validateCSRFToken($_POST['csrf_token']);

    $s3_enabled    = isset($_POST['config_backup_s3_enabled']) ? 1 : 0;
    $s3_endpoint   = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['config_backup_s3_endpoint'] ?? ''));
    $s3_region     = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['config_backup_s3_region'] ?? '') ?: 'us-east-1');
    $s3_bucket     = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['config_backup_s3_bucket'] ?? ''));
    $s3_access_key = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['config_backup_s3_access_key'] ?? ''));
    $s3_path_style = isset($_POST['config_backup_s3_path_style']) ? 1 : 0;
    $s3_prefix     = mysqli_real_escape_string($mysqli, sanitizeInput($_POST['config_backup_s3_prefix'] ?? ''));

    // MSP-DATA-2: a new endpoint must be a public host unless this integration is switched to allow a private (LAN) one; an unchanged one is kept as is
    $s3_problem = rivetOutboundUrlProblem($mysqli, 's3', sanitizeInput($_POST['config_backup_s3_endpoint'] ?? ''), (string) $config_backup_s3_endpoint, false, rivetOutboundPostedToggle($mysqli, 's3'));
    if ($s3_problem === null) {
        $s3_problem = rivetS3VirtualHostProblem($mysqli, sanitizeInput($_POST['config_backup_s3_endpoint'] ?? ''), sanitizeInput($_POST['config_backup_s3_bucket'] ?? ''), $s3_path_style === 1, rivetOutboundPostedToggle($mysqli, 's3'));
    }
    if ($s3_problem !== null) {
        flash_alert(nullable_htmlentities($s3_problem), 'error');
        redirect();
    }
    rivetOutboundSavePostedToggle($mysqli, 's3');

    $set = "config_backup_s3_enabled = $s3_enabled, config_backup_s3_endpoint = '$s3_endpoint', config_backup_s3_region = '$s3_region', config_backup_s3_bucket = '$s3_bucket', config_backup_s3_access_key = '$s3_access_key', config_backup_s3_path_style = $s3_path_style, config_backup_s3_prefix = '$s3_prefix'";

    // Blank = keep whatever's already saved (same "don't overwrite a secret
    // with nothing" convention as Comet's admin password).
    if (trim($_POST['config_backup_s3_secret_key'] ?? '') !== '') {
        $s3_secret = mysqli_real_escape_string($mysqli, encryptSetting(trim($_POST['config_backup_s3_secret_key'])));
        $set .= ", config_backup_s3_secret_key = '$s3_secret'";
    }

    mysqli_query($mysqli, "UPDATE settings SET $set WHERE company_id = 1");
    logAction('Settings', 'Edit', "$session_name updated backup remote storage (S3) settings");
    flash_alert('Remote storage settings saved');
    redirect();
}

// ── Test Remote Storage (S3) connection ────────────────────────────────────────
if (isset($_POST['backup_s3_test'])) {
    validateCSRFToken($_POST['csrf_token']);

    $test_bucket = sanitizeInput($_POST['config_backup_s3_bucket'] ?? '');
    if ($test_bucket === '') {
        flash_alert('Enter a bucket name before testing', 'error');
        redirect();
    }

    // Uses whatever is in the form right now (so a not-yet-saved change can be
    // tested before committing it) - falls back to the already-saved secret
    // key when the field was left blank, same "blank = keep existing" as the
    // save handler above.
    $test_secret = trim($_POST['config_backup_s3_secret_key'] ?? '');
    $test_endpoint = sanitizeInput($_POST['config_backup_s3_endpoint'] ?? '');
    // MSP-DATA-2: the saved secret is only offered to the SAVED endpoint. Testing a different address needs the secret typed in, otherwise a
    // crafted endpoint would receive a request signed with the stored key.
    if ($test_secret === '' && rivetOutboundNormalizeUrl($test_endpoint) === rivetOutboundNormalizeUrl((string) $config_backup_s3_endpoint)) {
        $test_secret = $config_backup_s3_secret_key;
    } elseif ($test_secret === '') {
        flash_alert('Enter the secret key to test a different endpoint (the saved key is only used with the saved endpoint)', 'error');
        redirect();
    }
    $test_problem = rivetOutboundUrlProblem($mysqli, 's3', $test_endpoint, (string) $config_backup_s3_endpoint, false, rivetOutboundPostedToggle($mysqli, 's3'));
    if ($test_problem === null) {
        $test_problem = rivetS3VirtualHostProblem($mysqli, $test_endpoint, (string) $test_bucket, isset($_POST['config_backup_s3_path_style']), rivetOutboundPostedToggle($mysqli, 's3'));
    }
    if ($test_problem !== null) {
        flash_alert(nullable_htmlentities($test_problem), 'error');
        redirect();
    }

    try {
        $client = backup_s3_client([
            'endpoint'   => sanitizeInput($_POST['config_backup_s3_endpoint'] ?? ''),
            'region'     => sanitizeInput($_POST['config_backup_s3_region'] ?? '') ?: 'us-east-1',
            'access_key' => sanitizeInput($_POST['config_backup_s3_access_key'] ?? ''),
            'secret_key' => $test_secret,
            'path_style' => isset($_POST['config_backup_s3_path_style']),
        ]);
        $client->headBucket(['Bucket' => $test_bucket]);
        flash_alert("Connected to bucket <strong>" . nullable_htmlentities($test_bucket) . "</strong> successfully");
    } catch (\Throwable $e) {
        flash_alert('Connection failed: ' . nullable_htmlentities(rivetSafeIntegrationError($e)), 'error');   // MSP-DATA-2: fixed text, details go to the log
    }
    redirect();
}

// ── Recovery settings + "Run drill now" (restore drill, backup/sync alerts) ───
require_once __DIR__ . '/backup_recovery.php';

// ── Master key reveal ─────────────────────────────────────────────────────────
if (isset($_POST['backup_master_key'])) {
    validateCSRFToken($_POST['csrf_token']);
    $password = (string) ($_POST['password'] ?? '');
    $sql = mysqli_query($mysqli, "SELECT * FROM users WHERE user_id = $session_user_id");
    $row = mysqli_fetch_assoc($sql);
    // MSP-DS-116: counted and limited like every other password re-check (5 per 5 minutes per account, audited).
    if (secReauthPassword($mysqli, (int) $session_user_id, $password) && $row) {
        // MSP-DS-117: a vw3 wrap needs the vault v3 resolver; the legacy decrypt returns false for it.
        $wrap = (string) $row['user_specific_encryption_ciphertext'];
        $site_encryption_master_key = str_starts_with($wrap, 'vw3:')
            ? vaultLoginMasterKey($mysqli, (int) $session_user_id, $wrap, $password)
            : decryptUserSpecificKey($wrap, $password);
        if (!is_string($site_encryption_master_key) || $site_encryption_master_key === '') {
            logAction('Master Key', 'Download', "$session_name could not retrieve the master encryption key (no readable key for this account)");
            flash_alert('The master key could not be read for your account. Nothing was shown.', 'error');
            redirect();
        }
        logAction('Master Key', 'Download', "$session_name retrieved the master encryption key");
        appNotify('Master Key', "$session_name retrieved the master encryption key");
        echo "<div class='alert alert-warning mt-2'><strong>Master Encryption Key:</strong><br><code>" . nullable_htmlentities($site_encryption_master_key) . "</code></div>";
        exit;
    } else {
        logAction('Master Key', 'Download', "$session_name failed to retrieve the master encryption key");
        flash_alert('Incorrect password.', 'error');
        redirect();
    }
}

// ── Cron-triggered auto-backup (called from cron.php) ────────────────────────
if (isset($_GET['cron_backup']) && php_sapi_name() === 'cli') {
    // Only callable from CLI (cron)
    try {
        $result = build_backup($mysqli, 'auto', $BACKUP_DIR);
    } catch (BackupPassphraseRequired | BackupUnencryptedNotAllowed $e) {
        logApp('Backup', 'error', 'Auto-backup refused: ' . $e->getMessage());
        fwrite(STDERR, 'Auto-backup refused: ' . $e->getMessage() . "\n");
        exit(1);
    } catch (RuntimeException $e) {
        logApp('Backup', 'error', 'Auto-backup failed: ' . $e->getMessage());
        fwrite(STDERR, 'Auto-backup failed: ' . $e->getMessage() . "\n");
        exit(1);
    }
    prune_backups($BACKUP_DIR, $config_backup_retain_count);
    logApp('Backup', 'info', "Auto-backup completed: {$result['name']}");
    echo "Auto-backup saved: {$result['name']}\n";
    exit;
}
