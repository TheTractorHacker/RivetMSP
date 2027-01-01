#!/usr/bin/env bash
# Temporary copies of config.php: private while written, removed on exit, INT and TERM, cleared by the next update when a kill left one, and
# never served. Real functions of deploy/ and setup/, temporary folders, a throwaway nginx when the binary is there; no root, no database.
# Run: bash tests/msp_config_temp_copies.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
command -v php >/dev/null || { echo "SKIP: needs php"; exit 77; }
[[ "$(id -u)" != 0 ]] || { echo "SKIP: unprivileged user only"; exit 77; }
umask 022
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }
fresh() { rm -rf "$T/app"; mkdir "$T/app"; printf '<?php\n$config_app_name = "x";\n' > "$T/app/config.php"; chmod 640 "$T/app/config.php"; cp -p "$T/app/config.php" "$T/before"; rm -f "$T/mode"; }
untouched() { cmp -s "$T/app/config.php" "$T/before" && [[ "$(ls -A "$T/app")" == config.php ]]; }

echo "-- update.sh: the settings key"
# a stand-in chgrp, the step between writing the copy and the rename: note the copy's name and mode, then signal the writer
mkdir "$T/bin"; printf '#!/bin/sh\nfor f; do :; done\nstat -c "%%a %%n" -- "$f" > "%s"\nkill -s "$SIG" "$PPID"\n' "$T/mode" > "$T/bin/chgrp"; chmod 755 "$T/bin/chgrp"
key_fn="$(sed -n '/^ensure_settings_key() {/,/^}/p' "$ROOT/deploy/update.sh")"
for sig in INT TERM; do
    fresh
    o="$( ( eval "$key_fn"; APP_DIR="$T/app"; OWNER="$(id -un)"; export SIG="$sig" PATH="$T/bin:$PATH"; rivetmsp_web_user() { id -un; }
            as_web_user() { shift; env --default-signal=INT,TERM "$@"; }; announce() { :; }; success() { echo WENT-ON; }; die() { exit 9; }; ensure_settings_key ) 2>&1 )"
    [[ "$(cat "$T/mode" 2>/dev/null)" == "600 $T/app/.config.php."???????? ]] && ok "$sig: the copy is 0600 while it is written" || bad "$sig mode: $(cat "$T/mode" 2>/dev/null)"
    untouched && [[ "$o" != *WENT-ON* ]] && ok "$sig: the copy is removed, config.php unchanged" || bad "$sig: $(ls -A "$T/app") $o"
done

# As root, runuser adds its own TERM to the signal the whole run got. Here the second one is sent just before the rm that removes the copy.
fresh
printf '#!/bin/sh\nkill -s INT "$PPID"\n' > "$T/bin/chgrp"; : > "$T/sent"
cat > "$T/second" <<'SH'
rm() { echo sent >> "$SENT"; kill -s TERM $$; command rm "$@"; }
SH
o="$( ( eval "$key_fn"; APP_DIR="$T/app"; OWNER="$(id -un)"; export PATH="$T/bin:$PATH" SENT="$T/sent"; rivetmsp_web_user() { id -un; }
        as_web_user() { shift; [[ $1 == bash ]] || { "$@"; return; }; env --default-signal=INT,TERM BASH_ENV="$T/second" "$@"; }
        announce() { :; }; success() { echo WENT-ON; }; die() { exit 9; }; ensure_settings_key ) 2>&1 )"
[[ -s "$T/sent" ]] && untouched && [[ "$o" != *WENT-ON* ]] && ok "a second signal during the removal: the copy is still removed" || bad "second signal (sent: $(cat "$T/sent")): $(ls -A "$T/app") $o"

echo "-- restore.sh and the setup code"
# The PHP that restore.sh passes with -r, run from a file with chmod() replaced: it stops the script just before the rename.
cat > "$T/stop.php" <<'PHP'
<?php
function chmod($f, $m) { file_put_contents(getenv("MODEFILE"), sprintf("%o %s", fileperms($f) & 0777, $f)); if (getenv("SIG") !== "") { posix_kill(getmypid(), constant(getenv("SIG"))); usleep(200000); } exit(3); }
PHP
apply_fn="$(sed -n '/^apply_settings_enc_key() {/,/^}/p' "$ROOT/deploy/restore.sh")"
if php -r 'exit(function_exists("pcntl_signal") && function_exists("posix_kill") ? 0 : 1);'; then sigs=(SIGINT SIGTERM ''); else sigs=(''); echo "note no pcntl/posix: signals not checked"; fi
for sig in "${sigs[@]}"; do
    fresh
    ( eval "$apply_fn"; APP_DIR="$T/app"; MANIFEST_SETTINGS_ENC_KEY=abc; SETTINGS_ENC_KEY=old; BACKUP_FILE=b; export SIG="$sig" MODEFILE="$T/mode"
      announce() { :; }; info() { :; }; success() { :; }; die() { exit 9; }
      run_app_php() { shift; { cat "$T/stop.php"; printf '%s\n' "$2"; } > "$T/run.php"; php -d disable_functions=chmod "$T/run.php" "${@: -1}"; }
      apply_settings_enc_key ) >/dev/null 2>&1
    [[ "$(cat "$T/mode" 2>/dev/null)" == "600 $T/app/.config.php."???????? ]] && untouched && ok "restore.sh, stopped by ${sig:-exit}: 0600 copy, removed, config.php unchanged" || bad "restore ${sig:-exit}: $(cat "$T/mode" 2>/dev/null) / $(ls -A "$T/app")"
