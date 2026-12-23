#!/usr/bin/env bash
# RivetMSP: install a root-owned copy of the privileged deploy tooling (MSP-DS-34; same design as RivetIT IT-DS-28).
#
# backup.sh, restore*.sh, restore_drill.sh and update.sh run as root. Run from the application tree (owned by the web user) they would
# execute code the web user can rewrite, so they now refuse to. This copies deploy/ to /usr/local/lib/rivetmsp-deploy as root:root,
# read-only for everyone else (the same directory install-web-update.sh uses); run the tools, and point the systemd units, from there.
# Re-run after every update of deploy/.
#
# As root, from a fresh download (docs/UPDATING.md, "Running the server tools as root"):
#   bash <fresh download>/deploy/install-trusted-tooling.sh [--dest=/usr/local/lib/rivetmsp-deploy] [--web-user=www-data]
# The backup and restore-drill units this product installed are pointed at the copy (--no-repoint-units: leave them).
#
#   bash <fresh download>/deploy/install-trusted-tooling.sh [--no-repoint-units]
# --web-user records the account application code is dropped to (root-owned /etc/rivetmsp/web-user.conf); without it an existing file is kept.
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
DEST="/usr/local/lib/rivetmsp-deploy"; WEB_USER=""; REPOINT=1
for a in "$@"; do case "$a" in --dest=*) DEST="${a#*=}" ;; --web-user=*) WEB_USER="${a#*=}" ;; --no-repoint-units) REPOINT=0 ;; -h|--help) sed -n 2,13p "$0"; exit 0 ;; *) echo "unknown option: $a" >&2; exit 2 ;; esac; done
[[ "${EUID}" -eq 0 || "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" ]] || { echo "Run as root." >&2; exit 1; }
SRC="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SRC}/lib/common.sh"
[[ ! -L "${SRC}" ]] || { echo "refusing: source is a symlink" >&2; exit 1; }
PARENT="$(dirname "${DEST}")"
# before anything changes: which jobs will be switched off (a second installation under another account)
if (( REPOINT )); then
    will_be="${WEB_USER}"; [[ -n "${will_be}" ]] || will_be="$(rivetmsp_web_user "" 2>/dev/null)" || will_be=""
    preflight_other_jobs "${will_be}" || exit 1
fi
install -d -m 0755 "${PARENT}"
rm -rf "${DEST}.new"
install -d -m 0755 "${DEST}.new"
( cd "${SRC}" && find . -type f ! -path './stress/*' ! -name '*.md' -print0 | while IFS= read -r -d '' f; do
    install -d -m 0755 "${DEST}.new/$(dirname "$f")"
    case "$f" in *.sh|*.py) m=0755 ;; *) m=0644 ;; esac
    install -m "$m" -- "$f" "${DEST}.new/$f"
  done )
if [[ "${EUID}" -eq 0 ]]; then chown -R root:root "${DEST}.new"; fi
rm -rf "${DEST}.old"; [[ -d "${DEST}" ]] && mv "${DEST}" "${DEST}.old"
mv "${DEST}.new" "${DEST}"; rm -rf "${DEST}.old"
if [[ -n "${WEB_USER}" ]]; then
    [[ "${WEB_USER}" =~ ^[a-z_][a-z0-9_-]{0,31}$ && "${WEB_USER}" != "root" ]] || { echo "refusing: --web-user is not a usable account name" >&2; exit 1; }
    ETC="${RIVETMSP_ETC_DIR:-/etc/rivetmsp}"
    install -d -m 0755 "${ETC}"
    printf 'WEB_USER=%s\n' "${WEB_USER}" > "${ETC}/web-user.conf.new"; chmod 0644 "${ETC}/web-user.conf.new"
    if [[ "${EUID}" -eq 0 ]]; then chown root:root "${ETC}/web-user.conf.new"; fi
    mv -fT "${ETC}/web-user.conf.new" "${ETC}/web-user.conf"
fi
echo "Installed root-owned tooling in ${DEST}. Run e.g. sudo ${DEST}/backup.sh --app-dir=<app> ..."
if (( REPOINT )); then
    have_user=0
    ( rivetmsp_web_user "" ) >/dev/null 2>&1 && have_user=1
    repoint_backup_units "${DEST}" "${have_user}" || exit 1
    report_other_jobs
fi
