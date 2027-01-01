#!/usr/bin/env php
<?php

// Change to the directory of this script so that all shell commands run here
chdir(__DIR__);

// Ensure script is run only from the CLI
if (php_sapi_name() !== 'cli') {
    die("This script can only be run from the command line.\n");
}

// Ensure the script is run by the owner of the file
$fileOwner = fileowner(__FILE__);
$currentUser = posix_geteuid(); // Get the current effective user ID

if ($currentUser !== $fileOwner) {
    $ownerInfo = posix_getpwuid($fileOwner);
    $ownerName = $ownerInfo['name'] ?? 'unknown';
    fwrite(STDERR, "Error: This script must be run by the file owner ($ownerName) to proceed.\nYou could try sudo -u $ownerName php update_cli.php\n");
    exit(1);
}

// MSP-DS-34 (review R12): this script runs git (fetch, pull, reset, checkout) as the checkout owner. Never run hooks or an fsmonitor command
// configured in the repository (the web user may be able to write .git); command-scope config wins over .git/config and is inherited by
// every git started below. deploy/update.sh sets the same variables from the root-owned side.
putenv('GIT_CONFIG_COUNT=2');
putenv('GIT_CONFIG_KEY_0=core.hooksPath');
putenv('GIT_CONFIG_VALUE_0=/dev/null');
putenv('GIT_CONFIG_KEY_1=core.fsmonitor');
putenv('GIT_CONFIG_VALUE_1=false');

require_once "../config.php";

// A function to print the help message so that we don't duplicate it
function printHelp() {
    echo "Usage: php update_cli.php [options]\n\n";
    echo "Options:\n";
    echo "  --help          Show this help message.\n";
    echo "  --update        Perform a git pull to update the application.\n";
    echo "  --force_update  Perform a git fetch and hard reset to the release channel branch.\n";
    echo "  --preflight[=ref]  Check PHP and database privileges for the next release, changing nothing (--update does this itself).\n";
    echo "  --update_db     Update the database structure to the latest version.\n";
    echo "  --ignore_lock   Skip the database update lock. Only when you know no update is running; its use is logged.\n";
    echo "  --rewrap_secrets  Encrypt stored secrets that are still plaintext (needs \$config_settings_enc_key in config.php; safe to repeat).\n";
    echo "\nIf no options are provided, a standard update (git pull) is performed.\n";
}

// Define allowed options (removed 'user')
$allowed_options = [
    'help',
    'update',
    'force_update',
    'lock_check',
    'ignore_lock',
    'update_db',
    'rewrap_secrets',
    'preflight'
];

// Parse command-line options
$options = getopt('', ['update', 'force_update', 'update_db', 'rewrap_secrets', 'preflight::', 'lock_check', 'ignore_lock', 'help']);

// Check for invalid options by comparing argv against allowed options
$argv_copy = $argv;
array_shift($argv_copy); // Remove script name

foreach ($argv_copy as $arg) {
    if (substr($arg, 0, 2) === '--') {
        // Extract the option name (everything after -- and before = if present)
        $eqPos = strpos($arg, '=');
        if ($eqPos !== false) {
            $optName = substr($arg, 2, $eqPos - 2);
        } else {
            $optName = substr($arg, 2);
        }

        // Check if option name is allowed
        if (!in_array($optName, $allowed_options)) {
            echo "Error: Unrecognized option: $arg\n\n";
            printHelp();
            exit(1);
        }
    }
}

// If "help" is requested, show instructions and exit
if (isset($options['help'])) {
    printHelp();
    exit;
}

// If no recognized options are passed, default to --update
if (count($options) === 0) {
    $options['update'] = true;
}

// A server still on the frozen ppa:ondrej/php is told so (on stderr). Nothing is switched.
require_once __DIR__ . '/../includes/php_repo.php';
fwrite(STDERR, phpRepoFrozenPpaNotice());

// One update at a time (includes/update_lock.php). The lock is held until this script ends.
if (isset($options['update']) || isset($options['force_update']) || isset($options['update_db']) || isset($options['lock_check'])) {
    require_once __DIR__ . '/../includes/update_lock.php';
    if (isset($options['ignore_lock'])) {
        fwrite(STDERR, "--ignore_lock: not checking the database update lock.\n");
        error_log('RivetMSP update_cli.php --ignore_lock: the database update lock was skipped');
        if (function_exists('syslog')) {
            syslog(LOG_WARNING, 'RivetMSP update_cli.php --ignore_lock: the database update lock was skipped');
        }
    }
    $busy = isset($options['ignore_lock']) ? '' : rivetUpdateLockTake($mysqli, dirname(__DIR__), getenv('RIVETMSP_UPDATE_RUN') === '1');
    if ($busy !== '') {
        fwrite(STDERR, $busy . "\n");
        exit(4);
    }
    if (isset($options['lock_check'])) {
        exit(0);
    }
}

