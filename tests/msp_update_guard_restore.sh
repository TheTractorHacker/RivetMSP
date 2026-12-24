#!/usr/bin/env bash
# Guard files an install left empty or missing under uploads/ and backups/ must not stop an update: the updaters put them back (and name
# them). Local content and links are left alone, and nothing is written through a link. Scratch repositories only; no root, no database.
#   bash tests/msp_update_guard_restore.sh
set -uo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"; trap 'rm -rf "${tmp}"' EXIT
fail=0
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; fail=1; }

eval "$(sed -n '/^guard_file_lost() {/,/^}/p;/^restore_guard_files() {/,/^}/p' "${root}/deploy/lib/common.sh")"
info() { echo "$*"; }; warn() { echo "warn: $*"; }
require_git_tree_trusted() { echo "trusted-check $2" >> "${tmp}/calls"; }
as_code_owner() { local u="$1"; shift; echo "as ${u}" >> "${tmp}/calls"; "$@"; }
g() { git -C "$1" -c user.name=t -c user.email=t@example.test "${@:2}"; }

server="${tmp}/server"
git init -q -b master "${server}"
mkdir -p "${server}"/uploads/{a,b,c,d,e,linked,blank} "${server}/backups"
guards=(uploads/.htaccess uploads/index.php uploads/a/index.php uploads/b/index.php uploads/c/index.php uploads/d/index.php uploads/e/index.php uploads/linked/index.php backups/.htaccess)
for f in "${guards[@]}"; do echo "released ${f}" > "${server}/${f}"; done
: > "${server}/uploads/blank/index.php"   # shipped empty
echo released > "${server}/uploads/other.txt"
g "${server}" add -A; g "${server}" commit -qm one

# damage APP OUTSIDE: empty, missing, edited, a link as the file, a link as the folder, a folder that became a file
damage() {
    local app="$1" out="$2"
    mkdir -p "${out}/dir"; echo untouched > "${out}/file"; : > "${out}/dir/index.php"
    : > "${app}/uploads/index.php"; : > "${app}/uploads/a/index.php"
    rm -r "${app}/uploads/.htaccess" "${app}/uploads/b" "${app}/backups"
    echo mine > "${app}/uploads/c/index.php"
    rm "${app}/uploads/d/index.php"; ln -s "${out}/file" "${app}/uploads/d/index.php"
    rm -r "${app}/uploads/linked"; ln -s "${out}/dir" "${app}/uploads/linked"
    rm -r "${app}/uploads/e"; echo mine > "${app}/uploads/e"
    : > "${app}/uploads/other.txt"
}
expected="backups/.htaccess uploads/.htaccess uploads/a/index.php uploads/b/index.php uploads/index.php"
check() {   # NAME APP OUTSIDE "NAMED FILES"
    local n="$1" app="$2" out="$3" f
    [[ "$(tr ' ' '\n' <<<"$4" | sed '/^$/d' | LC_ALL=C sort | paste -sd' ')" == "${expected}" ]] && ok "${n}: names exactly the empty and missing files" || bad "${n}: named: $4"
    for f in ${expected}; do
        [[ "$(cat "${app}/${f}" 2>/dev/null)" == "released ${f}" ]] && ok "${n}: ${f} is back" || bad "${n}: ${f} not restored"
    done
    [[ "$(cat "${app}/uploads/c/index.php")" == mine ]] && ok "${n}: a locally edited file is untouched" || bad "${n}: edited file overwritten"
    [[ -L "${app}/uploads/d/index.php" && "$(cat "${out}/file")" == untouched ]] && ok "${n}: a linked file is neither followed nor replaced" || bad "${n}: linked file"
    [[ -L "${app}/uploads/linked" && ! -s "${out}/dir/index.php" ]] && ok "${n}: nothing is written through a linked folder" || bad "${n}: linked folder"
    [[ "$(cat "${app}/uploads/e")" == mine ]] && ok "${n}: a file where a folder belongs is left" || bad "${n}: uploads/e replaced"
    [[ -f "${app}/uploads/other.txt" && ! -s "${app}/uploads/other.txt" ]] && ok "${n}: other files under uploads/ are not touched" || bad "${n}: other.txt changed"
}

# deploy/lib/common.sh
app="${tmp}/app"; git clone -q "${server}" "${app}"; damage "${app}" "${tmp}/out1"
out="$(restore_guard_files "${app}" owner 2>&1)"; rc=$?
[[ ${rc} -eq 0 ]] && ok "shell: restore succeeds" || bad "shell: restore failed: ${out}"
check shell "${app}" "${tmp}/out1" "$(sed -n 's/^  //p' <<<"${out}" | paste -sd' ')"
grep -q '^as owner$' "${tmp}/calls" && grep -q '^trusted-check owner$' "${tmp}/calls" && ok "shell: git runs as the code owner, after the trust check" || bad "owner handling"

# includes/release_channel.php
app="${tmp}/app-php"; git clone -q "${server}" "${app}"; damage "${app}" "${tmp}/out2"
out="$(php -r 'require $argv[1]; echo implode(" ", releaseResetGeneratedFiles($argv[2]));' "${root}/includes/release_channel.php" "${app}")"
check php "${app}" "${tmp}/out2" "${out}"

# a release that changes an emptied guard file: refused without the restore, taken with it (shell, and Update App with and without a branch switch)
for how in shell update switch; do
    app="${tmp}/pull-${how}"; git clone -q "${server}" "${app}"; g "${app}" remote add fork "${server}"
    [[ "${how}" == switch ]] && g "${app}" checkout -q -b other
    : > "${app}/uploads/index.php"
    echo "newer ${how}" > "${server}/uploads/index.php"; g "${server}" commit -qam "${how}"
    g "${app}" fetch -q fork
    g "${app}" merge -q --ff-only fork/master >/dev/null 2>&1 && bad "${how}: the stand-in release does not collide" || ok "${how}: without a restore the update is refused"
    if [[ "${how}" == shell ]]; then
        restore_guard_files "${app}" owner >/dev/null 2>&1
        g "${app}" merge -q --ff-only fork/master >/dev/null 2>&1
    else
        out="$(php -r 'require $argv[1]; $r = releaseApplyUpdate($argv[2], "production", false);
            echo ($r["ok"] ? "ok" : $r["message"]), " ", implode(",", $r["restored"] ?? []);' "${root}/includes/release_channel.php" "${app}")"
        [[ "${out}" == "ok uploads/index.php" ]] && ok "${how}: Update App names the restored file" || bad "${how}: ${out}"
    fi
    [[ "$(cat "${app}/uploads/index.php")" == "newer ${how}" ]] && ok "${how}: the update goes through" || bad "${how}: still refused"
done

# call order: every pull, reset or branch checkout in the updaters comes after a restore
line() { grep -nE "$1" "${root}/$2" | head -n 1 | cut -d: -f1; }
before() { local a b; a="$(line "$1" "$3")"; b="$(line "$2" "$3")"; [[ -n "${a}" && -n "${b}" && "${a}" -lt "${b}" ]] && ok "$4" || bad "$4 (${a:-none} / ${b:-none})"; }
before '^ +restore_guard_files ' 'update_cli\.php" --update "' deploy/update.sh "update.sh restores before update_cli.php --update"
before '^ +restore_guard_files ' 'g checkout -B ' deploy/web-update.sh "web-update.sh restores before a channel change"
before 'array_merge\(\$restored, releaseRestoreGuardFiles' 'function releaseCurrentBranch' includes/release_channel.php "the vendor restore of the PHP updaters includes the guard files"
exit ${fail}
