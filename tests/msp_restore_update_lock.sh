#!/usr/bin/env bash
# deploy/restore.sh and an update cannot run together: the restore takes the root update lock and holds it, and it does not start while the
# database server says an update is running. main() runs for real; the steps around the locks are stand-ins.
# Needs a PRIVATE MariaDB with root over a socket (RIVETMSP_PRIVATE_SOCKET), never the host's. Run: bash tests/msp_restore_update_lock.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:?set RIVETMSP_PRIVATE_SOCKET to a private MariaDB socket}"
[[ "$(readlink -f "$SOCK")" != /run/mysqld/mysqld.sock && -S "$SOCK" ]] || { echo "refusing: not a private socket"; exit 2; }
q() { mariadb --no-defaults -S "$SOCK" -uroot -N "$@"; }
[[ "$(q -e 'select @@hostname')" != "$(hostname)" ]] || { echo "refusing: that is this machine's MariaDB" >&2; exit 2; }
T="$(mktemp -d)"; db="ric_lk_$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"; holder=""
trap '[[ -z "$holder" ]] || kill "$holder" 2>/dev/null; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir "$T/bin" "$T/run" "$T/app"
printf '#!/bin/sh\ncase "$1" in --defaults-file=*) shift ;; esac\nexec mariadb --no-defaults -S "%s" -uroot "$@"\n' "$SOCK" > "$T/bin/mysql"; chmod 755 "$T/bin/mysql"
export PATH="$T/bin:$PATH"

# restore [arguments of restore.sh]: main() up to the safety backup, the first step that does anything. PROBE=1 asks there for the lock.
restore() {
    bash -c 'ROOT="$1"; T="$2"; DBN="$3"; shift 3
        source "$ROOT/deploy/restore.sh"
        eval "$(declare -f take_update_lock | sed "1s/take_update_lock/real_take_update_lock/")"
        take_update_lock() { real_take_update_lock "$1" "$T/run"; }
        require_root() { :; }; validate_args() { APP_DIR="$T/app"; BACKUP_FILE="$T/none.tar.gz.enc"; }; require_trusted_tooling() { :; }; setup_logging() { :; }
        read_app_config() { DB_NAME="$DBN"; }; copy_trusted_sidecar() { return 2; }; client_file() { DB_CLIENT_FILE="$T/client.cnf"; }
        restore_require_own_database() { :; }; log() { :; }
        run_pre_restore_backup() {
            echo REACHED
            [[ -z "${PROBE:-}" ]] || bash -c '\''source "$1/deploy/lib/common.sh"; take_update_lock "$2" "$3" && echo SECOND-RUN-STARTED'\'' _ "$ROOT" "$T/app" "$T/run" 9>&- 2>&1
            exit 0
        }
        main "$@"' _ "$ROOT" "$T" "$db" "$@" 2>&1
}

out="$(PROBE=1 restore)"
[[ "$out" == *REACHED* && "$out" == *"already running"* && "$out" != *SECOND-RUN-STARTED* ]] && ok "a restore holds the update lock while it runs" || bad "held: $out"

bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2" "$3"; : > "$4"; sleep 30' _ "$ROOT" "$T/app" "$T/run" "$T/taken" & holder=$!
for _ in $(seq 100); do [[ -e "$T/taken" ]] && break; sleep 0.1; done
out="$(restore)"
[[ "$out" == *"already running"* && "$out" != *REACHED* ]] && ok "a restore does not start while an update holds the lock" || bad "root lock: $out"
out="$(restore --ignore-lock)"
[[ "$out" != *REACHED* ]] && ok "--ignore-lock does not pass the root lock" || bad "root lock ignored: $out"
pkill -P "$holder" 2>/dev/null; kill "$holder" 2>/dev/null; wait "$holder" 2>/dev/null; holder=""

# the database lock of Update Database and update_cli.php, under the name they use
name="$(php -d mysqli.default_socket="$SOCK" -r 'require $argv[1] . "/includes/update_lock.php";
    $m = new mysqli("localhost", "root", ""); $m->query("CREATE DATABASE $argv[2]"); $m->select_db($argv[2]); echo rivetUpdateLockName($m); $m->query("DROP DATABASE $argv[2]");' -- "$ROOT" "$db")"
q -e "SELECT GET_LOCK('$name', 0); SELECT SLEEP(30)" > /dev/null 2>&1 & holder=$!
for _ in $(seq 100); do [[ "$(q -e "SELECT IS_FREE_LOCK('$name')")" == 0 ]] && break; sleep 0.1; done
out="$(restore)"
[[ "$out" == *"already running"*"--ignore-lock"* && "$out" != *REACHED* ]] && ok "a restore does not start while the database is being updated" || bad "database lock: $out"
out="$(restore --ignore-lock)"
[[ "$out" == *REACHED* ]] && ok "--ignore-lock passes the database lock, and says so" || bad "ignore: $out"
q -e "SELECT ID FROM information_schema.processlist WHERE INFO LIKE 'SELECT SLEEP(30)%'" | while read -r id; do q -e "KILL $id"; done
wait "$holder" 2>/dev/null; holder=""
out="$(restore)"
[[ "$out" == *REACHED* ]] && ok "with both locks free the restore goes on" || bad "free: $out"
exit $fail
