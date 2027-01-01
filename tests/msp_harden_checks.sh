#!/usr/bin/env bash
# deploy/harden.sh: the checks before anything changes, the exit status, and the check that restore/ is refused.
# Runs the real script, unprivileged, on a copy whose /etc is a temporary folder, with stubbed system commands and (when nginx is
# installed) a throwaway nginx that serves the shipped rules. Run: bash tests/msp_harden_checks.sh
set -u
repo="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; chmod 755 "$T"
NGINX="$(command -v nginx || true)"; [[ -n "$NGINX" ]] || { [[ -x /usr/sbin/nginx ]] && NGINX=/usr/sbin/nginx; }
trap '[[ -f "$T/nginx.pid" ]] && kill "$(cat "$T/nginx.pid")" 2>/dev/null; rm -rf "${T:?}"' EXIT
pass=0; fail=0
ok() { pass=$((pass + 1)); echo "  ok   $1"; }
bad() { fail=$((fail + 1)); echo "  FAIL $1 (${2:-})"; }
is() { if [[ "$2" == "$3" ]]; then ok "$1"; else bad "$1" "got '$2', want '$3'"; fi; }
has() { if [[ "$2" == *"$3"* ]]; then ok "$1"; else bad "$1" "missing '$3' in: $(tail -c 600 <<<"$2")"; fi; }

# shellcheck disable=SC1091
source "$repo/deploy/lib/harden_checks.sh"

echo "-- service check"
mkdir "$T/u"
# like the real command: the unit line, then more lines a moment later. With "| grep -q" under pipefail this failed.
printf '#!/usr/bin/env bash\necho "UNIT FILE STATE"; echo "nginx.service enabled"; sleep 0.2; echo; echo "1 unit files listed."\n' > "$T/u/systemctl"; chmod +x "$T/u/systemctl"
( set -o pipefail; PATH="$T/u:$PATH"; unit_file_known nginx ); is "a listed unit is found although the command goes on writing" "$?" 0
( set -o pipefail; PATH="$T/u:$PATH"; unit_file_known mariadb ); is "a unit that is not listed is not found" "$?" 1
is "no 'systemctl | grep' is left in harden.sh" "$(grep -cE '(systemctl|ufw)[^|]*\|[[:space:]]*grep' "$repo/deploy/harden.sh")" 0

echo "-- rate limit file"
f="$T/rl"
is "absent" "$(rate_limit_state "$f")" absent
echo "$RATE_LIMIT_LINE" > "$f"; is "install.sh's one line is accepted" "$(rate_limit_state "$f")" keep
printf '# my note\n\n  limit_req_zone   $binary_remote_addr zone=itflow_login:10m rate=5r/m;   # 5 a minute\n' > "$f"; is "comments and spacing do not count" "$(rate_limit_state "$f")" keep
rate_limit_text_before_26_10_56 > "$f"; is "the older harden.sh text is replaced" "$(rate_limit_state "$f")" replace
rate_limit_text > "$f"; is "the new text is kept" "$(rate_limit_state "$f")" keep
if cmp -s <(rate_limit_text) <(rate_limit_text_before_26_10_56); then bad "older copies must not accept the new text"; else ok "older copies do not accept the new text"; fi
for other in 'limit_req_zone $binary_remote_addr zone=itflow_login:10m rate=50r/m;' 'limit_req_zone $server_name zone=itflow_login:10m rate=5r/m;' \
    "$RATE_LIMIT_LINE"$'\nlimit_req_zone $binary_remote_addr zone=extra:1m rate=1r/s;' "# $RATE_LIMIT_LINE"; do
    printf '%s\n' "$other" > "$f"; is "a different zone is refused: ${other:0:60}" "$(rate_limit_state "$f")" different
done

echo "-- rules revision"
tpl="$repo/deploy/templates/itflow-locations.conf"
is "the template has a revision" "$(routes_revision < "$tpl")" 1
# A changed rule needs a higher revision in the template: update both numbers here together.
is "the rules of revision 1 are unchanged" "$(directives_of "$tpl" | sha256sum | cut -c1-16)" "f262e55eac9d75de"

