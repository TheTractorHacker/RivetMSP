#!/usr/bin/env bash
# RivetMSP — fresh company installer.
#
# Stands up a brand-new, standalone instance of this app on a fresh Ubuntu/
# Debian box, or adds ANOTHER company's independent instance (own vhost, own
# database, own database user) alongside one or more instances already
# running on the same box. This is NOT a multi-tenant installer — every
# company gets its own separate database and its own separate config.php.
#
# Usage:
#   sudo deploy/install.sh --domain=itflow.example.com [options]
#   sudo deploy/install.sh --help
#
# See print_help() below for the full flag reference.
set -Eeuo pipefail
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
# No silent exits: whatever command stops the install is named (the text as written, so no expanded secrets).
trap 'echo "[FAIL] install.sh stopped at line ${LINENO}: ${BASH_COMMAND}" >&2' ERR

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
# shellcheck source=./lib/common.sh
source "${SCRIPT_DIR}/lib/common.sh"
# shellcheck source=./lib/pkg_guard.sh
source "${SCRIPT_DIR}/lib/pkg_guard.sh"
# shellcheck source=./lib/php_repo.sh
source "${SCRIPT_DIR}/lib/php_repo.sh"

# ---------------------------------------------------------------------------
# Constants
# ---------------------------------------------------------------------------
REPO_URL="https://github.com/TheTractorHacker/RivetMSP.git"
REPO_BRANCH="master"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
TEMPLATES_DIR="${SCRIPT_DIR}/templates"
LOG_FILE="/var/log/itflow-install.log"
# The PHP this installs; must satisfy composer.json's require.php (tests/lib/check_php_version.sh fails CI when it does not).
PHP_VERSION="8.5"
PHP_SOCK="/run/php/php${PHP_VERSION}-fpm.sock"

# Base packages needed regardless of PHP version. gettext-base provides
# envsubst (used to render the nginx vhost template); rsync is used when
# install.sh is run from inside an already-cloned checkout (see
# provision_app_code). Both are near-universally preinstalled on Ubuntu, but
# are listed explicitly so a minimal/container base image still works.
REQUIRED_BASE_PACKAGES=(nginx mariadb-server redis-server certbot python3-certbot-nginx ufw fail2ban git composer openssl unattended-upgrades gettext-base rsync curl iproute2 acl)

# php8.5-mysqli is not a real package name — mysqli/pdo_mysql
# ship together in php8.5-mysql. php8.5-sodium does not exist either:
# libsodium has been a PHP core (bundled) extension since PHP 7.2, so it
# comes for free with php8.5-common (a dependency of every package below).
REQUIRED_PHP_PACKAGES=("php${PHP_VERSION}-fpm" "php${PHP_VERSION}-cli" "php${PHP_VERSION}-mysql" "php${PHP_VERSION}-curl" "php${PHP_VERSION}-gd" "php${PHP_VERSION}-mbstring" "php${PHP_VERSION}-intl" "php${PHP_VERSION}-xml" "php${PHP_VERSION}-zip" "php${PHP_VERSION}-bcmath")

# Every uploads/* subdirectory the application writes to, all already
# tracked in git with a placeholder `index.php` (denies directory listing)
# except `contracts`, which .gitignore excludes entirely.
UPLOAD_SUBDIRS=(contracts clients custom documents document_templates expenses recurring_tickets settings users tmp tickets ticket_templates)

# ---------------------------------------------------------------------------
# Options (defaults — populated by parse_args)
# ---------------------------------------------------------------------------
DOMAIN=""
APP_DIR=""
DB_NAME=""
PROXY_MODE=0
TRUSTED_PROXIES=""   # MSP-DS-158: --trusted-proxy=<address/CIDR> (repeatable); proxy mode only
DEFAULT_VHOST=0
SKIP_FIREWALL=0
SKIP_FAIL2BAN=0
SKIP_TLS=0
NON_INTERACTIVE=0
CERTBOT_EMAIL=""
ADMIN_NAME=""
ADMIN_EMAIL=""
ADMIN_PASSWORD=""
LOCALE=""
TIMEZONE=""
CURRENCY=""
COMPANY_NAME=""
COUNTRY=""
ADDRESS=""
CITY=""
STATE=""
ZIP=""
PHONE=""
COMPANY_EMAIL=""
WEBSITE=""
COMPOSER_RAN=0
RESTORE_FROM=""
RESTORE_PASSPHRASE_FILE=""
RESTORE_KEY_FILE=""
INSTALL_BACKUP_TIMERS=0
WITH_BUILD_HOST=""   # "" = ask (interactive only), 1 = --with-build-host, 0 = --no-build-host

# Populated later in main(), after DOMAIN/PROXY_MODE/SKIP_TLS are known.
NEED_CERTBOT=0
SSL_CERT_PATH=""
SSL_CERT_KEY_PATH=""
DB_PASSWORD=""

# ---------------------------------------------------------------------------
# Help / argument parsing
# ---------------------------------------------------------------------------
print_help() {
    cat <<'EOF'
RivetMSP — fresh company installer

Usage:
  sudo deploy/install.sh --domain=<fqdn> [options]

Required:
  --domain=<fqdn>          Public hostname for this instance, e.g.
                            itflow.example.com. Only [a-zA-Z0-9.-] allowed —
                            this value is interpolated into a generated
                            nginx config and shell commands.

Deployment options:
  --app-dir=<path>          Webroot for this instance (default: /var/www/<domain>)
  --db-name=<name>          MariaDB database + username (default: derived
                            from --domain, sanitized to [a-z0-9_])
  --proxy-mode              This box sits behind an existing external reverse
                            proxy that already terminates public TLS
                            elsewhere. Skips certbot; generates a self-signed
                            backend cert instead, and configures the vhost so
                            nginx's own redirects stay relative (no internal
                            hostname/port ever leaks to an end user).
  --trusted-proxy=<addr/CIDR>  With --proxy-mode: the reverse proxy's address (repeat or
                            comma-separate for several). nginx then takes the visitor's
                            address from X-Forwarded-For (real_ip), so login lockouts and
                            rate limits work per visitor instead of per proxy.
  --default-vhost           Use this instance for requests sent to the server's
                            IP address. Set on only one vhost per nginx port.
  --skip-tls                 Skip certbot AND proxy-mode's redirect tweaks —
                            serve a self-signed cert directly and leave real
                            TLS for you to configure later (e.g. no public
                            DNS yet). Implies --email is not required.
  --install-backup-timers    Also install systemd timers for the encrypted
                            backup (deploy/backup.sh, 02:30) and its restore
                            drill (deploy/restore_drill.sh, 03:30), creating
                            /etc/itflow/backup-passphrase if it does not exist
                            (COPY IT OFFLINE: without it the archives cannot be
                            opened). Off by default. Off-site copies switch on
                            by creating /etc/itflow/offsite.conf from
                            deploy/etc/offsite.conf.example. See
                            docs/RECOVERY_RUNBOOK.md.
  --with-build-host          Also install the RMM Agent Builder (build the agent
                            .exe/.msi on this server from the web UI): runs
                            deploy/setup-build-host.sh after the install (Docker,
                            a locked-down 'rivetit-build' account, a pinned and
                            SHA-256-checked build script, a systemd timer).
                            Docker group membership is root-equivalent for that
                            account. Without this flag, or --no-build-host, an
                            interactive install asks; a --non-interactive one
                            installs nothing. Can be run later on its own:
                            sudo /usr/local/lib/rivetmsp-deploy/setup-build-host.sh --app-dir=<app folder>
  --no-build-host            Do not install it and do not ask.
  --skip-firewall            Do not touch ufw.
  --skip-fail2ban             Do not touch fail2ban.
  --non-interactive           Fail instead of prompting for anything missing.
                            Requires --admin-name, --admin-email,
                            --admin-password, --locale, --timezone,
                            --currency, --company-name, --country, and
                            --email (unless --proxy-mode, --skip-tls, or
                            --restore-from).

