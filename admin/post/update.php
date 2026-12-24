<?php

defined('FROM_POST_HANDLER') || die("Direct file access is not allowed");

if (isset($_GET['update']) || isset($_GET['update_db'])) {
    // Backup helpers (build_backup, backup_upload_to_s3, $BACKUP_DIR) live in the backup handler, which admin/post.php
    // only loads for the Backup page.
    require_once __DIR__ . '/backup.php';
}

// Full backup (database + uploads, same as Admin > Backup > Save to Server) taken before an update runs.
// Skipped only when the Update page's "Back up first" switch was turned off (no_backup=1). Returns an error
// message when the backup failed - the caller must then abort - or null when it is safe to go on.
// $reuseRecent: a backup made in the last 10 minutes counts (the DB update that follows an app update).
function update_pre_backup(bool $reuseRecent = false): ?string {
    global $mysqli, $BACKUP_DIR, $session_name;

    if (isset($_GET['no_backup'])) {
        return null;
    }

    if (!is_dir($BACKUP_DIR) && !@mkdir($BACKUP_DIR, 0750, true) && !is_dir($BACKUP_DIR)) {
        return 'Backup folder could not be created, so the update was not run. Check file permissions on the backups folder, or turn off "Back up first" to skip the backup.';
    }
    if (!is_writable($BACKUP_DIR)) {
        return 'Backup folder is not writable by the web server, so the update was not run. Fix the permissions on the backups folder, or turn off "Back up first" to skip the backup.';
    }

    if ($reuseRecent) {
        foreach (glob($BACKUP_DIR . '/*.zip') ?: [] as $existing) {
            if (filemtime($existing) > time() - 600) {
                return null;
            }
        }
    }

    try {
        $result = build_backup($mysqli, 'manual', $BACKUP_DIR);
        logAction('System', 'Backup Save', "$session_name saved backup {$result['name']} to server before an update");
        backup_upload_to_s3($result['path'], $result['name']);
    } catch (\BackupPassphraseRequired $e) {
        logApp('Backup', 'error', 'Pre-update backup failed: ' . $e->getMessage());
        require_once __DIR__ . '/../../includes/backup_warning.php';
        return backupPassphraseNeededHtml();
    } catch (\Throwable $e) {
        logApp('Backup', 'error', 'Pre-update backup failed: ' . $e->getMessage());
        return 'The backup failed (' . htmlspecialchars(strtok($e->getMessage(), "\n"), ENT_QUOTES) . '), so the update was not run. Fix the problem (if the disk is full, free some space), or take a backup somewhere else first and then turn off "Back up first".';
    }

    return null;
}

// Choose the release channel (Production or Beta). Refuses a channel this server cannot move to without going backwards.
if (isset($_POST['save_release_channel'])) {

    validateCSRFToken($_POST['csrf_token'] ?? '');

    validateAdminRole(); // Old function

    require_once __DIR__ . '/../../includes/release_channel.php';
    $new_channel = (string) ($_POST['release_channel'] ?? '');
    if (!isset(releaseChannels()[$new_channel])) {
        flash_alert('Choose Production or Beta.', 'error');
        redirect();
    }
    $old_channel = releaseChannelConfigured($mysqli, dirname(__DIR__, 2));
    if ($new_channel !== $old_channel) {
        if (($fetch_problem = releaseFetch(dirname(__DIR__, 2))) !== null) {
            flash_alert(htmlspecialchars($fetch_problem, ENT_QUOTES | ENT_SUBSTITUTE), 'error');
            redirect();
        }
        $status = releaseChannelStatus(dirname(__DIR__, 2), $new_channel);
        if (!$status['ref_exists'] || !$status['can_switch']) {
            flash_alert(htmlspecialchars($status['reason'], ENT_QUOTES), 'error');
            redirect();
        }
    }
    // The setting is added by a database update; until it has run, say so instead of failing.
    $channel_column = mysqli_query($mysqli, "SHOW COLUMNS FROM settings LIKE 'config_release_channel'");
    if (!$channel_column || mysqli_num_rows($channel_column) === 0) {
        flash_alert('Run <strong>Update Database</strong> first: the release channel setting is added by that update.', 'error');
        redirect();
    }
    mysqli_query($mysqli, "UPDATE settings SET config_release_channel = '" . mysqli_real_escape_string($mysqli, $new_channel) . "' WHERE company_id = 1");
    logAction('App', 'Update', "$session_name set the release channel to $new_channel (was $old_channel)");
    flash_alert('Release channel set to <strong>' . htmlspecialchars(releaseChannels()[$new_channel]['label'], ENT_QUOTES) . '</strong>.' . ($new_channel !== $old_channel ? ' Run <strong>Update App</strong> to move this server onto it.' : ''));
    redirect();

}

