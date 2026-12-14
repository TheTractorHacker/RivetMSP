# Audit trail hash chain

Code: `src/Audit/AuditChain.php` (chain), `src/Audit/ChainedAudit.php` (seals after each event), `src/Platform/Nightly.php` (seal and verify),
`admin/audit_trail.php` + `admin/post/audit_trail.php` (Administration > Audit trail). Findings behind this design: MSP-DS-173 and its re-reviews
(MRR-18..21, M3-10..M3-20).

## What is trusted

| Thing | Who can write it | Trusted? |
|---|---|---|
| `audit_events` rows (`prev_hash`, `row_hash`) | anyone with database write access | evidence only, checked by the walk |
| `platform_settings` `audit_chain_*` (mode, key id, hmac_from, head, last_verify), `settings.config_audit_retention_days` | anyone with database write access | **never** trusted on a keyed install; they are hints that must agree with the signed anchor |
| `config/audit_chain_head.json` (the anchor file, 0600) | the web server user / root | trusted when its MAC verifies under the install's key |
| the settings key (`config_settings_enc_key`) | whoever can read `config.php` | the root of trust |

An attacker with database access only (no key, no file access) must not be able to edit, delete, reorder, truncate or wipe audit rows without
`verify()` reporting it. An attacker with database AND key AND file access can rebuild everything; that limit is accepted.

## Modes

* **hmac** (an install with a settings key): every row hash is `HMAC-SHA256(key_derived, prev_hash + fields)`.
* **plain** (an install without a key): plain SHA-256. It detects accidents and casual edits, not an attacker who can rehash; the install
  is told so on the page.
* A chain can have a **plain prefix followed by a keyed segment**: an install that had no key when the chain started and got one later.
  Rows with `audit_id < from` are plain, rows with `audit_id >= from` are keyed. `from` (`hmac_from`) is **bound into the signed anchor**;
  the copy in `platform_settings` is only a mirror and must equal it, otherwise the chain is broken. A keyed row after a plain one is fine,
  a plain row after a keyed one is never fine.

## The anchor

The head of the last verified chain is stored twice: in `platform_settings.audit_chain_head` and in the anchor file. Both are
`{id, hash, at, kid, from, mode, v, fid, fprev, mac}` where `mac` is an HMAC (keyed install) over `id|hash|at|kid|from|mode|fid|fprev` under the
version tag `audit-chain-head-v2` (`v` = 2). A version 1 head (no `v`, `fid`, `fprev`; MAC over the first six fields) still verifies. `kid` is a fingerprint of the
key, `from` is the start of the keyed segment, `mode` is `hmac` or `plain`, `at` is when it was recorded.

* `fid`/`fprev` are the **floor**: genesis anchors carry `0` / `0000...`, a chain whose rows were pruned carries the first surviving row's id and
  prev_hash. Every writer of an anchor sets it: `startFreshChain()` (genesis floor), `record()` (carries the floor of the signed file, or on the
  first `record()` after the upgrade takes it from the oldest sealed row *now*: **trust on first use**, anything cut before that first verify
  cannot be known), `reanchor()` and the legacy step (the rows as the administrator accepts them), and the retention prune (below).
* A **genesis anchor** (`id 0`, hash `0000...`) is written by **setup only** (`setup/index.php`, `scripts/setup_cli.php`, via
  `AuditChain::startFreshChain()`, which refuses when any audit row or an anchor file exists), so a fresh install has an anchor before its first
  event. The running application never writes one from database state (M4-6); the only other writers are the administrator's one-time step and
  Re-anchor.
* `record()` after every successful `verify()` moves both anchors to the verified head (file first).
* A keyed install with **no anchor file** is `broken` (cause `anchor_missing`) whenever **any** audit row exists (sealed or not), or a
  database head or a last-verify record that checked entries exists. Only an install with no audit rows and no such record (brand new,
  setup not finished) is `empty`.
* While the signed anchor file is missing, **`seal()` seals nothing**: new rows stay unsealed (the nightly log says `seal_blocked`). That keeps
  the application from being a keyed-hash oracle for rows a database writer reset, and a database writer cannot make an install look
  "never sealed" to get a genesis anchor written.
* How rows are sealed comes from the **signed anchor file** (mode hmac, `from`: rows below `from` plain, the others keyed), not from the
  database mode. So a failed database mirror write after a Re-anchor (file written first) heals itself: the next rows are keyed and Re-anchor
  works again (M4-8).

## verify(): the state machine (keyed install)

1. Key mismatch against `audit_chain_key_id` -> `key_changed`, unless the current key still verifies a signed head (then the id was edited:
   `broken`). No key but a chain recorded as hmac -> `key_unavailable`.
