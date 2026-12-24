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

// ------------------------------
// importSqlFile
// ------------------------------
require_once __DIR__ . '/../deploy/lib/restore_guard.php';

if (!function_exists('importSqlFile')) {
    /** Imports a backup's SQL dump: checked first, then run statement by statement (deploy/lib/restore_guard.php). */
    function importSqlFile(mysqli $mysqli, string $path): void {
        if (!is_file($path) || !is_readable($path)) {
            throw new RuntimeException("SQL file not found or unreadable: $path");
        }
        rivetDumpImport($mysqli, $path);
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
        // A copy of config.php: a dot name (refused by the web server rules, cleared by update.sh if left), private until just before the rename.
        $tmp  = $dir . '/.config.php.' . bin2hex(random_bytes(4));
        register_shutdown_function(static function () use ($tmp): void { if (is_file($tmp)) { @unlink($tmp); } });
        $umask = umask(0077);
        $h = @fopen($tmp, 'x');
        umask($umask);
        if ($h === false) throw new RuntimeException("Failed to create temp file in $dir");
        fclose($h);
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
// hasDangerousExtension
// ------------------------------
if (!function_exists('hasDangerousExtension')) {
    /**
     * True for a file a restore does not put back without being told to leave it out. Two kinds only, so that everything the application accepts
     * as an upload comes back:
     *   - what a web server could run: any dot segment of any part of the name, in any case and with trailing dots or spaces ("a.php.txt",
     *     "a.PHP", "a.php ", "x.sh/a.txt");
     *   - a page a browser would run, which the application does not accept as an upload: judged by the last extension.
     * .htaccess and .user.ini are never written at all (setupStageUploads).
     */
    function hasDangerousExtension(string $name): bool {
        $runs = array_flip(['php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phps', 'phpt', 'pht', 'phtm', 'phtml', 'phar', 'cgi', 'pl', 'py', 'sh',
            'shtml', 'shtm', 'stm']);
        $pages = ['htm', 'html', 'xhtml', 'js', 'mjs'];
        $segments = [];
        foreach (explode('/', strtolower($name)) as $part) {
            $segments = array_map('trim', array_slice(explode('.', rtrim($part, '. ')), 1));
            foreach ($segments as $segment) {
                if (isset($runs[$segment])) return true;
            }
        }

        return $segments !== [] && in_array(end($segments), $pages, true);
    }
}

// ------------------------------
// contentLooksExecutable
// ------------------------------
if (!function_exists('contentLooksExecutable')) {
    /**
     * Heuristic content scan for executable code. Reads head/tail of file.
     * Uses finfo when available; falls back to signature scan.
     */
    function contentLooksExecutable(string $tmpPath): bool {
        $mime = '';
        if (class_exists('finfo')) {
            $fi = new finfo(FILEINFO_MIME_TYPE);
            $mime = $fi->file($tmpPath) ?: '';
            if (preg_match('#^(application/x-(php|elf|sharedlib|mach-o)|text/x-(php|script|shell))#i', $mime)) {
                return true;
            }
        }

        $fp = @fopen($tmpPath, 'rb');
        if (!$fp) return false;

        $head = fread($fp, 4096) ?: '';
        $tail = '';
        $stat = fstat($fp);
        if ($stat && ($stat['size'] ?? 0) > 4096) {
            fseek($fp, -4096, SEEK_END);
            $tail = fread($fp, 4096) ?: '';
        }
        fclose($fp);

        $blob = $head . $tail;

        // Execution markers (limited to reduce false positives)
        $markers = [
            '<?php', '<?=',
            '#!/usr/bin/env php', '#!/usr/bin/php',
            '#!/bin/bash', '#!/bin/sh', '#!/usr/bin/env bash',
            'shell_exec(', 'proc_open(', 'popen(', 'system(', 'passthru(',
            'eval(', 'assert(', 'base64_decode(',
        ];
        foreach ($markers as $m) {
            if (stripos($blob, $m) !== false) return true;
        }

        return false;
    }
}

// ------------------------------
// uploads.zip: staged and judged before anything is changed, published after the database
// ------------------------------
if (!function_exists('uploadReleaseGuards')) {
    /**
     * Every index.php the release ships under uploads/: path below uploads/ => exact content. A new or changed one belongs here, or the
     * restore refuses it as a PHP file (tests/msp_restore_release_guards.php compares this list with the tracked files).
     */
    function uploadReleaseGuards(): array {
        $newline = ['index.php', 'document_templates/index.php', 'documents/index.php', 'expenses/index.php', 'recurring_tickets/index.php',
            'settings/index.php', 'ticket_templates/index.php', 'users/index.php'];
        $empty = ['clients/index.php', 'custom/index.php', 'tickets/index.php', 'tmp/index.php'];

        return array_fill_keys($newline, "\n") + array_fill_keys($empty, '')
            + ['mail_requests/index.php' => "<?php\nhttp_response_code(403);\n"];
    }
}

if (!function_exists('uploadFolderStub')) {
    /**
     * The guard the running app writes into an upload folder that has no index.php (mkdirMissing() in functions.php, contract documents)
     * when it belongs at $path, else null: uploads/index.php, one of the app's upload folders, or a record's numbered folder inside one.
     */
    function uploadFolderStub(string $path): ?string {
        $folders = 'clients|contracts|custom|document_templates|documents|expenses|kb|mail_requests|recurring_tickets|settings|ticket_templates|tickets|tmp|users';

        return preg_match("#^(?:(?:$folders)(?:/[0-9]+)?/)?index\.php\z#", $path) ? "<?php\nhttp_response_code(403);\n" : null;
    }
}

if (!function_exists('uploadGuardContent')) {
    /**
     * The content to write for an index.php of uploads.zip when it is a guard, or null when it is not: one with nothing in it (at any path),
     * or, byte for byte, the release's own file at its path (uploadReleaseGuards) or the app's folder stub where the app writes it
     * (uploadFolderStub).
     */
    function uploadGuardContent(string $path, $stream): ?string {
        $known = array_values(array_filter([uploadReleaseGuards()[$path] ?? '', uploadFolderStub($path) ?? '']));
        $limit = max(16, ...array_map('strlen', array_merge($known, [''])));
        $read = '';
        while (strlen($read) <= $limit) {
            $chunk = @fread($stream, $limit + 1 - strlen($read));
            if ($chunk === false) return null;
            if ($chunk === '') {
                if (!feof($stream)) return null;
                if (in_array($read, $known, true)) return $read;

                return strlen($read) <= 16 && trim($read) === '' ? '' : null;
            }
            $read .= $chunk;
        }

        return null;
    }
}

if (!function_exists('setupStageUploads')) {
    /**
     * Reads every entry of uploads.zip into $stageDir and says what restoring it would do. Nothing outside $stageDir is written. No file is
     * renamed: the database names its files.
     *   error    why the archive cannot be restored at all (bad or colliding paths, unreadable, too large), or null
     *   files    paths to publish, relative to uploads/
     *   blocked  files the extension rules refuse: path => reason (not staged; restoring goes on only when the operator leaves them out)
     *   flagged  files restored under their own name whose content looks like script text
     * .htaccess and .user.ini are never staged, at any depth or spelling: only the server's own count.
     */
    function setupStageUploads(ZipArchive $zip, string $stageDir, array $options = []): array {
        $maxFileBytes  = $options['max_file_bytes']  ?? (500 * 1024 * 1024);        // what the application accepts as one upload
        $maxTotalBytes = $options['max_total_bytes'] ?? (4 * 1024 * 1024 * 1024);
        $out = ['error' => null, 'files' => [], 'blocked' => [], 'flagged' => [], 'bytes' => 0];
        $fail = static function (string $why) use (&$out): array { $out['error'] = $why; return $out; };
        if (!is_dir($stageDir) && !mkdir($stageDir, 0700, true)) return $fail('the private staging folder could not be created');

        // Every path first: two entries must never end up at one path, and no path may be both a file and a folder.
        $entries = [];
        $folders = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if ($name === '' || str_starts_with($name, '__MACOSX/') || preg_match('#(^|/)(\.DS_Store|Thumbs\.db)$#i', $name)) continue;
            if (preg_match('#^(?:/|\\\\|[a-zA-Z]:[\\\\/])#', $name) || preg_match('/[\x00-\x1f\x7f\\\\]/', $name)) return $fail("a file name in it is not allowed: $name");
            $parts = array_values(array_filter(explode('/', $name), static fn ($p) => $p !== '' && $p !== '.'));
            if (in_array('..', $parts, true) || $parts === []) return $fail("a file name in it is not allowed: $name");
            if (str_ends_with($name, '/')) continue;
            foreach (array_slice($parts, 0, -1) as $folder) {
                if (in_array(strtolower(rtrim($folder, '. ')), ['.htaccess', '.user.ini'], true)) return $fail("a folder name in it is not allowed: $name");
            }
            $path = implode('/', $parts);
            $base = strtolower(rtrim(end($parts), ". "));
            if ($base === '.htaccess' || $base === '.user.ini') continue;
            if (isset($entries[$path])) return $fail("two files in it would be written to the same place: $path");
            $entries[$path] = $i;
            for ($d = 1; $d < count($parts); $d++) $folders[implode('/', array_slice($parts, 0, $d))] = true;
        }
        foreach ($entries as $path => $i) {
            if (isset($folders[$path])) return $fail("one name in it is both a file and a folder: $path");
        }

        foreach ($entries as $path => $i) {
            $path = (string) $path;
            $stream = $zip->getStreamIndex($i);
            if ($stream === false) return $fail("a file in it cannot be read: $path");
            $target = "$stageDir/$path";
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) { fclose($stream); return $fail("a folder could not be staged for: $path"); }

            // An index.php is restored only as a guard (uploadGuardContent): one with nothing in it, or the release's own file. It is judged by
            // the bytes read (not by the size the archive states) and the guard's own content is written.
            if (basename($path) === 'index.php') {
                $guard = uploadGuardContent($path, $stream);
                fclose($stream);
                if ($guard === null) { $out['blocked'][$path] = 'a PHP file'; continue; }
                if (file_put_contents($target, $guard) !== strlen($guard)) return $fail("a file could not be staged: $path");
                $out['files'][] = $path;
                continue;
            }
            if (hasDangerousExtension($path)) {
                fclose($stream);
                $out['blocked'][$path] = 'a file type that is not restored';
                continue;
            }

            $to = fopen($target, 'wb');
            if (!$to) { fclose($stream); return $fail("a file could not be staged: $path"); }
            $bytes = 0;
            $why = null;
            while (!feof($stream)) {
                $chunk = fread($stream, 1 << 15);
                if ($chunk === false) { $why = 'a file in it cannot be read'; break; }
                $bytes += strlen($chunk);
                $out['bytes'] += strlen($chunk);
                if ($bytes > $maxFileBytes) { $why = 'a file is larger than the application accepts'; break; }
                if ($out['bytes'] > $maxTotalBytes) { $why = 'it is larger than the restore accepts'; break; }
                if (fwrite($to, $chunk) !== strlen($chunk)) { $why = 'the staging copy could not be written (disk full?)'; break; }
            }
            fclose($stream);
            fclose($to);
            if ($why !== null) return $fail("$why: $path");
            if (contentLooksExecutable($target)) $out['flagged'][] = $path;
            $out['files'][] = $path;
        }

        return $out;
    }
}

