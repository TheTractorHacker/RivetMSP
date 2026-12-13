<?php

declare(strict_types=1);

namespace RivetMSP\Audit;

use RivetMSP\Platform\PlatformSettings;

/**
 * Optional copy of every sealed audit event to a JSON-lines file and/or syslog, for a SIEM or a log shipper. Off by default
 * (platform settings audit_sink_path, audit_sink_syslog). Never throws: a full disk must not stop the action being audited.
 */
final class AuditSink
{
    /** A file path the sink may write: absolute, no traversal, not a symlink, not inside the web root, in a directory that exists. @return string|null why not, or null when it is fine */
    public static function pathProblem(string $path, string $appRoot): ?string
    {
        $path = trim($path);
        if ($path === '') {
            return null;
        }
        if ($path[0] !== '/' || str_contains($path, "\0") || preg_match('#(^|/)\.\.(/|$)#', $path)) {
            return 'Use an absolute path without "..".';
        }
        // MSP-DS-113: plain characters only and a log-style extension, so a path can never carry markup or name an executable file (.php).
        if (!preg_match('#^[A-Za-z0-9_./-]+$#', $path) || !preg_match('/\.(log|jsonl|ndjson|json|txt)$/i', $path)) {
            return 'Use a path of letters, digits, "_", "-", "." and "/" that ends in .log, .jsonl, .ndjson, .json or .txt.';
        }
        $dir = dirname($path);
        $realDir = realpath($dir);
        if ($realDir === false || !is_dir($realDir)) {
            return 'The directory does not exist.';
        }
        $realRoot = realpath($appRoot) ?: $appRoot;
        if ($realDir === $realRoot || str_starts_with($realDir . '/', rtrim($realRoot, '/') . '/')) {
            return 'Choose a directory outside the application folder (for example /var/log/rivetmsp/).';
        }
        if (is_link($path)) {
            return 'The path is a symbolic link.';
        }
        if (is_dir($path)) {
            return 'The path is a directory.';
        }
        if (!is_writable(file_exists($path) ? $path : $realDir)) {
            return 'The web server user cannot write there.';
        }

        return null;
    }

    /** M5-6: is a file or syslog copy configured? */
    public static function enabled(\mysqli $db): bool
    {
        try {
            return PlatformSettings::get($db, 'audit_sink_path') !== '' || PlatformSettings::bool($db, 'audit_sink_syslog');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** @param list<array<string,mixed>> $rows audit rows: sealed ones, or (M5-6, while sealing is blocked) unsealed ones, written with "sealed":false */
    public static function write(\mysqli $db, array $rows, string $appRoot): void
    {
        if ($rows === []) {
            return;
        }
        try {
            $path = PlatformSettings::get($db, 'audit_sink_path');
            $syslog = PlatformSettings::bool($db, 'audit_sink_syslog');
            if ($path === '' && !$syslog) {
                return;
            }
            $lines = [];
            foreach ($rows as $r) {
                $meta = $r['metadata_json'] !== null ? json_decode((string) $r['metadata_json'], true) : null;
                $lines[] = json_encode([
                    'ts' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $r['created_at'] . ' UTC') ?: time()),
                    'app' => 'rivetmsp', 'audit_id' => (int) $r['audit_id'], 'event' => $r['event_type'], 'actor_user_id' => $r['actor_user_id'] === null ? null : (int) $r['actor_user_id'],
                    'entity_type' => $r['entity_type'], 'entity_id' => $r['entity_id'], 'action' => $r['action'], 'summary' => $r['summary'], 'metadata' => $meta,
                    'ip' => $r['ip_address'], 'request_id' => $r['request_id'], 'sealed' => ($r['row_hash'] ?? null) !== null, 'prev_hash' => $r['prev_hash'] ?? null, 'row_hash' => $r['row_hash'] ?? null,
                    'accepted_unsealed' => !empty($r['accepted_unsealed']),   // R7: an unsealed row below the head that an administrator accepted at a Re-anchor
                    'sealed_late' => !empty($r['sealed_late']),   // R2 MONEY-9: sealed long after it was written / dated out of order (an off-database copy of the alert)
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_HEX_TAG | JSON_HEX_AMP);
            }
            if ($path !== '' && self::pathProblem($path, $appRoot) === null) {
                @file_put_contents($path, implode("\n", $lines) . "\n", FILE_APPEND | LOCK_EX);
            }
            if ($syslog && function_exists('openlog')) {
                @openlog('rivetmsp-audit', LOG_PID, LOG_AUTH);
                foreach ($lines as $l) {
                    @syslog(LOG_INFO, $l);
                }
                @closelog();
            }
        } catch (\Throwable $e) {
            // never break the audited action
        }
    }
}
