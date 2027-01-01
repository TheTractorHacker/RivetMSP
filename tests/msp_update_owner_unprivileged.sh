#!/usr/bin/env bash
# update.sh / web-update.sh run update_cli.php and composer only as an unprivileged owner, and the product's own Update App sudo rule does
# not count as privilege. Only `sudo` is a PATH shim. Run: bash tests/msp_update_owner_unprivileged.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
mkdir -p "$T/bin" "$T/app/scripts"
# the shim answers `sudo -n -l -U <user>` from $T/rules (one rule per line; empty = no rights) and logs every other use
cat > "$T/bin/sudo" <<S
#!/usr/bin/env bash
if [[ "\$1 \$2 \$3" == "-n -l -U" ]]; then
    if [[ -s "$T/rules" ]]; then echo "Matching Defaults entries for \$4 on host:"; echo "    env_reset"; echo; echo "User \$4 may run the following commands on host:"; sed 's/^/    /' "$T/rules"
    else echo "User \$4 is not allowed to run sudo on host."; fi
    exit 0
fi
echo "\$*" >> "$T/sudo.log"
S
chmod +x "$T/bin/sudo"; export PATH="$T/bin:$PATH"
HELPER='(root) NOPASSWD: /usr/local/lib/rivetmsp-deploy/web-update.sh'
priv() { bash -c 'source "$1/deploy/lib/common.sh"; _rivetmsp_user_privileged nobody' _ "$ROOT" >/dev/null 2>&1; }
rules() { : > "$T/rules"; local r; for r in "$@"; do printf '%s\n' "$r" >> "$T/rules"; done; }

rules;                                   priv && bad "no sudo rights counted as privileged" || ok "no sudo rights: not privileged"
rules "$HELPER";                         priv && bad "the Update App rule alone counted as privileged" || ok "only the Update App rule: not privileged"
rules "$HELPER" '(ALL) NOPASSWD: ALL';   priv && ok "Update App rule plus another rule: privileged" || bad "extra rule not seen"
rules "$HELPER, /usr/bin/tee";           priv && ok "a second command on the same line: privileged" || bad "second command not seen"
rules '(ALL) NOPASSWD: /usr/local/lib/rivetmsp-deploy/web-update.sh'; priv && ok "helper with another run-as: privileged" || bad "run-as not checked"
rules '(root) NOPASSWD: /tmp/web-update.sh'; priv && ok "a script of the same name elsewhere: privileged" || bad "path not checked"

# require_unprivileged_owner: the gate both entry scripts use
gate() { bash -c 'source "$1/deploy/lib/common.sh"; require_unprivileged_owner "$2"; echo PASSED' _ "$ROOT" "$1" 2>&1; }
rules;                       [[ "$(gate root)" != *PASSED* ]] && ok "owner root is refused" || bad "owner root passed"
rules '(ALL) NOPASSWD: ALL'; [[ "$(gate nobody)" != *PASSED* ]] && ok "a sudo-capable owner is refused" || bad "sudo-capable owner passed"
rules "$HELPER";             [[ "$(gate nobody)" == *PASSED* ]] && ok "the web user with only the Update App rule passes" || bad "normal install refused: $(gate nobody)"
rules;                       [[ "$(gate no_such_user_zz)" != *PASSED* ]] && ok "an unknown owner is refused" || bad "unknown owner passed"

# update.sh's determine_owner refuses before it runs anything as the owner
rules '(ALL) NOPASSWD: ALL'; : > "$T/app/scripts/update_cli.php"; rm -f "$T/sudo.log"
r="$(bash -c 'source "$1/deploy/lib/common.sh"; eval "$(sed -n "/^determine_owner() {/,/^}/p" "$1/deploy/update.sh")"; APP_DIR="$2"; determine_owner; echo PASSED' _ "$ROOT" "$T/app" 2>&1)"
[[ "$r" != *PASSED* && ! -s "$T/sudo.log" ]] && ok "update.sh stops at determine_owner for a sudo-capable owner" || bad "update.sh went on: $r"
# web-update.sh: the gate comes before the first command run as the owner
g="$(grep -n '^require_unprivileged_owner' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"; s="$(grep -nE '^[^#]*as_code_owner "\$\{OWNER\}"' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"
[[ -n "$g" && -n "$s" && "$g" -lt "$s" ]] && ok "web-update.sh checks the owner before running anything as it" || bad "web-update.sh order ($g / $s)"
# install-web-update.sh refuses before it installs anything: with such an owner the helper would only break a working in-page update
g="$(grep -n '^require_unprivileged_owner' "$ROOT/deploy/install-web-update.sh" | head -1 | cut -d: -f1)"; s="$(grep -n '^install -d' "$ROOT/deploy/install-web-update.sh" | head -1 | cut -d: -f1)"
[[ -n "$g" && -n "$s" && "$g" -lt "$s" ]] && ok "install-web-update.sh checks the owner before installing" || bad "install-web-update.sh order ($g / $s)"
# the released v26.10.52/.53 rule, exactly as classic sudo prints it (one line, two commands, "=" escaped)
H=/usr/local/lib/rivetmsp-deploy/web-update.sh
rules "(root) NOPASSWD: $H, $H --branch\\=*"; priv && bad "the released Update App rule counted as privileged" || ok "released rule (classic sudo listing): not privileged"
rules "(root) NOPASSWD: $H, $H --branch=*";   priv && bad "released rule, unescaped, counted as privileged" || ok "released rule without the escape: not privileged"
rules "(root) NOPASSWD: $H, $H --branch\\=*, /usr/bin/tee"; priv && ok "released rule plus a third command: privileged" || bad "third command not seen"
rules "(root) NOPASSWD: $H, $H --force";      priv && ok "another argument on the second command: privileged" || bad "other argument not seen"
rules "(root) NOPASSWD: $H, /usr/bin/tee --branch\\=*"; priv && ok "another second command: privileged" || bad "other second command not seen"
# `sudo -l` that fails without listing anything tells us nothing: treat as privileged
printf '#!/usr/bin/env bash\necho "sudo: unable to read the rules"; exit 1\n' > "$T/bin/sudo.broken"; chmod +x "$T/bin/sudo.broken"
cp "$T/bin/sudo" "$T/bin/sudo.ok"; cp "$T/bin/sudo.broken" "$T/bin/sudo"; priv && ok "a failing sudo -l: privileged" || bad "failing sudo -l passed"; cp "$T/bin/sudo.ok" "$T/bin/sudo"

