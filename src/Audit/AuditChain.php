<?php

declare(strict_types=1);

namespace RivetMSP\Audit;

use RivetMSP\Platform\PlatformSettings;

/**
 * A hash chain over audit_events, kept in this edition (RivetCore's AuditService only inserts rows): every row carries prev_hash (the
 * previous row's row_hash) and row_hash (over its own fields and prev_hash), so an edit, a deleted row or a reordering shows up as a
 * break when the chain is verified. When the install has a settings key the hash is an HMAC keyed from it, so someone who can write the
 * database but does not hold the key cannot recompute the chain.
 *
 * Sealing: rows are sealed in audit_id order, under a named lock, by AuditService (right after each event) and by the cron. A row that
 * another path inserted is sealed the next time. Retention (Core's RetentionService) may delete the OLDEST rows: that is a legitimate
 * way for the chain to lose its head and is accepted; anything else missing is a break.
 *
 * Anchors (MSP-DS-173): the last verified head is kept twice, in the database (with a keyed mac) and in config/audit_chain_head.json (0600, same
 * mac), so someone who can only write the database cannot cut the newest rows and move the head; a chain that says "plain" on an install with a
 * key is reported as a downgrade. With a key the anchors fail closed: a missing, unreadable or unsigned anchor file is a failure whatever the
 * database says (only an install with no audit rows at all is exempt; its genesis anchor is written by setup, never by the application: M4-6), a cut is accepted only when the retention window explains it, and the layout
 * (mode and the start of the keyed segment, hmac_from) comes from the SIGNED anchor, never from the database alone. After restoring a database
 * backup, to move a plain chain onto the key, or once after upgrading from 26.10.12, use reanchor() (Administration > Audit trail).
 * The whole state machine is written down in docs/AUDIT_CHAIN.md.
 *
 * Limits (honest ones): an administrator with database AND key access can rebuild the chain; the newest rows are covered only from the
 * moment they are sealed; the verifier needs the key that sealed the chain (a changed key is reported as such, not as tampering).
 */
final class AuditChain
{
    public const GENESIS = '0000000000000000000000000000000000000000000000000000000000000000';
    private const LOCK = 'rivetmsp_audit_chain';
    private const FIELDS = ['audit_id', 'event_type', 'actor_user_id', 'entity_type', 'entity_id', 'action', 'summary', 'metadata_json', 'ip_address', 'user_agent', 'request_id', 'created_at'];

    /** MSP-DS-173: the head anchor lives in a FILE (not the database) so someone who can only write the database cannot move it. */
    private string $anchorFile;
    private ?int $retentionDays;
    /** @var 'ok'|'absent'|'unreadable'|'invalid' state of the anchor file at the last readAnchor() */
    private string $anchorState = 'absent';

    public function __construct(private \mysqli $db, private ?string $key = null, ?string $anchorFile = null, ?int $retentionDays = null)
    {
        $this->key ??= self::deriveKey();
        $this->anchorFile = $anchorFile ?? (string) ($GLOBALS['config_audit_anchor_file'] ?? dirname(__DIR__, 2) . '/config/audit_chain_head.json');
        $this->retentionDays = $retentionDays;   // null: effectiveRetentionDays() when needed (explicit values are for tests)
    }

    /**
     * M3-17: the audit retention window in days, ONE function for the cron job that deletes and the verifier that explains the gap: the compliance
     * profile floor, then the SecurityBaseline floor for any value of 1 or more; 0 keeps forever (and then nothing explains a gap).
     */
    public static function retentionFromSettings(int $stored, string $profile): int
    {
        $days = class_exists(\RivetCore\Compliance\RetentionPolicy::class) ? \RivetCore\Compliance\RetentionPolicy::effectiveDays($profile, $stored) : max(0, $stored);
        if ($days >= 1 && class_exists(\RivetCore\Security\SecurityBaseline::class)) {
            $days = \RivetCore\Security\SecurityBaseline::auditRetentionDays($days);
        }

        return max(0, $days);
    }

    /** M3-17: {@see retentionFromSettings()} on what the settings row says now (read here, so web requests and cron cannot disagree). */
    public static function effectiveRetentionDays(\mysqli $db): int
    {
        $stored = 365;
        $profile = 'none';
        try {
            $r = $db->query('SELECT config_compliance_profile, config_audit_retention_days FROM settings WHERE company_id = 1');
            $row = $r ? $r->fetch_assoc() : null;
            if ($row) {
                $stored = (int) ($row['config_audit_retention_days'] ?? 365);
                $profile = (string) ($row['config_compliance_profile'] ?? 'none');
            }
        } catch (\Throwable $e) {
            // the column is not there yet (code updated, database not): the default
        }

        return self::retentionFromSettings($stored, $profile);
    }

    private function retentionDays(): int
    {
        return $this->retentionDays ??= self::effectiveRetentionDays($this->db);
    }

    /** Short fingerprint of the current key (what audit_chain_key_id holds); '' without a key. */
    private function keyId(): string
    {
        return $this->key !== null ? substr(hash('sha256', $this->key), 0, 12) : '';
    }

    /**
     * MSP-DS-173 / MRR-18: keyed signature of a head. It covers the key id (so the key id cannot be swapped in the database without the
     * signature failing), the time it was recorded (the retention test uses it), the start of the HMAC segment (re-anchored plain chains) and the
     * mode, so none of them can be changed in the database alone (M3-13).
     */
    private function headMac(int $id, string $hash, string $at, string $kid, int $from, string $mode, ?int $floorId = null, string $floorPrev = '', bool $era = false): string
    {
        // MSP-MONEY-1: a version 2 head also binds the FLOOR (the first surviving audit_id and its prev_hash), so deleting the oldest rows is a break.
        // $floorId === null is the version 1 head written before the floor existed (it still verifies; the first record() after the upgrade adds the floor).
        $data = $floorId === null ? "audit-chain-head|$id|$hash|$at|$kid|$from|$mode" : "audit-chain-head-v2|$id|$hash|$at|$kid|$from|$mode|$floorId|$floorPrev";

        if ($era) {
            $data .= '|era1';   // R6 MONEY-9: "a UTC-era marker was first written for this chain": bound into the signature, so it cannot be stripped without the key
        }

        return $this->key !== null ? hash_hmac('sha256', $data, $this->key) : hash('sha256', $data);
    }

    /**
     * @param array{0:int,1:string}|null $floor MSP-MONEY-1: [first surviving audit_id, its prev_hash]; null means the genesis floor [0, GENESIS]
     * @return array{id:int,hash:string,at:string,kid:string,from:int,mode:string,mac:string,v:int,fid:int,fprev:string}
     */
    private function signHead(int $id, string $hash, int $from, ?array $floor = null, ?string $at = null, bool $v1 = false, ?bool $era = null): array
    {
        $at ??= gmdate('c');
        $kid = $this->keyId();
        $mode = $this->key !== null ? 'hmac' : 'plain';
        $era = $this->key !== null && ($era ?? $this->eraExpectedNow());
        if ($v1) {
            // R2 MONEY: a head WITHOUT a floor (version 1): kept when the oldest row's position is not explained (see cutPlausible()), so the cut is not signed in
            return ['id' => $id, 'hash' => $hash, 'at' => $at, 'kid' => $kid, 'from' => $from, 'mode' => $mode, 'mac' => $this->headMac($id, $hash, $at, $kid, $from, $mode, null, '', $era)] + ($era ? ['era' => 1] : []);
        }
        [$fid, $fprev] = $floor ?? [0, self::GENESIS];

        return ['id' => $id, 'hash' => $hash, 'at' => $at, 'kid' => $kid, 'from' => $from, 'mode' => $mode, 'v' => 2, 'fid' => $fid, 'fprev' => $fprev, 'mac' => $this->headMac($id, $hash, $at, $kid, $from, $mode, $fid, $fprev, $era)] + ($era ? ['era' => 1] : []);
    }

    /** @param array<string,mixed> $h does this head carry a floor (version 2)? */
    private static function hasFloor(array $h): bool
    {
        return (int) ($h['v'] ?? 1) >= 2 && isset($h['fid'], $h['fprev']);
    }

    /** @param array<string,mixed> $h */
    private function headSigned(array $h): bool
    {
        if (!isset($h['id'], $h['hash'], $h['mac'], $h['at'], $h['kid'], $h['from'], $h['mode'])) {
            return false;
        }

        $floor = self::hasFloor($h);
        if ((int) ($h['v'] ?? 1) >= 2 && !$floor) {
            return false;   // claims version 2 but lost its floor
        }

        return hash_equals($this->headMac((int) $h['id'], (string) $h['hash'], (string) $h['at'], (string) $h['kid'], (int) $h['from'], (string) $h['mode'], $floor ? (int) $h['fid'] : null, $floor ? (string) $h['fprev'] : '', !empty($h['era'])), (string) $h['mac'])
            && (string) $h['kid'] === $this->keyId();
    }

    /** @return array{id:int,hash:string,at:string,kid:string,from:int,mode:string,mac:string}|null  (sets $this->anchorState) */
    private function readAnchor(): ?array
    {
        $this->anchorState = 'absent';
        if (!file_exists($this->anchorFile)) {
            return null;
        }
        $raw = is_file($this->anchorFile) ? @file_get_contents($this->anchorFile) : false;
        if ($raw === false) {
            $this->anchorState = 'unreadable';

            return null;
        }
        $a = json_decode($raw, true);
        if (!is_array($a) || !isset($a['id'], $a['hash'])) {
            $this->anchorState = 'invalid';

            return null;
        }
        $this->anchorState = 'ok';

        $head = ['id' => (int) $a['id'], 'hash' => (string) $a['hash'], 'at' => (string) ($a['at'] ?? ''), 'kid' => (string) ($a['kid'] ?? ''), 'from' => (int) ($a['from'] ?? 0), 'mode' => (string) ($a['mode'] ?? ''), 'mac' => (string) ($a['mac'] ?? '')];
        if (isset($a['v'])) {
            $head['v'] = (int) $a['v'];
        }
        if (!empty($a['era'])) {
            $head['era'] = 1;
        }
        if (isset($a['fid'], $a['fprev'])) {
            $head['fid'] = (int) $a['fid'];
            $head['fprev'] = (string) $a['fprev'];
        }

        return $head;
    }

