# RT-GATE-HELPER (sourced by tests/drill/*.sh): the pieces both halves of the restore drill share. GitHub runner, as root, only.
[ "${GITHUB_ACTIONS:-}" = "true" ] && [ "$(id -u)" -eq 0 ] || { echo "Refusing: GitHub runner, as root, only." >&2; exit 2; }
src="${DRILL_SRC:-$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)}"   # DRILL_SRC: the tree install.sh is run from
app=/var/www/rt
tools=/usr/local/lib/rivetmsp-deploy          # where install.sh puts the root-owned copy of backup.sh and restore.sh
pw='Drill-Admin-pass-1234'                    # a throwaway server's admin password; nothing here is a real secret
rc=0
runlog='^(logs|app_logs|audit_events|audit_log|audit_chain_head|backup_runs|history) '
step() { printf '\n===== %s\n' "$*"; }
ok() { echo "OK    $*"; }
fail() { echo "FAIL  $*"; rc=1; }
M() { mariadb -uroot "$@"; }
# The app runs on the PHP install.sh put in place (8.5), not whatever "php" a GitHub runner ships with.
php() { local bin; bin="$(command -v php8.5 || command -v php8.4 || type -P php)"; "$bin" -d display_errors=stderr -d error_reporting=E_ERROR "$@"; }
set -E; trap 'echo "FAILED (exit $?) at ${BASH_SOURCE[0]##*/}:$LINENO: ${BASH_COMMAND%%$'"'"'\n'"'"'*}" >&2' ERR

install_server() {  # install_server <domain> [extra install.sh flags]: the real installer, unattended
  local domain="$1"; shift
  pkill -x outbound-proxy 2>/dev/null || true   # a GitHub-runner process that can hold port 443 (the installer rightly refuses then)
  timed "install.sh" "$src/deploy/install.sh" --domain="$domain" --app-dir="$app" --skip-tls --skip-firewall --no-build-host --non-interactive --install-backup-timers \
    --admin-name="Drill Admin" --admin-email=admin@example.test --admin-password="$pw" --locale=en_US --timezone=UTC --currency=USD \
    --company-name=Drill --country="United States" "$@"
  assert_migrated "after install.sh"
}

# The installer can report success with the database update half done: ask the updater itself whether anything is left.
assert_migrated() {  # assert_migrated <label>
  local out; out="$(cd "$app/scripts" && sudo -u www-data "$(command -v php8.5 || command -v php8.4)" update_cli.php --update_db </dev/null 2>&1 || true)"
  if grep -q 'already at the latest version' <<<"$out"; then ok "$1: the database is fully migrated"; else fail "$1: the database was NOT fully migrated: $(echo "$out" | grep -iE 'denied|stopped|failed|updated' | head -n2 | tr '\n' ' ' | cut -c1-240)"; fi
}

dbname() { ( cd "$app/scripts" && php -r 'require "../config.php"; echo $database;' ); }

