<?php
/**
 * ITFlow Restore Helpers (hardened)
 * - Safe recursive delete with optional root guard
 * - SQL import with DELIMITER and EOF handling
 * - Safe ZIP extraction (blocks traversal, symlinks, junk files)
 * - Config setters (idempotent + atomic)
 * - Uploads ZIP validator/extractor with MIME/signature scan and size caps
 * - Dangerous extension detector & executable content heuristic
 */

// ------------------------------
// deleteDir
// ------------------------------
if (!function_exists('deleteDir')) {
    /**
     * Delete a directory recursively.
     * @param string      $dir          Path to delete
     * @param string|null $mustBeUnder  Optional root path guard; if set, $dir must be within this root
     */
    function deleteDir(string $dir, ?string $mustBeUnder = null): void {
        $dir = rtrim($dir, DIRECTORY_SEPARATOR);
        if ($dir === '' || $dir === DIRECTORY_SEPARATOR) return;

        if ($mustBeUnder !== null) {
            $root = realpath($mustBeUnder);
            $real = realpath($dir);
            if ($root === false || $real === false || strpos($real, $root) !== 0) {
                // Refuse to delete if it's not under the allowed root
                return;
            }
        }

        if (!is_dir($dir)) return;

        $it = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $item) {
            $path = $item->getPathname();
            if ($item->isDir()) { @rmdir($path); }
            else { @unlink($path); }
        }
        @rmdir($dir);
    }
}

if (!function_exists('setupIsManifest')) {
    /** A JSON object with the fields every backup writes. A wrong passphrase can still "decrypt" (CBC has no integrity check), to garbage. */
    function setupIsManifest(string $json): bool {
        $data = json_decode($json, true);

        return is_array($data) && !array_diff_key(array_flip(['schema_version', 'db_name', 'installation_id', 'backup_timestamp']), $data);
    }
}

if (!function_exists('setupDecryptManifest')) {
    /**
     * Decrypts backup-manifest.json.enc with the backup passphrase into a private temp file (the caller deletes it); null when the
     * passphrase does not open it.
     */
    function setupDecryptManifest(string $enc, string $passphrase): ?string {
        $passFile = tempnam(sys_get_temp_dir(), 'restman_pass_');
        @chmod($passFile, 0600);
        file_put_contents($passFile, $passphrase);
        $plain = tempnam(sys_get_temp_dir(), 'restman_dec_');
        @chmod($plain, 0600);
        // The app encrypts the manifest with 600000 PBKDF2 iterations; manifests from before that (and deploy/backup.sh archives
        // of older versions) used OpenSSL's default. Try the new count first, then the old one.
        $found = false;
        foreach (['-iter 600000', ''] as $iterArg) {
            $cmd = sprintf(
                'openssl enc -d -aes-256-cbc -pbkdf2 %s -salt -in %s -out %s -pass file:%s 2>&1',
                $iterArg,
                escapeshellarg($enc),
                escapeshellarg($plain),
                escapeshellarg($passFile)
            );
            $out = [];
            exec($cmd, $out, $exitCode);
            clearstatcache();
            if ($exitCode === 0 && setupIsManifest((string) file_get_contents($plain))) {
                $found = true;
                break;
            }
        }
        @unlink($passFile);
        if (!$found) {
            @unlink($plain);
            return null;
        }

        return $plain;
    }
}

// ------------------------------
// importSqlFile
// ------------------------------
require_once __DIR__ . '/../deploy/lib/sql_restore.php';
require_once __DIR__ . '/../deploy/lib/upload_guard.php';

if (!function_exists('importSqlFile')) {
    /**
     * Import a SQL dump via mysqli, one statement at a time (deploy/lib/sql_restore.php splits it). DEFINER=`user`@`host` headers become
     * CURRENT_USER, so a backup from another server imports. A view that reads a not-yet-created view is retried after the rest.
     * Returns what the dump creates, for setupRestoreProblems().
     */
    function importSqlFile(mysqli $mysqli, string $path): array {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("SQL file not found or unreadable: $path");
        }
        $fh = fopen($path, 'r');
        if (!$fh) throw new RuntimeException("Failed to open SQL file");

        $run = static function (string $sql) use ($mysqli): ?string {
            try {
                $result = $mysqli->query($sql);
                if ($result instanceof mysqli_result) { $result->free(); }
                return $result === false ? $mysqli->error : null;
            } catch (mysqli_sql_exception $e) {
                return $e->getMessage();
            }
        };
        $inventory = ['objects' => [], 'rows' => []];
        $retry = [];
        try {
            foreach (rivetSqlStatements($fh) as $piece) {
                if (!$piece['head']) { continue; }   // DELIMITER lines, comments
                rivetSqlInventory($piece, $inventory);
                $sql = rivetSqlRewriteDefiner($piece);
                $sql = substr($sql, 0, strlen($sql) - strlen($piece['delimiter']));
                if (($error = $run($sql)) === null) { continue; }
                if (!preg_match('/\bVIEW\b/i', implode(' ', array_column($piece['head'], 1)))) {
                    throw new RuntimeException("SQL error: " . $error);
                }
                $retry[] = $sql;
            }
            while ($retry) {
                $failed = [];
                $error = '';
                foreach ($retry as $sql) {
                    if (($e = $run($sql)) !== null) { $failed[] = $sql; $error = $e; }
                }
                if (count($failed) === count($retry)) {
                    throw new RuntimeException("SQL error: " . $error);
                }
                $retry = $failed;
            }
        } finally {
            fclose($fh);
        }

        return $inventory;
    }
}

