<?php

/*
 * RMM / Endpoint agent / admin wrappers over the shared helper in includes/rivet_time.php (identical in RivetIT and RivetMSP):
 * the same rules, with the boolean "is it UTC-stored" argument the RMM pages use (true = Core / endpoint_agent_* / epoch, false = the edition's
 * NOW() columns, which are already company time). Plain text out; the caller escapes. Empty, zero and invalid input give $empty.
 *
 * STORAGE TRAP. Core (RivetCore, endpoint_agent_*, rmm_* read models) writes UTC; rmm_alerts, rmm_remote_sessions, rmm_script_runs, rmm_sync_log,
 * asset_rmm_links are written with NOW() under the company zone. Convert the first, only format the second.
 *
 * audit_events is BOTH: rows written before the UTC era (AuditChain::trustedUtcEra(), the first audit_id written in UTC) are company/writer time, rows from it on
 * are UTC (MysqliDatabaseAdapter writes audit inserts under a UTC session). Use rivetAuditTime() / rivetAuditUtcSql(), never a bare rivetRmmTime(created_at, false).
 */
require_once __DIR__ . '/rivet_time.php';

/** The company time zone as an object. */
function rivetRmmTimeZone(): DateTimeZone
{
    return new DateTimeZone(rivetCompanyTimezone());
}

/** @param mixed $v @return string how rivetFormatTime() should read it */
function rivetRmmStoredAs($v, bool $utc): string
{
    return is_int($v) || (is_string($v) && preg_match('/^\d{9,11}$/', trim($v)) === 1) ? 'epoch' : ($utc ? 'utc' : 'local');
}

/** A stored value as a DateTimeImmutable in the company zone, or null. */
function rivetRmmTimeParse($v, bool $utc = true): ?DateTimeImmutable
{
    if ($v instanceof DateTimeInterface) {
        return DateTimeImmutable::createFromInterface($v)->setTimezone(rivetRmmTimeZone());
    }
    if (!is_int($v) && !is_string($v)) {
        return null;
    }
    $d = rivetTimeParse($v, rivetRmmStoredAs($v, $utc));

    return $d === null ? null : $d->setTimezone(rivetRmmTimeZone());
}

/** "2026-10-20 10:42 CDT" ($zone false drops the label; $fmt is a date() format). */
function rivetRmmTime($v, bool $utc = true, bool $zone = true, string $fmt = 'Y-m-d H:i', string $empty = ''): string
{
    if ($v instanceof DateTimeInterface) {
        $v = $v->getTimestamp();
    }
    if (!is_int($v) && !is_string($v)) {
        return $empty;
    }
    $s = rivetFormatTime($v, rivetRmmStoredAs($v, $utc), $zone, $fmt);

    return $s === '' ? $empty : $s;
}

/** Date only in the company zone ("2026-10-20"), no label. */
function rivetRmmDate($v, bool $utc = true, string $empty = ''): string
{
    return rivetRmmTime($v, $utc, false, 'Y-m-d', $empty);
}

/** A <time> element (markup): the datetime attribute is the UTC instant, the text is company time with its label. $empty is markup. */
function rivetRmmTimeTag($v, bool $utc = true, string $empty = '', string $fmt = 'Y-m-d H:i'): string
{
    $d = rivetRmmTimeParse($v, $utc);
    if ($d === null) {
        return $empty;
    }

    return '<time datetime="' . htmlspecialchars(rivetTimeIso($d->format('Y-m-d H:i:s'), 'local', $d->getTimezone()->getName()), ENT_QUOTES) . '">'
        . htmlspecialchars(rivetRmmTime($d->format('Y-m-d H:i:s'), false, true, $fmt), ENT_QUOTES) . '</time>';
}

/** A value as the zone-less text of a datetime-local input in company time ("2026-10-20T10:42"), or ''. */
function rivetRmmTimeInput($v, bool $utc = true): string
{
    $d = rivetRmmTimeParse($v, $utc);

    return $d === null ? '' : $d->format('Y-m-d\TH:i');
}

/** A datetime-local value typed in company time as an UTC instant (RFC 3339 'Z'), or null. */
function rivetRmmTimeFromInput(string $local): ?string
{
    $local = trim($local);
    if (preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(:\d{2})?$/', $local) !== 1) {
        return null;
    }
    $iso = rivetTimeIso(str_replace('T', ' ', $local), 'local');

    return $iso === '' ? null : $iso;
}

/** The first audit_id whose created_at is UTC (signed marker), or null when unknown: then every row is read as company time (the pre-UTC behaviour). */
function rivetAuditEra($mysqli): ?int
{
    try {
        return (new \RivetMSP\Audit\AuditChain($mysqli))->trustedUtcEra();
    } catch (\Throwable $e) {
        return null;
    }
}

/** audit_events.created_at of one row in the company zone ($era from rivetAuditEra()). */
function rivetAuditTime($created_at, $audit_id, ?int $era, bool $zone = true, string $fmt = 'Y-m-d H:i', string $empty = ''): string
{
    return rivetRmmTime($created_at, $era !== null && (int) $audit_id >= $era, $zone, $fmt, $empty);
}

/** audit_events.created_at as ISO 8601 with the company offset ("2026-11-23T20:19:01-06:00"), for exports; $empty when it cannot be read. */
function rivetAuditTimeIso($created_at, $audit_id, ?int $era, string $empty = ''): string
{
    $d = rivetRmmTimeParse($created_at, $era !== null && (int) $audit_id >= $era);

    return $d === null ? $empty : $d->format('c');
}

/** SQL expression giving audit_events.created_at as a UTC datetime whatever era the row belongs to (compare with UTC_TIMESTAMP()). */
function rivetAuditUtcSql(?int $era, string $col = 'created_at', string $idCol = 'audit_id'): string
{
    $conv = "COALESCE(CONVERT_TZ($col, @@session.time_zone, '+00:00'), $col)";

    return $era === null ? $conv : "IF($idCol >= " . (int) $era . ", $col, $conv)";
}

/**
 * A from/to bound typed as company-local ("2026-11-23 00:00:00") as the value to compare with audit_events.created_at: the UTC instant when the bound lies in
 * the UTC era, the same text before it (older rows are stored in company time). Needs the created_at of the first UTC row.
 */
function rivetAuditBound($mysqli, ?int $era, string $local): string
{
    if ($era === null) {
        return $local;
    }
    $res = @mysqli_query($mysqli, 'SELECT created_at FROM audit_events WHERE audit_id >= ' . (int) $era . ' ORDER BY audit_id ASC LIMIT 1');
    $first = $res ? (mysqli_fetch_row($res)[0] ?? null) : null;
    if (!is_string($first)) {
        return $local;
    }
    try {
        $utc = (new DateTimeImmutable($local, rivetRmmTimeZone()))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    } catch (\Throwable $e) {
        return $local;
    }

    return $utc >= $first ? $utc : $local;
}
