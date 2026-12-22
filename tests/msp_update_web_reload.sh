#!/usr/bin/env bash
# An update started from the web page must not cut its own request: the PHP-FPM reload is scheduled in a separate unit, one update runs at a
# time, and the page copes with a lost answer. Only systemctl / systemd-run are PATH shims. Run: bash tests/msp_update_web_reload.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir -p "$T/bin"
printf '#!/usr/bin/env bash\necho "systemctl $*" >> "%s/log"\n' "$T" > "$T/bin/systemctl"
printf '#!/usr/bin/env bash\necho "systemd-run $*" >> "%s/log"\n[[ -e "%s/run.fails" ]] && exit 1\nexit 0\n' "$T" "$T" > "$T/bin/systemd-run"
chmod +x "$T/bin/"*; export PATH="$T/bin:$PATH"
reload() { rm -f "$T/log"; bash -c 'source "$1/deploy/lib/common.sh"; eval "$(sed -n "/^reload_php_fpm() {/,/^}/p" "$1/deploy/update.sh")"; php_fpm_unit() { echo php8.5-fpm; }; DEFERRED_RELOAD="$2"; reload_php_fpm' _ "$ROOT" "$1" >/dev/null 2>&1; }

reload 1; grep -qE '^systemd-run .*--on-active=[0-9]+s .*systemctl reload php8\.5-fpm$' "$T/log" && ! grep -q '^systemctl reload' "$T/log" && ok "from the web page: the reload is scheduled, not run now" || bad "deferred: $(cat "$T/log" 2>/dev/null)"
touch "$T/run.fails"; reload 1; rm "$T/run.fails"; grep -q '^systemctl reload php8.5-fpm$' "$T/log" && ok "when scheduling fails the reload runs now" || bad "fallback: $(cat "$T/log")"
reload 0; grep -q '^systemctl reload php8.5-fpm$' "$T/log" && ! grep -q '^systemd-run' "$T/log" && ok "by hand: the reload runs now, as before" || bad "by hand: $(cat "$T/log")"

bash -c 'source "$1/deploy/lib/common.sh"; eval "$(sed -n -e "/^DEFERRED_RELOAD=/p" -e "/^parse_args() {/,/^}/p" "$1/deploy/update.sh")"; parse_args --deferred-reload; [[ $DEFERRED_RELOAD == 1 ]]' _ "$ROOT" >/dev/null 2>&1 && ok "update.sh takes --deferred-reload" || bad "option not parsed"
grep -q -- '--deferred-reload' "$ROOT/deploy/web-update.sh" && ok "web-update.sh asks for it" || bad "web-update.sh does not pass it"

# one update at a time
( bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2" && sleep 3' _ "$ROOT" "$T/lock" ) & sleep 1
r="$(bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2"; echo PASSED' _ "$ROOT" "$T/lock" 2>&1)"; [[ "$r" != *PASSED* && "$r" == *"already running"* ]] && ok "a second update is refused while one runs" || bad "second run: $r"
wait; r="$(bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2"; echo PASSED' _ "$ROOT" "$T/lock" 2>&1)"; [[ "$r" == *PASSED* ]] && ok "and allowed once it has finished" || bad "after: $r"
l="$(grep -n '^take_update_lock' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"; g="$(grep -n '^g() ' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"
[[ -n "$l" && -n "$g" && "$l" -lt "$g" ]] && ok "web-update.sh locks before it touches the checkout" || bad "lock order ($l / $g)"

if command -v node >/dev/null 2>&1; then node "$ROOT/tests/lib/admin_update_lost_answer.js" "$ROOT/js/admin_update.js" || fail=1; else echo "skip page script checks (no node)"; fi
exit $fail