    /** @param array{id:int,hash:string,at:string,kid:string,from:int,mode:string,mac:string} $head */
    private function writeAnchor(array $head): bool
    {
        $dir = dirname($this->anchorFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $tmp = @tempnam($dir, '.anchor.');
        if ($tmp === false) {
            return false;   // never break the audited action or the verify run; the next verify reports the missing anchor (fail closed)
        }
        $ok = @file_put_contents($tmp, json_encode($head)) !== false && @chmod($tmp, 0600) && @rename($tmp, $this->anchorFile);
        if (!$ok) {
            @unlink($tmp);
        }

        return $ok;
    }

    /** HMAC key derived from the settings key (null when the install has none: plain SHA-256 then). */
    public static function deriveKey(): ?string
    {
        $k = (string) ($GLOBALS['config_settings_enc_key'] ?? '');

        return $k === '' ? null : hash_hmac('sha256', 'rivetmsp-audit-chain-v1', $k);
    }

    /** Pure. @param array<string,mixed> $row */
    public static function rowHash(array $row, string $prevHash, ?string $key): string
    {
        $vals = [];
        foreach (self::FIELDS as $f) {
            $vals[] = $row[$f] === null ? null : (string) $row[$f];
        }
        $data = $prevHash . "\n" . json_encode($vals, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return $key !== null ? hash_hmac('sha256', $data, $key) : hash('sha256', $data);
    }

    /** Hold the chain lock around a block (insert + seal). Returns false when the lock could not be had (the caller proceeds unlocked). */
    /** R7: GET_LOCK names are server-wide: two installs (two databases) on one MariaDB server must not block each other's audit writes, so the name carries the database. */
    private ?string $lockDb = null;

    private function lockName(string $suffix = ''): string
    {
        if ($this->lockDb === null) {
            $r = $this->db->query('SELECT DATABASE()');
            $x = $r ? $r->fetch_row() : null;
            $this->lockDb = substr(md5((string) ($x[0] ?? '')), 0, 12);
        }

        return self::LOCK . $suffix . '_' . $this->lockDb;
    }

    public function lock(int $seconds = 3): bool
    {
        $r = $this->db->query("SELECT GET_LOCK('" . $this->lockName() . "', $seconds)");
        $x = $r ? $r->fetch_row() : null;

        return $x !== null && (int) $x[0] === 1;
    }

    public function unlock(): void
    {
        $this->db->query("DO RELEASE_LOCK('" . $this->lockName() . "')");
    }

    /** R4: is there a valid signed anchor file (the install is using the chain)? Used so the database switch cannot turn sealing off once it is. */
    public function hasSignedAnchor(): bool
    {
        if ($this->key === null) {
            return false;
        }
        $f = $this->readAnchor();

        return $f !== null && $this->headSigned($f) && $f['mode'] === 'hmac';
    }

    /**
     * R6: is the chain in use on this install (a valid signed anchor exists, or the install has a key and audit rows)? Then the database switch audit_chain_seal_enabled,
     * a plain row, cannot turn sealing (and the off-database copy) off: Nightly and ChainedAudit both ask this.
     */
    public function inUse(): bool
    {
        if ($this->hasSignedAnchor()) {
            return true;
        }

        return $this->key !== null && $this->hasAnyRows();
    }

    private ?string $sealBlocked = null;

    /** Why the last seal() sealed nothing (M4-6), or null. */
    public function sealBlockedReason(): ?string
    {
        return $this->sealBlocked;
    }

    /**
     * How rows are sealed now (M4-6, M4-8): on a keyed install the SIGNED anchor file decides, never the database. Rows with audit_id below `from`
     * are plain, the others keyed. With no valid signed anchor file there is no layout and nothing may be sealed (the application would otherwise
     * be a keyed-hash oracle for rows a database writer NULLed). An install without a key seals plain.
     *
     * @return array{key:?string,from:int}|null null: sealing is blocked ($this->sealBlocked says why)
     */
    private function sealLayout(): ?array
    {
        $this->sealBlocked = null;
        if ($this->key === null) {
            return ['key' => null, 'from' => PHP_INT_MAX];
        }
        $file = $this->readAnchor();
        if ($file === null) {
            $this->sealBlocked = 'The audit chain anchor file (' . basename($this->anchorFile) . ') is ' . ($this->anchorState === 'absent' ? 'missing' : $this->anchorState) . ', so new audit entries are left unsealed until an administrator sets it up (Administration > Audit trail).';

            return null;
        }
        if (!$this->headSigned($file) || $file['mode'] !== 'hmac') {
            $this->sealBlocked = 'The audit chain anchor file does not carry a valid key signature, so new audit entries are left unsealed (Administration > Audit trail).';

            return null;
        }

        return ['key' => $this->key, 'from' => $file['from']];
    }

    /**
     * Seal every unsealed row newer than the newest sealed one, oldest first. Seals nothing while the signed anchor file is missing (M4-6).
     *
     * @return list<array<string,mixed>> the rows that were sealed (with prev_hash and row_hash), for the sink
     */
    /** R5: set only by reanchor() while it seals the backlog that built up while sealing was blocked (time spent blocked is not lateness; ordering and future dates are still checked). */
    private bool $ignoreAge = false;
    /** R6: set only by reanchor() while it seals a backlog whose era nobody recorded: era 0 means every row is clock-checked. */
    private ?int $eraOverride = null;
    /** R7: set with eraOverride when the era was a guess (a backup that predates the UTC era, restored): the newest restored row may carry company time and is then not used as the ordering yardstick. */
    private bool $eraGuessed = false;

    /** R7: true when the last seal() did nothing because another connection holds the chain lock (the caller tries again on the next tick). */
    private bool $lockBusy = false;

    public function sealSkippedForLock(): bool
    {
        return $this->lockBusy;
    }

    /**
     * R7 MONEY-9: never seal without the chain lock, whoever calls. seal() reads the head and then the unsealed rows in separate statements, so a second sealer that
     * runs at the same time chains from a stale head and forks the chain for good. GET_LOCK is re-entrant on one connection: a caller that already holds the lock
     * (ChainedAudit, Nightly, reanchor) just counts up; a caller that does not gets the lock here or seals nothing.
     */
    public function seal(int $max = 2000): array
    {
        $this->lockBusy = false;
        $own = $this->lock(0);
        if (!$own) {
            $this->lockBusy = true;
            $this->lateSealed = [];

            return [];
        }
        try {
            return $this->sealLocked($max);
        } finally {
            $this->unlock();
        }
    }

    /** R7: ids up to this one were written while sealing was blocked (a Re-anchor started from it): sealing them late is not lateness. 0 when none or not signed. */
    private function backlogTo(): int
    {
        $v = PlatformSettings::get($this->db, 'audit_chain_backlog_to', '');
        if (preg_match('/^(\d{1,18})\.([0-9a-f]{64})$/', $v, $m) !== 1 || !hash_equals($this->acceptedMac('backlog|' . $m[1]), $m[2])) {
            return 0;
        }

        return (int) $m[1];
    }

    private function setBacklogTo(int $id): void
    {
        PlatformSettings::set($this->db, 'audit_chain_backlog_to', $id > 0 ? $id . '.' . $this->acceptedMac('backlog|' . $id) : '');
    }

    private function sealLocked(int $max): array
    {
        $this->ensureMode();
        $layout = $this->sealLayout();
        if ($layout === null) {
            return [];
        }
        $backlogTo = $this->backlogTo();
        $eraFrom = $this->eraOverride ?? $this->utcEraFrom();
        $res = $this->db->query('SELECT audit_id, row_hash, created_at FROM audit_events WHERE row_hash IS NOT NULL ORDER BY audit_id DESC LIMIT 1');
        $last = $res ? $res->fetch_assoc() : null;
        $prev = $last ? (string) $last['row_hash'] : self::GENESIS;
        $after = $last ? (int) $last['audit_id'] : 0;
        // R2 MONEY-9: created_at is written in the writer's session zone for rows that predate the UTC era (see MysqliDatabaseAdapter), so wall-clock
        // comparisons across rows or against NOW() are only meaningful for rows written since: those carry audit_id >= $eraFrom and are dated UTC.
        $prevAt = ($last && (int) $last['audit_id'] >= $eraFrom) ? strtotime((string) $last['created_at'] . ' UTC') : false;
        $prevId = $last ? (int) $last['audit_id'] : 0;
        if ($this->eraGuessed && $prevAt !== false && $prevAt > time() + self::SEAL_LATE_MINUTES * 60) {
            $prevAt = false;   // R7: era guessed after a restore: a sealed row that reads as 'in the future' carries company time (east of UTC), so it is no yardstick for the UTC rows after it
        }
        $res = $this->db->query("SELECT *, TIMESTAMPDIFF(MINUTE, created_at, UTC_TIMESTAMP()) AS age_min FROM audit_events WHERE row_hash IS NULL AND audit_id > $after ORDER BY audit_id ASC LIMIT " . max(1, $max));
        $sealed = [];
        $suspect = [];
        $fetched = 0;
        $aborted = false;
        while ($res && ($row = $res->fetch_assoc())) {
            $fetched++;
            // MSP-MONEY-9: every writer in the application seals its row right after inserting it (ChainedAudit); a row still unsealed after
            // SEAL_LATE_MINUTES, one dated well before the row sealed ahead of it, or one dated in the future was put into the table by something
            // else. It is sealed anyway (the chain has to move on) but reported, because the seal makes it look genuine.
            $id = (int) $row['audit_id'];
            $ageMin = (int) ($row['age_min'] ?? 0);
            $at = (int) $id >= $eraFrom ? strtotime((string) $row['created_at'] . ' UTC') : false;
            $late = false;
            if ($at !== false) {
                if (($ageMin > self::SEAL_LATE_MINUTES && !$this->ignoreAge && $id > $backlogTo) || $ageMin < -self::SEAL_LATE_MINUTES) {
                    $late = true;   // unsealed for long, or dated in the future (DB-side UTC clock)
                }
                if ($prevAt !== false && $at < $prevAt - self::SEAL_LATE_MINUTES * 60) {
                    $late = true;   // dated before the row sealed ahead of it: report that predecessor too
                    if ($prevId > 0) {
                        $suspect[$prevId] = $prevId;
                    }
                }
            }
            if ($late) {
                $suspect[$id] = $id;
                $row['sealed_late'] = true;
            }
            $prevAt = $at;
            $prevId = $id;
            unset($row['age_min']);
            $hash = self::rowHash($row, $prev, $id < $layout['from'] ? null : $layout['key']);
            $this->db->query("UPDATE audit_events SET prev_hash = '$prev', row_hash = '$hash' WHERE audit_id = " . $id . ' AND row_hash IS NULL');
            if ($this->db->affected_rows !== 1) {
                $aborted = true;
                break;   // R7: somebody else sealed (or removed) this row meanwhile: our prev is stale, stop here rather than fork the chain
            }
            $row['prev_hash'] = $prev;
            $row['row_hash'] = $hash;
            $sealed[] = $row;
            $prev = $hash;
        }
        if ($backlogTo > 0 && !$aborted && $fetched < max(1, $max)) {
            $this->setBacklogTo(0);   // the backlog the marker covered is sealed
        }
        $suspect = array_values($suspect);
        sort($suspect);
        $this->lateSealed = $suspect;
        if ($suspect !== []) {
            $this->reportLateSeal($suspect);
        }

        return $sealed;
    }

    /**
     * R2 MONEY-9: the first audit_id whose created_at is known to be UTC (every audit insert goes through MysqliDatabaseAdapter, which writes it under a
     * UTC session). Rows below it keep whatever zone their writer had and are not compared by wall clock.
     *
     * R4: the era is anchored OUTSIDE the database, in a signed file next to the chain anchor ("<anchor file>.era": {"era":N,"mac":..}, HMAC under the audit key).
     * The file is the authority; platform_settings.audit_utc_era_from ("<id>.<mac>") is only a mirror. A database writer who edits, raises, blanks or deletes the
     * mirror therefore cannot move the era: it is restored from the file and one alert is raised. The era is first fixed when the first UTC audit row is written
     * (noteUtcInsert(), independent of sealing), or here when no writer did it (rows written without the adapter). A value that is not trusted (a bad mac in
     * the file, or no file and a bad mirror) gives era 0, so EVERY row is clock-checked (stricter, never looser), and one alert is raised.
     */
    private function utcEraFrom(): int
    {
        $max = $this->maxAuditId() + 1;
        $f = $this->readEraFile();
        $v = PlatformSettings::get($this->db, 'audit_utc_era_from', '');
        if ($f['state'] === 'ok' && self::eraPlausible($f['era'], $max)) {
            if ($v === '' && (@filemtime($this->eraFile()) > time() - 120 || !$this->hasSealedRowAtOrAbove($f['era']))) {
                // R5: the file was written moments ago and the mirror is not there yet (the writer is between the file and the mirror, or its transaction rolled back): not tampering.
                // R6: also when no sealed row exists at or above the era yet: nothing was classified by the mirror, and the first audited insert's transaction can roll back
                // (taking the mirror with it) any time before the first seal, however long ago the file was written. The signed file is the authority either way.
                PlatformSettings::set($this->db, 'audit_utc_era_from', $this->signEra($f['era']));
            } elseif ($v !== $this->signEra($f['era'])) {
                // the mirror was deleted, blanked or changed (a database writer, or a restore that predates it): the file decides
                PlatformSettings::set($this->db, 'audit_utc_era_from', $this->signEra($f['era']));
                $this->raiseEraAlert('The UTC-era marker in the database was ' . ($v === '' ? 'missing' : 'changed') . ' and has been restored from the signed file next to the chain anchor. Check who can write to the database.', $v);
            }
            if ($this->key !== null && !$this->anchorCarriesEra()) {
                $this->markEraExpected();   // R6: an install that already had an era marker before the anchor learned to say so
            }

            return $f['era'];
        }
        if ($f['state'] === 'absent') {
            $trusted = $this->trustedDbEra($v, $max);
            if ($trusted !== null) {
                $this->writeEraFile($trusted);   // an install that ran R3: the signed database value becomes the off-database copy

                return $trusted;
            }
            if ($v === '' && $this->eraInitAllowed()) {
                // R5: only when nothing was ever sealed (else the era was deleted: era 0 + alert below). R6: or when the SIGNED anchor says no era marker was ever written for
                // this chain (an upgrade from a release that predates the UTC era: its sealed rows are all older than the era, and a false tamper alert on every such install is not acceptable). Nothing recorded anywhere (no UTC row went through the adapter yet): everything that exists is older than the UTC writer (era = MAX+1), except the
                // rows written in the last few minutes, which are the ones ChainedAudit is sealing right now: those are UTC already and belong to the era.
                $r = $this->db->query('SELECT MIN(audit_id) FROM audit_events WHERE row_hash IS NULL AND created_at BETWEEN (UTC_TIMESTAMP() - INTERVAL 5 MINUTE) AND (UTC_TIMESTAMP() + INTERVAL 5 MINUTE)');
                $fresh = $r ? (int) ($r->fetch_row()[0] ?? 0) : 0;
                $era = $fresh > 0 ? $fresh : $max;
                $this->writeEraFile($era);
                PlatformSettings::set($this->db, 'audit_utc_era_from', $this->signEra($era));
                error_log('AUDIT CHAIN: UTC era initialised at audit id #' . $era);

                return $era;
            }
        }
        static $logged = false;
        if (!$logged) {
            $logged = true;
            error_log('AUDIT CHAIN: the UTC-era marker is unsigned, changed or does not match its signed file; every audit entry is clock-checked until it is re-anchored (Administration > Audit trail > Re-anchor)');
        }
        $this->raiseEraAlert('The marker that says from which audit entry the timestamps are UTC is missing its signature, was changed in the database or does not match the signed file next to the chain anchor. All entries are now clock-checked (more false alerts are possible, no detection is lost). Check who can write to the database. See docs/AUDIT_CHAIN.md.', $v . '|' . $f['state']);

        return 0;
    }

    private function maxAuditId(): int
    {
        $r = $this->db->query('SELECT COALESCE(MAX(audit_id), 0) FROM audit_events');
        $x = $r ? $r->fetch_row() : null;

        return (int) ($x[0] ?? 0);
    }

    /** R6 MONEY-9: does the current signed anchor say an era marker was first written for this chain (or does the era file exist, which a head written now will say)? */
    private function eraExpectedNow(): bool
    {
        if ($this->key === null) {
            return false;
        }

        return is_file($this->eraFile()) || $this->anchorCarriesEra();
    }

    private function anchorCarriesEra(): bool
    {
        $st = $this->anchorState;
        $cur = $this->readAnchor();
        $this->anchorState = $st;

        return $cur !== null && !empty($cur['era']) && $this->headSigned($cur);
    }

    /**
     * R6 MONEY-9: may the era be initialised silently now (no marker recorded anywhere)? Yes on a brand-new chain (nothing sealed, no head), on an install without a key
     * (nothing is protected there), and when the SIGNED anchor head carries no "era expected" flag: the chain was sealed by a release that predates the UTC era, so a
     * missing marker is the upgrade path, not a deletion. A flagged anchor with the marker gone is a deletion (era 0 + alert); the flag cannot be stripped without the key.
     */
    private function eraInitAllowed(): bool
    {
        if ($this->key === null || (!$this->hasSealedRows() && !$this->hasDbHead())) {
            return true;
        }
        $st = $this->anchorState;
        $a = $this->readAnchor();
        $this->anchorState = $st;

        return $a !== null && $this->headSigned($a) && $a['mode'] === 'hmac' && empty($a['era']);
    }

    private function hasSealedRowAtOrAbove(int $id): bool
    {
        $r = $this->db->query('SELECT 1 FROM audit_events WHERE row_hash IS NOT NULL AND audit_id >= ' . $id . ' LIMIT 1');

        return $r && $r->fetch_row() !== null;
    }

    /**
     * R6 MONEY-9: re-sign the current anchor head (same id, hash, time, floor) with the "era expected" flag, once an era marker exists. Under the floor lock (a concurrent
     * storeHead() would otherwise be overwritten with an older head); when the lock cannot be had the next head written carries the flag by itself (the era file exists).
     */
    private function markEraExpected(): void
    {
        if ($this->key === null) {
            return;
        }
        try {
            $took = $this->takeFloorLock(2);
            if ($took === -1) {
                return;
            }
            try {
                $cur = $this->readAnchor();
                if ($cur === null || !$this->headSigned($cur) || $cur['mode'] !== 'hmac') {
                    return;
                }
                if (empty($cur['era'])) {
                    $floor = self::hasFloor($cur) ? [(int) $cur['fid'], (string) $cur['fprev']] : null;
                    $this->writeAnchor($this->signHead((int) $cur['id'], (string) $cur['hash'], (int) $cur['from'], $floor, (string) $cur['at'], $floor === null, true));
                }
            } finally {
                $this->dropFloorLock($took);
            }
        } catch (\Throwable $e) {
            // never stop the audited action
        }
    }

    /** The era a "<id>.<mac>" database value carries when its mac is valid and the id plausible (<= $max), else null. */
    private function trustedDbEra(string $v, int $max): ?int
    {
        if (preg_match('/^(\d{1,18})\.([0-9a-f]{64})$/', $v, $m) !== 1 || !hash_equals($this->eraMac((int) $m[1]), $m[2])) {
            return null;
        }

        return self::eraPlausible((int) $m[1], $max) ? (int) $m[1] : null;
    }

    /** An era above MAX(audit_id)+1 is implausible, except on an empty table (every row was pruned: the ids carry on from the old counter). */
    private static function eraPlausible(int $era, int $max): bool
    {
        return $era <= $max || $max <= 1;
    }

    /** One alert per distinct bad value (the key carries a short hash of it), so a new tamper value always alerts. */
    private function raiseEraAlert(string $text, string $badValue): void
    {
        try {
            \RivetMSP\Recovery\RecoveryAlerts::raise($this->db, 'audit_chain.era_invalid.' . substr(hash('sha256', $badValue), 0, 8), 'Audit trail UTC-era marker is not trusted', $text,
                'audit.chain_late_seal', ['cause' => 'era_invalid'], '/admin/audit_trail.php');
        } catch (\Throwable $e) {
            // reporting must never stop the seal
        }
    }

    private function eraFile(): string
    {
        return $this->anchorFile . '.era';
    }

    /** @return array{state:'ok'|'absent'|'invalid',era:int,raw:int} 'invalid': unreadable, malformed or a bad mac ('raw' is the number it names when it parses) */
    private function readEraFile(): array
    {
        $out = ['state' => 'absent', 'era' => 0, 'raw' => 0];
        $p = $this->eraFile();
        if (!is_file($p)) {
            return $out;
        }
        $a = json_decode((string) @file_get_contents($p), true);
        $out['state'] = 'invalid';
        if (is_array($a) && isset($a['era'], $a['mac']) && is_int($a['era']) && $a['era'] >= 1) {
            $out['raw'] = $a['era'];
            if (is_string($a['mac']) && hash_equals($this->eraMac($a['era']), $a['mac'])) {
                $out['state'] = 'ok';
                $out['era'] = $a['era'];
            }
        }

        return $out;
    }

    /** Write the era file; with $replace false only when none exists (atomic: a temp file is linked into place, so a racing writer cannot overwrite the first). */
    private function writeEraFile(int $era, bool $replace = false): bool
    {
        $dir = dirname($this->anchorFile);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $tmp = @tempnam($dir, '.era.');
        if ($tmp === false) {
            return false;
        }
        $ok = @file_put_contents($tmp, json_encode(['era' => $era, 'mac' => $this->eraMac($era)])) !== false && @chmod($tmp, 0600);
        if ($ok) {
            // R5: with $replace false only the process whose link() succeeded reports true (the loser of a race must not write its own id to the mirror)
            $ok = $replace ? @rename($tmp, $this->eraFile()) : @link($tmp, $this->eraFile());
        }
        @unlink($tmp);
        if ($ok) {
            $this->chownLikeDir($this->eraFile());   // R5: a root-run script must not leave a 0600 era file the web server user cannot read
            $this->markEraExpected();                 // R6: from now on the signed anchor says an era marker exists, so deleting it is not mistaken for an upgrade
        }

        return $ok;
    }

    /**
     * R4: called by the audit adapter right after it inserted an audit row (always under a UTC session): the first such row fixes the era, whether or not sealing
     * works (it used to be fixed inside seal(), so while the anchor was missing every reader showed UTC rows as company time). Once per process; never throws.
     */
    public static function noteUtcInsert(\mysqli $db, int $auditId): void
    {
        static $done = false;
        if ($done || $auditId < 1) {
            return;
        }
        try {
            $c = new self($db);
            $f = $c->readEraFile();
            if ($f['state'] !== 'absent') {
                $done = true;

                return;
            }
            $v = PlatformSettings::get($db, 'audit_utc_era_from', '');
            if ($v !== '') {
                // R3 install (signed mirror): the signed value becomes the off-database file right away, so the window before the first seal is closed. A value that
                // is not a valid signed one is a planted or damaged value: the seal path decides (and alerts).
                $trusted = $c->trustedDbEra($v, $c->maxAuditId() + 1);
                if ($trusted !== null) {
                    $c->writeEraFile($trusted);
                }
                $done = true;

                return;
            }
            // R5: nothing recorded anywhere is only a fresh start when nothing was ever sealed; otherwise the era was deleted (database writer, restore, host move)
            // and re-fixing it here would silently move it past forged rows. The seal path raises the alert and checks every row (era 0) until Re-anchor.
            if (!$c->eraInitAllowed()) {
                $done = true;

                return;
            }
            // the lowest UTC row written in the last minutes (a concurrent first insert may hold a lower id than ours)
            $r = $db->query('SELECT MIN(audit_id) FROM audit_events WHERE audit_id >= 1 AND created_at BETWEEN (UTC_TIMESTAMP() - INTERVAL 2 MINUTE) AND (UTC_TIMESTAMP() + INTERVAL 2 MINUTE)');
            $lo = $r ? (int) ($r->fetch_row()[0] ?? 0) : 0;
            $era = ($lo >= 1 && $lo < $auditId) ? $lo : $auditId;
            if ($c->writeEraFile($era)) {
                PlatformSettings::set($db, 'audit_utc_era_from', $c->signEra($era));
            }
            $done = true;
        } catch (\Throwable $e) {
            // auditing must never break the audited action
        }
    }

    /**
     * R3 M4: the signed UTC-era boundary (the first audit_id whose created_at is UTC), or null when it is not trusted. No side effects: the audit trail page, its
     * CSV export and the event-rule statistics use it to read each row's time in the right zone (rows below it were written in their writer's zone, i.e.
     * company time for the web and cron). R4: the signed file decides when there is one (the database mirror is ignored then), else a signed database value.
     */
    public function trustedUtcEra(): ?int
    {
        $max = $this->maxAuditId() + 1;
        $f = $this->readEraFile();
        if ($f['state'] === 'ok') {
            return self::eraPlausible($f['era'], $max) ? $f['era'] : null;
        }
        if ($f['state'] === 'invalid') {
            return null;
        }

        return $this->trustedDbEra(PlatformSettings::get($this->db, 'audit_utc_era_from', ''), $max);
    }

    /**
     * R3: Re-anchor is the administrator accepting the rows as they are, so it also re-signs the UTC-era marker. R4: it is called only after every refusal of
     * reanchor() (a refused Re-anchor changes nothing), and keeps the number the off-database file names (a changed settings key only invalidates the mac). A
     * plain-digit database value (the unsigned R2 format) is accepted only when no signed file exists, is not above MAX+1, and is logged; a missing one restarts
     * at MAX(audit_id)+1. The era alert is cleared afterwards.
     */
    private function healUtcEra(): bool
    {
        $guessed = false;
        $max = $this->maxAuditId() + 1;
        $f = $this->readEraFile();
        $v = PlatformSettings::get($this->db, 'audit_utc_era_from', '');
        if ($f['state'] === 'ok' && self::eraPlausible($f['era'], $max)) {
            $era = $f['era'];
        } elseif ($f['state'] === 'invalid' && ($tdb = $this->trustedDbEra($v, $max)) !== null) {
            $era = $tdb;   // R5: the restored database's validly signed era beats a stale or unverifiable file's raw number
        } elseif ($f['state'] === 'invalid' && $f['raw'] >= 1 && $f['raw'] <= $max) {
            $era = $f['raw'];   // the key changed (or the mac was damaged); the number is still the off-database one
        } else {
            $era = $max;
            $guessed = true;   // R6: nothing recorded this number anywhere (see reanchor(): the backlog is then clock-checked, and it is reported)
            if ($v !== '' && ctype_digit($v) && (int) $v >= 1 && (int) $v <= $max && $f['state'] === 'absent') {
                $era = (int) $v;   // R2 format
                $guessed = false;
                error_log('AUDIT CHAIN: Re-anchor accepted the unsigned UTC-era value #' . $era . ' from the database');
            } elseif ($v !== '' && preg_match('/^(\d{1,18})\.[0-9a-f]{64}$/', $v, $m) === 1 && (int) $m[1] >= 1 && (int) $m[1] <= $max && $f['state'] === 'absent') {
                $era = (int) $m[1];   // signed under a key that is no longer this one
                $guessed = false;
            }
        }
        if ($f['state'] !== 'ok' || $f['era'] !== $era) {
            $this->writeEraFile($era, true);
        }
        PlatformSettings::set($this->db, 'audit_utc_era_from', $this->signEra($era));
        try {
            $r = $this->db->query("SELECT alert_key FROM recovery_alerts WHERE alert_key LIKE 'audit\\_chain.era\\_invalid%'");
            while ($r && ($row = $r->fetch_row())) {
                \RivetMSP\Recovery\RecoveryAlerts::clear($this->db, (string) $row[0]);
            }
        } catch (\Throwable $e) {
            // the alert table may not exist yet
        }

        return $guessed;
    }

    private function eraMac(int $id): string
    {
        $data = 'audit-utc-era|' . $id;

        return $this->key !== null ? hash_hmac('sha256', $data, $this->key) : hash('sha256', $data);
    }

    private function signEra(int $id): string
    {
        return $id . '.' . $this->eraMac($id);
    }

    /** @var list<int> */
    private array $lateSealed = [];

    /** MSP-MONEY-9: the audit ids the last seal() reported as sealed long after they were written (or dated before the row ahead of them). @return list<int> */
    public function lateSealedIds(): array
    {
        return $this->lateSealed;
    }

    /** MSP-MONEY-9: minutes an audit row may stay unsealed (or be dated before the row sealed ahead of it) before sealing it is reported. */
    public const SEAL_LATE_MINUTES = 30;

    /** @param list<int> $ids */
    private function reportLateSeal(array $ids): void
    {
        try {
            $list = implode(', #', array_slice($ids, 0, 10)) . (count($ids) > 10 ? ' and ' . (count($ids) - 10) . ' more' : '');
            // R3: the key carries a random part, so a pre-planted recovery_alerts row (the ids are guessable) cannot silence it; the off-database copy is the error_log line
            error_log('AUDIT CHAIN: entries sealed late or dated out of order: #' . implode(', #', array_slice($ids, 0, 50)));
            \RivetMSP\Recovery\RecoveryAlerts::raise($this->db, 'audit_chain.sealed_late.' . min($ids) . '.' . bin2hex(random_bytes(4)), 'Audit entries sealed long after they were written',
                count($ids) . ' audit entr' . (count($ids) === 1 ? 'y' : 'ies') . " (#$list) stayed unsealed for more than " . self::SEAL_LATE_MINUTES . ' minutes or are dated before the entry sealed ahead of them, so they did not come from the application the normal way (it seals each entry as it writes it). They have now been sealed and look genuine in the chain. If the cron job was not running this is expected; otherwise check who can write to the database. See docs/AUDIT_CHAIN.md.',
                'audit.chain_late_seal', ['audit_ids' => array_slice($ids, 0, 50)], '/admin/audit_trail.php');
        } catch (\Throwable $e) {
            // reporting must never stop the seal
        }
    }

    private int $lastSealedCount = 0;

    /** How many rows the last sealForSink() sealed (the rows it returns can include unsealed ones and exclude ones already forwarded). */
    public function lastSealedCount(): int
    {
        return $this->lastSealedCount;
    }

    /**
     * M5-6: what the audit copy (AuditSink: file / syslog) should receive after a seal attempt. Sealed rows, except those already forwarded
     * unsealed. While sealing is blocked (no signed anchor: after an upgrade until the one-time step, after a restore, after a host move) the new
     * unsealed rows are forwarded as they appear, each marked sealed:false (no prev_hash/row_hash yet), and remembered by audit id
     * (platform setting audit_sink_forwarded_id) so they are not sent again when they are sealed later. Nothing is remembered while no sink is
     * configured, so switching one on later does not skip anything.
     *
     * @return list<array<string,mixed>>
     */
    public function sealForSink(int $max = 2000): array
    {
        $sealed = $this->seal($max);
        $this->lastSealedCount = count($sealed);
        if (!AuditSink::enabled($this->db)) {
            return [];   // R7: nobody reads the rows, so do not hold them in memory (a Re-anchor of a big backlog used to keep all of them)
        }
        $fwd = (int) PlatformSettings::get($this->db, 'audit_sink_forwarded_id', '0');
        if ($sealed !== []) {
            return array_values(array_filter($sealed, static fn (array $r): bool => (int) $r['audit_id'] > $fwd));
        }
        if ($this->sealBlocked === null) {
            return [];
        }
        $res = $this->db->query('SELECT * FROM audit_events WHERE row_hash IS NULL AND audit_id > ' . $fwd . ' ORDER BY audit_id ASC LIMIT ' . max(1, $max));
        $rows = [];
        while ($res && ($row = $res->fetch_assoc())) {
            $rows[] = $row;
        }
        if ($rows !== []) {
            PlatformSettings::set($this->db, 'audit_sink_forwarded_id', (string) (int) end($rows)['audit_id']);
        }

        return $rows;
    }

    /** Record how the chain is keyed the first time it is used (mirror only; M4-6: this NEVER writes an anchor, whatever the database says). */
    private function ensureMode(): void
    {
        if (PlatformSettings::get($this->db, 'audit_chain_mode', '') === '') {
            PlatformSettings::set($this->db, 'audit_chain_mode', $this->key !== null ? 'hmac' : 'plain');
            PlatformSettings::set($this->db, 'audit_chain_key_id', $this->keyId());
        }
    }

    /** A keyed install with entries but no anchor file: the one-time setup on Administration > Audit trail is outstanding (never done, or the file was removed). */
    public function needsAnchorSetup(): bool
    {
        if ($this->key === null) {
            return false;
        }
        $this->readAnchor();

        return $this->anchorState === 'absent' && $this->hasAnyRows();
    }

    private function hasAnyRows(): bool
    {
        $r = $this->db->query('SELECT 1 FROM audit_events LIMIT 1');

        return $r && $r->fetch_row() !== null;
    }

    /**
     * M4-6: the genesis anchor of a FRESH install, written by setup (setup/index.php, scripts/setup_cli.php) and nothing else. It refuses unless
     * the install has a key, no audit row exists and there is no anchor file, so it cannot be used to re-key rows that exist.
     *
     * @return array{ok:bool,message:string}
     */
    public function startFreshChain(): array
    {
        if ($this->key === null) {
            return ['ok' => true, 'message' => 'No settings key: the audit chain is unkeyed and needs no anchor.'];
        }
        if ($this->hasAnyRows()) {
            return ['ok' => false, 'message' => 'The audit trail already has entries; a new chain can only be started by an administrator on Administration > Audit trail.'];
        }
        $this->readAnchor();
        if ($this->anchorState !== 'absent') {
            return ['ok' => false, 'message' => 'An anchor file already exists.'];
        }
        if (!$this->writeAnchor($this->signHead(0, self::GENESIS, 0))) {
            return ['ok' => false, 'message' => $this->anchorWriteProblem()];
        }
        $this->chownLikeDir();
        PlatformSettings::set($this->db, 'audit_chain_mode', 'hmac');
        PlatformSettings::set($this->db, 'audit_chain_key_id', $this->keyId());
        PlatformSettings::set($this->db, 'audit_chain_hmac_from', '0');

        return ['ok' => true, 'message' => 'Audit chain anchor (genesis) written.'];
    }

    /** @param array{id:int,hash:string,from:int} $a is this the genesis anchor setup writes (id 0, the zero hash, keyed segment from 0)? */
    private static function isGenesis(array $a): bool
    {
        return (int) $a['id'] === 0 && (string) $a['hash'] === self::GENESIS && (int) $a['from'] === 0;
    }

    /**
     * M5-5: after a restore replaced the database, the genesis anchor that setup wrote (signed with a placeholder key) no longer describes anything.
     * Rename it to <file>.pre-restore-<timestamp> so the state is plainly "anchor missing, use Re-anchor". Only a genesis anchor is moved; any other
     * anchor (or a symlink) is left alone.
     *
     * @return string|null the new name, or null when nothing was moved
     */
    public static function setGenesisAnchorAside(?string $anchorFile = null): ?string
    {
        $f = $anchorFile ?? (string) ($GLOBALS['config_audit_anchor_file'] ?? dirname(__DIR__, 2) . '/config/audit_chain_head.json');
        if (is_link($f) || !is_file($f)) {
            return null;
        }
        $a = json_decode((string) @file_get_contents($f), true);
        if (!is_array($a) || !isset($a['id'], $a['hash']) || !self::isGenesis(['id' => (int) $a['id'], 'hash' => (string) $a['hash'], 'from' => (int) ($a['from'] ?? 0)])) {
            return null;
        }
        $to = $f . '.pre-restore-' . gmdate('YmdHis');
        for ($i = 1; file_exists($to); $i++) {
            $to = $f . '.pre-restore-' . gmdate('YmdHis') . '-' . $i;
        }

        $moved = @rename($f, $to) ? $to : null;
        if ($moved !== null && is_file($f . '.era') && !is_link($f . '.era')) {
            @rename($f . '.era', $to . '.era');   // R5: the setup-time era file goes with it (restore.sh does the same): it describes the replaced database
        }

        return $moved;
    }

    /** A root-run setup must not leave a 0600 file the web server user cannot read. */
    private function chownLikeDir(?string $file = null): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            $d = dirname($this->anchorFile);
            $file ??= $this->anchorFile;
            @chown($file, (int) @fileowner($d));
            @chgrp($file, (int) @filegroup($d));
        }
    }

