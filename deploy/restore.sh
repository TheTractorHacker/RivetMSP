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

# RivetMSP — restore an encrypted deploy/backup.sh archive.
#
# The counterpart backup.sh never had: decrypts a backup-*.tar.gz.enc
# produced by deploy/backup.sh, then overwrites the target instance's
# database and uploads/ with what's inside. This is the "new server, only
# have my offsite encrypted backup" disaster-recovery path — run
# deploy/install.sh first to stand up a fresh, empty instance (packages, db,
# vhost, first-run setup), then point this script at the backup to restore
# into it.
#
# Usage:
#   restore.sh --app-dir=<path> --backup=<path> --passphrase-file=<path> --confirm-restore [options]
#   restore.sh --help
#
# Required:
#   --app-dir=<path>            Webroot of the ALREADY-INSTALLED instance to
#                               restore into (must contain config.php — run
#                               deploy/install.sh first on a fresh box).
#   --backup=<path>             Path to the backup-*.tar.gz.enc file to
#                               restore (produced by deploy/backup.sh).
#   --passphrase-file=<path>    600-permission file holding the passphrase
#                               that encrypted --backup. Also used, unless
#                               --no-pre-restore-backup-confirmed is passed,
#                               to take a safety backup of --app-dir's
#                               CURRENT state before it's overwritten.
#   --confirm-restore            Required, no-value acknowledgment that this
#                               REPLACES every table in the target database
#                               and everything under --app-dir/uploads with
#                               what's in --backup. Refuses to run without it
#                               — there is no interactive y/n prompt anywhere
#                               in this tooling to accidentally click through.
#
# Options:
#   --no-pre-restore-backup-confirmed
#                               Explicit opt-out of the pre-restore safety
#                               backup. Only use this if --app-dir has
#                               nothing worth keeping (e.g. it was just
#                               created by install.sh and never used) or the
#                               box is critically low on disk space.
#   --unattended                 Cron-friendly: output goes to
#                               /var/log/itflow-restore.log only. Without
#                               this flag, output goes to both the terminal
#                               and the logfile.
#   --ignore-lock                Go on although the database server says an update is running (that lock can be held
#                               by anything with the app's database account). The root lock shared with
#                               deploy/update.sh is never skipped.
#   --restore-even-if-version-unknown
#                               A backup newer than the installed code is always refused (exit 20). This restores one
#                               whose version cannot be compared.
#   --help                       Show this help and exit.
#
# Must be run as root — needs to read config.php's db credentials, write
# root-owned temp files, and re-chown uploads/ back to www-data afterward.
#
# What it does NOT do: stop php-fpm, put the site in any kind of maintenance
# mode, or touch cron. mysqldump's own dumps are taken --single-transaction,
# so importing one is consistent even against a live schema, but a ticket
# automation rule or a user editing a record mid-restore can still race the
# import. For a real disaster-recovery drill this is moot (nothing is live
# yet); for a "restore over a running instance" scenario, stop traffic to it
# first if you can.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"
# shellcheck source=./lib/restore_guard.sh
source "${SCRIPT_DIR}/lib/restore_guard.sh"
# shellcheck source=./lib/version_check.sh
source "${SCRIPT_DIR}/lib/version_check.sh"

LOG_FILE="/var/log/itflow-restore.log"

APP_DIR=""
BACKUP_FILE=""
PASSPHRASE_FILE=""
SETTINGS_KEY_FILE=""
# Core crypto key file (RivetCore\Crypto, docs/KEY_MANAGEMENT.md): the offline copy of /etc/rivetmsp/keys.json, from --key-file; KEY_FILE_DEST is
# where it is installed (--key-file-dest). The archive never carries it: without it the v3 secrets in a restored database do not open.
KEY_FILE_RESTORE=""
KEY_FILE_DEST="/etc/rivetmsp/keys.json"
CONFIRM_RESTORE=0
CONFIRM_DATABASE=""
NO_PRE_RESTORE_BACKUP_CONFIRMED=0
IGNORE_LOCK=0
UNATTENDED=0

# Populated later by read_app_config() / decrypt_and_extract() / read_manifest().
DB_HOST=""
DB_USER=""
DB_PASS=""
DB_NAME=""
INSTALLATION_ID=""
SETTINGS_ENC_KEY=""
EXTRACT_DIR=""
SQL_FILE=""
DECRYPTED_WITH=""
MANIFEST_INSTALLATION_ID=""
MANIFEST_SETTINGS_ENC_KEY=""
MANIFEST_SETTINGS_ENC_KEY_FINGERPRINT=""

