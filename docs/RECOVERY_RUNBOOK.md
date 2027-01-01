# RivetMSP recovery runbook

What to do, in what order, when the server is gone or the data is wrong, and how the backups that make that possible are monitored,
tested and copied off the box. Written for the person on call, so the recovery order (section 6) stands on its own.

Related: `deploy/README.md` (installing a host and the scripts), [UPDATING.md](UPDATING.md), [REDIS.md](REDIS.md),
[RMM_MODULE.md](RMM_MODULE.md).

## 1. RTO and RPO statement (template)

Fill this in once, review it each quarter, and keep the filled copy with the key escrow (section 8). Numbers in *italics* are
measured by the system; do not guess them.

| | Target | Basis |
|---|---|---|
| **RPO** (data we can lose) | `__ hours` | Backup schedule: in-app `daily` (Admin > Backup) and `deploy/backup.sh` at 02:30. Worst case is one schedule interval plus the stale limit (26 h by default). If the off-site copy is the only survivor, add the off-site interval. |
| **RTO** (time to be working again) | `__ hours` | *Measured restore time* (Admin > Backup > Restore drill, "Last restore drill") **plus** host provisioning (`deploy/install.sh`, about `__` min), DNS/TLS, verification (section 6, step 10) and the human decision time. The drill measures the database import only; it is the part that grows with the data. |
| **Scope** | | Ticketing, clients, assets, documentation, vault, billing, integrations (see section 3 for what is and is not in a backup). |
| **Owner / decision maker** | `__` | Who declares a recovery and who is the second pair of eyes. |
| **Last proven restore** | *date from the drill* and `__` (manual quarterly test, section 7) | |

Statement to give a customer or auditor, once the blanks are filled: "RivetMSP is backed up daily with copies kept off the server. A
restore of the newest backup is proven every night into an isolated scratch database and the result (including restore time) is
recorded. Our recovery point objective is `__` hours and our recovery time objective is `__` hours; both are tested every quarter
by a full restore onto a clean server."

## 2. How backups are made, watched and tested

| Piece | Where | What it does |
|---|---|---|
| In-app backup | Admin > Backup; `cron/cron.php` when scheduled | Zip with `db.sql`, `uploads.zip`, `version.txt` (SHA-256 of both, DB version), `table-snapshot.json` (table names and counts, no data) and, once backups are passphrase-protected, the encrypted key manifest. Readable by the web user. |
| Encrypted backup | `deploy/backup.sh` (systemd timer, root) | `backup-<db>-<UTC>.tar.gz.enc` (AES-256, passphrase file), a `.sha256` checksum file beside it, `root:root 600`. Optional off-site copy (section 5). |
| Status record | table `backup_runs` | Every run, either tool: started, finished, kind, file, size, SHA-256, ok, error, off-site result. A run that dies half way is closed as failed. |
| Failure alert | in-app notification, email, event | A failed run or off-site copy raises `backup.failed`. De-duplicated: the same problem is mailed at most once per **24 hours** (setting *Repeat the same alert after*; the first occurrence is immediate), and a recovery is announced once. Email goes to the **Alert email** (Admin > Backup > Restore drill) or, if blank, every active administrator. |
| Stale alert | `cron/cron.php` | The newest successful backup (record or file) older than **26 hours** (setting) raises `backup.stale`. |
| Sync alerts | same watcher | RMM (Tactical, Level, Action1, Sophos Central) and UniFi syncs. **Failing**: the last 3 runs all ended in a real error (a failed run with a message; not the "Endpoint agent devices are managed from the device page" line an external loop can write). **Stale**: no run in 3x the expected interval. **Dormant**: newest run older than 14 days (setting): no email, listed as "dormant since <date>" with Mute / Forget history; at most one "no longer running" notice per 30 days, and only when it was healthy and has just gone quiet. Raise `integration.sync_stale` / `integration.sync_failed`. Integration types without a vendor API (`rivetit_agent`) are never watched. Per-integration state, mute and expected interval: Admin > Backup > *Integration sync watcher* (section 2a). |
| Restore drill | `cron/restore_drill.php` nightly (in-app zip); `deploy/restore_drill.sh` (encrypted archive, root) | Section 4. Result in `restore_drill_log`, shown on Admin > Backup, and read by the Compliance check "A restore was proven in the last 35 days". |

