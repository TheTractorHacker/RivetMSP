#!/usr/bin/env bash
# RivetMSP deployment tooling — shared helper library.
#
# Sourced (never executed directly) by deploy/install.sh and by the other
# deploy/*.sh scripts in this directory (e.g. deploy/harden.sh,
# deploy/update.sh, deploy/backup.sh, deploy/restore.sh). Function names/
# signatures here are a shared interface across those scripts — keep them
# stable and generic rather than tailoring them to any one script's needs.
#
# Usage from a caller:
#   SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
#   # shellcheck source=./lib/common.sh
#   source "${SCRIPT_DIR}/lib/common.sh"

set -euo pipefail

# ---------------------------------------------------------------------------
# Output helpers
# ---------------------------------------------------------------------------
# Colored only when stderr is an actual terminal that claims 8+ colors —
# never emit raw escape codes into a redirected log file (e.g. install.sh's
# `exec > >(tee -a /var/log/itflow-install.log)`), where they'd just show up
# as literal "\033[..." noise.
if [[ -t 2 ]] && command -v tput >/dev/null 2>&1 && [[ "$(tput colors 2>/dev/null || echo 0)" -ge 8 ]]; then
    C_RED=$'\033[0;31m'
    C_GREEN=$'\033[0;32m'
    C_YELLOW=$'\033[0;33m'
    C_BLUE=$'\033[0;34m'
    C_BOLD=$'\033[1m'
    C_RESET=$'\033[0m'
else
    C_RED=""; C_GREEN=""; C_YELLOW=""; C_BLUE=""; C_BOLD=""; C_RESET=""
fi

_ts() { date '+%Y-%m-%d %H:%M:%S'; }

# log(): plain, uncolored step marker. Used for routine narration that other
# tooling (e.g. a CI log scraper) might grep for without ANSI codes in the way.
log() {
    printf '%s [%s]\n' "$(_ts)" "$*"
}

# info()/warn()/error(): colored, leveled output. warn/error go to stderr so
# a caller can separate them from stdout even when both are also being
# tee'd to the same logfile.
info() {
    printf '%s %s[INFO]%s %s\n' "$(_ts)" "${C_BLUE}" "${C_RESET}" "$*"
}

success() {
    printf '%s %s[ OK ]%s %s\n' "$(_ts)" "${C_GREEN}" "${C_RESET}" "$*"
}

warn() {
    printf '%s %s[WARN]%s %s\n' "$(_ts)" "${C_YELLOW}" "${C_RESET}" "$*" >&2
}

error() {
    printf '%s %s[FAIL]%s %s\n' "$(_ts)" "${C_RED}" "${C_RESET}" "$*" >&2
}

# die(): print an error and exit non-zero. The one and only way scripts
# using this library should abort on a fatal condition.
die() {
    error "$*"
    exit 1
}

# announce(): for invasive/hard-to-reverse steps (service restarts, ufw
# enable, cert issuance, destructive file writes). Prints what is ABOUT to
# happen, distinctly from routine info(), before the caller does it.
announce() {
    printf '%s %s%s[ACTION]%s %s\n' "$(_ts)" "${C_BOLD}" "${C_YELLOW}" "${C_RESET}" "$*"
}

# ---------------------------------------------------------------------------
# Environment / privilege checks
# ---------------------------------------------------------------------------

# require_root(): dies with a clear, actionable message if not running as
# EUID 0. Every script in deploy/ that touches system packages, /etc, or
# service state should call this before doing anything else.
require_root() {
    if [[ "${EUID}" -ne 0 ]]; then
        die "This script must be run as root. Re-run with: sudo /usr/local/lib/rivetmsp-deploy/$(basename -- "$0") $*"
    fi
}

# detect_os(): dies cleanly on anything that isn't a Debian/Ubuntu apt-based
# system — that's the only target this tooling supports in v1. On success,
# exports OS_ID / OS_VERSION_ID / OS_CODENAME / OS_PRETTY_NAME for callers
# that want to branch on specifics (e.g. Ubuntu 24.04 "noble").
detect_os() {
    if [[ ! -r /etc/os-release ]]; then
        die "Cannot detect the operating system (/etc/os-release missing). This installer only supports Debian/Ubuntu (apt-based) systems."
    fi

    # shellcheck disable=SC1091
    . /etc/os-release

    local id="${ID:-}"
    local id_like="${ID_LIKE:-}"
    if [[ "${id}" != "ubuntu" && "${id}" != "debian" && "${id_like}" != *debian* && "${id_like}" != *ubuntu* ]]; then
        die "Unsupported OS '${PRETTY_NAME:-$id}'. This installer only supports Debian/Ubuntu (apt-based) systems."
    fi

    if ! command -v apt-get >/dev/null 2>&1; then
        die "apt-get not found. This installer requires an apt-based system."
    fi

    OS_ID="${id}"
    OS_VERSION_ID="${VERSION_ID:-}"
    OS_CODENAME="${VERSION_CODENAME:-}"
    OS_PRETTY_NAME="${PRETTY_NAME:-$id}"
    export OS_ID OS_VERSION_ID OS_CODENAME OS_PRETTY_NAME

    info "Detected OS: ${OS_PRETTY_NAME}"
}

# ---------------------------------------------------------------------------
# Secrets
# ---------------------------------------------------------------------------

# gen_secret([length]): a random secret safe to drop into shell command
# lines, my.cnf/ini files, or URLs without quoting gymnastics — alphanumeric
# only, so '/', '+', '=' (base64's non-alnum characters) can never land in
# it. Loops rather than a single truncated call so the result always has the
# requested length even after stripping. Default length is 32.
gen_secret() {
    local length="${1:-32}"
    local secret=""
    while [[ "${#secret}" -lt "${length}" ]]; do
        secret+="$(openssl rand -base64 48 | tr -dc 'A-Za-z0-9')"
    done
    printf '%s' "${secret:0:${length}}"
}

# ---------------------------------------------------------------------------
# Package / service state
# ---------------------------------------------------------------------------

# package_installed(name): true if a .deb package is installed (any state
# short of fully-installed, e.g. "half-configured", counts as NOT installed
# so callers re-attempt installation rather than trusting a broken package).
package_installed() {
    local status
    status="$(dpkg-query -W -f='${Status}' "$1" 2>/dev/null || true)"
    [[ "${status}" == "install ok installed" ]]
}

# service_is_active(name): true if a systemd unit is currently active.
service_is_active() {
    systemctl is-active --quiet "$1" 2>/dev/null
}

# command_exists(name): thin wrapper kept for readability at call sites.
# db_account_reusable APP_DIR NAME [CONFIG_GLOB]: before install.sh gives an EXISTING database or user NAME a new password (a re-run after
# a failure), make sure nothing else uses them: no other instance's config.php names them, the account has no rights anywhere else and no
# open connection, and the database is empty. Stops with the reason; changes nothing. NAME is [a-z0-9_] only.
db_account_reusable() {
    local app="$1" name="$2" glob="${3:-/var/www/*/config.php}" f grants line scope
    # shellcheck disable=SC2086
    for f in ${glob}; do
        [[ -f "${f}" && "${f%/config.php}" != "${app%/}" ]] || continue
        if grep -qE "^[[:space:]]*\\\$(dbusername|database)[[:space:]]*=[[:space:]]*['\"]${name}['\"]" "${f}"; then
            die "The database or user '${name}' is used by ${f}. Pick another with --db-name; nothing was changed."
        fi
    done
    grants="$(mysql -u root -N -r -e "SHOW GRANTS FOR '${name}'@'localhost'" 2>/dev/null || true)"
    while IFS= read -r line; do
        [[ "${line}" == "GRANT "* && "${line}" != "GRANT USAGE ON *.*"* ]] || continue
        scope="${line#* ON }"; scope="${scope%% TO *}"; scope="${scope//\\/}"
        [[ "${scope}" == "\`${name}\`."* ]] || die "The database user '${name}' already exists with rights beyond '${name}' (${line%% IDENTIFIED*}), so another application may use it. Pick another --db-name, or remove that user yourself; nothing was changed."
    done <<<"${grants}"
    [[ "$(mysql -u root -N -e "SELECT COUNT(*) FROM information_schema.processlist WHERE user = '${name}'")" == 0 ]] \
        || die "The database user '${name}' has open connections, so something is using it. Stop that first, or pick another --db-name; nothing was changed."
    [[ "$(mysql -u root -N -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${name}'")" == 0 ]] \
        || die "The database '${name}' already has tables but ${app} has no config.php, so it may hold data. Pick another --db-name, or drop it yourself if it is a failed install's leftover; nothing was changed."
}

# nginx_snippet_shared_move SNIPPET PHP_VERSION VHOST_DIR OWN_DOMAIN: the sites that would move to PHP_VERSION if the shared locations
# snippet (which names one PHP-FPM socket) were replaced. Prints nothing when no other site is affected.
nginx_snippet_shared_move() {
    local snippet="$1" version="$2" dir="$3" own="$4" f
    [[ -f "${snippet}" ]] || return 0
    grep -E '^[[:space:]]*fastcgi_pass[[:space:]]+unix:' "${snippet}" | grep -qvF "php${version}-fpm.sock" || return 0
    for f in "${dir}"/*; do
        [[ -f "${f}" && "${f##*/}" != "${own}.conf" ]] || continue
        if grep -qE '^[[:space:]]*include[[:space:]].*itflow-locations\.conf' "${f}"; then printf '%s\n' "${f##*/}"; fi
    done
}

# php_fpm_unit(): print the name of the active PHP-FPM systemd unit, or nothing (exit 1) when none is active. A source-built PHP
# (this project's servers run /opt/php-8.5.12) installs php<full version>-fpm, apt installs php<major.minor>-fpm, so try the full
# version first. PHP_FPM_UNIT_CANDIDATES (space separated) overrides the list; tests use it with a stubbed systemctl.
php_fpm_unit() {
    local cands u
    if [[ -n "${PHP_FPM_UNIT_CANDIDATES:-}" ]]; then
        cands="${PHP_FPM_UNIT_CANDIDATES}"
    else
        local full mm
        full="$(php -r 'echo PHP_VERSION;' 2>/dev/null | sed -E 's/^([0-9]+\.[0-9]+\.[0-9]+).*/\1/')" || full=""
        mm="$(php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null)" || mm=""
        cands=""
        [[ -n "${full}" ]] && cands="php${full}-fpm"
        [[ -n "${mm}" ]] && cands="${cands} php${mm}-fpm"
    fi
    for u in ${cands}; do
        if service_is_active "${u}"; then
            printf '%s\n' "${u}"
            return 0
        fi
    done
    return 1
}

command_exists() {
    command -v "$1" >/dev/null 2>&1
}