print_help() {
    cat <<'EOF'
RivetMSP — restore an encrypted deploy/backup.sh archive

Usage:
  sudo /usr/local/lib/rivetmsp-deploy/restore.sh --app-dir=<path> --backup=<path> \
      --passphrase-file=<path> --confirm-restore [options]

Required:
  --app-dir=<path>            Webroot of the already-installed instance to
                              restore into (must contain config.php).
  --backup=<path>             Path to the backup-*.tar.gz.enc file to restore.
  --passphrase-file=<path>    600-permission file holding the decryption
                              passphrase. Also used for the pre-restore
                              safety backup unless opted out (see below).
  --confirm-restore            Required acknowledgment that this overwrites
                              the target database and uploads/ entirely.

Options:
  --confirm-database=<name>   Needed when the target database holds data and is not marked as this
                              installation's own (the script asks for the name when run by hand).
  --key-file=<path>           Offline copy of the Core crypto key file (keys.json). Installed at
                              --key-file-dest (default /etc/rivetmsp/keys.json), 0640. The archive never
                              contains it: keep it apart from the dump and the passphrase.
  --settings-key-file=<path>  File holding the original config_settings_enc_key
                              (backup.sh writes <archive>.settings-key next to
                              each archive; that sidecar is picked up automatically
                              when it sits next to --backup). Archives made before
                              the key moved out of the archive still carry it in
                              their manifest and need no file.
  --no-pre-restore-backup-confirmed
                              Skip taking a safety backup of --app-dir's
                              current state before overwriting it.
  --unattended                 Cron-friendly: log file only, no terminal echo.
  --ignore-lock                Go on although the database server says an update is running.
  --restore-even-if-version-unknown
                              Restore although the backup's database version cannot be compared with the installed
                              code. A backup newer than the code is always refused (exit 20).
  --help                       Show this help and exit.

Steps performed, in order: pre-restore safety backup (or confirmed skip) ->
decrypt + extract --backup -> import its database dump -> replace
--app-dir/uploads with its uploads/ -> restore ownership/permissions ->
apply the backup's settings-encryption key to config.php, if its manifest
has one, or from --settings-key-file / the archive's .settings-key sidecar
(see backup.sh; backups taken before the manifest existed print a warning
instead - SMTP/IMAP/RMM/webhook secrets, TOTP seeds and the vault master key
need the original key).

To test a backup without touching a real instance, point --app-dir at a
disposable one instead (a second deploy/install.sh instance with a
throw-away --domain/--db-name), then delete it afterward.
EOF
}

parse_args() {
    local arg
    for arg in "$@"; do
        case "${arg}" in
            --app-dir=*)              APP_DIR="${arg#*=}" ;;
            --backup=*)                BACKUP_FILE="${arg#*=}" ;;
            --passphrase-file=*)      PASSPHRASE_FILE="${arg#*=}" ;;
            --settings-key-file=*)    SETTINGS_KEY_FILE="${arg#*=}" ;;
            --key-file=*)             KEY_FILE_RESTORE="${arg#*=}" ;;
            --key-file-dest=*)        KEY_FILE_DEST="${arg#*=}" ;;
            --confirm-restore)         CONFIRM_RESTORE=1 ;;
            --confirm-database=*)      CONFIRM_DATABASE="${arg#*=}" ;;
            --no-pre-restore-backup-confirmed) NO_PRE_RESTORE_BACKUP_CONFIRMED=1 ;;
            --unattended)               UNATTENDED=1 ;;
            --ignore-lock)             IGNORE_LOCK=1 ;;
            --restore-even-if-version-unknown) RESTORE_UNKNOWN_VERSION_OK=1 ;;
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
    [[ -f "${APP_DIR}/config.php" ]] || die "No config.php found under ${APP_DIR} — this restore script overwrites an EXISTING instance's data, it does not create one. Run deploy/install.sh first, then re-run this against the resulting --app-dir."

    [[ -n "${BACKUP_FILE}" ]] || { print_help; die "--backup is required."; }
    [[ -f "${BACKUP_FILE}" ]] || die "--backup '${BACKUP_FILE}' does not exist."

    [[ -n "${PASSPHRASE_FILE}" ]] || { print_help; die "--passphrase-file is required."; }
    [[ -f "${PASSPHRASE_FILE}" ]] || die "--passphrase-file '${PASSPHRASE_FILE}' does not exist."
    local pf_perm
    pf_perm="$(stat -c '%a' "${PASSPHRASE_FILE}")"
    if [[ "${pf_perm: -2}" != "00" ]]; then
        die "--passphrase-file '${PASSPHRASE_FILE}' has permissions ${pf_perm} (group/other can access it). Expected 600, owner-only. Fix with: chmod 600 '${PASSPHRASE_FILE}'"
    fi

    if [[ "${CONFIRM_RESTORE}" -ne 1 ]]; then
        print_help
        die "Refusing to run without --confirm-restore. This REPLACES every table in ${APP_DIR}'s database and everything under ${APP_DIR}/uploads with the contents of ${BACKUP_FILE}. Re-run with --confirm-restore once you're sure."
    fi

    command_exists openssl || die "openssl is required to decrypt --backup but is not on PATH."
    command_exists mysql || die "The mysql client is required to import the database dump but is not on PATH."
    mysql_require_sandbox
    command_exists rsync || die "rsync is required to restore uploads/ but is not on PATH. Install it: apt-get install rsync"
}

setup_logging() {
    touch "${LOG_FILE}"
    chmod 640 "${LOG_FILE}"
    chown root:root "${LOG_FILE}"
    if [[ "${UNATTENDED}" -eq 1 ]]; then
        exec >> "${LOG_FILE}" 2>&1
    else
        exec > >(tee -a "${LOG_FILE}") 2>&1
    fi
}

# run_pre_restore_backup(): same mandatory-safety-net idiom update.sh uses
# for updates — this is the same kind of destructive step, so it gets the
# same "back up first, or make the operator explicitly opt out" gate.
# The chosen archive as it was when the run started (size and SHA-256).
BACKUP_FINGERPRINT=""
backup_fingerprint() {
    printf '%s %s' "$(stat -c '%s' -- "${BACKUP_FILE}" 2>/dev/null)" "$(sha256sum -- "${BACKUP_FILE}" 2>/dev/null | cut -d' ' -f1)"
}