Certificates:
  --email=<address>          Contact email for Let's Encrypt registration.
                            Required unless --proxy-mode or --skip-tls.

First admin user (optional — omitted values are prompted for interactively
unless --non-interactive; ignored entirely with --restore-from):
  --admin-name=<name>
  --admin-email=<address>
  --admin-password=<password>   WARNING: exposed via `ps` while setup runs
                            UNLESS you leave this flag out — install.sh then
                            forwards nothing and setup_cli.php's own
                            interactive prompt never touches argv either.
                            When this flag IS given, install.sh still keeps
                            it off setup_cli.php's own argv (forwarded via
                            the ITFLOW_ADMIN_PASSWORD environment variable
                            instead) — but it IS visible on install.sh's
                            OWN command line and shell history. Prefer the
                            interactive prompt whenever you have a terminal.

Company / localization details (optional — same prompt-if-omitted rule,
ignored entirely with --restore-from):
  --locale=<locale>              e.g. en_US
  --timezone=<tz>                 e.g. America/New_York
  --currency=<code>                e.g. USD
  --company-name=<name>
  --country=<name>
  --address=<address>
  --city=<city>
  --state=<state>
  --zip=<zip>
  --phone=<phone>
  --company-email=<address>
  --website=<url>

Restore onto this new box instead of a fresh company setup (both required
together; every company/localization/admin-user option above is ignored):
  --restore-from=<path>            Path to a backup-*.tar.gz.enc produced by
                            deploy/backup.sh.
  --restore-passphrase-file=<path>  600-permission file holding the
                            passphrase that backup was encrypted with.
  --restore-key-file=<path>         Optional: the offline copy of the Core key
                            file (keys.json) of the instance that was backed up
                            (installed as /etc/rivetmsp/keys.json). Needed when
                            that instance had a key file (docs/KEY_MANAGEMENT.md).

  --help                           Show this help and exit.

Adding another company to a box that already runs a RivetMSP instance:
re-run this exact script with a different --domain (and, if sharing the
box, a different --db-name). Already-installed packages and an
already-active firewall/fail2ban are detected and left alone.
EOF
}

