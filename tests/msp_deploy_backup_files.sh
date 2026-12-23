#!/usr/bin/env bash
# File handling of the backup and restore tools: which file root reads, where it creates and removes, and the guard files during a restore.
# Real functions of deploy/, temporary folders, stubs; no root, no database.
# Run: bash tests/msp_deploy_backup_files.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
command -v php >/dev/null && command -v rsync >/dev/null || { echo "SKIP: needs php and rsync"; exit 77; }
[[ "$(id -u)" != 0 ]] || { echo "SKIP: unprivileged user only"; exit 77; }
umask 022
T="$(mktemp -d)"; trap 'chmod -R u+rwX "$T" 2>/dev/null; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
export RIVETMSP_TRUST_TEST_NONROOT=1
# run CODE: in a shell with the real common.sh; this account stands in for the web account
run() { ( source "$ROOT/deploy/lib/common.sh"; set +e; run_app_exec() { shift; "$@"; }; T="$T" ROOT="$ROOT"; eval "$1" ) 2>&1; }
extras() { run "SCRIPT_DIR=\"$ROOT/deploy\"; source \"$ROOT/deploy/lib/backup_extras.sh\"; $1"; }

echo "-- folders of the backups"
mkdir -p "$T/app" "$T/other"
run 'rivetmsp_in_dir "$T/app" "$T/app/backups" true' >/dev/null && [[ -d "$T/app/backups" ]] && ok "a missing backups folder is made" || bad "mkdir"
rmdir "$T/app/backups"; ln -s "$T/other" "$T/app/backups"
o="$(run 'rivetmsp_in_dir "$T/app" "$T/app/backups" true || echo REFUSED; rivetmsp_in_dir "$T/app" "$T/app/backups/sub/" true || echo REFUSED2')"
[[ "$o" == *REFUSED*REFUSED2* && -z "$(ls -A "$T/other")" ]] && ok "a linked folder, or one below it, is not entered and nothing is made" || bad "linked: $o / $(ls -A "$T/other")"
o="$(run 'rivetmsp_web_user() { id -un; }; rivetmsp_backup_dir "$T/app" "$T/app/backups" || echo REFUSED')"
[[ "$o" == REFUSED ]] && ok "a backups link of the web account is refused" || bad "web link: $o"
o="$(run 'rivetmsp_web_user() { echo someone-else; }; rivetmsp_backup_dir "$T/app" "$T/app/backups/"')"
[[ "$o" == "$(readlink -f "$T/other")" ]] && ok "a backups link of another account is followed" || bad "admin link: $o"
for f in backup-db-20200101T000000Z.tar.gz.enc backup-db-20200102T000000Z.tar.gz.enc backup-gone-20200101T000000Z.tar.gz.enc.sha256; do echo x > "$T/other/$f"; touch -d '90 days ago' "$T/other/$f"; done
before="$(ls "$T/other")"
ret() { extras "source <(sed -n '/^cleanup_old_backups() {/,/^}/p' \"$ROOT/deploy/backup.sh\"); APP_DIR=\"$T/app\"; DEST=\"$T/app/backups\"; RETENTION_DAYS=14; NO_RETENTION=0; rivetmsp_in_dir \"$T/app\" \"\$DEST\" rivetmsp_by_name cleanup_old_backups || echo REFUSED; backup_cleanup_checksums || echo REFUSED"; }
ret >/dev/null
[[ "$(ls "$T/other")" == "$before" ]] && ok "retention removes nothing through a linked folder" || bad "retention went through the link: $(ls "$T/other")"
rm "$T/app/backups"; mv "$T/other" "$T/app/backups"; mkdir "$T/other"
o="$(ret)"
[[ ! -e "$T/app/backups/backup-db-20200101T000000Z.tar.gz.enc" && ! -e "$T/app/backups/backup-gone-20200101T000000Z.tar.gz.enc.sha256" ]] && ok "retention still works in a real folder" || bad "retention: $(ls "$T/app/backups") / $o"

echo x > "$T/app/backups/.partial.1.2"; touch -d '2 days ago' "$T/app/backups/.partial.1.2"; echo x > "$T/app/backups/.partial.3.4"
ret >/dev/null
[[ ! -e "$T/app/backups/.partial.1.2" && -e "$T/app/backups/.partial.3.4" ]] && ok "retention removes a left-over temporary copy, not a fresh one" || bad "partial: $(ls -A "$T/app/backups")"
rm -f "$T/app/backups/.partial.3.4"
o="$(run "source <(sed -n '/^cleanup_old_backups() {/,/^}/p' \"$ROOT/deploy/backup.sh\"); find() { return 1; }; DEST=\"$T/app/backups\"; RETENTION_DAYS=14; NO_RETENTION=0; cleanup_old_backups || echo FAILED")"
[[ "$o" == *FAILED* ]] && ok "a failed find makes retention report a failure" || bad "find failure hidden: $o"

