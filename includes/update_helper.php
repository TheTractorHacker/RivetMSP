<?php

declare(strict_types=1);

/*
 * Administration > Update > Update App, the safe path (rivet-core#39). The page never runs git as the web user against files another user owns:
 *   'helper'      deploy/install-web-update.sh was run; the page runs the root-owned helper through its one sudo rule
 *   'legacy'      no helper, but the web user owns the checkout, so the old in-page git update cannot leave a mixed-ownership tree
 *   'unsupported' no helper and the files belong to someone else: refuse and say how to set the helper up
 * The server-side check is the control; this file only chooses which path to take.
 */

require_once __DIR__ . '/update_checks.php';

const UPDATE_HELPER_PATH = '/usr/local/lib/rivetmsp-deploy/web-update.sh';

function updateHelperInstalled(): bool
{
    return is_file(UPDATE_HELPER_PATH) && is_file('/etc/rivetmsp/web-update.conf');
}

function updateHelperMode(string $dir): string
{
    if (updateHelperInstalled()) {
        return 'helper';
    }
    $cli = rtrim($dir, '/') . '/scripts/update_cli.php';
    $owner = is_file($cli) ? fileowner($cli) : false;
    $me = function_exists('posix_geteuid') ? posix_geteuid() : null;
    if ($owner !== false && $me !== null && $owner === $me) {
        return 'legacy';
    }
    // The usual shared setup (the checkout belongs to the person who administers the server, the web user is in its group, core.sharedRepository=group, g+w and
    // setgid folders) is a supported layout: the Checks panel already proves the web user can really write .git and the files a release replaces. Only when those
    // checks fail is the page refused (and pointed at the helper); it never starts an update that would stop half way.
    foreach (updateChecks(rtrim($dir, '/')) as $check) {
        if ($check['status'] === 'fail' && in_array($check['id'], ['exec', 'git', 'repo', 'gitwrite', 'treewrite'], true)) {
            return 'unsupported';
        }
    }

    return 'legacy';
}

/**
 * HTML warning while the root-owned copy of deploy/ made by deploy/install-web-update.sh differs from the app's own (updating the app does not
 * refresh it, so the restore tool in it stays old), '' otherwise. A copy this user cannot read is reported as one to check. The release
 * notes say how to refresh the copy.
 */
function updateHelperNotice(string $dir, string $copy = '/usr/local/lib/rivetmsp-deploy', string $conf = '/etc/rivetmsp/web-update.conf'): string
{
    if (!is_file($conf)) {
        return '';
    }
    $text = 'The restore tool on this server could not be compared with the app. See the 26.10.54 release notes.';
    if (is_readable("$copy/lib/common.sh")) {
        $old = array_filter(glob("$dir/deploy/{*.sh,lib/*.sh,lib/*.php}", GLOB_BRACE) ?: [],
            static fn (string $f): bool => @md5_file($copy . substr($f, strlen("$dir/deploy"))) !== md5_file($f));
        if (!$old) {
            return '';
        }
        $text = 'The restore tool on this server is older than the app. See the 26.10.54 release notes.';
    }

    return '<div class="alert alert-warning">' . $text . '</div>';
}

/**
 * Run the helper through sudo (no password prompt: -n). $branch is passed as the helper's own validated option.
 *
 * @return array{ok:bool,code:int,tail:string}
 */
function updateHelperRun(string $branch): array
{
    $cmd = 'sudo -n ' . escapeshellarg(UPDATE_HELPER_PATH)
        . (preg_match('/^[A-Za-z0-9][A-Za-z0-9._\/-]{0,60}$/', $branch) === 1 && !str_contains($branch, '..') ? ' ' . escapeshellarg('--branch=' . $branch) : '')
        . ' 2>&1';
    $out = [];
    $code = 1;
    @set_time_limit(900);
    exec($cmd, $out, $code);
    $text = trim(implode("\n", array_slice($out, -30)));
    // never echo anything that looks like a secret back to the page
    $text = (string) preg_replace('/(pass(word|phrase)?|token|secret|key)\s*[=:]\s*\S+/i', '$1=[hidden]', $text);

    return ['ok' => $code === 0, 'code' => $code, 'tail' => substr($text, -3000)];
}
