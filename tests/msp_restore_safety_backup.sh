#!/usr/bin/env bash
# The safety backup a restore takes deletes no older backup (here or off-site), and the chosen archive is checked again afterwards.
# Runs as root in a DISPOSABLE container only (it installs into /var/log and uses root's mysql): RIVETMSP_DISPOSABLE=1 APP_DIR=<installed app>
# PASSPHRASE_FILE=<file> bash tests/msp_restore_safety_backup.sh
set -uo pipefail
[[ "${RIVETMSP_DISPOSABLE:-}" == 1 && "${EUID}" -eq 0 && -f /.dockerenv ]] || { echo "SKIP: needs root in a disposable container"; exit 77; }
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
APP="${APP_DIR:?}"; PASS="${PASSPHRASE_FILE:?}"
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir -p "$APP/backups" /tmp/offsite
printf 'OFFSITE_METHOD=local\nOFFSITE_LOCAL_DIR=/tmp/offsite\nOFFSITE_RETENTION_DAYS=14\n' > /tmp/offsite.conf; chmod 600 /tmp/offsite.conf
rm -rf /etc/itflow/offsite.conf; mkdir -p /etc/itflow; cp /tmp/offsite.conf /etc/itflow/offsite.conf
"$ROOT/deploy/backup.sh" --app-dir="$APP" --passphrase-file="$PASS" --no-offsite >/dev/null 2>&1 || { bad "could not take a backup"; exit 1; }
newest="$(ls -t "$APP"/backups/backup-*.enc | head -1)"
old="$APP/backups/backup-old-20200101T000000Z.tar.gz.enc"; key="${old%.tar.gz.enc}.settings-key"
mv "$newest" "$old"; mv "${newest%.tar.gz.enc}.settings-key" "$key" 2>/dev/null || true
cp "$old" /tmp/offsite/backup-old-20200101T000000Z.tar.gz.enc
touch -d '30 days ago' "$old" "$key" /tmp/offsite/backup-old-20200101T000000Z.tar.gz.enc 2>/dev/null
sum="$(sha256sum "$old" | cut -d' ' -f1)"; had_key=0; [[ -f "$key" ]] && had_key=1
out="$("$ROOT/deploy/restore.sh" --app-dir="$APP" --backup="$old" --passphrase-file="$PASS" --confirm-restore "$@" 2>&1)"; rc=$?
[[ $rc -eq 0 ]] && ok "an archive older than the retention time restores" || bad "restore rc=$rc: $(echo "$out" | tail -8)"
[[ "$(sha256sum "$old" 2>/dev/null | cut -d' ' -f1)" == "$sum" ]] && ok "the chosen archive is still there, unchanged" || bad "the chosen archive is gone or changed"
[[ $had_key -eq 0 || -f "$key" ]] && ok "its settings-key file is still there" || bad "settings-key file deleted"
ls /tmp/offsite/backup-old-20200101T000000Z.tar.gz.enc >/dev/null 2>&1 && ok "the off-site copy is still there" || bad "off-site copy deleted"
rm -f /etc/itflow/offsite.conf
exit $fail
