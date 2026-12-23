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

# RivetMSP - one-time setup so the Update page can update the app safely (see deploy/web-update.sh). Run as root.
#
# As root, from a fresh download (docs/UPDATING.md, "Running the server tools as root"):
#   bash <fresh download>/deploy/install-web-update.sh --app-dir=/var/www/itflow.example.com --web-user=www-data \
#        (--passphrase-file=/root/backup.pass | --no-backup-confirmed)
#
# Copies deploy/ to /usr/local/lib/rivetmsp-deploy (root-owned, so the web user cannot edit what it is allowed to run), writes
# /etc/rivetmsp/web-update.conf, and installs ONE sudo rule: the web user may run web-update.sh and nothing else.

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"
require_root

APP_DIR=""; WEB_USER="www-data"; PASSPHRASE_FILE=""; NO_BACKUP=0
for arg in "$@"; do
    case "${arg}" in
        --app-dir=*) APP_DIR="${arg#*=}" ;;
        --web-user=*) WEB_USER="${arg#*=}" ;;
        --passphrase-file=*) PASSPHRASE_FILE="${arg#*=}" ;;
        --no-backup-confirmed) NO_BACKUP=1 ;;
        *) die "Unknown option: ${arg}" ;;
    esac
done
[[ "${APP_DIR}" == /* && -f "${APP_DIR}/scripts/update_cli.php" ]] || die "--app-dir must be an installed RivetMSP folder."
[[ "${WEB_USER}" =~ ^[a-z_][a-z0-9_-]{0,31}$ ]] || die "--web-user is not a valid user name."
id "${WEB_USER}" >/dev/null 2>&1 || die "User ${WEB_USER} does not exist."
DEST=/usr/local/lib/rivetmsp-deploy
RULE="/etc/sudoers.d/rivetmsp-web-update"
preflight_other_jobs "${WEB_USER}" "${APP_DIR}" || exit 1   # before anything changes, the sudo rule included
replace_released_web_rule "${RULE}" "${DEST}"
# Update App runs as the owner of the code and refuses a root or sudo-capable one, so do not set it up for such a layout.
require_unprivileged_owner "$(stat -c '%U' "${APP_DIR}/scripts/update_cli.php")"
if [[ -n "${PASSPHRASE_FILE}" ]]; then [[ -f "${PASSPHRASE_FILE}" ]] || die "Passphrase file not found."
elif [[ "${NO_BACKUP}" -ne 1 ]]; then die "Pass --passphrase-file=<path> or --no-backup-confirmed."; fi

install -d -m 0755 -o root -g root "${DEST}" /etc/rivetmsp
rm -rf "${DEST}.new"; cp -a "${SCRIPT_DIR}" "${DEST}.new"
chown -R root:root "${DEST}.new"
set_tooling_modes "${DEST}.new"
rm -rf "${DEST}"; mv "${DEST}.new" "${DEST}"

umask 022
{
    echo "APP_DIR=${APP_DIR}"
    echo "WEB_USER=${WEB_USER}"
    [[ -n "${PASSPHRASE_FILE}" ]] && echo "PASSPHRASE_FILE=${PASSPHRASE_FILE}"
    [[ "${NO_BACKUP}" -eq 1 ]] && echo "NO_BACKUP_CONFIRMED=1"
} > /etc/rivetmsp/web-update.conf
chown root:root /etc/rivetmsp/web-update.conf; chmod 0644 /etc/rivetmsp/web-update.conf
write_web_user_conf "${WEB_USER}"   # MSP-DS-34 RR1: the root-controlled source of the account the tooling drops app code to

TMP="$(mktemp)"
web_update_rule_text "${WEB_USER}" "${DEST}" > "${TMP}"
visudo -cf "${TMP}" >/dev/null || { rm -f "${TMP}"; die "The generated sudoers rule did not validate; nothing installed."; }
install -m 0440 -o root -g root "${TMP}" "${RULE}"; rm -f "${TMP}"
repoint_backup_units "${DEST}" 1   # scheduled backups must run this copy too
success "Installed ${DEST}, /etc/rivetmsp/web-update.conf and ${RULE}. Administration > Update > Update App now runs through it."
report_other_jobs