echo "-- published files, and what the checksum and off-site copy come from"
mkdir -p "$T/own" "$T/pub" "$T/off"; n=backup-db-20260101T000000Z.tar.gz.enc; printf 'ARCHIVE' > "$T/own/$n"; printf 'SOMETHING ELSE' > "$T/secret"
ln -s "$T/secret" "$T/pub/$n"
run "rivetmsp_publish \"$T/app\" \"$T/pub\" \"$T/own/$n\" $n" >/dev/null
[[ ! -L "$T/pub/$n" && "$(cat "$T/pub/$n")" == ARCHIVE && "$(cat "$T/secret")" == "SOMETHING ELSE" && "$(stat -c %a "$T/pub/$n")" == 600 && -z "$(ls -A "$T/pub" | grep partial)" ]] \
    && ok "a link at the published name is replaced, not written through" || bad "publish"
ln -sf "$T/secret" "$T/pub/$n"   # the published name now points elsewhere
printf 'OFFSITE_METHOD=local\nOFFSITE_LOCAL_DIR=%s\n' "$T/off" > "$T/off.conf"; chmod 600 "$T/off.conf"
post() {   # $1: BACKUP_UPLOADS_ERROR
    printf 'ARCHIVE' > "$T/own/$n"
    extras "APP_DIR=\"$T/app\"; DEST=\"$T/pub\"; BACKUP_RESULT_FILE=\"$T/pub/$n\"; BACKUP_OWN_FILE=\"$T/own/$n\"; LOG_FILE=\"$T/b.log\"
        OFFSITE_ENABLED=1; OFFSITE_CONFIG=\"$T/off.conf\"; OFFSITE_RETENTION_OVERRIDE=''; RETENTION_DAYS=14; BACKUP_UPLOADS_ERROR='$1'
        backup_report_status() { :; }; backup_post_steps; echo RC=\$? \"RESULT=\$BACKUP_OFFSITE_RESULT\""
}
o="$(post '')"; want="$(printf 'ARCHIVE' | sha256sum | cut -d' ' -f1)"
[[ "$(cat "$T/off/$n" 2>/dev/null)" == ARCHIVE && "$o" == *"RC=0 RESULT=ok:"* ]] && ok "the off-site copy is root's archive, not whatever the published name points at" || bad "off-site: $o"
[[ "$(cut -d' ' -f1 "$T/pub/$n.sha256")" == "$want" && "$(cut -d' ' -f1 "$T/off/$n.sha256")" == "$want" ]] && ok "the checksum is of root's archive, here and off-site" || bad "sha: $o"
o="$(post 'the files are not in it')"
[[ "$o" == *"RC=7 RESULT=failed: uploads/ is not in this backup"* ]] && ok "without uploads/: off-site result is a failure, exit status 7" || bad "no-uploads: $o"

echo "-- the drill's copy"
echo data > "$T/plain"; ln -s "$T/plain" "$T/l"; mkfifo "$T/fifo"; echo h > "$T/h1"; ln "$T/h1" "$T/h2"
for f in l fifo h1 missing; do
    run "rivetmsp_safe_copy \"$T/$f\" \"$T/copy.$f\"" >/dev/null && bad "safe copy took $f" || { [[ ! -e "$T/copy.$f" ]] && ok "safe copy refuses: $f" || bad "left a copy of $f"; }
done
run 'rivetmsp_safe_copy "$T/plain" "$T/copy"' >/dev/null && [[ "$(cat "$T/copy")" == data && "$(stat -c %a "$T/copy")" == 600 ]] && ok "safe copy of a plain file, private" || bad "safe copy"
o="$(run 'df() { printf "h\nx 1 1 6 1%% /\n"; }; rivetmsp_safe_copy "$T/plain" "$T/copy.full" || echo REFUSED')"
[[ "$o" == *"not enough free space"*"6 are free"*REFUSED* ]] && ok "safe copy: a short temporary folder is named as the reason" || bad "space: $o"
sed -n '/^# 2\. root/,$p' "$ROOT/deploy/restore_drill.sh" | grep -E '(sha256sum|openssl enc)' | grep -q 'BACKUP_FILE}"' && bad "the drill still reads the archive by its published name" || ok "the drill checks and decrypts its own copy"

