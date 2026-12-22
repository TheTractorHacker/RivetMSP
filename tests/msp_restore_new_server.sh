#!/usr/bin/env bash
# Restore onto a new server: the REAL prepare_dump / test_import / import_database of deploy/restore.sh, on a dump made by mariadb-dump under one
# database account and restored under another (views, trigger, routine, event; data containing "DEFINER="). A dump that does not import, or an
# account that may not create what is in it, leaves the target untouched. Private test server only. Run: bash tests/msp_restore_new_server.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:-/dev/shm/rt-sock-$(id -u)/mysqld.sock}"
[[ -S "$SOCK" ]] || { echo "no private test database socket ($SOCK)"; exit 2; }
[[ "$(readlink -f "$SOCK")" != /run/mysqld/mysqld.sock ]] || { echo "refusing the host MariaDB"; exit 2; }
T="$(mktemp -d)"; X="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
src="rvt_src_$X"; dst="rvt_dst_$X"; old="old_$X"; new="new_$X"
q() { mariadb --no-defaults -S "$SOCK" -uroot -N -r "$@"; }
trap 'q -e "DROP DATABASE IF EXISTS $src; DROP DATABASE IF EXISTS $dst; DROP USER IF EXISTS $old@localhost; DROP USER IF EXISTS $new@localhost;"; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }

# restore.sh's plain `mysql` calls (root over the socket, or --defaults-extra-file) reach the private server only
mkdir "$T/bin"
cat > "$T/bin/mysql" <<SH
#!/bin/sh
case "\$1" in --defaults-extra-file=*) ;; *) [ -e "$T/noroot" ] && exit 1 ;; esac
case "\$*" in *@@datadir*) echo "$T/"; exit 0 ;; esac
case "\$1" in
  --defaults-extra-file=*) f="\$1"; shift; exec mariadb "\$f" --socket="$SOCK" "\$@" ;;
  *) exec mariadb --no-defaults --socket="$SOCK" -uroot "\$@" ;;
esac
SH
printf '#!/bin/sh\n[ -e "%s/full" ] && { echo h; echo "fs 1000 990 10 99%% /"; exit 0; }\nexec /bin/df "$@"\n' "$T" > "$T/bin/df"
chmod 755 "$T/bin/mysql" "$T/bin/df"

basic="SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES, CREATE VIEW, SHOW VIEW"
q -e "CREATE DATABASE $src; CREATE USER $old@localhost IDENTIFIED BY 'pw'; GRANT ALL ON $src.* TO $old@localhost;
      CREATE DATABASE $dst; CREATE USER $new@localhost IDENTIFIED BY 'pw'; GRANT $basic ON $dst.* TO $new@localhost;"
mariadb --no-defaults -S "$SOCK" -u"$old" -ppw "$src" <<'SQL'
CREATE TABLE tickets (id int PRIMARY KEY, body text);
INSERT INTO tickets VALUES (1,'DEFINER=`x`@`y` SQL SECURITY DEFINER;\n/*!50017 DEFINER=`x`@`y`*/'),(2,'it''s -- not "a" comment'),(3,NULL);
CREATE VIEW v_open AS SELECT id, 'DEFINER=`x`@`y`' AS note FROM tickets;
CREATE VIEW v_on_view AS SELECT id FROM v_open;
DELIMITER ;;
CREATE TRIGGER t_bi BEFORE INSERT ON tickets FOR EACH ROW BEGIN SET NEW.body = COALESCE(NEW.body, 'DEFINER=`x`@`y`;'); END;;
CREATE PROCEDURE p_one() BEGIN SELECT 1; END;;
CREATE EVENT e_one ON SCHEDULE EVERY 1 DAY DO DELETE FROM tickets WHERE id = -1;;
DELIMITER ;
SQL
mariadb-dump --no-defaults -S "$SOCK" -uroot --single-transaction --quick --routines --triggers --events "$src" > "$T/plain.sql"
grep -q "DEFINER=\`$old\`" "$T/plain.sql" && ok "the dump names the old account" || bad "no definer in the dump"
rows_before="$(q "$src" -e 'SELECT id, HEX(body) FROM tickets ORDER BY id')"
q -e "DROP USER $old@localhost"