2. Read the anchor file. Absent and any row, a DB head or a last-verify record with entries exists -> `broken` / `anchor_missing`. Unreadable, junk, wrong signature, `mode` not
   `hmac` -> `broken`. The DB mode must not be `plain` (downgrade) and the DB `hmac_from` must equal the anchor's `from`.
3. Walk every sealed row: link (`prev_hash`) and hash, plain below `from`, keyed from `from`.
4. Compare the **anchor file** with the rows first (row gone, different hash, rows up to it gone), then check the database head (its MAC, then
   the same comparison). The file is compared first so that stripping the DB head's MAC cannot turn "rows were deleted" into a harmless
   "predates signing".
5. **The floor (MSP-MONEY-1).** The signed anchor file also carries the *floor*: the first surviving audit_id and its `prev_hash`. The oldest
   surviving sealed row must be at or after the floor id and carry exactly the floor's `prev_hash`, otherwise `broken` with cause
   `floor_mismatch` (or `floor_stale` when a retention prune is recorded as pending, see below). `DELETE audit_id <= N` removes the floor
   row, so the survivor's `prev_hash` is the hash of a deleted row and no longer matches. This holds at any retention setting, including
   0 (keep forever), with the database head mirror wiped, and also when no sealed row is left (`checked = 0`). Retention does **not** explain a
   gap any more: only the prune below moves the floor.
   A head that predates the floor (a version 1 anchor, written before this change) is still judged by the old rule: an anchor older than the oldest
   surviving row is accepted only when the retention window explains it. The first `record()` after the upgrade replaces it with a version 2 head.

A keyless install keeps the old behaviour: anchors are plain SHA-256 (a database-only writer still cannot move the file), `hmac_from` is
read from the database because there is nothing to sign it with.

## Retention and the floor

The **only** thing that moves the floor is `AuditChain::pruneWithFloor()`, which `cron/cron.php` calls instead of calling
`RetentionService::prune()` for the audit trail. Under the floor lock (`rivetmsp_audit_chain_floor`, separate from the sealing lock so sealing is
never held up) it: (1) verifies the chain and **does not prune the audit trail when it does not verify**; (2) remembers the sealed rows around the
cut-off; (3) lets the prune run (marker `audit_chain_prune_pending` set); (4) requires the new oldest sealed row's `prev_hash` to be the hash of a row
that was just deleted (a contiguous prefix; it never sets the floor to "whatever the oldest row is now"); (5) writes the new floor into the signed
file, then the database mirror, and clears the marker. If (4) or (5) fails the marker stays and `verify()` reports `floor_stale` (fail closed, with
its own cause) until an administrator has looked and used Re-anchor. When retention removes **every** sealed row (a very quiet install) the floor
becomes "the chain restarts at genesis after the old head". `verify()` waits for a running prune (up to 30 s) before it reports a floor problem, so a
prune in progress is not a false alarm. A cut older than the retention window made any other way (a manual `DELETE`) is a break.

**Upgrading / downgrading.** The first `record()` after the upgrade (the next nightly verify, or the first prune) writes a version 2 head; until then the
old rules apply, so no false alert. A *downgrade* to a release without this change cannot read a version 2 head and reports
"does not carry a valid key signature": use Re-anchor after rolling back.

The retention window itself (`AuditChain::effectiveRetentionDays()`, shared by the prune and the legacy rule): One function, `AuditChain::effectiveRetentionDays()`, computes the window for the cron job that deletes
and for the verifier that has to explain the gap: the compliance profile floor (`RetentionPolicy`), then the `SecurityBaseline` floor (90
days) for any value of 1 or more; `0` keeps forever, and then nothing explains a gap. It reads the settings row itself, so web requests and
cron agree (cron used to see 0 and a web request an unfloored value). Residual risk: someone who can write `settings` can still set the
window to the floor, which only makes the next *legitimate* prune delete more (it still has to leave a contiguous, signed floor).

## Rows written by something else (MSP-MONEY-9)

