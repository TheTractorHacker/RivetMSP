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

# RivetMSP — single-instance encrypted backup.
#
# Dumps one instance's database (mysqldump), its uploads/ directory
# (user-uploaded contracts/documents/tickets/etc — the content that isn't
# reproducible by re-cloning the git repo), and a small backup-manifest.json
# (installation_id + a fingerprint of config_settings_enc_key; the key itself
# is written to a SEPARATE 0600 file next to the archive, see do_backup()
# below), bundles all of it into one archive, encrypts it, and enforces a
# retention window on old encrypted backups. See deploy/restore.sh for the
# matching restore path.
#
# Meant to be driven by deploy/templates/itflow-backup.{service,timer} (a
# daily systemd timer) or root's own crontab — see this script's own
# argument parsing below for exactly what it needs. It is also called
# directly by deploy/update.sh as the mandatory pre-update backup step.
#
# Exit codes (the systemd unit and cron treat any non-zero as a failed run):
#   0  complete backup
#   1  no usable backup was made
#   3  archive made, the off-site copy failed
#   7  archive made, uploads/ is not in it (uploads/ is a link); deploy/update.sh goes on with a warning
# When both 3 and 7 apply the code is 3.
#
# Usage:
#   backup.sh --app-dir=<path> --passphrase-file=<path> [options]
#   backup.sh --help
#
# Required:
#   --app-dir=<path>            Webroot of the ITFlow instance to back up
#                               (the directory containing config.php).
#   --passphrase-file=<path>    Path to a 600-permission file holding the
#                               encryption passphrase. REQUIRED — this script
#                               refuses to run without it rather than ever
#                               silently writing an unencrypted dump to disk.
#                               The database dump contains password hashes
#                               and this app's own encrypted-but-still-
#                               sensitive credential vault ciphertexts, so an
#                               unencrypted backup is a real exposure, not a
#                               theoretical one.
#
# Options:
#   --retention-days=<N>        Delete encrypted backups older than N days
#                               from --dest. Default: 14.
#   --dest=<dir>                Where encrypted backups are written. Default:
#                               <app-dir>/backups (this directory is shared
#                               with the app's own built-in admin-panel
#                               backup feature, admin/post/backup.php, which
#                               writes its own unencrypted itflow_*.zip dumps
#                               there under different names — this script
#                               only ever touches files matching its own
#                               backup-*.enc naming, so the two coexist
#                               without either deleting the other's files).
#
# Must be run as root (see require_root below): the final encrypted backup
# is deliberately chmod 600, owned root:root — NOT readable by www-data —
# since a webshell that somehow got code execution as www-data should not
# be able to read this instance's entire backup history. That means this
# script itself has to be run by something already running as root: root's
# own crontab, or (the recommended path) the itflow-backup.service systemd
# unit shipped in deploy/templates/, which runs as User=root.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

LOG_FILE="/var/log/itflow-backup.log"

# Recovery additions: checksum file, status report to the app, optional off-site copy (see lib/backup_extras.sh).
# shellcheck source=./lib/backup_extras.sh
source "${SCRIPT_DIR}/lib/backup_extras.sh"

APP_DIR=""
RETENTION_DAYS=14
DEST=""
PASSPHRASE_FILE=""
NO_RETENTION=0
OFFSITE_ENABLED=0
OFFSITE_DISABLED=0
OFFSITE_CONFIG="/etc/itflow/offsite.conf"
OFFSITE_RETENTION_OVERRIDE=""