parse_args() {
    local arg
    for arg in "$@"; do
        case "${arg}" in
            --domain=*)              DOMAIN="${arg#*=}" ;;
            --app-dir=*)              APP_DIR="${arg#*=}" ;;
            --db-name=*)               DB_NAME="${arg#*=}" ;;
            --proxy-mode)               PROXY_MODE=1 ;;
            --trusted-proxy=*)          TRUSTED_PROXIES="${TRUSTED_PROXIES:+${TRUSTED_PROXIES},}${arg#*=}" ;;
            --default-vhost)            DEFAULT_VHOST=1 ;;
            --skip-tls)                 SKIP_TLS=1 ;;
            --install-backup-timers)    INSTALL_BACKUP_TIMERS=1 ;;
            --with-build-host)            WITH_BUILD_HOST=1 ;;
            --no-build-host)              WITH_BUILD_HOST=0 ;;
            --skip-firewall)             SKIP_FIREWALL=1 ;;
            --skip-fail2ban)              SKIP_FAIL2BAN=1 ;;
            --non-interactive)             NON_INTERACTIVE=1 ;;
            --email=*)                     CERTBOT_EMAIL="${arg#*=}" ;;
            --admin-name=*)                 ADMIN_NAME="${arg#*=}" ;;
            --admin-email=*)                 ADMIN_EMAIL="${arg#*=}" ;;
            --admin-password=*)               ADMIN_PASSWORD="${arg#*=}" ;;
            --locale=*)                        LOCALE="${arg#*=}" ;;
            --timezone=*)                       TIMEZONE="${arg#*=}" ;;
            --currency=*)                        CURRENCY="${arg#*=}" ;;
            --company-name=*)                     COMPANY_NAME="${arg#*=}" ;;
            --country=*)                            COUNTRY="${arg#*=}" ;;
            --address=*)                             ADDRESS="${arg#*=}" ;;
            --city=*)                                  CITY="${arg#*=}" ;;
            --state=*)                                  STATE="${arg#*=}" ;;
            --zip=*)                                     ZIP="${arg#*=}" ;;
            --phone=*)                                     PHONE="${arg#*=}" ;;
            --company-email=*)                              COMPANY_EMAIL="${arg#*=}" ;;
            --website=*)                                      WEBSITE="${arg#*=}" ;;
            --restore-from=*)                                   RESTORE_FROM="${arg#*=}" ;;
            --restore-passphrase-file=*)                          RESTORE_PASSPHRASE_FILE="${arg#*=}" ;;
            --restore-key-file=*)                                 RESTORE_KEY_FILE="${arg#*=}" ;;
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
    [[ -n "${DOMAIN}" ]] || { print_help; die "--domain is required."; }
    [[ "${DOMAIN}" =~ ^[a-zA-Z0-9.-]+$ ]] || die "--domain contains characters other than [a-zA-Z0-9.-]: '${DOMAIN}'"

    if [[ -z "${APP_DIR}" ]]; then
        APP_DIR="/var/www/${DOMAIN}"
    fi
    [[ "${APP_DIR}" == /* ]] || die "--app-dir must be an absolute path (got: ${APP_DIR})"

    if [[ -z "${DB_NAME}" ]]; then
        DB_NAME="$(printf '%s' "${DOMAIN}" | tr 'A-Z.-' 'a-z__' | tr -cd 'a-z0-9_')"
    fi
    [[ "${DB_NAME}" =~ ^[a-z0-9_]+$ ]] || die "--db-name resolved to '${DB_NAME}', which isn't [a-z0-9_]-only. Pass --db-name explicitly."

    if [[ -n "${RESTORE_FROM}" || -n "${RESTORE_PASSPHRASE_FILE}" ]]; then
        [[ -n "${RESTORE_FROM}" && -n "${RESTORE_PASSPHRASE_FILE}" ]] \
            || die "--restore-from and --restore-passphrase-file must be given together."
        [[ -f "${RESTORE_FROM}" ]] || die "--restore-from '${RESTORE_FROM}' does not exist."
        [[ -f "${RESTORE_PASSPHRASE_FILE}" ]] || die "--restore-passphrase-file '${RESTORE_PASSPHRASE_FILE}' does not exist."
        [[ -z "${RESTORE_KEY_FILE}" || -f "${RESTORE_KEY_FILE}" ]] || die "--restore-key-file '${RESTORE_KEY_FILE}' does not exist."
        local pf_perm
        pf_perm="$(stat -c '%a' "${RESTORE_PASSPHRASE_FILE}")"
        [[ "${pf_perm: -2}" == "00" ]] || die "--restore-passphrase-file '${RESTORE_PASSPHRASE_FILE}' has permissions ${pf_perm} (group/other can access it). Expected 600. Fix with: chmod 600 '${RESTORE_PASSPHRASE_FILE}'"
    fi

    if [[ "${NON_INTERACTIVE}" -eq 1 && -z "${RESTORE_FROM}" ]]; then
        local -a missing=()
        [[ -n "${ADMIN_NAME}" ]]     || missing+=(--admin-name)
        [[ -n "${ADMIN_EMAIL}" ]]    || missing+=(--admin-email)
        [[ -n "${ADMIN_PASSWORD}" ]] || missing+=(--admin-password)
        [[ -n "${LOCALE}" ]]         || missing+=(--locale)
        [[ -n "${TIMEZONE}" ]]       || missing+=(--timezone)
        [[ -n "${CURRENCY}" ]]       || missing+=(--currency)
        [[ -n "${COMPANY_NAME}" ]]   || missing+=(--company-name)
        [[ -n "${COUNTRY}" ]]        || missing+=(--country)
        if [[ "${PROXY_MODE}" -eq 0 && "${SKIP_TLS}" -eq 0 ]]; then
            [[ -n "${CERTBOT_EMAIL}" ]] || missing+=(--email)
        fi
        [[ "${#missing[@]}" -eq 0 ]] || die "--non-interactive requires: ${missing[*]}"
    fi

    if [[ "${PROXY_MODE}" -eq 0 && "${SKIP_TLS}" -eq 0 && -z "${CERTBOT_EMAIL}" && "${NON_INTERACTIVE}" -eq 0 ]]; then
        read -r -p "Let's Encrypt contact email for ${DOMAIN}: " CERTBOT_EMAIL
        [[ -n "${CERTBOT_EMAIL}" ]] || die "--email is required for a direct-TLS install (or pass --proxy-mode / --skip-tls)."
    fi

    ask_build_host
}

# RMM Agent Builder (deploy/setup-build-host.sh): asked only when no flag decided it and a person is at the keyboard.
ask_build_host() {
    [[ -z "${WITH_BUILD_HOST}" ]] || return 0
    if [[ "${NON_INTERACTIVE}" -eq 1 || ! -t 0 ]]; then
        WITH_BUILD_HOST=0
        return 0
    fi
    local answer
    read -r -p "Would you like to install the RMM Agent Builder (build the agent .exe/.msi on this server from the web UI)? [y/N] " answer
    if [[ "${answer}" =~ ^[Yy]([Ee][Ss])?$ ]]; then
        WITH_BUILD_HOST=1
    else
        WITH_BUILD_HOST=0
    fi
}

# Runs after the application is installed and migrated. A failure never fails the install: the helper can be re-run on its own.
install_build_host() {
    [[ "${WITH_BUILD_HOST}" == "1" ]] || return 0
    info "Installing the RMM Agent Builder (deploy/setup-build-host.sh)"
    local url_args=()
    [[ "${SKIP_TLS}" -eq 1 && "${PROXY_MODE}" -ne 1 ]] || url_args=(--site-url="https://${DOMAIN}")
    if ! "${SCRIPT_DIR}/setup-build-host.sh" --yes --app-dir="${APP_DIR}" "${url_args[@]}"; then
        warn "The RMM Agent Builder setup did not finish. The rest of the install is fine; run 'sudo ${SCRIPT_DIR}/setup-build-host.sh' to retry (add --site-url=https://... if the site address is not set yet)."
    fi
}

setup_logging() {
    touch "${LOG_FILE}"
    chmod 640 "${LOG_FILE}"
    chown root:root "${LOG_FILE}"
    exec > >(tee -a "${LOG_FILE}") 2>&1
    set -x
}

# ---------------------------------------------------------------------------
# 1. Packages
# ---------------------------------------------------------------------------
# check_packages PACKAGE...: what installing the missing ones would do, worked out before anything is installed (lib/pkg_guard.sh).
check_packages() {
    local pkg
    local -a wanted=()
    for pkg in "$@"; do
        package_installed "${pkg}" || wanted+=("${pkg}")
    done
    [[ "${#wanted[@]}" -eq 0 ]] || pkg_guard_apt install -y "${wanted[@]}"
}

apt_install_if_missing() {
    local -a missing=()
    local pkg
    for pkg in "$@"; do
        package_installed "${pkg}" || missing+=("${pkg}")
    done
    if [[ "${#missing[@]}" -gt 0 ]]; then
        pkg_guard_apt install -y "${missing[@]}"
        info "Installing packages: ${missing[*]}"
        # One retry after refreshing the package lists: a mirror that rotated a package out (404) between the
        # earlier `apt-get update` and now makes the first attempt fail on an otherwise healthy box.
        if ! DEBIAN_FRONTEND=noninteractive apt-get install -y --no-remove "${missing[@]}"; then
            warn "apt-get install failed; refreshing package lists and retrying once."
            apt-get update -qq
            DEBIAN_FRONTEND=noninteractive apt-get install -y --no-remove "${missing[@]}"
        fi
    else
        info "Requested packages already installed, skipping apt-get install for: $*"
    fi
}

# Every instance on a box includes one nginx snippet that names one PHP-FPM socket, so installing this one can move the others to
# PHP ${PHP_VERSION}. Say so and ask, before anything changes.
confirm_shared_snippet_move() {
    local moved answer=""
    moved="$(nginx_snippet_shared_move /etc/nginx/snippets/itflow-locations.conf "${PHP_VERSION}" /etc/nginx/sites-enabled "${DOMAIN}")"
    [[ -n "${moved}" ]] || return 0
    warn "These other sites on this server will also move to PHP ${PHP_VERSION} (shared nginx snippet; cron's /usr/bin/php may change too): ${moved//$'\n'/, }"
    warn "Update each of them to a release that runs on PHP ${PHP_VERSION} (docs/UPDATING.md)."
    [[ "${NON_INTERACTIVE}" -eq 0 && -t 0 ]] || die "Not continuing without a confirmation. Run the installer in a terminal and answer the question; nothing was changed."
    read -r -p "Move them too and continue? [y/N] " answer
    [[ "${answer}" =~ ^[Yy]([Ee][Ss])?$ ]] || die "Stopped; nothing was changed."
}

# Enables and starts a unit this install cannot do without, and says which one failed and where to look.
ensure_service() {
    systemctl enable --now "$1" || die "Could not enable and start $1. Check 'systemctl status $1' and 'journalctl -u $1', fix it, then re-run the installer."
}

install_packages() {
    info "Refreshing apt package index..."
    apt-get update -qq

    # An installed MariaDB server is left out of the list, so it keeps its version.
    local -a base=() first=()
    mapfile -t base < <(pkg_guard_without_installed_mariadb "${REQUIRED_BASE_PACKAGES[@]}")
    [[ "${#base[@]}" -eq "${#REQUIRED_BASE_PACKAGES[@]}" ]] || info "MariaDB is already installed: keeping it."
    # Checked before any package or repository is added. PHP is part of it when the configured repositories have it.
    php_repo_tested_system "${OS_ID}" "${OS_CODENAME}" || php_repo_untested_system "${REQUIRED_PHP_PACKAGES[@]}"
    first=("${base[@]}")
    if apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then first+=("${REQUIRED_PHP_PACKAGES[@]}"); fi
    check_packages "${first[@]}"

    if php_repo_tested_system "${OS_ID}" "${OS_CODENAME}" && ! apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1; then
        # Ubuntu 24.04 only; 26.04 stops here, with no third-party repository added (lib/php_repo.sh).
        php_repo_require_sury "${OS_ID}" "${OS_CODENAME}"
        announce "Adding ${SURY_PHP_URI} to provide PHP ${PHP_VERSION} (Ubuntu 24.04's own PHP is 8.3). It also carries newer builds of some system libraries; installing PHP upgrades the ones it needs."
        apt_install_if_missing ca-certificates curl gpg
        php_repo_add_sury "${OS_CODENAME}"
        if ! ( apt-get update -qq || die "apt-get update failed with the new source."
               apt-cache show "php${PHP_VERSION}-fpm" >/dev/null 2>&1 || die "apt still does not offer php${PHP_VERSION}-fpm (is packages.sury.org reachable?)."
               check_packages "${base[@]}" "${REQUIRED_PHP_PACKAGES[@]}" ); then
            php_repo_remove_added
            apt-get update -qq || true
            die "Stopped before installing PHP. A repository added by this run was removed again."
        fi
    fi

    apt_install_if_missing "${base[@]}" "${REQUIRED_PHP_PACKAGES[@]}"

    # A package that was already installed may be stopped or disabled, so do not rely on apt having started it.
    ensure_service "php${PHP_VERSION}-fpm"
    ensure_service mariadb
    ensure_service nginx
    success "Packages ready."
}

# ---------------------------------------------------------------------------
# 2. Application code
# ---------------------------------------------------------------------------
provision_app_code() {
    if [[ -f "${APP_DIR}/config.php" ]]; then
        info "config.php already exists at ${APP_DIR} — treating this as a re-run against an already-set-up instance; leaving application code alone."
        return 0
    fi

    if [[ -d "${APP_DIR}" && -n "$(ls -A "${APP_DIR}" 2>/dev/null)" ]]; then
        info "${APP_DIR} already exists and is non-empty; assuming a previous partial run and leaving existing files in place where possible."
    fi
    mkdir -p "${APP_DIR}"

    if [[ -f "${REPO_ROOT}/scripts/setup_cli.php" ]]; then
        info "Running from inside an existing checkout (${REPO_ROOT}) — copying it into ${APP_DIR} instead of cloning fresh."
        # uploads/ and backups/: only the guard files the release ships are copied, never the checkout's own data (first matching rule wins)
        rsync -a \
            --exclude='/config.php' \
            --exclude='/node_modules/' \
            --exclude='/.claude/' \
            --include='/uploads/.htaccess' \
            --include='/uploads/index.php' \
            --include='/uploads/*/' \
            --include='/uploads/*/index.php' \
            --exclude='/uploads/**' \
            --include='/backups/.htaccess' \
            --exclude='/backups/**' \
            "${REPO_ROOT}/" "${APP_DIR}/"
    else
        info "Cloning ${REPO_URL} (branch: ${REPO_BRANCH}) into ${APP_DIR}..."
        git clone --branch "${REPO_BRANCH}" --single-branch "${REPO_URL}" "${APP_DIR}"
    fi

    if [[ -f "${APP_DIR}/composer.json" ]] && command_exists composer; then
        COMPOSER_RAN=1
        info "Installing PHP dependencies via composer..."
        # RivetCore (rivet/rivet-core) is installed from its GitHub repository, so the server needs outbound access to github.com.
        # This repository also commits vendor/, so a failed download is survivable when RivetCore is already on disk.
        if ! ( cd "${APP_DIR}" && composer install --no-dev --optimize-autoloader --no-interaction ); then
            if [[ -f "${APP_DIR}/vendor/rivet/rivet-core/composer.json" ]]; then
                warn "composer install failed (is github.com reachable?); continuing with the RivetCore copy shipped in vendor/."
            else
                die "composer install failed and RivetCore is not on disk. Check that this server can reach github.com, then re-run the installer."
            fi
        fi
    fi
}

# restore_shipped_vendor(): this repository commits vendor/, and some Composer versions (2.7.1, Ubuntu 24.04) rewrite tracked files there
# during `composer install`, which later stops an update that changes them. Put them back as committed. Runs after set_file_permissions,
# so git runs as the owner of the files and never as root.
restore_shipped_vendor() {
    [[ "${COMPOSER_RAN}" -eq 1 && -d "${APP_DIR}/.git" ]] || return 0
    restore_vendor_files "${APP_DIR}" www-data
}

setup_upload_dirs() {
    info "Ensuring uploads/ and backups/ directories exist..."
    local d
    for d in "${UPLOAD_SUBDIRS[@]}"; do
        mkdir -p "${APP_DIR}/uploads/${d}"
        [[ -f "${APP_DIR}/uploads/${d}/index.php" ]] || : > "${APP_DIR}/uploads/${d}/index.php"
    done
    mkdir -p "${APP_DIR}/backups"
}

set_file_permissions() {
    info "Setting ownership (www-data:www-data) and permissions under ${APP_DIR}..."
    chown -R www-data:www-data "${APP_DIR}"
    # MSP-DS-34 RR1: record the web user in a root-controlled file; the root tooling takes the account it drops app code to from here.
    write_web_user_conf www-data
    find "${APP_DIR}" -type d -exec chmod 750 {} +
    find "${APP_DIR}" -type f -exec chmod 640 {} +
    # Widen only uploads/ and backups/ back to writable — everything else
    # (application code) stays read-only to the group.
    chmod -R u+rwX,g+rwX "${APP_DIR}/uploads" "${APP_DIR}/backups"
    if [[ -f "${APP_DIR}/scripts/setup_cli.php" ]]; then
        chmod u+x,g+x "${APP_DIR}/scripts/setup_cli.php"
    fi
    if [[ -f "${APP_DIR}/scripts/update_cli.php" ]]; then
        chmod u+x,g+x "${APP_DIR}/scripts/update_cli.php"
    fi
    if [[ -d "${APP_DIR}/deploy" ]]; then
        find "${APP_DIR}/deploy" -maxdepth 1 -name '*.sh' -exec chmod u+x,g+x {} +
    fi
    if [[ -d "${APP_DIR}/cron" ]]; then
        find "${APP_DIR}/cron" -maxdepth 1 -name '*.php' -exec chmod u+x,g+x {} +
    fi
}

# ---------------------------------------------------------------------------
# 3. Database
# ---------------------------------------------------------------------------
provision_database() {
    if [[ -f "${APP_DIR}/config.php" ]]; then
        info "config.php exists in ${APP_DIR} — leaving its database and user alone (re-run against an already-set-up instance)."
        return 0
    fi
    # No config.php: a new install, or a re-run after one that failed before writing it. A user or database left by that run gets the new
    # password and grants, but only when nothing else is using them.
    local existing
    existing="$(mysql -u root -N -e "SELECT (SELECT COUNT(*) FROM mysql.user WHERE user = '${DB_NAME}') + (SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = '${DB_NAME}')")"
    [[ "${existing}" == 0 ]] || db_account_reusable "${APP_DIR}" "${DB_NAME}"
    # "_" is a wildcard in a grant's database name (ex_com would also cover exacom): escape it.
    local db_grant="${DB_NAME//_/\\_}"

    info "Creating database and user '${DB_NAME}'..."
    local defaults_file
    defaults_file="$(mktemp)"
    register_tmpfile "${defaults_file}"
    chmod 600 "${defaults_file}"

    # Grants deliberately include CREATE/DROP at the database level (not
    # just table level within it) — deploy/restore.sh's DROP DATABASE +
    # CREATE DATABASE step, run later by this same user, needs exactly
    # this. CREATE VIEW: db.sql and RivetCore's migrations create the rpt_* reporting views; SHOW VIEW: mysqldump
    # (deploy/backup.sh) needs it to dump them. Nothing global, no SUPER/FILE/GRANT OPTION.
    mysql -u root <<SQL
CREATE DATABASE IF NOT EXISTS \`${DB_NAME}\`;
CREATE USER IF NOT EXISTS '${DB_NAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER '${DB_NAME}'@'localhost' IDENTIFIED BY '${DB_PASSWORD}';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES, CREATE VIEW, SHOW VIEW ON \`${db_grant}\`.* TO '${DB_NAME}'@'localhost';
FLUSH PRIVILEGES;
SQL
    # a wildcard grant an earlier installer made for this same user is replaced by the escaped one above
    if [[ "${db_grant}" != "${DB_NAME}" ]] && mysql -u root -N -r -e "SHOW GRANTS FOR '${DB_NAME}'@'localhost'" | grep -qF "ON \`${DB_NAME}\`.*"; then
        mysql -u root -e "REVOKE ALL PRIVILEGES ON \`${DB_NAME}\`.* FROM '${DB_NAME}'@'localhost'"
    fi
    rm -f "${defaults_file}"
    success "Database '${DB_NAME}' and user '${DB_NAME}'@'localhost' ready."
}

# ---------------------------------------------------------------------------
# 3b. Redis — shared box-level service, not per-instance
# ---------------------------------------------------------------------------
# includes/redis_functions.php hardcodes REDIS_HOST=127.0.0.1/REDIS_PORT=6380
# (6380, not redis' default 6379, to avoid colliding with an unrelated stack
# already using the default on the same box) for live ticket/chat push. It
# degrades gracefully if nothing answers there — the app still works, that
# one feature just silently stops — so this step is best-effort, not
# fatal-if-it-fails, and (like MariaDB/nginx) is a box-wide shared resource:
# every company instance on this box uses the SAME redis, so a second
# company's install.sh run must not reconfigure/restart one that's already
# correctly listening on 6380.
configure_redis() {
    local conf="/etc/redis/redis.conf"
    if [[ ! -f "${conf}" ]]; then
        warn "Expected ${conf} after installing redis-server but it's missing — skipping redis configuration. Live ticket/chat push will not work until this is fixed by hand."
        return 0
    fi

    if ss -tln 2>/dev/null | grep -q '127\.0\.0\.1:6380'; then
        info "redis-server already listening on 127.0.0.1:6380 — leaving it alone (shared across every instance on this box)."
        return 0
    fi

    info "Configuring redis-server to listen on 127.0.0.1:6380 (matching includes/redis_functions.php)..."
    if grep -qE '^port\s' "${conf}"; then
        sed -i 's/^port\s.*/port 6380/' "${conf}"
    else
        printf '\nport 6380\n' >> "${conf}"
    fi
    if ! grep -qE '^bind\s+127\.0\.0\.1' "${conf}"; then
        printf 'bind 127.0.0.1 -::1\n' >> "${conf}"
    fi

    systemctl restart redis-server
    if ! ss -tln 2>/dev/null | grep -q '127\.0\.0\.1:6380'; then
        warn "redis-server restarted but isn't listening on 127.0.0.1:6380 — check 'systemctl status redis-server' and ${conf} by hand. The app will run fine without it; live ticket/chat push just won't."
    else
        success "redis-server listening on 127.0.0.1:6380."
    fi
}

# ---------------------------------------------------------------------------
# 4. Certificate + nginx vhost
# ---------------------------------------------------------------------------
bootstrap_selfsigned_cert() {
    SSL_CERT_PATH="/etc/ssl/certs/${DOMAIN}.crt"
    SSL_CERT_KEY_PATH="/etc/ssl/private/${DOMAIN}.key"
    if [[ -f "${SSL_CERT_PATH}" && -f "${SSL_CERT_KEY_PATH}" ]]; then
        info "Certificate already present at ${SSL_CERT_PATH} — leaving it alone."
        return 0
    fi
    info "Bootstrapping a self-signed certificate for ${DOMAIN} (needed before nginx -t will accept a config referencing it)..."
    openssl req -x509 -nodes -days 3650 -newkey rsa:2048 \
        -keyout "${SSL_CERT_KEY_PATH}" -out "${SSL_CERT_PATH}" \
        -subj "/CN=${DOMAIN}" >/dev/null 2>&1
    chmod 600 "${SSL_CERT_KEY_PATH}"
    chmod 644 "${SSL_CERT_PATH}"
    chown root:root "${SSL_CERT_KEY_PATH}" "${SSL_CERT_PATH}"
}

render_nginx_vhost() {
    info "Deploying shared nginx locations snippet (if not already present)..."
    if [[ ! -f /etc/nginx/snippets/itflow-locations.conf ]] || ! cmp -s "${TEMPLATES_DIR}/itflow-locations.conf" /etc/nginx/snippets/itflow-locations.conf; then
        install -o root -g root -m 0644 "${TEMPLATES_DIR}/itflow-locations.conf" /etc/nginx/snippets/itflow-locations.conf
    fi

    local rate_limit_dest="/etc/nginx/conf.d/itflow-rate-limit.conf"
    if [[ ! -f "${rate_limit_dest}" ]]; then
        info "Writing shared login/setup rate-limit zone (once per box)..."
        cat > "${rate_limit_dest}" <<'EOF'
limit_req_zone $binary_remote_addr zone=itflow_login:10m rate=5r/m;
EOF
    fi

    info "Rendering nginx vhost for ${DOMAIN}..."
    local vhost_tmp
    vhost_tmp="$(mktemp)"
    register_tmpfile "${vhost_tmp}"

    local default_server=""
    if (( DEFAULT_VHOST )); then
        default_server="default_server"
    fi

    # shellcheck disable=SC2016
    DOMAIN="${DOMAIN}" APP_ROOT="${APP_DIR}" PHP_SOCK="${PHP_SOCK}" \
        DEFAULT_SERVER="${default_server}" \
        SSL_CERT_PATH="${SSL_CERT_PATH}" SSL_CERT_KEY_PATH="${SSL_CERT_KEY_PATH}" \
        envsubst '${DOMAIN} ${APP_ROOT} ${PHP_SOCK} ${SSL_CERT_PATH} ${SSL_CERT_KEY_PATH} ${DEFAULT_SERVER}' \
        < "${TEMPLATES_DIR}/nginx-vhost.conf.template" > "${vhost_tmp}"

    grep -q '__PROXY_MODE_BLOCK__' "${vhost_tmp}" \
        || die "Rendered vhost is missing the __PROXY_MODE_BLOCK__ sentinel — deploy/templates/nginx-vhost.conf.template may have been edited incompatibly."

    # Strip the template's documentation header FIRST (see that template's
    # own header comment for why this order matters — its prose quotes the
    # marker strings, which would otherwise give the sed below extra,
    # earlier matches and corrupt the result).
    local first_code_line
    first_code_line="$(grep -n -v -E '^#|^$' "${vhost_tmp}" | head -1 | cut -d: -f1)"
    [[ -n "${first_code_line}" && "${first_code_line}" -gt 1 ]] && sed -i "1,$((first_code_line - 1))d" "${vhost_tmp}"

    if [[ "${PROXY_MODE}" -eq 1 ]]; then
        sed -i '/# BEGIN DIRECT-TLS ONLY/,/# END DIRECT-TLS ONLY/d; /# __PROXY_MODE_BLOCK__/d; /# BEGIN PROXY-MODE ONLY/d; /# END PROXY-MODE ONLY/d' "${vhost_tmp}"
        apply_real_ip_block "${vhost_tmp}" "${TRUSTED_PROXIES}"   # MSP-DS-158
    else
        sed -i '/# BEGIN PROXY-MODE ONLY/,/# END PROXY-MODE ONLY/d; /# __PROXY_MODE_BLOCK__/d; /# BEGIN DIRECT-TLS ONLY/d; /# END DIRECT-TLS ONLY/d' "${vhost_tmp}"
    fi

    install -o root -g root -m 0644 "${vhost_tmp}" "/etc/nginx/sites-available/${DOMAIN}.conf"
    rm -f "${vhost_tmp}"

    if [[ ! -L "/etc/nginx/sites-enabled/${DOMAIN}.conf" ]]; then
        ln -s "/etc/nginx/sites-available/${DOMAIN}.conf" "/etc/nginx/sites-enabled/${DOMAIN}.conf"
    fi

    if ! nginx -t; then
        die "nginx -t failed after rendering the vhost for ${DOMAIN} — inspect /etc/nginx/sites-available/${DOMAIN}.conf before re-running."
    fi
    ensure_service nginx
    systemctl reload nginx || die "Could not reload nginx. Check 'systemctl status nginx' and 'journalctl -u nginx', fix it, then re-run the installer."
    success "nginx vhost for ${DOMAIN} live."
}

maybe_run_certbot() {
    if [[ "${PROXY_MODE}" -eq 1 || "${SKIP_TLS}" -eq 1 ]]; then
        info "Skipping certbot (--proxy-mode or --skip-tls) — serving the self-signed cert long-term."
        return 0
    fi
    announce "Requesting a Let's Encrypt certificate for ${DOMAIN} via certbot."
    if ! certbot --nginx -d "${DOMAIN}" -m "${CERTBOT_EMAIL}" --agree-tos --non-interactive --redirect; then
        warn "certbot failed for ${DOMAIN} — the self-signed cert is still in place, so the site is reachable over HTTPS with a browser warning. Common causes: DNS for ${DOMAIN} doesn't point at this box yet, or port 80/443 isn't reachable from the internet. Re-run 'certbot --nginx -d ${DOMAIN} -m ${CERTBOT_EMAIL} --agree-tos' by hand once that's fixed."
    else
        success "Let's Encrypt certificate issued for ${DOMAIN}."
    fi
}

# ---------------------------------------------------------------------------
# 5. PHP-FPM + MariaDB hardening (inline copies of harden.sh's steps 1-2 —
#    see deploy/README.md for why install.sh doesn't just call harden.sh)
# ---------------------------------------------------------------------------
apply_php_hardening() {
    local dest="/etc/php/${PHP_VERSION}/fpm/conf.d/99-itflow-hardening.ini"
    if [[ -f "${dest}" ]] && cmp -s "${TEMPLATES_DIR}/php-hardening.ini" "${dest}"; then
        info "PHP-FPM hardening already up to date at ${dest}."
        return 0
    fi
    install -o root -g root -m 0644 "${TEMPLATES_DIR}/php-hardening.ini" "${dest}"
    if ! php-fpm${PHP_VERSION} -t; then
        die "php-fpm${PHP_VERSION} -t failed after installing ${dest}. Not restarting php${PHP_VERSION}-fpm with a config that fails to validate — inspect the file and re-run."
    fi
    systemctl restart php${PHP_VERSION}-fpm || die "Could not restart php${PHP_VERSION}-fpm. Check 'journalctl -u php${PHP_VERSION}-fpm', fix it, then re-run the installer."
    success "PHP-FPM hardening applied."
}

apply_mariadb_hardening() {
    local dest="/etc/mysql/mariadb.conf.d/99-itflow-hardening.cnf"
    if [[ -f "${dest}" ]] && cmp -s "${TEMPLATES_DIR}/mariadb-hardening.cnf" "${dest}"; then
        info "MariaDB hardening already up to date at ${dest}."
        return 0
    fi
    install -o root -g root -m 0644 "${TEMPLATES_DIR}/mariadb-hardening.cnf" "${dest}"
    announce "Restarting mariadb to apply hardening (bind-address=127.0.0.1) — drops any existing remote connections."
    if ! systemctl restart mariadb; then
        error "mariadb failed to restart after applying ${dest}; rolling back."
        rm -f "${dest}"
        systemctl restart mariadb || die "mariadb did not come back up even after rollback — manual intervention required."
        die "Rolled back ${dest}; mariadb is back on its previous config. Investigate before re-applying hardening."
    fi
    success "MariaDB hardening applied."
}

# ---------------------------------------------------------------------------
# 6. Firewall + fail2ban
# ---------------------------------------------------------------------------
configure_firewall() {
    if [[ "${SKIP_FIREWALL}" -eq 1 ]]; then
        info "Skipping firewall configuration (--skip-firewall)."
        return 0
    fi
    local ssh_port
    ssh_port="$(detect_ssh_port)"
    # SSH must be allowed BEFORE `ufw enable`, or a fresh enable on a box
    # with no prior rules locks out the very session running this script.
    ufw allow "${ssh_port}/tcp" comment "RivetMSP install: SSH"
    ufw allow 80/tcp comment "RivetMSP install: HTTP"
    ufw allow 443/tcp comment "RivetMSP install: HTTPS"
    if [[ "${PROXY_MODE}" -eq 1 ]]; then
        ufw allow 8443/tcp comment "RivetMSP install: proxy-mode backend"
    fi
    if ufw status | grep -q "Status: active"; then
        info "ufw already active — rules above merged in."
    else
        announce "Enabling ufw (SSH/HTTP/HTTPS already allowed above)."
        ufw --force enable
    fi
    success "Firewall configured."
}

configure_fail2ban() {
    if [[ "${SKIP_FAIL2BAN}" -eq 1 ]]; then
        info "Skipping fail2ban configuration (--skip-fail2ban)."
        return 0
    fi
    install -o root -g root -m 0644 "${TEMPLATES_DIR}/jail-itflow.local" /etc/fail2ban/jail.d/itflow.local
    cat > /etc/fail2ban/filter.d/itflow-auth.conf <<'EOF'
[Definition]
failregex = ^<HOST> .* "POST /(login|post)\.php[^"]*" (401|403|429)
ignoreregex =
EOF
    if ! fail2ban-client -t >/dev/null 2>&1; then
        die "fail2ban config test failed after installing itflow jail/filter — inspect /etc/fail2ban/jail.d/itflow.local and /etc/fail2ban/filter.d/itflow-auth.conf."
    fi
    systemctl restart fail2ban
    success "fail2ban jails active."
}