if (isset($_GET['update'])) {

    validateCSRFToken($_GET['csrf_token'] ?? '');

    // A slow server can outlast the web server's wait (300 seconds): finish the work anyway, never stop half way.
    ignore_user_abort(true);
    set_time_limit(0);

    validateAdminRole(); // Old function

    // rivet-core#39: the web server user must not run git against a checkout somebody else owns. When deploy/install-web-update.sh has been run, the
    // update goes through the root-owned helper (backup, git as the file owner, composer, migrations, PHP-FPM reload) and failures are reported.
    // Without the helper, a checkout the web user itself owns still updates in the page as before; any other layout is refused with the fix instead of
    // failing halfway and leaving a mixed-ownership tree.
    // One update at a time. With the helper only look: it and its update_cli.php steps take the locks themselves.
    require_once __DIR__ . '/../../includes/update_lock.php';
    require_once __DIR__ . '/../../includes/db_privileges.php';
    if (($engine_problem = dbEngineProblem($mysqli)) !== '') {
        flash_alert(htmlspecialchars($engine_problem, ENT_QUOTES), 'error');
        redirect();
    }

    require_once __DIR__ . '/../../includes/update_helper.php';
    $update_mode = updateHelperMode(dirname(__DIR__, 2));
    $busy = $update_mode === 'helper'
        ? (string) rivetUpdateBusy($mysqli, dirname(__DIR__, 2))
        : rivetUpdateLockTake($mysqli, dirname(__DIR__, 2));
    if ($busy !== '') {
        flash_alert($busy, 'error');
        redirect();
    }
    if ($update_mode === 'helper') {
        if (isset($_GET['force_update'])) {
            flash_alert('FORCE update discards local changes, so it is not offered through the page when the update helper is installed. Run update.sh from /usr/local/lib/rivetmsp-deploy on the server as root, or git reset --hard there as the file owner.', 'error');
            redirect();
        }
        require_once __DIR__ . '/../../includes/release_channel.php';
        $helper_branch = releaseChannelBranch(releaseChannelConfigured($mysqli, dirname(__DIR__, 2)));
        $helper = updateHelperRun($helper_branch);
        logAction('App', 'Update', "$session_name ran the update helper: " . ($helper['ok'] ? 'success' : 'FAILED (exit ' . $helper['code'] . ')'));
        if (!$helper['ok']) {
            flash_alert('The update failed (exit ' . (int) $helper['code'] . '). <pre class="small mb-0 mt-2">' . htmlspecialchars($helper['tail'], ENT_QUOTES) . '</pre> The full output is in /var/log/itflow-update.log.', 'error');
            redirect();
        }
        flash_alert('Update successful. Run <strong>Update Database</strong> only if the page says the database is behind (the helper already ran the migrations).');
        redirect();
    }
    if ($update_mode === 'unsupported') {
        flash_alert('The update did not run: the app files are not owned by the web server user, so the page cannot update them safely. See <strong>Who owns the application folder</strong> in docs/UPDATING.md for what to do. Do not run files from the app folder as root.', 'error');
        redirect();
    }

    // Stop with a plain explanation (not a half-run git command) when the server cannot update itself; the Checks panel has the details.
    require_once __DIR__ . '/../../includes/update_checks.php';
    foreach (updateChecks(dirname(__DIR__, 2)) as $update_check) {
        if ($update_check['status'] === 'fail' && in_array($update_check['id'], ['exec', 'git', 'repo', 'gitwrite', 'treewrite', 'slow'], true)) {
            flash_alert('The update did not run: ' . htmlspecialchars($update_check['detail'] . ' ' . $update_check['fix'], ENT_QUOTES), 'error');
            redirect();
        }
    }

    // Throttle: this exec()s git fetch/pull and (via update_pre_backup()) a full DB dump + zip - repeated clicks (or a stolen admin
    // session replaying the request) could tie up the web server / disk I/O. Same abuse-guard throttle as Admin > Backup's manual builds.
    require_once __DIR__ . '/../../includes/redis_guards.php';
    $update_throttle = rivetRateLimit('app_update:' . $session_user_id, 3, 60);
    if (!$update_throttle['allowed']) {
        header("HTTP/1.1 429 Too Many Requests");
        header("Retry-After: " . max(1, (int) $update_throttle['retry_after']));
        flash_alert('Update was just run. Please wait a minute and try again.', 'error');
        redirect();
    }

    if (($backup_error = update_pre_backup()) !== null) {
        flash_alert($backup_error, 'error');
        redirect();
    }

    require_once __DIR__ . '/../../includes/db_privileges.php';
    if (($db_problem = dbPrivilegeProblem($mysqli)) !== '') {
        flash_alert('<pre class="small mb-0" style="white-space:pre-wrap">' . htmlspecialchars($db_problem, ENT_QUOTES) . '</pre>', 'error');
        redirect();
    }

    // Follow the release channel: move onto its branch first (forward only; refused if it would install older code), check the
    // update is a fast-forward BEFORE touching any file, then pull (or reset --hard for the Advanced force update).
    require_once __DIR__ . '/../../includes/release_channel.php';
    $release_channel = releaseChannelConfigured($mysqli, dirname(__DIR__, 2));
    $update = releaseApplyUpdate(dirname(__DIR__, 2), $release_channel, isset($_GET['force_update']));
    if (!empty($update['php_blocked'])) {
        logApp('Update', 'error', 'Update stopped: the server\'s PHP is too old for the new release');
        flash_alert('<pre class="small mb-0" style="white-space:pre-wrap">' . htmlspecialchars($update['message'], ENT_QUOTES) . '</pre>', 'error');
        redirect();
    }
    if (!$update['ok']) {
        logApp('Update', 'error', 'Update failed: ' . substr($update['message'], 0, 500));
        if (!empty($update['locked'])) {
            flash_alert('The update did not run. ' . htmlspecialchars($update['message'], ENT_QUOTES), 'error');
            redirect();
        }
        flash_alert('The update did not run: ' . htmlspecialchars(substr($update['message'], 0, 400), ENT_QUOTES | ENT_SUBSTITUTE)
            . ' If local files were changed by hand, use Advanced: force update. If it says permission denied, the web server user cannot write to the install folder.', 'error');
        redirect();
    }

    // Telemetry was removed: this used to POST the company name, website, location and usage counts to a third-party
    // server on every update (and, because of a stray "=" in its condition, regardless of the Telemetry setting).
    // RivetMSP sends nothing anywhere.

    logAction("App", "Update", "$session_name ran updates");

    $restored = $update['restored'] ?? [];
    if ($restored !== []) {
        logApp('Update', 'info', 'Restored to the released copy before updating: ' . substr(implode(', ', $restored), 0, 900));
        flash_alert('Update successful. ' . count($restored) . ' changed file(s) under vendor/ were put back to the released copy first: '
            . htmlspecialchars(implode(', ', array_slice($restored, 0, 5)), ENT_QUOTES | ENT_SUBSTITUTE) . (count($restored) > 5 ? ' and more (see the application log).' : '.'));
        sleep(1);
        redirect();
    }

    flash_alert("Update successful");

    sleep(1);

    redirect();

}