print_help() {
    cat <<'EOF'
RivetMSP — single-instance encrypted backup

Usage:
  sudo /usr/local/lib/rivetmsp-deploy/backup.sh --app-dir=<path> --passphrase-file=<path> [options]

Required:
  --app-dir=<path>           Webroot of the instance to back up (must
                              contain config.php).
  --passphrase-file=<path>   600-permission file holding the encryption
                              passphrase. Refused if missing or not locked
                              down to owner-only access.

Options:
  --retention-days=<N>       Delete encrypted backups older than N days
                              from --dest. Default: 14.
  --dest=<dir>                Directory encrypted backups are written to.
                              Default: <app-dir>/backups.
  --offsite[=<config>]        Also copy each archive (and its .sha256 checksum
                              file) off this machine and apply retention there
                              too. <config> defaults to /etc/itflow/offsite.conf
                              (template: deploy/etc/offsite.conf.example; rclone,
                              S3, SFTP or a mounted directory).
  --no-retention              Delete no older backup, here or off-site (deploy/restore.sh uses this for its safety backup).
  --no-offsite                Skip the off-site copy even if /etc/itflow/offsite.conf
                              exists (without --offsite/--no-offsite, that file's
                              presence turns the off-site copy on).
  --offsite-retention-days=<N>  Retention for the off-site copies (default: the
                              config's OFFSITE_RETENTION_DAYS, else --retention-days).
  --help                      Show this help and exit.

Must be run as root. Every run's outcome (success + file size + duration,
or the specific failure) is logged to /var/log/itflow-backup.log.
EOF
}

parse_args() {
    local arg
    for arg in "$@"; do
        case "${arg}" in
            --app-dir=*)          APP_DIR="${arg#*=}" ;;
            --retention-days=*)   RETENTION_DAYS="${arg#*=}" ;;
            --dest=*)              DEST="${arg#*=}" ;;
            --passphrase-file=*)  PASSPHRASE_FILE="${arg#*=}" ;;
            --offsite)            OFFSITE_ENABLED=1 ;;
            --no-offsite)         OFFSITE_DISABLED=1 ;;
            --no-retention)       NO_RETENTION=1 ;;
            --offsite=*)          OFFSITE_ENABLED=1; OFFSITE_CONFIG="${arg#*=}" ;;
            --offsite-retention-days=*) OFFSITE_RETENTION_OVERRIDE="${arg#*=}" ;;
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
    [[ -f "${APP_DIR}/config.php" ]] || die "No config.php found under ${APP_DIR} — is this an installed ITFlow instance? (delete a partial install and re-run deploy/install.sh, or point --app-dir at the correct instance)."

    [[ -n "${PASSPHRASE_FILE}" ]] || { print_help; die "--passphrase-file is required — refusing to run without an encryption passphrase rather than silently writing an unencrypted database dump to disk."; }
    [[ -f "${PASSPHRASE_FILE}" ]] || die "--passphrase-file '${PASSPHRASE_FILE}' does not exist."

    local pf_perm
    pf_perm="$(stat -c '%a' "${PASSPHRASE_FILE}")"
    if [[ "${pf_perm: -2}" != "00" ]]; then
        die "--passphrase-file '${PASSPHRASE_FILE}' has permissions ${pf_perm} (group/other can access it). Expected 600, owner-only — this file gates the key that decrypts every backup this instance has ever taken. Fix with: chmod 600 '${PASSPHRASE_FILE}'"
    fi

    [[ "${RETENTION_DAYS}" =~ ^[0-9]+$ ]] || die "--retention-days must be a non-negative integer (got: '${RETENTION_DAYS}')."

    if [[ -z "${DEST}" ]]; then
        DEST="${APP_DIR}/backups"
    fi

    # The default off-site config being present is the opt-in, so an existing systemd unit needs no edit: drop the file in place.
    if [[ "${OFFSITE_ENABLED}" -eq 0 && "${OFFSITE_DISABLED}" -eq 0 && -f "${OFFSITE_CONFIG}" ]]; then
        OFFSITE_ENABLED=1
    fi
    if [[ "${OFFSITE_DISABLED}" -eq 1 ]]; then
        OFFSITE_ENABLED=0
    fi
}

setup_logging() {
    touch "${LOG_FILE}"
    chmod 640 "${LOG_FILE}"
    chown root:root "${LOG_FILE}"
    exec > >(tee -a "${LOG_FILE}") 2>&1
}

# PBKDF2 iterations for the archive passphrase (OpenSSL's own default is 10000).
BACKUP_PBKDF2_ITER=600000

