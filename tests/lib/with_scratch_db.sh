#!/usr/bin/env bash
# Usage: tests/lib/with_scratch_db.sh <command...>
# Creates a throwaway schema-only DB (name contains "scratch") from db.sql plus a throwaway user, exports RIVETMSP_TEST_DB* for the
# command, then drops both. Never touches a live database.
set -u
root="$(cd "$(dirname "$0")/../.." && pwd)"
sfx="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
db="rivetmsp_scratch_$sfx"; usr="scr_$sfx"; pw="$(head -c12 /dev/urandom | od -An -tx1 | tr -d ' \n')"
# Private test server first (never the host MariaDB): RIVETMSP_PRIVATE_SOCKET (default /dev/shm/rt-sock/mysqld.sock, a throwaway
# docker/tmpfs MariaDB). PHP reaches it through mysqli.default_socket, so tests that connect to 'localhost' need no change.
# The host MariaDB is used only when RIVETMSP_ALLOW_HOST_DB=1 is set explicitly.
sock="${RIVETMSP_PRIVATE_SOCKET:-/dev/shm/rt-sock/mysqld.sock}"
if [[ -S "$sock" ]]; then
    M="mariadb --no-defaults -S $sock -uroot"
    mkdir -p /dev/shm/rt-ini; printf 'mysqli.default_socket=%s\npdo_mysql.default_socket=%s\n' "$sock" "$sock" > /dev/shm/rt-ini/zz-rt.ini
    export PHP_INI_SCAN_DIR=":/dev/shm/rt-ini"
elif [[ "${RIVETMSP_ALLOW_HOST_DB:-}" == "1" ]]; then
    M="sudo -n mysql"
else
    echo "no private test database (socket $sock); start one or set RIVETMSP_ALLOW_HOST_DB=1" >&2; exit 2
fi
$M -e "CREATE DATABASE \`$db\`; CREATE USER '$usr'@'localhost' IDENTIFIED BY '$pw'; GRANT ALL ON \`$db\`.* TO '$usr'@'localhost';" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:" 
# SCRATCH_TABLES="history invoices" loads only those CREATE TABLE statements (fast on a busy server); default is the whole schema.
if [[ -n "${SCRATCH_TABLES:-}" ]]; then
    for t in ${SCRATCH_TABLES}; do
        awk -v t="CREATE TABLE \`$t\` (" 'index($0,t)==1{p=1} p{print} p&&/^\) ENGINE/{p=0}' "$root/db.sql"
    done | $M "$db" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:"
else
    $M "$db" < "$root/db.sql" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:"
fi
RIVETMSP_TEST_DB=1 RIVETMSP_TEST_DB_NAME="$db" RIVETMSP_TEST_DB_USER="$usr" RIVETMSP_TEST_DB_PASS="$pw" "$@"
rc=$?
$M -e "DROP DATABASE \`$db\`; DROP USER '$usr'@'localhost';" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:"
exit $rc
