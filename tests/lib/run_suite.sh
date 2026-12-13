#!/usr/bin/env bash
# Usage: tests/lib/run_suite.sh [-j N] [pattern]   (default: all tests/msp_*.php, tests/it_*.php and tests/security_*.php, 4 parallel)
# Runs each PHP test as its own "// Run:" line says (SCRATCH_TABLES + with_scratch_db.sh); a test without one runs plain and, if it
# exits 2 (needs a scratch DB), again through with_scratch_db.sh with the full schema. Uses the private test DB only.
# Prints "rc test" per test and a summary; exit 1 when anything failed or skipped (rc 77; ALLOW_SKIP=1 tolerates skips; rc 78 = the scratch schema did not load, an environment failure). Per-test output of failures is kept in $OUT (default /dev/shm/suite_out_<uid>, override with RIVET_SUITE_OUT).
set -u
root="$(cd "$(dirname "$0")/../.." && pwd)"; cd "$root"
jobs=4; if [[ "${1:-}" == "-j" ]]; then jobs="$2"; shift 2; fi
pat="${1:-tests/*.php}"
# RT1121-R5: the default output dir is on the RAM disk (the root disk can be full) and is emptied of old logs at the start of every run
# RT1121-R6: a caller-supplied directory is only emptied when this runner made/marked it (a ".rivet-suite-out" marker); otherwise only a fresh
# subdirectory is used, so OUT=/var/log/x or OUT=$HOME never loses unrelated *.log files. The variable is RIVET_SUITE_OUT (OUT is a common name).
OUT="${RIVET_SUITE_OUT:-/dev/shm/suite_out_$(id -u)}"
if [[ -d "$OUT" && ! -e "$OUT/.rivet-suite-out" ]]; then OUT="$OUT/rivet-suite-out"; fi
mkdir -p "$OUT"; : > "$OUT/.rivet-suite-out"; rm -f "$OUT"/*.log "$OUT"/summary.txt; export OUT
# RT1121-R3: every PHP the runner starts, including the plain pass of a test without a "Run:" line, reaches only the private test server:
# a runner-level ini points mysqli at it, and with no private socket nothing is run (no fall-back to the host MariaDB).
sock="${RIVETMSP_PRIVATE_SOCKET:-/dev/shm/rt-sock/mysqld.sock}"
if [[ ! -S "$sock" || "$(readlink -f "$sock")" == "/run/mysqld/mysqld.sock" ]]; then echo "no private test database socket ($sock); refusing to run" >&2; exit 2; fi
# RT1121-R6: the default socket lives in a shared, world-writable directory: a socket owned by ANOTHER login user (uid >= 1000, not this one) is refused;
# root and system/container uids (< 1000, e.g. the docker mariadb) are accepted. Override: RIVETMSP_ALLOW_FOREIGN_SOCKET=1.
if [[ -S "$sock" && "${RIVETMSP_ALLOW_FOREIGN_SOCKET:-}" != "1" ]]; then
    sock_uid="$(stat -c %u "$sock" 2>/dev/null || echo 0)"
    if [[ "$sock_uid" -ge 1000 && "$sock_uid" != "$(id -u)" ]]; then
        echo "refusing: $sock is owned by uid $sock_uid, another user (set RIVETMSP_ALLOW_FOREIGN_SOCKET=1 to allow)" >&2; exit 2
    fi
fi
suite_ini="$(mktemp -d /dev/shm/rt-suite-ini.XXXXXX)"; trap 'rm -rf "$suite_ini"' EXIT
printf 'mysqli.default_socket=%s\npdo_mysql.default_socket=%s\n' "$sock" "$sock" > "$suite_ini/zz-rt.ini"
export RIVETMSP_PRIVATE_SOCKET="$sock" PHP_INI_SCAN_DIR=":$suite_ini"
# RT1121-R4: hermetic Redis: a test must never read or write the host Redis (default 127.0.0.1:6380). A closed port makes every guard fail open, as in production
# without Redis; scratch_app.php starts its own Redis and removes these overrides for its php -S child.
export RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=1 RIVETMSP_REDIS_ENV_FILE=/nonexistent
# RT1121-R6: hermetic key ring (see with_scratch_db.sh)
export RIVETMSP_KEYFILE="${RIVETMSP_KEYFILE:-/nonexistent/rivetmsp-test-keys.json}"
if [[ "$RIVETMSP_KEYFILE" == /etc/rivetmsp/* ]]; then echo "refusing: RIVETMSP_KEYFILE=$RIVETMSP_KEYFILE is the host key ring" >&2; exit 2; fi
# RT1121-R6: the plain pass also verifies the server is not the host MariaDB (same @@hostname check as with_scratch_db.sh)
srv_host="$(mariadb --no-defaults -S "$sock" -uroot -N -e 'SELECT @@hostname' 2>/dev/null | head -1)"
if [[ -z "$srv_host" || "$srv_host" == "$(hostname 2>/dev/null)" ]]; then echo "refusing: the server at $sock is unreachable or is the host MariaDB (hostname '$srv_host')" >&2; exit 2; fi
run_one() {
    t="$1"; n="$(basename "$t")"
    # the command is on the "// Run: ..." line, or on the next comment line when "Run:" ends one ("// ... Run:" then "//   SCRATCH_TABLES=... php ...")
    line="$(awk '/^\/\/ Run: /{sub(/^\/\/ Run: /,""); print; exit} /^\/\/.*Run:[[:space:]]*$/{getline; sub(/^\/\/[[:space:]]*/,""); print; exit}' "$t" | sed -E 's#[[:space:]]{2,}\(.*$##')"
    if [[ -n "$line" ]]; then out="$(timeout 1800 bash -c "$line" 2>&1)"; rc=$?
    else
        out="$(timeout 1800 php "$t" 2>&1)"; rc=$?
        if [[ $rc -eq 2 ]]; then out="$(timeout 1800 bash tests/lib/with_scratch_db.sh php "$t" 2>&1)"; rc=$?; fi
    fi
    [[ $rc -ne 0 ]] && printf '%s\n' "$out" | tail -40 > "$OUT/$n.log"
    echo "$rc $n"
}
export -f run_one
ls $pat | grep -E 'tests/(msp|it|security)_.*\.php$' | xargs -P "$jobs" -I{} bash -c 'run_one {}' | sort -k2 | tee "$OUT/summary.txt"
# RT1121-R4: rc 77 = the test skipped itself (e.g. git history missing): reported separately and NOT green unless ALLOW_SKIP=1 is set
skip=$(grep -c '^77 ' "$OUT/summary.txt"); fail=$(grep -vc '^\(0\|77\) ' "$OUT/summary.txt"); total=$(wc -l < "$OUT/summary.txt")
echo "SUITE: $total tests, $fail failed, $skip skipped"; [[ $fail -eq 0 && ( $skip -eq 0 || "${ALLOW_SKIP:-}" == "1" ) ]]
