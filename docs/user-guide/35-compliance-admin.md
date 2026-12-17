# Compliance administration

RivetMSP helps you prepare for a security assessment of your own company. **Administration → Settings → Compliance** sets how long audit records are kept. **Compliance status** measures this installation against common controls, keeps a checklist for things software cannot see, saves snapshots over time, exports a report for an auditor, and can share one snapshot with your clients in the client portal.

This page covers the provider's own compliance (your company). Compliance work for each client is a different tool; see [Client workflows and client compliance](04-client-workflows-and-compliance-per-client.md).

| | |
|---|---|
| **Where to find it** | Administration → **Settings** → **Access & communication** → **Compliance** and **Compliance status**. The auditor export is the **Printable report** and **Download CSV** buttons on Compliance status. |
| **Who can use it** | Administrators only. The portal view is read-only for client contacts. |
| **Turn it on** | The pages need the latest database update (Administration → **Update**); until then they say so. The monthly snapshot needs the background jobs switched on (**Enable Cron Job** under Settings → Notifications), and the server must also run `cron/cron.php` (the installer schedules it every 5 minutes). Cron does nothing while the switch is off. |

## What it's for

- Keep audit records long enough for a standard you work to (a **retention preset**).
- See, in one place, which technical controls pass or fail today: two-factor sign-in, backups, HTTPS, vault key and more.
- Record the human controls (policy review, risk assessment, restore tests) with who did them, when, and where the evidence lives.
- Show how your position changed over time, hand an auditor a report, and optionally show clients a reduced version.

**What it is not.** It is a self-assessment. It is not a certification or an audit opinion, a preset does not make an organization compliant on its own, and the control references are indicative starting points: confirm them against the current text of each standard. Nothing here is legal advice.

## A quick tour

Both pages are tiles in the Settings directory.

![The Settings directory with Security, Compliance and Compliance status marked](images/access/30-settings-directory.png)

*Figure 1 — Administration → Settings, group **Access & communication**. (1) Security (see [Users, roles and sign-in security](34-users-roles-security.md)). (2) Compliance: retention. (3) Compliance status.*

### Compliance (retention)

![The Compliance settings page with the preset, audit recording switch and retention days marked](images/access/31-compliance-settings.png)

*Figure 2 — Settings → Compliance. (1) Preset. (2) Record the audit trail. (3) Audit trail retention. (4) Activity log retention. (5) Save. Below the form, **In effect now** shows what is enforced. Example data.*

The badge at the top right shows the chosen preset (**No preset** or its name).

| Field | Meaning |
|---|---|
| **Preset** | **No preset**, **ISO/IEC 27001**, **SOC 2**, **PCI DSS**, **HIPAA** or **NIST 800-171 / CMMC**. A preset sets a **minimum** retention. |
| **Record the audit trail** | Records sign-in events (success, failure, blocked, two-factor failure) and changes made on this page. Any preset keeps it on. |
| **Audit trail retention** | Days before audit trail records are deleted. 0 keeps them forever. 0 to 36500. |
| **Activity log retention** | Days before the activity, app and sign-in logs, the webhook delivery log and finished background jobs are deleted. 0 keeps everything. It is the same setting as **Security → Log retention**, whose label reads "days before app/audit/auth logs are deleted by the hourly cleanup". |

The preset minimums come from the code:

| Preset | Minimum | Why |
|---|---|---|
| ISO/IEC 27001 | 365 days | The usual audit-evidence horizon; the standard itself sets no number. |
| SOC 2 | 365 days | Covers a typical audit window. |
| PCI DSS | 365 days | PCI DSS requirement 10.5.1. |
| HIPAA | 2190 days (6 years) | The HIPAA documentation period. |
| NIST 800-171 / CMMC | 365 days | A common choice; the standard requires retention but sets no number. |