# ---------------------------------------------------------------------------
# Application config (config.php)
# ---------------------------------------------------------------------------

# read_app_config(app_dir): populates DB_HOST/DB_USER/DB_PASS/DB_NAME/
# INSTALLATION_ID/SETTINGS_ENC_KEY by shelling out to `php -r` with a small
# trusted snippet that requires app_dir/config.php and echoes the values it
# defines. Shared by backup.sh (to capture INSTALLATION_ID/SETTINGS_ENC_KEY
# into its backup manifest) and restore.sh (to find the target database and
# re-apply the encryption key). SETTINGS_ENC_KEY is empty only on an
# instance set up before the key existed: setup (web and scripts/setup_cli.php)
# now generates $config_settings_enc_key, deploy/update.sh adds one to an older
# instance, and encryptSetting() fails closed without it (it no longer stores a
# secret in cleartext). Captured and restored so a restore onto a fresh box
# keeps every wrapped secret readable. Deliberately NOT parsed out of config.php with
# grep/sed (its values go through var_export(), so they can contain escaped
# quotes, unicode, etc. — a text-munging parse would be fragile) and
# deliberately NOT eval'd as arbitrary PHP from an untrusted source —
# config.php is a trusted local file this same install already wrote, so
# requiring it here carries no more risk than the app's own every-request
# bootstrap already does.
# ---------------------------------------------------------------------------
# Root must not run code the web user can rewrite (MSP-DS-34; same design as RivetIT IT-DS-28)
# ---------------------------------------------------------------------------
# rivetmsp_path_trusted PATH: succeeds only when PATH, what it resolves to and every parent directory are owned by root and not writable
# by group or others. Prints why on failure. (Test hook: RIVETMSP_TRUST_TEST_NONROOT=1 lets a non-root test name another trusted owner via
# RIVETMSP_TRUST_UID and a stop directory via RIVETMSP_TRUST_STOP.)
rivetmsp_path_trusted() {
    local p="$1" want=0 stop="/" q d u m
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 ]]; then want="${RIVETMSP_TRUST_UID:-0}"; stop="${RIVETMSP_TRUST_STOP:-/}"; fi
    [[ "${p}" == /* ]] || { echo "not an absolute path: ${p}"; return 1; }
    for q in "${p}" "$(readlink -f -- "${p}" 2>/dev/null || echo "${p}")"; do
        [[ -e "${q}" ]] || { echo "missing: ${q}"; return 1; }
        d="${q}"
        while :; do
            read -r u m < <(stat -c '%u %a' -- "${d}")
            [[ "${u}" == "${want}" ]] || { echo "${d} is not owned by root"; return 1; }
            if (( (8#${m} & 8#022) != 0 )); then echo "${d} is writable by group or others (mode ${m})"; return 1; fi
            [[ "${d}" == "/" || "${d}" == "${stop}" ]] && break
            d="$(dirname -- "${d}")"
        done
    done
    return 0
}

# apply_real_ip_block <rendered-vhost-file> <comma-separated proxy addresses/CIDRs>: MSP-DS-158. Replaces the template's
# "# __REAL_IP_BLOCK__" line with nginx real_ip directives so REMOTE_ADDR (and limit_req) see the visitor, not the reverse proxy. With an empty
# list the line is dropped and a warning explains the consequence. Dies on anything that is not an IPv4/IPv6 address or CIDR.
apply_real_ip_block() {
    local file="$1" list="${2:-}" item lines="" n=0
    local IFS=','
    for item in ${list}; do
        item="${item//[[:space:]]/}"
        [[ -z "${item}" ]] && continue
        [[ "${item}" =~ ^[0-9]{1,3}(\.[0-9]{1,3}){3}(/[0-9]{1,2})?$ || "${item}" =~ ^[0-9A-Fa-f:]+(/[0-9]{1,3})?$ ]] \
            || die "--trusted-proxy '${item}' is not an IPv4/IPv6 address or CIDR."
        lines+="    set_real_ip_from ${item};"$'\n'
        n=$((n + 1))
    done
    unset IFS
    if [[ "${n}" -eq 0 ]]; then
        sed -i '/# __REAL_IP_BLOCK__/d' "${file}"
        warn "Proxy mode without --trusted-proxy: every visitor will appear to come from the reverse proxy, so one visitor's failed logins can lock everyone out. Re-run with --trusted-proxy=<proxy address/CIDR>."
        return 0
    fi
    lines+="    real_ip_header X-Forwarded-For;"$'\n'"    real_ip_recursive on;"
    local tmp; tmp="$(mktemp)"
    awk -v block="${lines}" '/# __REAL_IP_BLOCK__/ { print block; next } { print }' "${file}" > "${tmp}" && cat "${tmp}" > "${file}"
    rm -f "${tmp}"
}

# _unit_scripts <file>: the backup and restore-drill scripts a unit or cron file runs (commented lines ignored).
_unit_scripts() { sed -E '/^[[:space:]]*#/d' -- "$1" 2>/dev/null | grep -oE '/[^[:space:]"'\'']*/(backup|restore_drill)\.sh' || true; }

# units_from_app_folder <app dir>: unit, drop-in and /etc/cron.d files that run a backup script of this installation from its own folder.
units_from_app_folder() {
    local app="${1%/}" dir="/etc/systemd/system" cron="/etc/cron.d" f
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 ]]; then dir="${RIVETMSP_UNIT_DIR:-${dir}}"; cron="${RIVETMSP_CRON_DIR:-/nonexistent}"; fi
    for f in "${dir}"/*.service "${dir}"/*.service.d/*.conf "${cron}"/*; do
        [[ -f "${f}" ]] || continue
        if _unit_scripts "${f}" | grep -qF -e "${app}/deploy/"; then printf '%s\n' "${f}"; fi
    done
}

# warn_units_from_app <app dir>: the last thing update.sh says when a scheduled backup would not run.
warn_units_from_app() {
    local found
    found="$(units_from_app_folder "$1")"
    [[ -n "${found}" ]] || return 0
    warn "SCHEDULED BACKUPS WILL NOT RUN: these still run a backup script from the application folder: $(printf '%s' "${found}" | tr '\n' ' ')"
    warn "Refresh the installed tools now: docs/UPDATING.md, \"Scheduled backups after an update\"."
}

# _other_account_job <unit's ExecStart line> <recorded web user> <number of app folders> <Update App folder>: prints "folder<TAB>owner" when the
# job belongs to a second installation under another account. Needs "shape" from the caller.
_other_account_job() {
    local old="$1" web="$2" folders="$3" helper="$4" target owner group
    target="$(sed -n -E "s/.*--app-dir=[\"']?([^\"' ]+).*/\1/p" <<< "${old}")"
    [[ -n "${target}" ]] || target="$(sed -n -E "s#${shape}.*#\1#p" <<< "${old}")"
    target="${target%/}"
    [[ -n "${web}" && -f "${target}/config.php" ]] || return 1
    (( folders > 1 )) || [[ -n "${helper}" && "${helper}" != "${target}" ]] || return 1
    read -r owner group < <(stat -L -c '%U %G' -- "${target}/config.php")
    [[ "${owner}" != "${web}" && "${owner}" != "root" && "${group}" != "$(id -gn -- "${web}" 2>/dev/null)" ]] || return 1
    printf '%s\t%s\n' "${target}" "${owner}"
}

# report_other_jobs: the installers print this LAST, so nobody misses that a job makes no backup.
report_other_jobs() {
    local line
    for line in "${REFUSED_JOBS[@]:-}"; do
        [[ -z "${line}" ]] || warn "NO backup is made for ${line%%|*}: ${line#*|} is switched off (another account than the recorded web user). Run both installations under the same account, then run this installer again."
    done
}

# _backup_job_context: sets the caller's dir, shape, helper, folders_all and units (the backup jobs this product installed).
_backup_job_context() {
    local etc=/etc/rivetmsp f
    dir="/etc/systemd/system"
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 ]]; then dir="${RIVETMSP_UNIT_DIR:-${dir}}"; etc="${RIVETMSP_ETC_DIR:-${etc}}"; fi
    shape='^ExecStart=/usr/bin/env bash (/[^[:space:]]+)/deploy/(backup|restore_drill)\.sh([[:space:]]|$)'
    helper=""
    [[ ! -f "${etc}/web-update.conf" ]] || helper="$(sed -n -E "s/^APP_DIR=[\"']?([^\"']*[^\"'\/])\/?[\"']?$/\1/p" "${etc}/web-update.conf" | head -n 1)"
    units=()
    for f in "${dir}"/rivetmsp-backup-*.service "${dir}"/rivetmsp-restore-drill-*.service "${dir}"/itflow-backup*.service "${dir}"/itflow-restore-drill*.service; do
        [[ -f "${f}" && ! -L "${f}" ]] && grep -q '^Description=RivetMSP ' "${f}" && units+=("${f}")
    done
    # A second installation is one when the jobs name more than one folder, or Update App is on record for another one. A switched-off
    # job no longer names its folder; its saved copy does.
    folders_all="$(for f in "${units[@]:-}"; do
        [[ -z "${f}" ]] || cat -- "${f}" "${f}.before-refuse" 2>/dev/null | sed -n -E "s/^ExecStart=.*--app-dir=[\"']?([^\"' ]+).*/\1/p"
    done | sed 's#/$##' | sort -u | grep -c . || true)"
}

