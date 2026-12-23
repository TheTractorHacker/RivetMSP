#!/usr/bin/env bash
# The update lock must not travel to another account: whatever such a process leaves running must not hold up the next root run.
# Run: bash tests/msp_update_lock_handle.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'pkill -F "$T/child" 2>/dev/null; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir "$T/bin" "$T/run" "$T/app"
# runuser / sudo shims that keep every descriptor open, then run the command
printf '#!/usr/bin/env bash\n[[ "$1" == -u ]] || exit 9\nshift 2; [[ "$1" == -- ]] && shift\nexec "$@"\n' > "$T/bin/runuser"; cp "$T/bin/runuser" "$T/bin/sudo"; chmod +x "$T/bin/"*
# the command leaves a detached child behind
printf '#!/usr/bin/env bash\nsetsid sleep 20 >/dev/null 2>&1 &\necho $! > "%s/child"\n' "$T" > "$T/leave.sh"; chmod +x "$T/leave.sh"
export PATH="$T/bin:$PATH"
take() { bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2" "$3" && echo PASSED' _ "$ROOT" "$T/app" "$T/run" 2>&1; }
through() { bash -c 'source "$1/deploy/lib/common.sh"; take_update_lock "$2" "$3"; '"$1" _ "$ROOT" "$T/app" "$T/run" "$T/leave.sh" "$(id -un)" >/dev/null 2>&1; }
for how in 'as_web_user "$5" "$4"' 'as_code_owner "$5" "$4"' 'as_code_owner "$5" RIVETMSP_UPDATE_RUN=1 "$4"'; do
    rm -f "$T/child"; through "$how"
    if [[ -s "$T/child" ]] && kill -0 "$(cat "$T/child")" 2>/dev/null; then r="$(take)"; [[ "$r" == *PASSED* ]] && ok "a child left behind does not keep the lock ($how)" || bad "$how: $r"; kill "$(cat "$T/child")"; else bad "$how: the command did not run"; fi
done
# no switch to another account goes around the two functions (or closes the descriptor itself)
# sudo with any options before -u / --user (sudo -n -u, sudo --preserve-env=X -u, sudo -E -H --user=x)
switch='(^|[;&|(=]|\$\()[[:space:]]*((if|!|then|else|do|exec|env|nice|timeout [0-9]+)[[:space:]]+)*(runuser|sudo([[:space:]]+-[^[:space:]]+)*[[:space:]]+(-[a-zA-Z]*u|--user)|su -|su -s|setpriv)([[:space:]=]|$)|[[:space:]](&&|\|\|)[[:space:]]+(sudo([[:space:]]+-[^[:space:]]+)*[[:space:]]+(-u|--user)|runuser)[[:space:]=]'
for line in 'sudo -u x id' 'sudo -n -u x id' '  sudo --preserve-env=A,B -u x id' 'sudo -E -H --user=x id' 'sudo -nu x id' 'if ! sudo -n -u x id; then' 'x="$(sudo -n -u x id)"' 'g=(sudo -u x git)' 'true && sudo -n -u x id' 'runuser -u x -- id'; do
    grep -qE "$switch" <<< "$line" || bad "the search misses: $line"
done
for line in 'sudo -n true' 'sudo -n -l -U x' 'as_code_owner x git pull'; do grep -qE "$switch" <<< "$line" && bad "the search takes this for a switch: $line"; done
left="$(grep -nE "$switch" "$ROOT"/deploy/*.sh "$ROOT"/deploy/lib/*.sh | grep -vE '^[^:]*:[0-9]+:[[:space:]]*#' | grep -vE '9>&-' | grep -vE ':[[:space:]]*(die|info|warn|announce) |\|\| die "|\(run: ')"
[[ -z "$left" ]] && ok "every switch to another account closes the lock descriptor" || bad "goes around: $left"
exit $fail
