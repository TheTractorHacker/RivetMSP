#!/usr/bin/env bash
# RivetMSP - recovery additions for deploy/backup.sh: checksum file, table snapshot, status report to the application, optional
# off-site copy with retention. Sourced by backup.sh; kept out of backup.sh so the backup procedure itself stays as it was.
#
# Variables used (set by backup.sh): APP_DIR, DEST, RETENTION_DAYS, OFFSITE_ENABLED, OFFSITE_CONFIG, OFFSITE_RETENTION_OVERRIDE,
# SCRIPT_DIR, LOG_FILE. State kept here: BACKUP_STARTED_TS, BACKUP_RESULT_FILE, BACKUP_OWN_FILE (the archive in root's staging folder), BACKUP_UPLOADS_ERROR, BACKUP_STATUS_SENT, BACKUP_OFFSITE_RESULT.

# shellcheck source=./offsite.sh
source "${SCRIPT_DIR}/lib/offsite.sh"

BACKUP_STARTED_TS="$(date +%s)"
BACKUP_RESULT_FILE=""
BACKUP_OWN_FILE=""
BACKUP_UPLOADS_ERROR=""
BACKUP_STATUS_SENT=0
BACKUP_OFFSITE_RESULT=""

# backup_make_snapshot <dest-file>: table snapshot (names + counts, no data) for the restore drill. <dest-file> is in a root-only staging
# directory the web user cannot reach, so the snapshot script (app code, run as the web user) writes JSON to STDOUT and root redirects it
# into the file. Returns non-zero (with a visible warning) when no snapshot could be made; the backup itself still proceeds.
backup_make_snapshot() {
    local out="$1" rc=0
    : > "${out}"; chmod 600 "${out}"
    run_app_php "${APP_DIR}" "${SCRIPT_DIR}/lib/table_snapshot.php" "${APP_DIR}" - > "${out}" || rc=$?
    if [[ "${rc}" -ne 0 || ! -s "${out}" ]]; then
        warn "No table snapshot was produced (table_snapshot.php exit ${rc}, see above): this archive will carry no table-snapshot.json, so the restore drill cannot compare row counts for it."
        : > "${out}"
        return 1
    fi
    return 0
}