run_pre_restore_backup() {
    if [[ "${NO_PRE_RESTORE_BACKUP_CONFIRMED}" -eq 1 ]]; then
        warn "Proceeding WITHOUT a pre-restore safety backup (--no-pre-restore-backup-confirmed was passed). ${APP_DIR}'s current data is about to be overwritten with no way back except --backup itself."
        return 0
    fi

    announce "Taking a safety backup of ${APP_DIR}'s CURRENT state via deploy/backup.sh before overwriting anything."
    if ! "${SCRIPT_DIR}/backup.sh" --app-dir="${APP_DIR}" --passphrase-file="${PASSPHRASE_FILE}" --no-retention; then
        die "Pre-restore safety backup failed (see deploy/backup.sh's output above). Aborting the restore entirely; ${APP_DIR} was NOT touched. Fix the backup failure, or re-run with --no-pre-restore-backup-confirmed if you accept the risk, and try again."
    fi
    [[ "$(backup_fingerprint)" == "${BACKUP_FINGERPRINT}" ]] \
        || die "${BACKUP_FILE} was removed or changed while the safety backup ran. Nothing was changed: the database and uploads/ are as they were. Put the archive back (for example outside ${APP_DIR}/backups) and run the restore again."
    success "Pre-restore safety backup completed successfully."
}

decrypt_and_extract() {
    announce "Decrypting ${BACKUP_FILE}..."
    local combined
    combined="$(mktemp)"
    chmod 600 "${combined}"
    register_tmpfile "${combined}"

    # Archives written by this version use 600000 PBKDF2 iterations; archives from before that used OpenSSL's
    # default (10000). Try the new count first, then the old one. A wrong count or passphrase fails the openssl
    # padding check (or, rarely, yields garbage that fails gzip -t), so both are checked before accepting a result.
    local iter_label
    DECRYPTED_WITH=""
    for iter_label in 600000 default; do
        local -a iter_args=()
        [[ "${iter_label}" == "default" ]] || iter_args=(-iter "${iter_label}")
        : > "${combined}"
        if openssl enc -d -aes-256-cbc -pbkdf2 "${iter_args[@]}" \
            -in "${BACKUP_FILE}" -out "${combined}" \
            -pass file:"${PASSPHRASE_FILE}" 2>/dev/null && gzip -t "${combined}" 2>/dev/null; then
            DECRYPTED_WITH="${iter_label}"
            break
        fi
    done
    if [[ -z "${DECRYPTED_WITH}" ]]; then
        die "Decryption failed. Either --passphrase-file doesn't match the passphrase ${BACKUP_FILE} was encrypted with, or the file is corrupt."
    fi
    success "Decrypted OK (PBKDF2 iterations: ${DECRYPTED_WITH})."

    EXTRACT_DIR="$(mktemp -d)"
    register_tmpfile "${EXTRACT_DIR}"

    info "Extracting archive..."
    if ! tar -xzf "${combined}" -C "${EXTRACT_DIR}" --no-same-owner; then
        die "tar extraction failed. ${BACKUP_FILE} may be corrupt, or --passphrase-file decrypted it into garbage (wrong passphrase can produce a file that 'looks' decrypted but isn't valid gzip)."
    fi
    restore_refuse_links "${EXTRACT_DIR}"

    local -a sql_matches
    mapfile -t sql_matches < <(find "${EXTRACT_DIR}" -maxdepth 1 -type f -name '*.sql')
    if [[ "${#sql_matches[@]}" -eq 0 ]]; then
        die "No .sql file found inside ${BACKUP_FILE} after extraction — this doesn't look like a deploy/backup.sh archive."
    fi
    if [[ "${#sql_matches[@]}" -gt 1 ]]; then
        die "Multiple .sql files found inside ${BACKUP_FILE} (${sql_matches[*]}) — expected exactly one. Refusing to guess which one to import."
    fi
    SQL_FILE="${sql_matches[0]}"
    success "Extracted OK ($(basename "${SQL_FILE}"))."
}

# read_manifest(): recovers installation_id/settings_enc_key from the
# backup-manifest.json backup.sh bundles alongside the SQL dump (see its own
# comment for why). Older backups predate this file entirely — warn and
# move on rather than failing the whole restore over it.
read_manifest() {
    local manifest="${EXTRACT_DIR}/backup-manifest.json"
    if [[ ! -f "${manifest}" ]]; then
        warn "No backup-manifest.json inside ${BACKUP_FILE} — this backup predates that feature. If the source instance had \$config_settings_enc_key set by hand in its own config.php, copy that same value into ${APP_DIR}/config.php manually, or any settings it encrypted (SMTP/IMAP/RMM/webhook secrets) will not decrypt correctly after this restore."
        return 0
    fi

    local raw
    if ! raw="$(php -r '
        $data = json_decode(file_get_contents($argv[1]), true);
        echo ($data["installation_id"] ?? "") . "\n";
        echo ($data["settings_enc_key"] ?? "") . "\n";
        echo ($data["settings_enc_key_fingerprint"] ?? "") . "\n";
    ' -- "${manifest}")"; then
        warn "Failed to parse ${manifest} — proceeding without it."
        return 0
    fi
    local -a lines
    mapfile -t lines <<< "${raw}"
    MANIFEST_INSTALLATION_ID="${lines[0]:-}"
    MANIFEST_SETTINGS_ENC_KEY="${lines[1]:-}"
    MANIFEST_SETTINGS_ENC_KEY_FINGERPRINT="${lines[2]:-}"

    if [[ -z "${MANIFEST_SETTINGS_ENC_KEY}" ]]; then
        # Manifests written since the key moved out of the archive hold a fingerprint only. The operator supplies the key.
        if [[ -n "${SETTINGS_KEY_FILE}" ]]; then
            load_settings_key_file "${SETTINGS_KEY_FILE}" "${MANIFEST_SETTINGS_ENC_KEY_FINGERPRINT}"
        elif [[ -n "${MANIFEST_SETTINGS_ENC_KEY_FINGERPRINT}" ]]; then
            warn "backup-manifest.json does not contain the settings-encryption key (key fingerprint ${MANIFEST_SETTINGS_ENC_KEY_FINGERPRINT}). Supply it with --settings-key-file=<path> (the <archive>.settings-key file backup.sh wrote, or a file holding the original config.php's \$config_settings_enc_key). Without it SMTP/IMAP passwords, RMM/webhook secrets, TOTP seeds and the credential vault will not decrypt after this restore unless this config.php already has that key."
        fi
    fi
}

