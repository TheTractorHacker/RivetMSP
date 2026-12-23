<?php

/*
 * Release channel: which line of releases this server follows.
 *
 *   production  the tested, stable line.
 *   beta        early access: newer, changes more often, may carry unfinished work.
 *
 * Each channel is a branch of the project's git repository. The channel is a setting (Administration > Update), the update check and
 * the Update App button follow it, and a server only ever moves FORWARD along a branch: switching to a channel whose latest release is
 * older than the code already running is refused, because the database may already be newer than that code can read.
 */

// RivetMSP's updater fetches the "fork" git remote and its production branch is master.
if (!defined('RELEASE_REMOTE')) {
    define('RELEASE_REMOTE', 'fork');
}
if (!defined('RELEASE_BRANCH_PRODUCTION')) {
    define('RELEASE_BRANCH_PRODUCTION', 'master');
}
if (!defined('RELEASE_BRANCH_BETA')) {
    define('RELEASE_BRANCH_BETA', 'beta');
}

/** @return array<string, array{label:string, branch:string, summary:string}> */
function releaseChannels(): array
{
    return [
        'production' => ['label' => 'Production', 'branch' => RELEASE_BRANCH_PRODUCTION, 'summary' => 'Tested, stable releases. Recommended for a live system.'],
        'beta' => ['label' => 'Beta', 'branch' => RELEASE_BRANCH_BETA, 'summary' => 'Early access: new features first, changes more often, may include unfinished work. Use on a test or staging server.'],
    ];
}

function releaseChannelNormalize(?string $channel): string
{
    return isset(releaseChannels()[(string) $channel]) ? (string) $channel : 'production';
}

function releaseChannelBranch(string $channel): string
{
    return releaseChannels()[releaseChannelNormalize($channel)]['branch'];
}

/** The channel a checked-out branch belongs to (anything that is not the beta branch counts as production). */
function releaseChannelFromBranch(string $branch): string
{
    return $branch === RELEASE_BRANCH_BETA ? 'beta' : 'production';
}

/**
 * The shell command line for `git -C $dir <args>`. Every argument is passed separately and escaped here, so callers never build
 * shell fragments themselves (a raw string of arguments was one forgotten escapeshellarg() away from command injection).
 *
 * @param list<string> $args
 */
function releaseGitCommand(string $dir, array $args): string
{
    return 'git -C ' . escapeshellarg($dir) . ($args ? ' ' . implode(' ', array_map(static fn($a) => escapeshellarg((string) $a), $args)) : '');
}

/**
 * Run a git command in $dir.
 *
 * @param list<string> $args one element per argument, e.g. ['rev-parse', '--verify', '--quiet', $ref]
 * @return array{0:int,1:list<string>} exit code and output lines
 */
function releaseGit(string $dir, array $args): array
{
    $out = [];
    $code = 1;
    exec(releaseGitCommand($dir, $args) . ' 2>&1', $out, $code);

    return [$code, $out];
}

/**
 * Git's own reason from the output of a failed command. A pull prints its fetch progress first, so the first lines of the output say
 * nothing about why it stopped: take the lines from the first "fatal:" or "error:" on, or else the last lines.
 *
 * @param list<string> $out
 */
function releaseGitProblem(array $out): string
{
    $lines = array_values(array_filter(array_map('trim', $out), static fn($l) => $l !== ''));
    foreach ($lines as $i => $line) {
        if (str_starts_with($line, 'fatal:') || str_starts_with($line, 'error:')) {
            return implode(' ', array_slice($lines, $i, 4));
        }
    }

    return implode(' ', array_slice($lines, -3));
}

/** Whether any git program is running on this server (any user, any repository). */
function releaseGitProcessRunning(): bool
{
    foreach (glob('/proc/[0-9]*/comm') ?: [] as $comm) {
        $name = trim((string) @file_get_contents($comm));
        if ($name === 'git' || str_starts_with($name, 'git-')) {
            return true;
        }
    }

    return false;
}

/**
 * A lock file that stops git from changing the checkout, or null. It is "stale" (left behind by a git command that was cut off,
 * and safe to remove) only when it is empty, older than 10 minutes and no git program is running. Nothing here removes it.
 *
 * @return array{stale:bool, path:string, message:string}|null
 */