Events `backup.failed`, `backup.stale`, `restore_drill.failed`, `integration.sync_failed`, `integration.sync_stale` can be sent to any
webhook or event rule (Admin > Webhooks / Event rules; type the id, they are not in the picker's catalogue yet).

### 2a. Integration sync watcher, and external sync scripts

Admin > Backup > **Integration sync watcher** lists every enabled RMM and UniFi integration with its state (healthy, failing, stale, dormant, muted), last run, expected interval and the reason. Administrators can **Mute** an integration, **Forget history** of a dormant one (removes its old sync-log rows and alert state), or **Edit** it to declare how often it is expected to run (hours) and leave a note. Every change is written to the audit log. Overrides live in `recovery_watch_overrides` (DB 2.6.92). Settings: *Dormant after* (days, default 14, 0 = never) and *Repeat the same alert after* (hours, default 24).

If something **outside the application** syncs an integration (a cron script, a systemd timer), the watcher cannot see it unless the script records its runs. Pick one:

1. **Write the run log.** Insert a row into `rmm_sync_log` (RMM) or `unifi_sync_log` (UniFi) when the script starts (`status = 'running'`), then set `finished_at`, `status` (`success`, `partial` or `failed`) and, for a failure, `errors` to the real message. The watcher then sees every run, and a genuine failure alerts.
2. **Declare the interval.** A script that writes the log but runs on its own schedule (daily, say) is judged against the global 15-minute RMM interval unless you open the integration's *Edit* row and set *Expected to run every* (24 hours for a daily script). With a declared interval the integration is checked against three times that interval and is never dormant: a declared script that stops is reported as stale. A script that does **not** write the log cannot be seen at all: after 14 days the integration shows as dormant (no email), or **Mute** it straight away.

Any script that copies the application's "sync all enabled integrations" loop **must skip `type = 'rivetit_agent'`** (endpoint agent devices are managed from the device page and have no vendor API; the RMM client factory refuses them with "Endpoint agent devices are managed from the device page, not through an RMM client."). Never write that refusal into another integration's log row. The watcher ignores such rows and never watches `rivetit_agent`, but they still pollute the log.

## 3. What is, and is not, in a backup

| Item | In the in-app zip | In `backup.sh` archive | Notes |
|---|---|---|---|
| Database | yes (`db.sql`) | yes | One consistent snapshot. |
| `uploads/` | yes (`uploads.zip`) | yes (`uploads/`) | |
| `config.php` | **no** | **no** | Holds DB credentials and the settings key (KEK). Keep a copy in escrow (section 8). |
| Settings key (`$config_settings_enc_key`) | **Hardened backups:** only inside the passphrase-encrypted `backup-manifest.json.enc`. **Older zips:** not in the zip at all. | **Hardened `backup.sh`:** a separate `backup-<db>-<timestamp>.settings-key` file next to the archive (0600; move it off the server), the manifest holds a fingerprint only. **Older archives:** in a plain `backup-manifest.json` inside the encrypted archive | Without it, every stored secret (SMTP/IMAP, RMM, webhooks, vault master key, TOTP) is unreadable. Where the key is not inside the archive, the `.settings-key` file or your escrow copy is the only copy. The restore drill checks whichever form it finds against the key it has (*Settings key for this backup*) and skips the check for a zip that has no key manifest. |
| Backup passphrase | no | no | Never inside what it protects. Escrow. |
| Endpoint-agent binaries (when the RMM module is on) | no (`uploads/` only has what was uploaded there) | no | Re-publish (section 6, step 7). |
| `backups/rmm-state/` (RMM module) | no (excluded) | no | A cache of the RMM switch; regenerated (step 8). |
| Redis | no | no | Not needed: cache, locks and rate limits only. A restore starts with it empty. |
| nginx / PHP / MariaDB configuration, certificates | no | no | `deploy/install.sh` recreates them; custom vhost changes live in your config management or this repo's `deploy/templates`. |

## 4. The restore drill

### What it proves
Every night the newest backup is restored into a scratch database `drill_<yyyymmdd>` and checked:

1. archive opens; `db.sql` and `uploads.zip` SHA-256 equal `version.txt`;
2. restored schema version equals what `version.txt` recorded;
3. table list equals the live one (a missing table is a failure on the same schema, a warning if the backup is from an older schema);
4. row counts of the core tables (clients, contacts, users, tickets, assets, invoices, payments, documents, credentials, ...) within **5%**
   (setting) of the exact counts stored in the backup's `table-snapshot.json` (small tables get a 2-row slack; an emptied table always fails);
5. an audit/training ledger chain, where the install has one (RivetMSP has none, so this check always shows *skipped* here);
6. one stored secret decrypts with the current key;
7. the backup's settings key matches the one in use (when the backup carries a key manifest or a `.settings-key` file is supplied);
8. `uploads.zip` opens, and a deterministic sample of files passes its CRC check.

It **always** drops the scratch database and deletes its temp files, records the measured restore seconds (the RTO figure), and raises
`restore_drill.failed` on a failure. It **never** starts the application against the scratch database and never runs integration
syncs, cron jobs, mail or webhooks against it: it uses plain SQL reads and the `mysql` client.

### Setup (once)
The drill uses its own database account, which can create and fill only databases named `drill_*`. It has no rights on the live
database, so a mistake cannot touch live data. As the database administrator:

```sql
CREATE USER 'rivet_drill'@'localhost' IDENTIFIED BY '<a long random password>';
GRANT ALL PRIVILEGES ON `drill\_%`.* TO 'rivet_drill'@'localhost';
FLUSH PRIVILEGES;
```

(The SQL above uses the plain name `rivet_drill` as an example; any name works, as long as it is the one you enter in the panel. An install set up before this change keeps its `rivet_drill` account.) The web setup wizard (`/setup`) does this for you when it sets up the database: it creates a per-install account named `rivet_drill_<8 hex>` (derived from the database name and host, so two installs on one database server never share one), stores its password encrypted and turns the nightly drill on. If setup's database account may not create users, the drill stays off and setup prints the SQL to run. A command-line install (`scripts/setup_cli.php`, which `deploy/install.sh` uses) does not create the account: the drill stays off until you do. In that case, and if the wizard could not create it, run the SQL above, then go to Admin > Backup > Restore drill: enter the user and password (the password is stored encrypted), tick **Enable**, Save, and press
**Run drill now**. Until the account exists the page shows "Not set up" with these steps, and the drill reports `not configured`; it
never fails silently. Needs the `mysql` or `mariadb` command-line client on the server and enough free disk in the temp directory for
`db.sql` (and for `uploads.zip`, which is only opened for the sample check when there is room).

The account name `drill_*` is a dedicated namespace: leftovers from an interrupted run are dropped at the next drill. No `CREATE USER`
privilege is needed or wanted; the scoped account itself is the throwaway identity.

Schedule: `deploy/install.sh` adds `restore_drill.php` to the instance's cron file (03:45; it does nothing while the drill is off) and creates its log file. To
add it by hand: `45 3 * * * www-data /usr/bin/php <app>/cron/restore_drill.php >> /var/log/itflow-restore-drill-cron.log 2>&1`, and **create that log file first**
(`install -m 640 -o www-data -g adm /dev/null /var/log/itflow-restore-drill-cron.log`): cron's redirect cannot create a file in `/var/log`, and a missing log file silently stops the job.

### The encrypted archives (root)
`deploy/restore_drill.sh --app-dir=<app> --passphrase-file=/etc/itflow/backup-passphrase` drills the newest `backup-*.tar.gz.enc`: checks
its `.sha256`, decrypts into a private `0700` directory, hands it to `cron/restore_drill.php --extracted-dir=...`, and shreds the
decrypted copy. A checksum mismatch or a wrong passphrase is recorded as a failed drill. Timer: `deploy/templates/itflow-restore-drill.{service,timer}`
(03:30, an hour after the backup timer); `deploy/install.sh --install-backup-timers` renders both pairs.

## 5. Off-site copies of the encrypted backup

The local disk shares the server's fate. `deploy/backup.sh` copies each archive and its checksum off the machine when
`/etc/itflow/offsite.conf` exists (or `--offsite=<file>`; `--no-offsite` skips it for one run):

```
install -d -m 700 /etc/itflow
install -m 600 -o root -g root deploy/etc/offsite.conf.example /etc/itflow/offsite.conf   # edit
```

| Method | Needs | Credentials |
|---|---|---|
| `rclone` | `rclone` | rclone's own config (`rclone config`, run as root; optionally `OFFSITE_RCLONE_CONFIG`) |
| `s3` | `aws` CLI | AWS-format credentials file (`OFFSITE_S3_CREDENTIALS_FILE`); `OFFSITE_S3_ENDPOINT` for non-AWS S3 |
| `sftp` | `sftp` | a dedicated key file; the host key pinned in a known_hosts file |
| `local` | a mounted directory | none (make sure it is really mounted) |

After each local backup it uploads the archive and `.sha256` (an upload is renamed into place only when complete), verifies the size at
the destination, then deletes off-site archives older than `OFFSITE_RETENTION_DAYS` (default: `--retention-days`). Retention is judged from
the timestamp in the file name, touches only `backup-*.tar.gz.enc[.sha256]`, and never removes the last remaining archive. A failed copy
leaves the local archive intact, is recorded in `backup_runs.run_offsite_result`, raises `backup.failed`, and makes the script exit 3 so
the systemd unit shows as failed. The in-app backup has its own S3 upload (Admin > Backup > Remote Storage).

Prove the off-site copy works by restoring **from it**, not from the server (section 7).

### Installing the timers
`deploy/install.sh --domain=... --install-backup-timers` creates `/etc/itflow/backup-passphrase` if missing (**copy it offline
immediately**), and installs and enables `rivetmsp-backup-<domain>.timer` (02:30) and `rivetmsp-restore-drill-<domain>.timer` (03:30). It
skips a box that already has a backup unit for the same app directory. By hand: render `deploy/templates/itflow-backup.*` and
`itflow-restore-drill.*` with `sed 's|${APP_DIR}|/var/www/<site>|g'` into `/etc/systemd/system/`, `systemctl daemon-reload`, then
`systemctl enable --now <timer>`.

## 6. Full recovery order

In a hurry after losing a server: start with [What to do when the server is gone](RECOVER_A_LOST_SERVER.md).

Use this for a lost server, a ransomware rebuild, or a restore onto a new host. The order matters: keys before data, schema before
services, verification before anything talks to the outside world.

0. **Declare and freeze.** Decide who is running the recovery. If the old server is still reachable, stop its cron and web service so
   nothing writes while you copy. Note the time of the last good backup: that is your actual RPO.
1. **Get the material together.** Newest good archive (in-app zip, or `backup-*.tar.gz.enc` plus its `.sha256` from the off-site copy), the
   backup passphrase, the settings key and `config.php` from escrow (section 8). Verify the archive first: `sha256sum -c <file>.sha256`.
2. **Provision a clean host** of the same or newer PHP/MariaDB generation: `sudo deploy/install.sh --domain=<name> ...` (see
   `deploy/README.md`). With the encrypted archive you can do steps 3 to 5 in one go with `--restore-from=<archive>
   --restore-passphrase-file=<file>`.
3. **Restore the database.** Encrypted archive: `sudo /usr/local/lib/rivetmsp-deploy/restore.sh --app-dir=<app> --backup=<file.enc> --passphrase-file=<pp>
   --confirm-restore`. In-app zip (`restore.sh` does not take it): restore it on the setup page of the new install, see
   [A zip from Admin > Backup](RECOVER_A_LOST_SERVER.md#a-zip-from-admin--backup).
4. **Restore `uploads/`** (the same scripts do it; check that `uploads/` has files and is owned by the web user).
5. **Config and keys.** Put `config.php` (or at least `$config_settings_enc_key` and `$installation_id`) from escrow in place **before the
   application serves a request**. If the key is missing the restore "works" but every stored secret reads as empty.
6. **Bring the schema forward.** `sudo -u www-data php scripts/update_cli.php --update_db` (run from `scripts/`) if the archive is from an older
   version. Then `sudo systemctl reload php*-fpm`.
7. **Endpoint-agent binaries (only if the RMM module is on).** They are not in the database backup. Re-publish the current agent build for each
   architecture: `sudo -u www-data php scripts/endpoint_agent_publish.php <agent .exe> --version <x.y.z> --arch amd64 --activate
   [--release stable]`, or upload it under Administration > Endpoint agent > Agent binaries ([RMM_MODULE.md](RMM_MODULE.md)). Installers already
   deployed keep working; new installers and self-updates need the binary published again.
8. **RMM state file (RMM module).** `backups/rmm-state/rmm_state.json` is a cache and is not restored. It regenerates by itself: open Administration >
   Endpoint agent, or wait one cron tick. If `RMM_STATE_DIR` is customised, set it in `config.php` and the web server environment again (see
   [RMM_MODULE.md](RMM_MODULE.md)).
9. **Redis is not needed.** It holds only cache, locks and rate limits; start it empty (`deploy/install.sh` already provisions it).
10. **Verify before reconnecting anything.**
    - `/health/ready.php` is healthy; log in as an administrator; open a client, a ticket, an asset and a document with an attachment.
    - Admin > Backup > Run drill now passes against the newest backup on the new host.
    - Credentials vault: open a stored credential (proves the key is right).
    - Admin > Cron Manager lists the jobs and the main cron runs again.
11. **Only then re-enable the outside world, one piece at a time.**

> **DO NOT run any integration sync (RMM, UniFi, accounting, Comet) after a restore until step 10 has passed.** A restored database still carries
> the production integration settings. Syncs (and the queued email and webhooks that came with the backup) would talk to live systems from a host that
> may be a test copy, or replay work that was already done. On any restore that is not the one-and-only production server, first
> quarantine, in this order:
>
> ```sql
> UPDATE settings SET config_enable_cron = 0, config_comet_enabled = 0;
> UPDATE rmm_integrations SET enabled = 0;
> UPDATE unifi_integrations SET enabled = 0;
> UPDATE accounting_integrations SET accounting_enabled = 0;
> UPDATE webhooks SET webhook_enabled = 0;
> DELETE FROM email_queue;      -- mail that was queued at backup time must not be sent again
> ```
>
> Remove the standalone cron lines for the integration jobs as well, and re-enable each integration only after you have decided it is the
> source of truth again. Accounting auto-push and any ERP write-back stay off until you have checked the target.

12. **Record it.** Write down the actual time taken per step and the real RPO in the quarterly record (section 7); update the RTO row in section 1.

## 7. Quarterly drill checklist

The nightly drill proves the data restores. This proves the **people, keys and off-site copy** work. Do it on a clean throwaway host (a
VM), using only what you would have in a disaster: the off-site copy and the escrow, not the production server.

- [ ] Date, person doing it, second person observing: `__________`
- [ ] Fetched the newest archive from the **off-site** destination (not from the server); `sha256sum -c` passes.
- [ ] Got the backup passphrase and the settings key from escrow without asking the usual administrator.
- [ ] Provisioned a clean host with `deploy/install.sh` (time taken: `__` min).
- [ ] Restored database and uploads (section 6, steps 3 to 6; time taken: `__` min). Quarantined integrations **before** first start (section 6, step 11).
- [ ] If the RMM module is on: re-published the endpoint-agent binary and confirmed an installer can be generated.
- [ ] Verification list (section 6, step 10) all green; credentials vault opens.
- [ ] Total time from "declared" to "verified": `__` h. Recorded as the measured RTO. Data age of the archive: `__` h (the measured RPO).
- [ ] Anything that was missing, unclear or slow is written down and fixed in this runbook or the tooling.
- [ ] Destroyed the throwaway host (it holds a copy of production data).
- [ ] Reviewed: escrow contents are current and two people can reach them; backup passphrase rotated if staff left; off-site credentials still valid; the 35-day
      Compliance check "A restore was proven" is green.

## 8. Key escrow

Backups are only as recoverable as the keys that open them, and the keys must **not** be recoverable from the same place as the backups.

| Secret | Why it is needed | Where it lives | Escrow |
|---|---|---|---|
| Settings key (`$config_settings_enc_key`, in `config.php`) | Opens every stored secret: SMTP/IMAP, RMM, webhooks and, where encrypted, TOTP and the vault master key wrap | `config.php` | Offline copy; hardened `deploy/backup.sh` also writes it to a separate `.settings-key` file, never into the archive |
| `config.php` | DB credentials, `installation_id`, the settings key | server only | Offline copy of the file or its non-default values |
| Backup passphrase (`/etc/itflow/backup-passphrase`, and the one set on Admin > Backup once in-app backups are passphrase-protected) | Opens `backup-*.enc` and the manifest | root-only file; saved encrypted in settings | Offline; rotate when staff change |
| Drill DB account | Runs the restore drill | `recovery_settings` (encrypted) | Not critical: recreate with the GRANT in section 4 |
| Off-site credentials (rclone / aws / SFTP key) | Reading the off-site copy on a new host | `/etc/itflow/` | In the password manager; test access during the quarterly drill |
| TLS certificates / DNS access | Serving the new host | certbot / registrar | Registrar account in escrow; certificates are re-issued |

Guidance:

1. **Two copies, two places, two people.** A sealed printout in a safe plus an entry in the team password manager vault, readable by at
   least two people. Neither the password manager nor the safe is on the server being protected.
2. **Never store a key next to the backup it opens.** An off-site bucket that holds both the archives and the passphrase protects
   nothing. Keep the passphrase and settings key out of that bucket and out of the same account.
3. **Test the escrow, not just the backup.** The quarterly checklist makes someone other than the usual administrator fetch the keys.
4. **Rotate on departure.** When someone who knew the passphrase leaves, change it (and re-encrypt or retire old archives by your retention window).
5. **Write down the fingerprint** (first 8 characters of the SHA-256 of the settings key) beside the escrowed key so a wrong copy is noticed
   immediately, not during a disaster.

## Core crypto key file (v3 secrets)

Once `/etc/rivetmsp/keys.json` exists, stored secrets are v3 and **the archive does not contain that file** (the manifest names its keys by id and fingerprint only). Keep an offline copy apart from the database dump and the backup passphrase. On restore pass it with `--key-file=<copy>` (`deploy/restore.sh`; the setup wizard restore tells you where to put it); the drill reports "Key file for this backup" and fails to open the v3 sample secret without it. See [KEY_MANAGEMENT.md](KEY_MANAGEMENT.md).
