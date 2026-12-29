#!/usr/bin/env bash
# The setup wizard's restore and the backup passphrase, over HTTP, with a zip the app itself made: what a wrong, an empty and the right
# passphrase do, what the result page says, and what the sign-in asks for afterwards. A PRIVATE MariaDB only (never the host's).
# Run: RIVETMSP_PRIVATE_SOCKET=/path/mysqld.sock bash tests/restore_wizard_passphrase.sh
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
SOCK="${RIVETMSP_PRIVATE_SOCKET:?set RIVETMSP_PRIVATE_SOCKET to a private MariaDB socket}"
q() { mariadb --no-defaults -S "$SOCK" -uroot -N -r "$@"; }
[[ "$(q -e 'select @@hostname')" != "$(hostname)" || "${RIVETMSP_TEST_OWN_SERVER:-}" == 1 ]] || { echo "refusing: that is this machine's MariaDB" >&2; exit 2; }
case "$(readlink -f "$SOCK")" in /run/mysqld/*|/var/run/mysqld/*) echo "refusing: the host's socket" >&2; exit 2 ;; esac
X="$(head -c4 /dev/urandom | od -An -tx1 | tr -d ' \n')"; src="ric_pps_$X"; dst="ric_ppd_$X"; u="ric_ppu_$X"
T="$(mktemp -d)"; pid=""; fail=0
mkdir "$T/tmp"; export TMPDIR="$T/tmp"   # the used-code memory of the sign-in stays private to this run
ok() { echo "ok   $1"; }; bad() { echo "FAIL $1"; fail=1; }
trap '[[ -z "$pid" ]] || kill "$pid" 2>/dev/null; [[ -z "${rpid:-}" ]] || kill "$rpid" 2>/dev/null; q -e "DROP DATABASE IF EXISTS $src; DROP DATABASE IF EXISTS $dst; DROP USER IF EXISTS $u@localhost"; rm -rf "$T"' EXIT
export RIVETMSP_KEYFILE=/nonexistent/k RIVETMSP_REDIS_ENV_FILE=/nonexistent
# the API's sign-in limiter refuses without Redis: a throwaway one of its own
command -v redis-server >/dev/null || { echo "SKIP: needs redis-server"; exit 77; }
rport=$((20000 + RANDOM % 20000)); redis-server --port "$rport" --bind 127.0.0.1 --save '' --appendonly no --dir "$T" >"$T/redis.log" 2>&1 & rpid=$!
export RIVETMSP_REDIS_HOST=127.0.0.1 RIVETMSP_REDIS_PORT="$rport"
q -e "CREATE USER $u@localhost IDENTIFIED BY 'pw'; CREATE DATABASE $src; CREATE DATABASE $dst; GRANT ALL ON \`ric\\_pp%\`.* TO $u@localhost"
P=(php -d mysqli.default_socket="$SOCK" -d session.save_path="$T" -d opcache.enable=0)
PASS='right passphrase for this test 1'; SEED=JBSWY3DPEHPK3PXP; PW='Source-Admin-pass-1234'
copy() { mkdir "$1"; (cd "$ROOT" && tar --exclude=.git --exclude=./config.php --exclude=./uploads --exclude=./tests -cf - .) | tar -xf - -C "$1"; mkdir -p "$1/uploads/clients"; cp "$ROOT/uploads/.htaccess" "$1/uploads/" 2>/dev/null || true; }

# the source: a real install, an admin with two-factor, a stored mail password, an uploaded file, the app's own backup
copy "$T/src"
( cd "$T/src/scripts" && RIVETMSP_SKIP_KEYFILE=1 "${P[@]}" setup_cli.php --non-interactive --host=localhost --username="$u" --password=pw --database="$src" --base-url=x.test \
    --locale=en_US --timezone=UTC --currency=USD --company-name=Source --country="United States" --user-name=N --user-email=n@x.test --user-password="$PW" </dev/null ) >"$T/cli.log" 2>&1 || { tail -5 "$T/cli.log"; exit 1; }
echo attached > "$T/src/uploads/clients/note.txt"; mkdir "$T/bk"
app() { ( cd "$1/admin" && PASS="$PASS" SEED="$SEED" "${P[@]}" -r 'mysqli_report(MYSQLI_REPORT_OFF); define("FROM_POST_HANDLER", true); $_SERVER["DOCUMENT_ROOT"]=dirname(__DIR__);
    require "../config.php"; require "../functions.php"; require "../vendor/autoload.php"; require "post/backup.php"; require_once "../includes/security_crypto.php"; require_once "../plugins/totp/totp.php"; '"$2" -- "${3:-}" ); }
key() { sed -n "s/^\$config_settings_enc_key = '\(.*\)';/\1/p" "$1/config.php" | tail -1; }
app "$T/src" 'mysqli_query($mysqli, "UPDATE users SET user_token = \x27" . mysqli_real_escape_string($mysqli, secUserTotpStore(getenv("SEED"), 1)) . "\x27 WHERE user_id = 1");
    mysqli_query($mysqli, "UPDATE settings SET config_smtp_password = \x27" . mysqli_real_escape_string($mysqli, encryptSetting("smtp-secret-123")) . "\x27 WHERE company_id = 1");
    $GLOBALS["config_backup_passphrase"] = getenv("PASS"); $GLOBALS["config_backup_allow_unencrypted_override"] = 1; build_backup($mysqli, "manual", $argv[1]);' "$T/bk" >"$T/bk.log" 2>&1
zip="$(ls "$T"/bk/*.zip 2>/dev/null | head -1)"; [[ -f "$zip" ]] || { echo "FAIL no backup zip"; tail -5 "$T/bk.log"; exit 1; }
# a zip whose entries are themselves encrypted is also tried as it is; the cases below use the older layout, where only the manifest is
enc="$zip"
if ! php -r '$z = new ZipArchive; $z->open($argv[1]); exit($z->getFromName("db.sql") === false ? 1 : 0);' -- "$zip" 2>/dev/null; then
    zip="$T/older-layout.zip"
    PASS="$PASS" php -r '$a = new ZipArchive; $a->open($argv[1]); $a->setPassword(getenv("PASS")); $b = new ZipArchive; $b->open($argv[2], ZipArchive::CREATE);
        for ($i = 0; $i < $a->numFiles; $i++) { $n = $a->getNameIndex($i); $d = $a->getFromIndex($i); if ($d === false) { fwrite(STDERR, "cannot read $n\n"); exit(1); } $b->addFromString($n, $d); } $b->close();' -- "$enc" "$zip"
fi
code() { "${P[@]}" -r 'require $argv[1] . "/plugins/totp/totp.php"; echo TokenAuth6238::getTokenCode($argv[2]);' -- "$T/src" "$SEED"; }

# a new server after the wizard's database step
n=0
new_server() {
    [[ -z "$pid" ]] || { kill "$pid" 2>/dev/null; wait "$pid" 2>/dev/null; }
    # one copy of the app at a time: a dozen of them at once filled the disk, and the dump was then cut off
    rm -rf "${T:?}/dst$n"
    n=$((n + 1)); D="$T/dst$n"; copy "$D"; rm -f "$D/config.php"; q -e "DROP DATABASE $dst; CREATE DATABASE $dst"
    port=$((20000 + RANDOM % 20000)); ( cd "$D" && exec "${P[@]}" -S "127.0.0.1:$port" -t "$D" >"$T/php$n.log" 2>&1 ) & pid=$!
    U="http://127.0.0.1:$port"; for _ in $(seq 50); do curl -s -o /dev/null "$U/setup/index.php" && break; read -t 0.2 <> <(:) || true; done
    C=(curl -s -m 300 -b "$T/jar$n" -c "$T/jar$n")
    "${C[@]}" -o "$T/pg" --data-urlencode setup_csrf="$(token)" -d add_database=1 -d host=localhost -d database="$dst" -d username="$u" -d password=pw "$U/setup/index.php"
    echo '$config_https_only = FALSE;' >> "$D/config.php"; echo keep > "$D/uploads/clients/keep.txt"; before="$(sha256sum < "$D/config.php")"
}
token() { "${C[@]}" "$U/setup/index.php?database" "$U/setup/index.php?restore" | grep -o 'name="setup_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//'; }
send() { local z="$1" pass="$2"; shift 2; "${C[@]}" -o "$T/pg" -F setup_csrf="$(token)" -F restore=1 -F backup_passphrase="$pass" -F "backup_zip=@$z;type=application/zip" "$@" "$U/setup/index.php?restore"; }
said() { sed 's/<[^>]*>/ /g' "$T/pg" | tr -s ' \n' ' '; }
untouched() { [[ "$(q -e "SELECT COUNT(*) FROM $dst.users")" == 0 && -f "$D/uploads/clients/keep.txt" && ! -e "$D/uploads/clients/note.txt" && "$(sha256sum < "$D/config.php")" == "$before" ]]; }
# signin [code]: does a password (and, when given, a code) open the agent pages?
signin() { rm -rf "$T/sj" "$T/tmp/rivetmsp_totp_replay"; curl -s -b "$T/sj" -c "$T/sj" -o "$T/in" --data-urlencode email=n@x.test --data-urlencode "password=$PW" ${1:+-d current_code="$1"} -d login=1 "$U/login.php"
    [[ "$(curl -s -b "$T/sj" -c "$T/sj" -o /dev/null -w '%{http_code}' "$U/agent/clients.php")" == 200 ]]; }
api() { curl -s -o "$T/api" -w '%{http_code}' -H 'Content-Type: application/json' -d "{\"username\":\"n@x.test\",\"password\":\"$PW\"${1:+,\"totp_code\":\"$1\"}}" "$U/api/v1/auth"; }

for kind in wrong empty; do
    pass='not it at all'; [[ $kind == empty ]] && pass=''
    new_server; send "$zip" "$pass"
    [[ "$(said)" == *"Nothing was restored"*passphrase* ]] && untouched && ok "$kind passphrase: refused on the page, nothing changed" || bad "$kind: $(said | head -c 400)"
done

if [[ "$enc" != "$zip" ]]; then
    new_server; send "$enc" 'not it at all'
    [[ "$(said)" == *passphrase* ]] && untouched && ok "an encrypted zip with a wrong passphrase: refused, nothing changed" || bad "encrypted wrong: $(said | head -c 400)"
    new_server; send "$enc" "$PASS"
    [[ "$(said)" == *"Backup restored"*"Applied."* && -f "$D/uploads/clients/note.txt" ]] && ok "an encrypted zip with the right passphrase restores" || bad "encrypted right: $(said | head -c 500)"
fi
new_server; send "$zip" "$PASS"
[[ "$(said)" == *"Backup restored"*"Uploaded files"*"file(s)"*"Settings key"*"Applied."* && "$(said)" != *"NOT applied"* && "$(key "$D")" == "$(key "$T/src")" ]] \
    && ok "right passphrase: the result page says the key was applied, and it is the old key" || bad "right: $(said | head -c 500)"
! signin && ok "right passphrase: a two-factor account is not signed in by the password alone" || bad "signed in without a code"
signin "$(code)" && ok "right passphrase: password and code sign in" || bad "cannot sign in with the code: $(sed 's/<[^>]*>/ /g' "$T/in" | tr -s ' \n' ' ' | head -c 200)"
[[ "$(api)" == 200 ]] && grep -q requires_2fa "$T/api" && ok "right passphrase: the API asks for the code" || bad "api $(api) $(head -c 300 "$T/api") $(grep -iE "fatal|warning" "$T/php$n.log" | head -3)"

new_server; send "$zip" 'not it at all' -F restore_without_settings_key=1
[[ "$(said)" == *"Backup restored"*"NOT applied."*"two-factor"*"UPDATE users SET user_token = NULL"* && "$(key "$D")" != "$(key "$T/src")" ]] \
    && ok "without the settings key (ticked): restored, and the page says the key was NOT applied and what that means" || bad "ticked: $(said | head -c 600)"
! signin && grep -q "two-factor setup could not be read" "$T/in" && ok "unreadable seed: the password alone is refused" || bad "unreadable seed signed in"
! signin "$(code)" && ok "unreadable seed: a code does not open it either" || bad "signed in with a code"
[[ "$(api)" == 403 ]] && ok "unreadable seed: the API refuses a token" || bad "api gave $(head -c 200 "$T/api")"
q "$dst" -e "UPDATE users SET user_token = NULL WHERE user_email = 'n@x.test' AND user_type = 1"
signin && ok "the documented command lets the account in again" || bad "still locked out"
[[ "$(api)" == 200 ]] && grep -q '"token"' "$T/api" && ok "...also on the API" || bad "api after clearing: $(head -c 200 "$T/api")"

# the biometric step-up (api/v1/me.php) refuses an unreadable seed too
tok="$(sed -n 's/.*"token":"\([^"]*\)".*/\1/p' "$T/api")"
pem="$(openssl ecparam -name prime256v1 -genkey -noout | openssl ec -pubout 2>/dev/null | awk '{printf "%s\\n", $0}')"
q "$dst" -e "UPDATE users SET user_token = 'v3:totp:unreadable' WHERE user_id = 1"
st="$(curl -s -o "$T/me" -w '%{http_code}' -X PUT -H "Authorization: Bearer $tok" -H 'Content-Type: application/json' -d "{\"device_public_key_pem\":\"$pem\",\"current_password\":\"$PW\"}" "$U/api/v1/me")"
{ [[ "$st" == 403 ]] && grep -q "could not be read" "$T/me"; } && ok "the biometric registration refuses an unreadable seed" || bad "biometric request answered $st $(head -c 160 "$T/me")"