    /** Entries the last verify recorded as checked (a database hint only: it makes an emptied audit trail look like history, never the reverse). */
    private function lastVerifyChecked(): int
    {
        $l = json_decode(PlatformSettings::get($this->db, 'audit_chain_last_verify', ''), true);

        return is_array($l) ? (int) ($l['checked'] ?? 0) : 0;
    }

    private function hasDbHead(): bool
    {
        $h = json_decode(PlatformSettings::get($this->db, 'audit_chain_head', ''), true);

        return is_array($h) && isset($h['id'], $h['hash']);
    }

    private function hasSealedRows(): bool
    {
        $r = $this->db->query('SELECT 1 FROM audit_events WHERE row_hash IS NOT NULL LIMIT 1');

        return $r && $r->fetch_row() !== null;
    }

    /**
     * Walk the sealed rows in order and check every link and every hash (no anchors).
     *
     * $mode 'plain': every row plain. 'hmac': rows with audit_id below $from plain, the others keyed. 'detect' (re-anchor without a signed
     * anchor): plain rows first, keyed rows after, the boundary is reported in plain_seen / boundary (M3-12); a plain row after a keyed one is refused.
     *
     * @param array<string,mixed> $out
     * @return array<string,mixed> $out, with status 'broken' on the first bad row
     */
    private function walk(array $out, string $mode, int $from): array
    {
        $prev = null;
        $afterId = -9223372036854775807;   // R6 MONEY-9: below every id (audit_id is a signed int): a forged sealed-looking row at id 0 or below is walked (and breaks the chain), not skipped
        $first = true;
        $seenKeyed = false;
        while (true) {
            $res = $this->db->query("SELECT * FROM audit_events WHERE row_hash IS NOT NULL AND audit_id > $afterId ORDER BY audit_id ASC LIMIT 2000");
            $n = 0;
            while ($res && ($row = $res->fetch_assoc())) {
                $n++;
                $id = (int) $row['audit_id'];
                $afterId = $id;
                if ($first) {
                    $out['first_id'] = $id;
                    $out['first_prev'] = (string) $row['prev_hash'];
                    $first = false;       // the oldest surviving row is the trust start: retention may have removed what came before it
                } elseif ($row['prev_hash'] !== $prev) {
                    return $this->broken($out, $id, 'its prev_hash does not match the row before it (a row was removed, inserted or reordered)');
                }
                if ($mode === 'detect') {
                    $plainOk = self::rowHash($row, (string) $row['prev_hash'], null) === $row['row_hash'];
                    $keyedOk = !$plainOk && $this->key !== null && self::rowHash($row, (string) $row['prev_hash'], $this->key) === $row['row_hash'];
                    if ($plainOk && $seenKeyed) {
                        return $this->broken($out, $id, 'it is hashed without the key although rows before it are keyed (the chain was rehashed)');
                    }
                    if (!$plainOk && !$keyedOk) {
                        return $this->broken($out, $id, 'its contents no longer match its hash (the row was edited)');
                    }
                    if ($plainOk) {
                        $out['plain_seen'] = true;
                    } elseif (!$seenKeyed) {
                        $seenKeyed = true;
                        $out['boundary'] = $id;
                    }
                } else {
                    // rows before a re-anchored plain chain's keyed segment were sealed unkeyed; the first keyed row's prev_hash binds them
                    $rowKey = ($mode === 'plain' || $id < $from) ? null : $this->key;
                    if (self::rowHash($row, (string) $row['prev_hash'], $rowKey) !== $row['row_hash']) {
                        return $this->broken($out, $id, 'its contents no longer match its hash (the row was edited)');
                    }
                }
                $prev = (string) $row['row_hash'];
                $out['checked']++;
                $out['head_id'] = $id;
                $out['head_hash'] = $prev;
            }
            if ($n === 0) {
                break;
            }
        }

        return $out;
    }

