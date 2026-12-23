<?php

namespace RivetMSP\Recovery;

/**
 * Scheduled backup jobs (systemd units, /etc/cron.d) that still run deploy/backup.sh or restore_drill.sh from the application folder.
 * Installs up to v26.10.53 were set up that way; the scripts now refuse to run there, so such a job makes no backup until it runs the
 * root-owned copy. Read-only: the files are world-readable and nothing is run. Also builds the warnings shown on the Backup and Update pages.
 */
final class BackupUnits
{
    public static string $unitDir = '/etc/systemd/system';
    public static string $cronDir = '/etc/cron.d';

    public const DOC = 'docs/UPDATING.md, "Scheduled backups after an update"';
    private const KEY = 'backup.units';

    /** @return list<string> the unit and cron files that run a backup script of THIS installation from its own folder */
    public static function fromAppFolder(string $appRoot, ?string $unitDir = null, ?string $cronDir = null): array
    {
        $deploy = self::canonical($appRoot . '/deploy');
        $script = fn (string $command): bool => preg_match_all('~(/[^\s\'"]*)/(?:backup|restore_drill)\.sh(?![\w.-])~', $command, $m) > 0
            && in_array($deploy, array_map([self::class, 'canonical'], $m[1]), true);
        $found = [];
        foreach (glob(($unitDir ?? self::$unitDir) . '/*.service') ?: [] as $unit) {
            foreach (self::commands($unit) as $command) {
                if ($script($command)) {
                    $found[] = $unit;
                    break;
                }
            }
        }
        foreach (glob(($cronDir ?? self::$cronDir) . '/*') ?: [] as $file) {
            foreach (preg_split('/\R/', (string) @file_get_contents($file)) ?: [] as $line) {
                if (!str_starts_with(ltrim($line), '#') && $script($line)) {
                    $found[] = $file;
                    break;
                }
            }
        }

        return $found;
    }

    /**
     * Jobs of THIS installation that the server installer switched off, because the server has a second installation under another account.
     * Such a job only prints why and fails.
     *
     * @return list<string>
     */
    public static function switchedOff(string $appRoot, ?string $unitDir = null): array
    {
        // the installer writes the path with anything unusual replaced
        // as the unit named it, or as it resolves (the app folder may be a link)
        $said = array_map(static fn (string $d): string => 'RivetMSP: not run. ' . preg_replace('~[^A-Za-z0-9._/-]~', '_', $d) . ' belongs',
            array_unique([self::canonical($appRoot), rtrim($appRoot, '/')]));
        $found = [];
        foreach (glob(($unitDir ?? self::$unitDir) . '/*.service') ?: [] as $unit) {
            foreach (self::commands($unit) as $command) {
                if (array_filter($said, static fn (string $s): bool => str_contains($command, $s))
                    || (preg_match('~RivetMSP: not run\. (\S+) belongs~', $command, $m) && self::canonical($m[1]) === self::canonical($appRoot))) {
                    $found[] = $unit;
                    break;
                }
            }
        }

        return $found;
    }

    /** The ExecStart commands systemd would use: the unit, then its drop-ins in name order; an empty ExecStart= clears the list. */
    private static function commands(string $unit): array
    {
        $commands = [];
        foreach (array_merge([$unit], glob($unit . '.d/*.conf') ?: []) as $file) {
            foreach (preg_split('/\R/', (string) @file_get_contents($file)) ?: [] as $line) {
                if (preg_match('/^\s*ExecStart\s*=(.*)$/', $line, $m)) {
                    if (trim($m[1]) === '') {
                        $commands = [];
                    } else {
                        $commands[] = trim($m[1]);
                    }
                }
            }
        }

        return $commands;
    }

    private static function canonical(string $dir): string
    {
        return realpath($dir) ?: rtrim($dir, '/');
    }

    /** Run by cron/cron.php: notification and e-mail (repeated daily by default) while a job still points into the application folder. */
    public static function watch(\mysqli $db, string $appRoot): string
    {
        $found = self::fromAppFolder($appRoot);
        if ($found === []) {
            RecoveryAlerts::clear($db, self::KEY);

            return 'ok';
        }
        $what = 'Scheduled backups on this server will not run until their jobs are updated';
        RecoveryAlerts::raise($db, self::KEY, $what,
            "$what.\n\nThese jobs run a backup script from the application folder, which the script no longer accepts: " . implode(', ', $found)
            . ".\n\nRefresh the installed tools on the server; see " . self::DOC . '.', 'backup.failed', ['error' => $what]);

        return 'from_app_folder';
    }

    /** @return list<string> plain-text warnings for the Backup and Update pages; empty when there is nothing to say */
    public static function warnings(\mysqli $db, string $appRoot, bool $scheduledOn): array
    {
        $out = [];
        $units = self::fromAppFolder($appRoot);
        if ($units !== []) {
            $out[] = 'A scheduled backup job on this server still runs from the application folder, so it makes no backup: '
                . implode(', ', $units) . '.';
        }
        $off = self::switchedOff($appRoot);
        if ($off !== []) {
            $out[] = 'Scheduled backups of this installation are switched off (' . implode(', ', $off) . '): this server has a second installation '
                . 'under another account. Run both under the same account, then run the server installer again.';
        }
        if (!BackupStatus::available($db)) {
            return $out;
        }
        $r = @mysqli_query($db, "SELECT run_ok FROM backup_runs WHERE run_kind <> 'app_manual' AND run_finished_at IS NOT NULL ORDER BY run_id DESC LIMIT 1");
        $lastAutomatic = $r ? mysqli_fetch_row($r) : null;
        if ($lastAutomatic && !(int) $lastAutomatic[0]) {
            $out[] = 'The last automatic backup failed.';
        }
        if (!$scheduledOn && !$lastAutomatic && $units === []) {
            return $out;   // no automatic backup was ever set up here
        }
        $age = BackupStatus::newestGoodAge($db, $appRoot . '/backups');
        $hours = max(1, RecoverySettings::int($db, 'backup_stale_hours'));
        $never = $age === null && !OffsiteStatus::externalDeclared($db)
            && time() - BackupStatus::installedSince($db) > BackupStatus::NEVER_AFTER_DAYS * 86400;
        if ($never || BackupStatus::staleState($age, $hours) === 'stale') {
            $out[] = $never ? 'A backup is overdue: none has succeeded on this server yet.'
                : 'A backup is overdue: the newest good one is ' . round($age / 3600) . " hours old (limit $hours).";
        }

        return $out;
    }
}
