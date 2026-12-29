#!/usr/bin/env bash
# docker/entrypoint.sh install_composer_deps: composer from the checkout runs as the web user without plugins or scripts, never as root,
# and a vendor link is left alone. Stand-ins, no Docker. Run: bash tests/msp_sec_docker_entrypoint.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "${T:?}"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
APP_DIR="$T/app"; mkdir -p "$APP_DIR"; echo '{}' >"$APP_DIR/composer.json"
log="$T/log"; : >"$log"
runuser() { [[ "$1 $2 $3" == "-u www-data --" ]] || { echo "BADUSER $*" >>"$log"; return 1; }; shift 3; echo "as-web $*" >>"$log"; }
composer() { echo "AS-ROOT composer $*" >>"$log"; }
chown() { echo "chown $*" >>"$log"; }
eval "$(sed -n '/^install_composer_deps() {/,/^}/p' "$ROOT/docker/entrypoint.sh")"
install_composer_deps >/dev/null 2>&1
grep -q '^as-web env COMPOSER_HOME=.* composer install .*--no-plugins --no-scripts' "$log" && ok "installs as the web user, no plugins, no scripts" || bad "$(cat "$log")"
grep -q '^AS-ROOT\|^BADUSER' "$log" && bad "something ran as root: $(cat "$log")" || ok "nothing ran as root"
: >"$log"; mkdir -p "$APP_DIR/vendor"; install_composer_deps >/dev/null 2>&1; [[ -s "$log" ]] && bad "ran with vendor present" || ok "vendor present: nothing done"
: >"$log"; rm -rf "${APP_DIR:?}/vendor"; ln -s "$T/elsewhere" "$APP_DIR/vendor"
install_composer_deps >/dev/null 2>&1; [[ -s "$log" || -e "$T/elsewhere" ]] && bad "followed a vendor link: $(cat "$log")" || ok "a vendor link is left alone"
exit $fail