    /**
     * True when rows up to a head recorded at $at may legitimately be gone: retention is on and the head is older than its window (M3-10: this is
     * the ONLY thing that explains a cut; "the surviving row follows the head's hash" is true of any DELETE audit_id <= N).
     */
    private function retentionExplains(string $at): bool
    {
        $t = strtotime($at);
        $days = $this->retentionDays();

        return $days > 0 && $t !== false && $t < time() - $days * 86400;
    }

    /** @param array<string,mixed> $out @return array<string,mixed> */
    private function failClosed(array $out, string $why, string $cause = ''): array
    {
        $out['status'] = 'broken';
        $out['reason'] = $why;
        $out['cause'] = $cause;

        return $out;
    }

    /**
     * Does one anchor agree with the rows that survive?
     *
     * MSP-MONEY-1: an anchor that carries a floor (version 2) needs no retention clause at all: the rows older than the head are legitimately gone
     * only when the SIGNED floor says the chain now starts after the head ($an['fid'] > the head id); the walk already checked the oldest survivor
     * against the floor. Only a version 1 anchor (written before the floor existed) still falls back to the retention window.
     *
     * @param array<string,mixed> $out
     * @param array{id:int,hash:string,at:string,where:string,fid:?int,fprev:string} $an
     * @return array<string,mixed>|null a broken result, or null when the anchor is consistent
     */
    private function checkAnchor(array $out, array $an): ?array
    {
        $sid = $an['id'];
        $floored = $an['fid'] !== null;
        if ($out['checked'] === 0) {
            if ($sid > 0 && ($floored ? !((int) $an['fid'] > $sid && (string) $an['fprev'] === self::GENESIS) : !$this->retentionExplains($an['at']))) {
                // MRR-19: every sealed row is gone. Only the signed floor (retention emptied the trail: the chain restarts after the head) or, for an
                // old head, the retention window explains it.
                return $this->broken($out, $sid, 'every sealed row up to ' . $an['where'] . ' is gone and ' . ($floored ? 'the signed floor does not say they were pruned' : 'the retention period does not explain it') . ' (the audit trail was wiped)');
            }

            return null;
        }
        if ($sid >= (int) $out['first_id']) {
            $r = $this->db->query("SELECT row_hash FROM audit_events WHERE audit_id = $sid");
            $x = $r ? $r->fetch_row() : null;
            if (!$x) {
                return $this->broken($out, $sid, $an['where'] . ' is gone (rows were deleted)');
            }
            if ((string) $x[0] !== $an['hash']) {
                return $this->broken($out, $sid, $an['where'] . ' now has a different hash');
            }
        } elseif (!($sid === 0 && (string) $out['first_prev'] === self::GENESIS) && !($floored ? (int) $an['fid'] > $sid : $this->retentionExplains($an['at']))) {   // the genesis anchor is satisfied by the chain's true first row
            // M3-10: the head is older than the oldest surviving row and nothing signed explains that, whether or not the surviving row follows
            // the head's hash (DELETE audit_id <= N leaves exactly that)
            return $this->broken($out, $sid, 'the rows up to ' . $an['where'] . ' are gone and ' . ($floored ? 'the signed floor does not say they were pruned' : 'the retention period does not explain it') . ' (the oldest rows were removed)');
        }

        return null;
    }