if (!function_exists('setupRestoreProblems')) {
    /** What the backup lists (the dump's CREATE statements and its table snapshot) and the restored database does not have. */
    function setupRestoreProblems(mysqli $mysqli, array $inventory, string $snapshotFile): array {
        $actual = $mysqli->query(rivetSqlObjectsQuery())->fetch_all(MYSQLI_NUM);

        return rivetSqlCheck($inventory, $actual, rivetSqlSnapshotObjects($snapshotFile));
    }
}

if (!function_exists('setupQuarantineDir')) {
    /**
     * Where the wizard (running as the web user) puts files that do not go into uploads/: /var/lib/rivetmsp/restore-quarantine (made by
     * deploy/install.sh, mode 0700, outside the web root), else the system temporary folder. Both are outside the web root, so no request
     * reaches them; the temporary folder may be emptied at a restart, which the restore's message says.
     */
    function setupQuarantineDir(string $preferred = '/var/lib/rivetmsp/restore-quarantine'): string {
        $base = is_dir($preferred) && is_writable($preferred) ? $preferred : sys_get_temp_dir() . "/rivetmsp-restore-quarantine";

        return $base . '/' . gmdate('Ymd\THis\Z') . '-' . bin2hex(random_bytes(3));
    }
}

if (!function_exists('setupQuarantineReport')) {
    /** The sentence about files left out of uploads/: where they are and, where the database says so, which record each belongs to. */
    function setupQuarantineReport(object $mysqli, array $skipped, string $quarantine): string {
        if (!$skipped) {
            return '';
        }
        $records = [];
        try {
            $columns = $mysqli->query(rivetUploadColumnsQuery())->fetch_all(MYSQLI_NUM);
            if (($sql = rivetUploadRecordsQuery($quarantine, $columns)) !== '') {
                foreach ($mysqli->query($sql)->fetch_all(MYSQLI_NUM) as [$name, $record]) {
                    $records[rivetUploadPrintable($name)][] = $record;
                }
            }
        } catch (\Throwable $e) {
            error_log('Restore: could not look up the records of quarantined files: ' . $e->getMessage());
        }
        $lines = [];
        foreach ($skipped as $name => $reason) {
            $line = "$name ($reason" . (isset($records[basename($name)]) ? ', record ' . implode(', ', $records[basename($name)]) : '') . ')';
            error_log("Restore: not put into uploads/: $line; quarantine folder $quarantine");
            $lines[] = $line;
        }
        $temporary = str_starts_with($quarantine, sys_get_temp_dir() . '/') ? ' This is a temporary folder: copy what you need before the server restarts.' : '';

        return ' Not put back into uploads (' . count($lines) . '), kept in ' . $quarantine . ': ' . implode(', ', array_slice($lines, 0, 20))
            . (count($lines) > 20 ? ', ... (the full list is in the error log)' : '') . '.' . $temporary;
    }
}

