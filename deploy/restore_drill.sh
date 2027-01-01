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

# RivetMSP - restore drill for the root-only encrypted archives made by deploy/backup.sh.
#
# The nightly drill (cron/restore_drill.php, runs as www-data) can only read the in-app zips: the encrypted backup-*.tar.gz.enc is
# deliberately root:root 600. This script is its root-side twin. It:
#   1. picks the newest backup-*.tar.gz.enc (or --backup=<file>) in --dest,
#   2. checks it against its .sha256 checksum file,
#   3. decrypts it with the passphrase file into a private temp directory and unpacks it,
#   4. hands the unpacked archive to cron/restore_drill.php, which restores the SQL into a scratch database drill_<date>_enc with the
#      scoped drill_% account, runs every check and records the result (restore_drill_log, kind "enc") - and always drops the scratch
#      database,
#   5. shreds the decrypted material on exit, whatever happens.
# It never touches the live database, never starts the application against the scratch copy, and runs no sync or cron code.
#
# Usage:
#   sudo /usr/local/lib/rivetmsp-deploy/restore_drill.sh --app-dir=<path> --passphrase-file=<path> [--backup=<file>] [--dest=<dir>] [--php=<bin>]
# Exit code: that of cron/restore_drill.php (0 pass/warn, 1 fail/error, 2 not configured).

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"

APP_DIR=""; PASSPHRASE_FILE=""; BACKUP_FILE=""; DEST=""; PHP_BIN="php"; KEY_FILE=""
LOG_FILE="${DRILL_LOG_FILE:-/var/log/itflow-restore-drill.log}"

print_help() {
    cat <<'HELP'
RivetMSP - restore drill for deploy/backup.sh archives (run as root)

  sudo /usr/local/lib/rivetmsp-deploy/restore_drill.sh --app-dir=<path> --passphrase-file=<path> [options]

Required:
  --app-dir=<path>           Webroot of the instance (contains config.php, cron/restore_drill.php).
  --passphrase-file=<path>   600-permission file holding the backup passphrase.
Options:
  --backup=<file>            Drill this archive instead of the newest in --dest.
  --dest=<dir>               Where the archives are. Default: <app-dir>/backups.
  --settings-key-file=<file> The backup-<db>-<ts>.settings-key file backup.sh wrote for this archive. Default: the file with the
                             same name next to the archive, if present. The drill checks that it matches the archive's manifest
                             fingerprint; without it the drill compares the manifest with this installation's current key.
  --php=<bin>                PHP CLI to use. Default: php.
The scoped drill_% database account must be set up first: see docs/RECOVERY_RUNBOOK.md.
HELP
}

for arg in "$@"; do
    case "${arg}" in
        --app-dir=*)         APP_DIR="${arg#*=}" ;;
        --passphrase-file=*) PASSPHRASE_FILE="${arg#*=}" ;;
        --backup=*)          BACKUP_FILE="${arg#*=}" ;;
        --dest=*)            DEST="${arg#*=}" ;;
        --php=*)             PHP_BIN="${arg#*=}" ;;
        --settings-key-file=*) KEY_FILE="${arg#*=}" ;;
        --help|-h)           print_help; exit 0 ;;
        *)                   print_help; die "Unknown option: ${arg}" ;;
    esac
done

require_root "$@"
require_trusted_tooling "${BASH_SOURCE[0]}"
[[ -n "${APP_DIR}" && -d "${APP_DIR}" && -f "${APP_DIR}/cron/restore_drill.php" ]] || die "--app-dir must be a RivetMSP webroot containing cron/restore_drill.php."
[[ -n "${PASSPHRASE_FILE}" && -f "${PASSPHRASE_FILE}" ]] || die "--passphrase-file is required and must exist."
pf_perm="$(stat -c '%a' "${PASSPHRASE_FILE}")"
[[ "${pf_perm: -2}" == "00" ]] || die "--passphrase-file has permissions ${pf_perm}; it must be owner-only (chmod 600)."
[[ -n "${DEST}" ]] || DEST="${APP_DIR}/backups"
# MSP-DS-34 (re-review RR1): resolve the web user from a root-controlled source BEFORE any work (and before drill_fail can run app code), so
# nothing below can ever fall through to running application PHP as root; no web user = loud refusal.
drill_owner="$(rivetmsp_web_user "${APP_DIR}")" || die "Refusing to run the restore drill: no non-root web user could be determined (see above)."

touch "${LOG_FILE}" 2>/dev/null && chmod 640 "${LOG_FILE}" && exec > >(tee -a "${LOG_FILE}") 2>&1 || warn "cannot write ${LOG_FILE}; logging to the terminal only"

# 1. which archive
if [[ -z "${BACKUP_FILE}" ]]; then
    BACKUP_FILE="$(find "${DEST}" -maxdepth 1 -type f -name 'backup-*.tar.gz.enc' -printf '%T@ %p\n' | sort -rn | head -n1 | cut -d' ' -f2-)"
fi
[[ -n "${BACKUP_FILE}" && -f "${BACKUP_FILE}" ]] || die "No backup-*.tar.gz.enc found in ${DEST}."
NAME="$(basename "${BACKUP_FILE}")"
MTIME="$(stat -c '%Y' "${BACKUP_FILE}")"
info "=== restore drill: ${NAME} ==="

