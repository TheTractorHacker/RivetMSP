#!/usr/bin/env bash
# Re-review RR2 (MSP-DS-34): the GIT_CONFIG safe env only turns off hooks and fsmonitor; a repository the web user can write also runs code
# as OWNER through core.sshCommand, remote.*.uploadpack and filter smudge. The fix refuses to run git as OWNER unless the whole .git (and
# APP_DIR) is owned by OWNER/root and not group/other-writable. Real require_git_tree_trusted; git itself is the real git.
# Run: bash tests/msp_ds_review_RR2_git_tree_trusted.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'chmod -R u+rwx "$T" 2>/dev/null; rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t GIT_CONFIG_GLOBAL=/dev/null GIT_CONFIG_SYSTEM=/dev/null
ME="$(id -un)"
# the group database is a shim: $T/members = members of the owner's group, $T/other = another account with it as primary group
mkdir "$T/bin"; echo www-data > "$T/members"; : > "$T/other"; : > "$T/acl"; : > "$T/dupgroup"
printf '#!/usr/bin/env bash\n[[ -e "%s/acl.fails" ]] && exit 1\ncat "%s/acl"\n' "$T" "$T" > "$T/bin/getfacl"; chmod +x "$T/bin/getfacl"
cat > "$T/bin/getent" <<S
#!/usr/bin/env bash
case "\$1" in
    group)  echo "grp:x:$(id -g):\$(cat "$T/members")"; if [[ -z "\$2" ]]; then cat "$T/dupgroup"; fi ;;
    passwd) echo "$ME:x:$(id -u):$(id -g)::/home/x:/bin/sh"; cat "$T/other" ;;
esac
S
chmod +x "$T/bin/getent"
printf '#!/usr/bin/env bash\n"%s" "$@" || exit\n[[ -e "%s/plus" ]] && echo "-rw-rw-r--+ 1 x x 0 f"\nexit 0\n' "$(command -v ls)" "$T" > "$T/bin/ls"; chmod +x "$T/bin/ls"
export PATH="$T/bin:$PATH"
eval "$(sed -n '/^RIVETMSP_GIT_SAFE_ENV=(/p' "$ROOT/deploy/lib/common.sh")"
chk() { bash -c 'source "$1/deploy/lib/common.sh"; require_git_tree_trusted "$2" "$3"; echo "RC=$?"' _ "$ROOT" "$@" 2>&1; }
mk() { # mk NAME : upstream + clone with 2 commits, ssh "fork" remote, exploit scripts ready; tree is clean (0755/0644, owned by me)
    git init -q "$T/$1-up"; ( cd "$T/$1-up" && echo 1 > f && git add f && git commit -qm one )
    git clone -q "$T/$1-up" "$T/$1"; ( cd "$T/$1-up" && echo 2 > f && git commit -qam two )
    git -C "$T/$1" remote add fork ssh://nohost.invalid/repo
    printf '#!/bin/sh\ntouch "%s/pwn-%s-ssh"\nexit 1\n' "$T" "$1" > "$T/$1-ssh.sh"; chmod +x "$T/$1-ssh.sh"
    chmod -R go-w "$T/$1"
}
fetch_safe() { ( cd "$T/$1" && env "${RIVETMSP_GIT_SAFE_ENV[@]}" timeout 20 git fetch fork >/dev/null 2>&1 ); }

# control: the planted keys really run under the OLD safe env (so this test can fail)
mk ctl; git -C "$T/ctl" config core.sshCommand "$T/ctl-ssh.sh"; fetch_safe ctl
[[ -e "$T/pwn-ctl-ssh" ]] && ok "control: core.sshCommand fires although the safe env is set (the gap RR2 reports)" || bad "control did not fire; the scenario proves nothing"
git init -q "$T/ctl2-up"; ( cd "$T/ctl2-up" && echo 1 > f && git add f && git commit -qm one ); git clone -q "$T/ctl2-up" "$T/ctl2"
git -C "$T/ctl2" config remote.origin.uploadpack "sh -c 'touch $T/pwn-up; exec git-upload-pack \"\$@\"' --"
( cd "$T/ctl2" && env "${RIVETMSP_GIT_SAFE_ENV[@]}" git fetch origin >/dev/null 2>&1 )
[[ -e "$T/pwn-up" ]] && ok "control: remote.origin.uploadpack fires under the safe env" || bad "uploadpack control did not fire"