snapshot() {  # snapshot <prefix>: per-table checksums, objects, upload file hashes, and the secrets read the way the app reads them
  local db; db="$(dbname)"
  M -N "$db" -e "SELECT table_name FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type='BASE TABLE' ORDER BY 1" |
    while read -r t; do M -N "$db" -e "CHECKSUM TABLE \`$t\`" | awk '{sub(/^[^.]*\./,"",$1); print $1, $2}'; done > "$1.tables"
  M -N "$db" -e "SELECT table_name, table_type FROM information_schema.tables WHERE table_schema=DATABASE() ORDER BY 1; SELECT trigger_name FROM information_schema.triggers WHERE trigger_schema=DATABASE() ORDER BY 1; SELECT routine_name FROM information_schema.routines WHERE routine_schema=DATABASE() ORDER BY 1" > "$1.objects"
  # every view must be readable by the application's own database user (this is what Reports reads)
  M -N "$db" -e "SELECT table_name FROM information_schema.views WHERE table_schema=DATABASE() ORDER BY 1" | while read -r v; do
    if ( cd "$app/scripts" && DRILL_VIEW="$v" php -r 'require "../config.php"; mysqli_query($mysqli, "SELECT * FROM `" . getenv("DRILL_VIEW") . "` LIMIT 1") or exit(1);' >/dev/null 2>&1 ); then echo "$v ok"; else echo "$v NOT READABLE"; fi
  done > "$1.views"
  # what a database update may change, kept readable so each change can be checked rather than ignored
  M -N "$db" -e "SELECT config_ticket_next_number, (SELECT MAX(ticket_number) FROM tickets), config_current_database_version FROM settings WHERE company_id = 1" > "$1.counter"
  M -N "$db" -e "SELECT * FROM (SELECT migration_id FROM rivet_core_migrations) m ORDER BY 1" > "$1.ledger"
  M -N "$db" -e "SELECT GROUP_CONCAT(CONCAT('\`', column_name, '\`') ORDER BY ordinal_position) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users'" > "$1.usercols"
  users_hash "$(cat "$1.usercols")" > "$1.users"
  # one line per settings column (name + hash of its value), so a difference names the column without printing anything
  ( cd "$app/scripts" && php -r 'require "../config.php"; foreach (mysqli_fetch_assoc(mysqli_query($mysqli, "SELECT * FROM settings WHERE company_id = 1")) as $k => $v) echo $k, " ", md5((string) $v), "\n";' ) > "$1.settings" 2>/dev/null || true
  ( cd "$app/uploads" && find . -type f -print0 | sort -z | xargs -0 -r sha256sum ) > "$1.files"
  ( cd "$app/scripts" && DRILL_PW="$pw" php -r 'require "../config.php"; require "../functions.php";
    $r = mysqli_fetch_row(mysqli_query($mysqli, "SELECT config_smtp_password FROM settings WHERE company_id = 1")); echo "setting=", decryptSetting((string) $r[0]), "\n";
    $u = mysqli_fetch_row(mysqli_query($mysqli, "SELECT user_specific_encryption_ciphertext FROM users WHERE user_email = \"admin@example.test\""));
    $c = mysqli_fetch_row(mysqli_query($mysqli, "SELECT credential_password FROM credentials WHERE credential_name = \"Drill credential\""));
    $k = getCanonicalVaultKey($mysqli); echo "vaultkey=", $k === null ? "(unreadable)" : md5($k), "\n";
    echo "credential=", $c ? decryptCredentialEntryWithKey((string) $c[0], decryptUserSpecificKey((string) $u[0], getenv("DRILL_PW"))) : "(none)", "\n";' ) > "$1.secret" 2>&1 || true
}

users_hash() {  # users_hash <column list>: one "column hash" line per column, over every user row, so a change names its column
  local c db; db="$(dbname)"
  while read -r c; do
    echo "$c $(M -N "$db" -e "SET SESSION group_concat_max_len = 100000000; SELECT MD5(GROUP_CONCAT(IFNULL($c, 'NULL') ORDER BY user_id SEPARATOR '|')) FROM users")"
  done < <(tr ',' '\n' <<<"$1")
}

update_changes() {  # update_changes <before> <after> <label>: the database update may only move these forward
  local bn bm bv an am av; read -r bn bm bv < "$1.counter"; read -r an am av < "$2.counter"
  [ "$an" = "$bn" ] || [ "$an" = "$((bm + 1))" ] || fail "$3: ticket counter went from $bn to $an (only unchanged, or highest ticket number + 1 = $((bm + 1)), is expected)"
  [ "$am" = "$bm" ] || fail "$3: highest ticket number went from $bm to $am"
  [ "$(printf '%s\n%s\n' "$bv" "$av" | sort -V | tail -1)" = "$av" ] || fail "$3: database version went backwards: $bv to $av"
  [ -z "$(comm -23 <(sort "$1.ledger") <(sort "$2.ledger"))" ] || fail "$3: applied migrations are missing after the restore"
  echo "NOTE  $3: database version $bv -> $av, ticket counter $bn -> $an, $(comm -13 <(sort "$1.ledger") <(sort "$2.ledger") | wc -l) Core migrations added"
}

compare() {  # compare <before prefix> <after prefix> <label>
  update_changes "$1" "$2" "$3"
  local part
  # The restore adds empty index.php guards to upload folders (scripts/guard_upload_folders.php). Those alone are not a difference; a missing or
  # changed original still is, and so is any other new file.
  # A restore adds its own guard files to upload folders (empty index.php, .htaccess). A NEW one of those is not a difference; a missing or
  # changed original still is, and so is any other new file.
  grep -vxF -f "$1.files" "$2.files" | grep -E '^e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855  .*/index\.php$|  .*/\.htaccess$' > /tmp/guards || true
  [ -s /tmp/guards ] && echo "NOTE  $3: guard files added by the restore: $(awk '{print $2}' /tmp/guards | tr '\n' ' ')"
  grep -vxF -f /tmp/guards "$2.files" > /tmp/cmp-after || true
  cp "$1.files" /tmp/cmp-before
  for part in objects views files secret; do
    local x="$1.$part" y="$2.$part"; [ "$part" = files ] && { x=/tmp/cmp-before; y=/tmp/cmp-after; }
    if diff "$x" "$y" >/dev/null; then ok "$3: $part identical ($(wc -l < "$x") lines)"
    elif [ "$part" = objects ] && ! diff "$x" "$y" | grep -q '^<'; then ok "$3: every original schema object is there; $(diff "$x" "$y" | grep -c '^>' || true) added by the database update"
    else fail "$3: $part differ"; diff "$x" "$y" | head -20 || true; fi
  done
  if diff <(grep -vE "$runlog" "$1.tables") <(grep -vE "$runlog" "$2.tables") >/tmp/tables.diff; then ok "$3: all $(wc -l < "$1.tables") tables match (run logs excepted)"
  else
    # A NEWER code base adds tables when it updates an older backup; that alone is not a difference. Changed or missing tables are.
    # settings alone may differ only in: the re-encrypted vault key (the key itself is compared above), the database version and columns a newer code base adds
    local cols; cols="$( { diff <(cut -d" " -f1-2 "$1.settings" | sort) <(cut -d" " -f1-2 "$2.settings" | sort) || true; } | awk '/^</{print $2}' | { grep -vxE 'config_vault_canonical_key|config_current_database_version|config_ticket_next_number' || true; } | tr '\n' ' ')"
    local same_users; same_users=no; local changed; changed="$( { diff <(sort "$1.users") <(users_hash "$(cat "$1.usercols")" | sort) || true; } | awk '/^</{print $2}' | tr '\n' ' ')"; { [ -z "$changed" ] || { [ "${changed//\`/}" = "user_updated_at " ] && [ "$(awk '{print $3}' "$1.counter")" != "$(awk '{print $3}' "$2.counter")" ]; }; } && same_users=yes
    echo "NOTE  $3: users rows over the backup's own columns identical: $same_users ${changed:+(changed: $changed)}"
    if ! grep '^<' /tmp/tables.diff | grep -qvE '^< (settings|rivet_core_migrations|users) ' && { ! grep -q '^< users ' /tmp/tables.diff || [ "$same_users" = yes ]; } && [ -z "$cols" ] && diff -q "$1.secret" "$2.secret" >/dev/null; then
      ok "$3: tables match apart from the re-encrypted vault key and what the database update changes (the decrypted key is identical)"
    elif grep -q '^<' /tmp/tables.diff; then fail "$3: tables differ"; echo 'changed or missing:'; grep '^<' /tmp/tables.diff || true; echo "unexpected settings columns: $cols"
    else ok "$3: every original table is identical; $(grep -c '^>' /tmp/tables.diff || true) new tables added by the database update"; fi
    grep -q '^[<>] settings ' /tmp/tables.diff && echo "NOTE  $3: settings columns that changed: $(diff <(cut -d' ' -f1-2 "$1.settings") <(cut -d' ' -f1-2 "$2.settings") | grep '^[<>]' | awk '{print $2}' | sort -u | tr '\n' ' ')" || true
  fi
}

phpfpm() { systemctl list-units --type=service --all --no-legend 2>/dev/null | grep -o 'php[0-9.]*-fpm' | head -1; }

typed() { printf 'COMMAND:'; printf ' %q' "$@"; printf '\n'; }   # the exact command, for the "server is gone" instructions

timed() {  # timed <label> <command...>: print the command and how long it took
  local label="$1" t0 r=0; shift; typed "$@"; t0=$SECONDS; "$@" || r=$?
  echo "TIME  $label: $((SECONDS - t0)) s (exit $r)"; return $r
}

after_restore() {  # after_restore <domain>: what is running the moment the restore says it is finished, and how long until a sign-in page answers
  local s t0=$SECONDS code=000
  for s in nginx "$(phpfpm)" mariadb redis-server; do echo "STATE $s: $(systemctl is-active "$s" 2>/dev/null || true)"; done
  while [ $((SECONDS - t0)) -lt 120 ]; do
    code="$(curl -sk -m 5 --resolve "$1:443:127.0.0.1" -o /tmp/first.html -w '%{http_code}' "https://$1/login.php" || true)"
    [ "$code" = 200 ] && grep -qi 'password' /tmp/first.html && break
    sleep 1
  done
  echo "TIME  first sign-in page after the restore: $((SECONDS - t0)) s (HTTP $code)"
  local i bad=0; for i in $(seq 1 30); do code="$(curl -sk -m 5 --resolve "$1:443:127.0.0.1" -o /dev/null -w '%{http_code}' "https://$1/login.php" || true)"; [ "$code" = 200 ] || bad=$((bad + 1)); sleep 3; done
  echo "STATE sign-in page over the next 90 s: $bad of 30 requests failed"
}

signin() {  # signin <domain> <label>: through nginx and php-fpm, as a browser would
  local j tok where; j=$(mktemp)
  local c=(curl -sk --resolve "$1:443:127.0.0.1" -c "$j" -b "$j")
  local code; code="$("${c[@]}" -o /tmp/login.html -w '%{http_code}' "https://$1/login.php" || true)"
  tok="$(grep -o 'name="csrf_token" value="[^"]*"' /tmp/login.html | head -1 | sed 's/.*value="//; s/"$//' || true)"   # absent on some login pages
  sleep 1
  where="$("${c[@]}" --retry 5 --retry-connrefused --retry-delay 3 -o /dev/null -w '%{http_code} %{redirect_url}' --data-urlencode email=admin@example.test --data-urlencode "password=$pw" --data-urlencode "csrf_token=$tok" --data login= "https://$1/login.php" || true)"
  case "$where" in "302 "*agent*) ok "$2: sign-in with the original password";; *) fail "$2: sign-in: POST $where (login page HTTP $code)"; { head -c 600 /tmp/login.html 2>/dev/null || true; echo; }; journalctl -u nginx -u "$(phpfpm)" --since '-10 min' --no-pager 2>/dev/null | tail -20; ufw status 2>/dev/null | head -5; fail2ban-client status 2>/dev/null | head -5; systemctl is-active nginx "$(phpfpm)" mariadb | tr '\n' ' '; echo; ss -ltnp 2>/dev/null | grep -E ':(80|443) ' | head -3; tail -5 "/var/log/nginx/$1.error.log" 2>/dev/null || tail -5 /var/log/nginx/error.log || true;; esac
}
