#!/usr/bin/env bash
# No instruction may start something from the app folder as root: that folder belongs to the web server account. Allowed forms: the
# root-owned copy (/usr/local/lib/rivetmsp-deploy), a fresh download by root ("$d"), and install.sh from a clone.
set -uo pipefail
cd "$(dirname "$0")/.." || exit 1
fail=0
# sudo [env] [bash|php] <a path into deploy/ or scripts/ that is relative, the app folder, or a variable or placeholder for it>
bad='sudo[[:space:]]+(-[A-Za-z]+[[:space:]]+)*((bash|sh|php[0-9.]*)[[:space:]]+)?(\./)?((deploy|scripts)/|/var/www/[^[:space:]]*/(deploy|scripts)/|/path/to/[^[:space:]]*/(deploy|scripts)/|<[^>]*>/(deploy|scripts)/|\$?\{?(APP|APP_DIR|app|appRoot)\}?/(deploy|scripts)/|<\?(php|=)[^>]*>/(deploy|scripts)/|'"'"' *\.[^/]*/(deploy|scripts)/)'
hits="$(git grep -nE "${bad}" -- admin agent includes src deploy docs README.md ':!docs/superpowers' ':!vendor' | grep -vE 'sudo (bash )?(\./)?deploy/install\.sh' | grep -vE 'sudo[[:space:]]+-u' | grep -v 'scripts/keys_cli\.php')"   # keys_cli writes the root-owned key file; it gets its own server tool later (as in RivetIT)
if [[ -z "${hits}" ]]; then echo "PASS  nothing tells anyone to run the app folder's files as root"; else echo "FAIL  run as root from the app folder:"; echo "${hits}"; fail=1; fi
# every script checks where it runs from, with the same text, before it sources anything
ref="$(sed -n '/^# root-location-check/,/^fi$/p' deploy/backup.sh)"
for f in deploy/*.sh; do
    g="$(grep -n '^# root-location-check' "$f" | head -n1 | cut -d: -f1)"; s="$(grep -nE '^[[:space:]]*(source|\.) ' "$f" | head -n1 | cut -d: -f1)"
    if [[ -n "$g" && ( -z "$s" || "$g" -lt "$s" ) && "$(sed -n '/^# root-location-check/,/^fi$/p' "$f")" == "$ref" ]]; then :; else echo "FAIL  $f: no identical folder check before it sources anything"; fail=1; fi
done
[[ $fail -ne 0 ]] || echo "PASS  every script checks its folder first"
# the check itself: it refuses a script in a folder that another account can change, before anything from that folder runs
if [[ $(id -u) -ne 0 ]]; then
    T="$(mktemp -d)"; trap 'rm -rf "${T:?}"' EXIT
    { echo '#!/usr/bin/env bash'; echo "${ref}" | sed 's/"$(id -u)" -eq 0/0 -eq 0/'; echo 'echo PASSED_CHECK'; } > "$T/s.sh"
    chmod 700 "$T" "$T/s.sh"; out="$(SUDO_UID=$(id -u) bash "$T/s.sh" 2>&1)"; rc=$?
    if [[ $rc -eq 0 && "$out" == *PASSED_CHECK* ]]; then echo "PASS  a private folder of the calling account is accepted"; else echo "FAIL  private folder: rc=$rc $out"; fail=1; fi
    for what in "$T/s.sh" "$T"; do
        chmod o+w "$what"; out="$(SUDO_UID=$(id -u) bash "$T/s.sh" 2>&1)"; rc=$?; chmod o-w "$what"
        if [[ $rc -ne 0 && "$out" == *"Refusing to run as root"* && "$out" != *PASSED_CHECK* ]]; then echo "PASS  refused: writable by others (${what##*/})"; else echo "FAIL  writable ${what}: rc=$rc $out"; fail=1; fi
    done
    out="$(SUDO_UID=1 bash "$T/s.sh" 2>&1)"; rc=$?
    if [[ $rc -ne 0 && "$out" != *PASSED_CHECK* ]]; then echo "PASS  refused: owned by another account"; else echo "FAIL  other owner: rc=$rc $out"; fail=1; fi
fi
# the web-user refusals explain themselves under set -u (a variable meant for the reader is not expanded)
E="$(mktemp -d)"; mkdir "$E/etc"
for who in "" root; do
    [[ -z "$who" ]] || { printf 'WEB_USER=%s\n' "$(id -un)" > "$E/etc/web-user.conf"; chmod 644 "$E/etc/web-user.conf"; }
    out="$(RIVETMSP_TRUST_TEST_NONROOT=1 RIVETMSP_TRUST_UID=$(id -u) RIVETMSP_ETC_DIR="$E/etc" bash -c 'set -uo pipefail; source deploy/lib/common.sh; _rivetmsp_user_privileged() { return 0; }; rivetmsp_web_user /x' 2>&1)"
    if [[ "$out" == *"unbound variable"* || "$out" != *"install-trusted-tooling.sh"* && -z "$who" || "$out" != *"Running application code as it would still be root"* && "$out" != *"running application code as it would still be root"* && -n "$who" ]]; then echo "FAIL  refusal text (${who:-no record}): $out"; fail=1; else echo "PASS  refusal text (${who:-no record})"; fi
done
rm -rf "${E:?}"
# the check also covers every library the scripts source
if [[ "$ref" == *'/lib/"*.sh'* ]]; then echo "PASS  every file in lib/ is checked"; else echo "FAIL  only some of lib/ is checked"; fail=1; fi
exit $fail
