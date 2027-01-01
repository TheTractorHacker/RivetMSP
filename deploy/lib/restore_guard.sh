#!/usr/bin/env bash
# RivetMSP - restore input checks shared by the restore tooling. Sourced after common.sh.

_RESTORE_GUARD_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
MYSQL_SANDBOX_ARGS=()
RIVETMSP_PINNED_SQL_MODE='STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'

# mysql_require_sandbox: the client options every import of a backup's SQL uses: client commands off, no local infile, and a fixed session
# (character set, sql_mode) so the server reads the dump the way sql_dump_filter.php checked it. Stops when the client cannot do that.
mysql_require_sandbox() {
    local help_text init
    help_text="$(mysql --help 2>/dev/null || true)"
    if [[ "${help_text}" == *"--sandbox"* ]]; then
        MYSQL_SANDBOX_ARGS=(--sandbox)
    elif [[ "${help_text}" == *"--commands"* ]]; then
        MYSQL_SANDBOX_ARGS=(--commands=OFF)
    else
        die "This mysql client has neither --sandbox (MariaDB 10.5.25+/11.x) nor --commands=OFF (MySQL 8.0.40+/8.4.3+), which restoring a backup needs. Nothing was changed. Upgrade the client package and retry."
    fi
    [[ "${help_text}" == *"--binary-mode"* ]] || die "This mysql client has no --binary-mode, which restoring a backup needs. Nothing was changed. Upgrade the client package and retry."
    MYSQL_SANDBOX_ARGS+=(--binary-mode --local-infile=0 --default-character-set=utf8mb4)
    init="SET SESSION sql_mode='${RIVETMSP_PINNED_SQL_MODE}', collation_connection='utf8mb4_general_ci' /*M!110200 , character_set_collations='utf8mb4=utf8mb4_general_ci' */"
    [[ "${help_text}" != *"--sandbox"* ]] || init+=" /*M!100108 , max_statement_time=3600 */"
    MYSQL_SANDBOX_ARGS+=("--init-command=${init}")
}

# restore_other_accounts DEFINERS_FILE ACCOUNT DB: the accounts the dump names that no command may be printed for, one per line: those that
# already exist on the server and were not made by an earlier run of these commands (locked, with rights on DB and on nothing else). "?" when that cannot
# be looked up (the database is on another machine, or root has no access to it).
restore_other_accounts() {
    local definer user host ahost grants escaped
    case "${DB_HOST:-localhost}" in localhost|127.0.0.1|::1) ;; *) echo '?'; return 0 ;; esac
    mysql -N -B -e 'SELECT COUNT(*) FROM mysql.user' >/dev/null 2>&1 || { echo '?'; return 0; }
    escaped="$(printf '%s' "$3" | sed 's/[_%]/\\&/g')"
    while IFS= read -r definer; do
        [[ -n "${definer}" ]] || continue
        user="${definer%@*}"; host="${definer##*@}"
        # user names are case-sensitive in MariaDB and MySQL, host names are not
        ahost="${2##*@}"
        [[ "${user}" != "${2%@*}" || "${host,,}" != "${ahost,,}" ]] || continue
        [[ "${definer}" =~ ^[A-Za-z0-9_.\$-]+@[A-Za-z0-9_.%:-]+$ ]] || continue   # never looked up; no command is printed for such a name anyway
        [[ "$(mysql -N -B -e "SELECT COUNT(*) FROM mysql.user WHERE User = '${user}' AND LOWER(Host) = '${host,,}'")" != 0 ]] || continue
        grants="$(mysql -N -B --raw -e "SHOW GRANTS FOR '${user}'@'${host}'" 2>/dev/null)" || { printf '%s\n' "${definer}"; continue; }
        if mysql -N -B --raw -e "SHOW CREATE USER '${user}'@'${host}'" 2>/dev/null | grep -q 'ACCOUNT LOCK' \
            && grep -qF -e " ON \`${escaped}\`.* TO " -e " ON \`$3\`.* TO " <<< "${grants}" \
            && ! grep -v '^GRANT USAGE ON \*\.\* TO ' <<< "${grants}" | grep -vF -e " ON \`${escaped}\`.* TO " -e " ON \`$3\`.* TO " | grep -q .; then
            continue
        fi
        printf '%s\n' "${definer}"
    done < "$1"
}

