#!/usr/bin/env bash
# A fresh install leaves the app folder as the release has it: install.sh's own copy and upload-folder steps, run on a scratch clone, then
# git status. No root, no database; composer is not run (its generated vendor/composer files are outside this check).
#   bash tests/msp_install_guard_files.sh
set -uo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
tmp="$(mktemp -d)"; trap 'rm -rf "${tmp}"' EXIT
fail=0
ok() { echo "ok   $1"; }
bad() { echo "FAIL $1"; fail=1; }

src="${tmp}/checkout"; app="${tmp}/app"
git clone -q --shared "${root}" "${src}" || { echo "FAIL cannot clone ${root}"; exit 1; }
# data a checkout in use would hold: it must not be copied into the new instance
mkdir -p "${src}/uploads/clients/7" "${src}/backups"
echo data > "${src}/uploads/clients/7/file.txt"
echo data > "${src}/uploads/clients/file.txt"
echo data > "${src}/uploads/favicon.ico"
echo data > "${src}/backups/backup-x.tar.gz.enc"

eval "$(sed -n '/^UPLOAD_SUBDIRS=/p' "${root}/deploy/install.sh")"
eval "$(sed -n '/^provision_app_code() {/,/^}/p;/^setup_upload_dirs() {/,/^}/p' "${root}/deploy/install.sh")"
info() { :; }; warn() { :; }; success() { :; }; die() { echo "FAIL install.sh: $*"; exit 1; }
command_exists() { return 1; }
REPO_ROOT="${src}"; APP_DIR="${app}"
provision_app_code
setup_upload_dirs

status="$(git -C "${app}" -c core.fileMode=false status --porcelain --untracked-files=all)"
[[ -z "${status}" ]] && ok "git status is clean after a fresh install" || bad "git status is not clean: ${status}"
for f in uploads/.htaccess backups/.htaccess $(git -C "${root}" ls-files 'uploads/*index.php'); do
    cmp -s "${src}/${f}" "${app}/${f}" || bad "${f} is not the release's file"
done
[[ ${fail} -eq 0 ]] && ok "the guard files are the release's own"
left="$(cd "${app}" && find uploads backups -type f \( -name 'file.txt' -o -name 'favicon.ico' -o -name '*.enc' \))"
[[ -z "${left}" ]] && ok "the checkout's own uploads and backups are not copied" || bad "copied from the checkout: ${left}"
exit "${fail}"