    /** MSP-MONEY-1: the floor (first surviving sealed row id and its prev_hash) as the rows are now; genesis when no row is sealed. @return array{0:int,1:string} */
    private function oldestSealedFloor(): array
    {
        $r = $this->db->query('SELECT audit_id, prev_hash FROM audit_events WHERE row_hash IS NOT NULL ORDER BY audit_id ASC LIMIT 1');
        $x = $r ? $r->fetch_assoc() : null;

        return $x ? [(int) $x['audit_id'], (string) $x['prev_hash']] : [0, self::GENESIS];
    }

    /** R2 MONEY: the prune-pending marker, signed over the planned last-deleted row so the database alone cannot forge or reuse it. */
    private function pendingRecord(int $boundaryId, string $boundaryHash, int $oldFloorId): string
    {
        $at = gmdate('c');
        $mac = $this->pendingMac($boundaryId, $boundaryHash, $oldFloorId, $at);

        return (string) json_encode(['at' => $at, 'bid' => $boundaryId, 'bh' => $boundaryHash, 'old' => $oldFloorId, 'mac' => $mac]);
    }

    private function pendingMac(int $bid, string $bh, int $old, string $at): string
    {
        $data = "audit-prune-pending|$bid|$bh|$old|$at|" . $this->keyId();

        return $this->key !== null ? hash_hmac('sha256', $data, $this->key) : hash('sha256', $data);
    }

    /**
     * Is the (genuinely signed) prune marker the explanation for the oldest surviving row? Requires a keyed install: without a key a database writer can
     * compute the plain mac, so nothing is explained away. The row must follow exactly the boundary row the marker planned to delete.
     *
     * @param array<string,mixed>|null $floorFile
     */
    private function pendingPruneExplains(int $firstId, string $firstPrev, ?array $floorFile): bool
    {
        if ($this->key === null) {
            return false;
        }
        $m = json_decode(PlatformSettings::get($this->db, 'audit_chain_prune_pending', ''), true);
        if (!is_array($m) || !isset($m['bid'], $m['bh'], $m['old'], $m['at'], $m['mac'])) {
            return false;
        }
        if (!hash_equals($this->pendingMac((int) $m['bid'], (string) $m['bh'], (int) $m['old'], (string) $m['at']), (string) $m['mac'])) {
            return false;
        }

        return $firstPrev === (string) $m['bh'] && $firstId > (int) $m['bid'];
    }

    /**
     * R2 MONEY: could the oldest surviving sealed row be where it is because of ordinary retention (or because the chain starts there)? True when it
     * links to genesis, or when retention is on and that row is about as old as the horizon (a prune leaves the oldest row just inside it; 3 days of
     * slack cover prune cadence and zone differences). Entries a few minutes old at retention 365 are not explained by any prune.
     *
     * @param array{0:int,1:string} $floor oldestSealedFloor()
     */
    private function cutPlausible(array $floor): bool
    {
        if ($floor[0] === 0 || $floor[1] === self::GENESIS) {
            return true;
        }
        $days = $this->retentionDays();
        if ($days < 1) {
            return false;
        }
        $r = $this->db->query('SELECT created_at FROM audit_events WHERE audit_id = ' . (int) $floor[0]);
        $x = $r ? $r->fetch_row() : null;
        $t = $x ? strtotime((string) $x[0] . ' UTC') : false;

        return $t !== false && $t <= time() - max(0, $days - 3) * 86400;
    }

    private bool $floorHeld = false;

    /** MSP-MONEY-1: the lock that serialises everything that writes the floor (prune, record, re-anchor). 1 = taken now, 0 = this object already holds it, -1 = could not be had. */
    private function takeFloorLock(int $seconds): int
    {
        if ($this->floorHeld) {
            return 0;
        }
        $r = $this->db->query("SELECT GET_LOCK('" . $this->lockName('_floor') . "', $seconds)");
        $x = $r ? $r->fetch_row() : null;
        if ($x !== null && (int) $x[0] === 1) {
            $this->floorHeld = true;

            return 1;
        }

        return -1;
    }

    private function dropFloorLock(int $took): void
    {
        if ($took === 1) {
            $this->floorHeld = false;
            $this->db->query("DO RELEASE_LOCK('" . $this->lockName('_floor') . "')");
        }
    }

    /**
     * Walk the sealed rows in order, check every link and every hash, then the anchors.
     *
     * @return array{status:'ok'|'broken'|'empty'|'key_unavailable'|'key_changed',checked:int,unsealed:int,late_unsealed:int,broken_at:?int,reason:string,head_id:?int,head_hash:?string,first_id:?int,cause:string}
     */
    public function verify(): array
    {
        $r = $this->verifyOnce();
        if ($r['status'] === 'broken' && in_array($r['cause'] ?? '', ['floor_mismatch', 'floor_stale'], true) && !$this->floorHeld) {
            // a retention prune that is running right now has deleted rows and not yet moved the floor: wait for it, then look again
            $took = $this->takeFloorLock(30);
            if ($took === 1) {
                try {
                    $r = $this->verifyOnce();
                } finally {
                    $this->dropFloorLock($took);
                }
            }
        }

        return $r;
    }