# run <dump.sql> <extra bash>: the restore functions on a copy of the dump, as restore.sh calls them
run() {
    rm -rf "$T/x"; mkdir "$T/x"; cp "$1" "$T/x/backup.sql"
    PATH="$T/bin:$PATH" bash -c '
        source "$1/deploy/restore.sh"
        DB_HOST=localhost DB_USER="$2" DB_PASS=pw DB_NAME="$3" EXTRACT_DIR="$4" SQL_FILE="$4/backup.sql" BACKUP_FILE=backup APP_DIR=app
        NO_PRE_RESTORE_BACKUP_CONFIRMED=1
        eval "$5"
    ' _ "$ROOT" "$new" "$dst" "$T/x" "$2" 2>&1
}
marker() { q "$dst" -e "SELECT CONCAT_WS(',', (SELECT GROUP_CONCAT(table_name ORDER BY table_name) FROM information_schema.tables WHERE table_schema='$dst'), (SELECT v FROM keep))"; }
reset_target() { q -e "DROP DATABASE $dst; CREATE DATABASE $dst; CREATE TABLE $dst.keep (v int); INSERT INTO $dst.keep VALUES (7)"; }
leftovers() { q -e "SELECT (SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name LIKE 'rvt\_restore\_%') + (SELECT COUNT(*) FROM mysql.user WHERE user LIKE 'rvt\_restore\_%')"; }
untouched() { # <label> <output> <rc>
    [[ "$3" -ne 0 && "$2" == *"Nothing was changed"* && "$(marker)" == "keep,7" && "$(leftovers)" == 0 ]] && ok "$1: target unchanged, throwaway database removed" || bad "$1: rc=$3 target=$(marker) $2"
}

reset_target
out="$(run "$T/plain.sql" 'prepare_dump; import_database')"; rc=$?
untouched "account without TRIGGER/routine rights" "$out" "$rc"

q -e "GRANT TRIGGER, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, EVENT ON $dst.* TO $new@localhost"
{ cat "$T/plain.sql"; echo 'CREATE VIEW v_broken AS SELECT * FROM no_such_table;'; } > "$T/broken.sql"
reset_target
out="$(run "$T/broken.sql" 'prepare_dump; import_database')"; rc=$?
untouched "dump that does not import" "$out" "$rc"

