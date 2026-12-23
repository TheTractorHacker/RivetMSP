#!/usr/bin/env bash
set -euo pipefail
# root-location-check (the same text in every script here; tests/deploy_no_root_from_app.sh)
if [ "$(id -u)" -eq 0 ]; then
    for _p in "$(dirname -- "${BASH_SOURCE[0]}")" "${BASH_SOURCE[0]}" "$(dirname -- "${BASH_SOURCE[0]}")/lib" "$(dirname -- "${BASH_SOURCE[0]}")/lib/"*.sh; do
        [ -e "${_p}" ] || continue
        read -r _u _g _m < <(stat -L -c '%u %g %a' -- "${_p}"); _ok=1
        [ "${_u}" = 0 ] || [ "${_u}" = "${SUDO_UID:-0}" ] || _ok=0
        (( (8#${_m} & 2) == 0 )) || _ok=0
        if (( (8#${_m} & 16) != 0 )) && [ "${_g}" != 0 ]; then   # group write counts when someone else is in the group, or with an ACL
            _n="$(getent passwd "${_u}" | cut -d: -f1 || true)"
            _o="$( { getent group "${_g}" | cut -d: -f4 | tr ',' '\n'; getent passwd | awk -F: -v g="${_g}" '$4==g{print $1}'; } | grep -vxF -e "" -e root -e "${_n}" || true)"
            [ -z "${_o}" ] && [ "$(ls -ld -- "${_p}" | cut -c11)" != "+" ] || _ok=0
        fi
        if [ "${_ok}" = 0 ]; then
            logger -p auth.err -t rivetmsp-deploy -- "refused to run as root from ${_p}" 2>/dev/null || true
            echo "Refusing to run as root from ${_p}: another account can change it. Use the root-owned copy (/usr/local/lib/rivetmsp-deploy) or a fresh download: docs/UPDATING.md, \"Running the server tools as root\"." >&2
            exit 1
        fi
    done
    unset _p _u _g _m _ok _n _o
fi

# Test-only hooks (RIVETMSP_TRUST_*, RIVETMSP_TEST_*, RIVETMSP_ETC_DIR) exist for unit tests of lib/common.sh functions; an entry script never
# honours them from its environment, so nothing a caller (sudo from the web user included) puts there can relax a trust check.
for _rv_v in $(compgen -v | grep -E '^(RIVETMSP_TRUST_|RIVETMSP_TEST_|RIVETMSP_ETC_DIR$)'); do unset "${_rv_v}"; done
unset _rv_v

# RivetMSP — safe update wrapper around scripts/update_cli.php.
#
# This script does NOT reimplement update_cli.php's git-pull / migration
# logic — it orchestrates it safely: take a backup first (or make the
# operator explicitly opt out), run the update as the file-owning user
# update_cli.php itself requires, run the DB migrations, refresh composer
# deps, and reload php-fpm so opcache never keeps serving pre-update bytecode.
#
# Usage:
#   update.sh --app-dir=<path> [--passphrase-file=<path>] [--no-backup-confirmed] [--unattended]
#   update.sh --help
#
# Required:
#   --app-dir=<path>            Webroot of the instance to update.
#
# Backup (exactly one of these two must apply — see main() below):
#   --passphrase-file=<path>    Runs deploy/backup.sh with this passphrase
#                               file before touching anything. The whole
#                               update aborts if that backup fails — this
#                               script never updates an instance without a
#                               fresh, successful backup unless told to.
#   --no-backup-confirmed       Explicit, required opt-out when you are not
#                               providing --passphrase-file. Without EITHER
#                               flag, this script refuses to run at all.
#
# Options:
#   --ignore-lock                Skip the database update lock (see --help); logged.
#   --unattended                 Cron-friendly mode: see setup_logging()
#                               below for exactly what this changes.
#   --help                       Show this help and exit.
#
# Must be run as root — reloading php-fpm requires it, and update_cli.php's
# own steps are then run via `sudo -u <owner-of-update_cli.php>` internally,
# matching that script's own file-owner enforcement
# (posix_geteuid() === fileowner(__FILE__)).
#
# Deliberately uses plain `--update` (a git pull), never `--force_update`
# (`git fetch --all && git reset --hard origin/master`) — a hard reset in an
# automated wrapper would silently discard any local edit an operator made
# directly on the box, which a git pull instead merges or fails loudly on.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

LOG_FILE="/var/log/itflow-update.log"

APP_DIR=""
PASSPHRASE_FILE=""
NO_BACKUP_CONFIRMED=0
UNATTENDED=0

# Populated later in main() by determine_owner().
OWNER=""

# 1 when the web page started this run (deploy/web-update.sh): the PHP-FPM reload must not cut the request that is waiting for it.
DEFERRED_RELOAD=0

# 1 with --ignore-lock: go ahead although the database says an update is running (that lock can be held by anything with the app's database
# account; the root lock of this script cannot, and is never ignored).
IGNORE_LOCK=0
# Extra arguments and environment for the update_cli.php steps of this run.
CLI_LOCK_ARGS=()

print_help() {
    cat <<'EOF'
RivetMSP — safe update wrapper

Usage:
  sudo /usr/local/lib/rivetmsp-deploy/update.sh --app-dir=<path> [options]

Required:
  --app-dir=<path>            Webroot of the instance to update.

Backup (pass exactly one; the script refuses to run with neither):
  --passphrase-file=<path>    Take a backup (via deploy/backup.sh) before
                              updating. Aborts the whole update if the
                              backup fails.
  --no-backup-confirmed       Explicitly proceed WITHOUT taking a backup
                              first. Only use this if you already have a
                              recent backup from elsewhere.

Options:
  --ignore-lock                Start although the database says an update is already
                              running. Use it only when you know no Update page,
                              update.sh or update_cli.php run is active (for example
                              another program holds that lock). It never skips the lock
                              that stops a second update.sh, and its use is logged.
  --unattended                 Cron-friendly: output goes to
                              /var/log/itflow-update.log only, not the
                              terminal (there usually isn't one). Without
                              this flag, output goes to both.
  --help                       Show this help and exit.

Steps performed, in order: PHP and database-privilege check for the incoming release
(stops before anything changes) -> pre-update backup (or confirmed skip) -> git
pull via scripts/update_cli.php --update (run as that file's owner) ->
database migrations via scripts/update_cli.php --update_db -> composer
install (if composer.json exists) -> PHP-FPM reload (php<full version>-fpm, else php<major.minor>-fpm).
EOF
}

parse_args() {
    local arg
    for arg in "$@"; do
        case "${arg}" in
            --app-dir=*)             APP_DIR="${arg#*=}" ;;
            --passphrase-file=*)     PASSPHRASE_FILE="${arg#*=}" ;;
            --no-backup-confirmed)   NO_BACKUP_CONFIRMED=1 ;;
            --unattended)             UNATTENDED=1 ;;
            --deferred-reload)       DEFERRED_RELOAD=1 ;;
            --ignore-lock)           IGNORE_LOCK=1 ;;
            --help|-h)
                print_help
                exit 0
                ;;
            *)
                print_help
                die "Unknown option: ${arg}"
                ;;
        esac
    done
}