if (!function_exists('setupReplaceUploads')) {
    /**
     * Replaces the contents of uploads/ with an already sanitized staging directory and writes the guard files (deploy/lib/upload_guard.php).
     * Returns the number of files and folders now present.
     */
    function setupReplaceUploads(string $staged, string $uploadDir, array $guards): array {
        $walk = static fn(string $dir, int $mode) => new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), $mode);
        foreach ($walk($uploadDir, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            !$item->isLink() && $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        foreach ($walk($staged, RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $target = rtrim($uploadDir, '/') . substr($item->getPathname(), strlen(rtrim($staged, '/')));
            $ok = $item->isDir() ? (is_dir($target) || mkdir($target, 0750, true)) : copy($item->getPathname(), $target);
            if (!$ok) {
                throw new RuntimeException('could not write ' . $target);
            }
            if (!$item->isDir()) { @chmod($target, 0640); }
        }
        rivetUploadWriteGuards($uploadDir, $guards);
        $files = 0; $dirs = 0;
        foreach ($walk($uploadDir, RecursiveIteratorIterator::SELF_FIRST) as $node) {
            $node->isDir() ? $dirs++ : $files++;
        }

        return [$files, $dirs];
    }
}

// ------------------------------
// safeExtractZip
// ------------------------------
if (!function_exists('safeExtractZip')) {
    /**
     * Extract a zip safely to $destDir.
     * - Blocks absolute paths and drive letters
     * - Normalizes ".." before writing anything
     * - Skips junk (e.g., __MACOSX/, .DS_Store, Thumbs.db)
     * - Verifies boundary after writes and blocks symlinks
     */
    function safeExtractZip(ZipArchive $zip, string $destDir): void {
        if (!is_dir($destDir) && !mkdir($destDir, 0700, true)) {
            throw new RuntimeException("Failed to create temp dir");
        }
        $rootReal = realpath($destDir);
        if ($rootReal === false) {
            throw new RuntimeException("Failed to resolve destination");
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            // Skip junk/system entries
            if ($name === '' ||
                str_starts_with($name, '__MACOSX/') ||
                preg_match('#/\.DS_Store$#i', $name) ||
                preg_match('#/Thumbs\.db$#i', $name)
            ) {
                continue;
            }

            // Reject absolute paths / drive letters
            if (preg_match('#^(?:/|\\\\|[a-zA-Z]:[\\\\/])#', $name)) {
                throw new RuntimeException("Invalid absolute/drive path in zip: $name");
            }

            // Normalize path segments (handle .. and .)
            $norm = [];
            foreach (preg_split('#[\\\\/]#', $name) as $seg) {
                if ($seg === '' || $seg === '.') continue;
                if ($seg === '..') { array_pop($norm); continue; }
                $norm[] = $seg;
            }
            $safeRel = implode(DIRECTORY_SEPARATOR, $norm);
            if ($safeRel === '') continue;

            $isDir  = str_ends_with($name, '/');
            $target = $rootReal . DIRECTORY_SEPARATOR . $safeRel;
            $parent = dirname($target);

            // Create parent and verify boundary
            if (!is_dir($parent) && !mkdir($parent, 0700, true)) {
                throw new RuntimeException("Failed to create $parent");
            }
            $parentReal = realpath($parent);
            if ($parentReal === false || strpos($parentReal, $rootReal) !== 0) {
                throw new RuntimeException("Path traversal detected (parent) for $name");
            }

            if ($isDir) {
                if (!is_dir($target) && !mkdir($target, 0700, true)) {
                    throw new RuntimeException("Failed to mkdir $target");
                }
                $dirReal = realpath($target);
                if ($dirReal === false || strpos($dirReal, $rootReal) !== 0) {
                    @rmdir($target);
                    throw new RuntimeException("Boundary check failed (dir) for $name");
                }
                continue;
            }

            // Regular file
            $fp = $zip->getStream($name);
            if ($fp === false) {
                throw new RuntimeException("Failed to read $name from zip");
            }
            $out = fopen($target, 'wb');
            if (!$out) { fclose($fp); throw new RuntimeException("Failed to create $target"); }
            stream_copy_to_stream($fp, $out);
            fclose($fp);
            fclose($out);
            @chmod($target, 0640);

            $real = realpath($target);
            if ($real === false || strpos($real, $rootReal) !== 0) {
                @unlink($target);
                throw new RuntimeException("Boundary check failed (file) for $name");
            }
            if (is_link($real)) {
                @unlink($real);
                throw new RuntimeException("Symlink detected in archive: $name");
            }
        }
    }
}

// ------------------------------
// setConfigFlag (idempotent)
// ------------------------------
if (!function_exists('setConfigFlag')) {
    /**
     * Idempotently set/append a PHP config flag like $config_enable_setup = 0;
     */
    function setConfigFlag(string $file, string $key, $value): void {
        $cfg = @file_get_contents($file);
        if ($cfg === false) throw new RuntimeException("Cannot read $file");
        $cfg = str_replace("\r\n", "\n", $cfg);

        $pattern = '/^\s*\$' . preg_quote($key, '/') . '\s*=\s*.*?;\s*$/m';
        $line    = '$' . $key . ' = ' . (is_bool($value) ? ($value ? 'true' : 'false') : var_export($value, true)) . ';';

        if (preg_match($pattern, $cfg)) {
            $cfg = preg_replace($pattern, $line, $cfg, 1);
        } else {
            if (preg_match('/\?>\s*$/', $cfg)) {
                $cfg = preg_replace('/\?>\s*$/', "\n$line\n?>\n", $cfg, 1);
            } else {
                if ($cfg !== '' && substr($cfg, -1) !== "\n") $cfg .= "\n";
                $cfg .= $line . "\n";
            }
        }

        if (file_put_contents($file, $cfg, LOCK_EX) === false) {
            throw new RuntimeException("Failed to update $file");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}

// ------------------------------
// setConfigFlagAtomic (preferred)
// ------------------------------
if (!function_exists('setConfigFlagAtomic')) {
    /**
     * Atomic variant of setConfigFlag to avoid partial writes.
     */
    function setConfigFlagAtomic(string $file, string $key, $value): void {
        clearstatcache(true, $file);
        if (!file_exists($file))  throw new RuntimeException("config.php not found: $file");
        if (!is_readable($file))  throw new RuntimeException("config.php not readable: $file");
        if (!is_writable($file))  throw new RuntimeException("config.php not writable: $file");

        $cfg = file_get_contents($file);
        if ($cfg === false) throw new RuntimeException("Failed to read config.php");
        $cfg = str_replace("\r\n", "\n", $cfg);

        $scalar = is_bool($value) ? ($value ? 'true' : 'false') : var_export($value, true);
        $line   = '$' . $key . ' = ' . $scalar . ';';

        $pattern = '/^\s*\$' . preg_quote($key, '/') . '\s*=\s*.*?;\s*$/m';
        if (preg_match($pattern, $cfg)) {
            $cfg = preg_replace($pattern, $line, $cfg, 1);
        } else {
            if (preg_match('/\?>\s*$/', $cfg)) {
                $cfg = preg_replace('/\?>\s*$/', "\n$line\n?>\n", $cfg, 1);
            } else {
                if ($cfg !== '' && substr($cfg, -1) !== "\n") $cfg .= "\n";
                $cfg .= $line . "\n";
            }
        }

        $dir  = dirname($file);
        $tmp  = tempnam($dir, 'cfg_');
        if ($tmp === false) throw new RuntimeException("Failed to create temp file in $dir");
        if (file_put_contents($tmp, $cfg, LOCK_EX) === false) {
            @unlink($tmp);
            throw new RuntimeException("Failed to write temp config");
        }
        $perms = @fileperms($file);
        if ($perms !== false) @chmod($tmp, $perms & 0777);
        if (!@rename($tmp, $file)) {
            @unlink($tmp);
            throw new RuntimeException("Failed to atomically replace config.php");
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($file, true);
        }
    }
}

// ------------------------------
// extractUploadsZipWithValidationReport
// ------------------------------
if (!function_exists('extractUploadsZipWithValidationReport')) {
    /**
     * Extract uploads.zip to $destDir with validation & reporting.
     * - Validates each entry (boundary, extension, MIME/signatures, size)
     * - Collects all issues instead of failing fast
     * - If any issues are found, NOTHING is extracted and an array of problems is returned
     *
     * @return array{ok: bool, issues?: array<int, array{path: string, reason: string}>}
     */
    function extractUploadsZipWithValidationReport(ZipArchive $zip, string $destDir, array $options = []): array {
        $maxFileBytes  = $options['max_file_bytes']  ?? (200 * 1024 * 1024);  // 200MB per-file
        $maxTotalBytes = $options['max_total_bytes'] ?? (4   * 1024 * 1024 * 1024); // 4GB per-archive
        $issues   = [];
        if (!is_dir($destDir) && !mkdir($destDir, 0700, true)) {
            return ['ok' => false, 'issues' => [['path' => '(staging)', 'reason' => 'Failed to create staging directory']]];
        }
        $rootReal = realpath($destDir);
        if ($rootReal === false) {
            return ['ok' => false, 'issues' => [['path' => '(staging)', 'reason' => 'Failed to resolve staging directory']]];
        }

        $pending    = []; // list of ['tmp','target','name']
        $totalBytes = 0;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);

            // Skip junk/system entries
            if ($name === '' ||
                str_starts_with($name, '__MACOSX/') ||
                preg_match('#/\.DS_Store$#i', $name) ||
                preg_match('#/Thumbs\.db$#i', $name)
            ) {
                continue;
            }

            // Absolute / drive-lettered paths
            if (preg_match('#^(?:/|\\\\|[a-zA-Z]:[\\\\/])#', $name)) {
                $issues[] = ['path' => $name, 'reason' => 'Invalid absolute or drive path'];
                continue;
            }

            if (preg_match('#(^|[/\\\\])\.\.([/\\\\]|$)#', $name)) {
                $issues[] = ['path' => $name, 'reason' => 'Path traversal'];
                continue;
            }

            // Directories: defer creation to commit phase
            if (str_ends_with($name, '/')) continue;

            $stream = $zip->getStream($name);
            if ($stream === false) {
                $issues[] = ['path' => $name, 'reason' => 'Unable to read entry from ZIP'];
                continue;
            }

            // Buffer to temp with per-file & total size caps
            $tmp = tempnam(sys_get_temp_dir(), 'uplscan_');
            if ($tmp === false) { fclose($stream); $issues[] = ['path' => $name, 'reason' => 'Failed to create temp file']; continue; }

            $out = fopen($tmp, 'wb');
            if (!$out) { fclose($stream); @unlink($tmp); $issues[] = ['path' => $name, 'reason' => 'Failed to write temp file']; continue; }

            $bytes = 0; $err = null;
            while (!feof($stream)) {
                $chunk = fread($stream, 1 << 15);
                if ($chunk === false) { $err = 'Read error while extracting'; break; }
                $len = strlen($chunk);
                $bytes      += $len;
                $totalBytes += $len;

                if ($bytes > $maxFileBytes)  { $err = 'File exceeds per-file size limit'; break; }
                if ($totalBytes > $maxTotalBytes) { $err = 'Archive exceeds total size limit'; break; }
                if (fwrite($out, $chunk) === false) { $err = 'Write error while buffering'; break; }
            }
            fclose($stream);
            fclose($out);

            if ($err !== null) {
                @unlink($tmp);
                $issues[] = ['path' => $name, 'reason' => $err];
                continue;
            }

            // Record as candidate
            $target = $rootReal . DIRECTORY_SEPARATOR . $name;
            $pending[] = ['tmp' => $tmp, 'target' => $target, 'name' => $name];
        }

        // Any issues? clean up and report
        if (!empty($issues)) {
            foreach ($pending as $p) { @unlink($p['tmp']); }
            return ['ok' => false, 'issues' => $issues];
        }

        // Commit: create dirs and move files
        foreach ($pending as $p) {
            $finalDir = dirname($p['target']);
            if (!is_dir($finalDir) && !mkdir($finalDir, 0700, true)) {
                foreach ($pending as $r) { @unlink($r['tmp']); }
                return ['ok' => false, 'issues' => [['path' => $p['name'], 'reason' => 'Failed to create destination directory']]];
            }

            $realFinalDir = realpath($finalDir);
            if ($realFinalDir === false || strpos($realFinalDir, $rootReal) !== 0) {
                foreach ($pending as $r) { @unlink($r['tmp']); }
                return ['ok' => false, 'issues' => [['path' => $p['name'], 'reason' => 'Path traversal detected at commit phase']]];
            }

            if (!rename($p['tmp'], $p['target'])) {
                if (!copy($p['tmp'], $p['target'])) {
                    @unlink($p['tmp']);
                    foreach ($pending as $r) { @unlink($r['tmp']); }
                    return ['ok' => false, 'issues' => [['path' => $p['name'], 'reason' => 'Failed to place file in destination']]];
                }
                @unlink($p['tmp']);
            }

            @chmod($p['target'], 0640);
            $real = realpath($p['target']);
            if ($real === false || strpos($real, $rootReal) !== 0) {
                @unlink($p['target']);
                foreach ($pending as $r) { @unlink($r['tmp']); }
                return ['ok' => false, 'issues' => [['path' => $p['name'], 'reason' => 'Boundary check failed after write']]];
            }
            if (is_link($real)) {
                @unlink($real);
                foreach ($pending as $r) { @unlink($r['tmp']); }
                return ['ok' => false, 'issues' => [['path' => $p['name'], 'reason' => 'Symlink detected in destination']]];
            }
        }

        // What could run is moved to quarantine, guard files are noted for rivetUploadWriteGuards().
        try {
            $quarantine = (string) ($options['quarantine'] ?? setupQuarantineDir());

            return ['ok' => true, 'quarantine' => $quarantine] + rivetUploadSanitize($rootReal, $quarantine);
        } catch (\Throwable $e) {
            return ['ok' => false, 'issues' => [['path' => '(staging)', 'reason' => $e->getMessage()]]];
        }
    }
}

// ------------------------------
// applyManifestSettingsEncKey
// ------------------------------
if (!function_exists('applyManifestSettingsEncKey')) {
    /**
     * Reads backup-manifest.json (or backup-manifest.json.enc, decrypted with $passphrase)
     * out of an extracted admin-zip backup, and rewrites $configPath's
     * $config_settings_enc_key line to match - the same reconciliation deploy/restore.sh
     * performs (see apply_settings_enc_key() in deploy/lib/common.sh) after a CLI restore.
     *
     * Without this, restoring this .zip onto config.php with a DIFFERENT
     * $config_settings_enc_key (any config.php that wasn't this exact backup's own source
     * instance - e.g. a fresh box provisioned by deploy/install.sh / scripts/setup_cli.php)
     * leaves every SMTP/IMAP password, RMM/webhook secret and the wrapped credential-vault
     * master key permanently undecryptable after the restore completes, with no warning -
     * db.sql's rows import fine (they're just ciphertext bytes to MySQL), but nothing that
     * decrypts them afterward will work. Restoring back onto this backup's OWN unchanged
     * config.php (the common case: same box, same install, disaster was "the database got
     * wiped") is unaffected either way, since the key would already match.
     *
     * @return array{status: string, message: string} status is one of:
     *   'applied'         - manifest found, key recovered and written to config.php
     *   'not_found'       - no backup-manifest.json[.enc] in this backup (pre-manifest backup)
     *   'decrypt_failed'  - backup-manifest.json.enc present but $passphrase didn't decrypt it
     *   'passphrase_needed' - .enc present, no $passphrase was submitted
     *   'no_key'          - manifest read fine but had no usable settings_enc_key
     *   'no_config_line'  - config.php has no $config_settings_enc_key line to replace
     */
    function applyManifestSettingsEncKey(string $tempDir, ?string $passphrase, string $configPath, ?string $suppliedKey = null): array {
        $plain = $tempDir . '/backup-manifest.json';
        $enc   = $tempDir . '/backup-manifest.json.enc';
        $manifestFile = null;
        $decryptedTmp = null;

        // The encrypted manifest wins when both are present: it is the one the passphrase was checked against.
        if (is_file($enc)) {
            if ($passphrase === null || $passphrase === '') {
                return ['status' => 'passphrase_needed', 'message' => "This backup's manifest is encrypted (the backup passphrase set in Admin > Backup when it was taken) - enter that passphrase to recover its settings-encryption key, or SMTP/IMAP passwords, RMM/webhook secrets and the credential vault will not decrypt after this restore."];
            }
            $decryptedTmp = setupDecryptManifest($enc, $passphrase);
            if ($decryptedTmp === null) {
                return ['status' => 'decrypt_failed', 'message' => "This backup's manifest (backup-manifest.json.enc) could not be decrypted with the passphrase entered - it's either wrong, or the file is corrupt. Settings-encryption-key recovery was skipped; SMTP/IMAP passwords, RMM/webhook secrets and the credential vault may not decrypt correctly."];
            }
            $manifestFile = $decryptedTmp;
        } elseif (is_file($plain)) {
            $manifestFile = $plain;
        } else {
            return ['status' => 'not_found', 'message' => "This backup has no backup-manifest.json (it predates settings-encryption-key capture). config_settings_enc_key was left as-is; if this isn't a restore onto its own original config.php, SMTP/IMAP passwords, RMM/webhook secrets and the credential vault will need to be re-entered by hand."];
        }

        $data = json_decode((string) file_get_contents($manifestFile), true);
        if ($decryptedTmp !== null) { @unlink($decryptedTmp); }
        // The key file's keys (kid => fingerprint) the backup names, for manifestKeyringNote(); the keys themselves are never in a manifest.
        $GLOBALS['setup_manifest_keyring'] = is_array($data) && isset($data['keyring']) && is_array($data['keyring']) ? $data['keyring'] : null;

        $key = is_array($data) ? (string) ($data['settings_enc_key'] ?? '') : '';
        if ($key === '') {
            // A manifest written since this version carries only a fingerprint when it is not encrypted; the operator supplies the key
            // (kept from the original config.php or from the separate key file next to a deploy/backup.sh archive).
            $fingerprint = is_array($data) ? (string) ($data['settings_enc_key_fingerprint'] ?? '') : '';
            $suppliedKey = $suppliedKey === null ? '' : trim($suppliedKey);
            if ($suppliedKey !== '') {
                if (!preg_match('/^[0-9a-fA-F]{32,128}$/', $suppliedKey)) {
                    return ['status' => 'bad_supplied_key', 'message' => 'The settings-encryption key you entered is not a hex string (the value of $config_settings_enc_key in the original config.php). config_settings_enc_key was left as-is.'];
                }
                if ($fingerprint !== '' && !hash_equals($fingerprint, substr(hash('sha256', 'rivetit-settings-key-fingerprint|v1|' . $suppliedKey), 0, 16))) {
                    return ['status' => 'key_mismatch', 'message' => "The settings-encryption key you entered does not match this backup (its fingerprint is $fingerprint). config_settings_enc_key was left as-is."];
                }
                $key = $suppliedKey;
            } else {
                $need = $fingerprint !== '' ? " It needs the key with fingerprint $fingerprint." : '';
                return ['status' => 'no_key', 'message' => "This backup's manifest does not contain the settings-encryption key.$need Enter the original \$config_settings_enc_key to keep SMTP/IMAP passwords, RMM/webhook secrets and the credential vault readable; until then config_settings_enc_key was left as-is."];
            }
        }

        // MSP-DS-27: whatever its source (the uploaded manifest is attacker-controlled), the key is written into PHP source, so it must be hex.
        if (!preg_match('/^[0-9a-fA-F]{32,128}$/', $key)) {
            return ['status' => 'bad_supplied_key', 'message' => 'The settings-encryption key in this backup is not a hex string, so it was not applied. config_settings_enc_key was left as-is.'];
        }

        $configContents = @file_get_contents($configPath);
        if ($configContents === false || !preg_match('/^\$config_settings_enc_key = \'.*\';$/m', $configContents)) {
            return ['status' => 'no_config_line', 'message' => "config.php has no \$config_settings_enc_key line to update - this instance's config.php may predate that setting. Investigate before trusting restored SMTP/IMAP/RMM/webhook secrets."];
        }

        // setup_cli.php / deploy/restore.sh's own equivalent both rely on this same
        // guarantee: $config_settings_enc_key is always bin2hex() output through a
        // single-quoted var_export-style literal, so no escaping is needed here.
        $newContents = preg_replace_callback(
            '/^\$config_settings_enc_key = \'.*\';$/m',
            static fn (array $m): string => "\$config_settings_enc_key = " . var_export($key, true) . ';',
            $configContents,
            1
        );
        if ($newContents === null || @file_put_contents($configPath, $newContents, LOCK_EX) === false) {
            return ['status' => 'no_config_line', 'message' => "Found this backup's settings-encryption key but failed to write it to config.php (check file permissions). SMTP/IMAP passwords, RMM/webhook secrets and the credential vault may not decrypt correctly until this is applied by hand."];
        }

        return ['status' => 'applied', 'message' => "Settings-encryption key recovered from this backup's manifest and applied to config.php - SMTP/IMAP passwords, RMM/webhook secrets and the credential vault should decrypt normally."];
    }
}

// ------------------------------
// manifestKeyringNote
// ------------------------------
if (!function_exists('manifestKeyringNote')) {
    /**
     * After a setup-wizard restore: the sentence about the Core key file (docs/KEY_MANAGEMENT.md), or '' when the backup names no key ring.
     * The archive never carries the key file; v3 secrets in the restored database open only with the matching copy at the key file path,
     * which this process cannot create (it is root-owned, outside the web root). Uses the ring read by applyManifestSettingsEncKey().
     */
    function manifestKeyringNote(): string {
        $want = $GLOBALS['setup_manifest_keyring'] ?? null;
        if (is_array($want) && is_file(dirname(__DIR__) . '/vendor/autoload.php')) {
            require_once dirname(__DIR__) . '/vendor/autoload.php';
        }
        if (!is_array($want) || $want === [] || !class_exists('RivetMSP\\Crypto\\KeyStore')) {
            return '';
        }
        $state = \RivetMSP\Crypto\KeyStore::load();
        $missing = [];
        foreach ($want as $kid => $fp) {
            if (!$state->ring->has((string) $kid) || !hash_equals((string) $fp, $state->ring->fingerprint((string) $kid))) {
                $missing[] = (string) $kid;
            }
        }
        if ($missing === []) {
            return '';
        }

        return "This backup's secrets use the Core key file (key id(s) " . implode(', ', $missing) . '): put the offline copy of keys.json at '
            . ($state->path ?? '/etc/rivetmsp/keys.json') . ' (owner root, group www-data, mode 0640, directory 0755), or those secrets stay unreadable (see docs/KEY_MANAGEMENT.md).';
    }
}

// ------------------------------
// setupAuditAnchorAside (M5-5)
// ------------------------------
if (!function_exists('setupAuditAnchorAside')) {
    /** After a backup replaced the database: move the setup genesis anchor aside (renamed with a timestamp) so verify says "anchor missing, re-anchor" instead of tampering. */
    function setupAuditAnchorAside(): ?string {
        try {
            require_once dirname(__DIR__) . '/vendor/autoload.php';
            $to = \RivetMSP\Audit\AuditChain::setGenesisAnchorAside();
            if ($to !== null) {
                error_log('RivetMSP restore: moved the setup audit chain anchor to ' . $to . '; use Re-anchor on Administration > Audit trail.');
            }

            return $to;
        } catch (\Throwable $e) {
            return null;
        }
    }
}

// ------------------------------
// setupProvisionRestoreDrill
// ------------------------------
if (!function_exists('setupProvisionRestoreDrill')) {
    /**
     * Fresh install: creates the restore drill's own database account (it can create and fill only `drill_%` databases, nothing on the live
     * schema), stores its encrypted password in recovery_settings and switches the nightly drill ON. Needs a database user that may CREATE USER
     * and GRANT; the usual app account may not, and then nothing is enabled (an enabled-but-unconfigured drill would only raise alerts) and the
     * message gives the exact SQL to run once. Never throws.
     *
     * @param ?callable $exec Test seam: fn(string $sql): bool used instead of $mysqli->query for the CREATE USER / GRANT statements.
     * @return array{ok:bool,enabled:bool,message:string}
     */
    function setupProvisionRestoreDrill(mysqli $mysqli, string $dbHost, ?callable $exec = null, ?string $user = null): array {
        try {
            // Round 8: the account name is per install (database name + host), never one shared 'rivet_drill'. Two installs on one database server used to share the name, and
            // the ALTER USER below reset the OTHER install's password.
            if ($user === null || $user === '') {
                $dbRow = $mysqli->query('SELECT DATABASE()');
                $dbName = $dbRow ? (string) ($dbRow->fetch_row()[0] ?? '') : '';
                // the host is normalised first (localhost / 127.0.0.1 / ::1 are the same server), so two runs of setup never mint two accounts
                $hostKey = in_array(strtolower($dbHost), ['localhost', '127.0.0.1', '::1'], true) ? 'localhost' : strtolower($dbHost);
                $user = 'rivet_drill_' . substr(hash('sha256', $dbName . '@' . $hostKey), 0, 8);
            }
            require_once dirname(__DIR__) . '/vendor/autoload.php';
            if (!\RivetMSP\Recovery\RecoverySettings::ready($mysqli)) {
                return ['ok' => false, 'enabled' => false, 'message' => 'Restore drill not set up: the recovery tables are missing.'];
            }
            $pass   = bin2hex(random_bytes(24));
            $local  = in_array(strtolower($dbHost), ['localhost', '127.0.0.1', '::1'], true);
            $acctHost = $local ? 'localhost' : '%';
            $qUser  = "'" . $mysqli->real_escape_string($user) . "'@'" . $mysqli->real_escape_string($acctHost) . "'";
            $run    = $exec ?? static fn (string $sql): bool => (bool) @$mysqli->query($sql);
            $manual = "CREATE USER IF NOT EXISTS $qUser IDENTIFIED BY '<a long random password>'; GRANT ALL PRIVILEGES ON `drill\\_%`.* TO $qUser;";
            if (!$run("CREATE USER IF NOT EXISTS $qUser IDENTIFIED BY '" . $mysqli->real_escape_string($pass) . "'")
                || !$run("ALTER USER $qUser IDENTIFIED BY '" . $mysqli->real_escape_string($pass) . "'")
                || !$run("GRANT ALL PRIVILEGES ON `drill\\_%`.* TO $qUser")) {
                return ['ok' => false, 'enabled' => false, 'message' => "The nightly restore drill was not enabled: the database account used by setup may not create users. As a database administrator run: $manual then enter the account under Admin > Backup > Restore drill and tick Enable."];
            }
            if (!function_exists('encryptSetting')) {
                return ['ok' => false, 'enabled' => false, 'message' => 'The restore drill was not enabled: stored secrets cannot be encrypted at this point.'];
            }
            $stored = encryptSetting($pass);
            $okAll = \RivetMSP\Recovery\RecoverySettings::set($mysqli, 'drill_db_user', $user)
                && \RivetMSP\Recovery\RecoverySettings::set($mysqli, 'drill_db_pass', $stored)
                && \RivetMSP\Recovery\RecoverySettings::set($mysqli, 'drill_enabled', '1');

            return $okAll
                ? ['ok' => true, 'enabled' => true, 'message' => 'The nightly restore drill is set up and enabled.']
                : ['ok' => false, 'enabled' => false, 'message' => 'The restore drill account was created but its settings could not be saved; set it under Admin > Backup > Restore drill.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'enabled' => false, 'message' => 'The restore drill could not be set up: ' . $e->getMessage()];
        }
    }
}

// ------------------------------
// setupAuditGenesis (M4-6)
// ------------------------------
if (!function_exists('setupAuditGenesis')) {
    /**
     * A brand-new install writes the genesis anchor of its audit hash chain HERE and nowhere else (the application never derives "this install
     * never sealed a row" from database state). Needs the key in config.php and the schema imported; refuses on an install that has audit rows.
     *
     * @return array{ok:bool,message:string}
     */
    function setupAuditGenesis(mysqli $mysqli): array {
        try {
            require_once dirname(__DIR__) . '/vendor/autoload.php';

            return (new \RivetMSP\Audit\AuditChain($mysqli))->startFreshChain();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'The audit chain anchor could not be written: ' . $e->getMessage()];
        }
    }
}

if (!function_exists('setupBackupVersionGate')) {
    /**
     * Compare the extracted dump's database version with this code, before the restore changes anything.
     *
     * @return array{refusal: string, warning: string} refusal: why not to restore ('' to go on); warning: what to say afterwards
     */
    function setupBackupVersionGate(string $sqlPath, string $appDir, bool $unknownOk): array
    {
        require_once __DIR__ . '/../deploy/lib/backup_version.php';
        $codeCore = [];
        if (class_exists(\RivetCore\Migration\CoreMigrations::class)) {
            foreach (\RivetCore\Migration\CoreMigrations::all() as $migration) {
                $codeCore[] = $migration->id();
            }
        }
        $v = backupVersionCompare(backupVersionRead($sqlPath), backupVersionOfCode($appDir . '/includes/database_version.php'), $codeCore);
        $both = "Backup: {$v['backup']}. Installed code: {$v['code']}.";
        $update = "Run the database update now: cd $appDir/scripts && sudo -u www-data php update_cli.php --update_db";
        if ($v['verdict'] === 'newer') {
            return ['refusal' => "Restore refused: this backup is newer than the installed code. $both Nothing was changed. Install the beta branch, or a newer release, then restore again.", 'warning' => ''];
        }
        if ($v['verdict'] === 'unknown' && !$unknownOk) {
            return ['refusal' => "Restore refused: the version cannot be compared. $both Nothing was changed. If you know this backup is not newer than the installed code, tick \"Restore even if the version is unknown\" and try again.", 'warning' => ''];
        }

        return ['refusal' => '', 'warning' => $v['verdict'] === 'same' ? '' : ($v['verdict'] === 'older' ? "This backup is older than the installed code. $both " : "The backup's version was not compared. $both ") . $update];
    }
}
