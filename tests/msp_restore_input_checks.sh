#!/usr/bin/env bash
# Restore input checks (deploy/lib/restore_guard.sh / .php): honest backups restore; anything a backup of this app would not hold is refused
# with nothing changed; a database that is not this installation's is not overwritten without its name.
# Needs a PRIVATE MariaDB with root over a socket (RIVETMSP_PRIVATE_SOCKET), never the host's. Run: bash tests/msp_restore_input_checks.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:?set RIVETMSP_PRIVATE_SOCKET to a private MariaDB socket}"
[[ "$(readlink -f "$SOCK")" != /run/mysqld/mysqld.sock && -S "$SOCK" ]] || { echo "refusing: not a private socket"; exit 2; }
T="$(mktemp -d)"; X="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
src="ric_src_$X"; dst="ric_dst_$X"; other="ric_other_$X"; web="ric_web_$X"; u="ric_u_$X"; d="drill_ric$X"
q() { mariadb --no-defaults -S "$SOCK" -uroot -N -r "$@"; }
trap 'q -e "DROP USER IF EXISTS ric_prev_$X@localhost; DROP DATABASE IF EXISTS \`ric-p_r-$X\`; DROP USER IF EXISTS \`ric-pu_$X\`@localhost; DROP USER IF EXISTS ric_app2_$X@localhost; DROP DATABASE IF EXISTS \`ric-d_n-$X\`; DROP USER IF EXISTS \`ric-u_n-$X\`@localhost; DROP USER IF EXISTS \`ric-old_n-$X\`@localhost; DROP DATABASE IF EXISTS ric_n2_$X; DROP USER IF EXISTS ric_n2u_$X@localhost; DROP USER IF EXISTS ric_gone_$X@localhost; DROP DATABASE IF EXISTS $src; DROP DATABASE IF EXISTS $dst; DROP DATABASE IF EXISTS $other; DROP DATABASE IF EXISTS $web; DROP USER IF EXISTS $u@localhost;"; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir "$T/bin" "$T/ini"
printf '#!/bin/sh\ncase "$1" in\n  --help) exec mariadb --help ;;\n  --defaults-extra-file=*) f="$1"; shift; exec mariadb "$f" --socket="%s" "$@" ;;\n  --defaults-file=*) f="$1"; shift; exec mariadb "$f" --socket="%s" "$@" ;;\n  *) exec mariadb --no-defaults --socket="%s" -uroot "$@" ;;\nesac\n' "$SOCK" "$SOCK" "$SOCK" > "$T/bin/mysql"
chmod 755 "$T/bin/mysql"
printf 'mysqli.default_socket=%s\n' "$SOCK" > "$T/ini/zz.ini"
export PATH="$T/bin:$PATH" PHP_INI_SCAN_DIR=":$T/ini" RIVETMSP_KEYFILE=/nonexistent/k RIVETMSP_REDIS_PORT=1 RIVETMSP_REDIS_ENV_FILE=/nonexistent