# write_settings_key_file(path): writes the instance's config_settings_enc_key to a
# separate file, mode 0600 root:root, created without ever being group/world
# readable. Empty key (config.php without one) writes nothing and warns.
write_settings_key_file() {
    local path="$1"
    if [[ -z "${SETTINGS_ENC_KEY}" ]]; then
        warn "config.php has no \$config_settings_enc_key; no settings-key file written."
        return 0
    fi
    ( umask 077; : > "${path}" )
    chmod 600 "${path}"
    # backup.sh itself always runs as root (require_root); the guard only lets tests source and exercise this function.
    if [[ "${EUID}" -eq 0 ]]; then chown root:root "${path}"; fi
    # MSP-DS-95: the key travels in the environment of this one command, never on argv (any local user can read /proc/PID/cmdline).
    RIVETMSP_SK="${SETTINGS_ENC_KEY}" php -r '
        $key = (string) getenv("RIVETMSP_SK");
        $fp = substr(hash("sha256", "rivetit-settings-key-fingerprint|v1|" . $key), 0, 16);
        file_put_contents($argv[2],
            "# RivetMSP settings-encryption key for " . $argv[1] . "\n" .
            "# fingerprint: " . $fp . "\n" .
            "# Keep this file OFF the server, apart from the archive and from the backup passphrase.\n" .
            $key . "\n");
    ' -- "$(basename "${path}" .settings-key).tar.gz.enc" "${path}"
    success "Settings-encryption key written to ${path} (0600). Move it off this server; it is deliberately NOT inside the archive."
}

# cleanup_old_backups(): enforces --retention-days on this script's OWN
# output (backup-*.enc) in --dest. See the --dest option comment above for
# why this only ever touches backup-*.enc, never the app's own
# admin/post/backup.php output living in the same directory.
cleanup_old_backups() {
    [[ "${NO_RETENTION}" -eq 0 ]] || { info "Retention skipped (--no-retention): no older backup is deleted."; return 0; }
    info "Enforcing retention: removing backup-*.enc older than ${RETENTION_DAYS} day(s) from ${DEST_SHOWN:-${DEST}}..."
    local -a deleted=()
    local rc=0   # returned: the caller's "|| warn" switches set -e off in here
    while IFS= read -r -d '' f; do
        deleted+=("$(basename "${f}")")
    done < <(find "${DEST}" -maxdepth 1 -type f -name 'backup-*.enc' -mtime "+${RETENTION_DAYS}" -print0)
    wait "$!" || rc=1

    if [[ "${#deleted[@]}" -gt 0 ]]; then
        find "${DEST}" -maxdepth 1 -type f -name 'backup-*.enc' -mtime "+${RETENTION_DAYS}" -delete || rc=1
        info "Deleted ${#deleted[@]} backup(s) older than ${RETENTION_DAYS}d: ${deleted[*]}"
    else
        info "No backups older than ${RETENTION_DAYS} day(s) to delete."
    fi
    # The settings-key files that belong to those archives age out with them.
    find "${DEST}" -maxdepth 1 -type f -name 'backup-*.settings-key' -mtime "+${RETENTION_DAYS}" -delete || rc=1
    # A copy that was killed while being published leaves its temporary file (rivetmsp_publish); a day old, nothing is writing it.
    find "${DEST}" -maxdepth 1 -type f -name '.partial.*' -mmin +1440 -delete || rc=1
    return "${rc}"
}