# install_key_file(src, dest): validates the key file with the app's own loader (no key material is printed), keeps any file already at dest as
# <dest>.pre-restore-<ts>, and installs it 0640 root:www-data (when run as root and the group exists). The directory is created 0755: the web
# user must be able to traverse it to reach the file (a 0750 root:root directory makes a readable key file unreadable to PHP).
install_key_file() {
    local src="$1" dest="$2"
    [[ -f "${src}" ]] || die "--key-file '${src}' does not exist."
    local kids
    # MSP-DS-34 (review R3): vendor/autoload.php is web-writable, so the validation runs as the web user (run_app_php); the key file reaches it
    # on STDIN, opened by root, so the web user needs no read access to --key-file.
    kids="$(run_app_php "${APP_DIR}" -r 'require $argv[1] . "/vendor/autoload.php"; try { $r = RivetCore\Crypto\KeyFile::ringFromJson((string) stream_get_contents(STDIN)); echo implode(",", $r->kids()), " active=", $r->activeKid(); } catch (Throwable $e) { fwrite(STDERR, $e->getMessage()); exit(1); }' -- "${APP_DIR}" < "${src}")" \
        || die "${src} is not a usable key file."
    if [[ -f "${dest}" ]] && ! cmp -s "${src}" "${dest}"; then
        local keep="${dest}.pre-restore-$(date +%Y%m%d%H%M%S)"
        cp -p "${dest}" "${keep}" && warn "A different key file was already at ${dest}; kept as ${keep}."
    fi
    install -d -m 0755 "$(dirname "${dest}")" || die "Cannot create $(dirname "${dest}")."
    if [[ "$(id -u)" -eq 0 ]] && getent group www-data >/dev/null 2>&1; then
        install -m 0640 -o root -g www-data "${src}" "${dest}"
    else
        install -m 0640 "${src}" "${dest}"
    fi
    success "Key file installed at ${dest} (keys: ${kids})."
}

# load_settings_key_file(path, [fingerprint]): reads the original config_settings_enc_key from `path`
# (the last line that is not a # comment; backup.sh writes <archive>.settings-key this way) into
# MANIFEST_SETTINGS_ENC_KEY. When the manifest gave a fingerprint, the key must match it or this dies:
# applying the wrong key would make every stored secret unreadable.
load_settings_key_file() {
    local path="$1" want_fp="${2:-}"
    [[ -f "${path}" ]] || die "--settings-key-file '${path}' does not exist."
    local perm
    perm="$(stat -c '%a' "${path}")"
    if [[ "${perm}" =~ [0-7][0-7][1-7]$ || "${perm}" =~ [0-7][1-7][0-7]$ ]]; then
        warn "${path} has permissions ${perm}; it holds a secret and should be 600."
    fi
    local key
    key="$(grep -v '^[[:space:]]*#' "${path}" | grep -v '^[[:space:]]*$' | tail -n 1 | tr -d '[:space:]')"
    [[ "${key}" =~ ^[0-9a-fA-F]{32,128}$ ]] || die "${path} does not contain a hex settings-encryption key."
    if [[ -n "${want_fp}" ]]; then
        local got_fp
        # MSP-DS-95: the key goes in the environment, not on argv
        got_fp="$(RIVETMSP_SK="${key}" php -r 'echo substr(hash("sha256", "rivetit-settings-key-fingerprint|v1|" . getenv("RIVETMSP_SK")), 0, 16);')"
        [[ "${got_fp}" == "${want_fp}" ]] || die "The key in ${path} (fingerprint ${got_fp}) does not match this backup (fingerprint ${want_fp}). Refusing to apply it."
    fi
    MANIFEST_SETTINGS_ENC_KEY="${key}"
    success "Settings-encryption key read from ${path}$( [[ -n "${want_fp}" ]] && printf ' (fingerprint matches the backup)' ) - will apply it to config.php after import."
}

# require_no_database_update: Update Database, the Update page and update_cli.php hold a lock on the database server while they run
# (includes/update_lock.php). The lock file taken by take_update_lock keeps them from starting after this run has begun.
require_no_database_update() {
    if [[ "${IGNORE_LOCK}" -eq 1 ]]; then
        warn "--ignore-lock: not checking the database update lock."
        logger -t rivetmsp-deploy -p user.warning "restore.sh --ignore-lock: the database update lock was skipped for ${APP_DIR}" 2>/dev/null || true
        return 0
    fi
    local name free
    name="rivetmsp_update_$(printf '%s' "${DB_NAME}" | sha256sum | cut -c1-16)"
    free="$(mysql --defaults-file="${DB_CLIENT_FILE}" -N -B -e "SELECT IS_FREE_LOCK('${name}')")" \
        || die "Cannot ask the database server whether an update is running. Nothing was changed."
    [[ "${free}" == "1" ]] \
        || die "An update is already running. Nothing was changed. If you know no update is running, run the restore again with --ignore-lock."
}