# a copy of files that fails: the key is applied, the page says what is missing, setup stays open and the same zip finishes the job
new_server; sed -i '/function setupPublishUploads(/a\        if (is_file(__DIR__ . "/fail-once")) { unlink(__DIR__ . "/fail-once"); return "a file could not be written: clients/note.txt"; }' "$D/setup/setup_functions.php"; : > "$D/setup/fail-once"
send "$zip" "$PASS"
[[ "$(said)" == *"some files were not"*"send the same backup again"*"Do this now: until setup is finished, anyone who can reach this site can use this page."*"Applied."* && "$(key "$D")" == "$(key "$T/src")" ]] && ! grep -q 'config_enable_setup = 0' "$D/config.php" \
    && ok "files that could not be written: named on the page, key applied, setup left open" || bad "files failed: $(said | head -c 500)"
if [[ "$(said)" == *"DELETE FROM users"* ]]; then q "$dst" -e 'SET FOREIGN_KEY_CHECKS = 0; DELETE FROM users'; fi
send "$zip" "$PASS"
[[ "$(said)" == *"Backup restored"*"Applied."* && -f "$D/uploads/clients/note.txt" ]] && grep -q 'config_enable_setup = 0' "$D/config.php" && signin "$(code)" \
    && ok "...and sending it again restores everything" || bad "resend: $(said | head -c 500)"