// Before anything changes: can this database account and this PHP take the incoming release? Runs ahead of functions.php, which may
// already load vendor/ code that an old PHP cannot.
if (isset($options['preflight']) || isset($options['update']) || isset($options['force_update']) || isset($options['update_db'])) {
    require_once __DIR__ . '/../includes/db_privileges.php';
    // Before a pull the problem is just reported. Before database steps (the first update runs this file only from here on: the old
    // updater has already pulled) it also says how to go back. With a pull asked for in the same run, a database newer than the code is
    // not a reason to stop yet: the pull is what brings newer code. The database step below checks it again.
    $problem = isset($options['update_db']) && !isset($options['update']) && !isset($options['force_update']) ? updatePreflight($mysqli, dirname(__DIR__), false) : (dbEngineProblem($mysqli) ?: dbPrivilegeProblem($mysqli));
    if ($problem !== '') {
        fwrite(STDERR, $problem . "\n");
        exit(3);
    }
}
if (isset($options['preflight']) || isset($options['update']) || isset($options['force_update'])) {
    require_once __DIR__ . '/../includes/release_channel.php';
    require_once __DIR__ . '/../includes/php_requirement.php';
    $target = is_string($options['preflight'] ?? null) ? $options['preflight'] : '';
    if ($target === '') {
        if (($fetch_problem = releaseFetch(dirname(__DIR__))) !== null) {
            fwrite(STDERR, "Warning: could not fetch, checking the last fetched release. $fetch_problem\n");
        }
        $target = RELEASE_REMOTE . '/' . releaseChannelBranch(releaseChannelConfigured($mysqli ?? null, dirname(__DIR__)));
    }
    if (!preg_match('#^[A-Za-z0-9][A-Za-z0-9._/-]{0,100}$#', $target)) {
        fwrite(STDERR, "Not a valid git ref.\n");
        exit(1);
    }
    $php = phpRequirementCheck(dirname(__DIR__), $target);
    if ($php['warning'] !== '') {
        fwrite(STDERR, "Warning: " . $php['warning'] . "\n");
    }
    if (!$php['ok']) {
        fwrite(STDERR, $php['message'] . "\n");
        exit(3);
    }
}

require_once "../functions.php";

// If "update" or "force_update" is requested
if (isset($options['update']) || isset($options['force_update'])) {
    require_once __DIR__ . '/../includes/release_channel.php';
    // Files an install rewrote (vendor/) or emptied (guard files under uploads/ and backups/) stop a pull or switch. Put them back and say which.
    $restore_vendor = static function (): void {
        $restored = releaseResetGeneratedFiles(dirname(__DIR__));
        if ($restored !== []) {
            echo "Restored to the released copy before updating:\n  " . implode("\n  ", $restored) . "\n";
        }
    };
    if (isset($options['force_update'])) {
        // Perform a hard reset
        require_once __DIR__ . '/../includes/release_channel.php';
        $release_channel = releaseChannelConfigured($mysqli ?? null, dirname(__DIR__));
        $release_branch  = releaseChannelBranch($release_channel);
        if (($fetch_problem = releaseFetch(dirname(__DIR__))) !== null) {
            fwrite(STDERR, "Update stopped: $fetch_problem\n");
            exit(1);   // resetting to the old refs would report success and change nothing
        }
        $restore_vendor();
        exec("git reset --hard " . escapeshellarg(RELEASE_REMOTE . '/' . $release_branch) . " 2>&1", $output2, $return_var2);
        echo implode("\n", $output2) . "\n";
    } else {
        // Follow the release channel (Administration > Update): move onto its branch first (forward only), then pull from it.
        require_once __DIR__ . '/../includes/release_channel.php';
        $release_channel = releaseChannelConfigured($mysqli ?? null, dirname(__DIR__));
        $release_branch  = releaseChannelBranch($release_channel);
        if (($fetch_problem = releaseFetch(dirname(__DIR__))) !== null) {
            fwrite(STDERR, "Update stopped: $fetch_problem\n");
            exit(1);
        }
        $restore_vendor();   // before the branch switch too, which would otherwise restore them without naming them
        $ensure = releaseChannelEnsureBranch(dirname(__DIR__), $release_channel);
        if (!$ensure['ok']) {
            fwrite(STDERR, "Update stopped: " . $ensure['message'] . "\n");
            exit(1);
        }
        if ($ensure['switched']) {
            echo $ensure['message'] . "\n";
        }
        exec("git pull " . escapeshellarg(RELEASE_REMOTE) . " " . escapeshellarg($release_branch) . " 2>&1", $output, $return_var);

        // A failed pull (unreachable or unknown remote, diverged history ...) must not be reported as a success:
        // deploy/update.sh would carry on and run migrations against code that never changed.
        if ($return_var !== 0) {
            fwrite(STDERR, "Update failed: git pull exited with status $return_var.\n" . implode("\n", $output) . "\n");
            exit(1);
        }

        // Check if the repository is already up to date
        if (strpos(implode("\n", $output), 'Already up to date.') === false) {
            echo implode("\n", $output) . "\n";
            echo "Update successful\n";
        } else {
            // If already up-to-date, don't show the update success message
            echo implode("\n", $output) . "\n";
        }
    }
}

