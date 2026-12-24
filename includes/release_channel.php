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

// How long the update waits for git. A check only reads the local repository; a fetch may be large on a small server, and has to
// answer before the web server gives up on the page (300 seconds).
if (!defined('UPDATE_CHECK_GIT_SECONDS')) {
    define('UPDATE_CHECK_GIT_SECONDS', 30);
}
if (!defined('UPDATE_FETCH_SECONDS')) {
    define('UPDATE_FETCH_SECONDS', 270);
}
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

/** What the page says when git did not answer in time. */
function releaseTooSlow(string $what, int $seconds): string
{
    return "The server was too slow: git did not $what within $seconds seconds. Nothing was changed. Try again.";
}

/**
 * Fetch the release remote under a time limit. Null when it worked, else what to tell the user; nothing in the checkout has
 * changed either way.
 */
function releaseFetch(string $dir): ?string
{
    $out = [];
    $code = 1;
    exec('timeout ' . UPDATE_FETCH_SECONDS . ' ' . releaseGitCommand($dir, ['fetch', RELEASE_REMOTE]) . ' 2>&1', $out, $code);
    if ($code === 0) {
        return null;
    }

    return $code === 124 ? releaseTooSlow('finish fetching', UPDATE_FETCH_SECONDS) : releaseGitProblem($out);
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
    if (@file_get_contents('/proc/1/comm') === false) {
        return true;   // other users' processes are hidden here (hidepid), so "none running" cannot be known
    }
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
 * Composer rewrites tracked files under vendor/ during an install or a maintenance run (vendor/composer/*, on some versions
 * vendor/autoload.php too), and git then refuses to switch branches or pull. They are generated from the release, so every
 * tracked file under vendor/ and plugins/vendor/ that differs from the commit is put back before the code changes.
 * The guard files under uploads/ and backups/ come back too, but only when empty or missing (releaseRestoreGuardFiles()).
 * Nothing else is touched.
 *
 * @return list<string> the files that were restored
 */
function releaseResetGeneratedFiles(string $dir): array
{
    $restored = [];
    foreach (['vendor', 'plugins/vendor'] as $folder) {
        [$code, $out] = releaseGit($dir, ['-c', 'core.quotePath=false', 'diff', '--name-only', 'HEAD', '--', ':/' . $folder]);
        $files = $code === 0 ? array_values(array_filter(array_map('trim', $out), static fn($f) => str_starts_with($f, $folder . '/'))) : [];
        if ($files === []) {
            continue;
        }
        [$code] = releaseGit($dir, ['checkout', 'HEAD', '--', ':/' . $folder]);
        if ($code === 0) {
            $restored = array_merge($restored, $files);
        }
    }

    return array_merge($restored, releaseRestoreGuardFiles($dir));
}

/**
 * The release ships an index.php or .htaccess in uploads/ and backups/ to close those folders. An install could leave some empty or
 * missing, and git then refuses a release that changes them. Each tracked one that is empty or missing is put back from the commit;
 * one with any other content stays as it is. The web server writes to these folders, so a link (the file itself, or a folder on the
 * way to it) is never followed or replaced, and git does the writing. The same job as restore_guard_files() in deploy/lib/common.sh.
 *
 * @return list<string> the files that were restored
 */
function releaseRestoreGuardFiles(string $dir): array
{
    [$code, $out] = releaseGit($dir, ['-c', 'core.quotePath=false', 'ls-tree', '-r', '-l', 'HEAD', '--', 'uploads', 'backups']);
    $restored = [];
    foreach ($code === 0 ? $out : [] as $line) {
        // mode 100xxx: a plain file in the release (never a link or a submodule)
        if (preg_match('#^100\d{3} blob [0-9a-f]+ +(\d+)\t((?:uploads|backups)/(?:.*/)?(?:index\.php|\.htaccess))$#', $line, $m)
            && releaseGuardFileLost($dir, $m[2], (int) $m[1])
            && releaseGit($dir, ['--literal-pathspecs', 'checkout', 'HEAD', '--', $m[2]])[0] === 0) {
            $restored[] = $m[2];
        }
    }

    return $restored;
}

/** Whether the guard file at $path (inside $dir) is missing, or empty although the release's copy ($size bytes) is not. */
function releaseGuardFileLost(string $dir, string $path, int $size): bool
{
    clearstatcache();
    $folders = explode('/', $path);
    array_pop($folders);
    $at = $dir;
    foreach ($folders as $folder) {
        $at .= '/' . $folder;
        if (is_link($at) || (file_exists($at) && !is_dir($at))) {
            return false;
        }
    }
    $file = $dir . '/' . $path;
    if (is_link($file)) {
        return false;
    }

    return !file_exists($file) || ($size > 0 && is_file($file) && filesize($file) === 0);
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
 * @return array{ok:bool, switched:bool, message:string, restored?:list<string>}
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
    $restored = releaseResetGeneratedFiles($dir);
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

    return ['ok' => true, 'switched' => true, 'message' => 'Switched to the ' . $st['branch'] . ' branch.', 'restored' => $restored];
}

/**
 * Update the code from the release channel. Order matters:
 *
 *   1. fetch, move onto the channel's branch (forward only)
 *   2. unless $force: fast-forward check; a diverged checkout is refused BEFORE anything is touched
 *   3. only then restore the generated vendor files and `git merge --ff-only` (or reset --hard when $force)
 *
 * (vendor/ is tracked in RivetMSP, so unlike RivetIT there is no composer step: the pull brings the packages.)
 *
 * @return array{ok:bool, switched:bool, message:string, git_message:string, locked?:bool, restored?:list<string>}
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
    // Stop here when the fetch failed: a force update would otherwise reset to the old refs and report success.
    if (($problem = releaseFetch($dir)) !== null) {
        $res['message'] = $problem;
        return $res;
    }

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

    $res['restored'] = array_values(array_unique(array_merge($ensure['restored'] ?? [], releaseResetGeneratedFiles($dir))));
    if ($force) {
        [$code, $out] = releaseGit($dir, ['reset', '--hard', $ref]);
    } else {
        // Already fetched, so this is local. Deliberately no time limit: git killed half way would leave a mixed tree.
        [$code, $out] = releaseGit($dir, ['merge', '--ff-only', $ref]);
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