echo "-- the whole script"
cp -r "$repo/deploy" "$T/deploy"
E="$T/etc"
mkdir -p "$E"/{php/8.5/fpm/conf.d,mysql/mariadb.conf.d,fail2ban/filter.d,fail2ban/jail.d,apt/apt.conf.d,ssh,nginx/conf.d,nginx/snippets,nginx/sites-available,nginx/sites-enabled}
sed -i "s#/etc/\(php\|mysql\|fail2ban\|apt\|ssh\|nginx\)\b#$E/\1#g" "$T/deploy/harden.sh"
printf '\nrequire_root() { :; }\ndetect_os() { :; }\npackage_installed() { return 0; }\n' >> "$T/deploy/lib/common.sh"
B="$T/bin"; mkdir "$B"
stub() { printf '#!/usr/bin/env bash\necho "%s $*" >> "%s/calls"\n%s\n' "$1" "$T" "${2:-exit 0}" > "$B/$1"; chmod +x "$B/$1"; }
stub apt-get; stub logger; stub ufw 'echo "Status: active"'; stub mysql; stub mariadbd; stub fail2ban-client; stub php-fpm8.5
stub php 'echo -n 8.5'
stub install 'a=(); while [[ $# -gt 0 ]]; do case "$1" in -o|-g) shift 2 ;; *) a+=("$1"); shift ;; esac; done; exec /usr/bin/install "${a[@]}"'
stub systemctl 'case "$1" in
    list-unit-files) echo "$2 enabled"; sleep 0.05; echo "1 unit files listed." ;;
    reload) [[ "$2" != nginx || ! -f "'"$T"'/nginx.pid" ]] || kill -HUP "$(cat "'"$T"'/nginx.pid")" ;;
esac'
stub nginx 'case "$1" in -T) cat "'"$T"'/dump" 2>/dev/null ;; esac'

app="$T/app"; mkdir -p "$app/includes" "$app/deploy/templates"; : > "$app/includes/app_version.php"; cp "$tpl" "$app/deploy/templates/"
port=$(( 20000 + $$ % 20000 ))
server="server {
    listen 127.0.0.1:$port;
    server_name rivet.test;
    root $app;
    include $E/nginx/snippets/itflow-locations.conf;
}"
echo "$server" > "$T/dump"
printf 'server {\n listen 80;\n server_name x;\n return 301 https://x;\n}\nserver {\n listen 443 ssl http2;\n listen [::]:443 ssl http2;\n listen 8443 ssl;\n server_name rivet.test www.rivet.test;\n root %s;\n location ~ "^/a{2}$" { return 404; }\n}\n' "$app" > "$T/dump2"
is "the sites are read from nginx -T" "$(nginx_app_sites < "$T/dump2")" "$app|https|rivet.test|443|127.0.0.1"

run() { : > "$T/calls"; out="$(PATH="$B:$PATH" bash "$T/deploy/harden.sh" "$@" 2>&1)"; rc=$?; }
changed() { grep -cE '^(systemctl (reload|restart|enable)|ufw (allow|--force)|mysql .*DELETE|install )' "$T/calls"; }
old_snippet() { sed 's/|backups|restore)/|backups)/; /^# rivetmsp-routes-revision/d' "$tpl"; }
snippet="$E/nginx/snippets/itflow-locations.conf"; rl="$E/nginx/conf.d/itflow-rate-limit.conf"

for bad_setup in zone installed app; do
    rm -f "$rl" "$snippet"; old_snippet > "$snippet"; cp "$tpl" "$app/deploy/templates/"
    case "$bad_setup" in
        zone) echo 'limit_req_zone $binary_remote_addr zone=itflow_login:10m rate=50r/m;' > "$rl"; want="different zone" ;;
        installed) sed 's/^# rivetmsp-routes-revision: .*/# rivetmsp-routes-revision: 99/' "$tpl" > "$snippet"; want="older than the installed" ;;
        app) sed -i 's/^# rivetmsp-routes-revision: .*/# rivetmsp-routes-revision: 99/' "$app/deploy/templates/itflow-locations.conf"; want="older than the application" ;;
    esac
    before="$(cat "$snippet")"; run
    is "$bad_setup: stops with exit 1" "$rc" 1; has "$bad_setup: says why" "$out" "$want"
    is "$bad_setup: nothing was restarted or changed" "$(changed)" 0
    is "$bad_setup: the web server rules are untouched" "$(cat "$snippet")" "$before"
    is "$bad_setup: no PHP or database settings were written" "$(find "$E/php" "$E/mysql" -type f | wc -l)" 0
    run --dry-run; is "$bad_setup: the dry run stops too" "$rc" 1
