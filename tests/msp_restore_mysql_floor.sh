#!/usr/bin/env bash
# A restore onto MySQL takes only a backup the database update can bring up to date there (database 2.6.137 or newer), and says so before the
# database is replaced. MariaDB takes any backup. The server's answer to VERSION() is faked; the dumps are read for real.
# Needs a PRIVATE MariaDB with root over a socket (RIVETMSP_PRIVATE_SOCKET), never the host's. Run: bash tests/msp_restore_mysql_floor.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:?set RIVETMSP_PRIVATE_SOCKET to a private MariaDB socket}"
[[ "$(readlink -f "$SOCK")" != /run/mysqld/mysqld.sock && -S "$SOCK" ]] || { echo "refusing: not a private socket"; exit 2; }
q() { mariadb --no-defaults -S "$SOCK" -uroot -N "$@"; }
[[ "$(q -e 'select @@hostname')" != "$(hostname)" ]] || { echo "refusing: that is this machine's MariaDB" >&2; exit 2; }
T="$(mktemp -d)"; db="ric_floor_$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
trap 'q -e "DROP DATABASE IF EXISTS $db"; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }

# dump_at <file> <database version>: a real dump of the settings table this release creates
q -e "CREATE DATABASE $db" && q "$db" < "$ROOT/db.sql" || { echo "FAIL could not load db.sql"; exit 1; }
q "$db" -e "REPLACE INTO settings SET company_id = 1, config_current_database_version = '2.6.1', config_ticket_prefix = 'a,(b); ''c'' \\\\'"
dump_at() {
    q "$db" -e "UPDATE settings SET config_current_database_version = '$2'"
    mariadb-dump --no-defaults -S "$SOCK" -uroot --single-transaction --quick --routines --triggers "$db" settings > "$1"
}
dump_at "$T/old.sql" 2.6.136
dump_at "$T/new.sql" 2.6.137
dump_at "$T/later.sql" 2.7.0
# the shapes of mysqldump (rows on one line) and of the in-app backup (columns named, one row each)
printf 'CREATE TABLE `settings` (\n  `company_id` int NOT NULL,\n  `config_x` text,\n  `config_current_database_version` varchar(10)\n) ENGINE=InnoDB;\nINSERT INTO `settings` VALUES (1,%s,%s);\n' "'a,(b); \\'c\\''" "'2.6.136'" > "$T/mysqldump.sql"
printf 'INSERT INTO `settings` (`company_id`, `config_x`, `config_current_database_version`) VALUES (%s, NULL, %s);\n' "'1'" "'2.6.136'" > "$T/inapp_old.sql"
printf 'INSERT INTO `settings` (`company_id`, `config_x`, `config_current_database_version`) VALUES (%s, NULL, %s);\n' "'1'" "'2.6.153'" > "$T/inapp_new.sql"
printf 'CREATE TABLE `other` (\n  `a` int\n);\n' > "$T/none.sql"

engine() { php "$ROOT/deploy/lib/restore_guard.php" engine "$1" "$2"; }
for server in 8.0.46-0ubuntu0.24.04.1 8.4.13; do
    for f in old mysqldump inapp_old; do
        out="$(engine "$server" "$T/$f.sql")"
        [[ "$out" == *"database version 2.6.136"*"MySQL ($server)"*"2.6.137"* ]] && ok "MySQL $server refuses $f.sql" || bad "$server $f: ${out:-accepted}"
    done
    out="$(engine "$server" "$T/none.sql")"
    [[ "$out" == *"cannot be read"* ]] && ok "MySQL $server refuses a backup without a readable version" || bad "$server none: ${out:-accepted}"
    for f in new later inapp_new; do
        out="$(engine "$server" "$T/$f.sql")"
        [[ -z "$out" ]] && ok "MySQL $server takes $f.sql" || bad "$server $f: $out"
    done
done
for f in old new later; do
    [[ "$(engine 5.7.44-log "$T/$f.sql")" == *"MySQL 8.0 or newer"* ]] && ok "MySQL 5.7 refuses $f.sql" || bad "5.7 takes $f.sql"
done
for server in 11.8.9-MariaDB-ubu2404 5.5.5-10.6.18-MariaDB-log; do
    [[ -z "$(engine "$server" "$T/old.sql")$(engine "$server" "$T/none.sql")" ]] && ok "$server takes any backup" || bad "$server refused"
done
# the same oldest version as the database update itself
floor() { php -r 'require $argv[1] . "/includes/db_privileges.php"; require $argv[1] . "/deploy/lib/restore_guard.php";
    $v = RIVET_MYSQL_OLDEST_DATABASE; $p = explode(".", $v); $p[2]--; exit(dbEngineProblemFor("8.4.0", $v) === "" && dbEngineProblemFor("8.4.0", implode(".", $p)) !== "" ? 0 : 1);' -- "$ROOT"; }
floor && ok "the restore and the database update name the same oldest version" || bad "the two oldest versions differ"

# deploy/restore.sh: import_database stops before it drops anything. The mysql shim answers as MySQL and records every call.
mkdir "$T/bin"
printf '#!/bin/sh\nprintf "%%s\\n" "$*" >> "%s/calls"\ncase "$*" in *"SELECT VERSION()"*) echo "${FAKE_VERSION}" ;; *"SHOW DATABASES"*) echo ric ;; esac\n' "$T" > "$T/bin/mysql"
chmod 755 "$T/bin/mysql"
import() { : > "$T/calls"; PATH="$T/bin:$PATH" FAKE_VERSION="$1" bash -c 'source "$1/deploy/restore.sh"; DB_NAME=ric; SQL_FILE="$2"; MYSQL_SANDBOX_ARGS=(--binary-mode); import_database' _ "$ROOT" "$2" 2>&1; }
cp "$T/inapp_old.sql" "$T/import.sql"
out="$(import 8.4.13 "$T/import.sql")"; rc=$?
[[ $rc -ne 0 && "$out" == *"database version 2.6.136"*"Nothing was changed"* ]] && ! grep -qiE 'DROP|CREATE DATABASE' "$T/calls" \
    && ok "restore.sh refuses on MySQL before the database is dropped" || bad "restore.sh: rc=$rc $out"

# the setup wizard asks before it drops a table
a="$(grep -n 'rivetDumpEngineRefusal(' "$ROOT/setup/index.php" | head -1 | cut -d: -f1)"; b="$(grep -n 'DROP TABLE IF EXISTS' "$ROOT/setup/index.php" | head -1 | cut -d: -f1)"
[[ -n "$a" && -n "$b" && "$a" -lt "$b" ]] && ok "the setup wizard refuses before it drops a table" || bad "setup/index.php: check at '${a}', first drop at '${b}'"
exit $fail
