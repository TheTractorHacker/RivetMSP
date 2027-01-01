#!/usr/bin/env bash
# Files an install rewrote under vendor/ must not stop an update: install.sh and update.sh put the tracked ones back (and name them),
# nothing outside vendor/ and plugins/vendor/ is touched. Scratch repositories only; no root, no database, no composer.
#   bash tests/msp_update_vendor_restore.sh
set -uo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"; trap 'rm -rf "${tmp}"' EXIT
fail=0
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; fail=1; }

eval "$(sed -n '/^restore_vendor_files() {/,/^}/p' "${root}/deploy/lib/common.sh")"
eval "$(sed -n '/^restore_shipped_vendor() {/,/^}/p' "${root}/deploy/install.sh")"
info() { echo "$*"; }; die() { echo "die: $*"; exit 1; }
require_git_tree_trusted() { echo "trusted-check $2" >> "${tmp}/calls"; }
as_code_owner() { local u="$1"; shift; echo "as ${u}" >> "${tmp}/calls"; "$@"; }
g() { git -C "$1" -c user.name=t -c user.email=t@example.test "${@:2}"; }

server="${tmp}/server"; app="${tmp}/app"
git init -q -b master "${server}"
mkdir -p "${server}/vendor/composer" "${server}/plugins/vendor/x"
for f in vendor/autoload.php vendor/composer/installed.php plugins/vendor/x/y.php mine.txt; do echo released > "${server}/${f}"; done
g "${server}" add -A; g "${server}" commit -qm one
git clone -q "${server}" "${app}"
echo newer > "${server}/vendor/autoload.php"; g "${server}" commit -qam two
for f in vendor/autoload.php vendor/composer/installed.php plugins/vendor/x/y.php mine.txt; do echo local > "${app}/${f}"; done
g "${app}" pull -q --ff-only >/dev/null 2>&1 && bad "the stand-in release does not collide with the rewritten file" || ok "without a restore the pull is refused"

out="$(restore_vendor_files "${app}" owner 2>&1)"; rc=$?
[[ ${rc} -eq 0 ]] && ok "restore succeeds" || bad "restore failed: ${out}"
for f in vendor/autoload.php vendor/composer/installed.php plugins/vendor/x/y.php; do
    grep -qF "  ${f}" <<<"${out}" && ok "names ${f}" || bad "${f} not named: ${out}"
done
[[ "$(cat "${app}/mine.txt")" == local ]] && ok "a change outside vendor/ is left alone" || bad "mine.txt was overwritten"
[[ "$(git -C "${app}" status --porcelain)" == " M mine.txt" ]] && ok "only the change outside vendor/ is left" || bad "status: $(git -C "${app}" status --porcelain)"
grep -q '^as owner$' "${tmp}/calls" && grep -q '^trusted-check owner$' "${tmp}/calls" && ok "git runs as the code owner, after the trust check" || bad "owner handling: $(cat "${tmp}/calls")"
g "${app}" pull -q --ff-only >/dev/null 2>&1 && ok "the pull goes through afterwards" || bad "the pull still fails"

echo local > "${app}/vendor/autoload.php"; echo collides > "${server}/mine.txt"; g "${server}" commit -qam three
restore_vendor_files "${app}" owner >/dev/null 2>&1
g "${app}" pull -q --ff-only >/dev/null 2>&1 && bad "a real local change was overwritten" || ok "a real local change outside vendor/ still stops the pull"

# a release that tracks nothing under plugins/vendor
bare="${tmp}/plain"; git init -q -b master "${bare}"; mkdir "${bare}/vendor"; echo a > "${bare}/vendor/a.php"; g "${bare}" add -A; g "${bare}" commit -qm one
rm "${bare}/vendor/a.php"
restore_vendor_files "${bare}" owner >/dev/null 2>&1 && [[ -f "${bare}/vendor/a.php" ]] && ok "an untracked folder is skipped, a deleted file comes back" || bad "folder git does not know broke the restore"

# install.sh: only after composer ran
APP_DIR="${app}"; echo rewritten > "${app}/vendor/autoload.php"
COMPOSER_RAN=0; restore_shipped_vendor >/dev/null 2>&1
[[ "$(cat "${app}/vendor/autoload.php")" == rewritten ]] && ok "install.sh leaves an existing instance's code alone" || bad "restored without a composer run"
COMPOSER_RAN=1; restore_shipped_vendor >/dev/null 2>&1
[[ -z "$(git -C "${app}" status --porcelain -- vendor)" ]] && ok "install.sh leaves vendor/ as committed" || bad "vendor/ still differs"

# call order: every git pull or reset in the updaters comes after a restore
line() { grep -nE "$1" "${root}/$2" | head -n 1 | cut -d: -f1; }
before() { local a b; a="$(line "$1" "$3")"; b="$(line "$2" "$3")"; [[ -n "${a}" && -n "${b}" && "${a}" -lt "${b}" ]] && ok "$4" || bad "$4 (${a:-none} / ${b:-none})"; }
before '^ +restore_shipped_vendor$' '^ +set \+x$' deploy/install.sh "install.sh restores in main"
before '^ +restore_vendor_files ' 'update_cli\.php" --update "' deploy/update.sh "update.sh restores before update_cli.php --update"
before '\$restore_vendor\(\);' 'exec\("git reset --hard' scripts/update_cli.php "update_cli.php --force_update restores before the reset"
before '\$restore_vendor\(\);   // before' 'exec\("git pull' scripts/update_cli.php "update_cli.php --update restores before the pull"
exit ${fail}
