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
case "\$1" in
  --defaults-extra-file=*) f="\$1"; shift; exec mariadb "\$f" --socket="$SOCK" "\$@" ;;
  *) exec mariadb --no-defaults --socket="$SOCK" -uroot "\$@" ;;
esac
SH
chmod 755 "$T/bin/mysql"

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
exit $fail