    /** @return array<string,mixed> {@see verify()} */
    private function verifyOnce(): array
    {
        $out = ['status' => 'ok', 'checked' => 0, 'unsealed' => 0, 'late_unsealed' => 0, 'broken_at' => null, 'reason' => '', 'head_id' => null, 'head_hash' => null, 'first_id' => null, 'first_prev' => null, 'cause' => ''];
        $mode = PlatformSettings::get($this->db, 'audit_chain_mode', '');
        $keyId = PlatformSettings::get($this->db, 'audit_chain_key_id', '');
        $dbFrom = (int) PlatformSettings::get($this->db, 'audit_chain_hmac_from', '0');
        $dbHead = json_decode(PlatformSettings::get($this->db, 'audit_chain_head', ''), true);
        $dbHead = is_array($dbHead) && isset($dbHead['id'], $dbHead['hash']) ? $dbHead : null;
        $file = $this->readAnchor();
        $fileState = $this->anchorState;

        if ($mode === 'hmac') {
            if ($this->key === null) {
                $out['status'] = 'key_unavailable';
                $out['reason'] = 'The chain was sealed with the settings key and this install has none now.';

                return $out;
            }
            if ($keyId !== '' && $keyId !== $this->keyId()) {
                // MRR-18: audit_chain_key_id lives in the database, so it is not evidence of a key change. If the install's key still verifies
                // a signed head, the key did not change and the stored id was edited.
                // M5-5: the setup genesis anchor (id 0) proves nothing about a chain that was sealed later (a restore leaves it behind), so it is no evidence either way.
                if (($file !== null && !self::isGenesis($file) && $this->headSigned($file)) || ($dbHead !== null && $this->headSigned($dbHead))) {
                    return $this->failClosed($out, 'The stored key id was changed in the database, but the settings key still verifies the signed chain head: this is tampering, not a key change.');
                }
                $out['status'] = 'key_changed';
                $out['reason'] = 'The settings key is not the one that sealed the chain; restore the old key to verify it.';

                return $out;
            }
        }
        // MSP-DS-173: the chain mode is not a trust anchor. An install that holds a key seals with HMAC, so a database that says "plain" is
        // a downgrade (someone could rehash edited rows with unkeyed SHA-256) or a chain that was never keyed; either way it is reported.
        if ($mode === 'plain' && $this->key !== null) {
            return $this->failClosed($out, 'The chain is recorded as unkeyed (plain SHA-256) although this install has a settings key; a downgrade would let edited rows be rehashed without the key. If the chain really was sealed before the key existed, use Re-anchor on Administration > Audit trail.');
        }

        $from = $dbFrom;
        if ($this->key !== null) {
            // M3-11/M3-13: with a key the SIGNED anchor file is the root of trust, whatever the database says. No file, no trust: the only
            // exemption is an install that has never sealed a row (nothing to protect yet; its first seal writes the genesis anchor).
            if ($file === null) {
                if ($fileState === 'absent') {
                    // M4-6: "never sealed" is not decided from sealed rows or settings: ANY audit row, a database head, or a last-verify record that
                    // checked entries means the install has history. Only a brand-new install (setup writes its genesis anchor) is exempt.
                    if ($this->hasAnyRows() || $dbHead !== null || $this->lastVerifyChecked() > 0) {
                        return $this->failClosed($out, 'The audit chain anchor file (' . basename($this->anchorFile) . ') is missing although this install has a key and ' . ($this->hasSealedRows() ? 'sealed audit entries' : ($this->hasAnyRows() ? 'audit entries that were never sealed' : 'a record of earlier checks')) . ', so the newest entries cannot be shown to be complete. If you just upgraded from an earlier version, use "Set up the anchor (one time)" on Administration > Audit trail; after restoring a backup or moving the install, use Re-anchor. If neither applies, treat this as tampering.', 'anchor_missing');
                    }
                } else {
                    return $this->failClosed($out, 'The audit chain anchor file (' . basename($this->anchorFile) . ') is ' . ($fileState === 'invalid' ? 'not a valid anchor' : 'unreadable') . ' although this install has a key and a chain that was verified before, so the newest rows cannot be shown to be complete. If you restored a backup or upgraded, use Re-anchor on Administration > Audit trail.');
                }
            } else {
                if (!$this->headSigned($file) || $file['mode'] !== 'hmac') {
                    if (self::isGenesis($file) && $this->hasAnyRows()) {
                        // M5-5: the genesis anchor setup wrote with a placeholder key, left behind when a backup replaced the database: a restore, not tampering.
                        return $this->failClosed($out, 'The audit chain anchor file (' . basename($this->anchorFile) . ') is the one setup wrote before this database was restored from a backup, and the entries now in the database were sealed under a different key. This is the state after a restore: use Re-anchor on Administration > Audit trail (needs the key that sealed the backup; if the key differs, restore it first).', 'anchor_missing');
                    }
                    return $this->failClosed($out, 'The audit chain anchor file (' . basename($this->anchorFile) . ') does not carry a valid key signature.');
                }
                if ($file['from'] !== $dbFrom) {
                    return $this->failClosed($out, 'The start of the keyed segment recorded in the database does not match the signed chain head (the re-anchor setting was changed).');
                }
                $from = $file['from'];   // the layout comes from the signed anchor, never from the database alone
            }
        } elseif ($file === null && $fileState !== 'absent') {
            return $this->failClosed($out, 'The audit chain anchor file (' . basename($this->anchorFile) . ') cannot be read.');
        }

        $out = $this->walk($out, $this->key !== null ? 'hmac' : ($mode === '' ? 'plain' : $mode), $from);
        if ($out['status'] === 'broken') {
            return $out;
        }
        if ($out['checked'] === 0) {
            $out['status'] = 'empty';
        }

        // MSP-MONEY-1: the signed floor. The oldest surviving sealed row must be at or after the floor id and carry the floor's prev_hash: deleting the
        // oldest rows (whatever retention says, with the anchor row still present) changes both. Only RetentionService's wrapper (prune()) moves it.
        $floorFile = ($file !== null && self::hasFloor($file)) ? $file : null;
        if ($floorFile !== null && $out['checked'] > 0 && ((int) $out['first_id'] < (int) $floorFile['fid'] || (string) $out['first_prev'] !== (string) $floorFile['fprev'])) {
            // R2 MONEY: floor_stale ("a benign prune did not finish moving the floor; Re-anchor") is chosen only when the prune marker is SIGNED (keyed mac over
            // the planned last-deleted row) and the oldest surviving row follows exactly that row. A database writer cannot forge the mac without the key, so a
            // truncation can no longer be relabelled as a failed prune.
            $pending = $this->pendingPruneExplains((int) $out['first_id'], (string) $out['first_prev'], $floorFile);
            $bad = $this->broken($out, (int) $out['first_id'], $pending
                ? 'a retention prune removed old entries but the signed floor was not moved (the floor write failed); check the audit log that the prune ran, then use Re-anchor on Administration > Audit trail'
                : 'the oldest surviving entry is not the first one the signed chain floor recorded (the oldest entries were deleted). Do not use Re-anchor to clear this unless you know the deletion was expected');
            $bad['cause'] = $pending ? 'floor_stale' : 'floor_mismatch';

            return $bad;
        }

        // Anchors: the FILE is compared with the rows first (M3-15), so stripping the database head's signature cannot turn "rows were
        // deleted" into "predates signing"; then the database head (signed, same segment start, same comparison).
        if ($file !== null) {
            $bad = $this->checkAnchor($out, ['id' => $file['id'], 'hash' => $file['hash'], 'at' => $file['at'], 'where' => 'the row the anchor file recorded', 'fid' => self::hasFloor($file) ? (int) $file['fid'] : null, 'fprev' => self::hasFloor($file) ? (string) $file['fprev'] : '']);
            if ($bad !== null) {
                return $bad;
            }
        }
        if ($dbHead !== null) {
            if ($this->key !== null) {
                if (!isset($dbHead['mac'])) {
                    return $this->failClosed($out, 'The stored audit chain head carries no key signature (it was rewritten in the database, or it predates signing: use Re-anchor on Administration > Audit trail).');
                }
                if (!$this->headSigned($dbHead) || (string) $dbHead['mode'] !== 'hmac') {
                    return $this->failClosed($out, 'The stored audit chain head does not carry a valid key signature (it was edited in the database).');
                }
                if ((int) $dbHead['from'] !== $from) {
                    return $this->failClosed($out, 'The start of the keyed segment recorded in the database does not match the signed chain head (the re-anchor setting was changed).');
                }
            }
            $bad = $this->checkAnchor($out, ['id' => (int) $dbHead['id'], 'hash' => (string) $dbHead['hash'], 'at' => (string) ($dbHead['at'] ?? ''), 'where' => 'a row that was verified earlier', 'fid' => $floorFile !== null ? (int) $floorFile['fid'] : (self::hasFloor($dbHead) ? (int) $dbHead['fid'] : null), 'fprev' => $floorFile !== null ? (string) $floorFile['fprev'] : (self::hasFloor($dbHead) ? (string) $dbHead['fprev'] : '')]);
            if ($bad !== null) {
                return $bad;
            }
        }
        $r = $this->db->query('SELECT COUNT(*) FROM audit_events WHERE row_hash IS NULL AND audit_id > ' . (int) $out['head_id']);
        $x = $r ? $r->fetch_row() : null;
        $out['unsealed'] = $x ? (int) $x[0] : 0;
        // R5 MONEY-9: an unsealed row at or below the newest sealed id (any id gap, a negative id, an id below 1) is never reached by seal() (it only takes ids above the
        // head) and walk() only reads sealed rows: it would sit in the table and on the audit page looking like a normal entry. Count it, list it and say so.
        $below = 'row_hash IS NULL AND (audit_id < ' . (int) ($out['head_id'] ?? 0) . ' OR audit_id < 1)';
        $acceptedState = $this->acceptedState();   // R6: rows an administrator accepted at a Re-anchor (signed list); R7: bound to their content
        if ($acceptedState['changed'] !== []) {
            return $this->broken($out, min($acceptedState['changed']), 'an entry an administrator accepted at a Re-anchor (unsealed, below the chain head) was changed or removed afterwards (accepted entries: #' . implode(', #', array_slice($acceptedState['changed'], 0, 10)) . ')');
        }
        $accepted = $acceptedState['ok'];
        $skip = $accepted === [] ? '' : ' AND audit_id NOT IN (' . implode(',', array_map('intval', $accepted)) . ')';
        $r = $this->db->query("SELECT COUNT(*), MIN(audit_id) FROM audit_events WHERE $below$skip");
        $x = $r ? $r->fetch_row() : null;
        $out['late_unsealed'] = $x ? (int) $x[0] : 0;
        if ($out['late_unsealed'] > 0) {
            $ids = [];
            $r = $this->db->query("SELECT audit_id FROM audit_events WHERE $below$skip ORDER BY audit_id ASC LIMIT 10");
            while ($r && ($y = $r->fetch_row())) {
                $ids[] = '#' . (int) $y[0];
            }
            $out['status'] = 'unsealed_below_head';
            $out['reason'] = $out['late_unsealed'] . ' audit entr' . ($out['late_unsealed'] === 1 ? 'y' : 'ies') . ' (' . implode(', ', $ids) . ($out['late_unsealed'] > count($ids) ? ' ...' : '') . ') carry an id at or below the newest sealed entry (or below 1) and were never sealed, so the chain cannot vouch for them. The application does not normally write entries like that (an audit write by a path that does not take the chain lock, racing a sealing write, can leave one behind: rare, but it happens). Check who can write to the database; if the entries are expected, Re-anchor on Administration > Audit trail accepts them as they are and records which.';
        }
        // R2 MONEY: a floorless (version 1) anchor and an oldest row retention cannot explain: warn (the first record() will not adopt it as the floor)
        if ($file !== null && !self::hasFloor($file) && $out['checked'] > 0 && !$this->cutPlausible([(int) $out['first_id'], (string) $out['first_prev']])) {
            $out['warning'] = 'unexplained_cut';
            $out['warning_text'] = 'The oldest audit entry (#' . (int) $out['first_id'] . ') does not start the chain and its age is not explained by the retention period. It was not adopted as the signed floor. This is also what a long quiet spell (a shutdown, the audit module switched off for a while) or a raised retention period looks like. If you know why the oldest entries are missing, use Re-anchor on Administration > Audit trail to accept them as they are; if you do not, check who can write to the database.';
        }

        return $out;
    }

    /** Remember a successful verification (head and time) and the result, for the page and the next run. @param array<string,mixed> $result */
    public function record(array $result): void
    {
        if (in_array($result['status'], ['ok', 'unsealed_below_head'], true) && $result['head_id'] !== null) {
            $this->storeHead((int) $result['head_id'], (string) $result['head_hash'], (int) PlatformSettings::get($this->db, 'audit_chain_hmac_from', '0'));
        }
        PlatformSettings::set($this->db, 'audit_chain_last_verify', json_encode(['at' => gmdate('Y-m-d H:i:s'), 'status' => $result['status'], 'checked' => $result['checked'], 'broken_at' => $result['broken_at'], 'reason' => $result['reason'], 'unsealed' => $result['unsealed'], 'cause' => (string) ($result['cause'] ?? ''), 'warning' => (string) ($result['warning_text'] ?? '')]));
    }

    /** The file first (it is the trusted copy), then the database mirror; false when the file could not be written. */
    private function storeHead(int $id, string $hash, int $from): bool
    {
        $took = $this->takeFloorLock(30);
        if ($took === -1) {
            return false;   // a prune is moving the floor; the head stays as it was and the next verify records it
        }
        try {
            // MSP-MONEY-1: the floor is carried from the signed anchor file; only a head without one (written before the floor existed, or none at all)
            // takes it from the rows as they are now (trust on first use: the first verify() after the upgrade).
            $cur = $this->readAnchor();
            $v1 = false;
            if ($cur !== null && self::hasFloor($cur) && $this->headSigned($cur)) {
                $floor = [(int) $cur['fid'], (string) $cur['fprev']];
            } else {
                $floor = $this->oldestSealedFloor();
                // R2 MONEY: trust on first use only when the oldest row's position is plausible; an existing floorless head stays floorless otherwise
                $v1 = $cur !== null && $this->headSigned($cur) && !$this->cutPlausible($floor);
            }
            $head = $this->signHead($id, $hash, $from, $floor, null, $v1);
            $ok = $this->writeAnchor($head);   // MSP-DS-173
            PlatformSettings::set($this->db, 'audit_chain_head', json_encode($head));
        } finally {
            $this->dropFloorLock($took);
        }

        return $ok;
    }