drill_fail() {   # record "this archive cannot be restored" as the drill result and stop
    error "$1"
    run_app_php "${APP_DIR}" "${APP_DIR}/cron/restore_drill.php" --trigger=script --fail="$1" --source-name="${NAME}" || true
    exit 1
}

# 2. root's own copy of the archive, in a private directory (shredded by the shared EXIT trap). Everything below reads that copy: the name in
# DEST can be given to another file at any moment.
WORK="$(mktemp -d)"; chmod 700 "${WORK}"; register_tmpfile "${WORK}"
OWN="${WORK}/archive.enc"
copyerr="$(rivetmsp_safe_copy "${BACKUP_FILE}" "${OWN}" 2>&1)" || drill_fail "${NAME} was not copied for the drill: ${copyerr//"${OWN}"/the private copy}"

# checksum file
if [[ -e "${BACKUP_FILE}.sha256" || -L "${BACKUP_FILE}.sha256" ]]; then
    want="$(_rivetmsp_safe_read "${BACKUP_FILE}.sha256" any 0 | awk '{print $1}')" || drill_fail "${NAME}.sha256 is not a plain regular file (a symlink, FIFO or device was planted there)"
    got="$(sha256sum "${OWN}" | awk '{print $1}')"
    [[ "${want}" == "${got}" ]] || drill_fail "${NAME} does not match its .sha256 checksum file (the archive is damaged or was altered)"
    success "Checksum matches ${NAME}.sha256"
else
    warn "No ${NAME}.sha256 checksum file (archives from before the checksum step have none)."
fi

# 3. decrypt + unpack
COMBINED="${WORK}/combined.tar.gz"
# Same cipher as deploy/backup.sh / restore.sh: current archives use -iter 600000, archives from before that use openssl's default,
# so try the known sets in that order.
decrypted=0
for extra in "-iter 600000" ""; do
    # shellcheck disable=SC2086
    if openssl enc -d -aes-256-cbc -pbkdf2 ${extra} -in "${OWN}" -out "${COMBINED}" -pass file:"${PASSPHRASE_FILE}" 2>/dev/null \
        && tar -tzf "${COMBINED}" >/dev/null 2>&1; then
        decrypted=1; break
    fi
done
[[ "${decrypted}" -eq 1 ]] || drill_fail "${NAME} could not be decrypted and unpacked with the passphrase file (wrong passphrase, or a damaged archive)"
rm -f -- "${OWN}"
UNPACKED="${WORK}/unpacked"; mkdir -p "${UNPACKED}"
tar -xzf "${COMBINED}" -C "${UNPACKED}" --no-same-owner --no-same-permissions
shred -u "${COMBINED}" 2>/dev/null || rm -f "${COMBINED}"
success "Decrypted and unpacked."

# 4. the drill itself (PHP does the restore into the scratch database and every check)
# The settings key travels apart from the archive (backup-<db>-<ts>.settings-key, see backup.sh); use it when it is next to the archive.
# MSP-DS-34 (review R2): DEST is writable by the web user, so the auto-discovered sidecar is never read through a symlink or trusted unless it
# is a root-owned 0600 regular file; root works on a private copy made from the checked descriptor. An explicit --settings-key-file is the
# operator's own choice and is used as given.
if [[ -z "${KEY_FILE}" ]]; then
    cand="${BACKUP_FILE%.tar.gz.enc}.settings-key"
    key_rc=0; auto_key="$(mktemp)"; register_tmpfile "${auto_key}"
    key_why="$(copy_trusted_sidecar "${cand}" "${auto_key}" 2>&1)" || key_rc=$?
    case "${key_rc}" in
        0) KEY_FILE="${auto_key}" ;;
        2) : ;;
        *) refuse_untrusted_sidecar "${key_why}" ;;
    esac
fi
KEY_ARGS=()
if [[ -n "${KEY_FILE}" ]]; then
    [[ -f "${KEY_FILE}" ]] || die "--settings-key-file '${KEY_FILE}' does not exist."
    KEY_ARGS=(--settings-key-file="${KEY_FILE}")
fi
# MSP-DS-34: cron/restore_drill.php is app code the web user can change, so it runs as that user, never as root. It gets the unpacked
# archive (and the settings-key file, if any) to read.
chown -R "${drill_owner}" "${WORK}" 2>/dev/null || true
if [[ -n "${KEY_FILE}" ]]; then
    # Hand the web user a private copy (0400, deleted on exit) instead of loosening the original key file's mode.
    drill_key_copy="$(mktemp)"; register_tmpfile "${drill_key_copy}"
    install -m 0400 -o "${drill_owner}" "${KEY_FILE}" "${drill_key_copy}"
    KEY_ARGS=(--settings-key-file="${drill_key_copy}")
fi
set +e
run_app_php "${APP_DIR}" "${APP_DIR}/cron/restore_drill.php" --trigger=script --extracted-dir="${UNPACKED}" --source-name="${NAME}" --source-mtime="${MTIME}" "${KEY_ARGS[@]}"
rc=$?
set -e
exit "${rc}"