# client_file: a root-only mysql defaults file for the database in config.php, in DB_CLIENT_FILE.
DB_CLIENT_FILE=""
client_file() {
    [[ -z "${DB_CLIENT_FILE}" ]] || return 0
    DB_CLIENT_FILE="$(mktemp)"
    chmod 600 "${DB_CLIENT_FILE}"
    register_tmpfile "${DB_CLIENT_FILE}"
    printf '[client]\nhost=%s\nuser=%s\npassword=%s\n' "${DB_HOST}" "${DB_USER}" "${DB_PASS}" > "${DB_CLIENT_FILE}"
}

import_database() {
    client_file
    local defaults_file="${DB_CLIENT_FILE}"

    restore_check_sql "${defaults_file}" "${SQL_FILE}" "${DB_NAME}"
    restore_require_engine_fit "${defaults_file}" "${SQL_FILE}"
    check_backup_version "${APP_DIR}" "${SQL_FILE}"

    # Views in the dump: drop their DEFINER (another account name, for example on a new box, needs SUPER to keep it), and make sure this
    # account may create them BEFORE the database is dropped.
    if grep -qE '^(CREATE |/\*![0-9]+ ).*VIEW' "${SQL_FILE}"; then
        sed -i -E '/^(\/\*!|CREATE )/ s/ ?DEFINER=`[^`]*`@`[^`]*`//' "${SQL_FILE}"
        # Same check and same command as the updater (a grant on a narrower name than the account's own would cut it off).
        local problem
        problem="$(mysql --defaults-file="${defaults_file}" -N -r -e "SELECT CONCAT('@@ ', CURRENT_USER()); SHOW GRANTS" \
            | run_app_php "${APP_DIR}" -r 'require $argv[1] . "/includes/db_privileges.php"; $l = file("php://stdin", FILE_IGNORE_NEW_LINES); echo dbGrantProblem($l, $argv[2], substr((string) array_shift($l), 3));' -- "${APP_DIR}" "${DB_NAME}")" \
            || die "Could not check the database account's privileges. Nothing was changed."
        [[ -z "${problem}" ]] || die "Nothing was changed. ${problem}"
    fi

    # Anything else the dump holds (triggers, routines) must also be creatable by this account, before the drop.
    restore_require_import_rights "${defaults_file}" "${SQL_FILE}" "${DB_NAME}"

    # DROP + CREATE the whole database first, rather than importing the dump
    # straight into whatever's already there. mysqldump's own per-table DROP
    # TABLE IF EXISTS only covers tables that exist IN THE DUMP — a table
    # that exists in the target but not in the backup (e.g. schema drift
    # between when the backup was taken and this target's current db.sql)
    # would otherwise survive the "restore" untouched. The app's own DB user
    # already holds CREATE/DROP on this one database (see install.sh's
    # provision_database), so this doesn't need any wider privilege.
    announce "Dropping and recreating database '${DB_NAME}' before importing $(basename "${SQL_FILE}") — this removes ANY existing table, not just ones the dump also contains."
    if ! mysql --defaults-file="${defaults_file}" -e "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\`;"; then
        die "Failed to drop/recreate database '${DB_NAME}' (see mysql's output above). Nothing was imported — ${APP_DIR}'s previous database is untouched (or recoverable from the safety backup taken above)."
    fi

    restore_mark_database "${defaults_file}" "${DB_NAME}" "${INSTALLATION_ID}"

    announce "Importing $(basename "${SQL_FILE}") into the now-empty database '${DB_NAME}'."
    if ! restore_import_sql "${defaults_file}" "${DB_NAME}" "${SQL_FILE}"; then
        if [[ "${NO_PRE_RESTORE_BACKUP_CONFIRMED}" -eq 1 ]]; then
            die "Database import failed partway through (see mysql's output above). '${DB_NAME}' is now empty or partially restored, and no pre-restore safety backup was taken. Investigate manually before running the app."
        else
            die "Database import failed partway through (see mysql's output above). '${DB_NAME}' is now empty or partially restored — restore the safety backup taken at the start of this run (via this same script, or by hand) before running the app."
        fi
    fi
    success "Database import complete."
}