    /**
     * MSP-MONEY-1: run the retention prune of the audit trail and move the signed floor with it. The ONLY writer that advances the floor.
     * $prune receives the audit horizon in days (0 = leave the audit trail alone) and returns RetentionService::prune()'s per-table counts.
     * Under the floor lock it (1) verifies the chain, and prunes the audit trail only when it is intact (a broken trail is never "cleaned"),
     * (2) remembers the last sealed rows inside the cut-off window, (3) lets the prune run, (4) checks the new oldest sealed row follows one of
     * the rows that were just deleted (the prune cut a contiguous prefix; this is not "whatever the oldest row is now"), (5) writes the new
     * floor to the signed anchor file, then the database mirror. When (4) or (5) fails the marker audit_chain_prune_pending stays and verify()
     * reports floor_stale (fail closed) until an administrator re-anchors.
     *
     * @param callable(int):array<string,int> $prune
     * @return array{pruned:array<string,int>,audit:string}
     */
    public function pruneWithFloor(callable $prune, int $retentionDays): array
    {
        if ($retentionDays < 1) {
            return ['pruned' => $prune(0), 'audit' => 'kept (retention 0 keeps the audit trail forever)'];
        }
        // The cron job calls this on every tick and verify() walks the whole chain: look at the audit trail at most once a day, and only when it holds
        // rows past the horizon at all. The other tables are pruned on every call as before.
        $today = gmdate('Y-m-d');
        // R4: rows are dated in two zones. From the signed UTC era on created_at is UTC; rows below it were written in the company zone of this (web/cron)
        // session, so they are compared with NOW(). Without a trusted era every row must be old by BOTH readings (the one that keeps more).
        $era = $this->trustedUtcEra();
        $days = (int) $retentionDays;
        if ($days >= 1 && class_exists(\RivetCore\Security\SecurityBaseline::class)) {
            $days = \RivetCore\Security\SecurityBaseline::auditRetentionDays($days);   // the 90-day floor holds here too (the service used to apply it)
        }
        $oldUtc = "created_at < (UTC_TIMESTAMP() - INTERVAL $days DAY)";
        $oldLocal = "created_at < (NOW() - INTERVAL $days DAY)";
        $isOld = $era === null ? "($oldUtc AND $oldLocal)" : "((audit_id >= " . (int) $era . " AND $oldUtc) OR (audit_id < " . (int) $era . " AND $oldUtc AND $oldLocal))";   // R5: rows below the era were written in an unknown zone: old only when BOTH readings agree
        $r = $this->db->query("SELECT 1 FROM audit_events WHERE $isOld LIMIT 1");
        if (!$r || $r->fetch_row() === null) {
            return ['pruned' => $prune(0), 'audit' => 'nothing past the horizon'];
        }
        if (PlatformSettings::get($this->db, 'audit_prune_last_day', '') === $today) {
            return ['pruned' => $prune(0), 'audit' => 'already pruned today'];
        }
        $took = $this->takeFloorLock(60);
        if ($took === -1) {
            return ['pruned' => $prune(0), 'audit' => 'skipped (another prune holds the floor lock)'];
        }
        PlatformSettings::set($this->db, 'audit_prune_last_day', $today);
        try {
            $pre = $this->verify();
            if (!in_array($pre['status'], ['ok', 'empty', 'unsealed_below_head'], true)) {   // R5: the alert for unsealed rows below the head must not stop the retention prune (disk growth)
                return ['pruned' => $prune(0), 'audit' => 'skipped: the audit chain does not verify (' . $pre['status'] . '), so it is not pruned until an administrator has looked at it'];
            }
            $cur = $this->readAnchor();
            if ($cur === null || !$this->headSigned($cur)) {
                return ['pruned' => $prune(0), 'audit' => 'FLOOR NOT MOVED: no signed anchor file, so the audit trail was not pruned; verify() reports it'];
            }
            // R2 MONEY: rows are dated in the zone of their writer for old installs, so "created_at < cutoff" can pick a non-contiguous set (young-looking
            // rows between old-looking ones) and leave a gap the chain cannot bridge. Look at what a created_at prune would take: when it is not a prefix of
            // audit_id order, prune the prefix by audit_id ourselves. R4: the audit trail is ALWAYS pruned here, by audit_id, with the era-aware test above
            // (RetentionService cut every row at the session's NOW(), which is wrong for UTC rows in the company zone and, west of UTC, for company-time rows).
            $x = $this->db->query("SELECT (SELECT MAX(audit_id) FROM audit_events WHERE $isOld), (SELECT MIN(audit_id) FROM audit_events WHERE NOT ($isOld))")->fetch_row();
            $maxOld = $x[0] === null ? 0 : (int) $x[0];
            $minYoung = $x[1] === null ? PHP_INT_MAX : (int) $x[1];
            $limit = $minYoung < $maxOld ? $minYoung : $maxOld + 1;   // rows with audit_id < $limit are the ones this prune removes
            // the exact boundary: the newest SEALED row that will be deleted (its hash is what the new oldest row must carry as prev_hash)
            $b = $this->db->query("SELECT audit_id, row_hash FROM audit_events WHERE row_hash IS NOT NULL AND audit_id < $limit ORDER BY audit_id DESC LIMIT 1");
            $boundary = $b ? $b->fetch_assoc() : null;
            [$oldId] = $this->oldestSealedFloor();   // the oldest sealed row before the prune (new entries sealed meanwhile do not change it)
            $allowed = [];   // the boundary row and the few sealed rows after it: rows that cross the cut-off while the prune runs may go with it
            if ($boundary !== null) {
                $nx = $this->db->query('SELECT audit_id, row_hash FROM audit_events WHERE row_hash IS NOT NULL AND audit_id >= ' . (int) $boundary['audit_id'] . " AND audit_id < $limit ORDER BY audit_id ASC LIMIT 50");
                while ($nx && ($row = $nx->fetch_assoc())) {
                    $allowed[(string) $row['row_hash']] = (int) $row['audit_id'];
                }
                // signed, so verify() can tell a prune that did not finish from a truncation (never the database alone)
                PlatformSettings::set($this->db, 'audit_chain_prune_pending', $this->pendingRecord((int) $boundary['audit_id'], (string) $boundary['row_hash'], $oldId));
            }
            $n = 0;
            do {
                $this->db->query("DELETE FROM audit_events WHERE audit_id < $limit ORDER BY audit_id LIMIT 1000");
                $d = max(0, $this->db->affected_rows);
                $n += $d;
            } while ($d >= 1000);
            $pruned = $prune(0) + ['audit_events' => $n];   // the other tables (webhook deliveries, jobs) keep the caller's own zone and horizon
            [$nid, $nprev] = $this->oldestSealedFloor();
            if ($nid === $oldId || $oldId === 0) {
                PlatformSettings::set($this->db, 'audit_chain_prune_pending', '');   // the oldest sealed row is still there: nothing sealed was removed, the floor stays

                return ['pruned' => $pruned, 'audit' => 'nothing to prune'];
            }
            if ($nid === 0) {
                // every sealed row is gone: the chain restarts at genesis after the old head (seal() starts from GENESIS when no sealed row exists)
                $floor = [(int) $pre['head_id'] + 1, self::GENESIS];
            } elseif ($boundary !== null && isset($allowed[$nprev]) && $nid > $allowed[$nprev]) {
                $floor = [$nid, $nprev];
            } else {
                return ['pruned' => $pruned, 'audit' => 'FLOOR NOT MOVED: the oldest surviving entry does not follow the last row this prune was meant to delete; verify() reports it'];
            }
            // the survivors must still link into one chain (a prune that cut a non-contiguous set must never move the floor)
            if ($nid !== 0) {
                $w = $this->walk(['status' => 'ok', 'checked' => 0, 'broken_at' => null, 'reason' => '', 'head_id' => null, 'head_hash' => null, 'first_id' => null, 'first_prev' => null], $this->key !== null ? 'hmac' : 'plain', (int) $cur['from']);
                if ($w['status'] === 'broken') {
                    return ['pruned' => $pruned, 'audit' => 'FLOOR NOT MOVED: the entries that survive the prune do not link (' . $w['reason'] . ')'];
                }
            }
            $head = $this->signHead((int) $cur['id'], (string) $cur['hash'], (int) $cur['from'], $floor, (string) $cur['at']);
            if (!$this->writeAnchor($head)) {
                return ['pruned' => $pruned, 'audit' => 'FLOOR NOT MOVED: the anchor file could not be written; verify() reports floor_stale'];
            }
            PlatformSettings::set($this->db, 'audit_chain_head', json_encode($head));
            PlatformSettings::set($this->db, 'audit_chain_prune_pending', '');

            return ['pruned' => $pruned, 'audit' => 'pruned ' . (int) ($pruned['audit_events'] ?? 0) . ' entries; floor moved to #' . $floor[0]];
        } finally {
            $this->dropFloorLock($took);
        }
    }

    /** What the two anchors say now, for the log line of a re-anchor. */
    public function describeAnchors(): string
    {
        $d = json_decode(PlatformSettings::get($this->db, 'audit_chain_head', ''), true);
        $f = $this->readAnchor();

        return 'database head ' . (is_array($d) && isset($d['id']) ? '#' . (int) $d['id'] . ' ' . substr((string) ($d['hash'] ?? ''), 0, 12) : 'none')
            . ', anchor file ' . ($f !== null ? '#' . $f['id'] . ' ' . substr($f['hash'], 0, 12) : $this->anchorState);
    }

    /** Why the anchor file could not be written, for the administrator (M3-19). */
    private function anchorWriteProblem(): string
    {
        $dir = dirname($this->anchorFile);

        return 'The anchor file ' . $this->anchorFile . ' could not be written (' . (is_dir($dir) ? (is_writable($dir) ? 'the folder is writable, check free space and that the file is not locked' : 'the folder ' . $dir . ' is not writable by the web server user') : 'the folder ' . $dir . ' does not exist and could not be created')
            . '). Fix the owner or permissions of that folder (the web server user must own it) and try again; nothing was changed.';
    }

    /**
     * The supported recovery. Accept the rows as they are now as the new baseline: check that every row still matches its own hash and link (an
     * edited or reordered row is refused, so this cannot launder tampering), then write a new signed head to the file and the database. Use after
     * restoring a database backup, after the anchor file was lost, or to move a chain sealed before the install had a key onto the keyed chain.
     * The caller must have re-checked an administrator's password and must log the returned previous head.
     *
     * - A valid signed anchor file decides the layout (mode and keyed-segment start); the database mode and hmac_from are ignored (M3-14).
     * - Without one the plain and keyed segments are detected by walking (M3-12).
     * - $legacy (the one-time step after upgrading from 26.10.12, M3-16): only when there is no anchor file at all, and the whole chain must
     *   verify as keyed.
     * - M4-6: the one-time step refuses when an unsealed row sits below a sealed one (a row was un-sealed), or when the database head is newer
     *   than, or disagrees with, the rows. When audit rows exist but none is sealed and no signed anchor vouches for them, nothing is accepted
     *   unless $newChain (the administrator's explicit "start a new chain from here") is set; the caller logs it as such.
     * - The anchor file is written first; when that fails nothing else changes and the reason names the file (M3-19).
     *
     * @return array{ok:bool,reason:string,previous:string,head_id:?int,checked:int,upgraded:bool,new_chain?:bool,sink_rows?:list<array<string,mixed>>,accepted_unsealed?:list<int>}
     */
    /** R7: bounds on the backlog one Re-anchor request seals (the cron carries on from there). */
    private const REANCHOR_MAX_BATCHES = 20;
    private const REANCHOR_MAX_SECONDS = 10.0;