if (!function_exists('setupUploadGuard')) {
    /** A guard file of the server's own, which a restore keeps: uploads/.htaccess, and every index.php uploadGuardContent() accepts. */
    function setupUploadGuard(string $path, string $uploadDir): bool {
        if ($path === "$uploadDir/.htaccess") return true;

        if (basename($path) !== 'index.php' || !is_file($path) || is_link($path) || !($stream = fopen($path, 'rb'))) return false;
        $guard = uploadGuardContent(str_starts_with($path, "$uploadDir/") ? substr($path, strlen($uploadDir) + 1) : '', $stream);
        fclose($stream);

        return $guard !== null;
    }
}

if (!function_exists('setupUploadsTargetProblem')) {
    /** Why the staged files cannot be published into $uploadDir, or null. Called before anything is changed. */
    function setupUploadsTargetProblem(string $uploadDir, int $bytes, int $linkOwner = 0): ?string {
        $uploadDir = rtrim($uploadDir, '/');
        // A linked uploads folder: only one the administrator made (owned by root), to a folder of the web server account.
        if (is_link($uploadDir)) {
            clearstatcache();
            $probe = tempnam(sys_get_temp_dir(), 'own');   // made by this process: says which account it is
            $me = fileowner($probe);
            unlink($probe);
            $real = realpath($uploadDir);
            if (lstat($uploadDir)['uid'] !== $linkOwner || $real === false || !is_dir($real) || fileowner($real) !== $me
                || str_starts_with(realpath(dirname($uploadDir)) . '/', rtrim($real, '/') . '/')) {
                return 'uploads is a link that cannot be used: the link must belong to root and lead to a folder of the web server account that does not hold the app. Look where it points first (readlink -f on the link); only if that is the folder you meant, run chown -h root:root on the link';
            }
        }
        if (!is_dir($uploadDir)) return is_writable(dirname($uploadDir)) ? null : 'the uploads folder does not exist and cannot be created';
        if (!is_writable($uploadDir)) return "the web server cannot write to $uploadDir";
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD);
        foreach ($it as $node) {
            if ($node->isDir() && !$node->isLink() && (!is_writable($node->getPathname()) || !is_readable($node->getPathname()))) {
                return 'the web server cannot write to ' . $node->getPathname();
            }
        }
        $free = @disk_free_space($uploadDir);

        return $free !== false && $free < $bytes + 64 * 1024 * 1024 ? 'there is not enough free disk space for the uploaded files' : null;
    }
}

