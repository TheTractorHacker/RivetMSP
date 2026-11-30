<?php

declare(strict_types=1);

/*
 * Hosted Linux agent files (ported from RivetIT's own Linux-hosting work; DB 2.6.104).
 *
 * The Add device page used to give a Linux server a command that needed a tarball to be unpacked first, unless the Linux files were recorded as GitHub
 * links. This server can now HOST them: the Linux agent for amd64 and arm64, install-linux.sh and the optional .tar.gz, in their own table
 * (endpoint_agent_linux_files) and their own folder under the agent binary directory (outside the web root, random file names, denied by .htaccess and by
 * the edition's nginx rules). It is a separate store from the Windows binaries: those are PE files that can become an agent UPDATE; these are only ever
 * served to a person who holds a valid enrollment token.
 *
 * Files come in three ways: the local build host (includes/rmm_agent_localbuild.php), Agent updates > Publish (includes/rmm_agent_feed.php, Feed::publish)
 * and a manual upload on the Agent binaries card (admin/post/settings_endpoint_agent.php). All three go through LinuxStore::store(), which validates,
 * hashes and stores. Nothing here trusts a name, a size or a hash that came from outside.
 *
 * SELF-UPDATE (RivetCore 1.0.0-rc.30). This table is for INSTALLING: the files a person fetches with the Add device command, before the machine is enrolled.
 * It never feeds endpoint_agent_releases (a release row without os='linux' is a Windows release since Core migration 0037, so a release made from this table
 * would offer a Linux file to Windows PCs, or the Windows .exe to Linux devices as before rc.30). An enrolled Linux device updates itself through Core's
 * agent_update like a Windows PC does, from Core's own endpoint_agent_binaries/endpoint_agent_releases rows with os='linux': every path that stores a Linux
 * agent PROGRAM here (the build host, Publish, the manual upload) also hands the same verified file to RmmAdmin::uploadBinary() with os=linux
 * (publishToCore() below), which validates it again (ELF, CPU, the version string inside the file), copies it into Core's binary directory under its own
 * bin_<32 hex>.bin name and, when a ring was chosen, creates the os='linux' release. install-linux.sh and the tarballs stay here only: Core hosts executables.
 *
 * DOWNLOAD CREDENTIAL. The install command must not carry the enrollment token to a URL. It carries, per file, a credential derived from the token row:
 *     rvdl1.<token selector>.<expiry>.<HMAC-SHA256(key = stored SHA-256 of the token secret, "rivetmsp-linux-dl|v1|selector|file|version|expiry")>
 * The route (api/v1/agent_linux_file.php) looks the token up by selector, refuses a revoked or expired token, recomputes the HMAC and compares in constant
 * time. The token itself never leaves the page or the command's token file, a credential works for one file at one version, and it does not use up an
 * enrollment.
 */

namespace RivetMsp\AgentFeed;

require_once __DIR__ . '/rmm_agent_feed.php';

final class LinuxStore
{
    public const VERSION_RE = '/^\d{1,5}\.\d{1,5}\.\d{1,5}(?:-[0-9A-Za-z][0-9A-Za-z.-]{0,19})?\z/';
    public const SCRIPT_MAX = 262144;             // install-linux.sh: a small shell script
    public const CRED_CAP_S = 86400;              // a download credential never outlives 24 hours, whatever the token lifetime
    public const CRED_RE = '/^rvdl1\.([0-9a-f]{12})\.(\d{9,12})\.([0-9a-f]{64})\z/';

    /** The file names this store accepts. @return array{kind:string,arch:string}|null */
    public static function parseName(mixed $name): ?array
    {
        if (!is_string($name)) {
            return null;
        }
        if ($name === 'install-linux.sh') {
            return ['kind' => 'script', 'arch' => ''];
        }
        if (preg_match('/^rivetit-agent-linux-(amd64|arm64)\z/', $name, $m) === 1) {
            return ['kind' => 'binary', 'arch' => $m[1]];
        }
        if (preg_match('/^rivetit-agent-linux-(amd64|arm64)\.tar\.gz\z/', $name, $m) === 1) {
            return ['kind' => 'tarball', 'arch' => $m[1]];
        }

        return null;
    }