echo "-- what the web account cannot replace"
mkdir -p "$T/r/uploads/clients/1"; echo x > "$T/r/uploads/clients/1/a.pdf"
o="$(run 'uploads_owner_problem "$T/r"')"; [[ -z "$o" ]] && ok "a readable tree passes" || bad "readable: $o"
chmod 000 "$T/r/uploads/clients/1/a.pdf"; o="$(run 'uploads_owner_problem "$T/r"')"
[[ "$o" == *"clients/1/a.pdf cannot be read"* ]] && ok "an unreadable file is named" || bad "file: $o"
chmod 644 "$T/r/uploads/clients/1/a.pdf"
odd="$T/r/uploads/clients/$(printf 'a\033]0;t\007\nb')"; echo x > "$odd"; chmod 000 "$odd"; o="$(run 'uploads_owner_problem "$T/r"')"
[[ "$o" != *$'\033'* && "$o" != *$'\007'* && "$(wc -l <<< "$o")" == 1 ]] && ok "control characters in a name are shown escaped" || bad "escape: $(cat -v <<< "$o")"
rm -f "$odd"

echo "-- guard files during a restore"
g="$T/g"; mkdir -p "$g/app/uploads/kb/7" "$g/app/uploads/clients" "$g/ex/uploads/clients" "$g/ex/uploads/kb/8" "$g/ex/uploads/kb/1"
printf '# own\n' > "$g/app/uploads/.htaccess"; printf 'Require all denied\n' > "$g/app/uploads/kb/.htaccess"; printf '# other\n' > "$g/app/uploads/clients/.htaccess"
echo old > "$g/app/uploads/kb/7/old.pdf"; ln -s /etc/hostname "$g/app/uploads/kb/7/.htaccess"; echo new > "$g/ex/uploads/kb/8/new.pdf"
mkdir -p "$g/app/uploads/kb/1/a.pdf"; echo 'Require all denied' > "$g/app/uploads/kb/1/a.pdf/.htaccess"; echo new > "$g/ex/uploads/kb/1/a.pdf"
o="$( ( source "$ROOT/deploy/restore.sh"; set +e; APP_DIR="$g/app" EXTRACT_DIR="$g/ex" BACKUP_FILE=b LOG_FILE="$g/log"
        _app_exec_user() { return 0; }
        run_app_exec() { shift; "$@"; local r=$?; [[ -f "$g/app/uploads/.htaccess" && -f "$g/app/uploads/kb/.htaccess" ]] || echo "MISSING after $1 $2"; return $r; }
        restore_uploads ) 2>&1 )"
u="$g/app/uploads"
[[ "$o" != *MISSING* && "$o" == *"uploads/ restored"* ]] && ok "uploads/ and kb/ guards are there after every step" || bad "guards: $o"
[[ ! -e "$u/kb/7" && -f "$u/kb/8/new.pdf" && -f "$u/kb/1/a.pdf" && ! -e "$u/clients/.htaccess" ]] && ok "old files, links, other .htaccess files and folders in the way are removed" || bad "cleanup: $(find "$u" | sort)"
echo "-- install --restore-from on a server that is not MariaDB"
mkdir -p "$T/c/src/uploads"; echo 'pass' > "$T/c/pp"; chmod 600 "$T/c/pp"
archive() {   # $1: database version in the dump
    printf 'INSERT INTO `settings` (`company_id`, `config_current_database_version`) VALUES (1, %s);\n' "'$1'" > "$T/c/src/backup.sql"
    tar -czf "$T/c/a.tgz" -C "$T/c/src" backup.sql
    openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -in "$T/c/a.tgz" -out "$T/c/a.enc" -pass file:"$T/c/pp"
}
check() {   # $1: what the server says it is
    run "SCRIPT_DIR=\"$ROOT/deploy\"; eval \"\$(sed -n '/^check_restore_engine() {/,/^}/p' \"$ROOT/deploy/install.sh\")\"; mysql() { echo '$1'; }
        RESTORE_FROM=\"$T/c/a.enc\"; RESTORE_PASSPHRASE_FILE=\"$T/c/pp\"; check_restore_engine; echo WENT-ON"
}
archive 2.6.136
o="$(check 8.4.0)"; [[ "$o" == *"2.6.136"*"Nothing was set up"* && "$o" != *WENT-ON* ]] && ok "an old backup is refused on MySQL before the instance is set up" || bad "old: $o"
o="$(check 11.8.0-MariaDB)"; [[ "$o" == *WENT-ON* ]] && ok "MariaDB takes it" || bad "mariadb: $o"
archive 2.6.153
o="$(check 8.4.0)"; [[ "$o" == *WENT-ON* ]] && ok "a new enough backup goes on" || bad "new: $o"
o="$(check 5.7.44)"; [[ "$o" == *"8.0 or newer"* && "$o" != *WENT-ON* ]] && ok "MySQL 5.7 is refused" || bad "5.7: $o"
a="$(grep -n '|| check_restore_engine' "$ROOT/deploy/install.sh" | cut -d: -f1)"; b="$(grep -n '^    provision_database$' "$ROOT/deploy/install.sh" | cut -d: -f1)"
[[ -n "$a" && -n "$b" && "$a" -lt "$b" ]] && ok "the installer checks before it creates the database" || bad "order: $a $b"
exit $fail