# backup_bundle ARCHIVE APP_DIR TAR_ARGS...: the archive of TAR_ARGS plus APP_DIR/uploads. A linked uploads/ is never followed and the link
# itself is left out (a restore refuses an archive that holds one), so the database stays restorable; BACKUP_UPLOADS_ERROR then says why the
# run is reported as failed.
backup_bundle() {
    local archive="$1" app="$2" why=""; shift 2
    local -a uploads=()
    if [[ -L "${app}/uploads" ]]; then
        why="it is a link"
    elif [[ -d "${app}/uploads" ]]; then
        uploads=(-C "${app}" uploads)
    else
        warn "${app}/uploads does not exist; backing up the database only. (Every RivetMSP install creates this directory — check --app-dir is correct.)"
    fi
    tar -czf "${archive}" "$@" "${uploads[@]}" || die "tar failed while bundling the backup archive. No encrypted backup was produced this run."
    # the folder can be replaced by a link between the look and tar (which stores, and never follows, a link): make the archive again without it
    if [[ ${#uploads[@]} -gt 0 ]] && tar -tvzf "${archive}" | grep -E '^l.* uploads -> ' >/dev/null; then
        why="it was replaced by a link while the backup ran"
        tar -czf "${archive}" "$@" || die "tar failed while bundling the backup archive. No encrypted backup was produced this run."
    fi
    if [[ -n "${why}" ]]; then
        BACKUP_UPLOADS_ERROR="The files in uploads/ are NOT in this backup (${why}); the database is. To keep uploads on another disk, use a bind mount instead of a link (deploy/README.md, \"Uploads on another disk\")."
        error "${BACKUP_UPLOADS_ERROR}"
    fi
}

# backup_write_checksum <own-file> <published-file>: writes <published-file>.sha256 ("<hash>  <name>", readable by sha256sum -c) from root's
# own copy of the archive, keeps the same file next to that copy (for the off-site push) and prints the hash.
backup_write_checksum() {
    local own="$1" enc="$2" hash
    hash="$(sha256sum "${own}" | awk '{print $1}')"
    printf '%s  %s\n' "${hash}" "$(basename "${enc}")" > "${own}.sha256"
    chmod 600 "${own}.sha256"
    rivetmsp_publish "${APP_DIR}" "${DEST}" "${own}.sha256" "$(basename "${enc}").sha256" || die "Could not write ${enc}.sha256."
    printf '%s' "${hash}"
}

# backup_cleanup_checksums: remove .sha256 files whose archive retention has already removed. From inside the folder, by plain name.
backup_cleanup_checksums() {
    rivetmsp_in_dir "${APP_DIR}" "${DEST}" rivetmsp_by_name _backup_cleanup_checksums_here
}
_backup_cleanup_checksums_here() {
    local s
    while IFS= read -r -d '' s; do
        [[ -f "${s%.sha256}" ]] || rm -f -- "${s}"
    done < <(find "${DEST}" -maxdepth 1 -type f -name 'backup-*.enc.sha256' -print0)
}

# backup_report_status <ok 0|1> [error]: tell the application (best effort, never fails the backup).
backup_report_status() {
    local ok="$1" err="${2:-}" size="" sha=""
    [[ "${BACKUP_STATUS_SENT}" -eq 1 ]] && return 0
    BACKUP_STATUS_SENT=1
    [[ -f "${APP_DIR}/config.php" && -f "${SCRIPT_DIR}/lib/backup_status.php" ]] || return 0
    # a run whose uploads/ could not be backed up is a failed run, but it still has a file: record the file with it
    local withfile=0 own="${BACKUP_OWN_FILE:-${BACKUP_RESULT_FILE}}"
    [[ "${ok}" == "1" ]] && withfile=1
    if [[ -n "${BACKUP_UPLOADS_ERROR}" ]]; then ok=0; err="${err:+${err} }${BACKUP_UPLOADS_ERROR}"; fi
    local -a args=(--app-dir="${APP_DIR}" --ok="${ok}" --started="${BACKUP_STARTED_TS}")
    if [[ "${withfile}" == "1" && -n "${BACKUP_RESULT_FILE}" && -f "${own}" ]]; then
        size="$(stat -c '%s' "${own}")"
        sha="$(awk '{print $1}' "${own}.sha256" 2>/dev/null || true)"
        args+=(--file="$(basename "${BACKUP_RESULT_FILE}")" --size="${size}" --sha256="${sha}")
    fi
    [[ -n "${err}" ]] && args+=(--error="${err}")
    [[ -n "${BACKUP_OFFSITE_RESULT}" ]] && args+=(--offsite="${BACKUP_OFFSITE_RESULT}")
    run_app_php "${APP_DIR}" "${SCRIPT_DIR}/lib/backup_status.php" "${args[@]}" >/dev/null 2>&1 || true
}

# backup_exit_hook <exit-code>: registered with register_exit_hook; reports a run that died before backup_post_steps finished.
backup_exit_hook() {
    local rc="$1" err=""
    [[ "${BACKUP_STATUS_SENT}" -eq 1 ]] && return 0
    [[ "${rc}" -eq 0 ]] && return 0
    err="$(grep -F '[FAIL]' "${LOG_FILE:-/dev/null}" 2>/dev/null | tail -n1 | sed 's/\x1b\[[0-9;]*m//g' | sed 's/^.*\[FAIL\][[:space:]]*//' | cut -c1-500 || true)"
    BACKUP_RESULT_FILE=""
    backup_report_status 0 "${err:-backup.sh exited with status ${rc}}"
}

# backup_post_steps: after do_backup succeeded. Checksum, off-site copy (when asked), retention there too, then the status report.
# An off-site failure never deletes or hides the good local archive; it is recorded and makes the script exit non-zero (3) so the
# systemd unit shows as failed.
backup_post_steps() {
    local rc=0 encrypted="${BACKUP_RESULT_FILE}" own="${BACKUP_OWN_FILE:-${BACKUP_RESULT_FILE}}"
    [[ -f "${own}" ]] || return 0
    backup_write_checksum "${own}" "${encrypted}" >/dev/null
    backup_cleanup_checksums || warn "Could not clean up old checksum files."
    success "Checksum file written: ${encrypted}.sha256"

    if [[ "${OFFSITE_ENABLED}" -eq 1 ]]; then
        if ! offsite_load_config "${OFFSITE_CONFIG}"; then
            BACKUP_OFFSITE_RESULT="failed: offsite config ${OFFSITE_CONFIG} is not usable"
            error "${BACKUP_OFFSITE_RESULT}"
            rc=3
        else
            info "Copying to off-site destination (${OFFSITE_METHOD})..."
            if BACKUP_OFFSITE_RESULT="$(offsite_push "${own}" "${own}.sha256")"; then
                success "Off-site: ${BACKUP_OFFSITE_RESULT}"
                local days="${OFFSITE_RETENTION_OVERRIDE:-${OFFSITE_RETENTION_DAYS:-${RETENTION_DAYS}}}" removed
                if [[ -n "${BACKUP_UPLOADS_ERROR}" ]]; then
                    warn "Off-site retention skipped: this backup has no uploads/, so older copies are kept."
                    # recorded as a problem: what is off-site does not hold the files
                    BACKUP_OFFSITE_RESULT="failed: uploads/ is not in this backup; only the database was copied off-site"
                elif [[ "${NO_RETENTION:-0}" -eq 1 ]]; then
                    info "Off-site retention skipped (--no-retention)."
                else
                    removed="$(offsite_apply_retention "${days}" | tr '\n' ' ')"
                    info "Off-site retention (${days} days): ${removed:-nothing to remove}"
                fi
            else
                error "Off-site copy FAILED: ${BACKUP_OFFSITE_RESULT}. The local archive is intact."
                rc=3
            fi
        fi
    else
        BACKUP_OFFSITE_RESULT="not configured"
        warn "No off-site copy (create ${OFFSITE_CONFIG} from deploy/etc/offsite.conf.example, or pass --offsite=<config>). Copies on this disk share its fate."
    fi
    backup_report_status 1
    # the staged copy is encrypted; removing it here saves the exit clean-up from overwriting a large file
    [[ "${own}" == "${encrypted}" ]] || rm -f -- "${own}" "${own}.sha256"
    if [[ -n "${BACKUP_UPLOADS_ERROR}" && "${rc}" -eq 0 ]]; then rc=7; fi
    return "${rc}"
}