# restore_require_import_rights DEFAULTS_FILE DUMP DB: the import runs as the account in config.php, so that account must be able to create
# everything the dump holds (tables, views, triggers, routines, under the DEFINER the dump names). Otherwise the commands that allow it are
# printed and the restore stops. Call before anything is dropped.
restore_require_import_rights() {
    local defaults="$1" dump="$2" db="$3" dir account server binlog why
    # --defaults-file, not --defaults-extra-file: with the latter a ~/.my.cnf of root overrides the account, and root's privileges get checked
    dir="$(mktemp -d)"; register_tmpfile "${dir}"
    account="$(mysql --defaults-file="${defaults}" -N -B -e 'SELECT CURRENT_USER()')" \
        && server="$(mysql --defaults-file="${defaults}" -N -B -e 'SELECT VERSION()')" \
        && mysql --defaults-file="${defaults}" -N -B --raw -e 'SHOW GRANTS' > "${dir}/grants" \
        || die "Cannot read the privileges of the database account. Nothing was changed."
    binlog="$(mysql --defaults-file="${defaults}" -N -B -e 'SELECT @@global.log_bin, @@global.log_bin_trust_function_creators' 2>/dev/null || true)"
    php -d memory_limit=1G "${_RESTORE_GUARD_DIR}/sql_dump_filter.php" --own-schema="${db}" --server-version="${server}" \
        --definers-file="${dir}/definers" --needs-file="${dir}/needs" "${dump}" > /dev/null 2>&1 \
        || die "Cannot read which objects the database dump creates. Nothing was changed."
    restore_other_accounts "${dir}/definers" "${account}" "${db}" > "${dir}/other" \
        || die "Cannot check the database accounts this backup names. Nothing was changed."
    why="$(php "${_RESTORE_GUARD_DIR}/restore_guard.php" rights "${db}" "${account}" "${server}" "${binlog}" "${dir}/definers" "${dir}/needs" "${dir}/other" < "${dir}/grants")" \
        || die "Cannot compare the database account's privileges with what the dump needs. Nothing was changed."
    [[ -z "${why}" ]] || die "The database account in config.php cannot create everything in this backup, so the import would stop halfway. Nothing was changed.
${why}
Then run the restore again."
}

# restore_refuse_links DIR: nothing unpacked from a backup may be a link at the top level, or a link to a folder anywhere (files would be
# copied from wherever it points).
restore_refuse_links() {
    local found
    found="$(find "$1" -mindepth 1 -maxdepth 1 -type l -print -quit)"
    [[ -n "${found}" ]] || found="$(find "$1" -mindepth 2 -type l -xtype d -print -quit)"
    [[ -z "${found}" ]] || die "The backup holds a link (${found#"$1"/}) where a file or folder belongs. Nothing was changed."
    [[ ! -e "$1/uploads" || -d "$1/uploads" ]] || die "uploads in the backup is not a folder. Nothing was changed."
}

# restore_check_sql DEFAULTS_FILE DUMP DB: the dump may only hold what a backup of this application holds (deploy/lib/sql_dump_filter.php).
# Call before anything is changed.
restore_check_sql() {
    local defaults="$1" dump="$2" db="$3" schemas version why
    command_exists php || die "php is required to check the backup before it is imported. Nothing was changed."
    schemas="$(mktemp)"; register_tmpfile "${schemas}"
    mysql --defaults-file="${defaults}" "${MYSQL_SANDBOX_ARGS[@]}" -N -B -e 'SHOW DATABASES' > "${schemas}" \
        || die "Cannot list the databases on the server to check the backup against. Nothing was changed."
    version="$(mysql --defaults-file="${defaults}" "${MYSQL_SANDBOX_ARGS[@]}" -N -B -e 'SELECT VERSION()')" \
        || die "Cannot read the database server's version. Nothing was changed."
    info "Checking the database dump..."
    why="$(php -d memory_limit=1G "${_RESTORE_GUARD_DIR}/sql_dump_filter.php" --deny-schemas-file="${schemas}" --server-version="${version}" --own-schema="${db}" "${dump}" 2>&1)" \
        || die "The database dump in this backup did not pass the restore input checks: ${why}. Nothing was changed."
}

# restore_require_engine_fit DEFAULTS_FILE DUMP: a server that is not MariaDB takes only a backup the database update can bring up to date
# there. Call before anything is dropped.
restore_require_engine_fit() {
    local defaults="$1" dump="$2" server why
    server="$(mysql --defaults-file="${defaults}" "${MYSQL_SANDBOX_ARGS[@]}" -N -B -e 'SELECT VERSION()')" \
        || die "Cannot read the database server's version. Nothing was changed."
    why="$(php -d memory_limit=1G "${_RESTORE_GUARD_DIR}/restore_guard.php" engine "${server}" "${dump}")" \
        || die "Cannot check the backup against the database server. Nothing was changed."
    [[ -z "${why}" ]] || die "${why} Nothing was changed."
}