# ---------------------------------------------------------------------------
# 7. Cron
# ---------------------------------------------------------------------------
install_cron() {
    local cron_file="/etc/cron.d/itflow-$(printf '%s' "${DOMAIN}" | tr -cd 'a-zA-Z0-9_-')"
    # cron/cron.php does NOT call the mail scripts: outbound mail (mail_queue.php) and email-to-ticket (ticket_email_parser.php) are their own
    # jobs, every minute like upstream ITFlow and the existing RivetMSP installs. Each one checks its own feature setting and stays idle until
    # an admin turns the feature on. The mail health alerts assume both run (docs/MAIL_INTAKE.md).
    cat > "${cron_file}" <<EOF
*/5 * * * * www-data /usr/bin/php ${APP_DIR}/cron/cron.php >> /var/log/itflow-cron.log 2>&1
* * * * * www-data /usr/bin/php ${APP_DIR}/cron/mail_queue.php >> /var/log/itflow-mail-queue-cron.log 2>&1
* * * * * www-data /usr/bin/php ${APP_DIR}/cron/ticket_email_parser.php >> /var/log/itflow-mail-parser-cron.log 2>&1
# Nightly restore drill of the newest in-app backup zip. Does nothing until an admin enables it (Admin > Backup > Restore drill).
45 3 * * * www-data /usr/bin/php ${APP_DIR}/cron/restore_drill.php >> /var/log/itflow-restore-drill-cron.log 2>&1
# Follows an agent build started from Administration > Endpoint agent > Agent updates and publishes it when asked to. Exits at once when no build is running.
*/5 * * * * www-data /usr/bin/php ${APP_DIR}/cron/agent_build_check.php >> /var/log/itflow-agent-build-cron.log 2>&1
EOF
    # cron's ">>" cannot create a file in /var/log as www-data; a missing log file silently stops the job.
    for _log in /var/log/itflow-cron.log /var/log/itflow-mail-queue-cron.log /var/log/itflow-mail-parser-cron.log /var/log/itflow-restore-drill-cron.log /var/log/itflow-agent-build-cron.log; do
        [[ -f "${_log}" ]] || install -m 640 -o www-data -g adm /dev/null "${_log}"
    done
    chmod 644 "${cron_file}"
    chown root:root "${cron_file}"
    info "Cron entries installed at ${cron_file} (cron.php every 5 minutes, mail queue and parser every minute, restore drill nightly; inert until enabled in the app's own Settings)."
}

