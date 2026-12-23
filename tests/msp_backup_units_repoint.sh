#!/usr/bin/env bash
# The tooling installers point the backup and restore-drill jobs this product installed at the root-owned copy. Runs as a normal user in a
# temp dir with the test hooks (no root, no systemd). Run: bash tests/msp_backup_units_repoint.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
export RIVETMSP_TRUST_TEST_NONROOT=1 RIVETMSP_TRUST_UID="$(id -u)" RIVETMSP_UNIT_DIR="$T/units" RIVETMSP_ETC_DIR="$T/etc" RIVETMSP_TEST_PRIV_SKIP=1
D="$T/dest/rivetmsp-deploy"; APP=/var/www/x.example.com
mkdir -p "$T/units"
unit() { printf '[Unit]\nDescription=%s\n[Service]\nUser=root\nExecStart=/usr/bin/env bash %s --app-dir=%s --passphrase-file=/etc/itflow/backup-passphrase\n' "$1" "$2" "${APP}"; }
unit "RivetMSP encrypted backup (${APP})" "${APP}/deploy/backup.sh" > "$T/units/rivetmsp-backup-x.service"
unit "RivetMSP restore drill for encrypted backups (${APP})" "${APP}/deploy/restore_drill.sh" > "$T/units/rivetmsp-restore-drill-x.service"
unit "RivetMSP encrypted backup (${APP})" "${APP}/deploy/backup.sh" > "$T/units/itflow-backup.service"
unit "RivetIT encrypted backup (/var/www/it)" "/var/www/it/deploy/backup.sh" > "$T/units/itflow-backup-it.service"
unit "My own job" "${APP}/deploy/backup.sh" > "$T/units/my-backup.service"
mkdir "$T/units/rivetmsp-backup-x.service.d"; printf '[Service]\nEnvironment=KEEP=1\n' > "$T/units/rivetmsp-backup-x.service.d/10-mine.conf"
install_tools() { bash "$ROOT/deploy/install-trusted-tooling.sh" --dest="$D" "$@" 2>&1; }

before="$(cat "$T/units/rivetmsp-backup-x.service")"
out="$(install_tools)"; rc=$?
[[ $rc -ne 0 && "$(cat "$T/units/rivetmsp-backup-x.service")" == "${before}" && "${out}" == *"--web-user=www-data"* ]] \
    && ok "no web user recorded: nothing repointed, non-zero, and the command is given" || bad "repointed without a web user (rc=$rc): ${out}"
out="$(install_tools --web-user=www-data)"; rc=$?
[[ $rc -eq 0 ]] && ok "installer succeeds with a web user" || bad "installer failed: ${out}"
for u in rivetmsp-backup-x itflow-backup; do
    grep -qF "ExecStart=/usr/bin/env bash ${D}/backup.sh --app-dir=${APP} --passphrase-file=/etc/itflow/backup-passphrase" "$T/units/$u.service" && ok "$u repointed, options kept" || bad "$u not repointed"
done
grep -qF "bash ${D}/restore_drill.sh --app-dir=" "$T/units/rivetmsp-restore-drill-x.service" && ok "restore drill repointed" || bad "drill not repointed"
grep -qF "/var/www/it/deploy/backup.sh" "$T/units/itflow-backup-it.service" && ok "another product's unit untouched" || bad "another product's unit changed"
grep -qF "${APP}/deploy/backup.sh" "$T/units/my-backup.service" && ok "an administrator's own unit untouched" || bad "own unit changed"
[[ "${out}" == *"my-backup.service"* ]] && ok "and it is named, to be changed by hand" || bad "own unit not reported: ${out}"
[[ "$(cat "$T/units/rivetmsp-backup-x.service.d/10-mine.conf")" == $'[Service]\nEnvironment=KEEP=1' ]] && ok "drop-in kept" || bad "drop-in changed"
[[ "${out}" == *"rivetmsp-backup-x.service"* && "${out}" == *"${APP}/deploy/backup.sh"* ]] && ok "the change is shown" || bad "change not shown: ${out}"
out="$(install_tools)"; [[ $? -eq 0 && "${out}" != *"Repointed"* ]] && ok "second run changes nothing" || bad "second run: ${out}"
unit "RivetMSP encrypted backup (${APP})" "${APP}/deploy/backup.sh" > "$T/units/rivetmsp-backup-x.service"
out="$(install_tools --no-repoint-units)"; grep -qF "${APP}/deploy/backup.sh" "$T/units/rivetmsp-backup-x.service" && ok "--no-repoint-units leaves units alone" || bad "opt-out ignored"

# The warning at the end of update.sh.
w() { bash -c "source '$ROOT/deploy/lib/common.sh'; warn_units_from_app '$1'" 2>&1; }
[[ "$(w "${APP}")" == *"rivetmsp-backup-x.service"* && "$(w "${APP}")" == *"docs/UPDATING.md"* ]] && ok "update.sh warning names the unit and the docs" || bad "warning: $(w "${APP}")"
[[ -z "$(w /var/www/other)" ]] && ok "no warning for an app with no such unit" || bad "false warning"
grep -q 'warn_units_from_app "${APP_DIR}"' "$ROOT/deploy/update.sh" && ok "update.sh calls it" || bad "update.sh does not call it"
grep -q 'repoint_backup_units' "$ROOT/deploy/install-web-update.sh" && ok "install-web-update.sh repoints too" || bad "install-web-update.sh does not"
# Another installation that runs as another account: its job is not repointed, it is named, and the reason is given.
B="$T/appb"; mkdir -p "$B"; echo '<?php' > "$B/config.php"
bunit() { printf '[Unit]\nDescription=RivetMSP encrypted backup (%s)\n[Service]\nUser=root\nExecStart=/usr/bin/env bash %s/deploy/backup.sh --app-dir=%s --passphrase-file=/etc/itflow/backup-passphrase\n' "$B" "$B" "$B"; }
bunit > "$T/units/rivetmsp-backup-b.service"; before="$(cat "$T/units/rivetmsp-backup-b.service")"
out="$(install_tools --web-user=www-data)"; rc=$?
[[ $rc -eq 0 && "$(cat "$T/units/rivetmsp-backup-b.service")" == "${before}" ]] && ok "a job of an installation owned by another account is left alone" || bad "other account's job changed (rc=$rc): ${out}"
[[ "${out}" == *"rivetmsp-backup-b.service"*"config.php"*"$(id -un)"*"www-data"* ]] && ok "it is named, with both accounts" || bad "not explained: ${out}"
[[ "${out}" != *"did not write these lines: $T/units/rivetmsp-backup-b.service"* ]] && ok "and not reported a second time as a foreign job" || bad "reported twice: ${out}"
grep -qF "bash ${D}/backup.sh" "$T/units/itflow-backup.service" && ok "this installation's jobs are still repointed" || bad "own job not repointed"
out="$(install_tools --web-user="$(id -un)")"; grep -qF "bash ${D}/backup.sh --app-dir=$B" "$T/units/rivetmsp-backup-b.service" && ok "repointed once the recorded account owns it" || bad "not repointed for its own account: ${out}"

exit $fail