do_backup() {
    local start_ts end_ts duration
    start_ts="$(date +%s)"

    local dir
    dir="$(rivetmsp_backup_dir "${APP_DIR}" "${DEST}")" \
        || die "${DEST} is a link owned by the web server user; remove it or pass --dest. No backup was made."
    DEST="${dir}"
    rivetmsp_in_dir "${APP_DIR}" "${DEST}" true \
        || die "Cannot use the backup folder: it, or a folder above it inside ${APP_DIR}, is a link or not a folder. To keep backups on another disk, use a bind mount or --dest=<folder outside the application>. No backup was made."

    # MSP-DS-19: DEST (usually APP_DIR/backups) is writable by the web user, who could plant symlinks at predictable names there; root
    # would then truncate/chmod/shred whatever they point at. Every intermediate lives in a root-only staging directory instead, and only
    # the finished files are moved into DEST, by rename (which replaces a symlink rather than following it).
    local stage
    stage="$(mktemp -d)"; chmod 700 "${stage}"; register_tmpfile "${stage}"

    local timestamp
    timestamp="$(date -u +%Y%m%dT%H%M%SZ)"
    local sql_file="${stage}/backup-${DB_NAME}-${timestamp}.sql"
    local combined="${stage}/backup-${DB_NAME}-${timestamp}.tar.gz"
    local encrypted_name="backup-${DB_NAME}-${timestamp}.tar.gz.enc"
    local encrypted="${stage}/${encrypted_name}"
    local keyfile="${stage}/backup-${DB_NAME}-${timestamp}.settings-key"
    local final_encrypted="${DEST}/${encrypted_name}"
    local final_keyfile="${DEST}/backup-${DB_NAME}-${timestamp}.settings-key"

    # Pre-create both intermediates chmod 600 BEFORE anything writes to
    # them. A plain `mysqldump > file` / `tar -czf file ...` creates the
    # file fresh via O_CREAT, which applies the process umask (typically
    # leaving it group/world-readable) — but open() only applies that mode
    # when it actually CREATES the file; if the file already exists with
    # tighter permissions, writing into it does not loosen them. So these
    # dumps are never even briefly world/group-readable on disk, not just
    # "cleaned up eventually" once encryption finishes.
    : > "${sql_file}"
    chmod 600 "${sql_file}"
    register_tmpfile "${sql_file}"

    : > "${combined}"
    chmod 600 "${combined}"
    register_tmpfile "${combined}"

    info "Dumping database '${DB_NAME}'..."
    local defaults_file
    defaults_file="$(mktemp)"
    chmod 600 "${defaults_file}"
    register_tmpfile "${defaults_file}"
    cat > "${defaults_file}" <<EOF
[client]
host=${DB_HOST}
user=${DB_USER}
password=${DB_PASS}
EOF

    # MySQL's mysqldump reports an error about tablespaces unless the account has the global PROCESS privilege, which the app's account does
    # not need. MariaDB's is run as before.
    local dump_version
    dump_version="$(mysqldump --version 2>/dev/null || true)"
    local -a dump_args=()
    [[ "${dump_version,,}" == *mariadb* ]] || dump_args=(--no-tablespaces)

    if ! mysqldump --defaults-extra-file="${defaults_file}" "${dump_args[@]}" \
        --single-transaction --quick --routines --triggers \
        "${DB_NAME}" > "${sql_file}"; then
        die "mysqldump failed for database '${DB_NAME}'. No encrypted backup was produced this run; the (600, root-only) partial dump will be shredded on exit."
    fi
    success "Database dump complete ($(du -h "${sql_file}" | awk '{print $1}'))."

    # backup-manifest.json travels inside the encrypted archive alongside the
    # dump. It carries a FINGERPRINT of config_settings_enc_key, not the key:
    # that key lives only in config.php (which this script does not back up)
    # and it unlocks every SMTP/IMAP password, RMM/webhook secret and the
    # wrapped credential-vault master key in the dump, so it must not travel
    # in the same file as the data it unlocks. The key itself is written to a
    # separate 0600 root-only file next to the archive (see below); copy that
    # file OFF this server, apart from the archive and from the passphrase.
    # deploy/restore.sh takes it back with --settings-key-file (or finds it
    # next to the archive) and checks it against the manifest fingerprint.
    local manifest_file="${stage}/backup-manifest.json"
    : > "${manifest_file}"
    chmod 600 "${manifest_file}"
    register_tmpfile "${manifest_file}"
    # MSP-DS-34: this snippet loads the app's vendor/autoload.php, so it runs as the web user and only prints; root writes the file.
    # MSP-DS-95: the settings key is read from the environment (runuser keeps it); argv[3] is an unused placeholder, so it is never on argv.
    RIVETMSP_SK="${SETTINGS_ENC_KEY}" run_app_php "${APP_DIR}" -r '
        $key = (string) getenv("RIVETMSP_SK");
        $data = [
            "schema_version"               => 2,
            "db_name"                      => $argv[1],
            "installation_id"              => $argv[2],
            "settings_enc_key_fingerprint" => $key === "" ? "" : substr(hash("sha256", "rivetit-settings-key-fingerprint|v1|" . $key), 0, 16),
            "backup_timestamp"             => $argv[4],
        ];
        // The Core key file (docs/KEY_MANAGEMENT.md): its keys by kid and fingerprint, never the keys. A restore needs the matching offline copy.
        $cfg = (string) @file_get_contents($argv[6] . "/config.php");
        $kf = preg_match("/^\$config_keyfile\s*=\s*\x27(.*)\x27;/m", $cfg, $m) ? $m[1] : "/etc/rivetmsp/keys.json";
        if ($kf !== "" && is_file($kf) && is_file($argv[6] . "/vendor/autoload.php")) {
            try {
                require $argv[6] . "/vendor/autoload.php";
                $ring = RivetCore\Crypto\KeyFile::ringFromJson((string) file_get_contents($kf));
                foreach ($ring->kids() as $kid) { $data["keyring"][$kid] = $ring->fingerprint($kid); }
                $data["keyring_active"] = $ring->activeKid();
            } catch (Throwable $e) {
                fwrite(STDERR, "WARNING: the key file " . $kf . " could not be read; the manifest has no key ring.\n");
            }
        }
        echo json_encode($data, JSON_PRETTY_PRINT);
    ' -- "${DB_NAME}" "${INSTALLATION_ID}" "-" "${timestamp}" "${manifest_file}" "${APP_DIR}" > "${manifest_file}"

    # Table snapshot for the restore drill (names + counts only); the backup is complete without it.
    local snapshot_file="${stage}/table-snapshot.json"
    register_tmpfile "${snapshot_file}"
    local -a snapshot_member=()
    if backup_make_snapshot "${snapshot_file}"; then snapshot_member=("$(basename "${snapshot_file}")"); fi

    # RMM PostgreSQL store (docs/rmm/POSTGRES.md section 8): a SECOND database, backed up in the same run
    # and to the same encrypted destination as the control database above. Skipped entirely (no file, no
    # member) when the setting is "mariadb" — the hot tables are already in the control-database dump.
    # scripts/rmm_postgres_backup_env.php unseals the stored connection and writes a 0600 PGPASSFILE; the
    # password is never an argument or printed. A non-empty, non-skip failure here is fatal (die), not a
    # warning: the whole point of this step is to never produce a backup that silently omits RMM history
    # just because the PostgreSQL connection briefly could not be read.
    local rmm_pg_dump="${stage}/rmm-postgres.dump"
    # MSP-DS-34: the app script runs as the web user; root builds its own password file from what it wrote (see rmm_pg_prepare).
    local rmm_pg_rc=0
    rmm_pg_prepare "${APP_DIR}" || rmm_pg_rc=$?
    [[ "${rmm_pg_rc}" -eq 0 ]] || die "Could not prepare the RMM PostgreSQL connection for backup (scripts/rmm_postgres_backup_env.php exited ${rmm_pg_rc}; see the error above). Fix the connection in Administration > RMM > Data store first — refusing to produce a backup that would silently omit the RMM history."
    local -a rmm_pg_member=()
    if [[ "${RMM_PG_READY}" == "1" ]]; then
        info "Dumping the RMM PostgreSQL store (database '${RIVETCORE_PG_DATABASE}')..."
        : > "${rmm_pg_dump}"
        chmod 600 "${rmm_pg_dump}"
        register_tmpfile "${rmm_pg_dump}"
        # MSP-DS-34 (review R3): vendor/ is web-writable, so the dump helper runs as the web user, never as root.
        if ! run_rmm_pg_script "${APP_DIR}" "${APP_DIR}/vendor/rivet/rivet-core/scripts/rmm-postgres-backup.sh" > "${rmm_pg_dump}"; then
            die "rmm-postgres-backup.sh failed. No encrypted backup was produced this run."
        fi
        success "RMM PostgreSQL dump complete ($(du -h "${rmm_pg_dump}" | awk '{print $1}'))."
        rmm_pg_member=("$(basename "${rmm_pg_dump}")")
    fi

    info "Bundling the database dump with ${APP_DIR}/uploads into ${combined}..."
    local -a tar_members=(-C "$(dirname "${sql_file}")" "$(basename "${sql_file}")" "$(basename "${manifest_file}")" "${snapshot_member[@]}" "${rmm_pg_member[@]}")
    backup_bundle "${combined}" "${APP_DIR}" "${tar_members[@]}"
    success "Archive bundled ($(du -h "${combined}" | awk '{print $1}'))."

    info "Encrypting archive..."
    # -iter 600000: PBKDF2 work factor for the passphrase (the OpenSSL default is
    # 10000). deploy/restore.sh tries this count first and falls back to the old
    # default, so archives written by earlier versions still restore.
    if ! openssl enc -aes-256-cbc -pbkdf2 -iter "${BACKUP_PBKDF2_ITER}" -salt \
        -in "${combined}" -out "${encrypted}" \
        -pass file:"${PASSPHRASE_FILE}"; then
        rm -f "${encrypted}"
        die "openssl encryption failed. No usable backup was produced this run; the unencrypted intermediates will be shredded on exit, nothing sensitive was left on disk."
    fi

    # The unencrypted sql_file/combined/manifest_file are shredded by
    # common.sh's shared EXIT trap (they were register_tmpfile'd above) —
    # no separate cleanup needed here, and it fires whether this function
    # returns normally or the script dies partway through a later step.
    chmod 600 "${encrypted}"
    chown root:root "${encrypted}"

    write_settings_key_file "${keyfile}"

    # Publish a copy into DEST (never written through a name the web user controls). Root keeps its own file in the staging folder: the
    # checksum, the report and the off-site copy use that one, not the published name.
    rivetmsp_publish "${APP_DIR}" "${DEST}" "${encrypted}" "${encrypted_name}" || die "Could not write ${final_encrypted}. No backup was made."
    # shellcheck disable=SC2034  # read by lib/backup_extras.sh
    BACKUP_OWN_FILE="${encrypted}"
    if [[ -f "${keyfile}" ]]; then
        rivetmsp_publish "${APP_DIR}" "${DEST}" "${keyfile}" "${final_keyfile##*/}" || die "Could not write ${final_keyfile}."
    fi
    encrypted="${final_encrypted}"

    end_ts="$(date +%s)"
    duration=$(( end_ts - start_ts ))
    local size_human
    size_human="$(du -h "${BACKUP_OWN_FILE}" | awk '{print $1}')"

    BACKUP_RESULT_FILE="${encrypted}"
    if [[ -n "${BACKUP_UPLOADS_ERROR}" ]]; then
        error "Backup written WITHOUT uploads/: ${encrypted} (${size_human}, ${duration}s). ${BACKUP_UPLOADS_ERROR}"
    else
        success "Backup complete: ${encrypted} (${size_human}, ${duration}s)"
    fi
    log "BACKUP OK database=${DB_NAME} file=${encrypted} size=${size_human} duration=${duration}s"

    if [[ -n "${BACKUP_UPLOADS_ERROR}" ]]; then
        # older archives may be the only ones that hold the files
        warn "Retention skipped: this backup has no uploads/, so older backups are kept."
    else
        # from inside the folder, by plain name: a folder put in its place meanwhile is not touched
        rivetmsp_in_dir "${APP_DIR}" "${DEST}" rivetmsp_by_name cleanup_old_backups || warn "Retention clean-up failed; the backup itself is complete."
    fi
}

main() {
    parse_args "$@"
    require_root "$@"
    validate_args
    require_trusted_tooling "${BASH_SOURCE[0]}"
    setup_logging

    info "=== RivetMSP backup starting for ${APP_DIR} ==="
    read_app_config "${APP_DIR}"
    # Called as a plain statement, deliberately NOT as `if ! do_backup;
    # then ...` — bash suspends `set -e` for the ENTIRE body of a function
    # called as an if/while condition, not just its final return value, so
    # wrapping it that way would silently swallow a failure in any command
    # inside do_backup that isn't individually guarded with its own
    # `if ! ...; then die; fi` (mysqldump/tar/openssl are; a handful of
    # simpler steps like `mkdir -p` are not). Calling it as a bare statement
    # keeps normal `set -e` propagation intact for the whole function, and
    # do_backup's own die() calls already log a specific, actionable message
    # for every failure that matters before this script exits non-zero.
    register_exit_hook backup_exit_hook
    do_backup
    backup_post_steps
}

# Run only when executed, not when sourced (tests/backup_passphrase.php sources this file to exercise its functions).
if [[ "${BASH_SOURCE[0]}" == "${0}" ]]; then
    main "$@"
fi