    /** Every name the store accepts, in the order the page lists them. @return list<string> */
    public static function names(): array
    {
        return ['install-linux.sh', 'rivetit-agent-linux-amd64', 'rivetit-agent-linux-arm64', 'rivetit-agent-linux-amd64.tar.gz', 'rivetit-agent-linux-arm64.tar.gz'];
    }

    public static function ready(?\mysqli $mysqli = null): bool
    {
        static $memo = [];
        $mysqli ??= $GLOBALS['mysqli'] ?? null;
        $key = $mysqli instanceof \mysqli ? spl_object_id($mysqli) : 0;
        if (empty($memo[$key])) {
            $ok = false;
            if ($mysqli instanceof \mysqli) {
                $a = mysqli_query($mysqli, "SHOW TABLES LIKE 'endpoint_agent_linux_files'");
                $ok = $a && mysqli_num_rows($a) > 0;
            }
            $memo[$key] = $ok;
        }

        return $memo[$key];
    }

    /** The folder of the hosted Linux files (inside the agent binary directory, created with its deny files), or null. */
    public static function dir(): ?string
    {
        try {
            $base = \rivetRmmModule()->binaryStore()->storageDir();
        } catch (\Throwable) {
            return null;
        }
        if ($base === null || $base === '' || !is_dir($base)) {
            return null;
        }
        $dir = rtrim($base, '/') . '/linux';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        if (!is_dir($dir) || !is_writable($dir)) {
            return null;
        }
        if (!is_file("$dir/.htaccess")) {
            @file_put_contents("$dir/.htaccess", "Require all denied\nOptions -Indexes -ExecCGI\n");
        }
        if (!is_file("$dir/index.html")) {
            @file_put_contents("$dir/index.html", '');
        }

        return $dir;
    }

    /** The size cap of one file of this name. */
    public static function maxBytes(string $name): int
    {
        $p = self::parseName($name);
        if ($p !== null && $p['kind'] === 'script') {
            return self::SCRIPT_MAX;
        }
        try {
            return max(1048576, (int) \rivetRmmModule()->binaryStore()->maxBytes());
        } catch (\Throwable) {
            return 64 * 1048576;
        }
    }

    /**
     * Check a candidate file against its name. null = acceptable, otherwise the reason.
     *   - binary: a 64-bit little-endian ELF executable (ET_EXEC or ET_DYN) whose e_machine is the one the name says. A Windows PE, a script or a wrong CPU is refused.
     *   - script: a SMALL text file that starts with a shell shebang; no NUL byte, no ELF/PE/gzip magic, valid UTF-8, no control characters other than tab, CR, LF.
     *   - tarball: a gzip stream (magic and deflate method); the content is not unpacked here because nothing on this server ever runs it.
     */
    public static function validate(string $path, string $name, ?int $maxBytes = null): ?string
    {
        $p = self::parseName($name);
        if ($p === null) {
            return 'That file name is not one this server hosts.';
        }
        if (!is_file($path) || is_link($path) || !is_readable($path)) {
            return 'The file could not be read.';
        }
        $size = (int) filesize($path);
        $cap = $maxBytes ?? self::maxBytes($name);
        if ($size < 1) {
            return 'The file is empty.';
        }
        if ($size > $cap) {
            return 'The file is larger than the limit of ' . $cap . ' bytes.';
        }
        if ($p['kind'] === 'binary') {
            if ($size < 4096) {
                return 'The file is too small to be an agent program.';
            }
            $d = \RivetCore\Rmm\Binaries\BinaryInspector::detect($path);
            if (is_string($d)) {
                return $d;
            }
            if ($d['format'] !== 'elf') {
                return 'This is not a Linux program (an ELF file is required).';
            }
            if ($d['arch'] !== $p['arch']) {
                return 'The program is built for a different CPU than ' . $name . ' says (e_machine ' . (int) $d['machine'] . ').';
            }
            $h = (string) file_get_contents($path, false, null, 0, 20);
            $type = strlen($h) >= 18 ? (int) (unpack('v', substr($h, 16, 2))[1] ?? 0) : 0;
            if ($type !== 2 && $type !== 3) {
                return 'This ELF file is not an executable (relocatable objects and core dumps are refused).';
            }

            return null;
        }
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        if ($p['kind'] === 'tarball') {
            return strlen($head) >= 10 && str_starts_with($head, "\x1f\x8b\x08") ? null : 'This is not a gzip file.';
        }
        // install-linux.sh
        $body = (string) file_get_contents($path);
        if (strlen($body) !== $size) {
            return 'The file could not be read.';
        }
        if (preg_match('/\A#!\s{0,3}\/(?:usr\/)?bin\/(?:env\s+)?(?:ba|da|a)?sh\b[^\n]{0,80}\n/', $body) !== 1) {
            return 'install-linux.sh must start with a shell shebang line (for example #!/usr/bin/env bash).';
        }
        if (str_contains($body, "\0") || preg_match('/[\x01-\x08\x0b\x0c\x0e-\x1f\x7f]/', $body) === 1) {
            return 'install-linux.sh contains binary data.';
        }
        if (preg_match('//u', $body) !== 1) {
            return 'install-linux.sh is not valid UTF-8 text.';
        }

        return null;
    }