# the fix: a clean tree passes
mk good; r="$(chk "$T/good" "$ME")"
[[ "$r" == "RC=0" ]] && ok "a normally owned, not group/other-writable repository passes" || bad "clean tree refused: $r"
# the same tree is refused once the web user could have written any part of it, and git is then never started
refused() { # NAME DESC : expects refusal naming the path, then runs the update gate (check && git) and asserts no marker
    local r; r="$(chk "$T/$1" "${3:-$ME}")"
    if [[ "$r" == *"Refusing to run git/composer"* && "$r" != *RC=0* ]]; then ok "refused: $2"; else bad "$2 NOT refused: $r"; fi
    rm -f "$T/pwn-$1-ssh"
    ( bash -c 'source "$1/deploy/lib/common.sh"; require_git_tree_trusted "$2" "$3" && cd "$2" && env "${RIVETMSP_GIT_SAFE_ENV[@]}" timeout 20 git fetch fork' _ "$ROOT" "$T/$1" "${3:-$ME}" >/dev/null 2>&1 )
    [[ ! -e "$T/pwn-$1-ssh" ]] && ok "  ... and the gated git fetch ran no planted command ($2)" || bad "planted core.sshCommand ran despite the gate ($2)"
}
mk a; git -C "$T/a" config core.sshCommand "$T/a-ssh.sh"; chmod 666 "$T/a/.git/config"; refused a ".git/config world-writable carrying core.sshCommand"
mk b; git -C "$T/b" config core.sshCommand "$T/b-ssh.sh"; chmod 775 "$T/b/.git/hooks"; refused b ".git/hooks group-writable"
mk c; git -C "$T/c" config core.sshCommand "$T/c-ssh.sh"; mkdir -p "$T/c/.git/info"; echo '* filter=x' > "$T/c/.git/info/attributes"; chmod 666 "$T/c/.git/info/attributes"; refused c ".git/info/attributes world-writable (filter smudge route)"
mk d; git -C "$T/d" config core.sshCommand "$T/d-ssh.sh"; refused d ".git/config owned by another account" nobody
mk e; git -C "$T/e" config core.sshCommand "$T/e-ssh.sh"; chmod 770 "$T/e"; refused e "APP_DIR itself group-writable (the web user could swap .git)"
mk f; git -C "$T/f" config core.sshCommand "$T/f-ssh.sh"; mv "$T/f/.git" "$T/f-realgit"; ln -s "$T/f-realgit" "$T/f/.git"; refused f ".git is a symlink"
mk g; mv "$T/g/.git" "$T/g-realgit"; echo "gitdir: $T/g-realgit" > "$T/g/.git"; refused g ".git is a gitdir: file redirecting elsewhere"
mk h; chmod 664 "$T/h/.git/refs/heads/$(git -C "$T/h" symbolic-ref --short HEAD)"; refused h "a ref file group-writable (checkout of attacker content)"
# git run through sudo writes group-writable files (umask 002 on Ubuntu). With the owner's private group nobody else gains anything by that,
# and refusing it stopped every second update.
: > "$T/members"
mk p; chmod -R g+w "$T/p/.git" "$T/p"; r="$(chk "$T/p" "$ME")"; [[ "$r" == "RC=0" ]] && ok "group-writable by the owner's private group passes" || bad "private group refused: $r"
mk q; chmod o+w "$T/q/.git/config"; refused q "world-writable is refused although the group is private"
echo "$ME" > "$T/members"; mk r; chmod g+w "$T/r/.git/config"; r="$(chk "$T/r" "$ME")"; [[ "$r" == "RC=0" ]] && ok "a group whose only listed member is the owner is private" || bad "owner listed: $r"
: > "$T/members"; echo "other:x:4242:$(id -g)::/home/o:/bin/sh" > "$T/other"; mk s; chmod g+w "$T/s/.git/config"; refused s "another account has that group as its primary group"
: > "$T/other"; extra="$(id -G | tr ' ' '\n' | grep -vx "$(id -g)" | head -1)"
if [[ -n "$extra" ]]; then mk u; chgrp "$extra" "$T/u/.git/config"; chmod g+w "$T/u/.git/config"; refused u "group-writable by a group that is not the owner's own"; else echo "skip other-group case (the test account has one group)"; fi
echo www-data > "$T/members"

