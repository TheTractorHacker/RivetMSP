#!/usr/bin/env bash
# Checks used by deploy/harden.sh. Sourced only. Tests: tests/msp_harden_checks.sh, tests/msp_harden_restore_probe.sh.

# unit_file_known UNIT: systemd has a unit file of that name. The output is captured first: "systemctl ... | grep -q" under pipefail fails
# at random, because grep leaves at the first match and systemctl dies writing the rest.
unit_file_known() {
    local out
    out="$(systemctl list-unit-files "$1.service" 2>/dev/null || true)"
    grep -qF -- "$1.service" <<<"${out}"
}

# ---------------------------------------------------------------------------
# Login rate limit zone
# ---------------------------------------------------------------------------
RATE_LIMIT_LINE='limit_req_zone $binary_remote_addr zone=itflow_login:10m rate=5r/m;'

# rate_limit_text: the file harden.sh writes. Older copies of harden.sh compare the whole file with their own text and stop when it differs,
# before they touch the web server rules. Keep this text different from theirs.
rate_limit_text() {
    cat <<CONF
# RivetMSP: login rate limit zone for /login.php and /setup.php, shared by every vhost (deploy/harden.sh).
# Keep this comment: older copies of harden.sh then stop here instead of restoring older web server rules.
${RATE_LIMIT_LINE}
CONF
}

# The exact file harden.sh up to 26.10.55 wrote: the only one those copies accept.
rate_limit_text_before_26_10_56() {
    cat <<CONF
# RivetMSP: shared brute-force rate limit zone for /login.php and
# /setup.php across every ITFlow vhost on this box. See
# deploy/templates/itflow-locations.conf's "Rate limiting" note.
${RATE_LIMIT_LINE}
CONF
}

# directives_of FILE: FILE without comments, blank lines and differences in spacing.
directives_of() { sed -e 's/#.*//' -e 's/[[:space:]]\{1,\}/ /g' -e 's/^ //' -e 's/ $//' -e '/^$/d' "$1"; }

# rate_limit_state FILE: absent | replace (the older harden.sh text) | keep (same directive) | different
rate_limit_state() {
    local f="$1"
    if [[ ! -e "${f}" && ! -L "${f}" ]]; then echo absent
    elif [[ ! -f "${f}" ]]; then echo different
    elif rate_limit_text_before_26_10_56 | cmp -s - "${f}"; then echo replace
    elif [[ "$(directives_of "${f}")" == "${RATE_LIMIT_LINE}" ]]; then echo keep
    else echo different
    fi
}

# ---------------------------------------------------------------------------
# Age of these tools
# ---------------------------------------------------------------------------
# routes_revision: reads a locations template or snippet on stdin, prints its "rivetmsp-routes-revision" (0 when it has none).
routes_revision() {
    local n
    n="$(sed -n 's/^# rivetmsp-routes-revision: \([0-9]\{1,6\}\)[[:space:]]*$/\1/p' | head -n 1)"
    echo "$((10#${n:-0}))"
}

