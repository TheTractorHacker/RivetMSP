#!/usr/bin/env bash
# Usage: tests/lib/run_suite.sh [-j N] [pattern]   (default: all tests/msp_*.php and tests/it_*.php, 4 parallel)
# Runs each PHP test as its own "// Run:" line says (SCRATCH_TABLES + with_scratch_db.sh); a test without one runs plain and, if it
# exits 2 (needs a scratch DB), again through with_scratch_db.sh with the full schema. Uses the private test DB only.
# Prints "rc test" per test and a summary; exit 1 when anything failed. Per-test output of failures is kept in $OUT (default /tmp/suite_out).
set -u
root="$(cd "$(dirname "$0")/../.." && pwd)"; cd "$root"
jobs=4; if [[ "${1:-}" == "-j" ]]; then jobs="$2"; shift 2; fi
pat="${1:-tests/*.php}"
OUT="${OUT:-/tmp/suite_out}"; mkdir -p "$OUT"; export OUT
run_one() {
    t="$1"; n="$(basename "$t")"
    line="$(grep -m1 -E '^// Run: ' "$t" | sed -E 's#^// Run: ##; s#[[:space:]]{2,}\(.*$##')"
    if [[ -n "$line" ]]; then out="$(timeout 1800 bash -c "$line" 2>&1)"; rc=$?
    else
        out="$(timeout 1800 php "$t" 2>&1)"; rc=$?
        if [[ $rc -eq 2 ]]; then out="$(timeout 1800 bash tests/lib/with_scratch_db.sh php "$t" 2>&1)"; rc=$?; fi
    fi
    [[ $rc -ne 0 ]] && printf '%s\n' "$out" | tail -40 > "$OUT/$n.log"
    echo "$rc $n"
}
export -f run_one
ls $pat | grep -E 'tests/(msp|it)_.*\.php$' | xargs -P "$jobs" -I{} bash -c 'run_one {}' | sort -k2 | tee "$OUT/summary.txt"
fail=$(grep -vc '^0 ' "$OUT/summary.txt"); total=$(wc -l < "$OUT/summary.txt")
echo "SUITE: $total tests, $fail failed"; [[ $fail -eq 0 ]]