    public function reanchor(bool $legacy = false, bool $newChain = false): array
    {
        $res = ['ok' => false, 'reason' => '', 'previous' => $this->describeAnchors(), 'head_id' => null, 'checked' => 0, 'upgraded' => false];
        // R7 MONEY-9: Re-anchor seals a whole backlog; with another sealer running at the same time the chain forks for good. No lock, no Re-anchor.
        $locked = $this->lock(5);
        if (!$locked) {
            $res['reason'] = 'Another writer holds the audit chain right now (a cron run or a busy request); try again in a minute.';

            return $res;
        }
        // R2 MONEY: the floor lock serialises prune, record and re-anchor; taken BEFORE the anchor and the rows are read (a read-modify-write)
        $tookFloor = $this->takeFloorLock(30);
        if ($tookFloor === -1) {
            if ($locked) {
                $this->unlock();
            }
            $res['reason'] = 'The retention prune is running right now; try again in a minute.';

            return $res;
        }
        try {
            $mode = PlatformSettings::get($this->db, 'audit_chain_mode', '');
            $keyId = PlatformSettings::get($this->db, 'audit_chain_key_id', '');
            $file = $this->readAnchor();
            $fileState = $this->anchorState;
            if ($legacy && ($this->key === null || $fileState !== 'absent')) {
                $res['reason'] = $this->key === null ? 'This install has no settings key, so there is no keyed chain to set up an anchor for.' : 'An anchor file already exists (' . $fileState . '). The one-time setup is only for an install that has none; use Re-anchor if you restored a backup.';

                return $res;
            }
            $signed = ($this->key !== null && $file !== null && $this->headSigned($file) && $file['mode'] === 'hmac') ? $file : null;
            if ($this->key === null ? $mode === 'hmac' : ($signed === null && $mode === 'hmac' && $keyId !== '' && $keyId !== $this->keyId())) {
                $res['reason'] = 'The settings key is not the one that sealed the chain; restore the old key before re-anchoring.';

                return $res;
            }
            $out = ['status' => 'ok', 'checked' => 0, 'broken_at' => null, 'reason' => '', 'head_id' => null, 'head_hash' => null, 'first_id' => null, 'first_prev' => null, 'plain_seen' => false, 'boundary' => null];
            if ($this->key === null) {
                $out = $this->walk($out, 'plain', 0);
            } elseif ($signed !== null) {
                $out = $this->walk($out, 'hmac', $signed['from']);
            } elseif ($legacy) {
                $out = $this->walk($out, 'hmac', 0);
            } else {
                $out = $this->walk($out, 'detect', 0);
            }
            if ($out['status'] === 'broken') {
                $res['reason'] = 'The rows themselves do not verify, so there is nothing safe to anchor to: ' . $out['reason'];

                return $res;
            }
            if ($legacy && (int) $out['checked'] > 0) {
                $r = $this->db->query('SELECT audit_id FROM audit_events WHERE row_hash IS NULL AND audit_id < (SELECT MAX(audit_id) FROM audit_events WHERE row_hash IS NOT NULL) ORDER BY audit_id LIMIT 1');
                $x = $r ? $r->fetch_row() : null;
                if ($x) {
                    $res['reason'] = 'Audit row #' . (int) $x[0] . ' has no hash although newer rows are sealed (a sealed row was changed back to unsealed). The one-time setup will not accept that; if you are sure the entries are genuine, use Re-anchor.';

                    return $res;
                }
                $dh = json_decode(PlatformSettings::get($this->db, 'audit_chain_head', ''), true);
                if (is_array($dh) && isset($dh['id'], $dh['hash'])) {
                    $r = $this->db->query('SELECT row_hash FROM audit_events WHERE audit_id = ' . (int) $dh['id']);
                    $x = $r ? $r->fetch_row() : null;
                    if ((int) $dh['id'] > (int) ($out['head_id'] ?? 0) || ($x && (string) $x[0] !== (string) $dh['hash'])) {
                        $res['reason'] = 'The head stored in the database (#' . (int) $dh['id'] . ') does not match the entries (they are newer than the sealed entries, or that entry now has a different hash). The one-time setup will not accept that; if you are sure the entries are genuine, use Re-anchor.';

                        return $res;
                    }
                }
            }
            if ($this->key !== null && (int) $out['checked'] === 0 && $signed === null && !$newChain && $this->hasAnyRows()) {
                $res['reason'] = 'The audit trail has entries but none of them is sealed, and there is no signed anchor to vouch for them. Nothing was accepted. If these entries really are the start of the chain (for example an install that never had one), repeat this with "Start a new chain from here" confirmed; every entry is then sealed from now on, and who confirmed it is logged.';

                return $res;
            }
            $res['new_chain'] = (int) $out['checked'] === 0 && $newChain && $signed === null && $this->hasAnyRows();
            $headId = (int) $out['head_id'];
            $newFrom = 0;
            if ($this->key !== null && $out['checked'] > 0) {
                if ($signed !== null) {
                    $newFrom = $signed['from'] > 0 ? min($signed['from'], $headId + 1) : 0;
                } elseif (!$legacy && $out['plain_seen']) {
                    $newFrom = $out['boundary'] !== null ? (int) $out['boundary'] : $headId + 1;   // rows sealed from now on are keyed
                    $res['upgraded'] = true;
                }
            }
            // the file first: if it cannot be written nothing else is changed, and the administrator is told why
            $head = null;
            $floor = $out['checked'] === 0 ? [0, self::GENESIS] : [(int) $out['first_id'], (string) $out['first_prev']];   // MSP-MONEY-1: the administrator accepts the rows as they are now
            if ($this->key !== null) {
                $head = $out['checked'] === 0 ? $this->signHead(0, self::GENESIS, 0, null, null, false, true) : $this->signHead($headId, (string) $out['head_hash'], $newFrom, $floor, null, false, true);   // R6: healUtcEra() below writes the era marker, so the head says one exists
                if (!$this->writeAnchor($head)) {
                    $res['reason'] = $this->anchorWriteProblem();

                    return $res;
                }
            } elseif ($out['checked'] > 0) {
                $head = $this->signHead($headId, (string) $out['head_hash'], 0, $floor);
                if (!$this->writeAnchor($head)) {
                    $res['reason'] = $this->anchorWriteProblem();

                    return $res;
                }
            } else {
                @unlink($this->anchorFile);
            }
            $eraGuessed = $this->healUtcEra();   // R4: only now, after every refusal and the anchor write (a refused Re-anchor must not rewrite the era)
            // R6 MONEY-9: nothing recorded the era (file and mirror both gone) and the chain is not an upgrade from before the era (the legacy one-time step, or a signed anchor
            // that says no era was ever written): the number is a guess (MAX+1), which would make every row that exists look like pre-era and skip its clock check. So the
            // backlog is sealed with era 0 (every row clock-checked) and the administrator is told.
            if ($eraGuessed && !$legacy && $this->hasAnyRows() && !($signed !== null && empty($signed['era']))) {
                $this->eraOverride = 0;
                $this->eraGuessed = true;
                $this->raiseEraAlert('Re-anchor could not recover the UTC-era marker (the signed file next to the anchor and its copy in the database were both missing), so it set a new one after the newest entry and clock-checked every entry it sealed. Entries sealed late or dated out of order are reported separately. If you did not just restore a backup or move the install, check who can write to the database.', 'reanchor-guess');
            }
            if ($this->key !== null) {
                PlatformSettings::set($this->db, 'audit_chain_mode', 'hmac');
                PlatformSettings::set($this->db, 'audit_chain_key_id', $this->keyId());
                PlatformSettings::set($this->db, 'audit_chain_hmac_from', (string) $newFrom);
            } elseif ($mode === '') {
                $this->ensureMode();
            }
            PlatformSettings::set($this->db, 'audit_chain_head', $out['checked'] === 0 || $head === null ? '' : json_encode($head));
            PlatformSettings::set($this->db, 'audit_chain_prune_pending', '');
            // R5: rows written while sealing was blocked (no signed anchor yet) are sealed now, without the 'unsealed for long' rule: that time was not their fault.
            // R6: only when there was no valid signed anchor (sealing really was blocked; with one in place a row left unsealed for hours IS late), the whole backlog
            // (a multi-day block holds far more than one batch of 2000), and through sealForSink() so the off-database copy gets those rows too.
            $this->ignoreAge = $signed === null;
            // R7: a signed marker names the highest id that was in the table when the backlog sealing started: whoever seals those rows later (this request after a fatal
            // error, a retry, the cron) skips the age rule for ids up to it, so a half-done Re-anchor does not turn into false 'sealed late' alerts
            if ($signed === null) {
                $this->setBacklogTo($this->maxAuditId());
            }
            $sealedBacklog = 0;
            $guessedHere = $this->eraGuessed;   // R8: reset in the finally below, needed after it
            $t0 = microtime(true);
            $res['backlog_remaining'] = false;
            try {
                // each batch goes to the off-database copy at once and is dropped (the whole backlog is never held in memory); the work per request is bounded, the cron seals the rest
                for ($batch = 0; $batch < self::REANCHOR_MAX_BATCHES; $batch++) {
                    $rows = $this->sealForSink(2000);
                    if ($rows !== []) {
                        AuditSink::write($this->db, $rows, dirname(__DIR__, 2));
                    }
                    $sealedBacklog += $this->lastSealedCount;
                    if ($this->lastSealedCount < 2000) {
                        break;
                    }
                    if (microtime(true) - $t0 > self::REANCHOR_MAX_SECONDS || $batch === self::REANCHOR_MAX_BATCHES - 1) {
                        $res['backlog_remaining'] = true;
                        break;
                    }
                }
            } finally {
                $this->ignoreAge = false;
                $this->eraOverride = null;
                $this->eraGuessed = false;
            }
            $res['sealed_backlog'] = $sealedBacklog;
            // R8: with a guessed era only THIS run's batches are clock-checked; whatever the bounded run left is sealed later by the cron with the guessed era (no clock check),
            // so say so instead of leaving the first alert's 'clock-checked every entry it sealed' standing for the whole backlog
            if ($guessedHere && !empty($res['backlog_remaining'])) {
                $this->raiseEraAlert('Re-anchor stopped before the whole backlog was sealed: the entries it did seal were clock-checked, but the rest are sealed later by the scheduled job WITHOUT a future-date or ordering check, because the UTC-era marker had to be guessed. Run Re-anchor again until it reports no backlog remaining.', 'reanchor-guess-partial');
            }
            $res['sink_rows'] = [];
            $acc = $this->acceptUnsealedBelowHead();
            $res['accepted_unsealed'] = $acc['ids'];
            $res['accepted_changed'] = $acc['changed'];
            $res['sink_rows'] = $acc['rows'];
            $v = $this->verify();
            $this->record($v);
            $res['ok'] = in_array($v['status'], ['ok', 'empty', 'unsealed_below_head'], true);   // R5: unsealed rows below the head are reported by the nightly check, they do not make Re-anchor refuse
            $res['reason'] = $res['ok'] ? '' : (string) $v['reason'];
            $res['head_id'] = $out['head_id'];
            $res['checked'] = $out['checked'];
        } finally {
            $this->dropFloorLock($tookFloor);
            if ($locked) {
                $this->unlock();
            }
        }

        return $res;
    }

    private function acceptedMac(string $ids): string
    {
        $data = 'audit-accepted-unsealed|' . $ids;

        return $this->key !== null ? hash_hmac('sha256', $data, $this->key) : hash('sha256', $data);
    }

    /**
     * R6/R7: rows an administrator accepted at a Re-anchor although they sit unsealed below the head. The signed list carries, per row, the id, a keyed hash of the row's
     * content and its time, so the row cannot be rewritten, replaced or removed afterwards without verify() saying so (an old signed list put back later does not
     * match a different row either). A list in the R6 format (ids only) is not trusted: those rows are reported again until the next Re-anchor.
     *
     * @return array<int,array{h:string,at:string}>
     */
    private function acceptedEntries(): array
    {
        $j = json_decode(PlatformSettings::get($this->db, 'audit_chain_accepted_unsealed', ''), true);
        if (!is_array($j) || ($j['v'] ?? 0) !== 2 || !isset($j['rows'], $j['mac']) || !is_array($j['rows']) || !is_string($j['mac'])) {
            return [];
        }
        $out = [];
        $parts = [];
        foreach ($j['rows'] as $e) {
            if (!is_array($e) || !isset($e['id'], $e['h'], $e['at']) || !is_string($e['h']) || !is_string($e['at'])) {
                return [];
            }
            $out[(int) $e['id']] = ['h' => $e['h'], 'at' => $e['at']];
            $parts[] = (int) $e['id'] . ':' . $e['h'] . ':' . $e['at'];
        }
        if (!hash_equals($this->acceptedMac(implode('|', $parts)), $j['mac'])) {
            return [];
        }

        return $out;
    }

    /** @param array<string,mixed> $row */
    private function acceptedRowHash(array $row): string
    {
        return self::rowHash($row, 'accepted', $this->key);
    }

    /**
     * R7: the accepted rows that no longer match (content changed, or gone without retention explaining it), and the ids that still match (skipped by the unsealed check).
     *
     * @return array{ok:list<int>,changed:list<int>}
     */
    private function acceptedState(): array
    {
        $ok = [];
        $changed = [];
        foreach ($this->acceptedEntries() as $id => $e) {
            $r = $this->db->query('SELECT * FROM audit_events WHERE audit_id = ' . (int) $id);
            $row = $r ? $r->fetch_assoc() : null;
            if ($row === null) {
                if (!$this->retentionExplains($e['at'] . ' UTC')) {
                    $changed[] = $id;
                }
            } elseif ($row['row_hash'] === null) {
                if (hash_equals($e['h'], $this->acceptedRowHash($row))) {
                    $ok[] = $id;
                } else {
                    $changed[] = $id;
                }
            }
        }

        return ['ok' => $ok, 'changed' => $changed];
    }

    /**
     * R6 MONEY-9: Re-anchor is the administrator accepting the rows as they are. Unsealed rows below the head cannot be sealed (they would break the chain order) and
     * are reported on every verify; a benign race between writers that do not take the chain lock (RivetCore's own audit calls) produces exactly such a row.
     * R7: each accepted row is signed together with a keyed hash of its content. A row that was accepted before and has changed since is NOT accepted again (it stays
     * reported) and is returned in 'changed' for the log. The newly accepted rows are returned in full for the off-database copy.
     *
     * @return array{ids:list<int>,rows:list<array<string,mixed>>,changed:list<int>}
     */
    private function acceptUnsealedBelowHead(): array
    {
        $prev = $this->acceptedState();
        $r = $this->db->query('SELECT COALESCE(MAX(audit_id), 0) FROM audit_events WHERE row_hash IS NOT NULL');
        $head = $r ? (int) ($r->fetch_row()[0] ?? 0) : 0;
        $changed = $prev['changed'];
        $old = $this->acceptedEntries();
        $list = [];
        $ids = [];
        $new = [];
        $r = $this->db->query("SELECT * FROM audit_events WHERE row_hash IS NULL AND (audit_id < $head OR audit_id < 1) ORDER BY audit_id ASC LIMIT 500");
        while ($r && ($row = $r->fetch_assoc())) {
            $id = (int) $row['audit_id'];
            $h = $this->acceptedRowHash($row);
            if (isset($old[$id]) && !hash_equals($old[$id]['h'], $h)) {
                $changed[] = $id;   // accepted earlier with other content: not accepted again
                continue;
            }
            $list[] = ['id' => $id, 'h' => $h, 'at' => (string) $row['created_at']];
            $ids[] = $id;
            if (!isset($old[$id])) {
                $row['accepted_unsealed'] = true;
                $new[] = $row;
            }
        }
        $parts = array_map(static fn (array $e): string => $e['id'] . ':' . $e['h'] . ':' . $e['at'], $list);
        PlatformSettings::set($this->db, 'audit_chain_accepted_unsealed', $list === [] ? '' : json_encode(['v' => 2, 'rows' => $list, 'mac' => $this->acceptedMac(implode('|', $parts))]));

        return ['ids' => $ids, 'rows' => $new, 'changed' => array_values(array_unique($changed))];
    }

    /** @param array<string,mixed> $out @return array<string,mixed> */
    private function broken(array $out, int $id, string $why): array
    {
        $out['status'] = 'broken';
        $out['broken_at'] = $id;
        $out['reason'] = "Audit row #$id: $why.";

        return $out;
    }
}