if (!function_exists('setupPublishUploads')) {
    /** Empties $uploadDir except the server's guard files, then moves the staged files in. Returns why it failed, or null. */
    function setupPublishUploads(string $stageDir, array $files, string $uploadDir): ?string {
        $uploadDir = rtrim($uploadDir, '/');
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true)) return 'the uploads folder could not be created';
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($uploadDir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $node) {
            $path = $node->getPathname();
            if ($node->isDir() && !$node->isLink()) @rmdir($path);                 // stays when it still holds a guard
            elseif (!setupUploadGuard($path, $uploadDir)) @unlink($path);
        }
        foreach ($files as $file) {
            $target = "$uploadDir/$file";
            if (setupUploadGuard($target, $uploadDir) && is_file($target)) continue;   // the server's own guard stays as it is
            if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0750, true)) return "a folder could not be created for $file";
            if (!@rename("$stageDir/$file", $target) && !@copy("$stageDir/$file", $target)) return "a file could not be written: $file";
            @chmod($target, 0640);
        }

        return null;
    }
}

// ------------------------------
// The backup's manifest
// ------------------------------
if (!function_exists('setupReadManifest')) {
    /**
     * @return array{state: string, data: ?array, encrypted: bool} state: 'ok', 'none' (no manifest), 'passphrase_needed', 'decrypt_failed'.
     * An encrypted manifest is the one that counts when both are there.
     */
    function setupReadManifest(string $tempDir, ?string $passphrase): array {
        $plain = $tempDir . '/backup-manifest.json';
        $enc   = $tempDir . '/backup-manifest.json.enc';
        if (!is_file($enc)) {
            if (!is_file($plain)) {
                return ['state' => 'none', 'data' => null, 'encrypted' => false];
            }
            $data = json_decode((string) file_get_contents($plain), true);
            return ['state' => 'ok', 'data' => is_array($data) ? $data : [], 'encrypted' => false];
        }
        if ($passphrase === null || $passphrase === '') {
            return ['state' => 'passphrase_needed', 'data' => null, 'encrypted' => true];
        }
        $passFile = tempnam(sys_get_temp_dir(), 'restman_pass_');
        $out = tempnam(sys_get_temp_dir(), 'restman_dec_');
        @chmod($passFile, 0600);
        @chmod($out, 0600);
        file_put_contents($passFile, $passphrase);
        $data = null;
        // The app encrypts the manifest with 600000 PBKDF2 iterations; manifests from before that (and deploy/backup.sh archives
        // of older versions) used OpenSSL's default. Try the new count first, then the old one.
        foreach (['-iter 600000', ''] as $iterArg) {
            $lines = [];
            exec(sprintf('openssl enc -d -aes-256-cbc -pbkdf2 %s -salt -in %s -out %s -pass file:%s 2>&1',
                $iterArg, escapeshellarg($enc), escapeshellarg($out), escapeshellarg($passFile)), $lines, $code);
            clearstatcache();
            $data = $code === 0 ? json_decode((string) file_get_contents($out), true) : null;
            if (is_array($data)) {
                break;
            }
        }
        @unlink($passFile);
        @unlink($out);

        return is_array($data) ? ['state' => 'ok', 'data' => $data, 'encrypted' => true] : ['state' => 'decrypt_failed', 'data' => null, 'encrypted' => true];
    }
}

