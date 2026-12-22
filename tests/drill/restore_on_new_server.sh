#!/usr/bin/env bash
# RT-GATE-HELPER. A new, empty server and only what was kept off the old one ($1). $2 says how it is restored:
#   script-archive : install.sh, then deploy/restore.sh with the key file, after trying a wrong and a missing passphrase, which must change nothing;
#   one-command    : install.sh --restore-from=<archive> --restore-passphrase-file=... --restore-key-file=...;
#   wizard-zip     : the in-app backup zip has no command-line restore: an empty database, then the upload in the browser setup wizard.
set -euo pipefail
. "$(dirname "${BASH_SOURCE[0]}")/lib.sh"
pkill -x outbound-proxy 2>/dev/null || true   # a GitHub-runner process that can hold port 443 and stop nginx from binding it
off="${1:?kept-off-server folder}"; how="${2:?script-archive|one-command|wizard-zip}"
chmod 600 "$off"/*passphrase
archive="$(ls "$off"/backup-*.tar.gz.enc | head -n1)"; zip="$(ls "$off"/itflow_*.zip | head -n1)"

kf=(); rk=(); if [ -f "$off/keys.json" ]; then kf=(--key-file="$off/keys.json"); rk=(--restore-key-file="$off/keys.json"); fi

refuses() {  # refuses <label> <command...>: fails, says why, and leaves the target exactly as it was
  local label="$1"; shift
  snapshot /tmp/untouched.before; local cfg; cfg="$(sha256sum "$app/config.php")"
  if "$@" >/tmp/refuse.log 2>&1; then fail "$label: the restore SUCCEEDED"; else ok "$label: refused -> $(grep -iE 'passphrase|decrypt' /tmp/refuse.log | head -n1 | cut -c1-200)"; fi
  grep -qiE 'passphrase|decrypt' /tmp/refuse.log || { fail "$label: the message does not mention the passphrase"; tail -15 /tmp/refuse.log; }
  snapshot /tmp/untouched.after; compare /tmp/untouched.before /tmp/untouched.after "$label left the server untouched"
  [ "$(sha256sum "$app/config.php")" = "$cfg" ] && ok "$label: config.php unchanged" || fail "$label: config.php changed"
}

if [ "$how" = one-command ]; then
  step "install.sh --restore-from (backup.sh archive)"
  if install_server new.example.test --restore-from="$archive" --restore-passphrase-file="$off/passphrase" "${rk[@]}"; then
    after_restore new.example.test; snapshot /tmp/after; compare "$off/before" /tmp/after "one command"; signin new.example.test "one command"
  else fail "one command: install.sh --restore-from failed"; fi
elif [ "$how" = script-archive ]; then
  step "install.sh: a new, empty server"
  install_server new.example.test
  r=("$tools/restore.sh" --app-dir="$app" --backup="$archive" "${kf[@]}" --confirm-restore --no-pre-restore-backup-confirmed)
  step "A wrong and a missing passphrase"
  refuses "wrong passphrase" "${r[@]}" --passphrase-file="$off/wrong-passphrase"
  refuses "lost passphrase (none given)" "${r[@]}"
  step "Restore"
  if timed "restore" "${r[@]}" --passphrase-file="$off/passphrase"; then after_restore new.example.test; snapshot /tmp/after; compare "$off/before" /tmp/after "$how"; signin new.example.test "$how"
  else fail "$how: the restore failed"; fi
else
  step "A new server with an empty database, ready for the setup wizard"
  install_server new.example.test
  db="$(dbname)"
  M -N "$db" -e "SELECT CONCAT('DROP ', IF(table_type='VIEW','VIEW','TABLE'), ' \`', table_name, '\`;') FROM information_schema.tables WHERE table_schema=DATABASE()" > /tmp/drop.sql
  { echo 'SET FOREIGN_KEY_CHECKS=0;'; cat /tmp/drop.sql; } | M "$db"
  rm -rf "$app"/uploads/*; sed -i '/config_enable_setup/d' "$app/config.php"
  if [ -f "$off/keys.json" ]; then install -o root -g www-data -m 0640 "$off/keys.json" /etc/rivetmsp/keys.json; echo "COMMAND: install -o root -g www-data -m 0640 <offline copy> /etc/rivetmsp/keys.json"; fi
  chown www-data "$app/config.php"
  wizard() {  # wizard <passphrase file>: what the browser sends
    curl -sk --resolve new.example.test:443:127.0.0.1 -m 300 -o /tmp/wizard.html -w '%{http_code} %{redirect_url}' -F restore=1 -F "backup_zip=@$zip;type=application/zip" \
      --form-string "backup_passphrase=$(cat "$1")" https://new.example.test/setup/index.php
  }
  step "A wrong passphrase in the wizard"
  where="$(wizard "$off/wrong-passphrase" || true)"; n="$(M -N "$db" -e 'SHOW TABLES' | wc -l)"
  if [ "$n" = 0 ]; then ok "wrong passphrase: nothing restored ($where): $(sed 's/<[^>]*>/ /g' /tmp/wizard.html | tr -s ' \n' ' ' | cut -c1-160)"; else fail "wrong passphrase: $n tables were created ($where)"; fi
  step "Restore through the wizard"
  t0=$SECONDS; where="$(wizard "$off/zip-passphrase" || true)"; echo "TIME  wizard restore: $((SECONDS - t0)) s ($where)"
  if [ "$(M -N "$db" -e 'SHOW TABLES' | wc -l)" -gt 100 ]; then
    chown root:www-data "$app/config.php"; after_restore new.example.test; snapshot /tmp/after; compare "$off/before" /tmp/after "wizard"; signin new.example.test "wizard"
  else fail "wizard: nothing restored ($where): $(sed 's/<[^>]*>/ /g' /tmp/wizard.html | tr -s ' \n' ' ' | cut -c1-300)"; fi
fi
[ $rc -eq 0 ] && echo "RESTORE ($how): WORKS" || echo "RESTORE ($how): PROBLEMS"
exit $rc