# ---------------------------------------------------------------------------
# 7b. Backup + restore-drill systemd timers (opt-in: --install-backup-timers)
# ---------------------------------------------------------------------------
# Renders deploy/templates/itflow-backup.{service,timer} and itflow-restore-drill.{service,timer} for THIS instance under a name
# that carries the domain (two instances on one box need distinct unit names), generates the passphrase file if there is none, and
# enables the timers. Skipped when a backup unit for this app directory already exists (an older hand-installed itflow-backup.*),
# so a box is never backed up twice. The off-site copy is NOT set up here: it switches on when /etc/itflow/offsite.conf exists.
install_backup_timers() {
    if [[ "${INSTALL_BACKUP_TIMERS}" -ne 1 ]]; then
        info "Skipping backup timers (pass --install-backup-timers to install them; see docs/RECOVERY_RUNBOOK.md)."
        return 0
    fi
    local safe_name unit_dir="/etc/systemd/system" tpl="${SCRIPT_DIR}/templates" pass_file="/etc/itflow/backup-passphrase" f
    safe_name="$(printf '%s' "${DOMAIN}" | tr -c 'a-zA-Z0-9' '-')"

    for f in "${unit_dir}"/itflow-backup*.service "${unit_dir}"/rivetmsp-backup*.service; do
        [[ -f "${f}" ]] || continue
        if grep -Fq -- "--app-dir=${APP_DIR}" "${f}"; then
            warn "A backup unit for ${APP_DIR} already exists (${f}); leaving the backup timers as they are."
            return 0
        fi
    done

    install -d -m 700 -o root -g root /etc/itflow
    if [[ ! -f "${pass_file}" ]]; then
        openssl rand -base64 48 > "${pass_file}"
        chmod 600 "${pass_file}"; chown root:root "${pass_file}"
        warn "Created ${pass_file}. COPY IT TO AN OFFLINE PLACE NOW (password manager vault + a printed sealed copy): every encrypted backup is unreadable without it."
    fi

    # The timers run as root: they execute a root-owned copy, never the web-user-writable app tree (MSP-DS-34).
    RIVETMSP_NONINTERACTIVE="${NON_INTERACTIVE}" bash "${SCRIPT_DIR}/install-trusted-tooling.sh"

    local unit
    for unit in backup restore-drill; do
        sed "s|\${APP_DIR}|${APP_DIR}|g" "${tpl}/itflow-${unit}.service" > "${unit_dir}/rivetmsp-${unit}-${safe_name}.service"
        sed "s|\${APP_DIR}|${APP_DIR}|g" "${tpl}/itflow-${unit}.timer"   > "${unit_dir}/rivetmsp-${unit}-${safe_name}.timer"
        chmod 644 "${unit_dir}/rivetmsp-${unit}-${safe_name}.service" "${unit_dir}/rivetmsp-${unit}-${safe_name}.timer"
        # A timer fires the service of the same name.
    done
    systemctl daemon-reload
    systemctl enable --now "rivetmsp-backup-${safe_name}.timer" "rivetmsp-restore-drill-${safe_name}.timer"
    success "Installed backup timers: rivetmsp-backup-${safe_name}.timer (02:30) and rivetmsp-restore-drill-${safe_name}.timer (03:30)."
    info "Next: create /etc/itflow/offsite.conf for an off-site copy, and the drill_% database account for the restore drill (docs/RECOVERY_RUNBOOK.md)."
}