# install-web-update.sh replaces a rule file only when it holds exactly a text we released
printf '#!/usr/bin/env bash\n[[ -e "%s/visudo.fails" ]] && exit 1\nexit 0\n' "$T" > "$T/bin/visudo"; chmod +x "$T/bin/visudo"
mkdir "$T/sd"; R="$T/sd/rivetmsp-web-update"; D=/usr/local/lib/rivetmsp-deploy
released() { printf 'www-data ALL=(root) NOPASSWD: %s/web-update.sh, %s/web-update.sh --branch=*\n' "$D" "$D"; }
current()  { printf 'Defaults!%s/web-update.sh env_reset, !setenv\nwww-data ALL=(root) NOPASSWD: %s/web-update.sh\n' "$D" "$D"; }
swap() { bash -c 'source "$1/deploy/lib/common.sh"; replace_released_web_rule "$2" "$3"' _ "$ROOT" "$R" "$D" >/dev/null 2>&1; }
released > "$R"; swap; cmp -s "$R" <(current) && [[ "$(stat -c %a "$R")" == 440 ]] && ok "the released rule is replaced by the current one (0440)" || bad "released rule not replaced: $(cat "$R")"
rm -f "$R"; { released; echo 'www-data ALL=(ALL) NOPASSWD: ALL'; } > "$R"; cp "$R" "$T/before"; swap; cmp -s "$R" "$T/before" && ok "a rule file with anything else in it is left alone" || bad "edited file changed"
rm -f "$R"; released > "$R"; touch "$T/visudo.fails"; swap; rm "$T/visudo.fails"; cmp -s "$R" <(released) && ok "the old rule stays when visudo rejects the new text" || bad "old rule lost: $(cat "$R")"
[[ "$(ls -A "$T/sd")" == rivetmsp-web-update ]] && ok "no temporary file is left behind" || bad "leftovers: $(ls -A "$T/sd")"
rm -f "$R"; swap && [[ ! -e "$R" ]] && ok "no rule file: nothing to do" || bad "missing file case"
a="$(grep -n '^replace_released_web_rule' "$ROOT/deploy/install-web-update.sh" | head -1 | cut -d: -f1)"; b="$(grep -n '^require_unprivileged_owner' "$ROOT/deploy/install-web-update.sh" | head -1 | cut -d: -f1)"
[[ -n "$a" && -n "$b" && "$a" -lt "$b" ]] && ok "install-web-update.sh replaces the old rule before it checks" || bad "installer order ($a / $b)"
# the installed copy must be readable and traversable by the web user (the Update page looks for the helper), whatever modes the app tree has
mkdir -p "$T/tool/lib"; : > "$T/tool/web-update.sh"; : > "$T/tool/lib/common.sh"; chmod 750 "$T/tool" "$T/tool/lib" "$T/tool/web-update.sh"; chmod 660 "$T/tool/lib/common.sh"
bash -c 'source "$1/deploy/lib/common.sh"; set_tooling_modes "$2"' _ "$ROOT" "$T/tool" 2>/dev/null
m="$(cd "$T/tool" && stat -c '%a' . lib web-update.sh lib/common.sh | tr '\n' ' ')"
[[ "$m" == "755 755 755 644 " ]] && ok "installed tools: readable by all, writable by the owner only" || bad "tool modes: $m"
grep -q '^set_tooling_modes "\${DEST}.new"' "$ROOT/deploy/install-web-update.sh" && ok "install-web-update.sh sets the modes of the copy" || bad "install-web-update.sh does not set the modes"
exit $fail
