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
# RT1121-R7: fail closed: the output directory must be created by, owned by and writable for THIS user (a directory another user created and marked is not adopted, a read-only one
# is not used: with no summary file the counts used to come out empty and the suite reported green). Otherwise a private mktemp directory is used.
if ! { mkdir -p "$OUT" 2>/dev/null && [[ -O "$OUT" && -w "$OUT" ]] && : > "$OUT/.rivet-suite-out" 2>/dev/null; }; then
    OUT="$(mktemp -d /dev/shm/rivet-suite-out.XXXXXX 2>/dev/null || mktemp -d)" || { echo "no writable output directory; refusing to run" >&2; exit 2; }
    : > "$OUT/.rivet-suite-out" || { echo "no writable output directory; refusing to run" >&2; exit 2; }
fi
rm -f "$OUT"/*.log "$OUT"/summary.txt; export OUT
# RT1121-R3: every PHP the runner starts, including the plain pass of a test without a "Run:" line, reaches only the private test server:
# a runner-level ini points mysqli at it, and with no private socket nothing is run (no fall-back to the host MariaDB).
sock="${RIVETMSP_PRIVATE_SOCKET:-/dev/shm/rt-sock-$(id -u)/mysqld.sock}"
if [[ ! -S "$sock" || "$(readlink -f "$sock")" == "/run/mysqld/mysqld.sock" ]]; then echo "no private test database socket ($sock); refusing to run" >&2; exit 2; fi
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
suite_ini="$(mktemp -d /dev/shm/rt-suite-ini.XXXXXX)"; trap 'rm -rf "$suite_ini"' EXIT
printf 'mysqli.default_socket=%s\npdo_mysql.default_socket=%s\n' "$sock" "$sock" > "$suite_ini/zz-rt.ini"
export RIVETMSP_PRIVATE_SOCKET="$sock" PHP_INI_SCAN_DIR=":$suite_ini"
# RT1121-R4: hermetic Redis: a test must never read or write the host Redis (default 127.0.0.1:6380). A closed port makes every guard fail open, as in production
# without Redis; scratch_app.php starts its own Redis and removes these overrides for its php -S child.
export RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT=1 RIVETMSP_REDIS_ENV_FILE=/nonexistent
# RT1121-R6: hermetic key ring (see with_scratch_db.sh)
export RIVETMSP_KEYFILE="${RIVETMSP_KEYFILE:-/nonexistent/rivetmsp-test-keys.json}"
# RT1121-R7: compare CANONICAL paths (readlink -m folds "//", ".." and symlinks), so /etc//rivetmsp/keys.json and a symlink to the ring are refused as well
kf_canon="$(readlink -m -- "$RIVETMSP_KEYFILE" 2>/dev/null || echo "$RIVETMSP_KEYFILE")"
if [[ "$RIVETMSP_KEYFILE" == /etc/rivetmsp/* || "$kf_canon" == /etc/rivetmsp/* || "$kf_canon" == /etc/rivetmsp ]]; then echo "refusing: RIVETMSP_KEYFILE=$RIVETMSP_KEYFILE is the host key ring" >&2; exit 2; fi
# RT1121-R6: the plain pass also verifies the server is not the host MariaDB (same @@hostname check as with_scratch_db.sh)
srv_host="$(mariadb --no-defaults -S "$sock" -uroot -N -e 'SELECT @@hostname' 2>/dev/null | head -1)"
if [[ -z "$srv_host" || "$srv_host" == "$(hostname 2>/dev/null)" ]]; then echo "refusing: the server at $sock is unreachable or is the host MariaDB (hostname '$srv_host')" >&2; exit 2; fi
run_one() {
    t="$1"; n="$(basename "$t")"
    # the command is on the "// Run: ..." line, or on the next comment line when "Run:" ends one ("// ... Run:" then "//   SCRATCH_TABLES=... php ...")
    line="$(awk '/^\/\/ Run: /{sub(/^\/\/ Run: /,""); print; exit} /^\/\/.*Run:[[:space:]]*$/{getline; sub(/^\/\/[[:space:]]*/,""); print; exit}' "$t" | sed -E 's#[[:space:]]+\(.*$##')"
    if [[ -n "$line" ]]; then out="$(timeout 1800 bash -c "$line" 2>&1)"; rc=$?
    elif [[ "$t" == *.sh ]]; then out="$(timeout 1800 bash "$t" 2>&1)"; rc=$?
    elif [[ "$t" == *.js ]]; then out="$(timeout 1800 node "$t" 2>&1)"; rc=$?
    else
        out="$(timeout 1800 php "$t" 2>&1)"; rc=$?
        if [[ $rc -eq 2 ]]; then out="$(timeout 1800 bash tests/lib/with_scratch_db.sh php "$t" 2>&1)"; rc=$?; fi
    fi
    [[ $rc -ne 0 ]] && printf '%s\n' "$out" | tail -40 > "$OUT/$n.log"
    echo "$rc $n"
}
export -f run_one
# RT1121-R7: counts come from the pipeline's own output (a summary file that could not be written no longer reads as "0 failures"); rc 78 (environment: schema did not load) is
# counted apart from real failures; a run that executed no test is not green.
# RIVET_SUITE_LIST=<file> (CI): run exactly the tests listed in it, one path per line, "#" comments allowed, instead of the pattern.
if [[ -n "${RIVET_SUITE_LIST:-}" ]]; then list="$(sed -e 's/#.*//' -e 's/[[:space:]]*$//' "$RIVET_SUITE_LIST" | grep -v '^$')"
else list="$(ls $pat 2>/dev/null | grep -E 'tests/(msp|it|security)_.*\.php$')"; fi
if [[ -z "$list" ]]; then echo "SUITE: 0 tests matched '$pat'; nothing was run"; exit 1; fi
results="$(printf '%s\n' "$list" | xargs -P "$jobs" -I{} bash -c 'run_one {}' | sort -k2 | tee "$OUT/summary.txt" 2>/dev/null)"
printf '%s\n' "$results"
# what each failed test said (CI keeps nothing else: a failure that does not repeat would leave no trace)
while read -r rc n; do
    [[ "$rc" =~ ^[0-9]+$ && "$rc" != 0 && -f "$OUT/$n.log" ]] || continue
    printf '\n----- %s (rc %s), last lines -----\n' "$n" "$rc"; cat "$OUT/$n.log"
done <<< "$results"
# RT1121-R4: rc 77 = the test skipped itself (e.g. git history missing): reported separately and NOT green unless ALLOW_SKIP=1 is set
total=$(printf '%s\n' "$results" | grep -c '^[0-9][0-9]* ')
skip=$(printf '%s\n' "$results" | grep -c '^77 ')
envfail=$(printf '%s\n' "$results" | grep -c '^78 ')
fail=$(printf '%s\n' "$results" | grep -c -v -E '^(0|77|78) |^$')
echo "SUITE: $total tests, $fail failed, $envfail environment failures (rc 78: re-run), $skip skipped"
[[ "$total" -gt 0 && "$fail" -eq 0 && "$envfail" -eq 0 && ( "$skip" -eq 0 || "${ALLOW_SKIP:-}" == "1" ) ]]