# ---------------------------------------------------------------------------
# 8. Application setup — fresh company, or restore onto this new box
# ---------------------------------------------------------------------------

# verify_setup_completed(): scripts/setup_cli.php's every failure path is a
# plain `die("some message\n")` — PHP's die()/exit() with a STRING argument
# always prints it and exits 0 (only an *integer* argument sets a non-zero
# status). Confirmed live: `php -r 'die("x\n");'` exits 0. That means the
# shell exit code from invoking setup_cli.php below is NOT a reliable
# success signal — a mid-run failure (bad email, DB error, a malformed
# db.sql statement) looks identical, at the shell level, to a clean run.
# The one reliable signal is config.php's own trailing
# `$config_enable_setup = 0;` line, appended as the LAST thing the script
# does only after every earlier step succeeded — the same flag
# includes/redirect_if_setup_enabled.php itself gates the whole app on.
verify_setup_completed() {
    if [[ ! -f "${APP_DIR}/config.php" ]]; then
        die "scripts/setup_cli.php did not produce ${APP_DIR}/config.php (see its output above for the actual failure — its exit code alone cannot be trusted, see this function's comment)."
    fi
    if ! grep -qE '^\$config_enable_setup\s*=\s*0\s*;' "${APP_DIR}/config.php"; then
        die "scripts/setup_cli.php wrote ${APP_DIR}/config.php but never reached its final step (missing \$config_enable_setup = 0;) — it died partway through (see its output above for the actual failure). Remove ${APP_DIR}/config.php and re-run to retry."
    fi
}