# set_genesis_anchor_aside(): M5-5. install.sh --restore-from, the Docker entrypoint and an existing instance all run setup (which writes a
# genesis audit-chain anchor signed with a placeholder key) BEFORE this restore replaces the database. That anchor then describes nothing: verify
# would call the restored chain tampering. Rename a genesis anchor (id 0, zero hash) to <file>.pre-restore-<timestamp> so the state is plainly
# "anchor missing", which the audit trail page answers with Re-anchor. Any other anchor, or a symlink, is left alone.
set_genesis_anchor_aside() {
    local f="${AUDIT_ANCHOR_FILE:-${APP_DIR}/config/audit_chain_head.json}" to
    [[ -f "${f}" && ! -L "${f}" ]] || return 0
    if ! grep -Eq '"id":0[,}]' "${f}" || ! grep -Eq '"hash":"0{64}"' "${f}" || ! grep -Eq '"from":0[,}]' "${f}"; then
        return 0
    fi
    to="${f}.pre-restore-$(date -u +%Y%m%d%H%M%S)"
    if [[ -e "${to}" || -L "${to}" || -e "${to}.era" || -L "${to}.era" ]]; then
        warn "Did not move the setup audit-chain anchor ${f} aside: ${to} (or its .era file) already exists."
        return 0
    fi
    # renamed as the web user, like every write inside the application folder
    if run_app_exec "${APP_DIR}" mv -T -- "${f}" "${to}"; then
        # R4: the UTC-era file written next to it by setup describes the setup database, not the restored one (the restored database's own signed era marker is adopted instead)
        if [[ -f "${f}.era" && ! -L "${f}.era" ]]; then run_app_exec "${APP_DIR}" mv -T -- "${f}.era" "${to}.era" 2>/dev/null || true; fi
        warn "Moved the setup audit-chain anchor aside to ${to}: after this restore use Re-anchor on Administration > Audit trail (the chain is 'anchor missing' until then)."
        log "AUDIT ANCHOR MOVED ${f} -> ${to}"
    else
        warn "Could not move the setup audit-chain anchor ${f} aside; verify will report it until it is removed and Re-anchor is used."
    fi
}

restore_uploads() {
    local src_uploads="${EXTRACT_DIR}/uploads"
    if [[ ! -d "${src_uploads}" ]]; then
        warn "${BACKUP_FILE} contains no uploads/ directory; leaving ${APP_DIR}/uploads untouched."
        return 0
    fi

    # MSP-DS-34 (re-review RR4): APP_DIR is owned by the web user, which can swap uploads/ for a symlink (ln -s /etc/profile.d uploads) before an
    # operator restores; a root rsync --delete through it would delete in, and write the archive's files into, the symlink's target. So:
    # (1) refuse a symlinked or non-directory destination, (2) the existing uploads/ must belong to the web user (root mode), and
    # (3) the copy itself runs AS the web user (run_app_exec), so even a symlink planted between the check and the copy can only reach what the
    # web user could already reach. The archive's uploads/ is staged in a private directory handed to the web user, and the tar is extracted
    # --no-same-owner, so nothing in it keeps an attacker-chosen owner; links inside the archive are skipped (--no-links).
    local dest="${APP_DIR}/uploads" web="" why
    why="$(uploads_link_problem "${APP_DIR}")" || exit 1
    [[ -z "${why}" ]] || die "${dest} is a symbolic link; refusing to restore uploads through it: ${why}."
    if [[ -e "${dest}" && ! -d "${dest}" ]]; then die "${dest} exists and is not a directory; refusing to replace it."; fi
    web="$(_app_exec_user "${APP_DIR}")" || die "Refusing to restore uploads: no non-root web user could be determined."
    why="$(uploads_owner_problem "${APP_DIR}")" || exit 1
    [[ -z "${why}" ]] || die "Refusing to restore uploads: ${why}."
    local stage; stage="$(mktemp -d)"; register_tmpfile "${stage}"
    mv -- "${src_uploads}" "${stage}/uploads"
    if [[ -n "${web}" ]]; then chown -R -h "${web}" "${stage}"; fi
    chmod 700 "${stage}"

    announce "Replacing ${APP_DIR}/uploads with the backup's uploads/: the old content is removed (anything added since the backup is gone), then the backup's files are copied."
    local removed=0 copied=0
    run_app_exec "${APP_DIR}" mkdir -p -- "${dest}"
    run_app_exec "${APP_DIR}" find -P "${dest}/" -type d -user "${web:-$(id -un)}" -exec chmod u+rwx {} + 2>/dev/null || true
    # The delete leaves the .htaccess of uploads/ and at the top of each private folder (kb/) in place, so none of those is ever missing.
    # Every other folder is emptied and removed: nothing is left in the way of the copy.
    run_app_exec "${APP_DIR}" sh -c 'cd -P -- "$1" || exit 1
        find -P . -mindepth 1 ! -type d ! \( -type f \( -path ./.htaccess -o -path ./kb/.htaccess \) \) -delete || exit 1
        find -P . -mindepth 1 -depth -type d -empty -delete' sh "${dest}" || removed=$?
    # D770/F660 = what install.sh leaves (750/640 widened by u+rwX,g+rwX); the files belong to the web user because the web user wrote them.
    # -I: every file is written afresh, also one that looks unchanged.
    local -a copy=(run_app_exec "${APP_DIR}" rsync -a -I --no-links --chmod=D770,F660)
    # the guard files before any other file, so a copy that fails later leaves them in place
    "${copy[@]}" --include='*/' --include='.htaccess' --include='index.php' --exclude='*' "${stage}/uploads/" "${dest}/" || copied=$?
    "${copy[@]}" "${stage}/uploads/" "${dest}/" || copied=$?
    if [[ "${removed}" -ne 0 || "${copied}" -ne 0 ]]; then
        die "The files in ${dest} were NOT restored completely: the old content is removed before the copy, so ${dest} now holds only part of the backup's files. The database and the keys are in place. Fix the cause shown above (for example free disk space), then run this restore again with the same backup. The safety backup taken at the start of this run (unless it was switched off) holds the files as they were."
    fi
    success "uploads/ restored."
}