q -e "CREATE USER $u@localhost IDENTIFIED BY 'pw'; CREATE DATABASE $src; CREATE DATABASE $dst; CREATE DATABASE $other; CREATE DATABASE $web;
      GRANT ALL ON \`ric\\_%\`.* TO $u@localhost; CREATE TABLE $other.users (id int); INSERT INTO $other.users VALUES (1),(2)"
printf '[client]\nhost=localhost\nuser=%s\npassword=pw\n' "$u" > "$T/client.cnf"; chmod 600 "$T/client.cnf"

# a real installation, made by the real command-line setup
mkdir "$T/app"; (cd "$ROOT" && tar --exclude=.git --exclude=./config.php -cf - .) | tar -xf - -C "$T/app"
setup() { ( cd "$T/app/scripts" && RIVETMSP_SKIP_KEYFILE=1 php setup_cli.php --non-interactive --host=localhost --username="$u" --password=pw --database="$1" \
    --base-url=t.example.test --locale=en_US --timezone=UTC --currency=USD --company-name=T --country="United States" \
    --user-name="T Admin" --user-email=t@example.test --user-password="Scratch-only-pass-1234" </dev/null ); }
rm -f "$T/app/config.php"
out="$(setup "$other" 2>&1)"
[[ "$(q "$other" -e 'SELECT COUNT(*) FROM users')" == 2 && "$(q -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$other'")" == 1 && ! -e "$T/app/config.php" ]] \
    && ok "setup leaves a database with other data alone" || bad "setup on a used database: $(echo "$out" | tail -3)"
out="$(setup "$src" 2>&1)"
id="$(sed -n "s/^\$installation_id = '\(.*\)';/\1/p" "$T/app/config.php")"
[[ "$(q "$src" -e 'SELECT COUNT(*) FROM users')" == 1 && -n "$id" ]] && ok "setup into an empty database works" || bad "setup: $(echo "$out" | tail -3)"
q "$src" -e "INSERT INTO tags (tag_name, tag_type, tag_color, tag_icon) VALUES ('text with \\\\! and ; and /* and DEFINER=\`x\`@\`y\`', 1, 'red', 'tag'), ('line\nsource /etc/x', 1, 'red', 'tag')"

# the two kinds of honest dump
mariadb-dump --no-defaults -S "$SOCK" -uroot --single-transaction --quick --routines --triggers "$src" > "$T/cli.sql"
php -r 'mysqli_report(MYSQLI_REPORT_OFF); chdir($argv[1] . "/admin"); define("FROM_POST_HANDLER", true); $_SERVER["DOCUMENT_ROOT"] = $argv[1];
    require $argv[1] . "/config.php"; require $argv[1] . "/vendor/autoload.php"; require $argv[1] . "/admin/post/backup.php"; dump_database_streaming($mysqli, $argv[2]);' -- "$T/app" "$T/zip.sql"
[[ -s "$T/zip.sql" ]] || bad "no in-app dump"
sum() { q -e "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$1'), ' ', (SELECT COUNT(*) FROM information_schema.views WHERE table_schema='$1'))"; q "$1" -e 'SELECT tag_name FROM tags ORDER BY tag_id; CHECKSUM TABLE users, settings, companies' | sed "s/^$1\.//"; }
want="$(sum "$src")"

# run <dump> <code>: the functions of deploy/restore.sh as it calls them, against $dst
run() {
    bash -c 'source "$1/deploy/restore.sh"; APP_DIR="$1"; DB_HOST="${TEST_DB_HOST:-localhost}" DB_USER="$2" DB_PASS=pw DB_NAME="$3" SQL_FILE="$4" INSTALLATION_ID="$5" NO_PRE_RESTORE_BACKUP_CONFIRMED=1
        UNATTENDED=1; mysql_require_sandbox; eval "$6"' _ "$ROOT" "$u" "${DB:-$dst}" "$1" "$id" "$2" 2>&1
}
for kind in cli zip; do
    q -e "DROP DATABASE $dst; CREATE DATABASE $dst"
    out="$(run "$T/$kind.sql" 'import_database')"; rc=$?
    [[ $rc -eq 0 && "$(sum "$dst")" == "$want" ]] && ok "honest $kind backup restores" || bad "$kind: rc=$rc $(echo "$out" | tail -4)"
done

reset() { q -e "DROP DATABASE $dst; CREATE DATABASE $dst; CREATE TABLE $dst.keep (v int); INSERT INTO $dst.keep VALUES (7)"; }
kept() { [[ "$(q "$dst" -e 'SELECT v FROM keep' 2>/dev/null)" == 7 && "$(q "$other" -e 'SELECT COUNT(*) FROM users' 2>/dev/null)" == 2 && ! -e "$T/marker" ]]; }
reset
n=0
while IFS= read -r line; do
    n=$((n + 1))
    { cat "$T/cli.sql"; printf '%s\n' "${line//@T@/$T}"; } > "$T/bad.sql"
    out="$(run "$T/bad.sql" 'import_database')"; rc=$?
    [[ $rc -ne 0 && "$out" == *"restore input checks"* ]] && kept || bad "refused input $n: rc=$rc $(echo "$out" | tail -2)"
done <<'CASES'
\! touch @T@/marker
system touch @T@/marker
/*!40101 \! touch @T@/marker */;
source /etc/hostname
tee @T@/marker
USE mysql;
CREATE DATABASE extra;
DROP DATABASE IF EXISTS extra;
GRANT ALL ON *.* TO x@localhost;
SELECT 1 INTO OUTFILE '@T@/marker';
LOAD DATA LOCAL INFILE '/etc/hostname' INTO TABLE keep;
SET GLOBAL sql_mode='';
CASES
[[ $fail -eq 0 ]] && ok "$n kinds of unexpected input are refused, nothing changed"
# the client options alone (without the check) run nothing either
for line in '\! touch @T@/marker' 'system touch @T@/marker'; do
    printf '%s\n' "${line//@T@/$T}" > "$T/bad.sql"
    run "$T/bad.sql" 'client_file; restore_import_sql "$DB_CLIENT_FILE" "$DB_NAME" "$SQL_FILE"' >/dev/null
    [[ ! -e "$T/marker" ]] && ok "client commands are off during the import" || { bad "client command ran"; rm -f "$T/marker"; }
done

# the safety backup deletes nothing, and the chosen archive is checked again after it
mkdir "$T/keep"; touch -d '40 days ago' "$T/keep/backup-db-old.tar.gz.enc" "$T/keep/backup-db-old.settings-key"
out="$(bash -c 'source "$1/deploy/backup.sh"; DEST="$2"; RETENTION_DAYS=14; NO_RETENTION=1; cleanup_old_backups; NO_RETENTION=0; ls "$2"; cleanup_old_backups; echo AFTER; ls "$2"' _ "$ROOT" "$T/keep" 2>&1)"
[[ "${out%%AFTER*}" == *backup-db-old.tar.gz.enc*backup-db-old.settings-key* || "${out%%AFTER*}" == *backup-db-old.settings-key*backup-db-old.tar.gz.enc* ]] && [[ -z "$(ls "$T/keep")" ]] \
    && ok "--no-retention keeps older backups and their key files" || bad "retention: $out"
mkdir "$T/tool"; printf '#!/bin/sh\necho "$@" > "%s/args"; [ -e "%s/take" ] && rm -f "%s/chosen.enc"; exit 0\n' "$T" "$T" "$T" > "$T/tool/backup.sh"; chmod 755 "$T/tool/backup.sh"
safety() { echo data > "$T/chosen.enc"; bash -c 'source "$1/deploy/restore.sh"; SCRIPT_DIR="$2/tool" APP_DIR="$2/app" BACKUP_FILE="$2/chosen.enc" PASSPHRASE_FILE="$2/client.cnf" NO_PRE_RESTORE_BACKUP_CONFIRMED=0
    BACKUP_FINGERPRINT="$(backup_fingerprint)"; run_pre_restore_backup; echo WENT_ON' _ "$ROOT" "$T" 2>&1; }
out="$(safety)"; [[ "$out" == *WENT_ON* && "$(cat "$T/args")" == *--no-retention* ]] && ok "the safety backup is taken with --no-retention" || bad "safety: $out"
: > "$T/take"; out="$(safety)"; rm "$T/take"; [[ "$out" != *WENT_ON* && "$out" == *"removed or changed"* ]] && ok "an archive that changed during the safety backup stops the restore" || bad "vanished: $out"

# which database may be overwritten
own() { run "$T/cli.sql" "client_file; restore_require_own_database \"\$DB_CLIENT_FILE\" \"\$DB_NAME\" \"\$INSTALLATION_ID\" '${1:-}' 1 '$ROOT'; echo ALLOWED"; }
out="$(DB=$other own)"; [[ "$out" != *ALLOWED* && "$out" == *"--confirm-database=$other"* ]] && ok "a database with other data needs its name" || bad "other: $out"
out="$(DB=$other own wrong)"; [[ "$out" != *ALLOWED* ]] && ok "a wrong name is not accepted" || bad "wrong name: $out"
out="$(DB=$other own "$other")"; [[ "$out" == *ALLOWED* ]] && ok "the named database is accepted" || bad "confirm: $out"
# MySQL has no database comments, so there even the installation's own database is asked about
mysql_server=0; [[ "$(q -e 'SELECT VERSION()')" == *MariaDB* ]] || mysql_server=1
out="$(DB=$src own)"
if (( mysql_server )); then [[ "$out" == *"--confirm-database=$src"* ]] && ok "MySQL: the own database needs its name too" || bad "own: $out"
else [[ "$out" == *ALLOWED* ]] && ok "this installation's own database is accepted" || bad "own: $out"; fi
q -e "CREATE DATABASE IF NOT EXISTS $web"; out="$(DB=$web own)"; [[ "$out" == *ALLOWED* ]] && ok "an empty database is accepted" || bad "empty: $out"
out="$(DB=mysql own mysql)"; [[ "$out" != *ALLOWED* && "$out" == *"server itself"* ]] && ok "a server database is never a target" || bad "system: $out"

# the wizard's gate and importer
php -r 'mysqli_report(MYSQLI_REPORT_OFF); require $argv[1] . "/setup/setup_functions.php";
    $c = static fn(string $d) => new mysqli("localhost", $argv[2], "pw", $d);
    echo (int) rivetDatabaseIsOwnOrEmpty($c($argv[3]), $argv[6]), (int) rivetDatabaseIsOwnOrEmpty($c($argv[4]), $argv[6]), (int) rivetDatabaseIsOwnOrEmpty($c($argv[5]), $argv[6]), "\n";
    $m = $c($argv[5]); importSqlFile($m, $argv[7]); echo "imported\n";
    file_put_contents($argv[8], "CREATE TABLE a (x int);\n\\! true\n"); try { importSqlFile($m, $argv[8]); echo "NOT REFUSED\n"; } catch (Throwable $e) { echo "refused\n"; }
' -- "$T/app" "$u" "$other" "$src" "$web" "$id" "$T/zip.sql" "$T/bad.sql" > "$T/w.out" 2>&1
gates=011; (( mysql_server )) && gates=001
[[ "$(cat "$T/w.out")" == "$gates"$'\nimported\nrefused' && "$(sum "$web")" == "$want" ]] && ok "wizard: same gate, honest dump imports, unexpected input refused" || bad "wizard: $(head -c 400 "$T/w.out")"
# the account that imports must be able to create everything in the backup: checked, with the commands to run, before anything is dropped
app_grants='SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES'
n2="ric_n2_$X"; n2u="ric_n2u_$X"; gone="ric_gone_$X"
q -e "CREATE DATABASE $n2; CREATE TABLE $n2.keep (v int); INSERT INTO $n2.keep VALUES (7); CREATE USER $n2u@localhost IDENTIFIED BY 'pw'; GRANT $app_grants ON \`ric\\_n2\\_$X\`.* TO $n2u@localhost"
sed "s/DEFINER=\`$u\`@\`localhost\`/DEFINER=\`ric_prev_$X\`@\`localhost\`/g" "$T/cli.sql" > "$T/old-server.sql"   # as made on another server
{ cat "$T/old-server.sql"; printf '/*!50001 CREATE ALGORITHM=UNDEFINED */\n/*!50013 DEFINER=`%s`@`localhost` SQL SECURITY DEFINER */\n/*!50001 VIEW `v_x` AS select 1 AS `a` */;\n' "$gone"; } > "$T/def.sql"
imp() { DB="$n2" u="$n2u" run "$1" 'import_database'; }
out="$(imp "$T/def.sql")"; rc=$?
[[ $rc -ne 0 && "$out" == *"Nothing was changed"* && "$out" == *"CREATE VIEW"* && "$(q $n2 -e 'SELECT v FROM keep')" == 7 ]] \
    && ok "an account without the view privileges: refused before the drop" || bad "rights: rc=$rc $(echo "$out" | tail -8)"
q -e "GRANT CREATE VIEW, SHOW VIEW ON \`ric\\_n2\\_$X\`.* TO $n2u@localhost"
out="$(imp "$T/def.sql")"; rc=$?
[[ $rc -eq 0 && "$(q -e "SELECT definer FROM information_schema.views WHERE table_schema='$n2' AND table_name='v_x'")" == "$n2u@localhost" && "$(q $n2 -e 'SELECT a FROM v_x')" == 1 ]] \
    && ok "a view dumped under another account restores as the app's account" || bad "definer: rc=$rc $(echo "$out" | tail -5)"
q -e "DROP DATABASE $n2; DROP USER $n2u@localhost; DROP USER IF EXISTS $gone@localhost"

# the rights check reads the account it was given, also when root has its own option file (~/.my.cnf wins over --defaults-extra-file)
body="$(sed -n '/^restore_require_import_rights()/,/^}/p' "$ROOT/deploy/lib/restore_guard.sh")"
[[ "$body" != *--defaults-extra-file=* && "$body" == *--defaults-file=* ]] && ok "the rights check ignores other option files" || bad "rights check reads other option files"

# the printed commands, run exactly as printed, for a database and accounts with a dash and an underscore in their names
dn="ric-d_n-$X"; dnu="ric-u_n-$X"; dng="ric-old_n-$X"
q -e "CREATE DATABASE \`$dn\`; CREATE USER \`$dnu\`@localhost IDENTIFIED BY 'pw'; GRANT $app_grants ON \`$(printf '%s' "$dn" | sed 's/_/\\_/g')\`.* TO \`$dnu\`@localhost"
{ cat "$T/old-server.sql"; printf '/*!50001 CREATE ALGORITHM=UNDEFINED */\n/*!50013 DEFINER=`%s`@`localhost` SQL SECURITY DEFINER */\n/*!50001 VIEW `v_x` AS select 1 AS `a` */;\n' "$dng"; } > "$T/dash.sql"
dimp() { cp "$T/dash.sql" "$T/dash.run.sql"; DB="$dn" u="$dnu" run "$T/dash.run.sql" 'import_database'; }   # the import edits its file
# deploy/restore.sh here drops view definers before it looks at rights, so the printed account commands are checked at the rights check itself
rights='client_file; restore_require_import_rights "$DB_CLIENT_FILE" "$SQL_FILE" "$DB_NAME"'
drights() { DB="$dn" u="$dnu" run "$T/dash.sql" "$rights"; }
out="$(drights)"; rc=$?
printf '#!/bin/sh\nexec mariadb --no-defaults --socket="%s" -uroot "$@"\n' "$SOCK" > "$T/bin/mariadb-as-root"; printf '#!/bin/sh\nshift; exec "%s" "$@"\n' "$T/bin/mariadb-as-root" > "$T/bin/sudo"; chmod 755 "$T/bin/sudo" "$T/bin/mariadb-as-root"
printed() { grep "^  sudo mysql -e " <<< "$out" | if [[ "$1" == revoke ]]; then grep REVOKE; else grep -v REVOKE; fi; }
printed grant > "$T/grant.sh"; printed revoke > "$T/revoke.sh"
[[ $rc -ne 0 && -s "$T/grant.sh" && -s "$T/revoke.sh" ]] && sh -e "$T/grant.sh" && ok "names with - and _: the printed commands run as printed" || bad "dash names: rc=$rc $(echo "$out" | tail -9)"
out="$(dimp)"; rc=$?; sh -e "$T/revoke.sh"
left="$(q -e "SHOW GRANTS FOR \`$dnu\`@localhost" | grep -c 'SET USER\|SET_ANY_DEFINER\|SET_USER_ID')"
[[ $rc -eq 0 && "$left" == 0 && "$(q "$dn" -e 'SELECT a FROM v_x')" == 1 ]] && ok "it restores, the view reads and no right to act as another account is left" || bad "dash restore: rc=$rc left=$left $(echo "$out" | tail -4)"
g_old="$(q -e "SHOW GRANTS FOR \`$dng\`@localhost")"; g_app="$(q -e "SHOW GRANTS FOR \`$dnu\`@localhost")"
[[ -z "${SHOW_GRANTS:-}" ]] || printf 'SHOW GRANTS (locked account):\n%s\nSHOW GRANTS (app account):\n%s\n' "$g_old" "$g_app" | sed 's/IDENTIFIED BY PASSWORD .*/IDENTIFIED BY PASSWORD (hidden)/'
esc="$(printf '%s' "$dn" | sed 's/_/\\_/g')"
[[ "$(grep -vc '^GRANT USAGE ON \*\.\* TO ' <<< "$g_old")" == 1 && "$(grep -c '^GRANT ALL PRIVILEGES ON `'"${esc//\\/\\\\}"'`\.\* TO ' <<< "$g_old")" == 1 && "$(grep -c ' ON \*\.\* ' <<< "$g_old")" == 1 ]] \
    && ok "the locked account has rights on that one database only, with _ escaped, and nothing global" || bad "locked account grants: $g_old"
[[ "$(grep ' ON \*\.\* ' <<< "$g_app" | grep -vc '^GRANT USAGE ON ')" == 0 ]] && ok "the app account has no global right left" || bad "app grants: $g_app"
[[ "$(printed grant)" == *"SHOW VIEW"* ]] 2>/dev/null || true
# the same backup again: the locked account an earlier run of the commands made is still recognised
out="$(drights)"; [[ "$out" == *"sudo mysql -e"* && "$out" != *"uses the database account"* ]] && ok "a second restore prints the commands again for the locked account they made" || bad "second run: $(echo "$out" | tail -6)"
rm -f "$T/bin/sudo"
q -e "DROP DATABASE \`$dn\`; DROP USER \`$dnu\`@localhost; DROP USER \`$dng\`@localhost; DROP USER IF EXISTS ric_prev_$X@localhost"

# an account that is already there, or a system account, is never given anything by a printed command
pr="ric-p_r-$X"; other_acct="ric_app2_$X"; host_of=localhost
q -e "CREATE DATABASE \`$pr\`; CREATE TABLE \`$pr\`.keep (v int); CREATE USER \`ric-pu_$X\`@localhost IDENTIFIED BY 'pw'; GRANT $app_grants ON \`$(printf '%s' "$pr" | sed 's/_/\\_/g')\`.* TO \`ric-pu_$X\`@localhost; CREATE USER $other_acct@localhost IDENTIFIED BY 'x'"
view_of() { { cat "$T/old-server.sql"; printf '/*!50001 CREATE ALGORITHM=UNDEFINED */\n/*!50013 DEFINER=`%s`@`%s` SQL SECURITY DEFINER */\n/*!50001 VIEW `v_x` AS select 1 AS `a` */;\n' "$1" "$2"; } > "$T/who.sql"; DB="$pr" u="ric-pu_$X" run "$T/who.sql" "$rights"; }
for who in "root localhost" "$other_acct localhost" "mysql.sys localhost" "mariadb.sys localhost"; do
    out="$(view_of $who)"; rc=$?
    [[ $rc -ne 0 && "$out" == *"uses the database account"* && "$out" == *"only if you know this backup"* && "$out" != *"sudo mysql"* && "$(q "$pr" -e 'SHOW TABLES')" == keep ]] \
        && ok "${who% *}: named, no command printed, nothing changed" || bad "$who: rc=$rc $(echo "$out" | tail -4)"
done
q -e "GRANT SELECT ON *.* TO $other_acct@localhost; ALTER USER $other_acct@localhost ACCOUNT LOCK"
out="$(view_of "$other_acct" localhost)"; [[ "$out" != *"sudo mysql"* ]] && ok "a locked account with rights elsewhere gets no command either" || bad "locked elsewhere: $(echo "$out" | tail -4)"
out="$(TEST_DB_HOST=db.example.test view_of "ric_nobody_$X" localhost)"; [[ "$out" != *"sudo mysql"* ]] && ok "when accounts cannot be looked up no account command is printed" || bad "remote: $(echo "$out" | tail -4)"
out="$(view_of "ric_nobody_$X" localhost)"; [[ "$out" == *"GRANT CREATE VIEW, SHOW VIEW ON"* ]] && ok "the printed privilege grant includes SHOW VIEW" || bad "show view: $(echo "$out" | grep GRANT)"
q -e "DROP DATABASE \`$pr\`; DROP USER \`ric-pu_$X\`@localhost; DROP USER $other_acct@localhost"
# what a refusal quotes from the file cannot act on a terminal
printf 'CREATE TABLE t (a int) ENGINE=\033[31mbad;\n' > "$T/esc.sql"
out="$(run "$T/esc.sql" 'import_database')"; [[ "$out" == *"restore input checks"* && "$out" != *$'\033[31m'* && "$out" != *$'\033[31M'* ]] && ok "control characters are not echoed from a refused file" || bad "escape echoed"

# nothing unpacked may be a link where a file or folder belongs
links() { rm -rf "$T/x"; mkdir -p "$T/x/uploads/a" "$T/outside"; echo s > "$T/outside/secret"; ( cd "$T/x" && eval "$1" ); bash -c 'source "$1/deploy/restore.sh"; restore_refuse_links "$2"; echo ACCEPTED' _ "$ROOT" "$T/x" 2>&1; }
[[ "$(links 'echo 1 > uploads/a/f')" == *ACCEPTED* ]] && ok "a plain archive is accepted" || bad "plain refused"
c=0; for l in "rm -r uploads; ln -s $T/outside uploads" "ln -s $T/outside uploads/a/dir" "ln -s ../../outside uploads/rel" "ln -s $T/outside/secret backup-manifest.json" "rm -r uploads; echo 1 > uploads"; do
    c=$((c + 1)); [[ "$(links "$l")" != *ACCEPTED* ]] || bad "link case $c accepted"
done
[[ $fail -eq 0 ]] && ok "links in the place of files or folders are refused"
grep -q "CREATE TEMPORARY TABLES, CREATE VIEW, SHOW VIEW ON" "$ROOT/deploy/install.sh" && ok "install.sh grants the view privileges" || bad "install.sh grants"

# a shared database, and the mark the update gives an existing installation
mk() { q -e "SELECT schema_comment FROM information_schema.schemata WHERE schema_name='$src'"; }
q -e "ALTER DATABASE $src COMMENT=''"
upd() { ( cd "$T/app/scripts" && RIVETMSP_SKIP_KEYFILE=1 php update_cli.php --update_db 2>&1 ); }
(( mysql_server )) && { echo "ok   (MySQL: no database comments, mark cases not run)"; exit $fail; }
ver="$(q "$src" -e 'SELECT config_current_database_version FROM settings LIMIT 1')"
# halfway: a step runs, then its new version number cannot be written
q "$src" -e "UPDATE settings SET config_current_database_version='2.6.100'; CREATE TRIGGER stop_here BEFORE UPDATE ON settings FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'test stop'"
out="$(upd)"; rc=$?
[[ $rc -ne 0 && -z "$(mk)" ]] && ok "an update that fails halfway leaves no mark" || bad "failed update: rc=$rc mark=$(mk) $(echo "$out" | tail -3)"
q "$src" -e "DROP TRIGGER stop_here; UPDATE settings SET config_current_database_version='$ver'"; q -e "ALTER DATABASE $src COMMENT=''; CREATE TABLE $src.wp_posts (id int)"
out="$(upd)"; rc=$?
[[ $rc -eq 0 && -z "$(mk)" ]] && ok "a shared database is not marked by the update" || bad "shared update: rc=$rc mark=$(mk) $(echo "$out" | tail -3)"
out="$(DB=$src own)"; [[ "$out" != *ALLOWED* && "$out" == *"not this application's, such as: wp_posts"* ]] && ok "a shared database is asked about and the unknown table named" || bad "shared: $out"
q -e "DROP TABLE $src.wp_posts"
out="$(upd)"; rc=$?
[[ $rc -eq 0 && "$(mk)" == rivetmsp:* ]] && ok "a finished update marks the existing database" || bad "update: rc=$rc $(echo "$out" | tail -5)"
out="$(DB=$src own)"; [[ "$out" == *ALLOWED* ]] && ok "installed and updated: no table counts as foreign" || bad "false unknown: $out"

exit $fail