run_fresh_setup() {
    if [[ -f "${APP_DIR}/config.php" ]]; then
        # MSP-DS-172: an earlier run that died midway leaves a config.php without the closing "$config_enable_setup = 0;" line, and the public
        # /setup wizard stays open on it. Never treat that as "already set up".
        verify_setup_completed
        info "config.php already exists — skipping application setup (already set up)."
        return 0
    fi

    info "Running the application's own CLI installer (scripts/setup_cli.php) as www-data..."
    local -a setup_args=(
        --host=localhost
        --username="${DB_NAME}"
        --database="${DB_NAME}"
        --base-url="${DOMAIN}"
        --locale="${LOCALE}"
        --timezone="${TIMEZONE}"
        --currency="${CURRENCY}"
        --company-name="${COMPANY_NAME}"
        --country="${COUNTRY}"
        --address="${ADDRESS}"
        --city="${CITY}"
        --state="${STATE}"
        --zip="${ZIP}"
        --phone="${PHONE}"
        --company-email="${COMPANY_EMAIL}"
        --website="${WEBSITE}"
        --user-name="${ADMIN_NAME}"
        --user-email="${ADMIN_EMAIL}"
    )
    [[ "${NON_INTERACTIVE}" -eq 1 ]] && setup_args+=(--non-interactive)

    # MSP-DS-95: the passwords travel in the environment (sudo --preserve-env), never on the argv of sudo/env where /proc/PID/cmdline shows them
    ( cd "${APP_DIR}/scripts" && export ITFLOW_DB_PASSWORD="${DB_PASSWORD}" ITFLOW_ADMIN_PASSWORD="${ADMIN_PASSWORD}" && sudo --preserve-env=ITFLOW_DB_PASSWORD,ITFLOW_ADMIN_PASSWORD -u www-data env RIVETMSP_SKIP_KEYFILE=1 php setup_cli.php "${setup_args[@]}" < /dev/null 9>&- )
    verify_setup_completed
    success "Application setup complete."
    create_key_file

    chmod 640 "${APP_DIR}/config.php"
    chown www-data:www-data "${APP_DIR}/config.php"
}

# create_key_file(): the Core key file (docs/KEY_MANAGEMENT.md). setup_cli.php runs as www-data and cannot write /etc, so this runs as root
# after it: keys_cli.php generate creates /etc/rivetmsp 0755 (the web user must be able to traverse it) and keys.json root:www-data 0640, with the
# config.php key as kid k1. A failure is not fatal: the install carries on with the config.php key and prints the command to run later.
create_key_file() {
    info "Creating the Core key file (/etc/rivetmsp/keys.json)..."
    if ( cd "${APP_DIR}" && php scripts/keys_cli.php generate ); then
        success "Key file created. Back it up OFFLINE, apart from the database dump and the backup passphrase (docs/KEY_MANAGEMENT.md)."
    else
        warn "The key file was not created; the install uses the config.php key. Later, as root: php ${APP_DIR}/scripts/keys_cli.php generate"
    fi
}