Sealing is a statement "this row was in the table when it was sealed", not "the application wrote it": `seal()` signs every unsealed row, so a row
inserted straight into `audit_events` by a database writer is sealed with the install's key and then verifies. Every writer in the application seals
its row right after inserting it (`ChainedAudit`, under the chain lock), so `seal()` now **reports** a row that was still unsealed more than 30 minutes
after its `created_at`, or that is dated more than 30 minutes before the row sealed ahead of it (backdating): alert `audit_chain.sealed_late`
(in-app, email, event `audit.chain_late_seal`) listing the audit ids. Round 2: every audit insert through `MysqliDatabaseAdapter` is written under a UTC session (the writer's zone is restored), and the clock rules (age, ordering, a row dated in the future) apply only to rows of that UTC era (`audit_utc_era_from`), so writers in different MySQL zones no longer raise false alerts; a flagged batch also flags the row ahead of a backdated one, each batch has its own alert key (an earlier alert or a planted `recovery_alerts` row does not silence it), the line goes to the PHP error log and the sink record carries `sealed_late:true`. The retention prune deletes by `audit_id` prefix when `created_at < cutoff` would not be a prefix, walks the survivors before it moves the floor, and its pending marker is signed (floor_stale needs a valid mac that names the exact boundary row; otherwise the cut is a floor_mismatch). The first `record()` after the upgrade signs the oldest row in as the floor only when retention explains its age (or it links to genesis); otherwise verify warns `unexplained_cut`. The rows are still sealed (the chain has to move on). A stopped cron job Round 3: `audit_utc_era_from` is stored signed (`<id>.<hmac>`, same key as the chain head); an unsigned, edited or implausible value is not trusted (era 0: every row is clock-checked, one `audit_chain.era_invalid` alert), so a database writer can no longer raise it to switch the late-seal check off. A missing value is the upgrade path only while the signed anchor does not say an era exists (round 6; initialised once, error-logged). The late-seal alert key carries a random part and `RecoveryAlerts::claim()` ignores a send time in the future, so a planted `recovery_alerts` row cannot silence it. Readers (audit page, CSV export, event-rule statistics, MCP activity, compliance page) read each row's time by era: rows below the era are company time, rows from it on are UTC (`rivetAuditTime()`, `rivetAuditUtcSql()`, `rivetAuditBound()` in `includes/rmm_time.php`); the CSV time column is ISO 8601 with the company offset. The retention prune cuts at `UTC_TIMESTAMP()` and runs the service under a UTC session. Round 4: the era is anchored OUTSIDE the database in `config/audit_chain_head.json.era` (signed with the same key; the database value is only a mirror), fixed by the first UTC audit insert whether or not sealing works; deleting, blanking, raising or editing the database marker restores it from the file and raises one `audit_chain.era_invalid.<hash>` alert, a bad file is not trusted (era 0 plus an alert), and Re-anchor changes the era only on its success path (back the `.era` file up with the anchor; restore.sh sets the setup copy aside with the genesis anchor). The prune is era-aware: rows below the era are company time (compared with `NOW()`), rows from it on are UTC (`UTC_TIMESTAMP()`); the audit trail is always pruned by the chain by `audit_id` prefix and the other tables keep the caller's zone. With a signed anchor the database switch `audit_chain_seal_enabled` no longer stops sealing (Nightly raises `audit_chain.seal_switch_off`), and the unexplained-cut warning is the event `audit.chain_warning`, not `audit.chain_broken`. Round 6: the chain walk starts below every id (a forged sealed-looking row at id 0 or below breaks the chain instead of being skipped). The signed anchor head carries an `era` flag (bound into its signature) once an era marker has been written for the chain: a missing marker next to an UNFLAGGED anchor is the upgrade from a release that predates the UTC era (initialised silently, no alert), next to a FLAGGED anchor it is a deletion (era 0 plus an alert). Re-anchor with no recorded era seals the whole backlog (in batches) with every row clock-checked and raises an alert; it keeps the age rule when a valid signed anchor existed, copies the rows it seals to the off-database copy, and records the unsealed-below-head rows it finds as accepted (a signed list, `audit_chain_accepted_unsealed`; the ids go to the audit log). `ChainedAudit` never seals without the chain lock, and the seal switch cannot stop sealing on an install with a key and audit rows even while the anchor is missing.
produces the same alert once, after the cron resumes. Limits: a forged row dated *now* and sealed within 30 minutes is not distinguishable from a
legitimate direct insert (automation rule events and MCP call records are written without a seal and sealed by the next tick); only the
off-database audit copy (syslog/file sink) keeps the original. Treat database write access as able to add plausible rows.

## Re-anchor (Administration > Audit trail), admin password required, logged with the previous head

`reanchor()` accepts the rows as they are now as a new baseline after the rows themselves verify. It never launders an edit.

1. If a **valid signed anchor file** exists it decides the layout (`mode`, `from`); the database mode and `hmac_from` are ignored. Rows
   must verify against that layout. (Edit + plain rehash + `mode=plain` is refused.) The new `from` is `min(anchor.from, head_id + 1)` so
   a restore of an older database keeps working.
2. With no valid anchor file the segments are **detected by walking**: plain rows first, keyed rows after; the boundary becomes `from`
   (all plain on a keyed install: `from = head_id + 1`, "upgrade"; all keyed: `from = 0`). A plain row after a keyed one is refused.
   Without an anchor there is no evidence of what the chain was: this path trusts the administrator, which is why it is a deliberate,
   password-protected click.
3. The anchor file is written **first**. If it cannot be written the re-anchor stops with the file path and a permission hint and changes
   nothing in the database (no "press Re-anchor" loop).
4. Then the database settings (mode, key id, `hmac_from`, head) are set, the chain is verified and recorded, and the open alerts cleared.

An empty chain re-anchors to a genesis anchor on a keyed install.

## One-time legacy step (installs upgraded from 26.10.12)

Those installs have a keyed chain, a database head without a MAC (or none) and **no anchor file**. The first nightly run reports
`broken` with cause `anchor_missing`; the alert is titled "Audit trail anchor file missing" and says what to do instead of "tampering
suspected". The admin clicks **Administration > Audit trail > "Set up the anchor (one time)"** and enters their password. The step is never
automatic and never derived from database state. It requires that there is no anchor file and the **whole** chain to verify as keyed (no
plain rows are accepted here), and it **refuses**:

* when an unsealed row sits below a sealed one (a sealed row was turned back into an unsealed one);
* when the head stored in the database is newer than, or disagrees with, the sealed rows;
* when audit rows exist but **none is sealed** (nothing vouches for them). That case is accepted only with the explicit **"Start a new
  chain from here"** confirmation (password plus the checkbox, which the page shows only in that state). The entries are then sealed from a
  new genesis on, nothing before that point is protected against earlier edits, and the audit log line says so ("NEW CHAIN STARTED").
  Re-anchor asks for the same confirmation in that state.

Then it writes the signed anchor file and the MAC'd database head. After that a missing anchor is a failure whatever the database says.

Honest limits of the no-anchor window: there is no signed evidence of what the chain was. Someone with database write access who deletes
**every** audit row and every `audit_chain_*` setting leaves an install that looks brand new (`empty`) until the next audited event, which is
then left unsealed and reported as `anchor_missing`; they can no longer get edited rows sealed or a genesis anchor written, but the original
rows are gone. Rows that an attacker removed from the end (and the database head with them) before the one-time step cannot be known: the
step trusts the chain as it is that day.

## Restore procedure

* **Database backup restored** (rows older than the anchor): verify reports `broken` (anchor ahead of the rows). If you are sure it is the
  restore, use Re-anchor. The old head is written to the audit log.
* **Anchor file lost** (new host, config not restored): `anchor_missing`, and new entries stay unsealed until it is dealt with; use
  Re-anchor (or the legacy button, which is the strict variant). Back up `config/audit_chain_head.json` together with `config.php`.
* **Fresh install through setup**: setup writes the genesis anchor. A restore that brings its own audit rows has no matching anchor unless
  `config/audit_chain_head.json` is restored too: use Re-anchor.
* **Restore after setup (M5-5)**: every restore path (`install.sh --restore-from`, Docker `RESTORE_FROM`, `deploy/restore.sh`, the setup wizard)
  runs setup first, which writes a genesis anchor signed with a placeholder key. After the database is replaced, `restore.sh` and the wizard
  rename that file to `config/audit_chain_head.json.pre-restore-<timestamp>` (logged), so the state is `anchor_missing` and the page offers
  Re-anchor. If the file is still there (a restore done by hand), `verify()` recognises a genesis anchor (id 0) in front of existing rows as the
  same restore state (`anchor_missing`, with restore wording) rather than tampering, and a different key id on the restored rows is reported as
  `key_changed`, not as "tampering, not a key change". Only a genesis anchor is ever moved; any other anchor is left alone.
* **Settings key changed or lost**: `key_changed` / `key_unavailable`, not tampering. Restore the old key; nothing else can verify the chain.
* **Anchor file not writable**: re-anchor reports the path; fix the owner (the web server user) and mode of `config/` and try again.

## Audit copy (syslog / file) while sealing is blocked (M5-6)

While sealing is blocked (no signed anchor: every keyed install after an upgrade until the one-time step, after a restore, after a host move)
new entries are forwarded to the audit copy as they are written, as JSON lines with `"sealed":false` and `prev_hash`/`row_hash` null.
The last forwarded audit id is kept in the platform setting `audit_sink_forwarded_id`; once the entries are sealed (after Re-anchor) they are
not sent a second time, and entries sealed later are sent as before with `"sealed":true`. Nothing is recorded while no sink is configured,
so turning one on later forwards the entries that are still unsealed.

## Tests

`tests/msp_rt1121_money_1.php` (floor, prune, upgrade), `tests/msp_ds2_173.php`, `tests/msp_mrr_18_21.php`, `tests/msp_m3_10.php` .. `tests/msp_m3_20.php`, `tests/msp_m4_6.php`, `tests/msp_m4_8.php` with `tests/lib/audit_chain_m3.php`
(all on a scratch database, real `AuditChain`; each has its `// Run:` line).