    /**
     * Store one validated file and record it.
     *
     * @param array{activate?:bool,ring?:?string,pct?:int,notes?:string,source?:string,expected_sha256?:string} $opts
     * @return array{ok:bool,error?:string,file_id?:int,sha256?:string,size?:int,current?:bool,replay?:bool}
     */
    public static function store(\mysqli $mysqli, string $srcPath, string $name, string $version, int $userId, array $opts = []): array
    {
        if (!self::ready($mysqli)) {
            return ['ok' => false, 'error' => 'Run the database update first (the hosted Linux files table is missing).'];
        }
        $p = self::parseName($name);
        if ($p === null || preg_match(self::VERSION_RE, $version) !== 1) {
            return ['ok' => false, 'error' => 'The file name or the version is not valid.'];
        }
        $err = self::validate($srcPath, $name);
        if ($err !== null) {
            return ['ok' => false, 'error' => "$name: $err"];
        }
        $sha = (string) hash_file('sha256', $srcPath);
        $size = (int) filesize($srcPath);
        $exp = strtolower((string) ($opts['expected_sha256'] ?? ''));
        if ($exp !== '' && !hash_equals($exp, $sha)) {
            return ['ok' => false, 'error' => "$name does not match its expected SHA-256."];
        }
        $e = static fn (string $s): string => mysqli_real_escape_string($mysqli, $s);
        $q = mysqli_query($mysqli, "SELECT file_id, sha256, is_current FROM endpoint_agent_linux_files WHERE version = '" . $e($version) . "' AND name = '" . $e($name) . "'");
        $have = $q ? mysqli_fetch_assoc($q) : null;
        if ($have) {
            if (!hash_equals((string) $have['sha256'], $sha)) {
                return ['ok' => false, 'error' => "$name $version is already stored with different contents. Use a new version number."];
            }
            $id = (int) $have['file_id'];
            mysqli_query($mysqli, "UPDATE endpoint_agent_linux_files SET active = 1 WHERE file_id = $id");
            $replay = true;
        } else {
            $dir = self::dir();
            if ($dir === null) {
                return ['ok' => false, 'error' => 'No writable agent binary directory is configured for this installation.'];
            }
            $storage = bin2hex(random_bytes(16));
            $tmp = "$dir/.incoming_" . bin2hex(random_bytes(8));
            if (!@copy($srcPath, $tmp)) {
                @unlink($tmp);

                return ['ok' => false, 'error' => 'The file could not be written to the agent binary directory.'];
            }
            @chmod($tmp, 0640);
            if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
                @chown($tmp, (int) fileowner($dir));
                @chgrp($tmp, (int) filegroup($dir));
            }
            if (hash_file('sha256', $tmp) !== $sha || !@rename($tmp, "$dir/$storage")) {
                @unlink($tmp);

                return ['ok' => false, 'error' => 'The file could not be stored.'];
            }
            $ring = in_array($opts['ring'] ?? null, ['pilot', 'stable'], true) ? "'" . $opts['ring'] . "'" : 'NULL';
            $pct = max(0, min(100, (int) ($opts['pct'] ?? 100)));
            $src = in_array($opts['source'] ?? '', ['build_host', 'github', 'upload'], true) ? $opts['source'] : 'upload';
            $notes = $e(mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', (string) ($opts['notes'] ?? ''))), 0, 300));
            $ok = mysqli_query($mysqli, "INSERT INTO endpoint_agent_linux_files (version, name, kind, arch, storage_name, size_bytes, sha256, source, uploaded_by, release_ring, rollout_pct, notes, active, is_current, created_at)
                VALUES ('" . $e($version) . "', '" . $e($name) . "', '" . $p['kind'] . "', '" . $p['arch'] . "', '$storage', $size, '$sha', '$src', " . (int) $userId . ", $ring, $pct, '$notes', 1, 0, UTC_TIMESTAMP())");
            if (!$ok) {
                @unlink("$dir/$storage");

                return ['ok' => false, 'error' => 'The file could not be recorded.'];
            }
            $id = (int) mysqli_insert_id($mysqli);
            $replay = false;
        }
        // the first stored file of a name becomes current by itself (nothing to break); a later version becomes current only when asked
        $q = mysqli_query($mysqli, "SELECT COUNT(*) FROM endpoint_agent_linux_files WHERE name = '" . $e($name) . "' AND is_current = 1 AND active = 1 AND file_id <> $id");
        $otherCurrent = $q && (int) mysqli_fetch_row($q)[0] > 0;
        $current = false;
        if (!empty($opts['activate']) || !$otherCurrent) {
            $current = self::setCurrent($mysqli, $id);
        }

        return ['ok' => true, 'file_id' => $id, 'sha256' => $sha, 'size' => $size, 'current' => $current, 'replay' => $replay];
    }

    public static function setCurrent(\mysqli $mysqli, int $fileId): bool
    {
        $q = mysqli_query($mysqli, 'SELECT name FROM endpoint_agent_linux_files WHERE active = 1 AND file_id = ' . $fileId);
        $r = $q ? mysqli_fetch_assoc($q) : null;
        if (!$r) {
            return false;
        }
        $n = mysqli_real_escape_string($mysqli, (string) $r['name']);
        mysqli_query($mysqli, "UPDATE endpoint_agent_linux_files SET is_current = 0 WHERE name = '$n'");
        mysqli_query($mysqli, "UPDATE endpoint_agent_linux_files SET is_current = 1 WHERE file_id = $fileId");

        return true;
    }

    /** Remove a stored file (record and bytes). A current file cannot be removed while it is current. Returns an error text or null. */
    public static function delete(\mysqli $mysqli, int $fileId): ?string
    {
        $q = mysqli_query($mysqli, 'SELECT * FROM endpoint_agent_linux_files WHERE file_id = ' . $fileId);
        $r = $q ? mysqli_fetch_assoc($q) : null;
        if (!$r) {
            return 'That file is not stored.';
        }
        if ((int) $r['is_current'] === 1) {
            return 'This is the current file. Make another version current first.';
        }
        mysqli_query($mysqli, 'DELETE FROM endpoint_agent_linux_files WHERE file_id = ' . $fileId);
        $path = self::path($r);
        if ($path !== null) {
            @unlink($path);
        }

        return null;
    }

    /** Absolute path of a stored file, or null (built only from the generated 32 hex storage name). */
    public static function path(array $row): ?string
    {
        $dir = self::dir();
        $s = (string) ($row['storage_name'] ?? '');
        if ($dir === null || preg_match('/^[0-9a-f]{32}\z/', $s) !== 1) {
            return null;
        }

        return "$dir/$s";
    }

    /** The current active row of a file name, or null. */
    public static function current(\mysqli $mysqli, string $name): ?array
    {
        if (!self::ready($mysqli) || self::parseName($name) === null) {
            return null;
        }
        $q = mysqli_query($mysqli, "SELECT * FROM endpoint_agent_linux_files WHERE name = '" . mysqli_real_escape_string($mysqli, $name) . "' AND active = 1 AND is_current = 1 ORDER BY file_id DESC LIMIT 1");

        return ($q && ($r = mysqli_fetch_assoc($q))) ? $r : null;
    }

    /** One stored file by name and version. */
    public static function find(\mysqli $mysqli, string $name, string $version): ?array
    {
        if (!self::ready($mysqli) || self::parseName($name) === null || preg_match(self::VERSION_RE, $version) !== 1) {
            return null;
        }
        $e = static fn (string $s): string => mysqli_real_escape_string($mysqli, $s);
        $q = mysqli_query($mysqli, "SELECT * FROM endpoint_agent_linux_files WHERE name = '" . $e($name) . "' AND version = '" . $e($version) . "' AND active = 1 LIMIT 1");

        return ($q && ($r = mysqli_fetch_assoc($q))) ? $r : null;
    }

    /** @return list<array<string,mixed>> */
    public static function listAll(\mysqli $mysqli): array
    {
        $out = [];
        if (!self::ready($mysqli)) {
            return $out;
        }
        $q = mysqli_query($mysqli, 'SELECT f.*, u.user_name FROM endpoint_agent_linux_files f LEFT JOIN users u ON u.user_id = f.uploaded_by ORDER BY f.is_current DESC, f.created_at DESC, f.file_id DESC LIMIT 200');
        while ($q && ($r = mysqli_fetch_assoc($q))) {
            $out[] = $r;
        }

        return $out;
    }

    /**
     * The hosted files the Linux command for one architecture uses: the current script and the current agent. null when either is missing or its bytes are gone.
     *
     * @return array{script:array<string,mixed>,binary:array<string,mixed>,version:string}|null
     */
    public static function commandFiles(\mysqli $mysqli, string $arch): ?array
    {
        $arch = $arch === 'arm64' ? 'arm64' : 'amd64';
        $s = self::current($mysqli, 'install-linux.sh');
        $b = self::current($mysqli, 'rivetit-agent-linux-' . $arch);
        if ($s === null || $b === null) {
            return null;
        }
        foreach ([$s, $b] as $r) {
            $p = self::path($r);
            if ($p === null || !is_file($p)) {
                return null;
            }
        }

        return ['script' => $s, 'binary' => $b, 'version' => (string) $b['version']];
    }

    // ------------------------------------------------------------------ self-update through RivetCore (rc.30)

    /** Whether Core migration 0037 has given endpoint_agent_binaries and endpoint_agent_releases their os column (so a Linux binary can be published into Core). */
    public static function coreOsReady(\mysqli $mysqli): bool
    {
        $q = @mysqli_query($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'os' AND TABLE_NAME IN ('endpoint_agent_binaries', 'endpoint_agent_releases')");

        return $q && (int) mysqli_fetch_row($q)[0] === 2;
    }

    /**
     * Publish a Linux agent PROGRAM into RivetCore's agent binaries (os=linux), so enrolled Linux devices can be offered it as their self-update by Core's
     * agent_update. RmmAdmin::uploadBinary() authorizes ($who needs rmm.binary.publish), validates the file again (64-bit ELF for the CPU, the version string
     * inside it), copies it into Core's binary directory, audits, and creates the os='linux' release when a ring is given. Never made "current": that flag
     * picks the Windows binary installers are stamped from and means nothing for Linux. Publishing the identical file again is a no-op in Core.
     *
     * @param object $admin RivetCore\Rmm\Admin\RmmAdmin
     * @param object $who RivetCore\Rmm\Authz\RmmPrincipal
     * @return array{ok:bool,message:string,binary_id:int}|null null when the name is not an agent program (install-linux.sh and the tarballs are install-time only)
     */
    public static function publishToCore(object $admin, object $who, string $path, string $name, string $version, ?string $ring = null, int $pct = 10): ?array
    {
        $p = self::parseName($name);
        if ($p === null || $p['kind'] !== 'binary') {
            return null;
        }
        $res = $admin->uploadBinary($who, $path, $version, $p['arch'], ['os' => \RivetCore\Rmm\Support\AgentOs::LINUX, 'activate' => false,
            'release_ring' => in_array($ring, ['pilot', 'stable'], true) ? $ring : null, 'rollout_pct' => max(0, min(100, $pct))]);
        $bin = is_array($res->data['binary'] ?? null) ? $res->data['binary'] : null;

        return ['ok' => (bool) $res->ok, 'message' => (string) $res->message, 'binary_id' => $bin !== null ? (int) $bin['binary_id'] : 0];
    }

    /**
     * For the hosted Linux agent programs in $rows: the Core binary with the same version, CPU and SHA-256 (os linux), and the rings its active releases offer.
     *
     * @param list<array<string,mixed>> $rows endpoint_agent_linux_files rows
     * @return array<int,array{binary_id:int,active:bool,rings:list<array{ring:string,pct:int}>}> file_id => state (a program not in Core is absent)
     */
    public static function coreState(\mysqli $mysqli, array $rows): array
    {
        if (!self::coreOsReady($mysqli)) {
            return [];
        }
        $bins = [];
        $q = mysqli_query($mysqli, "SELECT binary_id, version, arch, sha256, active FROM endpoint_agent_binaries WHERE os = 'linux'");
        while ($q && ($b = mysqli_fetch_assoc($q))) {
            $bins[$b['version'] . '|' . $b['arch']] = $b;
        }
        $rings = [];
        $q = mysqli_query($mysqli, "SELECT binary_id, ring, rollout_pct FROM endpoint_agent_releases WHERE os = 'linux' AND active = 1 AND binary_id IS NOT NULL ORDER BY ring");
        while ($q && ($r = mysqli_fetch_assoc($q))) {
            $rings[(int) $r['binary_id']][] = ['ring' => (string) $r['ring'], 'pct' => (int) $r['rollout_pct']];
        }
        $out = [];
        foreach ($rows as $r) {
            $b = $r['kind'] === 'binary' ? ($bins[$r['version'] . '|' . $r['arch']] ?? null) : null;
            if ($b !== null && hash_equals((string) $b['sha256'], (string) $r['sha256'])) {
                $out[(int) $r['file_id']] = ['binary_id' => (int) $b['binary_id'], 'active' => (int) $b['active'] === 1, 'rings' => $rings[(int) $b['binary_id']] ?? []];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ download credential

    /** @return string credential for one file at one version, valid until $exp (unix seconds) */
    public static function credential(string $selector, string $tokenHash, string $name, string $version, int $exp): string
    {
        $mac = hash_hmac('sha256', implode('|', ['rivetmsp-linux-dl', 'v1', $selector, $name, $version, (string) $exp]), strtolower($tokenHash));

        return 'rvdl1.' . $selector . '.' . $exp . '.' . $mac;
    }

    /**
     * Credentials for the files of a command, derived from the enrollment token the command carries.
     *
     * @return array{script:string,binary:string,exp:int}|string credentials, or the reason there are none
     */
    public static function credentialsForToken(\mysqli $mysqli, string $token, array $files): array|string
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3 || $parts[0] !== \RivetCore\Rmm\RmmProtocol::ENROLL_TOKEN_PREFIX || preg_match(\RivetCore\Rmm\RmmProtocol::ENROLL_TOKEN_SELECTOR_RE . 'D', $parts[1]) !== 1
            || preg_match(\RivetCore\Rmm\RmmProtocol::ENROLL_TOKEN_SECRET_RE . 'D', $parts[2]) !== 1) {
            return 'The enrollment token is not well formed.';
        }
        $q = mysqli_query($mysqli, "SELECT token_hash, expires_at, revoked_at FROM endpoint_agent_enrollment_tokens WHERE token_selector = '" . mysqli_real_escape_string($mysqli, $parts[1]) . "'");
        $row = $q ? mysqli_fetch_assoc($q) : null;
        if (!$row || !hash_equals((string) $row['token_hash'], hash('sha256', $parts[2])) || $row['revoked_at'] !== null) {
            return 'The enrollment token is not usable.';
        }
        $until = (int) strtotime((string) $row['expires_at'] . ' UTC');
        $exp = min($until, time() + self::CRED_CAP_S);
        if ($exp <= time()) {
            return 'The enrollment token has expired.';
        }

        return [
            'script' => self::credential($parts[1], (string) $row['token_hash'], (string) $files['script']['name'], (string) $files['script']['version'], $exp),
            'binary' => self::credential($parts[1], (string) $row['token_hash'], (string) $files['binary']['name'], (string) $files['binary']['version'], $exp),
            'exp' => $exp,
        ];
    }

    /**
     * Check a presented credential for this file and version.
     *
     * @return array{ok:bool,reason:string,selector:string,token_id:int}
     */
    public static function verifyCredential(\mysqli $mysqli, string $cred, string $name, string $version): array
    {
        $bad = static fn (string $why, string $sel = '', int $id = 0): array => ['ok' => false, 'reason' => $why, 'selector' => $sel, 'token_id' => $id];
        if (preg_match(self::CRED_RE, $cred, $m) !== 1) {
            return $bad('malformed');
        }
        [, $sel, $exp, $mac] = $m;
        $q = mysqli_query($mysqli, "SELECT token_id, token_hash, expires_at, revoked_at FROM endpoint_agent_enrollment_tokens WHERE token_selector = '" . mysqli_real_escape_string($mysqli, $sel) . "'");
        $row = $q ? mysqli_fetch_assoc($q) : null;
        // always compute, so a miss costs the same as a near miss
        $key = $row ? (string) $row['token_hash'] : str_repeat('0', 64);
        $want = hash_hmac('sha256', implode('|', ['rivetmsp-linux-dl', 'v1', $sel, $name, $version, $exp]), strtolower($key));
        if (!$row || !hash_equals($want, $mac)) {
            return $bad('invalid', $sel);
        }
        $id = (int) $row['token_id'];
        if ($row['revoked_at'] !== null) {
            return $bad('revoked', $sel, $id);
        }
        if ((int) $exp <= time() || (int) strtotime((string) $row['expires_at'] . ' UTC') <= time()) {
            return $bad('expired', $sel, $id);
        }

        return ['ok' => true, 'reason' => 'ok', 'selector' => $sel, 'token_id' => $id];
    }

    // ------------------------------------------------------------------ the command

    /**
     * Turn Core's Linux snippet (which tells the person to unpack the tarball first) into a command that downloads install-linux.sh and the agent FROM THIS
     * SERVER, checks both against the SHA-256 values printed in the command (pinned now), and installs. Returns null when the hosted files are not there (the
     * caller shows the "publish the agent first" message), or when Core's text is not the shape this expects.
     *
     * @return array{command:string,version:string}|null
     */
    public static function command(\mysqli $mysqli, string $coreSnippet, string $arch): ?array
    {
        $arch = $arch === 'arm64' ? 'arm64' : 'amd64';
        $files = self::commandFiles($mysqli, $arch);
        if ($files === null) {
            return null;
        }
        $needle = './install-linux.sh ';
        if (substr_count($coreSnippet, $needle) !== 1 || preg_match("/printf '%s' '(rvte1\\.[0-9a-f]{12}\\.[0-9a-f]{40})' > \"\\\$T\"/", $coreSnippet, $tm) !== 1
            || preg_match("/--server '(https?:\\/\\/[^' ]+)'/", $coreSnippet, $sm) !== 1) {
            return null;
        }
        $creds = self::credentialsForToken($mysqli, $tm[1], $files);
        if (is_string($creds)) {
            return null;
        }
        $server = rtrim($sm[1], '/');
        $hasCa = str_contains($coreSnippet, 'C="$(mktemp)"');
        $q = static fn (string $v): string => "'" . str_replace("'", "'\\''", $v) . "'";
        $url = static fn (array $f): string => $server . '/api/v1/agent_linux_file?name=' . rawurlencode((string) $f['name']) . '&version=' . rawurlencode((string) $f['version']);
        $cmd = str_replace(['trap \'rm -f "$T"', "umask 077\n"], ['trap \'rm -f "$T" "$S" "$B" "$H" "$W"', "umask 077\nS=\"\$(mktemp)\"\nB=\"\$(mktemp)\"\nH=\"\$(mktemp)\"\nW=\"\$(mktemp)\"\n"], $coreSnippet);
        if (!str_contains($cmd, 'rm -f "$T" "$S" "$B" "$H" "$W"') || !str_contains($cmd, 'W="$(mktemp)"')) {
            return null;
        }
        // fetch NAME DEST EXPECTED_SHA256 URL KEY: the key goes to curl as a config file and to wget as a wgetrc, never onto a command line; the answer must match the SHA-256 printed here.
        $caC = $hasCa ? ' --cacert "$C"' : '';
        $caW = $hasCa ? ' --ca-certificate="$C"' : '';
        $fn = "fetch() {\n"
            . "  printf 'header = \"X-Install-Key: %s\"\\n' \"\$5\" > \"\$H\"; printf 'header = X-Install-Key: %s\\n' \"\$5\" > \"\$W\"\n"
            . "  if command -v curl >/dev/null 2>&1; then curl --fail --silent --show-error --max-time 600 --proto '=http,https' -K \"\$H\"$caC -o \"\$2\" \"\$4\"\n"
            . "  elif command -v wget >/dev/null 2>&1; then WGETRC=\"\$W\" wget -q --max-redirect=0$caW -O \"\$2\" \"\$4\"\n"
            . "  else echo 'curl or wget is required' >&2; exit 69; fi || { echo \"Could not download \$1 from the RivetMSP server\" >&2; exit 65; }\n"
            . "  printf '%s  %s\\n' \"\$3\" \"\$2\" | sha256sum -c - >/dev/null || { echo \"\$1 does not match the SHA-256 printed in this command\" >&2; exit 65; }\n"
            . "}\n";
        $calls = 'fetch install-linux.sh "$S" ' . $q((string) $files['script']['sha256']) . ' ' . $q($url($files['script'])) . ' ' . $q($creds['script']) . "\n"
            . 'fetch rivetit-agent-linux-' . $arch . ' "$B" ' . $q((string) $files['binary']['sha256']) . ' ' . $q($url($files['binary'])) . ' ' . $q($creds['binary']) . "\n";
        $cmd = str_replace($needle, $fn . $calls . 'bash "$S" --binary "$B" ', $cmd);
        $ver = (string) preg_replace('/[^0-9A-Za-z._-]/', '', (string) $files['version']);
        $cmd = (string) preg_replace('/^# Run as root from the unpacked [^\n]*\n/m', '# Run as root. It downloads install-linux.sh and the agent (rivetit-agent-linux-' . $arch . ' ' . $ver . ') from this RivetMSP server and checks both against the SHA-256 values below. The token is a secret: do not paste it into tickets or chat.' . "\n", $cmd, 1);

        return ['command' => $cmd, 'version' => $ver];
    }

    /**
     * Is there anything the Linux command for this CPU can download: the hosted script and agent, or (installs that only recorded GitHub links before this
     * feature) a recorded script and agent?
     */
    public static function available(\mysqli $mysqli, string $arch): bool
    {
        if (self::commandFiles($mysqli, $arch) !== null) {
            return true;
        }
        $feed = new Feed($mysqli);
        $record = $feed->ready() ? $feed->linuxRecord() : null;
        if ($record === null) {
            return false;
        }
        $ok = ['script' => false, 'binary' => false];
        foreach ((array) ($record['assets'] ?? []) as $i) {
            if (is_array($i) && isset($ok[$i['kind']]) && ($i['arch'] === $arch || $i['arch'] === '') && preg_match('/^[0-9a-f]{64}\z/', (string) ($i['sha256'] ?? '')) === 1) {
                $ok[$i['kind']] = true;
            }
        }

        return $ok['script'] && $ok['binary'];
    }
}