// If "update_db" is requested
if (isset($options['update_db'])) {
    if (isset($options['update']) || isset($options['force_update'])) {
        require_once __DIR__ . '/../includes/db_privileges.php';
        if (($problem = updateNewerDatabaseProblemIn($mysqli, dirname(__DIR__))) !== '') {   // reads the pulled code's version
            fwrite(STDERR, $problem . "\n");
            exit(3);
        }
    }
    require_once "../includes/database_version.php";

    $latest_db_version = LATEST_DATABASE_VERSION;

    // Fetch the current version from the database
    $result = mysqli_query($mysqli, "SELECT config_current_database_version FROM settings LIMIT 1");
    $row = mysqli_fetch_assoc($result);
    DEFINE("CURRENT_DATABASE_VERSION", $row['config_current_database_version']);
    $old_db_version = $row['config_current_database_version'];

    // Which RivetCore migrations are waiting before the run, so the message below does not say nothing was applied.
    require_once "../includes/core_migrations.php";
    $core_waiting = rivetmspCoreMigrationsPending($mysqli) ?? [];

    // Now include the update logic
    try {
        require_once "../admin/database_updates.php";
    } catch (\DbUpdateRefusedException $e) {
        // A migration step refused to run because data needs an admin decision first (nothing of that step was applied): print why, no stack trace.
        fwrite(STDERR, "Database update stopped: " . $e->getMessage() . "\n");
        exit(1);
    } catch (\RivetCore\Migration\MigrationInProgressException $e) {
        fwrite(STDERR, "Another database update is running (RivetCore migration lock). Wait for it to finish and run this again.\n");
        exit(1);
    } catch (\Throwable $e) {
        fwrite(STDERR, "The database update stopped: " . $e->getMessage() . "\nFix the cause and run it again.\n");
        exit(1);
    }

    // After database_updates.php has done its job, fetch the updated current DB version again
    $result = mysqli_query($mysqli, "SELECT config_current_database_version FROM settings LIMIT 1");
    $row = mysqli_fetch_assoc($result);
    $new_db_version = $row['config_current_database_version'];

    // An installation set up before databases were marked as its own gets the mark now, so a restore over it asks nothing. Only after an
    // update that really finished.
    if ($new_db_version === $latest_db_version && rivetmspCoreMigrationsPending($mysqli) === []) {
        require_once __DIR__ . '/../deploy/lib/restore_guard.php';
        rivetDatabaseAdopt($mysqli, (string) ($installation_id ?? ''));
    }

    if ($old_db_version !== $latest_db_version) {
        echo "Database updated from version $old_db_version to $new_db_version.\n";
        echo "The latest database version is $latest_db_version.\n";
    } elseif ($core_waiting !== []) {
        echo "Database version was already $latest_db_version; applied RivetCore migrations: " . implode(', ', $core_waiting) . ".\n";
    } else {
        echo "Database is already at the latest version ($latest_db_version). No updates were applied.\n";
    }
}

// If "rewrap_secrets" is requested: wrap the secrets that are still stored in plaintext (settings passwords and tokens, the vault master key,
// integration keys, license keys, TOTP seeds). Idempotent; refuses to run without $config_settings_enc_key.
if (isset($options['rewrap_secrets'])) {
    require_once "../includes/security_crypto.php";
    if (!secSettingsKeyAvailable()) {
        fwrite(STDERR, "\$config_settings_enc_key is missing from config.php, so nothing was changed.\n" . secKeyMissingNotice() . "\n");
        exit(1);
    }
    $rewrap = secRewrapAll($mysqli);
    echo "Re-wrapped {$rewrap['wrapped']} stored secret(s) across {$rewrap['columns']} column(s).\n";
    if ($rewrap['skipped_too_long'] > 0) {
        echo "WARNING: {$rewrap['skipped_too_long']} secret(s) left as-is - the encrypted value does not fit the column.\n";
    }
}