Under a preset, a positive number below the minimum is raised to it when you save, and the page says so ("raised to 365 days"). Whatever the preset, the audit trail is never deleted sooner than 90 days: with **No preset**, a lower positive number is raised to 90 at cleanup time, and the page does not show that. Keeping records forever (0) is always allowed. Saving a change is recorded in the Audit trail. **In effect now** shows the effective audit and activity retention (with a **raised from** badge when a preset overrode your number), the preset minimum, and how many audit records exist with the oldest and newest times. The page and the **Security → Log retention** card call this the "hourly cleanup"; in code it is the retention step of the main cron run, so it happens on every main cron run (every 5 minutes by default, and only while **Enable Cron Job** is on), not on a nightly or hourly timer. Activity logs are cleaned on every such run. The audit trail is cleaned at most once a day, and only while the hash chain verifies and a signed anchor exists. A **BROKEN**, **Key changed** or missing-anchor status stops audit trail deletion until an administrator resolves it. **Entries not covered** does not stop it. The tamper check on those records (the hash chain, its anchor and **Re-anchor**) is on the Audit trail page; see [Users, roles and sign-in security](34-users-roles-security.md#audit-log-and-audit-trail). The audit recording switch is the global **Record the audit trail**; with no preset, turning it off stops audit events, including the `compliance.*` ones.

### Compliance status

![The top of Compliance status with the three buttons and two framework score tiles marked](images/access/32-compliance-scores.png)

*Figure 3 — Settings → Compliance status. (1) Printable report. (2) Download CSV. (3) Save snapshot. (4) The **All frameworks** score. (5) A framework tile: select one to filter the whole page to that standard. Example data.*

The tiles show a score for **All frameworks** and for each framework: **ISO/IEC 27001:2022**, **SOC 2 (2017 Trust Services Criteria)**, **PCI DSS v4.0**, **HIPAA Security Rule** and **NIST SP 800-171 Rev 2 / CMMC Level 2**. Under each score: how many checks pass, need attention and fail, and how many checklist reviews are current. The score is the share of listed controls with evidence. An automatic check counts 1 for Pass and 0.5 for Needs attention; Fail and Could not check count 0, and not applicable checks are left out. A checklist item counts 1 if Current, 0.5 if Due soon, and 0 if Overdue or Never reviewed. In the demo, 7 pass and 1 needs attention (7.5) plus 9 current reviews make 16.5 of 27 controls, which is 61.1%. The score colour is green from 80%, amber from 50%, red below.

#### Automatic checks

These read this installation's own settings and records.

![The Automatic checks table filtered to PCI DSS](images/access/33-automatic-checks.png)

*Figure 4 — Automatic checks (filtered to PCI DSS). (1) Check: the name, area and why it matters. (2) Result. (3) Finding, with detail. (4) **Fix this** opens the page that can change it. The last column lists the control references. This demo runs over plain HTTP with no backups yet, so several checks fail; that reflects the demo setup, not a fault.*

| Check | What it looks at |
|---|---|
| **Audit trail is recording** | Whether audit recording is on and how many events were recorded in the last 30 days. |
| **Log retention meets the chosen standard** | Whether your retention numbers meet the preset minimum. With **No preset** it asks you to choose a standard. |
| **Multi-factor authentication for every agent** | Active technicians with an authenticator app, a passkey or a single sign-on provider. A single sign-on account counts as protected without checking that the provider enforces MFA, and a user with an authenticator or passkey counts even if it is not required. |
| **Administrators use MFA** | The same, for administrator roles only. |
| **Administrator accounts are kept few** | Passes with three or fewer active agents, even if all are administrators; with more, warns when more than half are administrators. |
| **Sign-in sessions are limited** | Passes at 7 days (10080 minutes) or less, warns up to 30 days, fails above. |
| **Traffic is encrypted (HTTPS only)** | Whether HTTPS-only is on in `config.php`. |
| **Credential vault has a canonical key set** | Whether the canonical vault key date is recorded. |
| **Backups run, are encrypted and are fresh** | The newest successful backup: its age, whether scheduled backups and an off-site copy are on, and whether the file is encrypted. Fails with no backup or one older than 14 days. |
| **A restore was proven in the last 35 days** | The result of the nightly restore drill. It needs its own job (`cron/restore_drill.php`, scheduled nightly by the installer) and a scoped drill account, both set up on **Administration → Backup**. It fails with "No restore has ever been tested." until the drill is enabled, and is not applicable while the drill table is missing (run the database update). A drill result of warn counts as a pass. |
| **API keys expire** | API keys with no expiry or already expired. |
| **No dormant agent accounts** | Active agents with no recorded sign-in in 90 days. Accounts created less than 90 days ago are skipped. The check reads the sign-in log, so an Activity log retention below 90 days makes active agents look dormant. |
| **Security events are collected from Windows devices** | Whether the endpoint log presets for security events are enabled (appears with the endpoint module). |
| **Application and database are up to date** | Whether the database version matches the code. |

Results are **Pass**, **Needs attention** (amber), **Fail** (red), **Could not check** (red, counted as a fail in the tiles) or not applicable (grey). **Fix this** shows only for Needs attention and Fail results, and opens Users, Roles, Security, Backup, API Keys, Endpoint agent settings or Database updates. Several checks only fail until you act on them: for example, switching on scheduled encrypted backups (see [System settings and maintenance](36-system-settings-maintenance.md)) fixes the backup check.

#### Manual checklist

![The Manual checklist with one Record review form open](images/access/34-manual-checklist.png)

*Figure 5 — The Manual checklist. (1) State. (2) A state badge. (3) **Record review** opens a form under the row. (4) **Reviewed by**. (5) **Note / evidence**. The other fields are **Reviewed on** and **Next due (optional)**. Example data.*

The checklist holds 13 items software cannot see, each with a review interval: information security policy (365 days), risk assessment (365), user access review (90), leaver process (180), backup restore test (180), disaster recovery and continuity plan (365), incident response plan (365), vulnerability scan or penetration test (365), supplier and sub-processor review (365), security awareness training (365), physical security (365), data classification (365) and encryption key management (365).

To record a review:

1. Select **Record review** on the row.
2. Check **Reviewed by** (it starts as your name) and **Reviewed on** (the form limits the date to today; the server allows at most one day ahead to cover time zones).
3. Optionally set **Next due**, otherwise the next review date is worked out from the interval.
4. Add a **Note / evidence**: a link, or where the document lives.
5. Select **Save**.

The state is **Current**, **Due soon**, **Overdue** or **Never reviewed**. The **Last review** column shows the date, reviewer, next due date and note. Each new review is added to the history; earlier ones are kept. For a checklist item, **Due soon** starts min(30, interval ÷ 4) days before the due date: 22 days for a 90-day item, 30 days for the 180- and 365-day items. Recording a review is written to the Audit trail (`compliance.review_recorded`).

#### Snapshots

A snapshot freezes the results so you can show how your position changed. **Save snapshot** takes one now (**Manual**). One is also saved automatically each calendar month (**Monthly**) by the background job. Snapshots are kept and never deleted by retention, but the **Snapshots** table lists only the latest 12, so older ones cannot be opened or shared from the page.

![The Snapshots table with a published snapshot and a Share form open](images/access/35-snapshots.png)

*Figure 6 — Snapshots. Columns: **Taken**, **How**, **Version**, **All frameworks** (the score). (1) The shared-snapshot box above. (2) **Report** opens the printable report of that snapshot. (3) **CSV**. (4) **Share** opens a form to publish it. The published one shows **Published**. Example data.*

### Share a snapshot with clients

1. In **Snapshots**, select **Share** on the snapshot you want to show.
2. Type an optional message ("shown above the report").
3. Select **Publish this snapshot**.

Only one snapshot is shared at a time; publishing another replaces it. **Stop sharing** (in **Shared on the portal**) withdraws it.

![The Shared on the portal card with the Stop sharing button](images/access/36-shared-on-portal.png)

*Figure 7 — **Shared on the portal** names the snapshot and when it was published.*

Clients see a reduced view: framework scores (frameworks with no score are hidden), the title and result of each automatic check, and the status and last-review date of each checklist item. Each item also shows its category, responsible party and framework tags. Details, counts, account names, reviewer names and notes are never shared. The snapshot does not update on its own, so review it first and publish a newer one when things change. The published snapshot is one shared record: every client contact in the portal sees the same view, including check titles and results for items such as HTTPS, MFA and backups. Withdrawing it with **Stop sharing** does not recall anything a client already saved or printed.

![The client portal Security page showing the client's own compliance and the provider's security posture](images/access/38-portal-security.png)

*Figure 8 — What a client contact sees under **Security** in the client portal. The top block, **Your compliance**, is the client's own shared report (see the per-client guide). **Our security posture** is the snapshot you published, with its message. This is a portal example with demo data.*

The **Security** link appears in the portal menu only when something is shared with that client: a snapshot published here, or a report published for that client. See [Client portal](32-client-portal.md).

### Auditor export

**Printable report** and **Download CSV** (and **Report** and **CSV** on each snapshot) export the live status or a saved snapshot. Both can be limited to one framework by choosing its tile first. Each export is recorded in the Audit trail. Both exports are for administrators only (others get 403). The printable report is served with a restrictive content security policy, cannot be framed and is not cached. A live status is not stored, so exporting it later gives different numbers.

![The printable compliance status report](images/access/37-auditor-report.png)

*Figure 9 — The printable report opens in a new tab: a summary table by framework, the automatic checks with findings and control references, and the manual checklist. Print it to PDF from the browser if an auditor wants a file.*

The report says it is a point-in-time self-assessment and not a certification, attestation or audit opinion. The CSV holds the same rows for a spreadsheet.

## What the catalog contains and how checks run

### In one minute

The **catalog** is the fixed list of everything Compliance status measures: 14 automatic checks (13 when the endpoint module is not loaded) and 13 manual checklist items. Each entry has a name, an area (for example Access control or Resilience), a one-line reason it matters, and control references for the frameworks it supports. The automatic checks read this installation's own settings and records, so the answer is about your system today, not about a policy document. Two checks run before the rest of the list and the others are **callback checks**: a named question with a small piece of code behind it that returns one result. Backup compliance is the check that reads the backup run log and looks at the backup file itself, because a switch being on does not prove a backup finished.

### How it works

1. You open **Compliance status** (or the monthly job saves a snapshot).
2. RivetMSP builds the catalog from this installation's settings and runs every automatic check in turn.
3. Each check returns **Pass**, **Needs attention**, **Fail**, not applicable or **Could not check** (the check could not run), with a finding and sometimes a **Fix this** page.
4. The manual items are added from the latest recorded review of each.
5. Scores are worked out per framework.

![Flow of the backup compliance check from opening Compliance status to a Pass, Needs attention or Fail result](concepts/diagrams/compliance-backup-check.png)

### The same flow as text

1. **You:** Open Compliance status → go to step 2.
2. **RivetMSP:** Run every automatic check, one after another → go to step 3.
3. **Database:** Read the newest successful run in the backup run log (stored data) → go to step 4.
4. **RivetMSP:** Is the log missing or unreadable? → yes: go to step 5; no: go to step 7.
5. **RivetMSP:** Show Needs attention: not available
6. **RivetMSP:** Can the web process read the newest run's file, and is it a plain zip, gzip or tar? (security check) → yes: go to step 9; no: go to step 10.
7. **RivetMSP:** Is there a successful backup on record? → no: go to step 8; yes: go to step 6.
8. **RivetMSP:** Show Fail: no successful backup
9. **RivetMSP:** Mark the backup as not encrypted → go to step 11.
10. **RivetMSP:** Keep the assumption that it is encrypted (also when the file is missing, unreadable or unrecognised) → go to step 11.
11. **RivetMSP:** Older than 14 days, or not encrypted? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Show Fail with the age and notes
13. **RivetMSP:** Older than 8 days, schedule off or no off-site copy? (security check) → yes: go to step 14; no: go to step 15.
14. **RivetMSP:** Show Needs attention with the notes
15. **RivetMSP:** Show Pass

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | src/Compliance/ComplianceService.php, functions assess and catalog |
| 3, 7 | src/Compliance/Backup/RivetMspBackupFactsProvider.php, functions backupFacts and newestGoodRun |
| 4 | src/Compliance/Backup/RivetMspBackupFactsProvider.php (missing table), src/Compliance/ComplianceCatalog.php, check `backups` |
| 6, 9, 10 | src/Compliance/ComplianceService.php, function backupFacts (no file name: no read); vendor/rivet/rivet-core/src/Compliance/Backup/ArtifactCheckedBackupFactsProvider.php and BackupEncryptionInspector.php |
| 8, 11-15 | src/Compliance/ComplianceCatalog.php, check `backups` (14 and 8 day limits) |

</details>

### Details

**What a callback check is.** One entry in the catalog made of an identifier, a title, an area, a "why it matters" sentence, the control references per framework, and the code that decides the result. The Automatic checks table above lists them by title. **Audit trail is recording** and **Log retention meets the chosen standard** are the two checks that do not use this wrapper; every other automatic check does. If the code of any check fails with an error, that check shows **Could not check** (red) with "This check could not run." and no technical message; the other checks still run. It scores 0 like a fail and the tile counts it as a fail, and not applicable checks are left out of the score.

**Control references.** The catalog says they are indicative starting points, not a mapping reviewed by an assessor. Confirm them against the current text of each standard.

**Backup compliance, in detail.** The check uses the newest successful run in the backup run log, written by both backup paths (the server script and the in-app backup). It never uses the scheduled-backup switch as proof of a backup. In-app scheduled backups need **Enable Cron Job** and cron to run.

| Result | When |
|---|---|
| **Needs attention**, "Not available" | The backup run log does not exist yet (run the database update) or cannot be read, or the backup files could not be checked. |
| **Fail**, "No successful backup is on record." | The log exists but no run has finished successfully. |
| **Fail** | The newest successful backup is older than 14 days, or its file is found not to be encrypted. |
| **Needs attention** | Older than 8 days, or scheduled backups are off (**Enable automatic backups via cron** on **Administration → Backup**, card **Scheduled Backups**), or the last run made no off-site copy. |
| **Pass** | 8 days old or less, scheduled backups on, an off-site copy made, and the file not found to be unencrypted. |

The finding lists notes such as "scheduled backups on", "off-site copy on" and the encryption method.

- **Off-site** counts only when the run's off-site result starts with "ok".
- **Encryption**: RivetMSP assumes the run is encrypted (the run log has no encryption column), then reads the first 512 bytes of the newest run's file in `backups/` when the web process can read it. Only a recognised plain container (zip, gzip, tar, SQL dump and so on) flips it to not encrypted. An unreadable, missing or unrecognised file is not penalised and keeps the assumed encrypted state. The server script writes a root-only encrypted file that the web process cannot open, so it keeps the assumption. The in-app backup is a readable zip, so it is reported as not encrypted and the check fails until you use the server script backup. The file read is skipped when the run has no file name. See [System settings and maintenance](36-system-settings-maintenance.md).
- **Retention** of backups is not recorded per run, so the check does not judge it.
- **Restore proof** is a separate check, **A restore was proven in the last 35 days**: it passes when the nightly restore drill has passed (or warned) within 35 days and fails otherwise, with a message that says which step to take on **Administration → Backup**.

**Who can change it.** The thresholds (14 days, 8 days, 35 days, 90 days for dormant agents) are fixed in the code, not settings. Only the schedule switch and your backup setup change the result. Compliance status itself is for administrators only.

**Not verified.** Whether the backup must also cover the separate endpoint data store (PostgreSQL) is passed to the check as a fact, but the check text does not use it, so this guide does not describe a result for it.

## Common tasks

### Choose a retention preset

1. Go to **Administration → Settings → Compliance**.
2. Choose the **Preset** that matches the standard you work to.
3. Leave **Record the audit trail** on.
4. Check **Audit trail retention** and **Activity log retention**. Numbers below the minimum are raised when you save.
5. Select **Save** and read the message. **In effect now** shows the result.

### Work through a failing check

1. Open **Compliance status** and read the **Finding** and detail.
2. Select **Fix this** when it is offered (it opens Users, Roles, Security, Backup, API Keys, Endpoint agent settings or Database updates, and shows only for Needs attention and Fail).
3. Make the change, then reload Compliance status to see the result.
4. When it passes, select **Save snapshot** to capture the new position.

### Prepare for an assessment

1. Record every checklist review with a note that says where the evidence is.
2. Fix the failing checks you can, and write down why the others are accepted.
3. Save a snapshot and open its **Report**.
4. Give the auditor the report and the CSV. Share the snapshot in the portal if clients ask how you protect their data.

## Reference

| Item | Value |
|---|---|
| Frameworks | ISO/IEC 27001:2022, SOC 2, PCI DSS v4.0, HIPAA Security Rule, NIST SP 800-171 Rev 2 / CMMC Level 2 |
| Automatic checks | 14 (13 when the endpoint module is not loaded) |
| Manual checklist items | 13, intervals 90, 180 or 365 days |
| Retention presets | None, ISO 27001, SOC 2, PCI DSS (365 days), HIPAA (2190 days), NIST 800-171 (365 days) |
| Retention range | 0 (forever) to 36500 days |
| Snapshots | Manual or one per calendar month; kept forever; one can be shared |
| Audit events written | `compliance.settings_changed`, `compliance.snapshot_taken`, `compliance.report_exported`, `compliance.report_published`, `compliance.report_unpublished`, `compliance.review_recorded` |

## Tips and good practice

- Start with the retention preset, then fix the cheap automatic checks (two-factor, API key expiry, dormant accounts).
- Write the evidence in the note ("policy v3 in the Policies library"), instead of a bare "done".
- Record the review on the day it happens. The form does not accept a later day.
- Treat a score as a to-do list, not a grade. Two frameworks can show the same number when the same controls cover both.
- Review a snapshot before sharing it: clients see check titles and results, so fix or explain the red items first.
- The monthly snapshot only happens when the background jobs run (**Enable Cron Job** on and `cron/cron.php` scheduled).

## Related guides

- [Users, roles and sign-in security](34-users-roles-security.md): two-factor, sessions, vault key, audit log and audit trail.
- [Client workflows and client compliance](04-client-workflows-and-compliance-per-client.md): the same idea for each client.
- [Client portal](32-client-portal.md): the Security page clients see.
- [System settings and maintenance](36-system-settings-maintenance.md): backups, cron and updates, which several checks read.
- [Settings reference: Compliance status](reference/04-users-roles-and-security.md#compliance-status): the checklist fields.
