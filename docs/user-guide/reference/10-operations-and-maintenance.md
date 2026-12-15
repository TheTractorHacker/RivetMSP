# Backups, updates, jobs and server maintenance: settings reference

This chapter lists every setting on the Maintenance pages that keep RivetMSP safe and running: **Backups** (schedule, passphrase, remote storage, recovery alerts, restore drill, sync watcher), **Scheduled jobs** (Cron Manager), **Redis**, **Server status** (read-only health page), **Update** (release channel) and the **App log** filters. The task-by-task steps are in [System settings and maintenance](../36-system-settings-maintenance.md); first-time restore is in [First-time setup](../00-first-time-setup.md#restore-a-backup-instead).

**How to read this chapter.** Every setting has one row: what it does and its real default. Settings that touch data safety, mail, secrets, updates or server load also have a detailed block below the table (a **Details** link in the row jumps to it). Example values are example data only. The demo has no cron jobs, no Redis server, no S3 bucket and no git checkout, so those pages are described from the code and marked "not verified" where that matters.

**Who can use these pages.** Administrators only. These pages are not a permission module with Read, Modify and Full levels: a role is either flagged as Administrator or it is not, and anyone else gets "Your role does not have admin access". None of them needs a module switched on, except that automatic backups and the main job need the **Enable Cron Job** switch (Settings → Notifications).

> **Careful.** Backups, restore drills, updates and the cron "Run now" buttons act on the live server. Leave **Back up first** on when you update. The restore drill never touches live data; nothing on the Backups page restores over the live database.

---

## Backups: Scheduled Backups

**Where:** Administration → Maintenance → Backups (the page is titled **System Backup**). **Permission:** Administrator role. **Turn on:** automatic backups need **Enable Cron Job** (Settings → Notifications) and a main cron job on the server.

![The Backups page: schedule, passphrase and master key](../images/reference/operations/01-backup-schedule.png)

*Figure 1: Backups. (1) Automatic backup switch. (2) Frequency. (3) Backup encryption passphrase. (4) Reveal the master key.*

**In-app backups need one setting.** A backup of any kind (Download Backup, Save to Server and the automatic one) is refused unless a **Backup encryption passphrase** of 16 or more characters is saved. Every file in the zip (database dump, uploads and manifest) is then encrypted with it (zip AES-256), so no plain backup is ever written. Checked in the code (`admin/backup.php`, `build_backup()` in `admin/post/backup.php`). Earlier betas also demanded an **Allow unencrypted in-app backups** tick; that setting no longer exists. The passphrase is saved with **Save Schedule**.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable automatic backups via cron** <!--f:backup.php#config_backup_auto_enabled--> | Off (a new install; the demo is seeded on) | Lets the main cron job take a backup on the chosen frequency. Turn on for any live system. Needs cron enabled. [Details](#enable-automatic-backups-via-cron) |
| **Frequency** <!--f:backup.php#config_backup_frequency--> | Daily | **Daily** or **Weekly (Sunday)**. Daily is safer; weekly only suits a system that changes rarely. [Details](#enable-automatic-backups-via-cron) |
| **Keep last N backups** <!--f:backup.php#config_backup_retain_count--> | 7 | How many backup files stay in the server's `backups` folder, 1 to 90. After each successful automatic run, every stored backup file (manual and automatic, including ones saved before an update) beyond the newest N by file date is deleted from the folder. Manual backups are not exempt. Raise it if you want a longer history and have disk space. |
| **Backup encryption passphrase (required, 16+ characters)** <!--f:backup.php#config_backup_passphrase--> | None | Encrypts the whole backup zip (zip AES-256), including the manifest that carries the key to your stored secrets. Leave blank to keep the saved one. [Details](#backup-encryption-passphrase) |

### Enable automatic backups via cron
- **What it affects:** the main cron job (`cron/cron.php`). When on, each run checks whether an automatic backup already exists for today (Daily) or for this week (Weekly) and takes one if not. After a successful run it deletes backups beyond **Keep last N**, writes an app-log entry and sends the file to remote storage if that is on.
- **Default:** off. The column is added by a database update as 0 and the form default is the same.
- **Example:** Daily, keep 14. The cron job runs every hour; the first run after midnight server time makes `itflow_<date>_auto.zip`, and the other 23 runs that day do nothing.
- **If set badly:** with the switch on but cron disabled (Settings → Notifications → **Enable Cron Job**) nothing is ever taken; the **Last Auto** tile shows "Never" and the page raises a stale alert after 26 hours (see [Backup stale after](#backup-stale-after-hours)). With the passphrase missing, each run is refused, an app-log error is written and a notification is sent.
- **Note on Weekly.** The label says "Sunday", but the code only checks whether an automatic backup exists in the current ISO week (Monday to Sunday). In practice the first cron run after Monday 00:00 takes the weekly backup. Not verified on a live server.
- **See also:** [Back up RivetMSP](../36-system-settings-maintenance.md#back-up-rivetmsp), [Scheduled jobs](#scheduled-jobs-cron-manager).

### Backup encryption passphrase
- **What it affects:** every backup. The zip is encrypted entry by entry with zip AES-256, and it holds `backup-manifest.json.enc`, which contains the settings key that unlocks stored secrets (mail and API passwords, TOTP seeds, the credentials vault). The manifest is additionally encrypted with this passphrase (AES-256, 600,000 PBKDF2 rounds), the same scheme `deploy/backup.sh` uses, so the key never sits in a backup in plain text. The passphrase is stored encrypted in the settings table.
- **Default:** none. Backups are off until one is set. Minimum 16 characters; a shorter one is rejected and nothing on the form is saved.
- **Example:** a random 24-character passphrase kept in your password manager and in a sealed envelope, not on the server.
- **If set badly:** if you lose it, the zip cannot be opened and a backup cannot be restored onto a new server. If you leave the box blank on save, the old passphrase is kept (it is not cleared).
- **See also:** [Disaster recovery](../36-system-settings-maintenance.md#disaster-recovery-and-moving-to-a-new-server), [Restore from Backup](../00-first-time-setup.md#restore-a-backup-instead).

### Encryption Key Backup (Reveal)

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Your account password** <!--f:backup.php#password--> | Empty | Re-enter your own sign-in password and click **Reveal** to show the master encryption key on screen. Use it once to store an offline copy. [Details](#your-account-password-reveal) |

#### Your account password (Reveal)
- **What it affects:** shows the master key that decrypts stored credentials. A wrong password is refused and logged.
- **Default:** none; the page never pre-fills it.
- **Example:** reveal it, paste it into your password manager, close the page.
- **If set badly:** every reveal is written to the audit log and raises a notification to administrators ("retrieved the master encryption key"). Do not reveal it on a shared screen.
- **See also:** [Recover a single credential](../36-system-settings-maintenance.md#recover-a-single-credential-from-an-old-backup).

### Buttons and history on this page
These have no stored setting. **Download Backup** builds a fresh zip for your browser and keeps no copy. **Save to Server** stores one in the `backups` folder (and uploads it if remote storage is on). In **Backup History** the download arrow re-downloads a stored file and the trash can **deletes it permanently** after a confirm. The page never restores a backup. These actions are written to the audit log.

---

## Backups: Remote Storage (S3-compatible)

**Where:** Administration → Maintenance → Backups, card **Remote Storage (S3-compatible)**. **Permission:** Administrator role. **Turn on:** the **Upload backups to S3-compatible storage** switch. Example values only; the sandbox cannot reach a bucket, so uploads and **Test Connection** are not verified.

![Remote Storage card](../images/reference/operations/02-backup-remote-storage.png)

*Figure 2: Remote Storage. The tick under **Endpoint URL** allows a private (LAN) address. Nothing is saved until you click **Save Remote Storage**.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Upload backups to S3-compatible storage** <!--f:backup.php#config_backup_s3_enabled--> | Off | After every manual save and every automatic backup, also uploads the file to the bucket. Keep on for an off-server copy. [Details](#upload-backups-to-s3-compatible-storage) |
| **Endpoint URL** <!--f:backup.php#config_backup_s3_endpoint--> | Blank (real AWS S3) | S3 API address of RustFS, MinIO or another provider, for example `https://s3.example.com:9000`. Leave blank for AWS. Public hosts only unless the LAN switch below is ticked. |
| **Allow a private (LAN) address for this integration** <!--f:backup.php#outbound_allow_private--> | Off | Under the Endpoint URL. Off: a newly typed endpoint must be a public host, so a LAN address such as `http://10.0.0.5:9000` is refused on save (cloud-metadata and link-local addresses are never allowed). Tick it for a self-hosted RustFS or MinIO on your own network; an endpoint already saved is kept as is. |
| **Region** <!--f:backup.php#config_backup_s3_region--> | us-east-1 | Region name the provider expects. A blank save is stored as us-east-1. Self-hosted services usually accept the default. |
| **Bucket** <!--f:backup.php#config_backup_s3_bucket--> | Empty | Name of an existing bucket. Required on the form. |
| **Access Key** <!--f:backup.php#config_backup_s3_access_key--> | Empty | The key ID of an account that may write to the bucket. |
| **Secret Key** <!--f:backup.php#config_backup_s3_secret_key--> | Empty | The matching secret. Stored encrypted; leave blank to keep the saved one. [Details](#upload-backups-to-s3-compatible-storage) |
| **Key Prefix (optional)** <!--f:backup.php#config_backup_s3_prefix--> | Empty | A folder-like prefix placed before each file name in the bucket, for example `rivetmsp-backups/`. |
| **Path-style addressing** <!--f:backup.php#config_backup_s3_path_style--> | On | Uses `host/bucket/file` URLs. Needed by most self-hosted services; turn off only if your provider insists on virtual-hosted URLs. |

#### Upload backups to S3-compatible storage
- **What it affects:** an off-server copy of every backup. The upload result (ok or failed, with the reason) is shown in the **Last backup run** tile under Recovery status and in the app log. A failed upload does not delete the local file.
- **Default:** off. Path-style addressing is on and the region is us-east-1.
- **Example:** `https://s3.example.com:9000`, bucket `msp-backups`, prefix `rivetmsp/`, path-style on.
- **If set badly:** a wrong secret or bucket gives "S3 upload failed" in the app log while the page still says the local backup was saved. Use **Test Connection** (it uses what is typed in the form, including unsaved changes, and falls back to the saved secret only when the endpoint is unchanged; testing a different endpoint needs the secret typed in, and a bucket name is required) before relying on it. The files in the bucket are the same passphrase-encrypted zips, but still restrict the bucket.
- **See also:** [Back up RivetMSP](../36-system-settings-maintenance.md#back-up-rivetmsp).

---

## Backups: Recovery status, restore drill and alerts

**Where:** Administration → Maintenance → Backups, cards **Recovery status**, **Integration sync watcher** and **Restore drill**. **Permission:** Administrator role. **Turn on:** the nightly drill is off until a scoped database account exists; the alert settings work as soon as the database update has created the recovery tables (otherwise the cards say "Run the database update"). All the fields below save together with the single **Save** button at the bottom of the Restore drill card.

![Restore drill, alerts and sync intervals](../images/reference/operations/03-backup-recovery-alerts.png)

*Figure 3: Restore drill and Alerts. Not set up in the demo, so the yellow box shows the account steps.*

### Restore drill

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Run the restore drill every night (cron restore_drill.php)** <!--f:backup_recovery_panel.php#drill_enabled--> | Off | Each night restores the newest backup into a scratch database, checks it and drops it. Needs the scoped account below. [Details](#run-the-restore-drill-every-night) |
| **Drill DB user** <!--f:backup_recovery_panel.php#drill_db_user--> | Empty (placeholder `rivet_drill`) | The database account that may touch only `drill_*` databases. Letters, digits and `_ . @ -` only. |
| **Drill DB password** <!--f:backup_recovery_panel.php#drill_db_pass--> | Empty | Password of that account, stored encrypted. Leave blank to keep the saved one. |
| **DB host (blank = this server's)** <!--f:backup_recovery_panel.php#drill_db_host--> | Blank | Database host if the drill account lives on another server. |
| **Row-count tolerance %** <!--f:backup_recovery_panel.php#drill_tolerance_pct--> | 5 | How far a restored table's row count may differ from the snapshot stored in the backup before the check warns. Range 1 to 50. Keep it low: a high value hides a half-empty restore. |

### Alerts

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Backup stale after (hours)** <!--f:backup_recovery_panel.php#backup_stale_hours--> | 26 | An alert is raised when the newest good backup is older than this. Range 2 to 720. [Details](#backup-stale-after-hours) |
| **Failed sync runs in a row** <!--f:backup_recovery_panel.php#sync_error_threshold--> | 3 | An RMM or UniFi integration is reported as failing after this many consecutive runs that ended in a real error. Range 1 to 20. |
| **Dormant after (days without a run, 0 = never)** <!--f:backup_recovery_panel.php#sync_dormant_days--> | 14 | An integration with no run for this long is listed as dormant and no longer mailed. 0 means never dormant. Range 0 to 365. |
| **Repeat the same alert after (hours)** <!--f:backup_recovery_panel.php#alert_repeat_hours--> | 24 | The same problem is mailed at most once per this period. Range 1 to 720. A recovery is announced once. |
| **Alert email (blank = every administrator)** <!--f:backup_recovery_panel.php#alert_email--> | Blank | Who gets backup and sync alerts. Separate several addresses with commas; entries that are not valid email addresses are dropped. [Details](#alert-email) |
| **RMM sync interval (min, 0 = off; Tactical, Level, Action1, Sophos)** <!--f:backup_recovery_panel.php#sync_interval_rmm--> | 15 | How often these vendor syncs are expected to run. A sync is "stale" after three times this with no run. 0 stops watching them. Range 0 to 1440. [Details](#sync-intervals) |
| **UniFi sync interval (min, auto, 0 = off)** <!--f:backup_recovery_panel.php#sync_interval_unifi--> | auto | `auto` works out the interval from UniFi's own scheduled runs; a number is minutes; 0 stops watching. [Details](#sync-intervals) |

### Integration sync watcher
Per-integration rows (not global settings). **Mute** and **Unmute** switch alerts for one integration. **Edit** opens a row form with **Expected to run every (hours)**, a **Note** and **Muted**, for integrations synced by an outside script that does not write to the sync logs. **Forget history** deletes that integration's old run records and appears only for dormant integrations; its checkbox must be ticked first. Every change is written to the audit log.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **remove old runs** (checkbox next to Forget history) <!--f:backup_recovery_panel.php#watch_confirm--> | Unticked | Confirms that **Forget history** may delete the old sync-run records of a dormant integration. Not undoable. Only tick it for an integration you have retired. |

#### Run the restore drill every night
- **What it affects:** proof that your backups can really be restored. The drill restores the newest backup into `drill_<date>`, then checks file checksums, schema version, table list, row counts, the training ledger chain, one stored secret and the uploads archive, and always drops the copy. The measured restore time is shown as RTO evidence. **Run drill now** starts the same check once.
- **Default:** off, because the scoped account does not exist yet. The page prints the exact `CREATE USER` and `GRANT ... ON drill\_%.*` commands to run once as a database administrator.
- **Example:** user `rivet_drill` on `localhost`, tolerance 5; result **pass** in 2 min 10 s.
- **If set badly:** switched on without a working account, the card says "enabled, but cannot run" and the compliance check for a proven restore fails (a restore must have been proven within 35 days). A drill account with rights on the real database would defeat the safety; grant only `drill_%`.
- **See also:** [Watch backups and test a restore](../36-system-settings-maintenance.md#watch-backups-and-test-a-restore).

#### Backup stale after (hours)
- **What it affects:** the **Fresh / Stale / None** badge on **Newest good backup** and the alert mail.
- **Default:** 26, enough for a daily backup plus a little slack.
- **Example:** weekly backups: set 200 so a normal week does not alert.
- **If set badly:** too low alerts every day for a weekly schedule; too high (up to 720) hides a backup that quietly stopped.
- **See also:** [Enable automatic backups via cron](#enable-automatic-backups-via-cron).

#### Alert email
- **What it affects:** who is told about a stale or failed backup and a failing sync.
- **Default:** blank, meaning every active administrator.
- **Example:** `it-alerts@example.com, oncall@example.com`.
- **If set badly:** a typo leaves the entry out silently (invalid addresses are dropped on save) and, if none are valid, the field ends up blank, which falls back to all administrators. Mail also needs working outgoing mail; see [Mail intake and sending](../30-mail-intake-and-sending.md).

#### Sync intervals
- **What it affects:** when an RMM or UniFi integration counts as stale and raises an alert.
- **Default:** RMM 15 minutes; UniFi `auto`.
- **Example:** an RMM sync that runs hourly: set 60, or alerts fire after 45 minutes.
- **If set badly:** an interval shorter than the real schedule creates false "stale" alerts; 0 turns the watch off, so a dead sync goes unnoticed. Endpoint agent devices have no vendor sync and are not watched.
- **See also:** [Alerts, backups and network panel](../28-alerts-backups-network-panel.md).

---

## Scheduled jobs (Cron Manager)

**Where:** Administration → Maintenance → Scheduled jobs (page titled **Cron Manager**). **Permission:** Administrator role. **Turn on:** the main job needs **Enable Cron Job** (Settings → Notifications) and the installer's `/etc/cron.d/itflow-<domain>` entry (any `/etc/cron.d` file whose name has only letters, digits, underscore and hyphen is also read). Editing schedules also needs the server's Cron Manager helper (`/usr/local/sbin/rivetit-cron-schedule`).

![The Cron Manager page](../images/reference/operations/04-scheduled-jobs.png)

*Figure 4: Cron Manager on the demo. No job is installed, so the table is empty and **Run Now** is greyed out. The jobs below the table are available but not scheduled.*

This page has no stored settings of its own. It lists the jobs found in the server's cron files and, when the helper is installed, lets an administrator change a job's schedule. **Run Now** (top right) starts the main cron once; it can send real mail, so check the mail queue first. A row's **Run now** starts that one job in the background; it is refused while another copy holds the Redis lock. The **Edit schedule** pop-up holds the two fields below.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Days of the week** (Mon to Sun checkboxes, shown for **Weekly**) <!--f:cron.php#cron_weekday--> | Mon to Fri ticked | Which days a weekly job runs. Builds the fifth field of the cron expression. |
| **Cron expression** <!--f:cron.php#cron_schedule--> | The job's current schedule | The five-field schedule saved to the job (minute, hour, day of month, month, day of week). The box is read-only: it is filled by the Repeat controls (every few minutes, hourly, daily, weekly, monthly, or a custom expression). Maximum 100 characters. [Details](#cron-expression) |

#### Cron expression
- **What it affects:** how often one job runs. The server helper re-checks the file, the exact command and the five timing fields before it changes anything. The change is written to the audit log.
- **Default:** whatever the installer wrote; the main job normally runs every few minutes or hourly. Times use the server's cron time zone.
- **Example:** `*/5 * * * *` every five minutes; `30 2 * * 1-5` at 02:30 on weekdays.
- **If set badly:** the main job drives mail, reminders, billing and retention. Running it too rarely delays notifications and backups; too often can hammer integrations. A bad expression is refused with "Could not save the cron schedule". Monthly days 29 to 31 are skipped in short months.
- **Not verified:** schedule saving needs the root-owned helper, which the sandbox does not have.
- **See also:** [Keep scheduled jobs running](../36-system-settings-maintenance.md#keep-scheduled-jobs-running).

---

## Redis

**Where:** Administration → Maintenance → Redis. **Permission:** Administrator role. **Turn on:** nothing; Redis is optional. It powers live updates, rate limits and job locks, and never holds the only copy of anything, so the app keeps working if it is down. The sandbox has no Redis server, so connection, memory and clear actions are not verified.

![The Redis page](../images/reference/operations/05-redis.png)

*Figure 5: Redis, **Not connected** in the demo (it tries the built-in default `127.0.0.1:6380`). The Memory limit and Clear cached data cards appear only while Redis is connected.*

A field filled from a server environment variable (`RIVETMSP_REDIS_*`) is read-only and says "Set by the server"; the environment wins over the saved value. **Test only** checks the connection and saves nothing; **Test and save** refuses to save unless the test passes.

### Connection

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Host** <!--f:settings_redis.php#redis_host--> | 127.0.0.1 | Where Redis runs. Change only when Redis is on another machine. |
| **Port** <!--f:settings_redis.php#redis_port--> | 6380 | Redis port, 1 to 65535. |
| **Database** <!--f:settings_redis.php#redis_db--> | 0 | Redis database number, 0 to 15. Use a different one when two apps share a Redis. |
| **Password** <!--f:settings_redis.php#redis_password--> | None | Redis password, stored encrypted. Leave blank to keep the saved one. |
| **ACL username (optional)** <!--f:settings_redis.php#redis_username--> | Blank (the default user) | Redis 6 ACL user. Leave blank unless your Redis uses ACL users. |
| **Use TLS (encrypted connection)** <!--f:settings_redis.php#redis_tls--> | Off | Encrypts the link. Turn on for any Redis on another machine. [Details](#use-tls-and-verify-the-server-certificate) |
| **Verify the server certificate (recommended)** <!--f:settings_redis.php#redis_tls_verify--> | On | Checks that the Redis certificate is genuine. [Details](#use-tls-and-verify-the-server-certificate) |
| **CA file** <!--f:settings_redis.php#redis_tls_ca_file--> | Blank | Path on this server to the certificate authority file that signed Redis's certificate. The web user must be able to read it. |
| **Client certificate (optional)** <!--f:settings_redis.php#redis_tls_cert_file--> | Blank | Path to a client certificate, only if Redis requires mutual TLS. |
| **Client key (optional)** <!--f:settings_redis.php#redis_tls_key_file--> | Blank | Path to the key for that client certificate. |
| **Remove the saved password** <!--f:settings_redis.php#redis_clear_password--> | Unticked (shown only when a password is saved) | Deletes the stored password on save. Use when Redis no longer needs one. |
| **Save even if it cannot connect right now** <!--f:settings_redis.php#redis_force--> | Unticked | Lets **Test and save** store the settings although the test fails, for example before Redis is installed. [Details](#save-even-if-it-cannot-connect-right-now) |

### Memory limit and eviction

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Limit (MB)** <!--f:settings_redis.php#redis_mb--> | The current Redis limit, or 256 when none is set | Maximum memory Redis may use, 64 to 65536. Applies immediately. |
| **When full** <!--f:settings_redis.php#redis_policy--> | allkeys-lru | What Redis does at the limit: drop least-recently-used keys (`allkeys-lru`, `volatile-lru`), least-frequently-used keys (`allkeys-lfu`, `volatile-lfu`), or refuse writes (`noeviction`). [Details](#when-full) |

**Clear cached data** has no fields: two buttons, **Rate-limit counters** and **Job locks**, each asks for confirmation. Rate-limit counters are rebuilt on demand, but clearing them also deletes the sign-in lockout and throttle keys for this install, so it lifts active sign-in lockouts. Job locks are what block a job's **Run now** in the Cron Manager; a lock left by a crash expires on its own (1800 seconds for the main job), and clearing it is the recovery step. Clearing **Job locks** while a job is running lets a second copy start, so do it only when a lock is stuck.

#### Use TLS and Verify the server certificate
- **What it affects:** whether the password and data cross the network encrypted, and whether the app checks who it is talking to.
- **Default:** TLS off, verification on (verification only matters once TLS is on).
- **Example:** Redis on `redis.example.com`: TLS on, verify on, CA file `/etc/ssl/certs/redis-ca.pem`.
- **If set badly:** TLS ticked for a Redis that does not speak TLS fails to connect. Verification off accepts any certificate, so a man in the middle could read the password; the page shows a warning. A remote Redis without TLS or a password also gets a warning.
- **See also:** [Check server status and Redis](../36-system-settings-maintenance.md#check-server-status-and-redis).

#### Save even if it cannot connect right now
- **What it affects:** saves the host, port and login without a passing test.
- **Default:** unticked; a failed test saves nothing.
- **Example:** you are configuring RivetMSP before the Redis server is installed.
- **If set badly:** a wrong host saved this way leaves live updates and job locks paused until fixed; the app itself keeps working. The page then shows **Not connected**.

#### When full
- **What it affects:** what happens to the cache at the limit.
- **Default:** allkeys-lru (shown even when the server reports `noeviction`).
- **Example:** 256 MB with allkeys-lru.
- **If set badly:** a limit with `noeviction` makes Redis refuse writes when full, so live updates and locks fail. If Redis cannot save the change to its own config file you are shown the lines to add to `redis.conf`, otherwise a restart undoes it.

---

## Server status

**Where:** Administration → Maintenance → Server → Server status. **Permission:** Administrator role. **Turn on:** nothing. The page has no settings and no buttons that change anything; it is a read-only health check that re-runs every time you load it. The sandbox has not run it against a live server, so the figures are described from the code.

It shows a header badge (**All healthy**, **Mostly healthy**, **Needs attention**) and two groups of checks. Redis, scheduled jobs and backups are not checked here; the buttons **Scheduled jobs**, **Redis**, **Backups** and **Update** go to their own pages.

| Check | Limits (OK / WARN / FAIL) | What to do |
|---|---|---|
| Database version | OK when up to date; WARN when behind or unreadable | Press **Update database** on the Update page. |
| Application version | Always OK | Shows the version only. |
| PHP extensions | FAIL when any of mysqli, curl, mbstring, gd, zip, openssl, json is missing | Install the named extension and reload PHP. |
| CPU load | WARN from 0.9 load per core, FAIL from 1.5 (1-minute load) | Find what is running. No limit applies if the core count is unknown. |
| Memory | WARN from 85% used, FAIL from 95% | Add memory or stop heavy processes. |
| Disk space | WARN under 15% or 5 GB free, FAIL under 5% or 2 GB free | Free space before backups fail. |

- **If it shows WARN "Could not read":** CPU, memory or disk could not be read (for disk, PHP failed to read the space of the app folder).
- **See also:** [Monitoring, Redis and cron, Part 4](../operators/10-monitoring-redis-and-cron.md#part-4-the-server-status-page).

---

## Debug

**Where:** Administration → Maintenance → Debug. **Permission:** Administrator role. **Turn on:** nothing. The page has no settings and no buttons; it is a read-only report that re-runs every time you load it. The sandbox has not run it against a live server, so it is described from the code.

It shows the application version, database version, git commit and branch, then system, PHP, shell command, HTTPS, host name, folder permission, database structure and size checks. Ticks and crosses compare against fixed values: PHP 8.5.0, `memory_limit` 128M, `upload_max_filesize` and `post_max_size` 500M, `max_execution_time` 300 seconds. It holds no passwords or keys, but it does show the host name, web root path and table names.

- **See also:** [Monitoring, Redis and cron, Part 5](../operators/10-monitoring-redis-and-cron.md#part-5-the-debug-page).

---

## Update (release channel)

**Where:** Administration → Maintenance → Update. **Permission:** Administrator role. **Turn on:** nothing; saving a channel needs the database update that adds the setting to have run.

![The Release channel card](../images/reference/operations/06-update-channel.png)

*Figure 6: Release channel in the demo, which is not a git checkout, so the page warns that the branch cannot be reached.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Release channel** (Production / Beta) <!--f:update.php#release_channel--> | Production | Which branch **Update App** follows. Keep Production on a live system. [Details](#release-channel) |

The page's buttons are actions, not settings: **Update App** checks that the channel's branch can be fast-forwarded (a diverged checkout is refused with nothing changed) and pulls it, at most a few times a minute per administrator; **FORCE Update App** hard-resets to it and discards files edited by hand on the server; **Update Database** applies the database steps in order. They appear only when needed. Above them the **Back up first** switch (on by default, not stored: it is ticked again every time the page opens) saves a full backup to the server, and to remote storage if set up, before either action, and stops the update if that backup fails. With the root update helper installed (`deploy/install-web-update.sh`) the helper does the update as the file owner and takes its own backup; **FORCE Update App** is then not offered in the page. Not verified in the demo. See [Update RivetMSP](../36-system-settings-maintenance.md#update-rivetmsp).

#### Release channel
- **What it affects:** the code your server receives on the next **Update App**. Production follows the tested, stable branch; Beta follows the early-access branch with newer features and unfinished work.
- **Default:** Production (the database update sets it from the branch the server currently runs; anything not on the beta branch counts as Production).
- **Example:** a staging server on Beta to preview the next release, the live server on Production.
- **If set badly:** saving does not install anything; the switch happens at the next **Update App**. A switch that would go backwards is refused with the reason shown, so moving a Beta server back to Production can be blocked until Production catches up. A live system on Beta may receive unfinished changes.
- **Not verified:** the git fetch and switch could not run in the sandbox.
- **See also:** [Update RivetMSP](../36-system-settings-maintenance.md#update-rivetmsp).

---

## App log

**Where:** Administration → Maintenance → App log. **Permission:** Administrator role. **Turn on:** nothing. This is a read-only list of application events (backups, cron, sync and similar); the three controls below only filter it and are not stored. Old entries are deleted by the main cron job after the log retention period.

![The App Logs page with its filters](../images/reference/operations/07-app-log.png)

*Figure 7: App Logs. (1) Search. (2) Type. (3) Category. The demo log is empty; the funnel button opens a date-range filter.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search app logs** <!--f:app_log.php#q--> | Empty | Finds rows whose type, category or details contain the text. Use it to find one backup or cron error. |
| **All Types** <!--f:app_log.php#type--> | All types | Shows only one type (for example `info` or `error`). The list holds the types that exist in the log. |
| **All Categories** <!--f:app_log.php#category--> | All categories | Shows only one category (for example `Backup` or `Cron`). The list holds the categories that exist in the log. |