if (!function_exists('setupConfigSettingsKey')) {
    /** The settings key config.php holds now, or ''. */
    function setupConfigSettingsKey(string $configPath): string {
        return preg_match('/^\$config_settings_enc_key = \'(.*)\';$/m', (string) @file_get_contents($configPath), $m) ? $m[1] : '';
    }
}

if (!function_exists('setupKeyMatches')) {
    function setupKeyMatches(string $key, string $fingerprint): bool {
        return $key !== '' && hash_equals($fingerprint, substr(hash('sha256', 'rivetit-settings-key-fingerprint|v1|' . $key), 0, 16));
    }
}

if (!function_exists('setupManifestRefusal')) {
    /**
     * Why a restore must not start because the settings key could not be recovered from it, or null. Asked before anything is changed.
     * A backup without an encrypted manifest (an older version) is not refused.
     */
    function setupManifestRefusal(string $tempDir, ?string $passphrase, string $configPath, ?string $suppliedKey = null): ?string {
        $read = setupReadManifest($tempDir, $passphrase);
        if ($read['state'] === 'none') {
            return null;   // a backup from before manifests
        }
        if ($read['state'] === 'passphrase_needed') {
            return "This backup's manifest is encrypted: enter the backup passphrase that was set in Admin > Backup when the backup was taken.";
        }
        if ($read['state'] !== 'ok') {
            return "The backup passphrase does not open this backup's manifest. It is wrong, or the file is damaged.";
        }
        $key = (string) ($read['data']['settings_enc_key'] ?? '');
        $fingerprint = (string) ($read['data']['settings_enc_key_fingerprint'] ?? '');
        if ($key === '' && $fingerprint === '') {
            // an older backup without an encrypted manifest may say nothing about the key
            return $read['encrypted'] ? "This backup's manifest holds neither the settings key nor its fingerprint." : null;
        }
        if ($key !== '' && !preg_match('/^[0-9a-fA-F]{32,128}\z/', $key)) {
            return "The settings key in this backup's manifest is not a usable key.";
        }
        $supplied = trim((string) $suppliedKey);
        if ($key === '' && $supplied !== '' && (!preg_match('/^[0-9a-fA-F]{32,128}\z/', $supplied) || !setupKeyMatches($supplied, $fingerprint))) {
            return 'The settings key you entered does not match this backup.';
        }
        // The manifest names the key only by its fingerprint: the restore can go on by itself when config.php already holds that key.
        if ($key === '' && $supplied === '' && !setupKeyMatches(setupConfigSettingsKey($configPath), $fingerprint)) {
            return 'This backup does not hold the settings key, and this server has another one. Enter the original $config_settings_enc_key '
                . '(from the old server\'s config.php) under "Original settings key".';
        }
        if (($key !== '' || $supplied !== '') && (!is_writable($configPath)
            || !preg_match('/^\$config_settings_enc_key = \'.*\';$/m', (string) file_get_contents($configPath)))) {
            return 'config.php cannot be given the settings key: it must be writable by the web server and hold a $config_settings_enc_key line.';
        }

        return null;
    }
}

