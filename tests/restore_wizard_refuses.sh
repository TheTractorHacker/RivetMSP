#!/usr/bin/env bash
# The setup wizard's restore changes nothing when it refuses. A copy of the app is served on loopback with a PRIVATE MariaDB (never the host's).
# Run: RIVETMSP_PRIVATE_SOCKET=/path/mysqld.sock bash tests/restore_wizard_refuses.sh
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:?set RIVETMSP_PRIVATE_SOCKET to a private MariaDB socket}"
q() { mariadb --no-defaults -S "$SOCK" -uroot -N "$@"; }
[[ "$(q -e 'select @@hostname')" != "$(hostname)" ]] || { echo "refusing: that is this machine's MariaDB" >&2; exit 2; }
X="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"; db="ric_wz_$X"; u="ric_wzu_$X"
T="$(mktemp -d)"; pid=""; fail=0
ok() { echo "ok   $1"; }; bad() { echo "FAIL $1"; fail=1; }
trap '[[ -z "$pid" ]] || kill "$pid" 2>/dev/null; q -e "DROP DATABASE IF EXISTS $db; DROP USER IF EXISTS $u@localhost"; rm -rf "$T"' EXIT
mkdir "$T/app"; (cd "$ROOT" && tar --exclude=.git --exclude=./config.php --exclude=./uploads -cf - .) | tar -xf - -C "$T/app"
mkdir -p "$T/app/uploads/tickets"; echo "kept" > "$T/app/uploads/tickets/kept.txt"
printf "<?php\n\$database = '%s';\n\$mysqli = mysqli_connect('localhost', '%s', 'pw', \$database) or die('no database');\n\$installation_id = 'x';\n\$config_settings_enc_key = '%064d';\n" "$db" "$u" 0 > "$T/app/config.php"
q -e "CREATE DATABASE $db; CREATE TABLE $db.keep_me (v int); INSERT INTO $db.keep_me VALUES (7); CREATE USER $u@localhost IDENTIFIED BY 'pw'"
grant() { q -e "REVOKE ALL PRIVILEGES, GRANT OPTION FROM $u@localhost; GRANT $1 ON \`ric\\_wz\\_$X\`.* TO $u@localhost"; }
base='SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES'
port=$((20000 + RANDOM % 20000))
php -d mysqli.default_socket="$SOCK" -d session.save_path="$T" -S "127.0.0.1:$port" -t "$T/app" > "$T/server.log" 2>&1 & pid=$!
for _ in $(seq 50); do curl -s -o /dev/null "http://127.0.0.1:$port/setup/index.php" && break; read -t 0.2 <> <(:) || true; done

# make_zip <file> <extra uploads entry, or ""> <extra SQL> [database version, "" for none]
version="$(sed -n 's/.*"LATEST_DATABASE_VERSION", "\([0-9.]*\)".*/\1/p' "$ROOT/includes/database_version.php")"
make_zip() {
    php -r '$u = new ZipArchive; $u->open("$argv[1].u", ZipArchive::CREATE); $u->addFromString("tickets/index.php", "");
        if ($argv[2] !== "") $u->addFromString($argv[2], "<?php echo 1;"); $u->close();
        $z = new ZipArchive; $z->open($argv[1], ZipArchive::CREATE);
        $v = $argv[4] === "" ? "" : "CREATE TABLE `settings` (\n  `company_id` int,\n  `config_current_database_version` varchar(10)\n);\nINSERT INTO `settings` VALUES (1,\x27$argv[4]\x27);\n";
        $z->addFromString("db.sql", "DROP TABLE IF EXISTS `restored`;\nCREATE TABLE `restored` (`a` int);\n" . $v . $argv[3]);
        $z->addFile("$argv[1].u", "uploads.zip"); $z->close();' -- "$1" "$2" "$3" "${4-$version}"
}
# every setup POST needs the wizard's CSRF token and its session cookie
token() { curl -s -b "$T/jar" -c "$T/jar" "http://127.0.0.1:$port/setup/index.php?restore" | grep -o 'name="setup_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//'; }
send() { local t; t="$(token)"; curl -s -m 60 -b "$T/jar" -c "$T/jar" -F "setup_csrf=$t" -F restore=1 -F "confirm_database=$db" -F "backup_zip=@$1;type=application/zip" "http://127.0.0.1:$port/setup/index.php?restore"; }
untouched() { [[ "$(q -e "SELECT v FROM $db.keep_me" 2>/dev/null)" == 7 && "$(q -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db'")" == 1 && -f "$T/app/uploads/tickets/kept.txt" ]]; }

grant "$base"
make_zip "$T/script.zip" tickets/x.php ""
out="$(send "$T/script.zip")"; [[ "$out" == *"Nothing was restored: these files of the backup"*"tickets/x.php"* ]] && untouched && ok "a script among the uploads: refused before anything changes" || bad "script: ${out:0:300}"
make_zip "$T/view.zip" "" 'CREATE ALGORITHM=UNDEFINED DEFINER=`gone`@`localhost` SQL SECURITY DEFINER VIEW `v` AS select 1 AS `a`;'
out="$(send "$T/view.zip")"; [[ "$out" == *"Nothing was restored: the database account cannot create everything"* ]] && untouched && ok "an account without CREATE VIEW: refused before anything changes" || bad "rights: ${out:0:300}"
grant "$base, CREATE VIEW, SHOW VIEW"
packet="$(q -e 'SELECT @@global.max_allowed_packet')"
make_zip "$T/big.zip" "" "INSERT INTO \`restored\` VALUES (1);"
php -r '$z = new ZipArchive; $z->open($argv[1]); $sql = $z->getFromName("db.sql") . "CREATE TABLE `b` (`t` longtext);\nINSERT INTO `b` VALUES (\x27" . str_repeat("x", 3 * 1024 * 1024) . "\x27);\n"; $z->addFromString("db.sql", $sql); $z->close();' -- "$T/big.zip"
q -e 'SET GLOBAL max_allowed_packet = 2097152'
out="$(send "$T/big.zip")"; q -e "SET GLOBAL max_allowed_packet = $packet"
[[ "$out" == *"Nothing was restored"*"max_allowed_packet"* ]] && untouched && ok "a statement longer than max_allowed_packet: refused before anything changes" || bad "packet: ${out:0:300}"
make_zip "$T/both.zip" tickets/a.php.txt ""
out="$(send "$T/both.zip")"; [[ "$out" == *"tickets/a.php.txt"* ]] && untouched && ok "with the privilege, a refused file type still changes nothing without the tick box" || bad "no tick: ${out:0:300}"
make_zip "$T/newer.zip" "" "" 99.0.0
out="$(send "$T/newer.zip")"; [[ "$out" == *"Nothing was restored: this backup is newer than the installed code"*"99.0.0"*"$version"* ]] && untouched && ok "a backup newer than the code: refused before anything changes" || bad "newer: ${out:0:300}"
make_zip "$T/unknown.zip" "" "" ""
out="$(send "$T/unknown.zip")"; [[ "$out" == *"Nothing was restored: the version cannot be compared"* ]] && untouched && ok "a backup without a version: refused without the tick box" || bad "unknown: ${out:0:300}"
out="$(send "$T/view.zip")"
[[ "$(q -e "SELECT definer FROM information_schema.views WHERE table_schema='$db'" )" == "$u@localhost" && "$(q -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$db' AND table_name='keep_me'")" == 0 ]] \
    && ok "with the privilege the same zip restores, and the view is this account's" || bad "restore: ${out:0:300}"
exit $fail
