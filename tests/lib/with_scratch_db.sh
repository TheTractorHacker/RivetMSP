#!/usr/bin/env bash
# Usage: tests/lib/with_scratch_db.sh <command...>
# Creates a throwaway schema-only DB (name contains "scratch") from db.sql plus a throwaway user, exports RIVETMSP_TEST_DB* for the
# command, then drops both. Never touches a live database.
set -u
root="$(cd "$(dirname "$0")/../.." && pwd)"
sfx="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"
db="rivetmsp_scratch_$sfx"; usr="scr_$sfx"; pw="$(head -c12 /dev/urandom | od -An -tx1 | tr -d ' \n')"
# Private test server first (never the host MariaDB): RIVETMSP_PRIVATE_SOCKET (default /dev/shm/rt-sock-$(id -u)/mysqld.sock, a throwaway
# docker/tmpfs MariaDB). PHP reaches it through mysqli.default_socket, so tests that connect to 'localhost' need no change.
# The host MariaDB is used only when RIVETMSP_ALLOW_HOST_DB=1 is set explicitly.
# RT1121-R3: the socket is also exported (RIVETMSP_PRIVATE_SOCKET) so a test that starts a child with its own environment, or runs the mysql CLI,
# passes it explicitly instead of falling back to the default host socket; the host socket is refused outright; every run gets its own ini and
# temp directory (no shared /dev/shm/rt-ini file, no litter in /tmp), removed on exit, INT and TERM; the clock zone is pinned.
sock="${RIVETMSP_PRIVATE_SOCKET:-/dev/shm/rt-sock-$(id -u)/mysqld.sock}"
# RT1121-R7: socket trust. Default: a per-user directory (/dev/shm/rt-sock-<uid>). The check is on the DIRECTORY (owner = this user or root, no group/other write bit) because a
# socket's own uid proves little: the owner uid is 65534 inside an unprivileged user namespace (bwrap, rootless containers), and any docker-group user can plant a socket owned by
# uid 999 in a shared directory. A socket in a shared (group/other-writable) directory is accepted only when it is owned by this user, root or a system uid (< 1000, not 65534),
# the pre-R7 rule. RIVETMSP_ALLOW_FOREIGN_SOCKET=1 skips the check.
rt_sock_dir="$(dirname "$sock")"
if [[ -S "$sock" && "${RIVETMSP_ALLOW_FOREIGN_SOCKET:-}" != "1" ]]; then
    sock_uid="$(stat -c %u "$sock" 2>/dev/null || echo 0)"; dir_uid="$(stat -c %u "$rt_sock_dir" 2>/dev/null || echo 0)"; dir_mode="$(stat -c %a "$rt_sock_dir" 2>/dev/null || echo 777)"
    dir_private=0; if [[ ( "$dir_uid" == "$(id -u)" || "$dir_uid" == 0 ) && $(( 8#$dir_mode & 8#022 )) -eq 0 ]]; then dir_private=1; fi
    if [[ $dir_private -eq 0 ]]; then
        if [[ "$sock_uid" == 65534 ]]; then
            echo "refusing: $sock is owned by uid 65534 (unknown: a user-namespace overflow uid) in a shared directory; use a private 0700 directory such as /dev/shm/rt-sock-$(id -u), or set RIVETMSP_ALLOW_FOREIGN_SOCKET=1" >&2; exit 2
        fi
        if [[ "$sock_uid" -ge 1000 && "$sock_uid" != "$(id -u)" ]]; then
            echo "refusing: $sock is owned by uid $sock_uid, another user (set RIVETMSP_ALLOW_FOREIGN_SOCKET=1 to allow)" >&2; exit 2
        fi
    fi
fi
ini_dir=""; tmp_dir=""
if [[ "$(readlink -f "$sock" 2>/dev/null || echo "$sock")" == "/run/mysqld/mysqld.sock" || "$sock" == "/var/run/mysqld/mysqld.sock" ]] && [[ "${RIVETMSP_ALLOW_HOST_DB:-}" != "1" ]]; then
    echo "refusing: $sock is the host MariaDB socket; set RIVETMSP_ALLOW_HOST_DB=1 to use it on purpose" >&2; exit 2
fi
if [[ -S "$sock" ]]; then
    M="mariadb --no-defaults -S $sock -uroot"
    ini_dir="$(mktemp -d /dev/shm/rt-ini.XXXXXX)"; tmp_dir="$(mktemp -d /dev/shm/rt-tmp.XXXXXX)"
    printf 'mysqli.default_socket=%s\npdo_mysql.default_socket=%s\n' "$sock" "$sock" > "$ini_dir/zz-rt.ini"
    export PHP_INI_SCAN_DIR=":$ini_dir" RIVETMSP_PRIVATE_SOCKET="$sock" TMPDIR="$tmp_dir"
elif [[ "${RIVETMSP_ALLOW_HOST_DB:-}" == "1" ]]; then
    M="sudo -n mysql"
    unset RIVETMSP_PRIVATE_SOCKET
else
    echo "no private test database (socket $sock); start one or set RIVETMSP_ALLOW_HOST_DB=1" >&2; exit 2
fi
# RT1121-R4: hermetic Redis: a test must never read or write the host Redis (default 127.0.0.1:6380). A closed port makes every guard fail open, as in production
# without Redis; scratch_app.php starts its own Redis and removes these overrides for its php -S child.
export RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=1 RIVETMSP_REDIS_ENV_FILE=/nonexistent
export TZ=UTC
# RT1121-R6: hermetic key ring: a test must never load the host key ring (/etc/rivetmsp/keys.json, readable through the www-data group) and encrypt scratch
# secrets under it. Every run gets its own throwaway ring (fresh random keys, in the run's temp dir, removed on exit) that the test process, the
# handler children and the scratch app's php -S all see through RIVETMSP_KEYFILE. Set the variable yourself only to another throwaway file; a path
# under /etc/rivetmsp is refused. If the ring cannot be generated the path stays a non-existent file (the scratch config's own enc key is used).
if [[ -z "${RIVETMSP_KEYFILE:-}" || "$RIVETMSP_KEYFILE" == /nonexistent/* ]]; then   # (run_suite.sh pre-sets a /nonexistent/ sentinel for its plain pass)
    export RIVETMSP_KEYFILE="${tmp_dir:-/nonexistent}/rivetmsp-test-keys.json"
    [[ -n "$tmp_dir" ]] && php -r 'require $argv[1] . "/vendor/autoload.php"; require $argv[1] . "/src/Crypto/KeyAdmin.php"; \RivetMSP\Crypto\KeyAdmin::generate($argv[2], true);' "$root" "$RIVETMSP_KEYFILE" >/dev/null 2>&1
fi
# RT1121-R7: compare CANONICAL paths (readlink -m folds "//", ".." and symlinks), so /etc//rivetmsp/keys.json and a symlink to the ring are refused as well
kf_canon="$(readlink -m -- "$RIVETMSP_KEYFILE" 2>/dev/null || echo "$RIVETMSP_KEYFILE")"
if [[ "$RIVETMSP_KEYFILE" == /etc/rivetmsp/* || "$kf_canon" == /etc/rivetmsp/* || "$kf_canon" == /etc/rivetmsp ]]; then echo "refusing: RIVETMSP_KEYFILE=$RIVETMSP_KEYFILE is the host key ring" >&2; exit 2; fi
# RT1121-R4: identity checks beyond the socket path. A test reaching the database over TCP (RIVETMSP_TEST_DB_HOST) would bypass the private socket
# (the host MariaDB also listens on 127.0.0.1:3306), so only 'localhost' is accepted; and a server that reports the host's own name is refused.
if [[ -n "${RIVETMSP_TEST_DB_HOST:-}" && "${RIVETMSP_TEST_DB_HOST}" != "localhost" && "${RIVETMSP_ALLOW_HOST_DB:-}" != "1" ]]; then
    echo "refusing: RIVETMSP_TEST_DB_HOST=$RIVETMSP_TEST_DB_HOST (tests reach the database through the private socket only)" >&2; exit 2
fi
if [[ "${RIVETMSP_ALLOW_HOST_DB:-}" != "1" ]]; then
    srv_host="$($M -N -e 'SELECT @@hostname' 2>/dev/null | head -1)"
    if [[ -z "$srv_host" ]]; then   # RT1121-R5: an unanswered identity query is not a pass
        echo "refusing: cannot read @@hostname from the test server ($sock), so it cannot be told apart from the host MariaDB" >&2; exit 2
    fi
    if [[ "$srv_host" == "$(hostname 2>/dev/null)" ]]; then
        echo "refusing: the database server reports this machine's hostname ($srv_host): that is the host MariaDB, not a private test server" >&2; exit 2
    fi
fi
cleanup() {
    $M -e "DROP DATABASE IF EXISTS \`$db\`; DROP USER IF EXISTS '$usr'@'localhost';" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:"
    [[ -n "$ini_dir" ]] && rm -rf "$ini_dir"
    [[ -n "$tmp_dir" ]] && rm -rf "$tmp_dir"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
$M -e "CREATE DATABASE \`$db\`; CREATE USER '$usr'@'localhost' IDENTIFIED BY '$pw'; GRANT ALL ON \`$db\`.* TO '$usr'@'localhost';" 2>&1 | grep -v -i "requiretty\|\^~\|sudo:" 
load_log="$(mktemp /dev/shm/rt-load.XXXXXX)"
# SCRATCH_TABLES="history invoices" loads only those CREATE TABLE statements (fast on a busy server); default is the whole schema.
if [[ -n "${SCRATCH_TABLES:-}" ]]; then
    for t in ${SCRATCH_TABLES}; do
        awk -v t="CREATE TABLE \`$t\` (" 'index($0,t)==1{p=1} p{print} p&&/^\) ENGINE/{p=0}' "$root/db.sql"
    done | $M "$db" > "$load_log" 2>&1; load_rc=${PIPESTATUS[1]}
else
    $M "$db" < "$root/db.sql" > "$load_log" 2>&1; load_rc=$?
fi
# RT1121-R6: a schema that did not load (e.g. "ERROR 1005 ... No more room in record file" when the tmpfs is full) is an ENVIRONMENT failure, not a test
# failure: stop with rc 78 and a clear message instead of running the test on a partial schema.
if [[ $load_rc -ne 0 ]] || grep -q '^ERROR' "$load_log"; then
    echo "scratch schema load failed (environment problem, not a test failure):" >&2; grep -v -i "requiretty\|\^~\|sudo:" "$load_log" | head -5 >&2; rm -f "$load_log"; exit 78
fi
rm -f "$load_log"
RIVETMSP_TEST_DB=1 RIVETMSP_TEST_DB_NAME="$db" RIVETMSP_TEST_DB_USER="$usr" RIVETMSP_TEST_DB_PASS="$pw" "$@"
exit $?