if (isset($_GET['update_db'])) {

    validateCSRFToken($_GET['csrf_token'] ?? '');

    // A slow server can outlast the web server's wait (300 seconds): finish the work anyway, never stop half way.
    ignore_user_abort(true);
    set_time_limit(0);

    //validateAdminRole(); // Old function

    require_once __DIR__ . '/../../includes/db_privileges.php';
    if (($db_problem = updatePreflight($mysqli, dirname(__DIR__, 2), false)) !== '') {
        flash_alert('<pre class="small mb-0" style="white-space:pre-wrap">' . htmlspecialchars($db_problem, ENT_QUOTES) . '</pre>', 'error');
        redirect();
    }

    // One update at a time: a second click, Update App or a run on the server must not go side by side with these steps.
    require_once __DIR__ . '/../../includes/update_lock.php';
    if (($busy = rivetUpdateLockTake($mysqli, dirname(__DIR__, 2))) !== '') {
        flash_alert($busy, 'error');
        redirect();
    }

    if (($backup_error = update_pre_backup(true)) !== null) {
        flash_alert($backup_error, 'error');
        redirect();
    }

    // Get the current version
    require_once ('../includes/database_version.php');

    // Perform upgrades, if required
    try {
        require_once ('database_updates.php');
    } catch (\DbUpdateRefusedException $e) {
        // A migration step refused to run because data needs an admin decision first (nothing of that step was applied): show why.
        flash_alert($e->getMessage(), 'error');
        redirect();
    } catch (\RivetCore\Migration\MigrationInProgressException $e) {
        // Another process holds the RivetCore migration lock for this schema: not a failure, just try again shortly.
        flash_alert('Another database update is running (RivetCore migration lock). Wait for it to finish and try again.', 'error');
        redirect();
    } catch (\Throwable $e) {
        // Safe to run again: a step that throws has not advanced the version, and Core records only what finished.
        logAction("Database", "Update", "$session_name: the database update stopped");
        error_log('Database update stopped: ' . $e->getMessage());
        flash_alert('The database update stopped: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES) . ' Fix the cause and run it again.', 'error');
        redirect();
    }

    // Nothing to apply usually means the app itself was not updated: do not call that a successful update.
    if (version_compare((string) CURRENT_DATABASE_VERSION, (string) LATEST_DATABASE_VERSION, '>=')) {
        require_once __DIR__ . '/../../includes/app_version.php';
        flash_alert('The database already matches the installed version ' . htmlspecialchars(APP_VERSION, ENT_QUOTES) . '. No database step was needed.', 'info');
        redirect();
    }

    logAction("Database", "Update", "$session_name updated the database structure");

    flash_alert("Database structure update successful");

    sleep(1);

    redirect();

}