done
cp "$tpl" "$app/deploy/templates/"; rm -f "$rl" "$snippet"

run --dry-run; is "dry run: exit status 0" "$rc" 0

if [[ -z "$NGINX" ]]; then
    echo "  note nginx not found: the live restore/ checks are skipped"
else
    mkdir -p "$E/nginx/snippets" "$T/logs"
    echo 'fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;' > "$E/nginx/snippets/fastcgi-php.conf"
    printf 'pid %s/nginx.pid; error_log %s/logs/error.log; worker_processes 1; events {}\nhttp { access_log off; client_body_temp_path %s/t1; proxy_temp_path %s/t2; fastcgi_temp_path %s/t3; uwsgi_temp_path %s/t4; scgi_temp_path %s/t5;\n include %s/nginx/conf.d/*.conf;\n %s\n}\n' \
        "$T" "$T" "$T" "$T" "$T" "$T" "$T" "$E" "$server" > "$E/nginx/nginx.conf"
    echo "$RATE_LIMIT_LINE" > "$rl"; old_snippet > "$snippet"
    "$NGINX" -c "$E/nginx/nginx.conf" -p "$E/nginx/" 2>"$T/logs/start" || { cat "$T/logs/start"; bad "throwaway nginx starts"; }
    sleep 0.5

    run --skip-nginx
    is "old rules left in place: exit status 1" "$rc" 1; has "and it says restore/ is served" "$out" "IS STILL SERVED"
    is "no test file is left behind" "$(find "$app" -name 'rivet-check-*' | wc -l)$([[ -e "$app/restore" ]] && echo ' restore')" "0"
    mkdir "$app/restore"; echo keep > "$app/restore/passphrase"
    run
    is "new rules: exit status 0" "$rc" 0; has "and it says it verified them" "$out" "Verified: http://rivet.test:$port refuses"
    is "install.sh's rate limit file is left as it was" "$(cat "$rl")" "$RATE_LIMIT_LINE"
    is "an existing restore/ and its files are kept" "$(ls "$app/restore")" passphrase
    is "no test file is left behind" "$(find "$app" -name 'rivet-check-*' | wc -l)" 0
    run; is "a second run: exit status 0" "$rc" 0
    rate_limit_text_before_26_10_56 > "$rl"; run
    is "the older rate limit text is replaced" "$(cat "$rl")" "$(rate_limit_text)"

    echo "$server" | sed "s#root $app;#root $app;#; s/$port/1/" > "$T/dump"; run
    is "web server not reachable: exit status 2" "$rc" 2; has "and it says it was not checked" "$out" "NOT CHECKED"
    if [[ "$out" == *"Verified:"* || "$out" == *"Hardening pass complete"* ]]; then bad "no success is claimed"; else ok "no success is claimed"; fi
    : > "$T/dump"; run; is "no site found: exit status 2" "$rc" 2; has "and it says so" "$out" "no nginx site"
fi

echo "-- interrupted check"
rm -rf "$app/restore"
printf '#!/usr/bin/env bash\nsleep 30\n' > "$T/u/curl"; chmod +x "$T/u/curl"
PATH="$T/u:$PATH" setsid bash -c 'source "$1"; restore_probe "$2" http rivet.test 80 127.0.0.1' _ "$repo/deploy/lib/harden_checks.sh" "$app" >/dev/null 2>&1 &
pid=$!
for _ in $(seq 50); do [[ -n "$(find "$app/restore" -name 'rivet-check-*' 2>/dev/null)" ]] && break; sleep 0.1; done
is "the test file is there while checking" "$(find "$app/restore" -name 'rivet-check-*' | wc -l)" 1
kill -INT -- "-$pid" 2>/dev/null; kill -TERM -- "-$pid" 2>/dev/null; wait "$pid" 2>/dev/null; sleep 0.3
is "after an interrupt the test files and the folder it made are gone" "$(find "$app" -name 'rivet-check-*' | wc -l)$([[ -e "$app/restore" ]] && echo ' restore')" "0"

echo; echo "$pass passed, $fail failed"; [[ $fail == 0 ]]