# an older backup: a plain manifest that names the key only by its fingerprint
fp="$(php -r 'echo substr(hash("sha256", "rivetit-settings-key-fingerprint|v1|" . $argv[1]), 0, 16);' -- "$(key "$T/src")")"
cp "$zip" "$T/old.zip"
php -r '$z = new ZipArchive; $z->open($argv[1]); $z->deleteName("backup-manifest.json.enc"); $z->addFromString("backup-manifest.json", json_encode(["settings_enc_key_fingerprint" => $argv[2]])); $z->close();' -- "$T/old.zip" "$fp"
new_server; send "$T/old.zip" ''
[[ "$(said)" == *"Nothing was restored"*"Original settings key"* ]] && untouched && ok "fingerprint only, another key on this server: refused before anything changes" || bad "older mismatch: $(said | head -c 400)"
new_server; send "$T/old.zip" '' -F settings_enc_key=$(printf '1%.0s' {1..64})
[[ "$(said)" == *"Nothing was restored"*"does not match"* ]] && untouched && ok "...a wrong typed key is refused too" || bad "older wrong key: $(said | head -c 400)"
new_server; send "$T/old.zip" '' -F settings_enc_key="$(key "$T/src")"
[[ "$(said)" == *"Backup restored"*"Applied."*"older version"* && "$(key "$D")" == "$(key "$T/src")" && -f "$D/uploads/clients/note.txt" ]] && ok "...with the original key typed in, restored and applied" || bad "older typed: $(said | head -c 500)"
new_server; send "$T/old.zip" '' -F restore_without_settings_key=1
[[ "$(said)" == *"Backup restored"*"NOT applied."* && -f "$D/uploads/clients/note.txt" ]] && ok "...or without it, by the tick" || bad "older ticked: $(said | head -c 500)"
new_server; sed -i "s/^\$config_settings_enc_key = '.*';/\$config_settings_enc_key = '$(key "$T/src")';/" "$D/config.php"; send "$T/old.zip" ''
[[ "$(said)" == *"Backup restored"*"Applied."*"already holds the key"* ]] && ok "fingerprint only, this server has that key: restored without a question" || bad "older match: $(said | head -c 500)"

