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
[[ $rc -ne 0 && "$(cat "$T/units/rivetmsp-backup-x.service")" == "${before}" && "${out}" == *"--web-user=www-data"* && "${out}" == *"UNSAFE"* && ! -e "$D" ]] \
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
# A second installation on the server that belongs to another account. Its root job runs a script that account can edit, and the installed
# tools would run its code as the wrong user. The job is always made to refuse; at a terminal the installer can be stopped instead.
B="$T/appb"; mkdir -p "$B"; echo '<?php' > "$B/config.php"
bunit() { printf '[Unit]\nDescription=RivetMSP encrypted backup (%s)\n[Service]\nUser=root\nExecStartPre=%s/deploy/pre.sh\nExecStart=/usr/bin/env bash %s/deploy/backup.sh --app-dir=%s --passphrase-file=/etc/itflow/backup-passphrase\n' "$B" "$B" "$B" "$B"; }
U="$T/units/rivetmsp-backup-b.service"
fresh() { rm -rf "$U" "$U".* ; bunit > "$U"; mkdir -p "$U.d"; printf '[Service]\nExecStart=\nExecStart=/usr/bin/env bash %s/deploy/backup.sh\n' "$B" > "$U.d/10-own.conf"; }
live() { cat "$U" "$U.d"/*.conf 2>/dev/null | grep -v '^[[:space:]]*#'; }
fresh; before="$(cat "$U")"
# at a terminal, "n": nothing at all changes
rm -rf "$D" "$T/etc/web-user.conf"
out="$(printf 'n\n' | script -qec "bash '$ROOT/deploy/install-trusted-tooling.sh' --dest='$D' --web-user=www-data" /dev/null | tr -d '\r')"
[[ ! -e "$D" && ! -e "$T/etc/web-user.conf" && "$(cat "$U")" == "${before}" && -f "$U.d/10-own.conf" ]] && ok "stopped at the terminal: nothing at all is changed" || bad "something changed: ${out}"
[[ "${out}" == *"UNSAFE"* && "${out}" == *"rivetmsp-backup-b.service"* ]] && ok "and the job is named as unsafe" || bad "not named: ${out}"
printf 'n\n' | script -qefc "bash '$ROOT/deploy/install-trusted-tooling.sh' --dest='$D' --web-user=www-data" /dev/null >/dev/null; [[ $? -ne 0 ]] && ok "and the installer fails" || bad "exit 0 after stopping"
# without a terminal it goes on and refuses
out="$(install_tools --web-user=www-data < /dev/null)"; rc=$?
[[ $rc -eq 0 && "$(live)" != *"$B/deploy/"* && "$(live)" != *"${D}/"* && "$(live)" == *"ExecStart="*"exit 1"* ]] && ok "without a terminal the job is made to refuse: nothing runs from either folder" || bad "job (rc=$rc): $(live)"
[[ "$(cat "$U.before-refuse" 2>/dev/null)" == "${before}" && "$(stat -c %a "$U.before-refuse")" == 600 ]] && ok "the old unit is kept beside it, readable by its owner only" || bad "old unit not kept"
run="$(sed -n 's/^ExecStart=//p' "$U")"; said="$(eval "${run}" 2>&1)"; rrc=$?
[[ $rrc -ne 0 && "${said}" == *"not run"* && "${said}" == *"$B"* && "${said}" == *"run the installer again"* ]] && ok "starting it fails and says why and what to do" || bad "start: rc=$rrc ${said}"
last="$(tail -n 3 <<< "${out}")"
[[ "${last}" == *"NO backup"* && "${last}" == *"$B"* && "${last}" == *"rivetmsp-backup-b.service"* && "${last}" == *"run this installer again"* ]] && ok "the last lines say which installation has no backup and how to solve it" || bad "last lines: ${last}"
[[ "${out}" != *"did not write these lines: $U"* ]] && ok "not reported a second time as a foreign job" || bad "reported twice: ${out}"
[[ "${out}" != *"--refuse-other-jobs"* ]] && ok "there is no option to leave it running" || bad "old option mentioned"
out="$(install_tools --web-user=www-data < /dev/null)"; [[ "$(tail -n 3 <<< "${out}")" == *"NO backup"* ]] && ok "a later run still says it has no backup" || bad "silent afterwards: ${out}"
# it comes back only when both accounts are known, usable and equal
refused="$(cat "$U")"; rm -f "$T/etc/web-user.conf"
out="$(install_tools < /dev/null)"; [[ "$(cat "$U")" == "${refused}" && -f "$U.before-refuse" ]] && ok "with no usable web user nothing is restored" || bad "restored without a web user: $(cat "$U")"
out="$(install_tools --web-user="$(id -un)" < /dev/null)"
[[ "$(live)" == *"bash ${D}/backup.sh --app-dir=$B"* && ! -e "$U.before-refuse" && -f "$U.d/10-own.conf" && "${out}" == *"did not write these lines"*"10-own.conf"* ]] && ok "once the accounts are equal, running it again brings the job back, and names their own override" || bad "not restored: $(live)"

# A switch-off that fails must fail loudly, never report success, and be retried by the next run.
for broke in dropin unit; do
    fresh; echo 'WEB_USER=www-data' > "$T/etc/web-user.conf"
    if [[ $broke == dropin ]]; then chmod 555 "$U.d"; else mkdir "$U.new"; fi
    out="$(install_tools --web-user=www-data < /dev/null)"; rc=$?
    if [[ $broke == dropin ]]; then chmod 755 "$U.d"; else rmdir "$U.new"; fi
    [[ $rc -ne 0 && "${out}" == *"UNSAFE"* && "${out}" != *"is switched off"* ]] && ok "failed ${broke} step: non-zero, UNSAFE, nothing claimed" || bad "failed ${broke} step: rc=$rc ${out}"
    out="$(install_tools --web-user=www-data < /dev/null)"; rc=$?
    [[ $rc -eq 0 && "$(live)" == *"exit 1"* && "$(live)" != *"$B/deploy/"* ]] && ok "and the next run completes it" || bad "retry after ${broke}: rc=$rc $(live)"
done

# A single installation whose config.php belongs to a deploy account is not "another installation": its job is repointed as before.
rm -f "$T"/units/*.service; rm -rf "$T/units"/*.d
bunit > "$T/units/rivetmsp-backup-b.service"
out="$(install_tools --web-user=www-data)"; grep -qF "ExecStart=/usr/bin/env bash ${D}/backup.sh --app-dir=$B" "$T/units/rivetmsp-backup-b.service" && ok "the only installation is repointed whoever owns config.php" || bad "single install not repointed: ${out}"

# Update App on record for another folder also marks this one as a second installation.
bunit > "$T/units/rivetmsp-backup-b.service"; printf 'APP_DIR=/var/www/first.example.com\nWEB_USER=www-data\n' > "$T/etc/web-update.conf"; chmod 644 "$T/etc/web-update.conf"
out="$(install_tools --web-user=www-data < /dev/null)"; grep -v '^#' "$T/units/rivetmsp-backup-b.service" | grep -q 'exit 1' && ok "a second installation is recognised by the Update App record" || bad "record ignored: ${out}"
exit $fail