if (!function_exists('setupRestoreResultHtml')) {
    /**
     * The page a restore always ends on.
     *
     * @param array{files:int,folders:int,files_problem:?string,blocked:array<string,string>,flagged:list<string>,key_status:string,key_message:string,
     *              notes:list<string>,flag_set:bool,database:string} $r
     */
    function setupRestoreResultHtml(array $r): string {
        $h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $list = static fn (array $names): string => '<ul>' . implode('', array_map(static fn ($n) => '<li>' . $h((string) $n) . '</li>', $names)) . '</ul>';
        $applied = $r['key_status'] === 'applied';
        $title = $r['files_problem'] === null ? 'Backup restored' : 'Database restored, some files were not';
        $html = '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>' . $h($title) . '</title></head><body><h1>' . $h($title) . '</h1>'
            . '<h2>Database</h2><p>Restored.</p><h2>Uploaded files</h2>';
        if ($r['files_problem'] === null) {
            $html .= '<p>' . $h($r['files'] . ' file(s) in ' . $r['folders'] . ' folder(s) restored.') . '</p>';
        } else {
            $html .= '<p><strong>Not all uploaded files were restored:</strong> ' . $h($r['files_problem']) . '</p>'
                . '<p><strong>Fix that, then send the same backup again</strong> from the <a href="index.php?restore">restore page</a>: setup has been left open for it. <strong>Do this now: until setup is finished, anyone who can reach this site can use this page.</strong> '
                . 'The restore page only takes a backup while the database has no users, so first empty that table (the backup brings the users back):</p><pre>'
                . $h('sudo mariadb ' . $r['database'] . ' -e "DELETE FROM users"') . '</pre>';
        }
        if ($r['blocked']) {
            $html .= '<p>Not restored (they are still in the backup zip):</p>' . $list(array_keys($r['blocked']));
        }
        if ($r['flagged']) {
            $html .= '<p>Restored, and worth a look, because the content looks like script text:</p>' . $list($r['flagged']);
        }
        $html .= '<h2>Settings key</h2><p><strong>' . ($applied ? 'Applied.' : 'NOT applied.') . '</strong> ' . $h($r['key_message']) . '</p>';
        if (!$applied) {
            $html .= '<p>Until the original key is in config.php, saved mail and API passwords and the credential vault cannot be read, and accounts with '
                . 'two-factor sign-in cannot sign in. To set the key, or to clear two-factor for an account that must get in, see "Settings key and two-factor '
                . 'after a restore" in deploy/README.md. Clearing it for one account (it then sets two-factor up again):</p><pre>'
                . $h('sudo mariadb ' . $r['database'] . " -e \"UPDATE users SET user_token = NULL WHERE user_email = 'you@example.com' AND user_type = 1\"") . '</pre>';
        }
        foreach ($r['notes'] as $note) {
            $html .= '<p>' . $h($note) . '</p>';
        }
        if (!$r['flag_set'] && $r['files_problem'] === null) {
            $html .= '<p><strong>Setup is still open:</strong> add <code>$config_enable_setup = 0;</code> to config.php now.</p>';
        }

        return $html . ($r['files_problem'] === null ? '<p><a href="../login.php">Continue to sign in</a></p>' : '') . '</body></html>';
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
        $read = setupReadManifest($tempDir, $passphrase);
        if ($read['state'] === 'passphrase_needed') {
            return ['status' => 'passphrase_needed', 'message' => "This backup's manifest is encrypted (the backup passphrase set in Admin > Backup when it was taken) - enter that passphrase to recover its settings-encryption key, or SMTP/IMAP passwords, RMM/webhook secrets and the credential vault will not decrypt after this restore."];
        }
        if ($read['state'] === 'decrypt_failed') {
            return ['status' => 'decrypt_failed', 'message' => "This backup's manifest (backup-manifest.json.enc) could not be decrypted with the passphrase entered - it's either wrong, or the file is corrupt. Settings-encryption-key recovery was skipped; SMTP/IMAP passwords, RMM/webhook secrets and the credential vault may not decrypt correctly."];
        }
        if ($read['state'] === 'none') {
            return ['status' => 'not_found', 'message' => "This backup has no backup-manifest.json (it predates settings-encryption-key capture). config_settings_enc_key was left as-is; if this isn't a restore onto its own original config.php, SMTP/IMAP passwords, RMM/webhook secrets and the credential vault will need to be re-entered by hand."];
        }
        $data = $read['data'];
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
            } elseif ($fingerprint !== '' && setupKeyMatches(setupConfigSettingsKey($configPath), $fingerprint)) {
                return ['status' => 'applied', 'message' => "config.php already holds the key this backup was made with, so nothing had to be changed."];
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