# apply_settings_enc_key(): rewrites (or appends) config.php's
# $config_settings_enc_key so it matches whatever the manifest recovered —
# without this, every setting functions.php's encryptSettingsValue()
# protected under the SOURCE instance's key would decrypt to garbage under
# the TARGET's own (different, freshly-generated-or-absent) key. Uses a
# small trusted PHP snippet (var_export, not string interpolation) to edit
# config.php rather than sed, so the key's own content never has to survive
# shell/sed escaping.
apply_settings_enc_key() {
    if [[ -z "${MANIFEST_SETTINGS_ENC_KEY}" ]]; then
        info "No settings_enc_key was recovered (empty in the backup, or only a fingerprint and no --settings-key-file) — config.php's key is left as it is."
        return 0
    fi
    if [[ "${SETTINGS_ENC_KEY}" == "${MANIFEST_SETTINGS_ENC_KEY}" ]]; then
        info "config.php's \$config_settings_enc_key already matches the backup's — nothing to change."
        return 0
    fi

    announce "Updating ${APP_DIR}/config.php's \$config_settings_enc_key to match ${BACKUP_FILE} so restored encrypted settings decrypt correctly."
    # MSP-DS-34 (re-review RR4): config.php is in the web user's directory. As root, file_put_contents + chmod + chown would follow a symlink
    # swapped in during the minutes of DB import (-> /etc/shadow becomes web-owned). So: refuse a symlink, and do the edit AS the web user
    # (run_app_php), writing a temp file in the same directory and rename()ing it over config.php (a rename replaces the name, it never
    # follows it). No root chown/chmod of a path is left.
    if [[ -L "${APP_DIR}/config.php" ]]; then die "${APP_DIR}/config.php is a symbolic link; refusing to rewrite it as root."; fi
    # MSP-DS-95: the new key is passed in the environment (runuser keeps it), not on argv
    if ! RIVETMSP_SK="${MANIFEST_SETTINGS_ENC_KEY}" run_app_php "${APP_DIR}" -r '
        $path = $argv[1];
        $key  = (string) getenv("RIVETMSP_SK");
        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            exit(1);
        }
        $line = "\$config_settings_enc_key = " . var_export($key, true) . ";";
        $found = false;
        foreach ($lines as $i => $l) {
            if (preg_match("/^\\\$config_settings_enc_key\\s*=/", $l)) {
                $lines[$i] = $line;
                $found = true;
                break;
            }
        }
        if (!$found) {
            $lines[] = $line;
        }
        // the copy holds the same secrets: private (0600) until just before the rename, removed on every exit (update.sh clears one left by a kill)
        $tmp = dirname($path) . "/.config.php." . bin2hex(random_bytes(4));   // not tempnam(): the length of its names differs between PHP versions
        // Stopped as root, this script is signalled twice (the group, then runuser), and the second must not cut the removal short: further
        // signals are ignored first, and each handler removes the copy itself.
        $drop = function () use ($tmp) {
            if (function_exists("pcntl_signal")) { foreach ([SIGHUP, SIGINT, SIGTERM] as $s) { pcntl_signal($s, SIG_IGN); } }
            if (is_file($tmp)) { @unlink($tmp); }
        };
        register_shutdown_function($drop);
        if (function_exists("pcntl_signal")) {
            pcntl_async_signals(true);
            foreach ([SIGHUP => 129, SIGINT => 130, SIGTERM => 143] as $s => $code) {
                pcntl_signal($s, function () use ($drop, $code) { $drop(); exit($code); });
            }
        }
        umask(0077);
        $h = fopen($tmp, "x");
        if ($h === false || !fclose($h) || file_put_contents($tmp, implode("\n", $lines) . "\n") === false || !chmod($tmp, 0640) || !rename($tmp, $path)) {
            exit(1);
        }
    ' -- "${APP_DIR}/config.php"; then
        die "Failed to update \$config_settings_enc_key in ${APP_DIR}/config.php. The database has already been restored, uploads/ has not yet — fix config.php by hand (see backup-manifest.json's settings_enc_key inside the extracted archive, already shredded now — re-run with the same --backup to recover it again if needed)."
    fi
    success "config_settings_enc_key updated."
}

