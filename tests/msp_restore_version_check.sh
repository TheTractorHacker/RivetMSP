#!/usr/bin/env bash
# A restore compares the backup's database version and RivetCore migrations with the installed code before anything is changed: newer is
# refused (exit 20), older is restored and ends with the update command, unreadable needs the override. No root, no database.
# Run: bash tests/msp_restore_version_check.sh
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
T="$(mktemp -d)"; trap 'rm -rf "$T"' EXIT
fail=0; ok(){ echo "ok   $1"; }; bad(){ echo "FAIL $1"; fail=1; }

# the installed code: database version 2.6.100, two Core migrations
A="$T/app"; mkdir -p "$A/includes" "$A/vendor" "$A/scripts"; : > "$A/scripts/update_cli.php"
printf '<?php\nDEFINE("LATEST_DATABASE_VERSION", "2.6.100");\n' > "$A/includes/database_version.php"
cat > "$A/vendor/autoload.php" <<'PHP'
<?php
namespace RivetCore\Migration;
final class CoreMigrations { public static function all(): array {
    return array_map(static fn ($i) => new class($i) { public function __construct(private string $i) {} public function id(): string { return $this->i; } }, ['0001_a', '0002_b']);
} }
PHP

# dump FILE STYLE DBVERSION CORE-ID...   (STYLE: cli = mariadb-dump, no column names, one row per line; app = the in-app backup)
dump(){ local f="$1" style="$2" v="$3" id; shift 3
    { printf 'CREATE TABLE `settings` (\n  `company_id` int(11) NOT NULL,\n  `config_note` text,\n  `config_current_database_version` varchar(10) NOT NULL,\n  PRIMARY KEY (`company_id`)\n) ENGINE=InnoDB;\n'
      if [[ -n "$v" && "$style" == app ]]; then printf "INSERT INTO \`settings\` (\`company_id\`, \`config_note\`, \`config_current_database_version\`) VALUES ('1', 'it\\\\'s (a), 9.9.9;', '%s');\n" "$v"
      elif [[ -n "$v" ]]; then printf "INSERT INTO \`settings\` VALUES\n(1,'it\\\\'s (a), 9.9.9;','%s');\n" "$v"; fi
      if [[ "$style" == app ]]; then for id in "$@"; do printf "INSERT INTO \`rivet_core_migrations\` (\`migration_id\`, \`applied_at\`) VALUES ('%s', '2026-01-01 00:00:00');\n" "$id"; done
      elif [[ $# -gt 0 ]]; then local sep=''; printf 'INSERT INTO `rivet_core_migrations` VALUES\n'; for id in "$@"; do printf "%s('%s','2026-01-01 00:00:00')" "$sep" "$id"; sep=$',\n'; done; printf ';\n'; fi
    } > "$f"; }

# run DUMP [arguments of restore.sh]: restore.sh's own argument parsing and import_database; the checks around this one and the database
# client are stand-ins, and the client records every call
mkdir "$T/bin"; printf '#!/bin/sh\nprintf "%%s\\n" "$*" >> "%s/calls"\n' "$T" > "$T/bin/mysql"; chmod 755 "$T/bin/mysql"
run(){ local sql="$1"; shift; : > "$T/calls"; cp "$sql" "$T/import.sql"
    out="$(PATH="$T/bin:$PATH" bash -c 'source "$1/deploy/restore.sh"; T="$2"; APP="$3"; shift 3
        parse_args "$@"; APP_DIR="$APP"; DB_NAME=testdb; SQL_FILE="$T/import.sql"; MYSQL_SANDBOX_ARGS=(--binary-mode)
        run_app_php(){ shift; php "$@"; }
        restore_check_sql(){ :; }; restore_require_engine_fit(){ :; }; restore_require_import_rights(){ :; }; restore_mark_database(){ :; }; restore_import_sql(){ echo IMPORTED; }
        import_database; remind_database_update "$APP_DIR"' _ "$ROOT" "$T" "$A" "$@" 2>&1)"; rc=$?; }
untouched(){ ! grep -qiE 'DROP|CREATE DATABASE' "$T/calls" && [[ "$out" != *IMPORTED* ]]; }

for style in cli app; do
    dump "$T/d.sql" $style 2.6.100 0001_a 0002_b; run "$T/d.sql"
    [[ $rc -eq 0 && "$out" == *"matches the installed code"* && "$out" == *IMPORTED* && "$out" != *"--update_db"* ]] && ok "$style: the same version restores" || bad "$style same: $rc $out"
    dump "$T/d.sql" $style 2.6.99 0001_a; run "$T/d.sql"
    [[ $rc -eq 0 && "$out" == *"2.6.99) is older"* && "$out" == *IMPORTED*"cd $A/scripts && sudo -u "*" php update_cli.php --update_db"* ]] && ok "$style: an older backup restores and ends with the update command" || bad "$style older: $rc $out"
    dump "$T/d.sql" $style 2.6.101 0001_a 0002_b; run "$T/d.sql"
    [[ $rc -eq 20 && "$out" == *newer*"2.6.101"*"2.6.100"* && "$out" == *"beta branch"* ]] && untouched && ok "$style: a newer database version is refused before the drop" || bad "$style newer: $rc $out"
    run "$T/d.sql" --restore-even-if-version-unknown
    [[ $rc -eq 20 ]] && untouched && ok "$style: the override never allows a newer backup" || bad "$style newer+override: $rc $out"
    dump "$T/d.sql" $style 2.6.100 0001_a 0002_b 0099_new; run "$T/d.sql"
    [[ $rc -eq 20 && "$out" == *newer*0099_new* ]] && untouched && ok "$style: an unknown Core migration is newer" || bad "$style core newer: $rc $out"
    dump "$T/d.sql" $style ""; run "$T/d.sql"
    [[ $rc -eq 20 && "$out" == *unreadable*--restore-even-if-version-unknown* ]] && untouched && ok "$style: no readable version is refused" || bad "$style unknown: $rc $out"
    run "$T/d.sql" --restore-even-if-version-unknown
    [[ $rc -eq 0 && "$out" == *IMPORTED*"--update_db"* ]] && ok "$style: the override restores it" || bad "$style override: $rc $out"
done

# the setup wizard's check (the same comparison)
gate(){ dump "$T/w.sql" app "$1" "${@:3}"; out="$(php -r 'require $argv[2] . "/vendor/autoload.php"; require $argv[1] . "/deploy/lib/backup_version.php";
    $g = backupVersionGate($argv[3], $argv[2], $argv[4] === "1"); echo "R:", $g["refusal"], "\nW:", $g["warning"];' "$ROOT" "$A" "$T/w.sql" "$2" 2>&1)"; }
gate 2.6.100 0 0001_a 0002_b; [[ "$out" == $'R:\nW:' ]] && ok "wizard: the same version goes on" || bad "wizard same: $out"
gate 2.6.99 0 0001_a; [[ "$out" == R:$'\n'W:*older*"php update_cli.php --update_db"* ]] && ok "wizard: an older backup goes on with the update command" || bad "wizard older: $out"
gate 2.6.101 1 0001_a 0002_b; [[ "$out" == R:*newer*2.6.101*2.6.100*"beta branch"* ]] && ok "wizard: a newer backup is refused, override or not" || bad "wizard newer: $out"
gate "" 0; [[ "$out" == R:*"cannot be compared"* ]] && ok "wizard: no readable version is refused" || bad "wizard unknown: $out"
# the installed code's Core migration list cannot be read: the override question says that
mv "$A/vendor/autoload.php" "$A/vendor/autoload.off"
dump "$T/d.sql" cli 2.6.100 0001_a; run "$T/d.sql"
[[ $rc -eq 20 && "$out" == *"list of RivetCore migrations cannot be read"*--restore-even-if-version-unknown* ]] && untouched && ok "restore.sh says the Core migration list cannot be read" || bad "core list: $rc $out"
out="$(php -r 'require $argv[1] . "/deploy/lib/backup_version.php"; echo backupVersionGate($argv[3], $argv[2], false)["refusal"];' "$ROOT" "$A" "$T/d.sql" 2>&1)"
[[ "$out" == *"list of RivetCore migrations cannot be read"*"Restore even if the version is unknown"* ]] && ok "wizard says the Core migration list cannot be read" || bad "wizard core list: $out"
mv "$A/vendor/autoload.off" "$A/vendor/autoload.php"
gate "" 1; [[ "$out" == R:$'\n'W:*"--update_db"* ]] && ok "wizard: the box restores it" || bad "wizard override: $out"
bash "$ROOT/deploy/restore.sh" --help 2>&1 | grep -q -- --restore-even-if-version-unknown && ok "restore.sh --help names the override" || bad "help"
exit $fail