# the passphrase as Admin > Backup saves it (through the page), typed with spaces both times
srcport=$((20000 + RANDOM % 20000)); echo '$config_https_only = FALSE;' >> "$T/src/config.php"
( cd "$T/src" && exec "${P[@]}" -S "127.0.0.1:$srcport" -t "$T/src" >"$T/src.log" 2>&1 ) & spid=$!; S="http://127.0.0.1:$srcport"
for _ in $(seq 50); do curl -s -o /dev/null "$S/login.php" && break; read -t 0.2 <> <(:) || true; done
curl -s -b "$T/aj" -c "$T/aj" -o /dev/null --data-urlencode email=n@x.test --data-urlencode "password=$PW" -d current_code="$(code)" -d login=1 "$S/login.php"
csrf="$(curl -s -b "$T/aj" -c "$T/aj" "$S/admin/backup.php" | grep -o 'name="csrf_token" value="[^"]*"' | head -1 | sed 's/.*value="//; s/"$//')"
curl -s -b "$T/aj" -c "$T/aj" -o /dev/null -H "Referer: $S/admin/backup.php" --data-urlencode csrf_token="$csrf" -d save_backup_settings=1 -d config_backup_allow_unencrypted_override=1 \
    --data-urlencode "config_backup_passphrase=   spaced passphrase for this test 2   " "$S/admin/post.php"
kill $spid; mkdir "$T/bk2"
app "$T/src" 'require "../includes/load_global_settings.php"; echo "[", $config_backup_passphrase, "]"; build_backup($mysqli, "manual", $argv[1]);' "$T/bk2" >"$T/bk2.log" 2>&1
zip2="$(ls "$T"/bk2/*.zip 2>/dev/null | head -1)"
grep -q '\[spaced passphrase for this test 2\]' "$T/bk2.log" && ok "Admin > Backup saves the passphrase without the spaces around it" || bad "saved: $(head -c 300 "$T/bk2.log")"
new_server; send "$zip2" '  spaced passphrase for this test 2  '
[[ "$(said)" == *"Backup restored"*"Applied."* && "$(key "$D")" == "$(key "$T/src")" ]] && ok "the same passphrase typed with spaces opens that backup" || bad "spaced: $(said | head -c 400)"
exit $fail