# preflight_other_jobs <web user that will be on record>: called BEFORE an installer changes anything. Says which jobs it will switch off;
# at a terminal the person can stop the whole installer. There is no way to keep such a job running.
preflight_other_jobs() {
    local web="$1" helper_will_be="${2:-}" dir shape helper folders_all f old job answer unsafe=0
    local -a units=() found=()
    _backup_job_context
    [[ -z "${helper_will_be}" ]] || helper="${helper_will_be%/}"
    if [[ -z "${web}" ]]; then
        # with no web user on record nothing can be decided: change nothing at all
        for f in "${units[@]:-}"; do
            [[ -n "${f}" ]] && grep -qE "${shape}" "${f}" || continue
            warn "UNSAFE, nothing was changed: ${f} runs a script from the application folder as root and no web user is recorded. Run this installer again with --web-user=www-data (the account PHP runs as)."
            unsafe=1
        done
        return "${unsafe}"
    fi
    for f in "${units[@]:-}"; do
        [[ -n "${f}" ]] || continue
        old="$(grep -E "${shape}" "${f}" | head -n 1)" || continue
        job="$(_other_account_job "${old}" "${web}" "${folders_all}" "${helper}")" || continue
        found+=("${f}|${job%%$'\t'*}")
        warn "${f} will be SWITCHED OFF: ${job%%$'\t'*}/config.php belongs to ${job#*$'\t'}, but the web user is ${web}. The installed tools serve one web account per server, and this job runs as root a script that ${job#*$'\t'} can edit. There will be NO scheduled backup for ${job%%$'\t'*} until both use one account."
    done
    (( ${#found[@]} )) || return 0
    if [[ -t 0 && "${RIVETMSP_NONINTERACTIVE:-0}" != 1 ]]; then
        read -r -p "Continue? Answering n stops the installer and changes nothing. [Y/n] " answer
        if [[ "${answer}" == [nN]* ]]; then
            for f in "${found[@]}"; do warn "UNSAFE, nothing was changed: ${f%%|*} runs a script from ${f#*|} as root, which that account can edit."; done
            return 1
        fi
    fi
    return 0
}

# repoint_backup_units <tooling folder> <1: a web user is on record>: point the backup and restore-drill units THIS product installed
# (name, RivetMSP description and the shipped ExecStart form) at the root-owned copy. Only that one path changes: options, other lines and
# drop-ins are kept. Anything else that runs those scripts is named, not edited. Returns 1 when a unit needs it but no web user is recorded
# (the script would then refuse to report or read the database).
repoint_backup_units() {
    local dest="$1" have_user="$2" dir shape f old new changed=0 apps=" " web="" other=" " helper="" folders_all job target owner d
    local -a units=()
    REFUSED_JOBS=()
    [[ "${have_user}" != 1 ]] || web="$(rivetmsp_web_user "" 2>/dev/null)" || web=""
    _backup_job_context
    # A switched-off job comes back only when both accounts are known, usable and equal.
    for f in "${units[@]:-}"; do
        [[ -n "${f}" && -f "${f}.before-refuse" && ! -L "${f}.before-refuse" ]] && grep -q '^ExecStart=.*RivetMSP: not run\.' "${f}" || continue
        target="$(sed -n -E "s/^ExecStart=.*--app-dir=[\"']?([^\"' ]+).*/\1/p" "${f}.before-refuse" | head -n 1)"; target="${target%/}"
        owner=""; [[ -z "${target}" || ! -f "${target}/config.php" ]] || owner="$(stat -c '%U' -- "${target}/config.php")"
        if [[ -n "${web}" && "${owner}" == "${web}" ]]; then
            cp -- "${f}.before-refuse" "${f}" && chmod 0644 "${f}" && rm -f -- "${f}.before-refuse"
            for d in "${f}".d/*.conf.before-refuse; do [[ ! -f "${d}" ]] || mv -f -- "${d}" "${d%.before-refuse}"; done
            info "Restored ${f}"; changed=1
        else
            REFUSED_JOBS+=("${target}|${f}")
        fi
    done
    for f in "${units[@]:-}"; do
        [[ -n "${f}" ]] || continue
        old="$(grep -E "${shape}" "${f}" | head -n 1)" || continue
        [[ -n "${old}" ]] || continue
        [[ "${old}" =~ ${shape} && "${BASH_REMATCH[1]}" != "${dest}" ]] && apps+="${BASH_REMATCH[1]} "
        if [[ "${have_user}" != 1 ]]; then
            warn "${f} still runs a script from the application folder. NOT changed: no web user is recorded. Run this installer again with --web-user=www-data (the account PHP runs as)."
            return 1
        fi
        # A job of a second installation under another account is made to refuse: it may neither run the installed tools as the wrong user
        # nor keep running, as root, a script that account can edit. Every other Exec line and drop-in is set aside with it.
        if job="$(_other_account_job "${old}" "${web}" "${folders_all}" "${helper}")"; then
            target="${job%%$'\t'*}"; other+="${f} "
            local safe="${target//[^A-Za-z0-9._\/-]/_}"
            # override files first, then the unit, then a check: "switched off" is only said when nothing can run the script any more
            local broke="UNSAFE: ${f} could NOT be switched off, so it may still run a script from ${target} as root, which another account can edit. Fix the cause shown above and run this installer again."
            for d in "${f}".d/*.conf; do
                if [[ -f "${d}" ]] && grep -qE '^[[:space:]]*Exec' "${d}"; then mv -f -- "${d}" "${d}.before-refuse" || die "${broke}"; fi
            done
            install -m 0600 -- "${f}" "${f}.before-refuse" || die "${broke}"
            [[ ! -e "${f}.new" || -f "${f}.new" ]] || die "${broke}"
            awk -v new="ExecStart=/usr/bin/env bash -c 'echo \"RivetMSP: not run. ${safe} belongs to another account than the recorded web user, so no backup is made. Use one account for both installations, then run the installer again. See docs/UPDATING.md.\" >&2; exit 1'" \
                '/^[[:space:]]*Exec[A-Za-z]*[[:space:]]*=/ { print "# was: " $0; if (!done && $0 ~ /^ExecStart=/) { print new; done = 1 } next } { print }' "${f}" > "${f}.new" || die "${broke}"
            { chmod 0644 "${f}.new" && mv -fT -- "${f}.new" "${f}"; } || die "${broke}"
            grep -q '^ExecStart=.*RivetMSP: not run\.' "${f}" && [[ "$(grep -cE '^[[:space:]]*Exec' "${f}")" == 1 ]] || die "${broke}"
            ! grep -qsE '^[[:space:]]*Exec' "${f}".d/*.conf || die "${broke}"
            if [[ "${EUID}" -eq 0 ]] && command -v systemctl >/dev/null 2>&1; then systemctl daemon-reload || die "${broke}"; fi
            warn "${f} is switched off: NO scheduled backup is made for ${target}."
            REFUSED_JOBS+=("${target}|${f}"); changed=1
            continue
        fi
        sed -i -E "s#${shape}#ExecStart=/usr/bin/env bash ${dest}/\2.sh\3#" "${f}"
        new="$(grep '^ExecStart=' "${f}" | head -n 1)"
        info "Repointed ${f}"
        info "  was: ${old}"
        info "  now: ${new}"
        changed=1
    done
    if (( changed )) && [[ "${EUID}" -eq 0 ]] && command -v systemctl >/dev/null 2>&1; then
        systemctl daemon-reload
        info "Reloaded systemd."
    fi
    # What is left was not installed by this product, or a drop-in overrides the command: named for the administrator, not edited. Only
    # for RivetMSP folders, so another product's jobs on the same server are not mentioned.
    local s app left=""
    for f in "${dir}"/*.service "${dir}"/*.service.d/*.conf; do
        [[ -f "${f}" && "${other}" != *" ${f} "* ]] || continue
        while IFS= read -r s; do
            [[ "${s}" == */deploy/*.sh && "${s}" != "${dest}/"* ]] || continue
            app="${s%/deploy/*}"
            [[ "${apps}" == *" ${app} "* || -d "${app}/src/Recovery" ]] || continue
            left+="${f} "
            break
        done < <(_unit_scripts "${f}")
    done
    [[ -z "${left}" ]] || warn "Not changed, because this product did not write these lines: ${left}- change the script path to ${dest}/ by hand."
    return 0
}

# report_refused_backup <app dir> <message>: record a refused run so the application shows and mails it. Installs up to v26.10.53 have no
# web-user record yet; www-data, when it is an ordinary account, is then used for this report only. It can already change that code, so
# running it as www-data gives nothing away.
report_refused_backup() {
    local app="$1" msg="$2" user
    user="$(rivetmsp_web_user "${app}" 2>/dev/null)" || user=""
    if [[ -z "${user}" ]] && id www-data >/dev/null 2>&1 && ! _rivetmsp_user_privileged www-data; then user=www-data; fi
    [[ -n "${user}" ]] || return 0
    local -a cmd=("${PHP_BIN:-php}" "${app}/deploy/lib/backup_status.php" --app-dir="${app}" --ok=0 --started="$(date +%s)" --error="${msg}")
    if _rivetmsp_root_mode; then ( cd / && as_web_user "${user}" "${cmd[@]}" ); else ( cd / && "${cmd[@]}" ); fi
}

# require_trusted_tooling <calling-script>: refuse to run privileged tooling (backup, restore, restore drill, update) from a tree the web
# user can write, because that user could replace common.sh or the script itself and become root at the next timer run. The refusal is
# loud: non-zero exit, a syslog entry, and (best effort, as the web user) a failed-backup report the application shows to administrators.
# Install the root-owned copy with deploy/install-trusted-tooling.sh and run (and point the systemd units at) that copy.
# RIVETMSP_ALLOW_UNTRUSTED_TOOLING=1 overrides, for an operator who reviewed the tree; the shipped units never set it.
require_trusted_tooling() {
    local caller="${1:-}" lib why f msg
    lib="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    for f in "${lib}/common.sh" "${caller}"; do
        [[ -n "${f}" ]] || continue
        [[ "${f}" == /* ]] || f="$(cd "$(dirname "${f}")" && pwd)/$(basename "${f}")"
        if ! why="$(rivetmsp_path_trusted "${f}")"; then
            if [[ "${RIVETMSP_ALLOW_UNTRUSTED_TOOLING:-}" == "1" ]]; then
                warn "Running although the tooling is not root-protected (${why}); RIVETMSP_ALLOW_UNTRUSTED_TOOLING=1 was set."
                return 0
            fi
            msg="Refusing to run as root from a tree the web user can modify (${why}). Refresh the installed tools from a fresh download: docs/UPDATING.md, \"Scheduled backups after an update\". That installer points the scheduled jobs at /usr/local/lib/rivetmsp-deploy."
            logger -t rivetmsp-deploy -p user.crit "${msg}" 2>/dev/null || true
            if [[ -n "${APP_DIR:-}" && -f "${APP_DIR}/deploy/lib/backup_status.php" ]]; then
                # subshell: with no resolvable web user run_app_php dies, and that must not pre-empt the refusal below
                ( report_refused_backup "${APP_DIR}" "${msg}" ) >/dev/null 2>&1 || true
            fi
            die "${msg}"
        fi
    done
    return 0
}

# _rivetmsp_safe_read SRC MODE [WANT_UID]: MSP-DS-34 (re-review RR3). Writes the content of one file from a web-writable directory to stdout,
# or refuses. The order matters: lstat the PATH first and refuse everything that is not a plain regular file (symlink, FIFO, device node,
# directory, socket) BEFORE any open(), so a planted FIFO can never block root and a symlink can never make root open /dev/watchdog or a
# secret. Only then open with O_RDONLY|O_NOFOLLOW|O_NONBLOCK (a file swapped for a symlink fails, one swapped for a FIFO opens without
# blocking and fails the next check), fstat the DESCRIPTOR and require the same device:inode, a regular file and a single hard link
# (re-checked on the open file, so a swap to a hard link after the first look is caught), and read at most 64 KiB from that descriptor.
# MODE strict: owner uid WANT_UID and no group/other permission bits (the settings-key sidecar). MODE any: any owner or mode (the web
# user's own scratch file whose content root copies to its own file). Exit 0 content written; 1 refused (reason on stderr); 2 absent.
# Needs perl (perl-base is Essential on Debian/Ubuntu).
_rivetmsp_safe_read() {
    command -v perl >/dev/null 2>&1 || { echo "perl is required to read a web-writable path safely" >&2; return 1; }
    perl -e '
        use strict; use Fcntl qw(:DEFAULT :mode);
        my ($src, $mode, $want) = @ARGV;
        sub refuse { print STDERR "$_[0]\n"; exit 1 }
        my @l = lstat($src);
        unless (@l) { exit 2 if $!{ENOENT} || $!{ENOTDIR}; refuse("$src cannot be examined ($!)") }
        my $m = $l[2];
        unless (S_ISREG($m)) {
            my $t = S_ISLNK($m) ? "a symbolic link" : S_ISFIFO($m) ? "a FIFO" : S_ISDIR($m) ? "a directory" : (S_ISCHR($m) || S_ISBLK($m)) ? "a device node" : "not a regular file";
            refuse("$src is $t (only a plain regular file is accepted; symbolic links are never followed)");
        }
        sysopen(my $fh, $src, O_RDONLY | O_NOFOLLOW | O_NONBLOCK) or refuse("$src cannot be opened ($!)");
        my @f = stat($fh);
        refuse("$src changed while it was being checked") unless @f && S_ISREG($f[2]) && $f[0] == $l[0] && $f[1] == $l[1];
        refuse(sprintf("%s has %d hard links", $src, $f[3])) unless $f[3] == 1;
        if ($mode eq "strict") {
            refuse("$src is owned by uid $f[4], not root") unless $f[4] == $want;
            refuse(sprintf("%s has mode %o; a settings key must be 0600", $src, $f[2] & 07777)) if ($f[2] & 077) != 0;
        }
        refuse("$src is larger than 64 KiB") if $f[7] > 65536;
        my ($buf, $n, $out) = ("", 0, "");
        while (($n = sysread($fh, $buf, 65536)) > 0) { $out .= $buf; refuse("$src is larger than 64 KiB") if length($out) > 65536 }
        defined $n or refuse("$src cannot be read ($!)");
        print $out;
    ' -- "$@"
}

# copy_trusted_sidecar SRC DEST: MSP-DS-34 (review R2, re-review RR3). A file found NEXT TO a backup archive (the <archive>.settings-key
# sidecar) lives in a directory the web user can write, so root must not follow or trust whatever it finds there: a symlink to /etc/shadow,
# a FIFO (which would hang root forever), a device node, a root SSH key or the backup passphrase. _rivetmsp_safe_read lstats first, opens
# O_NOFOLLOW|O_NONBLOCK, verifies the open descriptor (regular, same inode, one link, root-owned, 0600 or stricter) and DEST (0600) is written
# from those bytes only. Returns 0 on success, 1 (reason on stderr) when SRC is not safe, 2 when SRC does not exist.
# (Test hook: with RIVETMSP_TRUST_TEST_NONROOT=1 and a non-root caller, RIVETMSP_TRUST_UID names the expected owner.)
copy_trusted_sidecar() {
    local src="$1" dest="$2" want=0 rc=0
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 ]]; then want="${RIVETMSP_TRUST_UID:-0}"; fi
    ( umask 077; _rivetmsp_safe_read "${src}" strict "${want}" > "${dest}" ) || rc=$?
    if [[ "${rc}" -ne 0 ]]; then : > "${dest}"; return "${rc}"; fi
    chmod 600 "${dest}"
    return 0
}

# refuse_untrusted_sidecar WHY: loud refusal (syslog + non-zero exit) for copy_trusted_sidecar failures.
refuse_untrusted_sidecar() {
    local msg="Refusing to use a settings-key file next to the archive: $1. The backup directory is writable by the web user, so only a root-owned regular 0600 file is accepted. Pass --settings-key-file=<path> explicitly to use another file."
    logger -t rivetmsp-deploy -p user.crit "${msg}" 2>/dev/null || true
    die "${msg}"
}

# rmm_pg_prepare APP_DIR: MSP-DS-34. Runs scripts/rmm_postgres_backup_env.php as the web user and sets RIVETCORE_PG_* from its
# output (validated, never eval'd). The script writes the connection's PGPASSFILE into a directory only that user can reach; root
# then reads that file (never through a symlink) and writes its OWN root-owned 0600 password file, and PGPASSFILE is set to that:
# a path taken from app output is never trusted. Returns 0 with RMM_PG_READY=1 when a PostgreSQL store is configured, 0 with
# RMM_PG_READY=0 when it is not, non-zero when the script failed.
rmm_pg_prepare() {
    local app_dir="$1" owner scratch out rc=0 own_pass
    RMM_PG_READY=0
    RMM_PG_USER_PASSFILE=""
    owner="$(_app_exec_user "${app_dir}")" || die "Refusing to run application code as root."
    scratch="$(mktemp -d)"; register_tmpfile "${scratch}"; chmod 700 "${scratch}"
    [[ -n "${owner}" ]] && chown "${owner}" "${scratch}"
    out="$(run_app_php "${app_dir}" "${app_dir}/scripts/rmm_postgres_backup_env.php" --app-dir="${app_dir}" --passfile="${scratch}/pgpass")" || rc=$?
    [[ "${rc}" -eq 0 ]] || return "${rc}"
    [[ -n "${out}" ]] || return 0
    parse_rmm_pg_env "${out}"
    own_pass="$(mktemp)"; chmod 600 "${own_pass}"; register_tmpfile "${own_pass}"
    # The scratch directory is the web user's: never open its pgpass before an lstat (a FIFO swapped in would hang the root backup).
    _rivetmsp_safe_read "${scratch}/pgpass" any > "${own_pass}" || { [[ $? -eq 2 ]] || warn "Not using ${scratch}/pgpass: it is not a plain regular file."; : > "${own_pass}"; }
    export PGPASSFILE="${own_pass}"
    # The web user's scratch copy (that user's own 0600 file in a directory only it can enter) is what run_rmm_pg_script hands to the
    # vendor scripts, which run as that user; root never executes them.
    [[ -f "${scratch}/pgpass" && ! -L "${scratch}/pgpass" ]] && RMM_PG_USER_PASSFILE="${scratch}/pgpass"
    RMM_PG_READY=1
    return 0
}

# _rivetmsp_root_mode: true when this process is root (or, in tests only, pretends to be: RIVETMSP_TRUST_TEST_NONROOT=1 plus
# RIVETMSP_TEST_AS_ROOT=1 from a non-root caller, so the real root-only code paths run with `runuser` replaced on PATH).
_rivetmsp_root_mode() {
    [[ "${EUID}" -eq 0 ]] && return 0
    [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${RIVETMSP_TEST_AS_ROOT:-}" == "1" ]]
}

# rivetmsp_web_user <app_dir>: MSP-DS-34 (re-review RR1). The account application code must run as when this process is root. It comes from
# a ROOT-CONTROLLED source, never from a file the web user can rename or replace (config.php, anything inside APP_DIR):
#   1. WEB_USER= in /etc/rivetmsp/web-user.conf, then in /etc/rivetmsp/web-update.conf (written at install time by install.sh,
#      install-web-update.sh, install-trusted-tooling.sh); each must be a root-owned regular file, not a symlink, not group/other-writable;
#   There is deliberately NO fallback to the owner of APP_DIR: that account is often a sudo-capable admin (root-equivalent), and the web
#   user is exactly who must not influence the choice. The web user must also not be root-equivalent (sudo/admin/wheel/docker group or sudoers).
# Prints the user name. Fails (non-zero, loud) when nothing yields a valid non-root account, so nothing ever falls through to running app
# code as root. (Test hooks, only with RIVETMSP_TRUST_TEST_NONROOT=1 and a non-root caller: RIVETMSP_ETC_DIR, RIVETMSP_TRUST_UID.)
# Call as: u="$(rivetmsp_web_user "${APP_DIR}")" || die ...   (a die inside $(...) ends only the subshell, so callers must check.)
rivetmsp_web_user() {
    local app_dir="$1" etc=/etc/rivetmsp want=0 f u="" src="" st
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 ]]; then
        etc="${RIVETMSP_ETC_DIR:-/etc/rivetmsp}"; want="${RIVETMSP_TRUST_UID:-0}"
    fi
    for f in web-user.conf web-update.conf; do
        f="${etc}/${f}"
        [[ -f "${f}" && ! -L "${f}" ]] || continue
        st="$(stat -c '%u %a' -- "${f}" 2>/dev/null)" || continue
        [[ "${st%% *}" == "${want}" ]] || { echo "WARNING: ${f} is not owned by root; ignoring it." >&2; continue; }
        (( (8#${st##* } & 8#022) == 0 )) || { echo "WARNING: ${f} is group/other-writable; ignoring it." >&2; continue; }
        u="$(sed -n -E 's/^WEB_USER=(.*)$/\1/p' "${f}" | head -n 1 | sed -E "s/^['\"]//; s/['\"]\$//")"
        if [[ -n "${u}" ]]; then src="${f}"; break; fi
    done
    if ! [[ "${u}" =~ ^[a-z_][a-z0-9_-]{0,31}$ ]]; then
        echo "ERROR: cannot determine the web user (no WEB_USER in a root-owned ${etc}/web-user.conf; the owner of ${app_dir:-APP_DIR} is deliberately NOT used, it may be a sudo-capable admin account). Refusing to run application code as root. Run: from a fresh download by root (docs/UPDATING.md, \"Running the server tools as root\"), run deploy/install-trusted-tooling.sh --web-user=www-data" >&2
        return 1
    fi
    if [[ "${u}" == "root" || "$(id -u "${u}" 2>/dev/null || echo 0)" == "0" ]]; then
        echo "ERROR: the web user from ${src} is root or does not exist. Refusing to run application code as root." >&2
        return 1
    fi
    if _rivetmsp_user_privileged "${u}"; then
        echo "ERROR: the web user '${u}' from ${src} is in a privileged group (sudo/admin/wheel/docker/root) or has sudo rights, so running application code as it would still be root. Refusing. Use a dedicated unprivileged web account (www-data): from a fresh download by root (docs/UPDATING.md, \"Running the server tools as root\"), run deploy/install-trusted-tooling.sh --web-user=www-data" >&2
        return 1
    fi
    printf '%s' "${u}"
}

# _rivetmsp_user_privileged <user>: true when the account is root-equivalent: member of sudo/admin/wheel/docker/lxd/root, or listed in sudoers
# (`sudo -n -l -U user` prints "may run the following commands") with anything besides this product's own Update App rule, which
# deploy/install-web-update.sh gives the web user. Application code must never run as such an account.
_rivetmsp_user_privileged() {
    local u="$1" g out
    # test hook (only with RIVETMSP_TRUST_TEST_NONROOT=1 and a non-root caller): lets a test use its own, possibly sudo-capable, account
    if [[ "${RIVETMSP_TRUST_TEST_NONROOT:-}" == "1" && "${EUID}" -ne 0 && "${RIVETMSP_TEST_PRIV_SKIP:-}" == "1" ]]; then return 1; fi
    for g in $(id -nG "${u}" 2>/dev/null); do
        case "${g}" in sudo|admin|wheel|docker|lxd|root) return 0 ;; esac
    done
    if command -v sudo >/dev/null 2>&1; then
        local rc=0
        out="$(LC_ALL=C sudo -n -l -U "${u}" 2>&1)" || rc=$?
        if [[ "${out}" == *"may run the following commands"* ]]; then
            _rivetmsp_only_update_rule "${out}" || return 0
        elif (( rc != 0 )); then
            return 0   # the rules could not be read
        fi
    fi
    return 1
}

# _rivetmsp_only_update_rule <sudo -l output>: true when every rule listed after "may run the following commands" is exactly the root-owned
# Update App helper: the current rule, or the one released up to v26.10.53 (the helper, and the helper with --branch=*, on one line).
# Anything else, including a line in a format not recognised here, is false.
_rivetmsp_only_update_rule() {
    local line seen=0 found=0 helper='/usr/local/lib/rivetmsp-deploy/web-update\.sh' re
    re="^[[:space:]]*\(root\)[[:space:]]+NOPASSWD:[[:space:]]+${helper}(,[[:space:]]+${helper}[[:space:]]+--branch\\\\?=\\*)?[[:space:]]*$"
    while IFS= read -r line; do
        if (( ! seen )); then
            [[ "${line}" == *"may run the following commands"* ]] && seen=1
            continue
        fi
        [[ "${line}" =~ ^[[:space:]]*$ ]] && continue
        [[ "${line}" =~ $re ]] || return 1
        found=1
    done <<< "$1"
    (( found ))
}

# web_update_rule_text <web user> <helper folder>: the sudo rule deploy/install-web-update.sh installs. No environment passing: env_reset is
# forced for the command and SETENV is off. A command with no argument list allows any arguments (the helper validates its one optional
# --branch=<name>); sudo-rs and newer sudo reject the old `web-update.sh --branch=*` wildcard form.
web_update_rule_text() {
    printf 'Defaults!%s/web-update.sh env_reset, !setenv\n%s ALL=(root) NOPASSWD: %s/web-update.sh\n' "$2" "$1" "$2"
}

# replace_released_web_rule <rule file> <helper folder>: rewrite a rule file that holds exactly the text released up to v26.10.53 into the
# current one. Any other content is left alone, and the old file stays whenever the new one cannot be checked or put in place.
replace_released_web_rule() {
    local rule="$1" dest="$2" have user tmp
    [[ -f "${rule}" && ! -L "${rule}" ]] || return 0
    have="$(cat -- "${rule}"; printf x)"; have="${have%x}"
    user="${have%% *}"
    [[ "${user}" =~ ^[a-z_][a-z0-9_-]{0,31}$ ]] || return 0
    [[ "${have}" == "${user} ALL=(root) NOPASSWD: ${dest}/web-update.sh, ${dest}/web-update.sh --branch=*"$'\n' ]] || return 0
    # a name with a dot is not read by sudo, so the half-written file is never live
    tmp="$(mktemp "$(dirname "${rule}")/.rivetmsp-rule.XXXXXX")" || { warn "Could not replace the old Update App rule; it was kept."; return 0; }
    if web_update_rule_text "${user}" "${dest}" > "${tmp}" && chmod 0440 "${tmp}" && visudo -cf "${tmp}" >/dev/null && mv -fT "${tmp}" "${rule}"; then
        info "Replaced the old Update App sudo rule with the current one."
    else
        rm -f "${tmp}"
        warn "Could not replace the old Update App rule; it was kept."
    fi
}

# set_tooling_modes <root-owned copy of deploy/>: explicit modes, whatever the app tree had. The web user must be able to enter the folder (the
# Update page looks for the helper there) and can change nothing in it.
set_tooling_modes() {
    chmod -R u=rwX,go=rX "$1"
}

# take_update_lock <app dir> [run dir]: one root update at a time (see includes/update_lock.php). The lock file is root-only, because anyone
# who can open a file can hold a lock on it; the note beside it is what the web side reads. The lock goes when the process and what it started
# end. A process started by the one holding it (web-update.sh -> update.sh) keeps it.
take_update_lock() {
    local app="$1" run="${2:-/run}" key lock note since start
    command -v flock >/dev/null 2>&1 || die "flock is needed to run one root update or restore at a time (package util-linux). Nothing was done."
    key="$(printf '%s' "$(realpath -- "${app}")" | sha256sum | cut -c1-16)"
    lock="${run}/rivetmsp-update-${key}.lock"; note="${run}/rivetmsp-update-${key}.running"
    [[ "$(readlink /proc/self/fd/9 2>/dev/null)" == "${lock}" ]] && return 0
    ( umask 077; : >> "${lock}" ) || die "Cannot open the update lock ${lock}."
    exec 9<"${lock}"
    if ! flock -n 9; then
        since="$(awk '{print $3}' "${note}" 2>/dev/null)"
        die "An update is already running${since:+, started at $(date -d "@${since}" '+%Y-%m-%d %H:%M %Z')}. Nothing was done."
    fi
    start="$(sed 's/.*) //' "/proc/$$/stat" | awk '{print $20}')"
    printf '%s %s %s\n' "$$" "${start}" "$(date +%s)" > "${note}" && chmod 0644 "${note}"
}

# require_unprivileged_owner <user>: update_cli.php and composer load config.php and other files of the application, which the web user can
# write. They run as the owner of the code, so that account must be neither root nor root-equivalent.
require_unprivileged_owner() {
    local u="${1:?owner}" uid
    uid="$(id -u "${u}" 2>/dev/null)" || die "The code owner '${u}' is not a user account on this server."
    if [[ "${u}" != "root" && "${uid}" != "0" ]] && ! _rivetmsp_user_privileged "${u}"; then return 0; fi
    die "Refusing to update: the application files are owned by '${u}', which is root or has sudo rights, and the update would run application code as that account. See \"Who owns the application folder\" in docs/UPDATING.md for what to do."
}

# write_web_user_conf <user>: install-time half of rivetmsp_web_user (root only): /etc/rivetmsp/web-user.conf, root:root 0644.
write_web_user_conf() {
    local u="$1"
    [[ "${u}" =~ ^[a-z_][a-z0-9_-]{0,31}$ && "${u}" != "root" ]] || die "Not a usable web user name: '${u}'."
    ! _rivetmsp_user_privileged "${u}" || die "'${u}' is root-equivalent (privileged group or sudo rights); use a dedicated web account such as www-data."
    install -d -m 0755 -o root -g root /etc/rivetmsp
    printf 'WEB_USER=%s\n' "${u}" > /etc/rivetmsp/web-user.conf.new
    chown root:root /etc/rivetmsp/web-user.conf.new; chmod 0644 /etc/rivetmsp/web-user.conf.new
    mv -fT /etc/rivetmsp/web-user.conf.new /etc/rivetmsp/web-user.conf
}

# _app_exec_user <app_dir>: the account application code must run as. Root: the web user from rivetmsp_web_user (never empty, never root;
# non-zero otherwise). A normal user: "" (it just runs the command as itself, which gains nothing). No path returns "" to a root caller.
_app_exec_user() {
    if _rivetmsp_root_mode; then rivetmsp_web_user "$1"; return; fi
    return 0
}

# run_app_php <app_dir> <php args...>: MSP-DS-34. Application PHP (config.php, scripts/*.php, the app's own bootstrap, vendor/) is writable by
# the web user, so root must never execute it. As root it always drops to the web user (rivetmsp_web_user; dies when there is none); as a
# normal user it simply runs php. Callers get only the output, which they treat as data.
run_app_php() {
    local app_dir="$1"; shift
    run_app_exec "${app_dir}" "${PHP_BIN:-php}" "$@"
}

# run_app_exec <app_dir> <command> [args...]: run any command that lives in, or loads code from, the application tree (php, or an
# executable under vendor/) as the web user when this is root. Review R3 / RR1: a root process must never execute a file the web user can
# write, so a root caller that cannot name a non-root web user dies instead of running the command.
run_app_exec() {
    local app_dir="$1"; shift
    local owner; owner="$(_app_exec_user "${app_dir}")" || die "Refusing to run application code as root."
    if _rivetmsp_root_mode; then
        [[ -n "${owner}" && "${owner}" != "root" ]] || die "Refusing to run application code as root (no web user)."
        ( cd / && as_web_user "${owner}" "$@" )
    else
        ( cd / && "$@" )
    fi
}

# run_rmm_pg_script <app_dir> <script> [args...]: MSP-DS-34 (review R3). rivet-core's rmm-postgres-backup.sh / rmm-postgres-restore.sh live in
# vendor/ (web-writable), so they are NOT executed by root: they run as the web user, which already holds the RMM PostgreSQL credentials,
# with the RIVETCORE_PG_* values root validated and the password file the web user's own scratch copy (from rmm_pg_prepare). STDIN/STDOUT
# are inherited, so root keeps opening the dump file (backup: `> dump`, restore: `< dump`) in its root-only staging directory. Nothing the
# script prints is trusted, and the dump is only data. A non-root caller runs it directly with its own password file; a root caller with no
# resolvable web user dies (RR1).
run_rmm_pg_script() {
    local app_dir="$1" script="$2"; shift 2
    local owner; owner="$(_app_exec_user "${app_dir}")" || die "Refusing to run application code as root."
    if _rivetmsp_root_mode; then
        [[ -n "${owner}" && "${owner}" != "root" ]] || die "Refusing to run application code as root (no web user)."
        [[ -n "${RMM_PG_USER_PASSFILE:-}" && -f "${RMM_PG_USER_PASSFILE}" && ! -L "${RMM_PG_USER_PASSFILE}" ]] || die "No password file prepared for the RMM PostgreSQL step."
        ( export PGPASSFILE="${RMM_PG_USER_PASSFILE}"; cd / && as_web_user "${owner}" "${script}" "$@" )
    else
        ( cd / && "${script}" "$@" )
    fi
}

# parse_rmm_pg_env <text>: MSP-DS-34. scripts/rmm_postgres_backup_env.php prints `export NAME='value'` lines. It is app code the web
# user can change, so its output is never eval'd: only exactly these variable names with single-quoted values are accepted, and the
# value is taken literally (no expansion). The one extra line the script prints, `export PGPASSFILE='...'`, is ignored, never applied.
parse_rmm_pg_env() {
    local line name val
    while IFS= read -r line; do
        [[ -z "${line}" ]] && continue
        # scripts/rmm_postgres_backup_env.php always prints `export PGPASSFILE='<its scratch file>'` after the six connection lines. That
        # path is app output and is never trusted: discard the line (rmm_pg_prepare makes root's own password file and sets PGPASSFILE).
        [[ "${line}" =~ ^export\ PGPASSFILE=\'.*\'$ ]] && continue
        if [[ "${line}" =~ ^export\ (RIVETCORE_PG_DATABASE|RIVETCORE_PG_USER|RIVETCORE_PG_HOST|RIVETCORE_PG_PORT|RIVETCORE_PG_SSLMODE|RIVETCORE_PG_SCHEMA)=\'(.*)\'$ ]]; then
            name="${BASH_REMATCH[1]}"; val="${BASH_REMATCH[2]}"
            # A value is one single-quoted word: the only quote allowed inside is the shell idiom '\'' (close, escaped quote, reopen).
            local rest="${val//\'\\\'\'/}"
            [[ "${rest}" == *"'"* ]] && die "Unexpected output from scripts/rmm_postgres_backup_env.php; refusing to use it."
            val="${val//\'\\\'\'/\'}"
            printf -v "${name}" '%s' "${val}"; export "${name}"
        else
            die "Unexpected output from scripts/rmm_postgres_backup_env.php; refusing to use it."
        fi
    done <<< "$1"
}

read_app_config() {
    local app_dir="$1"
    info "Reading configuration from ${app_dir}/config.php..."
    local raw
    if ! raw="$(run_app_php "${app_dir}" -r '
        require $argv[1];
        echo $dbhost . "\n" . $dbusername . "\n" . $dbpassword . "\n" . $database . "\n";
        echo ($installation_id ?? "") . "\n";
        echo ($config_settings_enc_key ?? "") . "\n";
    ' -- "${app_dir}/config.php")"; then
        # No usable web-user record means PHP never ran, so say that instead of pointing at the database.
        if _rivetmsp_root_mode && ! ( rivetmsp_web_user "${app_dir}" ) >/dev/null 2>&1; then
            die "Configuration was not read from ${app_dir}/config.php: there is no usable account to run application code as (see the refusal above)."
        fi
        die "Failed to read configuration from ${app_dir}/config.php via 'php -r' (see PHP's error output above). config.php connects to MySQL as a side effect of being require()'d — this usually means the database is unreachable, not just a bad config file."
    fi

    local -a cfg_lines
    mapfile -t cfg_lines <<< "${raw}"
    DB_HOST="${cfg_lines[0]:-}"
    DB_USER="${cfg_lines[1]:-}"
    DB_PASS="${cfg_lines[2]:-}"
    DB_NAME="${cfg_lines[3]:-}"
    INSTALLATION_ID="${cfg_lines[4]:-}"
    SETTINGS_ENC_KEY="${cfg_lines[5]:-}"

    if [[ -z "${DB_HOST}" || -z "${DB_USER}" || -z "${DB_NAME}" ]]; then
        die "config.php did not yield usable database settings (host='${DB_HOST}' user='${DB_USER}' database='${DB_NAME}'). Refusing to proceed with an incomplete target."
    fi
}

# ---------------------------------------------------------------------------
# Misc
# ---------------------------------------------------------------------------

# backup_if_exists(path): if `path` already exists, copy it aside to
# path.bak-<timestamp> before a caller overwrites it. Keeps re-running an
# install/update idempotent-but-non-destructive of local edits, per this
# tooling's general rule of never silently clobbering an existing file.
backup_if_exists() {
    local target="$1"
    if [[ -e "${target}" ]]; then
        local backup
        backup="${target}.bak-$(date +%Y%m%d%H%M%S)"
        cp -a "${target}" "${backup}"
        warn "Existing file backed up: ${target} -> ${backup}"
    fi
}

# detect_ssh_port(): best-effort read of the configured sshd port from
# /etc/ssh/sshd_config AND /etc/ssh/sshd_config.d/*.conf (Ubuntu 24.04's
# default layout drops a machine-generated port override into the latter,
# not the former — checking only sshd_config misses it), falling back to
# the IANA default (22) when no directive is found or nothing is readable.
# Used before any `ufw enable` so the firewall never locks out the very
# session running the installer.
detect_ssh_port() {
    local port=""
    port="$( { [[ -f /etc/ssh/sshd_config ]] && grep -E '^[[:space:]]*Port[[:space:]]+[0-9]+' /etc/ssh/sshd_config;
               compgen -G '/etc/ssh/sshd_config.d/*.conf' >/dev/null && grep -hE '^[[:space:]]*Port[[:space:]]+[0-9]+' /etc/ssh/sshd_config.d/*.conf; } \
             2>/dev/null | awk '{print $2; exit}' || true )"
    printf '%s' "${port:-22}"
}

# ---------------------------------------------------------------------------
# Temp-file cleanup (secrets)
# ---------------------------------------------------------------------------
# Any script that writes a secret to a temp file (a generated DB password, a
# `mysql --defaults-extra-file`) OR extracts one into a temp directory (e.g.
# a decrypted backup archive) should register it here with
# register_tmpfile() rather than rolling its own trap. This is the ONE EXIT
# trap for the whole process — bash keeps only a single handler per signal,
# so a script that later called `trap ... EXIT` again would silently replace
# this one and skip secret cleanup. Add cleanup work by calling
# register_tmpfile(), never by setting a second EXIT trap.
declare -a _ITFLOW_TMPFILES=()

register_tmpfile() {
    _ITFLOW_TMPFILES+=("$1")
}

# register_exit_hook <function>: run <function> <exit-code> from the same single EXIT trap, before temp files are shredded. Used by
# backup.sh to report a failed run (die() exits through here). Hooks must not fail the script: errors are ignored.
declare -a _ITFLOW_EXIT_HOOKS=()
register_exit_hook() {
    _ITFLOW_EXIT_HOOKS+=("$1")
}

_cleanup_tmpfiles() {
    local _rc=$? h f
    for h in "${_ITFLOW_EXIT_HOOKS[@]:-}"; do
        [[ -n "${h}" ]] && { "${h}" "${_rc}" || true; }
    done
    for f in "${_ITFLOW_TMPFILES[@]:-}"; do
        [[ -n "${f}" && -e "${f}" ]] || continue
        if [[ -d "${f}" ]]; then
            # A registered directory (e.g. restore.sh's decrypted-archive
            # extraction dir) may hold sensitive files of its own — shred
            # each one individually before removing the tree, same intent
            # as the plain-file branch below, just recursive.
            find "${f}" -type f -exec shred -u {} + 2>/dev/null
            rm -rf "${f}"
        else
            shred -u "${f}" 2>/dev/null || rm -f "${f}"
        fi
    done
}

# RIVETMSP_GIT_SAFE_ENV: MSP-DS-34 (review R12). Every git run as the checkout owner (directly, or through update_cli.php / composer / the
# vendor-fixup script) must not execute anything configured inside the repository, which the web user may be able to write: hooks
# (post-merge, reference-transaction, ...) and core.fsmonitor run arbitrary commands. GIT_CONFIG_COUNT/KEY/VALUE is "command" scope, wins over
# .git/config, and is inherited by every git the child starts. Use as: sudo -u "${OWNER}" env "${RIVETMSP_GIT_SAFE_ENV[@]}" git ...
RIVETMSP_GIT_SAFE_ENV=(GIT_CONFIG_COUNT=2 GIT_CONFIG_KEY_0=core.hooksPath GIT_CONFIG_VALUE_0=/dev/null GIT_CONFIG_KEY_1=core.fsmonitor GIT_CONFIG_VALUE_1=false)
# Put before every command run for the code owner: sudo gives an account with a private group umask 002 (Ubuntu), and git then leaves
# group-writable files behind.
RIVETMSP_UMASK=(sh -c 'umask 022; exec "$@"' sh)

# Every switch to another account goes through these two. They close the update lock's descriptor (take_update_lock): a process left behind by
# code that account can write would otherwise keep the lock and stop every later root update. tests/msp_update_lock_handle.sh looks for others.
as_web_user() { local u="$1"; shift; runuser -u "${u}" -- "$@" 9>&-; }
# as_code_owner <user> [NAME=value ...] <command> [args]: git, composer and update_cli for the code owner, with the safe git env and umask 022.
as_code_owner() {
    local u="$1"; shift
    local -a extra=()
    while [[ "${1:-}" == *=* ]]; do extra+=("$1"); shift; done
    sudo -u "${u}" env "${RIVETMSP_GIT_SAFE_ENV[@]}" "${extra[@]}" "${RIVETMSP_UMASK[@]}" "$@" 9>&-
}

# require_git_tree_trusted APP_DIR OWNER: MSP-DS-34 (re-review RR2). RIVETMSP_GIT_SAFE_ENV switches off hooks and fsmonitor, but a repository the web
# user can write can run code as OWNER through many more keys (core.sshCommand, remote.*.uploadpack, filter.*.smudge + info/attributes,
# credential.helper, include.path, protocol.ext.allow + an ext:: URL, or edited refs/index that make the pull check out attacker content).
# Listing every such key cannot be complete, so the design is: git runs as OWNER only when nothing the web user could have written is in
# the repository. APP_DIR/.git must be a real directory (not a symlink and not a `gitdir:` file) and EVERYTHING under it, plus APP_DIR itself
# (whose owner could otherwise rename .git away and put its own in place), must be owned by OWNER or root and not group/other-writable.
# A violation is a loud refusal (non-zero die, syslog) naming the first offending path and the fix. RIVETMSP_ALLOW_UNTRUSTED_GIT=1 overrides
# for an operator who reviewed the tree. The safe env stays as defence in depth. Not a no-op for OWNER == web user (same account: nothing to
# escalate to, and the check passes on a normally installed tree).
_rivetmsp_private_group() {
    local u="$1" gid members others
    gid="$(id -g "${u}" 2>/dev/null)" || return 1
    members="$(getent group "${gid}" | cut -d: -f4)" || return 1
    [[ -z "${members}" || "${members}" == "${u}" ]] || return 1
    others="$(getent passwd | awk -F: -v g="${gid}" -v u="${u}" '$4 == g && $1 != u' | head -n 1)"
    [[ -z "${others}" ]] || return 1
    # the listing must be able to show others: a second group with this id, or an account source that does not list accounts, keeps it strict
    [[ "$(getent group | awk -F: -v g="${gid}" '$3 == g' | wc -l)" -le 1 ]] || return 1
    getent passwd | awk -F: -v u="${u}" '$1 == u { found = 1 } END { exit !found }' || return 1
    printf '%s' "${gid}"
}

# _rivetmsp_no_acl_write <app dir> <.git>: true when no ACL can give another account write access. With an ACL the group bits are only the
# mask, so the private-group rule would not see who else can write. `ls` marks any ACL, access or default, with a "+": without a mark there
# is none. With a mark, getfacl has to show that no named user or group may write; if it is missing, fails or shows nothing (an NFSv4 ACL,
# which it cannot read), the answer is false.
_rivetmsp_no_acl_write() {
    local marked out
    # (a recursive listing does not show the top folder itself, so both folders are listed by name first)
    marked="$(LC_ALL=C ls -ld -- "$1" "$2" 2>/dev/null && LC_ALL=C ls -lAR -- "$2" 2>/dev/null)" || return 1
    grep -qE '^[-dlbcps][-rwxsStT]{9}[+]' <<< "${marked}" || return 0
    command -v getfacl >/dev/null 2>&1 || return 1
    out="$(getfacl -p -s -- "$1" 2>/dev/null && getfacl -R -s -p -- "$2" 2>/dev/null)" || return 1
    [[ -n "${out}" ]] || return 1
    ! grep -qE '^(default:)?(user|group):[^:]+:[r-]w' <<< "${out}"
}

require_git_tree_trusted() {
    local app="${1:?app dir}" owner="${2:?owner}" g bad="" msg
    g="${app}/.git"
    [[ -e "${g}" || -L "${g}" ]] || return 0
    if [[ -L "${g}" || ! -d "${g}" ]]; then
        bad="${g} is not a plain directory (symlink or gitdir file)"
    else
        # Group write by the owner's private group gives no other account anything (git run through sudo creates such files on Ubuntu).
        local gid; local -a writable=(-perm /022)
        if gid="$(_rivetmsp_private_group "${owner}")" && _rivetmsp_no_acl_write "${app}" "${g}"; then writable=(\( -perm /002 -o -perm /020 ! -group "${gid}" \)); fi
        bad="$(find "${app}" -maxdepth 0 \( ! -user "${owner}" ! -user root -o "${writable[@]}" \) -printf '%p (owner %u, mode %m)\n' 2>/dev/null | head -n 1)"
        [[ -n "${bad}" ]] || bad="$(find "${g}" \( -type l -a ! -user "${owner}" -a ! -user root \) -o \( ! -type l -a \( \( ! -user "${owner}" -a ! -user root \) -o "${writable[@]}" \) \) -printf '%p (owner %u, mode %m)\n' 2>/dev/null | head -n 1)"
    fi
    [[ -n "${bad}" ]] || return 0
    command -v getfacl >/dev/null 2>&1 || bad="${bad} (if an ACL is set here, getfacl is needed to examine it: apt install acl)"
    msg="Refusing to run git/composer as ${owner}: ${bad} could be changed by another account, and a repository the web user can write can run code as ${owner} (core.sshCommand, remote.*.uploadpack, filter smudge, credential.helper, include.path). Fix: sudo chown -R ${owner} '${g}' && sudo chmod -R go-w '${g}' '${app}', then re-run. RIVETMSP_ALLOW_UNTRUSTED_GIT=1 overrides after you reviewed .git/config and .git/hooks."
    if [[ "${RIVETMSP_ALLOW_UNTRUSTED_GIT:-}" == "1" ]]; then warn "${msg}"; return 0; fi
    logger -t rivetmsp-deploy -p user.crit "${msg}" 2>/dev/null || true
    die "${msg}"
}

# ensure_updater_remote APP_DIR [OWNER]: RivetMSP's updater (includes/release_channel.php RELEASE_REMOTE) pulls from a git
# remote named "fork", but an install cloned or copied from a checkout only has "origin". Without it `git pull fork ...`
# fails and update_cli.php still prints "Update successful", so nothing ever updates. Add it as an alias of origin when
# missing. Idempotent; a no-op when the app does not name a remote other than origin.
ensure_updater_remote() {
    local app="${1:?app dir}" owner="${2:-}" rf name url
    rf="${app}/includes/release_channel.php"
    [[ -f "${rf}" && -d "${app}/.git" ]] || return 0
    [[ -n "${owner}" ]] && require_git_tree_trusted "${app}" "${owner}"
    name="$(sed -n "s/.*define('RELEASE_REMOTE', *'\([^']*\)').*/\1/p" "${rf}" | head -1)"
    [[ -n "${name}" && "${name}" != "origin" ]] || return 0
    local -a g=(git -C "${app}")
    [[ -n "${owner}" ]] && g=(as_code_owner "${owner}" git -C "${app}")
    if "${g[@]}" remote get-url "${name}" >/dev/null 2>&1; then
        return 0
    fi
    url="$("${g[@]}" remote get-url origin 2>/dev/null || true)"
    if [[ -z "${url}" ]]; then
        warn "No git remote '${name}' (used by the updater) and no 'origin' to copy it from; add it by hand: git -C ${app} remote add ${name} <repository url>"
        return 0
    fi
    if "${g[@]}" remote add "${name}" "${url}"; then
        info "Added git remote '${name}' -> ${url} (the remote the updater pulls from)."
    else
        warn "Could not add git remote '${name}'; updates will fail until it exists."
    fi
}
# ignore_git_filemode APP_DIR [OWNER]: install.sh's set_file_permissions rewrites every file to 640/750, which git sees as
# mode changes on the tracked executables (cron/*.php, scripts/*.php, deploy/*.sh). A later `git pull` that touches any of
# them aborts with "Your local changes would be overwritten", leaving the instance un-updatable. Mode bits are not content,
# so tell this checkout to ignore them. Idempotent, never fatal.
ignore_git_filemode() {
    local app="${1:?app dir}" owner="${2:-}"
    [[ -d "${app}/.git" ]] || return 0
    [[ -n "${owner}" ]] && require_git_tree_trusted "${app}" "${owner}"
    local -a g=(git -C "${app}")
    [[ -n "${owner}" ]] && g=(as_code_owner "${owner}" git -C "${app}")
    [[ "$("${g[@]}" config --get core.fileMode 2>/dev/null || true)" == "false" ]] && return 0
    "${g[@]}" config core.fileMode false || warn "Could not set core.fileMode=false in ${app}; a later update may be blocked by file-mode differences."
}

# restore_vendor_files APP_DIR OWNER: every tracked file under vendor/ and plugins/vendor/ that differs from the commit is named and put
# back (they come from the release; nothing outside those two folders is touched). git runs as OWNER, on a tree it may be trusted with.
# A folder git tracks nothing in is skipped. The same job as releaseResetGeneratedFiles() in includes/release_channel.php.
restore_vendor_files() {
    local app="${1:?app dir}" owner="${2:?owner}" folder changed
    [[ -d "${app}/.git" ]] || return 0
    require_git_tree_trusted "${app}" "${owner}"
    for folder in vendor plugins/vendor; do
        [[ -n "$(as_code_owner "${owner}" git -C "${app}" ls-files -- "${folder}" 2>/dev/null)" ]] || continue
        changed="$(as_code_owner "${owner}" git -C "${app}" -c core.quotePath=false diff --name-only HEAD -- "${folder}")" \
            || die "Could not compare ${app}/${folder} with the released copy (see above)."
        [[ -n "${changed}" ]] || continue
        info "Putting these files under ${folder}/ back to the released copy:"
        printf '  %s\n' "${changed//$'\n'/$'\n'  }"
        as_code_owner "${owner}" git -C "${app}" checkout -q HEAD -- "${folder}" \
            || die "Could not restore ${app}/${folder} to the released copy (see above)."
    done
}

# guard_file_lost APP_DIR PATH SIZE: PATH is missing, or empty although the release's copy (SIZE bytes) is not. A link (PATH itself or a
# folder on the way to it), or anything that is not a folder where one belongs, is never "lost": it is left as it is.
guard_file_lost() {
    local at="$1" rest="$2" size="$3"
    while [[ "${rest}" == */* ]]; do
        at="${at}/${rest%%/*}"
        rest="${rest#*/}"
        [[ ! -L "${at}" ]] || return 1
        [[ ! -e "${at}" || -d "${at}" ]] || return 1
    done
    at="${at}/${rest}"
    [[ ! -L "${at}" ]] || return 1
    [[ -e "${at}" ]] || return 0
    [[ -f "${at}" && ! -s "${at}" && "${size}" -gt 0 ]]
}

# restore_guard_files APP_DIR OWNER: every tracked index.php and .htaccess under uploads/ and backups/ that is empty or missing is put back
# from the commit and named; other content and links are left alone. git writes the files, as OWNER. A file that cannot be restored is
# only a warning: the pull stops by itself if it needs that file. The same job as releaseRestoreGuardFiles() in includes/release_channel.php.
restore_guard_files() {
    local app="${1:?app dir}" owner="${2:?owner}" tree meta path mode size
    [[ -d "${app}/.git" ]] || return 0
    require_git_tree_trusted "${app}" "${owner}"
    tree="$(as_code_owner "${owner}" git -C "${app}" -c core.quotePath=false ls-tree -r -l HEAD -- uploads backups)" \
        || { warn "Could not list the guard files under ${app}/uploads and ${app}/backups."; return 0; }
    local -a done_list=()
    while IFS=$'\t' read -r meta path; do
        read -r mode _ _ size <<<"${meta}"
        [[ "${mode}" == 100* && ( "${path##*/}" == index.php || "${path##*/}" == .htaccess ) ]] || continue
        guard_file_lost "${app}" "${path}" "${size}" || continue
        if as_code_owner "${owner}" git -C "${app}" --literal-pathspecs checkout -q HEAD -- "${path}" </dev/null; then
            done_list+=("${path}")
        else
            warn "Could not restore ${app}/${path} to the released copy (see above)."
        fi
    done <<<"${tree}"
    [[ "${#done_list[@]}" -gt 0 ]] || return 0
    info "Put these empty or missing files back to the released copy:"
    printf '  %s\n' "${done_list[@]}"
}

trap _cleanup_tmpfiles EXIT

# verify_signin_page DOMAIN PORT [OTHER_PORT...]: open https://DOMAIN/login.php once, from this server, on the local PORT nginx should serve
# it on (443; 8443 behind a reverse proxy). An install that nobody can sign in to must not report success: nginx keeps serving what it had
# when it cannot bind a port (another program on any address of that port is enough). A certificate browsers do not trust is only noted.
verify_signin_page() {
    local domain="$1" port="$2"
    shift 2
    if ! command -v curl >/dev/null 2>&1; then
        warn "curl is not installed, so the sign-in page was not checked: open https://${domain}/login.php yourself."
        return 0
    fi
    local url="https://${domain}/login.php" body code="" try p holder
    local -a to=(--noproxy '*' --connect-to "${domain}:443:127.0.0.1:${port}" --max-time 20)
    body="$(mktemp)"
    for try in 1 2 3; do
        code="$(curl -ksS "${to[@]}" -o "${body}" -w '%{http_code}' "${url}" 2>/dev/null)" || true
        if [[ "${code}" == 200 ]] && grep -qiE 'name="(password|login)"|sign in' "${body}"; then
            rm -f "${body}"
            success "The sign-in page answers at ${url} (checked from this server, port ${port})."
            if ! curl -sS "${to[@]}" -o /dev/null "${url}" >/dev/null 2>&1; then
                warn "The certificate on port ${port} is not trusted (self-signed or from an unknown authority): browsers will warn until a trusted one is in place. Behind a reverse proxy this is expected."
            fi
            return 0
        fi
        [[ "${try}" -eq 3 ]] || sleep 2
    done
    rm -f "${body}"
    for p in "${port}" "$@"; do
        holder="$(ss -Hltnp "sport = :${p}" 2>/dev/null | grep -oE '\("[^"]+",pid=[0-9]+' | grep -v '^("nginx"' | cut -d'"' -f2 | sort -u | paste -sd, -)" || true
        if [[ -n "${holder}" ]]; then
            die "The sign-in page does not answer at ${url}: port ${p} is already used by ${holder}, so nginx cannot open it. See 'sudo ss -ltnp \"sport = :${p}\"', stop or move that program, run 'sudo systemctl restart nginx', then open ${url}. This install is NOT complete."
        fi
    done
    if [[ -z "$(ss -Hltn "sport = :${port}" 2>/dev/null)" ]]; then
        die "The sign-in page does not answer at ${url}: nothing is listening on port ${port}. See 'journalctl -u nginx' and /var/log/nginx/error.log (look for 'bind()'), fix it, run 'sudo systemctl restart nginx', then open ${url}. This install is NOT complete."
    fi
    die "The sign-in page does not answer at ${url} (port ${port} returned HTTP ${code:-nothing}). See /var/log/nginx/error.log and the PHP-FPM log, fix the error, then open ${url}. This install is NOT complete."
}

# uploads_link_problem APP_DIR: why uploads/ cannot be used because it is a link; prints nothing otherwise. The link is never resolved.
uploads_link_problem() {
    [[ -L "$1/uploads" ]] || return 0
    echo "$1/uploads is a link. The restore and backup scripts do not work through a link: to keep uploads on another disk, mount it there with a bind mount instead (deploy/README.md, \"Uploads on another disk\")"
}

# printable_name NAME: NAME as it can be shown on a terminal: with control or non-ASCII bytes, in the shell's quoted form.
printable_name() {
    local LC_ALL=C
    if [[ "$1" == *[![:print:]]* ]]; then printf '%q' "$1"; else printf '%s' "$1"; fi
}

# uploads_owner_problem APP_DIR: why the old content of uploads/ could not be replaced; prints nothing when it can. A file of another
# account does not matter (it is removed from a folder of the web user's and written again); a FOLDER of another account does, and so does
# anything the web user cannot read or that is marked immutable or append-only. Looked at as the web user, before anything changes.
uploads_owner_problem() {
    local up="$1/uploads" user other way
    [[ -d "${up}" && ! -L "${up}" ]] || return 0
    user="$(_app_exec_user "$1")" || exit 1
    user="${user:-$(id -un)}"
    way='rename the uploads folder and create a new one (deploy/README.md, "When uploads cannot be replaced")'
    other="$(run_app_exec "$1" find -P "${up}" -type d '!' -user "${user}" -print -quit 2>/dev/null || true)"
    if [[ -n "${other}" ]]; then
        echo "$(printable_name "${other}") is a folder of another account, so the web server account ${user} cannot replace what is in it: ${way}"
        return 0
    fi
    other="$(run_app_exec "$1" find -P "${up}" '(' -type d '(' '!' -readable -o '!' -executable ')' -o -type f '!' -readable ')' -print -quit 2>/dev/null || true)"
    if [[ -n "${other}" ]]; then
        echo "$(printable_name "${other}") cannot be read by the web server account ${user}: give it back to that account (owner and read permission), or ${way}"
        return 0
    fi
    command -v lsattr >/dev/null 2>&1 || return 0
    other="$(run_app_exec "$1" lsattr -R -a "${up}" 2>/dev/null | awk '$1 ~ /^[-A-Za-z]+$/ && $1 ~ /[ia]/ { sub(/^[^ ]+ +/, ""); if ($0 !~ /\/\.\.$/) { print; exit } }' || true)"
    [[ -z "${other}" ]] || echo "$(printable_name "${other}") is marked immutable or append-only (lsattr shows it), so it cannot be replaced: clear that mark, or ${way}"
}

# rivetmsp_backup_dir APP_DIR DIR: the folder backups go to. A link made by the administrator is followed once; one the web server account
# made is refused (status 1). Outside the application folder the path is resolved as usual.
rivetmsp_backup_dir() {
    local app="${1%/}" dir="$2" user
    while [[ "${dir}" == */ && "${dir}" != "/" ]]; do dir="${dir%/}"; done
    if [[ -L "${dir}" ]]; then
        user="$(rivetmsp_web_user "${app}" 2>/dev/null)" || user=""
        [[ "$(stat -c '%U' -- "${dir}")" != "${user}" ]] || return 1
        dir="$(readlink -f -- "${dir}")" || return 1
    elif [[ "${dir}" != "${app}"/* ]]; then
        dir="$(readlink -m -- "${dir}")" || return 1
    fi
    printf '%s' "${dir}"
}

# rivetmsp_in_dir APP_DIR DIR CMD...: run CMD inside DIR, making the folders that are missing. Below APP_DIR (which the web user writes) every
# step refuses a link and checks that it entered the folder it looked at, so nothing is created or removed anywhere else. CMD works by plain
# names. Returns 1 when DIR cannot be used that way.
rivetmsp_in_dir() {
    local app="${1%/}" dir="$2"; shift 2
    while [[ "${dir}" == */ && "${dir}" != "/" ]]; do dir="${dir%/}"; done
    (
        if [[ -n "${app}" && "${dir}" == "${app}"/* ]]; then
            cd -P -- "${app}" || exit 1
            rest="${dir#"${app}"/}"
        else
            mkdir -p -- "$(dirname -- "${dir}")" && cd -P -- "$(dirname -- "${dir}")" || exit 1
            rest="$(basename -- "${dir}")"
        fi
        IFS=/ read -r -a parts <<< "${rest}"
        for part in "${parts[@]}"; do
            [[ -n "${part}" ]] || continue
            [[ "${part}" != ".." ]] || exit 1
            [[ -e "./${part}" || -L "./${part}" ]] || mkdir -- "./${part}" 2>/dev/null || true
            pin="$(stat -c '%F|%d:%i' -- "./${part}" 2>/dev/null)"
            [[ "${pin}" == "directory|"* ]] || exit 1
            cd -P -- "./${part}" || exit 1
            [[ "$(stat -c '%F|%d:%i' -- .)" == "${pin}" ]] || exit 1
        done
        "$@"
    )
}

# rivetmsp_by_name CMD...: for rivetmsp_in_dir: CMD sees the folder it is in as DEST (DEST_SHOWN keeps the path for messages).
rivetmsp_by_name() {
    # shellcheck disable=SC2034  # read by CMD
    local DEST_SHOWN="${DEST}" DEST=.
    "$@"
}

# rivetmsp_publish APP_DIR DIR SRC NAME: a copy of SRC (absolute path) as DIR/NAME. The copy is a new file (an existing name is never written
# through), made and renamed over NAME from inside DIR.
rivetmsp_publish() {
    rivetmsp_in_dir "$1" "$2" _rivetmsp_put "$3" "$4"
}
_rivetmsp_put() {
    local src="$1" name="$2" tmp=".partial.$$.${RANDOM}${RANDOM}"
    if ( umask 077; dd if="${src}" of="./${tmp}" bs=1M conv=excl status=none ) && mv -fT -- "./${tmp}" "./${name}"; then return 0; fi
    rm -f -- "./${tmp}"
    return 1
}

# rivetmsp_safe_copy SRC DEST: root's own copy of a file that sits in a folder the web user can write: a plain file with one hard link, never
# opened through a link, the same file before and after. No fixed size limit: it must fit twice in the free space beside DEST (the copy and what
# is decrypted from it), and no more than its size is read. The reason for a refusal goes to stderr.
rivetmsp_safe_copy() {
    local p="$1" out="$2" before after size free why
    [[ ! -L "${p}" ]] || { echo "'${p}' is a symlink; refusing to follow it as root." >&2; return 1; }
    before="$(stat -c '%F|%d:%i:%h:%s' -- "${p}" 2>/dev/null)" || { echo "'${p}' does not exist." >&2; return 1; }
    [[ "${before}" == "regular file|"* || "${before}" == "regular empty file|"* ]] || { echo "'${p}' is not a regular file; refusing to open it as root." >&2; return 1; }
    [[ "${before%:*}" == *:1 ]] || { echo "'${p}' has more than one hard link; refusing it." >&2; return 1; }
    size="${before##*:}"
    free="$(df -P -B1 -- "$(dirname -- "${out}")" 2>/dev/null | awk 'NR==2 {print $4}' || true)"
    if [[ "${free}" =~ ^[0-9]+$ ]] && (( size > free / 2 )); then
        echo "not enough free space in $(dirname -- "$(dirname -- "${out}")"): the archive is ${size} bytes, the drill needs twice that and ${free} are free. Set TMPDIR to a folder on a larger disk." >&2
        return 1
    fi
    if ! why="$( umask 077; LC_ALL=C timeout 3600 dd if="${p}" of="${out}" bs=1M iflag=nofollow,nonblock,fullblock,count_bytes count="$(( size + 1 ))" status=none 2>&1 )"; then
        rm -f -- "${out}"; echo "'${p}' could not be copied: ${why:-timed out}" >&2; return 1
    fi
    after="$(stat -c '%F|%d:%i:%h:%s' -- "${p}" 2>/dev/null || true)"
    [[ "${after}" == "${before}" && ! -L "${p}" ]] || { rm -f -- "${out}"; echo "'${p}' changed or was replaced while being copied." >&2; return 1; }
}
