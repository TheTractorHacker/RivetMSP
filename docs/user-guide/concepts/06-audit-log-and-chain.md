# The audit log and its chain

## In one minute

RivetMSP keeps two records of what people do. The **Audit log** is the plain activity log. The **Audit trail** is a stricter record of sign-ins, setting and user changes, credential reveals, payments and similar actions. It receives entries only while **Record the audit trail** (Compliance) is on, and only for the audited log types (Settings, User, Credential, API Key, money types, exports, backups and similar). Switching it off stops new entries, and the chain protects only what was recorded. Each entry in the trail is chained to the one before it with a keyed hash, so an edited, removed or reordered entry is detected.

A signed "anchor" file stored on the server also remembers the newest entry. Someone who can change only the database cannot move that file, so cutting off the end of the trail shows up too. A check runs once a day and raises an alert when something does not match.

This is tamper-evident, not tamper-proof. Someone who holds the database, the settings key and the anchor file can rebuild everything. After a restore or a move to a new server the check reports a break until an administrator uses **Re-anchor**.

## How it works

![A flow chart of the audit trail: each entry is written and sealed with a keyed hash, optionally copied to a file or syslog, and a daily check tests the key, the anchor file, every link and hash, and the anchor head and floor](diagrams/d05-audit-seal-and-verify.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2 | functions.php, function logAction; src/Core/CoreBridge.php (recordAction, which returns early unless core.audit.enabled is on, and AUDITED_TYPES; chainedAudit); src/Audit/ChainedAudit.php, function log |
| 3, 4 | src/Audit/AuditChain.php, function sealLayout (no valid signed anchor, no sealing); src/Platform/Nightly.php, function run (seal_blocked) |
| 5 | src/Audit/AuditChain.php, functions lock, seal, rowHash, deriveKey |
| 6 | src/Audit/AuditSink.php, function write |
| 7 | src/Platform/Nightly.php, function run (once per UTC day, setting nightly_last_run), called from cron/cron.php |
| 8 | src/Audit/AuditChain.php, function verifyOnce (key_changed, key_unavailable) |
| 9 | src/Audit/AuditChain.php, verifyOnce (anchor_missing, signature, mode, start of keyed segment) |
| 10 | src/Audit/AuditChain.php, function walk |
| 11 | src/Audit/AuditChain.php, verifyOnce (floor_mismatch, checkAnchor) |
| 12 to 14 | src/Audit/AuditChain.php, function verifyOnce (late_unsealed, status unsealed_below_head); admin/audit_trail.php (badge label) |
| 15, 16 | src/Platform/Nightly.php, function verifyAuditChain (alerts); src/Audit/AuditChain.php, functions record and storeHead |

</details>

### The same flow as text

1. **RivetMSP:** Something auditable happens: a sign-in, a setting change, a credential reveal (only while 'Record the audit trail' is on) → go to step 2.
2. **Database:** Write the entry to the audit trail (stored data) → go to step 3.
3. **RivetMSP:** Is the signed anchor file present and valid? (installs with a settings key; an install without one seals plain SHA-256 and is never blocked) (security check) → no: go to step 4; yes: go to step 5.
4. **RivetMSP:** The entry stays unsealed; the cron log says seal_blocked
5. **RivetMSP:** Seal under the chain lock: keyed hash of the entry and the previous entry's hash (security check) → go to step 6.
6. **Log shipper:** Optional copy to a JSON-lines file or syslog (outside service) → overnight: go to step 7.
7. **Cron:** First cron run of each UTC day: verify the chain → go to step 8.
8. **RivetMSP:** Is the settings key still the one that sealed the chain? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Key changed or Key missing: alert, chain cannot be verified
10. **RivetMSP:** Is the anchor file present with a valid signature? (security check) → no: go to step 15; yes: go to step 11.
11. **RivetMSP:** Walk every sealed entry: do links and hashes agree? (security check) → no: go to step 15; yes: go to step 12.
12. **RivetMSP:** Do the anchor head and the oldest-entry floor match the entries? (security check) → no: go to step 15; yes: go to step 13.
13. **RivetMSP:** Are there unsealed entries below the chain head? → yes: go to step 14; no: go to step 16.
14. **RivetMSP:** Badge reads 'Entries not covered' and an alert is raised; the chain is not marked BROKEN and the head is still moved
15. **RivetMSP:** BROKEN: an alert is raised and the page shows the reason
16. **RivetMSP:** Intact: move the anchor to the new head, file first, then database

When the check says the anchor is missing or the rows were restored, an administrator can accept the trail as it is now:

![A flow chart of Re-anchor: confirm the cause is expected, re-enter the password, check the key and every entry, write the signed anchor file first, then update the database and verify](diagrams/d05b-audit-reanchor.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | admin/audit_trail.php (the warning text beside the Re-anchor form) |
| 4 | admin/post/audit_trail.php (secReauthPassword before reanchor) |
| 5 | src/Audit/AuditChain.php, function reanchor (settings key not the one that sealed the chain) |
| 6 | src/Audit/AuditChain.php, reanchor (walk of the rows; a broken walk is refused) |
| 8 | src/Audit/AuditChain.php, reanchor and anchorWriteProblem (file written first) |
| 9 | src/Audit/AuditChain.php, reanchor (database mirror, sealing of the backlog, verify, record); admin/post/audit_trail.php (clears alerts) |
| 10 | admin/post/audit_trail.php (logAction with the previous head) |

</details>

### The same flow as text

1. **You:** The check shows BROKEN after a restore or a move to a new host → go to step 2.
2. **You:** Is the cause one you expect, such as a restore or a lost anchor file? → no: go to step 3; yes: go to step 4.
3. **You:** Do not re-anchor: find out what changed first
4. **RivetMSP:** Is the password you typed correct? (counted: 5 tries per 5 minutes) (security check) → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Is the settings key the one that sealed the chain? (security check) → no: go to step 7; yes: go to step 6.
6. **RivetMSP:** Does every entry verify as it is now? Edited, reordered, inserted or middle-removed entries fail; entries removed from the very start or end pass and become the new baseline (security check) → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Refused with the reason; nothing is accepted
8. **RivetMSP:** Write the signed anchor file first; if it is not writable, stop with nothing changed → go to step 9.
9. **Database:** Update the database copy, seal the backlog, verify, clear the alerts (stored data) → go to step 10.
10. **RivetMSP:** Intact. Logged with your name and the previous head

## Details

**What each part holds.**

| Part | Where | Trusted? |
|---|---|---|
| Audit entries and their hashes | Database table `audit_events` | Evidence only; the check walks them |
| Chain settings (mode, key id, head, last check) | Database | Hints that must agree with the signed anchor |
| Anchor file | `config/audit_chain_head.json` in the application folder, mode 0600 (`$config_audit_anchor_file` in `config.php` overrides) | Trusted when its signature verifies |
| Era marker | `config/audit_chain_head.json.era`, next to the anchor (the signed UTC-era marker) | Trusted when its signature verifies. If it is lost, a recovery alert is raised and the dates of all rows are checked |
| Settings key | `$config_settings_enc_key` in `config.php` | The root of trust. The hash key is derived from it |

**Modes.** With a settings key (the normal case) each hash is a keyed HMAC-SHA256. Without a key it is plain SHA-256, which catches accidents and casual edits but not someone who can recompute hashes. The signed anchor file, and the `seal_blocked` state while it is missing, apply only to installs with a settings key; a plain install needs no anchor and is never blocked. A chain can start plain and continue keyed (an install that got its key later); the start of the keyed part is bound into the signed anchor.

**Status badge.** The Audit trail page shows **Intact**, **BROKEN**, **Nothing sealed yet**, **Key changed**, **Key missing** or **Entries not covered**. **Verify now** runs the same check on demand (`Nightly::verifyAuditChain` with the manual flag). On success it records the result and moves the anchor to the new head. On a failure it raises the same alerts as the scheduled check, except that it does not raise a new "Entries the chain does not cover" alert, and it writes an activity-log line. **Entries not covered** means unsealed entries sit below the chain head: an alert is raised, but the chain is not marked BROKEN and the head is still moved. When the anchor is moved, the database copy is written even if the anchor file write failed. The scheduled check runs at the first cron run of each UTC day and raises the alert. An alert titled "Audit trail anchor file missing" means the file is absent, which is normal after an upgrade from an older release, a restore or a host move; any other break reads "Audit trail tampering suspected".

**While the anchor file is missing.** New entries are not sealed (the cron log says `seal_blocked`), so the application cannot be used to seal rows a database writer planted. If a file or syslog copy is on, new entries still go to it, marked `"sealed":false`. They are not sent again once sealed.

**Retention and the floor.** The trail is trimmed by the cron job with the setting **Audit trail retention** (Settings, Compliance; default 365 days, 0 keeps forever). A retention preset sets a minimum, and any positive value is also held to at least 90 days when the cleanup runs. The signed anchor also records the first surviving entry (the "floor"). In normal operation only the cleanup advances it, and it cleans only while the chain verifies. Re-anchor resets the floor to the oldest surviving entry, and the first check after an upgrade from an anchor with no floor sets it from the rows. Deleting old entries by hand is a break (`floor_mismatch`). If the cleanup fails part-way the check reports `floor_stale` until an administrator re-anchors. See [reference chapter 04](../reference/04-users-roles-and-security.md#preset-and-retention) and [Compliance](../35-compliance-admin.md).

**Late and planted rows.** Every writer seals its entry right after inserting it. An entry still unsealed more than 30 minutes after it was written, dated more than 30 minutes in the future, or dated more than 30 minutes before the entry sealed ahead of it, raises a "sealed late" alert. A row inserted straight into the table within that window cannot be told apart from a real one; only the file or syslog copy keeps the original. Treat database write access as able to add plausible entries.

**Re-anchor and the one-time setup.** Both ask for your own password and are logged with the previous head. Re-anchor accepts the entries as they are now. Every remaining link must verify, so an entry removed from the middle makes it refuse, but entries removed from the very start or end of the chain are accepted as the new baseline. Check what disappeared first. **Set up the anchor (one time)** is the stricter variant shown only when the last check found the anchor missing: it needs the whole chain to verify as keyed. When entries exist but none is sealed, both forms add **Start a new chain from here**, which accepts them with nothing before that point protected. Details are in [reference chapter 04](../reference/04-users-roles-and-security.md#anchor-and-re-anchor).

**Copy to a file or syslog.** Off by default. The path must be absolute, outside the application folder, end in `.log`, `.jsonl`, `.ndjson`, `.json` or `.txt`, and be writable by the web server. Syslog uses the tag `rivetmsp-audit`. See [reference chapter 04](../reference/04-users-roles-and-security.md#audit-trail-copy-to-a-file).

**What goes wrong**

- **BROKEN after a restore or host move.** Restore tools set the setup anchor aside, so the page reads "anchor missing". Check what disappeared, then Re-anchor. Back up `config/audit_chain_head.json` and its companion `config/audit_chain_head.json.era` together with `config.php` to avoid this. The restore tools move the two files together.
- **Key changed or Key missing.** The settings key is not the one that sealed the chain. Restore the old key; nothing else verifies the chain, and Re-anchor refuses.
- **Re-anchor says the file cannot be written.** Give the web server user write access to `config/` and try again; nothing was changed.
- **BROKEN with no explanation you can find.** Do not Re-anchor to silence it. Restore from a backup if the change was not yours.

**Who can change it.** The Audit trail page, Verify now, Re-anchor and the copy settings are for administrators. Retention is under Compliance. The page is described in [Users, roles and sign-in security](../34-users-roles-security.md#audit-log-and-audit-trail).

## Related guides

- [Encryption keys and the vault](05-encryption-keys-and-the-vault.md)
- [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md)
- [Users, roles and sign-in security](../34-users-roles-security.md#audit-log-and-audit-trail)
- [Compliance](../35-compliance-admin.md)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md#audit-trail)
- [System settings and maintenance](../36-system-settings-maintenance.md)