reset_target
# a backup whose own object list names a view the dump does not contain
out="$(run "$T/plain.sql" 'echo "{\"objects\":{\"view\":[\"v_lost\"]}}" > "$EXTRACT_DIR/table-snapshot.json"; prepare_dump; import_database')"; rc=$?
untouched "object listed by the backup but missing from the dump" "$out" "$rc"
[[ "$out" == *"missing view v_lost"* ]] && ok "the missing object is named" || bad "not named: $out"

reset_target
out="$(run "$T/plain.sql" 'prepare_dump; import_database; [[ -z "$OBJECT_PROBLEMS" ]]')"; rc=$?
[[ "$rc" -eq 0 && "$(leftovers)" == 0 ]] && ok "restore under another account succeeds" || bad "restore failed: $out"
definers="$(q -e "SELECT DISTINCT d FROM (SELECT definer d FROM information_schema.views WHERE table_schema='$dst' UNION ALL SELECT definer FROM information_schema.triggers WHERE trigger_schema='$dst'
    UNION ALL SELECT definer FROM information_schema.routines WHERE routine_schema='$dst' UNION ALL SELECT definer FROM information_schema.events WHERE event_schema='$dst') z")"
[[ "$definers" == "$new@localhost" ]] && ok "view, trigger, routine and event belong to the new account" || bad "definers: $definers"
[[ "$(q "$dst" -e 'SELECT id, HEX(body) FROM tickets ORDER BY id')" == "$rows_before" ]] && ok "row data byte for byte" || bad "data changed"
[[ "$(q "$dst" -e 'SELECT note FROM v_open WHERE id=1')" == 'DEFINER=`x`@`y`' && "$(q "$dst" -e 'SELECT COUNT(*) FROM v_on_view')" == 3 ]] && ok "views work" || bad "views"

reset_target
out="$(run "$T/broken.sql" 'SKIP_TEST_IMPORT=1; prepare_dump; import_database')"; rc=$?
[[ "$rc" -ne 0 && "$out" == *"partially restored"* && "$out" != *"Nothing was changed"* ]] && ok "--skip-test-import: a failure says the target is partly restored" || bad "skip: $out"
reset_target
: > "$T/full"
out="$(run "$T/plain.sql" 'prepare_dump; import_database')"; rc=$?
rm "$T/full"
untouched "database disk too full" "$out" "$rc"
[[ "$out" == *"Not enough free space"* ]] && ok "the space problem is named" || bad "space: $out"

reset_target
out="$(run "$T/plain.sql" 'prepare_dump; DB_HOST=db.example.org; import_database')"; rc=$?
untouched "database on another machine" "$out" "$rc"
[[ "$out" == *"--skip-test-import"* && "$out" == *"BEFORE anything has shown"* && "$out" == *"You can:"* ]] && ok "says what to do and what skipping gives up" || bad "remote: $out"
reset_target
: > "$T/noroot"
out="$(run "$T/plain.sql" 'prepare_dump; import_database')"; rc=$?
rm "$T/noroot"
[[ "$out" == *"cannot see database"* ]] || bad "no root: $out"
untouched "no root access to the database" "$out" "$rc"
out="$(run "$T/plain.sql" 'SKIP_TEST_IMPORT=1; prepare_dump; import_database')"
[[ "$out" == *"NOT tested first"* && "$out" == *"BEFORE anything has shown"* ]] && ok "--skip-test-import warns when used, also when the import works" || bad "no warning: $out"
[[ "$(grep -c 'SKIP_TEST_IMPORT=1' "$ROOT/deploy/restore.sh")" == 1 && "$(grep -c -- '--skip-test-import)' "$ROOT/deploy/restore.sh")" == 1 ]] && ! grep -q -- '--skip-test-import' "$ROOT/deploy/install.sh" \
    && ok "only the command line turns the test off" || bad "something else sets SKIP_TEST_IMPORT"

# Ctrl-C / TERM / HUP during the test import: the signal goes to the whole process group, output through tee as in a real run.
{ cat "$T/plain.sql"; echo 'SELECT SLEEP(60);'; } > "$T/slow.sql"
n=60
for sig in INT TERM HUP; do
    n=$((n + 1))   # a sleep of its own: a server thread of the previous round may still be running
    reset_target; rm -rf "$T/x"; mkdir "$T/x"; sed "s/SLEEP(60)/SLEEP($n)/" "$T/slow.sql" > "$T/x/backup.sql"
    PATH="$T/bin:$PATH" perl -e '$SIG{$_} = "DEFAULT" for qw(INT TERM HUP PIPE); setpgrp; exec @ARGV' bash -c '
        source "$1/deploy/restore.sh"
        exec > >(tee -a "$4/../log") 2>&1
        trap_signals
        DB_HOST=localhost DB_USER="$2" DB_PASS=pw DB_NAME="$3" EXTRACT_DIR="$4" SQL_FILE="$4/backup.sql" BACKUP_FILE=backup APP_DIR=app
        prepare_dump; import_database
    ' _ "$ROOT" "$new" "$dst" "$T/x" >/dev/null 2>&1 &
    pid=$!
    for _ in $(seq 300); do [[ "$(q -e "SELECT COUNT(*) FROM information_schema.processlist WHERE user LIKE 'rvt\_restore\_%' AND info LIKE '%SLEEP($n)%'")" == 1 ]] && break; sleep 0.1; done
    [[ "$(leftovers)" == 2 ]] || bad "$sig: the test import was not running"
    kill -"$sig" -- "-$pid"
    for _ in $(seq 900); do [[ "$(leftovers)" == 0 ]] && ! kill -0 "$pid" 2>/dev/null && break; sleep 0.1; done
    [[ "$(leftovers)" == 0 && "$(marker)" == "keep,7" ]] && ok "$sig during the test import: throwaway database and account removed, target unchanged" || bad "$sig: leftovers=$(leftovers) target=$(marker)"
done
# an account from an earlier install lacks the view privileges: the restore grants exactly those
q -e "REVOKE CREATE VIEW, SHOW VIEW ON $dst.* FROM $new@localhost"
reset_target
out="$(run "$T/plain.sql" 'prepare_dump; import_database; [[ -z "$OBJECT_PROBLEMS" ]]')"; rc=$?
[[ "$rc" -eq 0 && "$out" == *"Granted the database account $new@localhost"*"GRANT CREATE VIEW, SHOW VIEW ON"* && "$(q -e "SHOW GRANTS FOR $new@localhost")" == *"CREATE VIEW, SHOW VIEW"* ]] \
    && ok "missing view privileges are granted before the import" || bad "grants: $out"

# the account's only entry is a pattern: the privileges go onto that entry, so nothing it had is lost (a new exact entry would replace it)
q -e "REVOKE ALL PRIVILEGES ON $dst.* FROM $new@localhost; GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES, TRIGGER, CREATE ROUTINE, ALTER ROUTINE, EXECUTE, EVENT ON \`rvt\_dst%\`.* TO $new@localhost"
reset_target
out="$(run "$T/plain.sql" 'prepare_dump; import_database; [[ -z "$OBJECT_PROBLEMS" ]]')"; rc=$?
grants="$(q -e "SHOW GRANTS FOR $new@localhost")"
[[ "$rc" -eq 0 && "$grants" == *'CREATE VIEW'*'ON `rvt\_dst%`.*'* && "$grants" != *"ON \`rvt\\_dst\\_"* ]] && ok "a pattern grant is extended in place" || bad "pattern: $rc $grants $out"

# uploads of a manipulated archive: the real prepare_uploads / restore_uploads
rm -rf "$T/up" "$T/app"; mkdir -p "$T/up/clients/1" "$T/app/uploads"
printf '<?php system($_GET["c"]);' > "$T/up/clients/index.php"
printf '<?= 1 ?>' > "$T/up/clients/1/x.phtml"
printf 'AddHandler application/x-httpd-php .txt\n' > "$T/up/clients/1/.htaccess"
printf 'hello' > "$T/up/clients/1/a.txt"; printf '[client]\nsocket=%s\nuser=root\n' "$SOCK" > "$T/root.cnf"
ln -s /etc/passwd "$T/up/clients/1/link"
printf 'CREATE TABLE files (file_id int PRIMARY KEY, file_reference_name varchar(200));\nINSERT INTO files VALUES (42, "x.phtml");\n' | q "$dst"
out="$(run "$T/plain.sql" "LOG_FILE='$T/restore.log'; APP_DIR='$T/app'; cp -a '$T/up' \"\$EXTRACT_DIR/uploads\"; prepare_uploads; restore_uploads; report_quarantine_records '$T/root.cnf' $dst")"; rc=$?
qd=("$T"/restore-quarantine/*)
[[ "$(cat "${qd[0]}/clients/1/x.phtml")" == '<?= 1 ?>' && "$out" == *"${qd[0]}"* && "$out" == *"x.phtml belongs to files.file_id=42"* ]] && ok "quarantined next to the log, listed with its record" || bad "quarantine: $out"
[[ "$rc" -eq 0 && "$out" == *"clients/index.php (server configuration"* && "$out" == *"x.phtml"* && "$out" == *"clients/1/.htaccess"* && "$out" == *"clients/1/link"* ]] && ok "restore.sh lists what it leaves out" || bad "report: $out"
[[ "$(cat "$T/app/uploads/clients/1/a.txt")" == hello && ! -e "$T/app/uploads/clients/1/x.phtml" && ! -e "$T/app/uploads/clients/1/.htaccess" && ! -e "$T/app/uploads/clients/1/link" ]] && ok "restore.sh: nothing that runs arrives" || bad "files"
cmp -s "$T/app/uploads/.htaccess" "$ROOT/uploads/.htaccess" && [[ -f "$T/app/uploads/clients/index.php" && ! -s "$T/app/uploads/clients/index.php" && -f "$T/app/uploads/contracts/index.php" ]] && ok "restore.sh writes its own guard files" || bad "guards"
exit $fail