# ---------------------------------------------------------------------------
# restore/ is refused over HTTP
# ---------------------------------------------------------------------------
# nginx_app_sites: reads "nginx -T" on stdin; prints "root|scheme|name|port|address" once for every server block whose root is a
# RivetMSP folder. A TLS port is preferred (443 first).
nginx_app_sites() {
    local root scheme name port addr
    sed -e 's/#.*//' -e 's/[{};]/&\n/g' | awk '
        function rank(p, s) { return s ? (p == 443 ? 3 : 2) : 1 }
        !in_server && $1 == "server" && $2 == "{" { in_server = 1; depth = 1; root = ""; name = ""; best = 0; next }
        !in_server { next }
        depth == 1 && $1 == "root" { root = $2; sub(/;$/, "", root); gsub(/"/, "", root) }
        depth == 1 && $1 == "server_name" {
            for (i = 2; i <= NF; i++) { n = $i; sub(/;$/, "", n); if (name == "" && n != "" && n != "_" && n !~ /[*~$]/) name = n }
        }
        depth == 1 && $1 == "listen" {
            a = $2; sub(/;$/, "", a); ssl = 0; for (i = 3; i <= NF; i++) if ($i ~ /^ssl;?$/) ssl = 1
            if (a !~ /^\[/ && a !~ /^unix:/) {
                addr = "127.0.0.1"; p = a
                if (a ~ /:/) { addr = a; sub(/:[0-9]+$/, "", addr); p = a; sub(/^.*:/, "", p); if (addr == "0.0.0.0" || addr == "*") addr = "127.0.0.1" }
                else if (a !~ /^[0-9]+$/) { addr = a; p = 80 }
                if (rank(p, ssl) > best) { best = rank(p, ssl); bport = p; bssl = ssl; baddr = addr }
            }
        }
        { depth += gsub(/[{]/, "&") - gsub(/[}]/, "&"); if (depth <= 0) { in_server = 0; if (root != "") print root "|" (best && bssl ? "https" : "http") "|" (name == "" ? "localhost" : name) "|" (best ? bport : 80) "|" (best ? baddr : "127.0.0.1") } }
    ' | while IFS='|' read -r root scheme name port addr; do
        [[ -f "${root%/}/includes/app_version.php" ]] && printf '%s|%s|%s|%s|%s\n' "${root%/}" "${scheme}" "${name}" "${port}" "${addr}"
    done | awk '!seen[$0]++'
}

# _as_owner USER COMMAND...: as that account when called by root, so root never writes or removes a file in a folder the web user controls.
_as_owner() {
    local u="$1"; shift
    if [[ "$(id -u)" -eq 0 && "${u}" != root ]]; then runuser -u "${u}" -- "$@" 9>&-; else "$@"; fi
}

# restore_probe ROOT SCHEME NAME PORT ADDRESS: puts a test file in ROOT/restore/ and asks this server's web server for it.
# Prints "refused", "served" or "unchecked <why>". A second test file in ROOT itself must be served first: without that, a 404 would only
# say that the request did not reach this folder. The test files are removed again, also when the run is interrupted.
restore_probe() (
    root="$1" scheme="$2" name="$3" port="$4" addr="$5"
    made_dir=0; control=""; probe=""; body=""
    cleanup() {
        [[ -z "${control}" ]] || _as_owner "${owner}" rm -f -- "${control}"
        [[ -z "${probe}" ]] || _as_owner "${owner}" rm -f -- "${probe}"
        [[ "${made_dir}" -eq 0 ]] || _as_owner "${owner}" rmdir -- "${root}/restore" 2>/dev/null
        [[ -z "${body}" ]] || rm -f -- "${body}"
    }
    trap cleanup EXIT
    trap 'exit 129' HUP
    trap 'exit 130' INT
    trap 'exit 143' TERM
    command -v curl >/dev/null 2>&1 || { echo "unchecked curl is not installed"; exit 0; }
    owner="$(stat -c '%U' -- "${root}")" || { echo "unchecked cannot read ${root}"; exit 0; }
    body="$(mktemp)" || { echo "unchecked no temporary file"; exit 0; }
    id="$(od -An -N16 -tx1 /dev/urandom | tr -d ' \n')"
    file="rivet-check-${id}.txt"
    write() { _as_owner "${owner}" sh -c 'umask 022; set -C; printf %s "$1" > "$2"' sh "${id}" "$1" 2>/dev/null; }
    fetch() { : > "${body}"; curl -sk --noproxy '*' --max-time 20 --resolve "${name}:${port}:${addr}" -o "${body}" -w '%{http_code}' "${scheme}://${name}:${port}/$1" 2>/dev/null; }

    control="${root}/${file}"
    write "${control}" || { echo "unchecked ${owner} cannot write a test file in ${root}"; exit 0; }
    if [[ ! -e "${root}/restore" && ! -L "${root}/restore" ]]; then
        made_dir=1
        _as_owner "${owner}" mkdir -m 755 -- "${root}/restore" 2>/dev/null || { made_dir=0; echo "unchecked ${owner} cannot create ${root}/restore"; exit 0; }
    fi
    probe="${root}/restore/${file}"
    write "${probe}" || { probe=""; echo "unchecked ${owner} cannot write a test file in ${root}/restore"; exit 0; }

    code="$(fetch "${file}")"
    if [[ "${code}" != 200 ]] || ! grep -qF -- "${id}" "${body}"; then
        echo "unchecked a test file in the app folder was not served by ${scheme}://${name}:${port} (HTTP ${code:-000})"; exit 0
    fi
    # a reload is not instant: old workers may answer for a moment
    for try in 1 2 3 4 5; do
        code="$(fetch "restore/${file}")"
        grep -qF -- "${id}" "${body}" || break
        [[ "${try}" == 5 ]] || sleep 1
    done
    if grep -qF -- "${id}" "${body}"; then echo served
    elif [[ "${code}" == 404 || "${code}" == 403 ]]; then echo refused
    else echo "unchecked ${scheme}://${name}:${port} answered HTTP ${code:-000} for a file in restore/"
    fi
)