echo "$ME,otheruser" > "$T/members"; mk v; chmod g+w "$T/v/.git/config"; refused v "the owner and another account are both members of the group"
echo "otheruser" > "$T/members"; mk w; chmod g+w "$T/w/.git/config"; refused w "another account is a member of the owner's group (as sysadmin with www-data in it)"
# the owner being a member of other people's groups does not matter: only who is in the owner's own group does
: > "$T/members"; mk x; chmod g+w "$T/x/.git/config"; r="$(chk "$T/x" "$ME")"; [[ "$r" == "RC=0" ]] && ok "owner in other groups ($(id -G | wc -w) here), own group private: passes" || bad "owner with extra groups refused: $r"
echo www-data > "$T/members"

# POSIX ACLs: the group bits then show the mask, so a folder opened to another account looks like the private group
: > "$T/members"; mk z; chmod g+w "$T/z/.git/config"
: > "$T/plus"
for entry in 'user:www-data:rw-' 'group:www-data:rwx' 'default:user:www-data:rwx' 'user:www-data:rwx   #effective:r--'; do
    printf '# file: x\nuser::rw-\n%s\nmask::rwx\n' "$entry" > "$T/acl"; refused z "an ACL entry $entry"
done
printf '# file: x\nuser::rw-\nuser:www-data:r-x\ngroup::rw-\ndefault:group::rwx\n' > "$T/acl"; r="$(chk "$T/z" "$ME")"; [[ "$r" == "RC=0" ]] && ok "ACLs that give no named account write access keep the private-group rule" || bad "read-only ACL: $r"
: > "$T/acl"; touch "$T/acl.fails"; refused z "getfacl failing"; rm "$T/acl.fails"
refused z "an ACL that getfacl does not show (NFSv4)"
# without getfacl: the "+" of ls decides
nogf() { bash -c 'command() { [[ "$1 $2" == "-v getfacl" ]] && return 1; builtin command "$@"; }; source "$1/deploy/lib/common.sh"; require_git_tree_trusted "$2" "$3"; echo "RC=$?"' _ "$ROOT" "$@" 2>&1; }
r="$(nogf "$T/z" "$ME")"; [[ "$r" == *"Refusing to run git/composer"* && "$r" == *"apt install acl"* ]] && ok "no getfacl and an ACL mark: refused, says what to install" || bad "nogf with +: $r"
rm "$T/plus"; r="$(nogf "$T/z" "$ME")"; [[ "$r" == "RC=0" ]] && ok "no getfacl and no ACL mark: the private-group rule applies" || bad "nogf without +: $r"
echo "dup:x:$(id -g):" > "$T/dupgroup"; refused z "a second group with the same id"; : > "$T/dupgroup"
echo www-data > "$T/members"

