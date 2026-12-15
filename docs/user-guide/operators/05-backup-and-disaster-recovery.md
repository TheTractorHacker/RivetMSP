# Backup and disaster recovery

## In one minute

A backup is only useful if it can be opened and restored by someone who is not you, on a server that is not this one. RivetMSP has two backup tools. The **in-app backup** (Administration, Maintenance, Backups) makes a zip you can download. The **encrypted archive** made by `deploy/backup.sh` runs from a systemd timer as root, encrypts everything with a passphrase and can copy itself off the server. Every night a **restore drill** restores the newest backup into a scratch database and checks it, and alerts you if backups are missing, stale or do not restore. For the encrypted archive, the settings key, key file and passphrase are never inside it. The in-app zip does carry the settings key, but only inside a manifest that is encrypted with the backup encryption passphrase, so the passphrase must still be kept somewhere else. Alerts for a stale backup and for a drill that has stopped running are raised by `cron/cron.php` (every 5 minutes), so they need **Enable Cron Job** on. A failed backup or failed off-site copy is reported by `backup.sh` itself, and a failed drill by the drill process itself. Those are raised even with **Enable Cron Job** off, but the alert email still needs the mail queue job running.

## How it works

![Flow chart of the encrypted backup: the timer, the root check, the dump and encryption, the off-site copy, the nightly restore drill and the alerts](../concepts/diagrams/backup-update-and-recovery.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | deploy/templates/itflow-backup.service and .timer; deploy/install.sh, install_backup_timers |
| 2, 3 | deploy/backup.sh main; deploy/lib/common.sh, require_trusted_tooling |
| 4 | deploy/backup.sh do_backup (mysqldump --single-transaction, manifest, table snapshot, optional RMM PostgreSQL dump, uploads) |
| 5, 6 | deploy/backup.sh do_backup (openssl enc, write_settings_key_file); deploy/lib/backup_extras.sh backup_write_checksum |
| 7, 8, 9 | deploy/lib/backup_extras.sh backup_post_steps; deploy/lib/offsite.sh |
| 10 | deploy/lib/backup_extras.sh backup_report_status; deploy/lib/backup_status.php; src/Recovery/BackupStatus.php |
| 11 | deploy/templates/itflow-restore-drill.timer; deploy/restore_drill.sh |
| 12, 13 | cron/restore_drill.php; src/Recovery/RestoreDrill.php, DrillVerifier.php |
| 14, 15, 16 | src/Recovery/RestoreDrill.php (restore_drill.failed alert), RecoveryAlerts.php |
| 16 | src/Recovery/RecoverySettings.php (24 hour repeat) |
| 17, 18 | cron/cron.php, src/Recovery/RecoveryWatch.php (48 hour drill limit), BackupStatus.php watchStale, RecoverySettings.php (26 hour stale default) |

</details>

### The same flow as text

The timer, the drill and the alerts are separate steps. Each can fail on its own, so each one reports on its own.

1. **Cron:** The backup timer fires from 02:30 (up to 10 minutes of random delay) and runs backup.sh as root → go to step 2.
2. **RivetMSP:** Is the script copy owned by root and closed to other users? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with a syslog entry and a failed exit; the app is told the run failed when the web user can be resolved (best effort)
4. **Database:** Dump the database in one consistent snapshot, add uploads and a manifest → go to step 5.
5. **RivetMSP:** Encrypt with the passphrase file; archive readable by root only (security check) → go to step 6.
6. **Server:** Archive, its .sha256 checksum and a separate .settings-key file (stored data) → go to step 7.
7. **RivetMSP:** Is a usable off-site config present? (skipped with --no-offsite) → yes, usable: go to step 8; no config (warning logged) or --no-offsite: go to step 10; config unusable: go to step 9.
8. **Off-site storage:** Copy archive and checksum, check the size, prune old copies (outside service) → copied: go to step 10; failed: go to step 9.
9. **RivetMSP:** Copy failed or off-site config unusable (missing, insecure or unknown method): local archive kept, exit 3 → run still recorded: go to step 10.
10. **Database:** The run is recorded in the backup_runs table with the off-site result; the app raises backup.failed from that record (stored data) → go to step 11.
11. **Cron:** The drill timer fires from 03:30 (up to 5 minutes of delay), checks the checksum and decrypts to a private folder → go to step 12.
12. **RivetMSP:** Restore into a scratch drill_ database with an account limited to such databases (security check) → go to step 13.
13. **RivetMSP:** Compare schema, tables, row counts, one secret and uploads; drop the scratch copy → go to step 14.
14. **RivetMSP:** Did the drill pass? → yes: go to step 15; no: go to step 16.
15. **RivetMSP:** Result and measured restore time shown on Admin > Backup
16. **RivetMSP:** Drill failed: restore_drill.failed alert to the alert email or administrators, repeated at most every 24 hours
17. **Cron:** Separately, every 5 minutes cron.php runs the recovery watch (needs Enable Cron Job on), whether or not a drill ran → too old or no run: go to step 18.
18. **RivetMSP:** Newest good backup older than 26 hours: backup.stale alert; an enabled drill with no finished run for 48 hours: restore_drill.stale alert

## Before you start

- A server built by `deploy/install.sh` (or equivalent) and a shell with `sudo`.
- The root-owned tooling copy at `/usr/local/lib/rivetmsp-deploy` (see [Upgrade and rollback, Step 0](04-upgrade-and-rollback.md#step-0-one-time-setup-of-the-root-tooling)). The backup scripts refuse to run from the web-writable application folder. The examples below use the short form `<tools>` for `/usr/local/lib/rivetmsp-deploy`.
- A place that is **not this server** for the passphrase, the settings key and the key file (a password manager and a sealed printout, readable by two people).
- `mysqldump`, `openssl`, `php` and the `mysql` (or `mariadb`) client on the server; `perl` (reads the settings-key file safely); `rsync` for restores; a resolvable non-root web user (`/etc/rivetmsp/web-user.conf`); a drill account (see the restore drill); `rclone`, `aws` or `sftp` if you copy off-site.
- Docker installs: the encrypted tooling is made for bare metal. Use the in-app backup and a database dump ([Install with Docker Compose](01-install-docker.md#back-up)).

## Set up the encrypted backup

1. Create the passphrase file (only root can read it):
   ```
   sudo install -d -m 700 /etc/itflow
   sudo sh -c 'umask 077; openssl rand -base64 48 > /etc/itflow/backup-passphrase'
   sudo chmod 600 /etc/itflow/backup-passphrase
   ```
   **Copy it off the server now.** A backup whose only passphrase sits on the same disk protects nothing if the disk is lost. The scripts refuse a passphrase file that group or others can read.
2. Install the timers. Either let `install.sh` do it (`--install-backup-timers`, which also creates the passphrase file if missing), or by hand: `sudo deploy/install-trusted-tooling.sh`, then render `deploy/templates/itflow-backup.service`, `itflow-backup.timer`, `itflow-restore-drill.service` and `itflow-restore-drill.timer` with `sed 's|${APP_DIR}|<app-dir>|g'` into `/etc/systemd/system/`, then `sudo systemctl daemon-reload` and `sudo systemctl enable --now <timer>`. Timer names made by `install.sh` are `rivetmsp-backup-<domain>.timer` (from 02:30) and `rivetmsp-restore-drill-<domain>.timer` (from 03:30), not the `itflow-backup.timer` name some other pages use. A second instance on the same box needs its own unit names.
3. Run one backup by hand before you trust the timer:
   ```
   sudo <tools>/backup.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase
   ```
   Options: `--retention-days=N` (default 14; deletes local archives and key files older than N days; each `.sha256` file is removed separately, only after its archive is gone), `--dest=<dir>` (default `<app-dir>/backups`), `--offsite[=<config>]`, `--no-offsite`, `--offsite-retention-days=N`. Output is also in `/var/log/itflow-backup.log`. A refusal from the root-tooling check goes to syslog and the terminal, not to that log.
4. Copy the new `backup-<db>-<timestamp>.settings-key` file **off the server**, separately from the archive and from the passphrase.
5. Turn on the off-site copy (below) and the restore drill (below).

### What a run produces

In `<app-dir>/backups/` (a folder the web server refuses to serve):

| File | What |
|---|---|
| `backup-<db>-<UTC timestamp>.tar.gz.enc` | The archive: the database dump, `uploads/`, `backup-manifest.json` (installation id, a fingerprint of the settings key, the key file's key ids and fingerprints), `table-snapshot.json` (table names and row counts, no data) and, if the RMM data store is PostgreSQL, its dump. AES-256-CBC, PBKDF2 with 600000 rounds. Mode 600, owner root. |
| `...tar.gz.enc.sha256` | Checksum, readable by `sha256sum -c`. |
| `...settings-key` | The settings key from `config.php`, mode 600. **Deliberately not inside the archive.** |

A failed `mysqldump`, or an RMM PostgreSQL connection that cannot be prepared, stops the run: no archive is better than one that silently misses data.

### Copy to a second place (off-site)

While `/etc/itflow/offsite.conf` exists, each run copies the archive and checksum there, checks the size at the destination, and prunes old copies. Create it from the template and edit it:

```
sudo install -m 600 -o root -g root <app-dir>/deploy/etc/offsite.conf.example /etc/itflow/offsite.conf
```

| `OFFSITE_METHOD` | Needs | Credentials |
|---|---|---|
| `rclone` | `rclone`, `OFFSITE_RCLONE_REMOTE` | rclone's own config (`rclone config` as root) or `OFFSITE_RCLONE_CONFIG` |
| `s3` | `aws` command, `OFFSITE_S3_URI` | An AWS-format credentials file (`OFFSITE_S3_CREDENTIALS_FILE`), optional `OFFSITE_S3_ENDPOINT` and `OFFSITE_S3_PROFILE` |
| `sftp` | `sftp`, `OFFSITE_SFTP_TARGET` (`user@host:/dir`), `OFFSITE_SFTP_KEY` | A dedicated key; `OFFSITE_SFTP_KNOWN_HOSTS` is optional (without it root's default known_hosts is used with strict host-key checking), so pin the host key there; `OFFSITE_SFTP_PORT` |
| `local` | `OFFSITE_LOCAL_DIR` | None. Make sure it is really mounted |

`OFFSITE_RETENTION_DAYS` (template value 30) keeps off-site copies longer than the local 14 days. The file holds no secrets and is read as plain `KEY=VALUE` lines. It must be owned by root and not group- or world-writable; otherwise the run counts it as unusable (exit 3, failed alert). Off-site pruning never deletes the last remaining archive: it keeps the newest and logs a warning. Only the archive and its checksum go off-site; the `.settings-key` file does not, so keep it in escrow yourself. A failed copy leaves the local archive in place, raises a `backup.failed` alert and makes the script exit 3, so the systemd unit shows failed.

### The restore drill

1. As a database administrator create the scoped account (any name; the example uses the plain name `rivet_drill`):
   ```sql
   CREATE USER 'rivet_drill'@'localhost' IDENTIFIED BY '<a long random password>';
   GRANT ALL PRIVILEGES ON `drill\_%`.* TO 'rivet_drill'@'localhost';
   FLUSH PRIVILEGES;
   ```
   The browser setup wizard creates the account `rivet_drill_<8 hex>` and turns the nightly drill on only if its database login may create users; otherwise it prints the SQL. Installs made with `deploy/install.sh` (`setup_cli.php`) do not create it, so do the manual steps above. Until the account exists, the drill timer made by `install.sh --install-backup-timers` runs every night and shows a failed unit (exit 2).
2. In the app: Administration, Maintenance, Backups, Restore drill: enter the user and password, tick **Run the restore drill every night**, **Save**, then **Run drill now**. **Run drill now** restores only the newest in-app zip (`itflow_*.zip`); with no in-app zip it fails with "there is no backup archive to restore". See [Reference: Restore drill](../reference/10-operations-and-maintenance.md#restore-drill).
3. The encrypted archives are drilled by `<tools>/restore_drill.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase` (the 03:30 timer runs it). It checks the checksum, decrypts into a private folder, hands it to the PHP drill and shreds the decrypted combined archive; the unpacked folder is removed when the script exits. While the drill runs, the unpacked data (database dump, uploads) is owned by the web user. This script (the timer, `trigger=script`) does not look at the **Run the restore drill every night** switch: with the drill account in place it drills the archive even with the switch off, and without the account it exits 2. Exit code 0 pass or warning, 1 fail, 2 not set up.

The in-app drill has its own nightly schedule too: `install.sh` writes `45 3 * * * www-data php cron/restore_drill.php` into `/etc/cron.d/itflow-<domain>` (log `/var/log/itflow-restore-drill-cron.log`). It drills only the newest in-app zip, only while the **Run the restore drill every night** switch is on, and runs whether or not **Enable Cron Job** is on.

The drill restores into `drill_<date>` (in-app zip) or `drill_<date>_enc` (encrypted archive), compares schema version, table list, row counts (within 5% of the snapshot), one stored secret, the uploads archive, file checksums, the key manifest or settings-key match, a key-ring check and (RivetIT only) a ledger check. A wrong or missing `.settings-key` file fails the drill for an encrypted archive. It always drops the scratch database. It never starts the application against it and never runs integrations, cron, mail or webhooks.

## Check that it worked

- `systemctl list-timers 'rivetmsp-*'` shows both timers with a next run.
- `ls -l <app-dir>/backups/` shows today's `.enc`, `.sha256` and `.settings-key`.
- Administration, Maintenance, Backups: **Newest good backup** is **Fresh**, **Last backup run** is green and **Last restore drill** has a restore time.
- At the off-site destination: the same archive name and size.
- Once a quarter, do the full test in the [quarterly checklist](#quarterly-checklist).

## What is, and is not, in a backup

| Item | In the archive | Where it must be kept |
|---|---|---|
| Database, `uploads/` | Yes | Archive |
| `config.php` (database login, settings key, installation id) | **No** | Offline copy |
| Settings key (`$config_settings_enc_key`) | **No** (fingerprint only) | The `.settings-key` file and escrow |
| Key file `/etc/rivetmsp/keys.json` | **No** (key ids and fingerprints only) | Offline copy; pass it back with `--key-file` |
| Backup passphrase | **No** | Escrow |
| `config/audit_chain_head.json` (audit anchor) | **No** | Copy it with `config.php` |
| Agent program files (RMM module) | No | Publish again after a restore ([Agent build and rings](11-agent-build-and-rings.md)) |
| `backups/rmm-state/` | No | Rebuilds itself |
| Redis | No | Not needed: cache, locks, rate limits |
| nginx, PHP, MariaDB settings, certificates | No | `install.sh` recreates them |

Without the settings key every stored secret (mail and API passwords, webhook secrets, two-factor seeds, the vault master key wrap) reads as empty. See [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) and [Key rotation and escrow](07-key-rotation-and-escrow.md).

## Restore an encrypted archive

Use this on a clean instance (a fresh `install.sh` install, or a throwaway instance for a test). It **replaces the whole database and `uploads/`**. Never point a test restore at a live instance.

1. Check the file: `sha256sum -c backup-<db>-<timestamp>.tar.gz.enc.sha256` in the folder that holds both.
2. Have the passphrase file (mode 600), the `.settings-key` file next to the archive (or name it with `--settings-key-file`), and the offline copy of the key file if the old server had one.
3. Run:
   ```
   sudo <tools>/restore.sh --app-dir=<app-dir> --backup=<path>/backup-<db>-<timestamp>.tar.gz.enc \
     --passphrase-file=/etc/itflow/backup-passphrase --key-file=<path>/keys.json --confirm-restore
   ```
   `--confirm-restore` is required; there is no prompt. The database is dropped and recreated before the import, so if the import fails the database is empty or partial. `--no-pre-restore-backup-confirmed` (used by `install.sh --restore-from` and the Docker `RESTORE_FROM` path) leaves no safety backup, so there is then no way back after a failed import. Without `--no-pre-restore-backup-confirmed` it first takes a safety backup of the current state. That is a full `backup.sh` run: it lands in the same backups folder, is copied off-site if `offsite.conf` exists, and ages out with the normal retention. If it fails, the restore stops before touching anything. Then it decrypts, imports into a freshly dropped and recreated database (so no leftover table survives), moves a fresh-install (genesis) audit anchor aside, replaces `uploads/` with `rsync --delete`, writes the recovered settings key into `config.php` (checked against the manifest fingerprint), installs the key file at `/etc/rivetmsp/keys.json` (mode 0640; only when `--key-file` is given, otherwise it only warns and v3 secrets stay unreadable), and restores the RMM PostgreSQL store if the archive has one. `--unattended` logs to `/var/log/itflow-restore.log` only.
4. It does **not** stop PHP, put the site in maintenance mode or touch cron, and it does **not** run database steps. Do those yourself (recovery order, step 6).

**Undo.** A restore cannot be undone except from the safety backup it took first.

## The recovery order

Use this for a lost server, a rebuild after an attack, or a move to a new host. Keys come before data, the schema before services, and checks before anything talks to the outside world.

0. **Declare and freeze.** Decide who runs the recovery. If the old server is reachable, stop its cron and web service so nothing writes. Note the time of the last good backup: that is your real data loss.
1. **Collect.** Newest archive with its `.sha256` (from the off-site copy), the backup passphrase, the `.settings-key` file, `config.php`, `config/audit_chain_head.json` and the key file copy, all from escrow. Check the archive first.
2. **Provision a clean host.** `sudo deploy/install.sh --domain=<name> ...` ([Install on a server](02-install-baremetal.md)). With `--restore-from`, `--restore-passphrase-file` and `--restore-key-file` the script does steps 3 to 6 for you. This guide asks for PHP 8.5 or newer, but `install.sh` still installs PHP 8.4 ([Install on a server](02-install-baremetal.md)); check the PHP version on a host it built.
3. **Restore the database and `uploads/`** with `restore.sh` as above. A zip made by the in-app backup is restored with the setup wizard's **Restore Backup** step ([First-time setup](../00-first-time-setup.md#restore-a-backup-instead)), which needs an empty database; a host built by `install.sh` without `--restore-from` has already run company setup, and how to reach the wizard's Restore step there is not verified. The runbook in the repository names a script `deploy/restore_admin_zip.sh`; it does not exist in this release.
4. **Check `uploads/`** has files and belongs to the web user.
5. **Config and keys.** Put `config.php` (at least `$config_settings_enc_key` and `$installation_id`) and the key file in place **before the site serves a request**. If the key is missing the restore appears to work but every stored secret reads as empty. `restore.sh` writes the settings key for you when the `.settings-key` file or manifest has it.
6. **Bring the schema forward.** `cd <app-dir>/scripts && sudo -u www-data php update_cli.php --update_db`, then reload PHP-FPM. Repeat the command until it reports the latest version (`install.sh` loops up to 200 times for this). (`install.sh --restore-from` does this itself.)
7. **Agent programs** (only if the RMM module is on). `sudo -u www-data php scripts/endpoint_agent_publish.php <agent .exe> --version <x.y.z> --arch amd64 --activate [--release stable]`, or upload under Administration, Endpoint agent. Installed agents keep working; new installers and self-updates need the file again.
8. **RMM state file** regenerates by itself (open Administration, Endpoint agent, or wait one cron run).
9. **Redis** starts empty. That is fine.
10. **Audit anchor.** The restore moves aside only a fresh-install (genesis) anchor, for example on a placeholder instance made by `install.sh --restore-from`; the audit trail then shows "anchor missing". If the `config/audit_chain_head.json` you put back from escrow belongs to a later chain head than the restored database, expect a chain or anchor mismatch alert instead. Either way, after you have checked the data, use **Re-anchor** on Administration, Audit trail (admin password required). See [Audit log and chain](../concepts/06-audit-log-and-chain.md).
11. **Verify before reconnecting anything.** `/health/ready.php` healthy if enabled; sign in as an administrator; open a client, a ticket, an asset and a document with an attachment; open a stored credential (proves the key); Administration, Maintenance, Scheduled jobs lists the jobs; **Run drill now** passes against the newest in-app zip (it does not test encrypted archives; on a freshly restored host take an in-app backup first, or run `sudo <tools>/restore_drill.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase` by hand).
12. **Only then re-enable the outside world, one piece at a time.**

**Do not run any integration sync (RMM, UniFi, accounting, Comet) before step 11 has passed.** A restored database still holds the production integration settings, queued mail and webhooks. On any restore that is not the one and only production server, quarantine first, in the database:

```sql
UPDATE settings SET config_enable_cron = 0, config_comet_enabled = 0;
UPDATE rmm_integrations SET enabled = 0;
UPDATE unifi_integrations SET enabled = 0;
UPDATE accounting_integrations SET accounting_enabled = 0;
UPDATE webhooks SET webhook_enabled = 0;
DELETE FROM email_queue;
```

This list is not complete. It does not stop the email-to-ticket parser (it has its own Email-to-ticket setting, not **Enable Cron Job**), so a restored database with mailboxes enabled could read production mail and create tickets or replies from the test host: turn that setting off too. It also does not cover the integration worker, Intune, Pax8, Outlook syncs, payment gateways (Stripe and others) or agents reconnecting; check each before first start (not verified in full).

Remove standalone cron lines for integration jobs too, and enable each integration only after you have decided it is the source of truth again.

13. **Record it.** Write down the time each step took and the real data loss.

### Notes on the vault

Credential vault data is protected by each user's own password-derived key plus the settings key. If an administrator's password changed after the backup was taken, that user's vault access needs the password reset to match, or recovery through the application's own vault recovery path.

## Quarterly checklist

Do it on a throwaway server, with only what you would have in a disaster: the off-site copy and the escrow.

- [ ] Date, person, second person watching.
- [ ] Newest archive fetched from the **off-site** destination; checksum passes.
- [ ] Passphrase, settings key and key file obtained from escrow by someone other than the usual administrator.
- [ ] Clean host built with `install.sh`; minutes taken.
- [ ] Database and `uploads/` restored; integrations quarantined before first start.
- [ ] If RMM is on: agent program published again.
- [ ] Verification list (step 11) all green; vault opens.
- [ ] Total time from declared to verified = your measured recovery time. Age of the data = your measured data loss.
- [ ] Anything missing or slow written down and fixed.
- [ ] The throwaway host destroyed (it holds production data).
- [ ] Escrow current and reachable by two people; passphrase rotated if staff left; off-site credentials still work; the compliance check "A restore was proven" is green (it goes stale after 35 days by default, setting `drill_max_age_days`).

## The table snapshot inside every backup

### In one minute

Every backup carries a small file called the **table snapshot** (`table-snapshot.json`). It lists the table names and how many rows the main tables held when the backup was made. It holds no customer data and no secrets. Its job is to let the nightly restore drill check that rows really came back, not only empty tables. A backup made without a snapshot still restores; the drill has no counts to compare. The snapshot is not a rollback point: it is a list of numbers, and you cannot restore from it.

### How it works

1. The backup (the in-app zip or `deploy/backup.sh`) asks the application to read the database's table list and, for the core tables, an exact row count.
2. The result is written as `table-snapshot.json` into the same archive as the dump. In the in-app zip it is encrypted with the backup passphrase like every other entry. For the encrypted archive written by `deploy/backup.sh`, the whole archive is encrypted.
3. If the snapshot cannot be made, the backup still finishes. `deploy/backup.sh` prints a warning that this archive carries no snapshot.
4. The restore drill restores the backup into a scratch database, counts the same tables there and compares.
5. A core table passes when its restored count is within the **Row-count tolerance %** of the recorded count (default 5). Small tables always get a slack of 2 rows. A table that held more than 2 rows and restored empty always fails. A core table missing from the restore fails.
6. A backup with no snapshot is not failed. The row-count check is skipped, and for an in-app zip the drill notes that the backup predates table snapshots.

### Details

- **What is recorded.** For every table (views excluded): the row estimate and the data size in bytes. For 24 core tables an exact count: clients, contacts, users, user_roles, tickets, ticket_replies, assets, invoices, payments, expenses, quotes, products, documents, files, credentials, domains, certificates, software, locations, networks, vendors, training_completions, companies and settings. A core table that does not exist on an install is skipped. The file also records its format version, the time (UTC) and the database name.
- **Tolerance.** Set **Row-count tolerance %** (1 to 50); see [Reference: Restore drill](../reference/10-operations-and-maintenance.md#restore-drill) and [Run the restore drill every night](../reference/10-operations-and-maintenance.md#run-the-restore-drill-every-night).
- **Command line.** The encrypted-archive backup runs the snapshot script as the web user and the root backup script saves its output. You normally never run it by hand.
- **What it is not.** There is no separate snapshot step: the pre-update and pre-restore safety backups are ordinary `backup.sh` runs and carry a snapshot like any other, but it is a list of counts and cannot be used to roll back, so it does not guard against a bad restore on its own. For what to do before an update see [Upgrade and rollback](04-upgrade-and-rollback.md).
- **Not verified.** Whether any other part of the application reads the snapshot besides the restore drill was not found in the code.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| "Refusing to run as root from a tree the web user can modify" | Run from `/usr/local/lib/rivetmsp-deploy` (see Before you start). The refusal goes to syslog and the terminal; the app is told the run failed when the web user can be resolved (best effort). |
| Backup stops with "cannot determine the web user" | `/etc/rivetmsp/web-user.conf` is missing. Run `sudo deploy/install-trusted-tooling.sh --web-user=www-data`. |
| `backup.stale` alert | The newest successful backup is older than 26 hours (setting **Backup stale after (hours)**). Check the timer and the log. |
| Same alert emailed again | Repeats after the **Repeat the same alert after (hours)** setting (24). |
| Drill says "Not set up" | The drill account is missing, wrong (user, password, host), not scoped to `drill_%`, is the application's own account, or the `mysql`/`mariadb` command-line client is not installed. The message after "Not set up" says which. See the drill setup. |
| Decryption failed | Wrong passphrase file, or a damaged archive. Older archives used OpenSSL's default round count; `restore.sh` tries 600000 first and then the old default. |
| Restored, but every secret is empty | The settings key or the key file was not restored. Put them back and reload. |
| Audit trail says anchor missing | Expected when a fresh-install anchor was moved aside. A chain or anchor mismatch means the anchor from escrow is newer than the restored database. Check the data, then Re-anchor. |
| Drill never runs on the in-app zips | The cron line `restore_drill.php` (nightly 03:45) and its log file are missing (the cron log must exist first because `www-data` cannot create files in `/var/log`). |

## Details

- **Recovery targets.** The app has no field for a data-loss or recovery-time target; record your own outside the app and review them each quarter. Your data loss is the age of the newest good backup, that is the time since the last run. The stale alert fires only after 26 hours by default (an alert threshold, not a limit on loss), and the loss is longer if only the off-site copy survives. The drill's restore seconds measure the database import only; host build, DNS and TLS come on top.
- **Alerts.** A failed backup or off-site copy raises `backup.failed`; stale `backup.stale`; a failed drill `restore_drill.failed`; sync problems `integration.sync_failed` and `integration.sync_stale`. Email goes to the **Alert email** or, if blank, every active administrator. The alert and the mail-queue entry are created at once; sending the mail needs the mail queue job. The off-site failure and not-configured alerts reuse the ids `backup.failed` and `restore_drill.failed`. `backup.*` events are covered by the **Backups & system** webhook preset; whether event rules accept the other ids by typing them was not verified. Settings and the **Integration sync watcher** are in [System settings and maintenance](../36-system-settings-maintenance.md#watch-backups-and-test-a-restore) and [Reference: Recovery status, restore drill and alerts](../reference/10-operations-and-maintenance.md#backups-recovery-status-restore-drill-and-alerts).
- **Other backups.** The in-app zip (Administration, Maintenance, Backups) refuses to run until a **Backup encryption passphrase** of 16 or more characters is saved; see [Reference: Backup encryption passphrase](../reference/10-operations-and-maintenance.md#backup-encryption-passphrase) and [Back up RivetMSP](../36-system-settings-maintenance.md#back-up-rivetmsp). Both tools can share the `backups/` folder; `backup.sh` only touches its own `backup-*.enc` files.
- **Where the logs are.** `/var/log/itflow-backup.log`, `itflow-restore.log`, `itflow-restore-drill.log` and `itflow-restore-drill-cron.log` (the in-app drill's cron line).
- **Moving to a new host.** It is the same procedure as recovery, with the old server still running until step 11 passes.

## Related guides

- [Upgrade and rollback](04-upgrade-and-rollback.md)
- [Install on a server (bare metal)](02-install-baremetal.md)
- [CLI reference](06-cli-reference.md)
- [Key rotation and escrow](07-key-rotation-and-escrow.md)
- [Data retention, archive, trash and delete](../concepts/18-data-retention-archive-trash-delete.md)
- [Audit log and chain](../concepts/06-audit-log-and-chain.md)
- [System settings and maintenance](../36-system-settings-maintenance.md#disaster-recovery-and-moving-to-a-new-server)
