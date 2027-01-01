#!/usr/bin/env bash
# Small restore and update checks. No database, no root: mysql is a stand-in.   bash tests/msp_restore_small_checks.sh
set -uo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"; trap 'rm -rf "${tmp}"' EXIT
fail=0
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; fail=1; }

# accounts a dump names
eval "$(sed -n '/^restore_other_accounts() {/,/^}/p' "${root}/deploy/lib/restore_guard.sh")"
DB_HOST=localhost
mysql() {
    local sql="${*: -1}"
    case "${sql}" in
        *"FROM mysql.user WHERE"*) [[ "${sql}" == *"'new'"* ]] && echo 0 || echo 1 ;;
        "SELECT COUNT(*) FROM mysql.user") echo 5 ;;
        "SHOW CREATE USER"*) echo "CREATE USER x ACCOUNT LOCK" ;;
        "SHOW GRANTS FOR 'ours'"*) printf '%s\n' 'GRANT USAGE ON *.* TO `ours`@`localhost`' 'GRANT ALL PRIVILEGES ON `db`.* TO `ours`@`localhost`' ;;
        "SHOW GRANTS"*) echo 'GRANT USAGE ON *.* TO `x`@`localhost`' ;;
    esac
}
printf '%s\n' app@localhost App@localhost ours@localhost bare@localhost new@localhost > "${tmp}/definers"
got="$(restore_other_accounts "${tmp}/definers" app@LOCALHOST db | tr '\n' ' ')"
[[ "${got}" == "App@localhost bare@localhost " ]] && ok "user names compare with their case; a locked account needs a grant on this database" || bad "accounts: ${got}"

# printed commands are capped
php -r '
require $argv[1];
$ask = fn (int $n) => rivetImportRefusal(["GRANT ALL PRIVILEGES ON `db`.* TO `app`@`localhost`"], "db", "app@localhost", "11.4.2-MariaDB", "0\t0",
    array_map(fn ($i) => "u$i@localhost", range(1, $n)), []);
exit(substr_count($ask(10), "CREATE USER") === 10 && substr_count($ask(11), "CREATE USER") === 0 && str_contains($ask(11), "11 accounts") ? 0 : 1);
' "${root}/deploy/lib/restore_guard.php" && ok "account commands are printed for at most 10 accounts" || bad "command cap"

# a folder with a reserved name is refused before anything changes
php -r '
require $argv[1];
foreach (["a/.htaccess/b.txt" => true, "a/.user.ini/b.txt" => true, "a/.htaccess" => false, "a/b.txt" => false] as $name => $refused) {
    $z = new ZipArchive(); $f = $argv[2] . "/z" . md5($name) . ".zip"; $z->open($f, ZipArchive::CREATE); $z->addFromString($name, "x"); $z->close();
    $z->open($f); $r = setupStageUploads($z, $argv[2] . "/s" . md5($name)); $z->close();
    if (($r["error"] !== null) !== $refused) { echo "$name\n"; exit(1); }
}
' "${root}/setup/setup_functions.php" "${tmp}" && ok "a reserved folder name in uploads.zip is refused" || bad "reserved folder name"

# the setup page's restore and a linked uploads/: only one the administrator made (the owner is passed in, a test cannot make a root-owned link)
mkdir "${tmp}/real"; ln -s "${tmp}/real" "${tmp}/up"
php -r '
require $argv[1];
$mine = setupUploadsTargetProblem($argv[2], 1, getmyuid());
$other = setupUploadsTargetProblem($argv[2], 1, getmyuid() + 1);
exit($mine === null && is_string($other) && str_contains($other, "is a link") ? 0 : 1);
' "${root}/setup/setup_functions.php" "${tmp}/up" && ok "a linked uploads is taken by the setup page only from the expected owner" || bad "setup link rule"

# backup exit 7 (no uploads/): update.sh goes on with a warning, any other failure stops it
upd="$(sed -n '/^run_pre_update_backup() {/,/^}/p' "${root}/deploy/update.sh")"
got=""
for code in 7 3 1; do
    printf '#!/bin/sh\nexit %s\n' "${code}" > "${tmp}/backup.sh"; chmod 755 "${tmp}/backup.sh"
    got+="$( ( eval "${upd}"; SCRIPT_DIR="${tmp}"; APP_DIR=/app; PASSPHRASE_FILE=/pp; announce(){ :; }; success(){ :; }; warn(){ :; }; die(){ exit 9; }; run_pre_update_backup ); echo $? ) "
done
[[ "${got}" == "0 9 9 " ]] && ok "update.sh goes on after backup exit 7 only" || bad "update.sh: ${got}"
# backup.sh ends with 7 when the missing files are the one problem
got="$(bash -c 'SCRIPT_DIR="$1/deploy"; source "$1/deploy/lib/common.sh"; source "$1/deploy/lib/backup_extras.sh"; set +e
    BACKUP_RESULT_FILE="$2/a.enc"; : > "$2/a.enc"; APP_DIR="$2"; DEST="$2"; OFFSITE_ENABLED=0; OFFSITE_CONFIG=none
    backup_report_status() { :; }
    for why in "" "no uploads"; do BACKUP_UPLOADS_ERROR="$why"; backup_post_steps >/dev/null 2>&1; printf "%s " $?; done' _ "${root}" "${tmp}")"
[[ "${got}" == "0 7 " ]] && ok "backup.sh: exit 7 for missing uploads" || bad "codes: ${got}"

# update.sh's settings key: config.php is replaced only by a completely written file
key_fn="$(sed -n '/^ensure_settings_key() {/,/^}/p' "${root}/deploy/update.sh")"
mkdir "${tmp}/cfg"; printf '<?php\n$config_app_name = "x";\n' > "${tmp}/cfg/config.php"; chmod 640 "${tmp}/cfg/config.php"
cp -p "${tmp}/cfg/config.php" "${tmp}/config.before"
add_key() {   # $1: file size limit for the writes
    ( eval "${key_fn}"; APP_DIR="${tmp}/cfg"; OWNER="$(id -un)"; rivetmsp_web_user() { id -un; }; as_web_user() { shift; "$@"; }
      announce() { :; }; success() { :; }; die() { echo "DIE: $*"; exit 9; }; ulimit -f "$1"; ensure_settings_key ) 2>&1
}
got="$(add_key 0)"; code=$?
[[ "${code}" == 9 && "${got}" == *"was not changed"* ]] && cmp -s "${tmp}/cfg/config.php" "${tmp}/config.before" && [[ "$(ls -A "${tmp}/cfg")" == config.php ]] \
    && ok "a failed write leaves config.php as it was, and no temporary file" || bad "failed write: ${code} ${got} / $(ls -A "${tmp}/cfg") / $(wc -c < "${tmp}/cfg/config.php") bytes"
got="$(add_key unlimited)"; code=$?
[[ "${code}" == 0 && "$(grep -cE "^\\\$config_settings_enc_key = '[0-9a-f]{64}';$" "${tmp}/cfg/config.php")" == 1 && "$(stat -c '%a %G' "${tmp}/cfg/config.php")" == "640 $(stat -c %G "${tmp}/config.before")" && "$(ls -A "${tmp}/cfg")" == config.php ]] \
    && grep -q 'config_app_name' "${tmp}/cfg/config.php" && ok "the key is added, mode 0640, same group" || bad "add key: ${code} ${got}"
exit "${fail}"