validate_args() {
    [[ -n "${APP_DIR}" ]] || { print_help; die "--app-dir is required."; }
    [[ "${APP_DIR}" == /* ]] || die "--app-dir must be an absolute path (got: ${APP_DIR})"
    [[ -d "${APP_DIR}" ]] || die "--app-dir '${APP_DIR}' does not exist or is not a directory."
    [[ -f "${APP_DIR}/scripts/update_cli.php" ]] || die "No scripts/update_cli.php found under ${APP_DIR} — is this an installed ITFlow instance?"
    [[ -f "${APP_DIR}/config.php" ]] || die "No config.php found under ${APP_DIR} — update_cli.php requires it (it require_once's ../config.php) and this instance doesn't look set up yet."

    if [[ -n "${PASSPHRASE_FILE}" && "${NO_BACKUP_CONFIRMED}" -eq 1 ]]; then
        die "Pass --passphrase-file OR --no-backup-confirmed, not both — it's ambiguous whether you want a backup taken."
    fi
    if [[ -z "${PASSPHRASE_FILE}" && "${NO_BACKUP_CONFIRMED}" -eq 0 ]]; then
        print_help
        die "Refusing to update without a backup. Pass --passphrase-file=<path> to take one automatically first, or pass --no-backup-confirmed to explicitly proceed without one."
    fi
}

setup_logging() {
    touch "${LOG_FILE}"
    chmod 640 "${LOG_FILE}"
    chown root:root "${LOG_FILE}"
    if [[ "${UNATTENDED}" -eq 1 ]]; then
        # Cron-friendly: there is normally no terminal attached to a cron/
        # systemd-timer invocation, so duplicating output there via tee (as
        # the interactive branch below does) would be pointless — append
        # straight to the persistent logfile instead. Exit code is still
        # what a cron wrapper / systemd OnFailure= hook should alert on;
        # the logfile is where the "clear summary" this script prints ends
        # up for later review.
        exec >> "${LOG_FILE}" 2>&1
    else
        # Interactive default: a human is presumably watching, so show
        # progress live AND keep the same persistent record unattended runs
        # get, for consistency.
        exec > >(tee -a "${LOG_FILE}") 2>&1
    fi
}

# check_app_lock(): refuse while Update Database or update_cli.php runs (includes/update_lock.php). Skipped on an update_cli.php too old to know.
check_app_lock() {
    grep -q "lock_check" "${APP_DIR}/scripts/update_cli.php" || return 0
    if [[ "${IGNORE_LOCK}" -eq 1 ]]; then
        warn "--ignore-lock: not checking the database update lock."
        logger -t rivetmsp-deploy -p user.warning "update.sh --ignore-lock: the database update lock was skipped for ${APP_DIR}" 2>/dev/null || true
        CLI_LOCK_ARGS=(--ignore_lock)
        return 0
    fi
    as_code_owner "${OWNER}" RIVETMSP_UPDATE_RUN=1 php "${APP_DIR}/scripts/update_cli.php" --lock_check \
        || die "Not starting the update (see above). If you know no update is running, start it again with --ignore-lock."
}

# run_pre_update_backup(): implements the mandatory-backup-or-explicit-
# opt-out gate. validate_args() already guarantees exactly one of
# PASSPHRASE_FILE / NO_BACKUP_CONFIRMED is set by the time this runs.
run_pre_update_backup() {
    if [[ -n "${PASSPHRASE_FILE}" ]]; then
        announce "Taking a pre-update backup via deploy/backup.sh before touching anything."
        local brc=0
        "${SCRIPT_DIR}/backup.sh" --app-dir="${APP_DIR}" --passphrase-file="${PASSPHRASE_FILE}" || brc=$?
        if [[ "${brc}" -eq 7 ]]; then
            # an update does not touch uploads/, and the database is in the archive
            warn "The pre-update backup holds the database but NOT uploads/ (deploy/backup.sh exit 7: uploads/ is a link). Continuing with the update. Back up uploads/ separately, or use a bind mount instead of the link (deploy/README.md, \"Uploads on another disk\")."
            return 0
        fi
        if [[ "${brc}" -ne 0 ]]; then
            die "Pre-update backup failed (deploy/backup.sh exited non-zero — see its output above). Aborting the update entirely; ${APP_DIR} was NOT touched. Fix the backup failure and re-run."
        fi
        success "Pre-update backup completed successfully."
    else
        warn "Proceeding WITHOUT a pre-update backup (--no-backup-confirmed was passed). If this update goes wrong, there is nothing from this run to roll back to."
    fi
}

# determine_owner(): update_cli.php enforces posix_geteuid() === its own
# fileowner() and refuses to run otherwise — mirror that requirement here
# by finding that owner and running every PHP/composer step as them via
# sudo -u, rather than trying to run update_cli.php as root and having it
# reject us with its own error.
determine_owner() {
    OWNER="$(stat -c '%U' "${APP_DIR}/scripts/update_cli.php")"
    [[ -n "${OWNER}" ]] || die "Could not determine the owner of ${APP_DIR}/scripts/update_cli.php via stat."
    require_unprivileged_owner "${OWNER}"
    info "scripts/update_cli.php is owned by '${OWNER}'; running update_cli.php and composer as that user (sudo -u ${OWNER})."
    # MSP-DS-34 (RR2): git, update_cli.php and composer run as OWNER; refuse unless the repository cannot have been written by anyone else.
    require_git_tree_trusted "${APP_DIR}" "${OWNER}"
}

run_git_pull() {
    local before_hash after_hash
    before_hash="$(as_code_owner "${OWNER}" git -C "${APP_DIR}" rev-parse --short HEAD 2>/dev/null || echo unknown)"

    # vendor/composer/* is build output that this script regenerates below (composer install --optimize-autoloader),
    # and Composer writes the project's current git commit into installed.php, so it differs after every run.
    # Restore the tracked copies first so a dirty tree can never block the pull.
    as_code_owner "${OWNER}" git -C "${APP_DIR}" checkout -- vendor/composer 2>/dev/null || true

    announce "Running scripts/update_cli.php --update (git pull) as ${OWNER}."
    if ! as_code_owner "${OWNER}" RIVETMSP_UPDATE_RUN=1 php "${APP_DIR}/scripts/update_cli.php" --update "${CLI_LOCK_ARGS[@]}"; then
        die "scripts/update_cli.php --update failed (see its output above). Database migrations were NOT run."
    fi

    after_hash="$(as_code_owner "${OWNER}" git -C "${APP_DIR}" rev-parse --short HEAD 2>/dev/null || echo unknown)"
    if [[ "${before_hash}" == "${after_hash}" ]]; then
        info "Code unchanged (still at ${after_hash})."
    else
        success "Code updated: ${before_hash} -> ${after_hash}"
    fi
}

# run_preflight(): the incoming release must run on this server's PHP (command line and the PHP-FPM serving the site), and the database
# account must be able to create the views it needs. Fetches and reads the incoming composer.json; no file or database changes before it
# passes. The checks live in includes/php_requirement.php and includes/db_privileges.php.
run_preflight() {
    if ! grep -q "preflight" "${APP_DIR}/scripts/update_cli.php"; then
        warn "This instance's update_cli.php cannot run the pre-update checks yet; see docs/UPDATING.md (PHP version, database privileges)."
        return 0
    fi
    announce "Checking that this server can take the incoming release."
    if ! as_code_owner "${OWNER}" php "${APP_DIR}/scripts/update_cli.php" --preflight; then
        die "Update stopped by the pre-update check (see above). No app file and no database was changed."
    fi
}

# remove_config_leftovers(): a temporary copy of config.php (.config.php. and 8 letters or digits; earlier releases of restore.sh left PHP's
# tempnam() names, 6 or, from PHP 8.5, 19) stays behind when its writer is killed outright, and it holds the same secrets. Only those names, only plain files in the application
# folder, and only after an hour, so none that is being written. Removed by an unprivileged account, never by root.
remove_config_leftovers() {
    local user
    for user in "$(rivetmsp_web_user "${APP_DIR}" 2>/dev/null || true)" "${OWNER}"; do
        [[ -n "${user}" && "${user}" != "root" ]] && as_web_user "${user}" test -w "${APP_DIR}" || continue
        as_web_user "${user}" find "${APP_DIR}/." -maxdepth 1 -type f -regextype posix-extended \
            -regex '.*/\.config\.php\.([A-Za-z0-9]{6}|[A-Za-z0-9]{8}|[A-Za-z0-9]{19})' -mmin +60 -delete \
            || warn "Could not remove old temporary copies of config.php (.config.php.*) in ${APP_DIR}; delete them by hand."
        return 0
    done
    warn "No unprivileged account can write ${APP_DIR}; old temporary copies of config.php (.config.php.*) there were not looked for."
}

# ensure_settings_key(): an instance set up before the settings key existed has no $config_settings_enc_key in config.php, and the
# database update that wraps stored secrets (2.6.79) leaves them as they are without one. Mint it here, once, before the migrations. An instance
# that already has a key is never touched. Back config.php up with the key: it cannot be recovered.
ensure_settings_key() {
    local cfg="${APP_DIR}/config.php"
    local q="'"
    [[ -f "${cfg}" && ! -L "${cfg}" ]] || die "${cfg} is not a regular file; the settings key was not checked."
    if grep -Eq "^\\\$config_settings_enc_key[[:space:]]*=[[:space:]]*[${q}\"][^${q}\"[:space:]]+[${q}\"]" "${cfg}"; then
        return 0
    fi
    announce "config.php has no \$config_settings_enc_key; generating one (stored secrets are wrapped with it by the database update)."
    local key
    key="$(php -r 'echo bin2hex(random_bytes(32));')" || die "Could not generate a settings key."
    [[ "${#key}" -eq 64 ]] || die "Generated settings key has the wrong length."
    # config.php sits in a folder the web server writes to, so it is written by an unprivileged account, never by root.
    local writer
    writer="$(rivetmsp_web_user "${APP_DIR}" 2>/dev/null || true)"
    [[ -n "${writer}" && "${writer}" != "root" ]] && as_web_user "${writer}" test -w "${cfg}" && as_web_user "${writer}" test -w "${APP_DIR}" || writer="${OWNER}"
    [[ "${writer}" != "root" ]] || die "No unprivileged account can write ${cfg}; add \$config_settings_enc_key to it by hand."
    # Any empty definition goes first so the file never carries two. The key is passed on standard input, not on the command line.
    # The new file is written beside config.php and renamed over it only when complete, so a failed write (full disk, quota) changes nothing.
    # The copy is private (0600) while it is written and gets config.php's group (the web server reads it through that) and mode 0640 just
    # before the rename.
    printf '%s\n' "${key}" | as_web_user "${writer}" bash -c '
        set -e
        umask 077
        IFS= read -r key
        body="$(sed -E -e "$2" "$1")"
        [[ -n "${body}" ]]
        tmp=""
        # Stopped as root, this shell is signalled twice (the group, then runuser), and the second must not cut the removal short. So every
        # trap first ignores further signals and removes the copy itself. PIPE is ignored: the log pipe dies with the same signal.
        drop() { trap "" HUP INT TERM; [[ -z "${tmp}" ]] || rm -f -- "${tmp}"; }
        trap "" PIPE
        trap drop EXIT
        trap "drop; exit 129" HUP
        trap "drop; exit 130" INT
        trap "drop; exit 143" TERM
        tmp="$(mktemp "${1%/*}/.config.php.XXXXXXXX")"
        printf "%s\n\n\$config_settings_enc_key = \047%s\047;\n" "${body}" "${key}" > "${tmp}"
        chgrp --reference="$1" -- "${tmp}"
        chmod 0640 -- "${tmp}"
        mv -fT -- "${tmp}" "$1"
    ' _ "${cfg}" "/^\\\$config_settings_enc_key[[:space:]]*=[[:space:]]*(${q}${q}|\"\")?[[:space:]]*;[[:space:]]*\$/d" \
        || die "Could not add the settings key to ${cfg}; the file was not changed. Fix the cause (for example free disk space), or add \$config_settings_enc_key to it by hand."
    success "Settings key added to ${cfg}. Keep it with your config.php backups."
}

run_db_migrations() {
    announce "Running scripts/update_cli.php --update_db as ${OWNER}."
    if ! as_code_owner "${OWNER}" RIVETMSP_UPDATE_RUN=1 php "${APP_DIR}/scripts/update_cli.php" --update_db "${CLI_LOCK_ARGS[@]}"; then
        die "scripts/update_cli.php --update_db failed (see its output above). Code was already updated by the previous step — the database was not brought up to date with it (the message above says why). Investigate before running the app."
    fi
}

run_composer_install() {
    if [[ ! -f "${APP_DIR}/composer.json" ]]; then
        info "No composer.json at ${APP_DIR}; skipping composer install."
        return 0
    fi
    if ! command_exists composer; then
        warn "composer.json exists at ${APP_DIR} but the 'composer' command is not on PATH; skipping dependency refresh. Install composer or run 'composer install --no-dev --optimize-autoloader' manually as ${OWNER}."
        return 0
    fi

    announce "Running composer install as ${OWNER}."
    if ! as_code_owner "${OWNER}" bash -c "cd '${APP_DIR}' && composer install --no-dev --optimize-autoloader --no-interaction"; then
        die "composer install failed (see its output above). Code and database are already updated — PHP dependencies may now be out of sync with the code. Investigate before running the app."
    fi
    success "composer dependencies refreshed."
    sync_rmm_postgres_cli_scripts
}

# sync_rmm_postgres_cli_scripts(): rivet/rivet-core's own .gitattributes marks /scripts/* export-ignore (reported upstream:
# github.com/TheTractorHacker/rivet-core#90), which strips the 5 RMM PostgreSQL operator scripts (rmm-postgres.php,
# rmm-store-migrate.php, rmm-store-verify.php, rmm-postgres-backup.sh, rmm-postgres-restore.sh) that docs/rmm/POSTGRES.md tells
# this edition to run straight out of vendor/rivet/rivet-core/scripts/ - every composer install/update of that package
# (just above) silently deletes them again. This recovers them (scripts/vendor-fixups/sync-rmm-postgres-cli-scripts.sh clones
# the exact installed commit and copies only those 5 files back in, verified against vendor/composer/installed.json). A
# failure here is NOT fatal to the update (composer itself already succeeded; the RMM data store is optional and most
# installs run MariaDB only) - it is reported so a PostgreSQL install does not silently lose these scripts on the next update.
sync_rmm_postgres_cli_scripts() {
    local sync_script="${APP_DIR}/scripts/vendor-fixups/sync-rmm-postgres-cli-scripts.sh"
    if [[ ! -f "${sync_script}" ]]; then
        return 0   # an older checkout, or an edition without this script: nothing to do
    fi
    announce "Restoring the RMM PostgreSQL operator scripts rivet-core's dist install strips (github.com/TheTractorHacker/rivet-core#90)."
    if as_code_owner "${OWNER}" bash "${sync_script}"; then
        success "RMM PostgreSQL operator scripts restored."
    else
        warn "scripts/vendor-fixups/sync-rmm-postgres-cli-scripts.sh failed (see its output above). If this install uses the PostgreSQL RMM data store, run it by hand before relying on Administration > RMM > Data store > Migrate data."
    fi
}

reload_php_fpm() {
    # Belt-and-suspenders: php-hardening.ini ships
    # opcache.validate_timestamps=1 specifically so a self-update's changed
    # files get picked up without this step — but reloading here means
    # updated code is guaranteed live immediately after this script exits,
    # rather than after opcache's next timestamp-revalidation window.
    local unit
    if ! unit="$(php_fpm_unit)"; then
        # Fail loudly: skipping here is how opcache kept serving the old code after an update on a source-built PHP.
        die "No active PHP-FPM unit found (tried php<full version>-fpm, then php<major.minor>-fpm). The code and database are updated, but PHP is still serving old bytecode: reload the unit by hand (systemctl reload php8.5.12-fpm) and fix the unit name this script looks for."
    fi
    if [[ "${DEFERRED_RELOAD:-0}" -eq 1 ]]; then
        # A reload ends the PHP workers, including the one holding the Update page's request. A separate unit does it once the answer is out.
        if command_exists systemd-run && systemd-run --quiet --collect --on-active=20s --timer-property=AccuracySec=1s \
            sh -c 'systemctl reload "$1" || logger -t rivetmsp-deploy -p user.err "deferred reload of $1 failed: PHP may still serve the old code"' sh "${unit}"; then
            success "${unit} will be reloaded in 20 seconds."
            return 0
        fi
        warn "Could not schedule the reload; reloading now. The page may show a gateway error although the update finished."
    fi
    announce "Reloading ${unit} to drop any opcache-cached pre-update bytecode."
    systemctl reload "${unit}" || die "systemctl reload ${unit} failed: PHP is still serving old bytecode."
    success "${unit} reloaded."
}

main() {
    parse_args "$@"
    require_root "$@"
    validate_args
    require_trusted_tooling "${BASH_SOURCE[0]}"
    setup_logging

    info "=== RivetMSP update starting for ${APP_DIR} ==="

    # OWNER is intentionally a plain (non-local) global here, set by
    # determine_owner() and read by every run_*() step below — same
    # single-script "populated later in main()" convention install.sh uses
    # for DB_PASSWORD, not a scoping accident.
    take_update_lock "${APP_DIR}"
    determine_owner
    check_app_lock
    ensure_updater_remote "${APP_DIR}" "${OWNER}"
    run_preflight
    run_pre_update_backup
    ignore_git_filemode "${APP_DIR}" "${OWNER}"

    run_git_pull
    # Dependencies first (as RivetIT does): a migration step that needs a newer RivetCore skips itself until the package is present.
    run_composer_install
    remove_config_leftovers
    ensure_settings_key
    run_db_migrations
    reload_php_fpm

    success "=== Update complete for ${APP_DIR} ==="
    warn_units_from_app "${APP_DIR}"
}

main "$@"