function releaseGitLockProblem(string $dir, ?callable $gitRunning = null): ?array
{
    [$code, $out] = releaseGit($dir, ['rev-parse', '--git-path', 'index.lock']);
    $path = $code === 0 ? trim((string) ($out[0] ?? '')) : '';
    if ($path === '') {
        return null;
    }
    if ($path[0] !== '/') {
        $path = rtrim($dir, '/') . '/' . $path;
    }
    clearstatcache(true, $path);
    $stat = @stat($path);
    if ($stat === false) {
        return null;
    }
    $old = time() - $stat['mtime'] >= 600;
    $stale = $old && $stat['size'] === 0 && !($gitRunning ?? 'releaseGitProcessRunning')();
    $since = date('Y-m-d H:i', $stat['mtime']);
    if ($stale) {
        $owner = function_exists('posix_getpwuid') ? (posix_getpwuid((int) fileowner(dirname($path)))['name'] ?? 'www-data') : 'www-data';
        $command = 'sudo -u ' . $owner . ' rm ' . (preg_match('#^[A-Za-z0-9_./-]+$#', $path) ? $path : escapeshellarg($path));
        $message = "Git is locked: an earlier git command on this server was cut off and left an empty lock file ($path, from $since). "
            . "No git program is running now. On the server, run: $command - then press Update App again.";
    } elseif ($old && $stat['size'] > 0) {
        $message = "Git is locked by $path (from $since). The file is not empty, so look at it on the server before removing it.";
    } else {
        $message = "Git is locked right now ($path, from $since): an update or another git command may still be running. "
            . 'Wait ten minutes, then try again.';
    }

    return ['stale' => $stale, 'path' => $path, 'message' => $message];
}

/**
 * Composer rewrites vendor/composer/* (it records the checkout's git HEAD), so on a server the tracked copies are always
 * "modified" and git then refuses to switch branches or pull. They are generated files: put them back before any
 * branch switch or pull (the deploy script does the same). Nothing else is touched.
 */
function releaseResetGeneratedFiles(string $dir): void
{
    releaseGit($dir, ['checkout', '--', ':/vendor/composer']);
}

function releaseCurrentBranch(string $dir): string
{
    [$code, $out] = releaseGit($dir, ['rev-parse', '--abbrev-ref', 'HEAD']);

    return $code === 0 ? trim((string) ($out[0] ?? '')) : '';
}

/** The configured channel, or (when none is stored yet) the one the checked-out branch belongs to. */
function releaseChannelConfigured($mysqli, string $dir): string
{
    $stored = null;
    if ($mysqli instanceof \mysqli) {
        // Before the database update that adds the column has run (the code is deployed first), the query fails; with PHP 8.1+ that
        // is an exception, not a false return, so it must be caught or the Update page - the page that runs the update - goes blank.
        try {
            $res = mysqli_query($mysqli, "SELECT config_release_channel FROM settings WHERE company_id = 1 LIMIT 1");
            $row = $res ? mysqli_fetch_assoc($res) : null;
            $stored = $row['config_release_channel'] ?? null;
        } catch (\Throwable $e) {
            $stored = null;
        }
    }

    return $stored !== null && $stored !== '' ? releaseChannelNormalize($stored) : releaseChannelFromBranch(releaseCurrentBranch($dir));
}

/**
 * Where this checkout stands against a channel, from refs already fetched (it does not fetch).
 *
 * @return array{channel:string, branch:string, current_branch:string, ref:string, ref_exists:bool, same_branch:bool, behind:int, ahead:int, can_switch:bool, reason:string}
 */
function releaseChannelStatus(string $dir, string $channel): array
{
    $channel = releaseChannelNormalize($channel);
    $branch = releaseChannelBranch($channel);
    $ref = RELEASE_REMOTE . '/' . $branch;
    $current = releaseCurrentBranch($dir);
    $st = ['channel' => $channel, 'branch' => $branch, 'current_branch' => $current, 'ref' => $ref, 'ref_exists' => false,
        'same_branch' => $current === $branch, 'behind' => 0, 'ahead' => 0, 'can_switch' => false, 'reason' => ''];

    [$code] = releaseGit($dir, ['rev-parse', '--verify', '--quiet', $ref . '^{commit}']);
    if ($code !== 0) {
        $st['reason'] = "The $ref branch is not available yet (the server could not reach the repository, or the channel has no releases).";

        return $st;
    }
    $st['ref_exists'] = true;
    [$code, $out] = releaseGit($dir, ['rev-list', '--left-right', '--count', 'HEAD...' . $ref]);
    if ($code === 0 && preg_match('/^(\d+)\s+(\d+)/', (string) ($out[0] ?? ''), $m)) {
        $st['ahead'] = (int) $m[1];   // commits here that the channel does not have
        $st['behind'] = (int) $m[2];  // commits the channel has that this server does not
    }
    if ($st['same_branch'] || $st['ahead'] === 0) {
        $st['can_switch'] = true;
    } else {
        $st['reason'] = "This server is running {$st['ahead']} change(s) that the " . releaseChannels()[$channel]['label'] . ' channel does not have yet. Switching now would install older code on a newer database, so it is blocked until that channel catches up.';
    }

    return $st;
}

/**
 * Put the checkout on the channel's branch (it never discards work: a checkout that would overwrite local changes is refused by git).
 * The caller then updates the code (git pull) as usual.
 *
 * @return array{ok:bool, switched:bool, message:string}
 */
