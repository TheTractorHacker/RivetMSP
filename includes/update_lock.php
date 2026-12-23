<?php

declare(strict_types=1);

/*
 * One update at a time, whichever way it is started (Update App, Update Database, deploy/update.sh, scripts/update_cli.php).
 *
 *   The web side and update_cli.php hold a database lock: it goes away with the connection, so a killed run leaves nothing behind.
 *   deploy/update.sh and the Update App helper hold a root-only file lock (take_update_lock in deploy/lib/common.sh), which the web user
 *   cannot take, and leave a root-written note (process id, its start time, the time) that the web side only reads.
 *
 * A held database lock stops deploy/update.sh too, but root can pass --ignore-lock, so it cannot block root for good.
 */

const RIVET_UPDATE_RUN_DIR = '/run';

function rivetUpdateKey(string $appDir): string
{
    return substr(hash('sha256', realpath($appDir) ?: $appDir), 0, 16);
}

function rivetUpdateRootNote(string $appDir, ?string $runDir = null): string
{
    return ($runDir ?? RIVET_UPDATE_RUN_DIR) . '/rivetmsp-update-' . rivetUpdateKey($appDir) . '.running';
}

/** When the root update that wrote the note started, or null when there is no note or its process has gone. */
function rivetUpdateRootStarted(string $note): ?int
{
    if (!preg_match('/^(\d+) (\d+) (\d+)\s*$/', (string) @file_get_contents($note), $m)) {
        return null;
    }
    $stat = @file_get_contents("/proc/{$m[1]}/stat");
    if ($stat === false) {   // /proc hidden from this account: the process group of a live process can still be asked for
        return function_exists('posix_getpgid') && posix_getpgid((int) $m[1]) !== false ? (int) $m[3] : null;
    }
    $fields = preg_split('/\s+/', trim(substr($stat, (int) strrpos($stat, ')') + 1)));

    return ($fields[19] ?? '') === $m[2] ? (int) $m[3] : null;
}

function rivetUpdateBusyMessage(?int $since): string
{
    return 'An update is already running' . ($since ? ', started at ' . date('Y-m-d H:i T', $since) : '') . '. Nothing was done.';
}

/** The time shown for a database lock. Only for the message: the lock itself says whether something runs. */
function rivetUpdateSinceFile(string $appDir): string
{
    return rtrim($appDir, '/') . '/uploads/.update-running';
}

/** Written beside and renamed over: uploads/ is web-writable, so the target must never be followed if it is a link. */
function rivetUpdateRememberStart(string $file): void
{
    $tmp = $file . '.' . bin2hex(random_bytes(6));
    $h = @fopen($tmp, 'x');
    if ($h === false) {
        return;
    }
    fwrite($h, (string) time());
    fclose($h);
    if (!@rename($tmp, $file)) {
        @unlink($tmp);
    }
}

/** The file is in web-writable uploads/: only a regular file is read, and opening never waits (a named pipe there would hang the request). */
function rivetUpdateReadStart(string $file): ?int
{
    if (is_link($file) || !is_file($file) || !($h = @fopen($file, 'rbn'))) {
        return null;
    }
    $stat = fstat($h);
    $value = $stat !== false && ($stat['mode'] & 0170000) === 0100000 ? (int) fread($h, 20) : 0;
    fclose($h);

    return $value ?: null;
}

function rivetUpdateLockName(mysqli $mysqli): string
{
    $db = (string) (mysqli_query($mysqli, 'SELECT DATABASE()')->fetch_row()[0] ?? '');

    return 'rivetmsp_update_' . substr(hash('sha256', $db), 0, 16);
}

/** The "already running" message, or null when nothing runs. Takes nothing. */
function rivetUpdateBusy(mysqli $mysqli, string $appDir, ?string $runDir = null): ?string
{
    $root = rivetUpdateRootStarted(rivetUpdateRootNote($appDir, $runDir));
    if ($root !== null) {
        return rivetUpdateBusyMessage($root);
    }
    $name = rivetUpdateLockName($mysqli);
    $free = mysqli_query($mysqli, "SELECT IS_FREE_LOCK('$name')")->fetch_row()[0] ?? null;

    return (string) $free === '1' ? null : rivetUpdateBusyMessage(rivetUpdateReadStart(rivetUpdateSinceFile($appDir)));
}

/**
 * '' when this run may go ahead: it then holds the lock until its database connection closes. Otherwise the message to show.
 * $partOfRootRun: this is a step of deploy/update.sh, which holds the root lock itself.
 */
function rivetUpdateLockTake(mysqli $mysqli, string $appDir, bool $partOfRootRun = false, ?string $runDir = null): string
{
    if (!$partOfRootRun && ($root = rivetUpdateRootStarted(rivetUpdateRootNote($appDir, $runDir))) !== null) {
        return rivetUpdateBusyMessage($root);
    }
    $name = rivetUpdateLockName($mysqli);
    if ((string) (mysqli_query($mysqli, "SELECT GET_LOCK('$name', 0)")->fetch_row()[0] ?? '') !== '1') {
        return rivetUpdateBusyMessage(rivetUpdateReadStart(rivetUpdateSinceFile($appDir)));
    }
    rivetUpdateRememberStart(rivetUpdateSinceFile($appDir));

    return '';
}