# restore_rmm_postgres(): the RMM data store's SECOND database (docs/rmm/POSTGRES.md section 8.6), restored
# AFTER the control database (which holds the "postgres"/"mariadb" setting and the sealed connection) and
# AFTER apply_settings_enc_key (which must already have put the SOURCE install's $config_settings_enc_key
# back in config.php — otherwise the sealed PostgreSQL password, sealed under THAT key, cannot be unsealed).
# Skipped entirely, with no error, when the just-restored control database says "mariadb". The target
# PostgreSQL database and role must already exist (docs section 3); this never creates them.
restore_rmm_postgres() {
    local store
    store="$(mysql -N -e "SELECT data_store FROM endpoint_agent_settings WHERE id = 1" "${DB_NAME}" 2>/dev/null || true)"
    if [[ "${store}" != "postgres" ]]; then
        info "RMM data store is '${store:-mariadb}'; no PostgreSQL restore needed."
        return 0
    fi
    local dump="${EXTRACT_DIR}/rmm-postgres.dump"
    if [[ ! -f "${dump}" ]]; then
        warn "The RMM data store is 'postgres' but ${BACKUP_FILE} contains no rmm-postgres.dump (an older backup, taken before this was wired up, or the store was switched to postgres after this backup was made). The RMM history in PostgreSQL is NOT restored by this run — it still holds whatever is on that server now."
        return 0
    fi

    announce "Restoring the RMM PostgreSQL store from ${dump}..."
    # MSP-DS-34: the app script runs as the web user; root builds its own password file from what it wrote (see rmm_pg_prepare).
    local pg_rc=0
    rmm_pg_prepare "${APP_DIR}" || pg_rc=$?
    if [[ "${pg_rc}" -ne 0 || "${RMM_PG_READY}" != "1" ]]; then
        die "Could not read the RMM PostgreSQL connection to restore into (scripts/rmm_postgres_backup_env.php exited ${pg_rc}). The control database is already restored, uploads/ is not yet: fix the connection in Administration > RMM > Data store, then run this restore again with the same backup."
    fi
    info "Restoring into PostgreSQL database '${RIVETCORE_PG_DATABASE}' (RMM_PG_RESTORE_CLEAN=1: an existing schema there is replaced)..."
    if ! RMM_PG_RESTORE_CLEAN=1 run_rmm_pg_script "${APP_DIR}" "${APP_DIR}/vendor/rivet/rivet-core/scripts/rmm-postgres-restore.sh" < "${dump}"; then
        die "rmm-postgres-restore.sh failed. The control database is already restored, uploads/ is not yet, and the PostgreSQL store may be partially restored — investigate before opening the site (docs/rmm/POSTGRES.md section 8.6), then run this restore again with the same backup."
    fi
    success "RMM PostgreSQL store restored."

    announce "Reconciling the control database against the restored RMM store (read-only)..."
    local verify_rc=0
    run_app_php "${APP_DIR}" "${APP_DIR}/vendor/rivet/rivet-core/scripts/rmm-store-verify.php" --bootstrap="${APP_DIR}/scripts/rmm_store_bootstrap.php" || verify_rc=$?
    if [[ "${verify_rc}" -eq 0 ]]; then
        success "rmm-store-verify.php: clean — the control database and the RMM store agree."
    else
        warn "rmm-store-verify.php reported findings above (exit ${verify_rc}) — review them before opening the site (docs/rmm/POSTGRES.md section 8.6 explains each finding code; most, like orphan_rows after a mismatched pair of dumps, are informational and self-heal)."
    fi
}

main() {
    parse_args "$@"
    require_root "$@"
    validate_args
    require_trusted_tooling "${BASH_SOURCE[0]}"
    setup_logging

    # One of restore and update at a time: the same lock as deploy/update.sh and the Update App helper, held until this script ends.
    take_update_lock "${APP_DIR}"

    info "=== RivetMSP restore starting: ${BACKUP_FILE} -> ${APP_DIR} ==="

    BACKUP_FINGERPRINT="$(backup_fingerprint)"
    read_app_config "${APP_DIR}"
    # The key file backup.sh writes next to the archive is used automatically unless one was named.
    # MSP-DS-34 (review R2): the archive's directory is writable by the web user; accept the sidecar only as a root-owned 0600 regular file,
    # and work on a private copy (never follow a planted symlink).
    if [[ -z "${SETTINGS_KEY_FILE}" ]]; then
        local sidecar="${BACKUP_FILE%.tar.gz.enc}.settings-key" sc_rc=0 sc_copy sc_why
        sc_copy="$(mktemp)"; register_tmpfile "${sc_copy}"
        sc_why="$(copy_trusted_sidecar "${sidecar}" "${sc_copy}" 2>&1)" || sc_rc=$?
        case "${sc_rc}" in
            0) SETTINGS_KEY_FILE="${sc_copy}"; info "Found the settings-key file next to the archive: ${sidecar}" ;;
            2) : ;;
            *) refuse_untrusted_sidecar "${sc_why}" ;;
        esac
    fi
    info "Database that will be replaced: '${DB_NAME}' on host '${DB_HOST}'."
    client_file
    require_no_database_update
    restore_require_own_database "${DB_CLIENT_FILE}" "${DB_NAME}" "${INSTALLATION_ID}" "${CONFIRM_DATABASE}" "${UNATTENDED}" "${APP_DIR}"
    local why
    why="$(uploads_link_problem "${APP_DIR}")" || exit 1
    [[ -z "${why}" ]] || die "Nothing was changed: ${why}."
    [[ ! -e "${APP_DIR}/uploads" || -d "${APP_DIR}/uploads" ]] || die "Nothing was changed: ${APP_DIR}/uploads is not a directory."
    run_pre_restore_backup
    decrypt_and_extract
    read_manifest
    if [[ -d "${EXTRACT_DIR}/uploads" ]]; then
        why="$(uploads_owner_problem "${APP_DIR}")" || exit 1
        [[ -z "${why}" ]] || die "Nothing was changed: ${why}."
    fi
    import_database
    set_genesis_anchor_aside
    apply_settings_enc_key
    if [[ -n "${KEY_FILE_RESTORE}" ]]; then
        install_key_file "${KEY_FILE_RESTORE}" "${KEY_FILE_DEST}"
    else
        warn "No --key-file given: if this install used the Core key file (/etc/rivetmsp/keys.json), put the offline copy back, or v3 secrets stay unreadable."
    fi
    restore_rmm_postgres
    # last: the database, the keys and everything else are in place whatever happens to the files
    restore_uploads

    success "=== Restore complete: ${APP_DIR} now reflects ${BACKUP_FILE} ==="
    log "RESTORE OK app_dir=${APP_DIR} backup=${BACKUP_FILE} database=${DB_NAME}"
    remind_database_update "${APP_DIR}"
    info "Reminder: credential vault data decrypts with each user's own password-derived key, not a separate secret in the dump. If the admin password changed after this backup was taken, that vault data will need the account's password reset to match, or recovery via whatever vault-recovery path the app provides."
}

# Run only when executed, not when sourced (tests source this file to exercise its functions).
if [[ "${BASH_SOURCE[0]}" == "${0}" ]]; then
    main "$@"
fi