# restore_import_sql DEFAULTS_FILE DB DUMP: the import itself, with the options above and, when this is root, as the unprivileged user
# "nobody" (the dump is read by this shell and handed over on standard input).
restore_import_sql() {
    local defaults="$1" db="$2" dump="$3" dir
    if [[ "${EUID}" -eq 0 ]] && command_exists runuser && id nobody >/dev/null 2>&1; then
        dir="$(mktemp -d)"; register_tmpfile "${dir}"; chmod 711 "${dir}"
        install -m 0400 -o nobody "${defaults}" "${dir}/client.cnf"
        ( cd / && runuser -u nobody -- mysql --defaults-file="${dir}/client.cnf" "${MYSQL_SANDBOX_ARGS[@]}" "${db}" 9>&- ) < "${dump}"
    else
        mysql --defaults-file="${defaults}" "${MYSQL_SANDBOX_ARGS[@]}" "${db}" < "${dump}"
    fi
}

# The database comment by which an installation knows its own database (set by setup and by restore; mysqldump does not carry it).
restore_database_mark() {
    printf 'rivetmsp:%s' "$(printf 'rivetmsp-database-v1|%s|%s' "$1" "$2" | sha256sum | cut -c1-32)"
}

# restore_mark_database DEFAULTS_FILE DB INSTALLATION_ID
restore_mark_database() {
    [[ -n "$3" ]] || return 0
    mysql --defaults-file="$1" -e "ALTER DATABASE \`$2\` COMMENT = '$(restore_database_mark "$3" "$2")'" 2>/dev/null \
        || warn "Could not record on database '$2' that it belongs to this installation; the next restore will ask for --confirm-database."
}

# restore_unknown_tables DEFAULTS_FILE DB APP_DIR: the tables in DB that the application in APP_DIR does not create, one per line.
restore_unknown_tables() {
    local tables
    tables="$(mysql --defaults-extra-file="$1" -N -B -e "SELECT table_name FROM information_schema.tables WHERE table_schema = '$2' AND table_type <> 'VIEW' ORDER BY table_name")" || return 1
    php "${_RESTORE_GUARD_DIR}/restore_guard.php" unknown "$3" <<< "${tables}"
}

# restore_require_own_database DEFAULTS_FILE DB INSTALLATION_ID CONFIRMED_NAME UNATTENDED APP_DIR: a restore drops the database config.php
# names, so it must be empty, or carry this installation's mark and hold no tables of something else. Otherwise the operator types its name (or passes --confirm-database=<name>). Nothing
# from the backup is involved in this decision. Call before any change.
restore_require_own_database() {
    local defaults="$1" db="$2" id="$3" confirmed="$4" unattended="$5" app="$6" objects comment answer="" unknown others=""
    [[ "${db}" =~ ^[A-Za-z0-9_.\$-]{1,64}$ ]] || die "The database name in config.php ('${db}') cannot be restored into. Nothing was changed."
    case "${db,,}" in
        mysql|sys|information_schema|performance_schema) die "'${db}' is a database of the server itself, never a restore target. Check \$database in config.php. Nothing was changed." ;;
    esac
    objects="$(mysql --defaults-file="${defaults}" -N -B -e "SELECT (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '${db}')
        + (SELECT COUNT(*) FROM information_schema.routines WHERE routine_schema = '${db}') + (SELECT COUNT(*) FROM information_schema.events WHERE event_schema = '${db}')")" \
        || die "Cannot look into database '${db}'. Nothing was changed."
    [[ "${objects}" != "0" ]] || return 0
    unknown="$(restore_unknown_tables "${defaults}" "${db}" "${app}")" || die "Cannot check the tables of database '${db}'. Nothing was changed."
    if [[ -n "${unknown}" ]]; then
        others=" It holds $(wc -l <<< "${unknown}") table(s) that are not this application's, such as: $(head -n 3 <<< "${unknown}" | paste -sd ' ')."
    fi
    comment="$(mysql --defaults-file="${defaults}" -N -B -e "SELECT schema_comment FROM information_schema.schemata WHERE schema_name = '${db}'" 2>/dev/null || true)"
    [[ -z "${others}" && -n "${id}" && "${comment}" == "$(restore_database_mark "${id}" "${db}")" ]] && return 0
    [[ "${confirmed}" != "${db}" ]] || return 0
    local why="Database '${db}' holds ${objects} tables/routines and is not marked as this installation's own, and a restore deletes all of it."
    [[ -z "${others}" ]] || why="Database '${db}' holds ${objects} tables/routines and may be shared: a restore deletes all of it.${others}"
    if [[ -z "${confirmed}" && "${unattended}" != "1" && -t 0 ]]; then
        warn "${why} To go on, type the database name:"
        read -r answer || answer=""
        [[ "${answer}" != "${db}" ]] || return 0
    fi
    die "${why} Nothing was changed. If it really is the database of this installation (for example one set up by an earlier version), run again with --confirm-database=${db}"
}