done
# the same for restore.sh: a second TERM while the removal runs (is_file() stands in as the moment just before unlink)
if [[ ${#sigs[@]} -gt 1 ]]; then
    printf '%s\n' '<?php' \
        'function chmod($f, $m) { posix_kill(getmypid(), SIGINT); usleep(200000); exit(3); }' \
        'function is_file($f) { file_put_contents(getenv("MODEFILE"), "sent"); posix_kill(getmypid(), SIGTERM); usleep(200000); return file_exists($f); }' > "$T/stop2.php"
    fresh
    ( eval "$apply_fn"; APP_DIR="$T/app"; MANIFEST_SETTINGS_ENC_KEY=abc; SETTINGS_ENC_KEY=old; BACKUP_FILE=b; export MODEFILE="$T/mode"
      announce() { :; }; info() { :; }; success() { :; }; die() { exit 9; }
      run_app_php() { shift; { cat "$T/stop2.php"; printf '%s\n' "$2"; } > "$T/run.php"; php -d disable_functions=chmod,is_file "$T/run.php" "${@: -1}"; }
      apply_settings_enc_key ) >/dev/null 2>&1
    [[ -s "$T/mode" ]] && untouched && ok "restore.sh, a second signal during the removal: the copy is still removed" || bad "restore second signal: $(cat "$T/mode" 2>/dev/null) / $(ls -A "$T/app")"
fi
fresh
MODEFILE="$T/mode" php -d disable_functions=chmod -r '
function chmod($f, $m) { file_put_contents(getenv("MODEFILE"), sprintf("%o %s", fileperms($f) & 0777, basename($f))); exit(3); }
require $argv[1]; setConfigFlagAtomic($argv[2], "config_enable_setup", 0);' "$ROOT/setup/setup_functions.php" "$T/app/config.php" >/dev/null 2>&1
[[ "$(cat "$T/mode" 2>/dev/null)" == "600 .config.php."???????? ]] && untouched && ok "setup: 0600 copy with the dot name, removed on exit" || bad "setup: $(cat "$T/mode" 2>/dev/null) / $(ls -A "$T/app")"

echo "-- the next update clears old leftovers"
fresh
old=(.config.php.Ab12Cd .config.php.Ab12Cd34 .config.php.mi522imk2207a2PKMGV)
keep=(.config.php.Ab12Cd3 .config.php.Ab12Cd345 .config.php.bak .config.php.Ab-2Cd config.php.Ab12Cd34 x.config.php.Ab12Cd34)
mkdir "$T/app/sub"
for f in "${old[@]}" "${keep[@]}" sub/.config.php.Ab12Cd34; do echo s > "$T/app/$f"; touch -d '2 hours ago' "$T/app/$f"; done
echo s > "$T/app/.config.php.New12345"; ln -s config.php "$T/app/.config.php.Link1234"; touch -h -d '2 hours ago' "$T/app/.config.php.Link1234"
( eval "$(sed -n '/^remove_config_leftovers() {/,/^}/p' "$ROOT/deploy/update.sh")"; APP_DIR="$T/app"; OWNER="$(id -un)"
  rivetmsp_web_user() { id -un; }; as_web_user() { shift; "$@"; }; warn() { echo "$*"; }; remove_config_leftovers )
gone=1; for f in "${old[@]}"; do [[ -e "$T/app/$f" ]] && gone=0; done
[[ $gone == 1 ]] && ok "old leftovers of the three lengths are removed" || bad "left: $(ls -A "$T/app")"
kept=1; for f in "${keep[@]}" sub/.config.php.Ab12Cd34 .config.php.New12345 .config.php.Link1234 config.php; do [[ -e "$T/app/$f" ]] || kept=0; done
[[ $kept == 1 ]] && ok "other names, a fresh copy, a link and a subfolder are left alone" || bad "removed too much: $(ls -A "$T/app")"
a="$(grep -n '^    remove_config_leftovers$' "$ROOT/deploy/update.sh" | cut -d: -f1)"; [[ -n "$a" ]] && ok "update.sh calls it" || bad "update.sh does not call it"

echo "-- web server rules"
cat > "$T/web.php" <<'PHP'
<?php
require $argv[1] . '/tests/lib/throwaway_nginx.php';
$paths = ['.config.php.Ab12Cd', '.config.php.Ab12Cd34', '.config.php.mi522imk2207a2PKMGV'];   // config.php and its copies are in the web root
$files = array_fill_keys($paths, 'SECRET') + ['plain.txt' => 'x'];
$bad = 0;
// Apache: the root .htaccess pattern, matched as mod_alias would (not run in a live Apache here)
preg_match('/^RedirectMatch 404 (\/\\\\\.\S*)$/m', file_get_contents($argv[1] . '/.htaccess'), $m);
foreach ($paths as $p) { if (empty($m[1]) || !preg_match('#' . $m[1] . '#', "/$p")) { echo "FAIL .htaccess does not refuse /$p\n"; $bad++; } }
foreach (['deploy', 'docker'] as $v) {
    $ran = throwaway_nginx($v, $files, function ($code) use ($v, $paths, &$bad) {
        if ($code('/plain.txt') !== 200) { echo "FAIL $v: control file not served\n"; $bad++; }
        foreach (array_merge($paths, ['%2Econfig.php.Ab12Cd34', './.config.php.Ab12Cd34', '/.config.php.Ab12Cd34']) as $p) { $c = $code("/$p"); if ($c !== 403 && $c !== 404) { echo "FAIL $v: /$p answers $c\n"; $bad++; } }
    });
    if ($ran === true) { echo "ok   $v nginx rules ran\n"; }
}
exit($bad || !empty($GLOBALS['nginx_fail']) ? 1 : 0);
PHP
php "$T/web.php" "$ROOT" && ok "temporary copies are refused by the shipped rules" || bad "web rules"
exit "$fail"