# the same with real ACLs (not the shim), where this file system takes them
if command -v setfacl >/dev/null 2>&1 && setfacl -m u:nobody:rwx "$T" 2>/dev/null; then
    setfacl -b "$T"; : > "$T/members"; mv "$T/bin/getfacl" "$T/getfacl.shim"
    mk acl1; chmod g+w "$T/acl1/.git/config"; setfacl -m u:nobody:rw "$T/acl1/.git/config"; refused acl1 "a real ACL entry for another account"
    mk acl2; chmod g+w "$T/acl2/.git/config"; setfacl -d -m u:nobody:rwx "$T/acl2/.git/refs"; refused acl2 "a real default ACL"
    mk acl4; chmod g+w "$T/acl4/.git/config"; setfacl -m u:nobody:rwx "$T/acl4/.git"; refused acl4 "a real ACL on the .git folder itself"
    mk acl5; chmod g+w "$T/acl5/.git/config"; setfacl -d -m u:nobody:rwx "$T/acl5/.git"; refused acl5 "a real default ACL on the .git folder itself"
    mk acl6; chmod g+w "$T/acl6/.git/config"; setfacl -m u:nobody:rwx "$T/acl6"; refused acl6 "a real ACL on the app folder itself"
    mk acl3; chmod g+w "$T/acl3/.git/config"; r="$(chk "$T/acl3" "$ME")"; [[ "$r" == "RC=0" ]] && ok "without any ACL the real getfacl lets the private group pass" || bad "no ACL: $r"
    mv "$T/getfacl.shim" "$T/bin/getfacl"; echo www-data > "$T/members"
else echo "skip real ACL cases (no setfacl or no ACL support here)"; fi

# git, composer and update_cli run for the owner with umask 022, whatever sudo sets (002 on Ubuntu)
cat > "$T/bin/sudo" <<'S'
#!/usr/bin/env bash
[[ "$1" == -u ]] || exit 9
shift 2; umask 002; exec "$@"
S
chmod +x "$T/bin/sudo"
# (a rewritten file keeps its mode, so look at a new one: that is what a fetch or checkout creates)
bash -c 'source "$1/deploy/lib/common.sh"; umask 002; sudo -u "$2" "${RIVETMSP_UMASK[@]}" touch "$3/new-file"' _ "$ROOT" "$ME" "$T" >/dev/null 2>&1
[[ "$(stat -c %a "$T/new-file" 2>/dev/null)" == 644 ]] && ok "a file written for the owner is not group-writable although sudo gives umask 002" || bad "umask: mode $(stat -c %a "$T/new-file" 2>/dev/null)"
n="$(grep -hE '^[^#]*sudo -u "\$\{(OWNER|owner)\}"' "$ROOT"/deploy/*.sh "$ROOT"/deploy/lib/common.sh | grep -c .)"
grep -qE '^ +sudo -u "\$\{u\}" env .*"\$\{RIVETMSP_UMASK\[@\]\}"' "$ROOT/deploy/lib/common.sh" && [[ "$n" == 0 ]] && ok "every command run as the owner goes through as_code_owner, which sets the umask" || bad "$n owner commands go around as_code_owner"
rm "$T/bin/sudo"

# the override is explicit and loud
r="$(RIVETMSP_ALLOW_UNTRUSTED_GIT=1 chk "$T/a" "$ME")"; [[ "$r" == *RC=0* && "$r" == *Refusing* ]] && ok "RIVETMSP_ALLOW_UNTRUSTED_GIT=1 proceeds but still prints the warning" || bad "override: $r"

# wiring: every path that runs git/composer/update_cli as OWNER calls the check first
grep -q 'require_git_tree_trusted "${APP_DIR}" "${OWNER}"' "$ROOT/deploy/update.sh" && ok "update.sh checks after determine_owner" || bad "update.sh not wired"
l1="$(grep -n 'require_git_tree_trusted' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"; l2="$(grep -nE '^[^#]*as_code_owner "\$\{OWNER\}"' "$ROOT/deploy/web-update.sh" | head -1 | cut -d: -f1)"
[[ -n "$l1" && "$l1" -lt "$l2" ]] && ok "web-update.sh checks before its first git as OWNER" || bad "web-update.sh ordering"
grep -c 'require_git_tree_trusted "${app}" "${owner}"' "$ROOT/deploy/lib/common.sh" | grep -q '^4$' && ok "ensure_updater_remote, ignore_git_filemode and the two restore helpers check too" || bad "common.sh helpers not wired"
exit $fail