function releaseChannelEnsureBranch(string $dir, string $channel): array
{
    $st = releaseChannelStatus($dir, $channel);
    if ($st['same_branch']) {
        return ['ok' => true, 'switched' => false, 'message' => ''];
    }
    if (!$st['ref_exists'] || !$st['can_switch']) {
        return ['ok' => false, 'switched' => false, 'message' => $st['reason']];
    }
    releaseResetGeneratedFiles($dir);
    [$exists] = releaseGit($dir, ['rev-parse', '--verify', '--quiet', 'refs/heads/' . $st['branch']]);
    [$code, $out] = $exists === 0
        ? releaseGit($dir, ['checkout', $st['branch']])
        : releaseGit($dir, ['checkout', '-b', $st['branch'], '--track', $st['ref']]);
    if ($code !== 0) {
        return ['ok' => false, 'switched' => false, 'message' => 'Could not switch to the ' . $st['branch'] . ' branch: ' . releaseGitProblem($out)];
    }
    // An existing local branch can be behind the channel: bring it level straight away so the server is never left on older code.
    if ($exists === 0) {
        [$code, $out] = releaseGit($dir, ['merge', '--ff-only', $st['ref']]);
        if ($code !== 0) {
            releaseGit($dir, ['checkout', $st['current_branch']]);

            return ['ok' => false, 'switched' => false, 'message' => 'The local ' . $st['branch'] . ' branch could not be brought up to date, so nothing was changed: ' . releaseGitProblem($out)];
        }
    }

    return ['ok' => true, 'switched' => true, 'message' => 'Switched to the ' . $st['branch'] . ' branch.'];
}

/**
 * Update the code from the release channel. Order matters:
 *
 *   1. fetch, move onto the channel's branch (forward only)
 *   2. unless $force: fast-forward check; a diverged checkout is refused BEFORE anything is touched
 *   3. only then restore the generated vendor files and `git pull --ff-only` (or reset --hard when $force)
 *
 * (vendor/ is tracked in RivetMSP, so unlike RivetIT there is no composer step: the pull brings the packages.)
 *
 * @return array{ok:bool, switched:bool, message:string, git_message:string, locked?:bool}
 */
function releaseApplyUpdate(string $dir, string $channel, bool $force): array
{
    $res = ['ok' => false, 'switched' => false, 'message' => '', 'git_message' => ''];
    $branch = releaseChannelBranch($channel);
    $ref = RELEASE_REMOTE . '/' . $branch;
    // A leftover lock stops every git command that changes files. A git command that is just finishing gets a few seconds.
    for ($i = 0; ($lock = releaseGitLockProblem($dir)) !== null && !$lock['stale'] && $i < 5; $i++) {
        sleep(1);
    }
    if ($lock !== null) {
        $res['message'] = $lock['message'];
        $res['locked'] = true;
        return $res;
    }
    releaseGit($dir, ['fetch', RELEASE_REMOTE]);

    // Before the branch switch or pull: the release must run on this server's PHP (vendor/ is tracked, so a pull takes effect at once).
    require_once __DIR__ . '/php_requirement.php';
    $php = phpRequirementCheck($dir, $ref);
    if (!$php['ok']) {
        $res['message'] = $php['message'];
        $res['php_blocked'] = true;
        return $res;
    }

    $ensure = releaseChannelEnsureBranch($dir, $channel);
    if (!$ensure['ok']) {
        $res['message'] = $ensure['message'];
        return $res;
    }
    $res['switched'] = $ensure['switched'];

    $st = releaseChannelStatus($dir, $channel);
    if (!$st['ref_exists']) {
        $res['message'] = $st['reason'];
        return $res;
    }
    if (!$force && $st['ahead'] > 0 && $st['behind'] > 0) {
        // Diverged: not a fast-forward, pulling would need a merge. Refuse without touching any file.
        $res['message'] = "This server has {$st['ahead']} commit(s) that $ref does not have and $ref has {$st['behind']} that it does not, so the update cannot fast-forward. Nothing was changed. Merge or push those commits first, or use Advanced: force update to discard them.";
        return $res;
    }

    releaseResetGeneratedFiles($dir);
    if ($force) {
        [$code, $out] = releaseGit($dir, ['reset', '--hard', $ref]);
    } else {
        [$code, $out] = releaseGit($dir, ['pull', '--ff-only', RELEASE_REMOTE, $branch]);
    }
    $res['git_message'] = trim(implode("\n", $out));
    if ($code !== 0) {
        $lock = releaseGitLockProblem($dir);
        $res['locked'] = $lock !== null;
        $res['message'] = $lock !== null ? $lock['message'] : releaseGitProblem($out);
        return $res;
    }
    $res['ok'] = true;
    return $res;
}