# run_restore_setup(): writes config.php + a fresh db.sql schema via the
# SAME setup_cli.php path as a normal install, using throwaway placeholder
# values for every company/admin field — they exist for the few seconds
# between this call and deploy/restore.sh overwriting the whole database
# with the real backup, and are never actually used. Deliberately does NOT
# add a --config-only mode to setup_cli.php: that script's full run already
# produces exactly the "config.php exists, DB has SOME schema" precondition
# restore.sh requires, and restore.sh's own DROP DATABASE + re-import step
# replaces all of it moments later anyway.
run_restore_setup() {
    if [[ -f "${APP_DIR}/config.php" ]]; then
        die "config.php already exists at ${APP_DIR} — --restore-from is for a BRAND NEW instance only. Remove the existing config.php first if you really want to overwrite this instance (deploy/restore.sh can then be run directly against it), or point --app-dir at a fresh location."
    fi

    info "Restore mode: running scripts/setup_cli.php with throwaway placeholder values (overwritten by the real backup in a moment)..."
    local placeholder_password
    placeholder_password="$(gen_secret 32)"
    local -a setup_args=(
        --host=localhost
        --username="${DB_NAME}"
        --database="${DB_NAME}"
        --base-url="${DOMAIN}"
        --locale=en_US
        --timezone=UTC
        --currency=USD
        --company-name="Restoring"
        --country="United States"
        --address=""
        --city=""
        --state=""
        --zip=""
        --phone=""
        --company-email=""
        --website=""
        --user-name="Restore Placeholder"
        --user-email="restore-placeholder@example.com"
        --non-interactive
    )

    # MSP-DS-95: environment, not argv
    ( cd "${APP_DIR}/scripts" && export ITFLOW_DB_PASSWORD="${DB_PASSWORD}" ITFLOW_ADMIN_PASSWORD="${placeholder_password}" && sudo --preserve-env=ITFLOW_DB_PASSWORD,ITFLOW_ADMIN_PASSWORD -u www-data env RIVETMSP_SKIP_KEYFILE=1 php setup_cli.php "${setup_args[@]}" < /dev/null 9>&- )
    verify_setup_completed
    success "Placeholder setup complete."

    chmod 640 "${APP_DIR}/config.php"
    chown www-data:www-data "${APP_DIR}/config.php"

    announce "Running deploy/restore.sh to overwrite the placeholder instance with ${RESTORE_FROM}."
    local -a restore_key_args=()
    [[ -n "${RESTORE_KEY_FILE}" ]] && restore_key_args=(--key-file="${RESTORE_KEY_FILE}")
    if ! "${SCRIPT_DIR}/restore.sh" --app-dir="${APP_DIR}" --backup="${RESTORE_FROM}" \
        --passphrase-file="${RESTORE_PASSPHRASE_FILE}" --confirm-restore \
        --no-pre-restore-backup-confirmed "${restore_key_args[@]}"; then
        die "deploy/restore.sh failed (see its output above). ${APP_DIR}/config.php exists but points at a placeholder instance, not the restored one — fix the restore failure and re-run deploy/restore.sh directly against ${APP_DIR} (it no longer needs install.sh once config.php exists). Only if it says the database is not marked as this installation's own (on MySQL it always does), add --confirm-database=${DB_NAME}; that does not help with any other refusal."
    fi
    success "Restore onto the new instance complete."
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
# check_restore_engine(): --restore-from on a server that is not MariaDB: the refusal deploy/restore.sh would make, made before this
# instance is set up. The archive is opened the way restore.sh opens it, in a subshell whose temporary files go when it ends.
check_restore_engine() {
    local server why
    server="$(mysql -u root -N -e 'SELECT VERSION()')" || die "Cannot read the database server's version. Nothing was set up for this instance."
    [[ "${server,,}" != *mariadb* ]] || return 0
    why="$(
        source "${SCRIPT_DIR}/restore.sh"
        BACKUP_FILE="${RESTORE_FROM}"; PASSPHRASE_FILE="${RESTORE_PASSPHRASE_FILE}"
        decrypt_and_extract >&2
        php -d memory_limit=1G "${SCRIPT_DIR}/lib/restore_guard.php" engine "${server}" "${SQL_FILE}"
    )" || die "Cannot check ${RESTORE_FROM} against the database server. Nothing was set up for this instance."
    [[ -z "${why}" ]] || die "${why} Nothing was set up for this instance."
}

# run_db_migrations(): bring the schema (and RivetCore's own tables) to the latest version after setup or a restore (the backup
# may be older than this code). update_cli.php applies the pending steps; repeat until it reports the latest version or stops.
run_db_migrations() {
    info "Bringing the database schema up to date (scripts/update_cli.php --update_db)..."
    local i out
    for (( i = 1; i <= 200; i++ )); do
        if ! out="$( cd "${APP_DIR}/scripts" && sudo -u www-data php update_cli.php --update_db 2>&1 9>&- )"; then
            warn "update_cli.php --update_db failed: ${out}"
            return 1
        fi
        if grep -q "already at the latest version" <<<"${out}"; then
            success "Database schema is current."
            return 0
        fi
    done
    warn "Database schema still not current after 200 update steps; run scripts/update_cli.php --update_db manually and check for errors."
    return 1
}

main() {
    parse_args "$@"
    require_root "$@"
    detect_os
    # Before anything is written, installed or added: a server with MySQL is left as it is.
    pkg_guard_no_mysql "Use another server or a container without MySQL (Docker Compose, in README.md, runs MariaDB in its own container), or set RivetMSP up by hand without this installer (README.md, \"Getting Started\"; docs/UPDATING.md, \"MariaDB and MySQL\", says which MySQL versions the database update runs on)."
    validate_args
    setup_logging

    info "=== RivetMSP install starting: domain=${DOMAIN} app-dir=${APP_DIR} db-name=${DB_NAME} ==="
    php_repo_frozen_notice "${OS_CODENAME}"
    confirm_shared_snippet_move

    install_packages
    [[ -z "${RESTORE_FROM}" ]] || check_restore_engine
    configure_redis
    provision_app_code
    setup_upload_dirs
    set_file_permissions
    ensure_updater_remote "${APP_DIR}" www-data
    ignore_git_filemode "${APP_DIR}" www-data
    restore_shipped_vendor

    set +x
    DB_PASSWORD="$(gen_secret 32)"
    set -x
    provision_database

    bootstrap_selfsigned_cert
    render_nginx_vhost
    maybe_run_certbot

    apply_php_hardening
    apply_mariadb_hardening

    configure_firewall
    configure_fail2ban

    install_cron
    install_backup_timers

    if [[ -n "${RESTORE_FROM}" ]]; then
        run_restore_setup
    else
        run_fresh_setup
    fi
    run_db_migrations || die "The database update did not finish (see the error above), so this install is NOT complete. Fix the cause, then run: cd ${APP_DIR}/scripts && sudo -u www-data php update_cli.php --update_db   (repeat until it reports the latest version)."
    install_build_host

    # What people will actually open. Direct TLS and --skip-tls serve https on 443 (80 only redirects); --proxy-mode adds 8443 for the proxy.
    verify_signin_page "${DOMAIN}" "$([[ "${PROXY_MODE}" -eq 1 ]] && echo 8443 || echo 443)" 80 443

    set +x
    success "=== Install complete for ${DOMAIN} ==="
    php_repo_frozen_notice "${OS_CODENAME}"
    cat <<EOF

  Instance:   https://${DOMAIN}/
  App dir:    ${APP_DIR}
  Database:   ${DB_NAME} (user '${DB_NAME}'@'localhost')
  Log:        ${LOG_FILE}

Manual follow-ups (see deploy/README.md's Security model section for the full list):
  1. Enable "Enable Cron" in the app's own Settings once you've logged in —
     the system cron entry above is inert until you do.
  2. Set up a backup passphrase and enable deploy/templates/itflow-backup.timer.
  3. Consider running 'sudo ${SCRIPT_DIR}/harden.sh' too (mysql_secure_installation-
     equivalent cleanup + unattended-upgrades — see deploy/README.md).
  4. Enable MFA on the admin account.
EOF
}

main "$@"
