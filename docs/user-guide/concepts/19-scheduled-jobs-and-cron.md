# Scheduled jobs and cron

## In one minute

Much of what RivetMSP does happens without anyone clicking: sending queued email, reading the support mailbox, raising recurring tickets and invoices, sending reminders, taking backups, cleaning old data. All of it is done by small command-line scripts that the server's own scheduler (cron) starts. The web pages never do this work.

One script, the **main cron job** (`cron.php`), runs about every 5 minutes and does most of it, either itself or by loading smaller scripts. A few scripts are scheduled separately because they must run more often or at a fixed time. Some scripts exist in the code but are not scheduled by the installer, so they do nothing until a server administrator adds a line for them.

Most jobs depend on a switch in the app, **Enable Cron Job** (the main job, mail queue, certificate and domain refreshers). The mail reader, restore drill and agent build check have their own switch or run without one; the integration worker and Outlook sync are separate scripts that the installer does not schedule, so they run only if you add a cron line yourself. The cron lines must also be present on the server. A missing switch or line looks the same from the screen: nothing happens and no error is shown. An optional lock in Redis stops two copies of the same job running at once.

The Security module adds scheduled work of its own (provider health checks, Wazuh sync, ClamAV scans, configuration drift checks). It runs inside the main job's endpoint agent housekeeping step and only while the Security switches are on, see [Security module work in the main job](#security-module-work-in-the-main-job).

## How it works

![A flow chart of the main cron job: the 5-minute start, the Enable Cron Job switch, the Redis lock, the groups of work in order, and the separate cron lines for mail and the restore drill](diagrams/d15-scheduled-jobs-and-cron.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | deploy/install.sh, function install_cron; docker/supervisord.conf (a 300 second loop in a container) |
| 2 | includes/redis_guards.php, function rivetCronGuard; cron/cron.php (guard name cron, 1800 seconds, taken before settings are read) |
| 4 | cron/cron.php (config_enable_cron check, after the lock) |
| 6 | cron/cron.php, sections CLEAN UP (OLD) DATA and Retention (the log and audit deletes run on every pass) |
| 7 | cron/cron.php, sections for tickets, invoices, recurring invoices, AutoPay and expenses |
| 8 | cron/cron.php, Fetch Updates, AUTO-BACKUP, RECOVERY WATCH; includes/update_check_schedule.php |
| 9 | cron/cron.php, PLATFORM TASKS; src/Platform/Nightly.php |
| 10 | cron/cron.php, sections WEBHOOK DELIVERY, TICKET AUTOMATION RULES, RMM ALERT SYNC, UNIFI SYNC, and the endpoint agent housekeeping call (rivetRmmHousekeeping in includes/rmm_bootstrap.php, which runs RivetCore's Rmm/Maintenance/Housekeeping.php and from it Security/SecurityScheduler.php) |
| 11 | cron/cron.php, the final require_once lines for accounting_sync, pax8_sync, intune_sync, metrics_rollup, report_scheduler, mcp_actions_expire, crm_reminders, asset_trash |
| 12 | cron/cron.php, last logApp call (read by admin/cron.php) |
| 13 to 16 | deploy/install.sh, function install_cron; cron/mail_queue.php; cron/ticket_email_parser.php; cron/restore_drill.php; cron/agent_build_check.php |

</details>

### The same flow as text

1. **Cron:** System cron starts the main job, cron.php, every 5 minutes → go to step 2.
2. **Redis:** Is another copy holding the main-job lock (30 minutes)? No Redis: no lock → yes: go to step 5; no: go to step 4.
3. **RivetMSP:** Exit at once, nothing runs
4. **RivetMSP:** Is Enable Cron Job on? → no: go to step 3; yes: go to step 6.
5. **RivetMSP:** Exit: already running
6. **RivetMSP:** Clean up old rows and delete logs older than the retention days → go to step 7.
7. **RivetMSP:** Raise what is due: recurring tickets, invoices and expenses, reminders, late fees, auto-close, CSAT nudges → go to step 8.
8. **RivetMSP:** Update check (first run after 03:00), auto-backup if due, recovery watch → go to step 9.
9. **RivetMSP:** Seal new audit rows every run; verify the audit chain once a day (security check) → go to step 10.
10. **RivetMSP:** Webhooks and queued jobs, automation rules, RMM and UniFi sync, endpoint agent housekeeping (with the Security module's scheduled work while its switches are on) → go to step 11.
11. **RivetMSP:** Included scripts: accounting, Pax8, Intune, metrics, scheduled reports, MCP expiry, CRM reminders, asset Trash → go to step 12.
12. **Database:** App log row: Cron executed successfully
13. **Cron:** Separate cron lines: mail queue and mail reader each minute, restore drill 03:45, agent build check every 5 minutes → go to step 14.
14. **RivetMSP:** Is that job's own switch on? (Enable Cron Job, Email-to-ticket parsing, Restore drill) → no: go to step 15; yes: go to step 16.
15. **RivetMSP:** Exit at once
16. **RivetMSP:** Do the work, then exit

## Details

### Every cron script

"Main job" means the script is loaded by `cron.php` on every pass, so it runs about every 5 minutes and only while **Enable Cron Job** is on. "Own line" means it needs its own line in the server's cron.

| Script | Started by | What it does and when it acts |
|---|---|---|
| `cron.php` | Own line, every 5 minutes (installer) | The main job, see the groups below |
| `mail_queue.php` | Own line, every minute (installer) | Sends queued email. Exits if **Enable Cron Job** is off or no SMTP provider is set |
| `ticket_email_parser.php` | Own line, every minute (installer) | Reads the support mailbox into tickets and replies. Checks **Email-to-ticket parsing**, not **Enable Cron Job** |
| `restore_drill.php` | Own line, 03:45 (installer) | Restores the newest backup into a scratch database, checks it, drops it and records the result. Does nothing until the drill is switched on. Never touches live data |
| `agent_build_check.php` | Own line, every 5 minutes (installer) | Follows an endpoint-agent build started from the Agent updates page and publishes it when asked to. Exits at once when no build is running |
| `accounting_sync.php` | Main job, only when the accounting module is on | Pushes queued invoices, payments and quotes to QuickBooks. Failed items retry after 5 minutes, 30 minutes, 2 hours and 6 hours, then are marked failed on the 5th attempt. A customer and its items go before the invoice, and the invoice before its payment |
| `pax8_sync.php` | Main job | Pulls Pax8 subscription costs. Does nothing unless Pax8 is connected and enabled. At most once every 24 hours |
| `intune_sync.php` | Main job | Pulls devices from each client's own Intune tenant. Only for clients with both switches on. A client is skipped if it synced in the last hour. One client's failure does not stop the others |
| `metrics_rollup.php` | Main job | Saves one row per day with tickets opened, resolved and backlog, for dashboards. Recomputes yesterday and today every pass |
| `report_scheduler.php` | Main job | Queues scheduled report emails that are due (daily, weekly or monthly since last sent). Mail then goes out through the mail queue. Skips a schedule whose creator can no longer send that report |
| `mcp_actions_expire.php` | Main job | Marks overdue AI write proposals as expired. Changes no business data |
| `crm_reminders.php` | Main job | Sends due CRM follow-up reminders once. See [CRM: from lead to client](17-crm-lead-to-client.md#reminders) |
| `asset_trash.php` | Main job | Retires the device of an asset archived for 30 days, and revokes and deletes assets that were in the Trash for 30 days. See [Data retention](18-data-retention-archive-trash-delete.md#the-asset-trash) |
| `integration_worker.php` | Own line, not installed by the installer | Runs queued jobs: webhook deliveries and event-rule actions. The main job also does a smaller pass each run, so jobs are not lost without this line, only slower to retry. Extra copies can be added with `--worker=2` and up |
| `certificate_refresher.php` | Own line, not installed | Re-checks every certificate that is not archived and whose client is not archived, and records changes. Needs **Enable Cron Job** |
| `domain_refresher.php` | Own line, not installed | Refreshes one domain per run, the one updated longest ago, and records changes. Needs **Enable Cron Job** |
| `outlook_schedule_sync.php` | Own line, not installed | Pulls changes made in a technician's Outlook calendar back into scheduled ticket visits |
| `accounting_sync_standalone.php` | Own line, not installed | Runs only the accounting sync, for a server that does not run the main job |
| `scripts/unifi_sync_cli.php` | By hand or own line | Syncs every enabled UniFi integration. Not needed for normal use: the main job already syncs each enabled UniFi integration, at most once every 15 minutes each |

The Cron Manager page (Administration, Maintenance, Scheduled jobs) reads only files in `/etc/cron.d` with simple names (letters, digits, underscore, hyphen) and lines whose command begins with `/usr/bin/php <app-dir>/cron/<script>.php`. A line using `php` or `/usr/local/bin/php`, a user crontab entry, a systemd timer or the Docker supervisor loops does not appear, and a Docker install shows "No main cron/cron.php job is installed" although it runs. The main job has its own **Run Now** button (needs exactly one main cron line and **Enable Cron Job** on). Jobs the catalog marks as sending mail or writing to outside systems have none. The catalog also labels `crm_reminders.php` "Sends real email"; the code sends in-app notifications only.

### Security module work in the main job

The Security module (Administration, Endpoint agent, Security module) has five switches, all off by default: Security, Provider connections and findings, Wazuh, ClamAV and Configuration management. Its scheduled work is not a separate cron line. RivetCore's endpoint agent housekeeping (`Rmm/Maintenance/Housekeeping.php`) calls `Security/SecurityScheduler.php` on every main-job pass, and the scheduler decides what is due. Every step does nothing, with no query on a security table, while its switch is off.

What must be on for it to run at all: **Enable Cron Job**, the endpoint agent (RMM) module with its master switch, and the **Security** switch. Housekeeping returns at once while the endpoint agent module is off, and the scheduler returns at once while **Security** is off. Under heavy load (shed level 1) no new ClamAV scans are queued; at level 2 or above nothing in the Security module runs.

| Work | Class | Needs these switches | How often |
|---|---|---|---|
| Apply finished ClamAV reports, then queue due ClamAV scans | `ClamAvService`, `ClamAvScheduler` | Security, Provider connections and findings, ClamAV | Every main-job pass (about every 5 minutes). A scan is queued only for a device whose own schedule is due and that has no scan waiting or running |
| Provider health check: asks each enabled provider about each client that has it enabled and stores the answer (a provider that fails is recorded as down) | `SecurityHealthMonitor` | Security, Provider connections and findings | At most once per 300 seconds |
| Security alerts: opens and resolves alerts from the health answers, right after the health check | `SecurityAlerter` | Same as the health check | Same pass as the health check |
| Wazuh sync: links Wazuh agents to computers and writes the findings summary for every client with an enabled Wazuh connection; resolves findings the manager no longer reports, only after a pass where the manager and indexer both answered | `WazuhScheduledSync` | Security, Provider connections and findings, Wazuh | At most once per 900 seconds (15 minutes) |
| Release due scheduled configuration deployments, queue the agent jobs of started deployments and apply the finished ones | `ConfigDeploymentService`, `ConfigAgentDispatcher` | Security, Provider connections and findings, Configuration management | Every main-job pass |
| Configuration drift check of every device that has a verified baseline | `ConfigAgentDispatcher`, `ConfigDriftDetector` | Same as the line above | At most once per 21600 seconds (6 hours) |

The health check, Wazuh sync and drift check each claim their slot in the database table `security_job_run` with one statement, so two cron processes never run the same one. This does not use Redis. The main job passes about every 5 minutes, so a 300 second step runs on most passes but can slip to every second pass when a pass starts a few seconds early; read "about every five minutes" as "no more often than every five minutes". A step that throws is written to the PHP error log by class name and the other steps still run. The counts of what was done (for example health checks, alerts opened, Wazuh clients and findings, drift checks) are part of the "Endpoint agent housekeeping" line in the app log, written only when something was done.

Housekeeping also does the endpoint agent clean-up in the same pass: devices that stopped checking in go offline, old check-in, attempt and job rows and old metric, history and log rows are pruned. When the retention minimums of the selected compliance framework cannot be read, that run skips the deletion of history, log, change and metric data (check-ins and alerts carry on) and tries again on the next pass.

### What the main job does, in order

1. Start-up: logs that it started.
2. Clean-up of old data (see [Data retention](18-data-retention-archive-trash-delete.md#automatic-clean-up)). The log, app log, sign-in log and audit trail deletes run on every pass, so a changed retention takes effect within about 5 minutes. Neither "nightly" nor "hourly" describes this: the Security and Compliance settings pages say the hourly cleanup (changed from nightly in the UI audit fixes), but the code has no hourly gate.
3. Raises what is due: new-ticket notice, domain expiry alerts (1, 7 and 45 days before, if the alert is on), certificate and warranty alerts, credential rotation reminders, recurring tickets, resolved to closed after the configured hours, CSAT reminders, overdue invoice notices (on day 1, then every 30 days to day 570, then days 590, 620, 650, 680, 710 and 740, only when **Send invoice reminders** is on), recurring invoices, AutoPay, recurring expenses.
4. Cancels unfinished online-payment attempts.
5. Update check: once a day, on the first run at or after 03:00 in the app's time zone.
6. Auto-backup when due, then the recovery watch (stale backup, failing sync, stale restore drill).
7. Platform tasks: sealing new audit rows every run. Once a day: audit chain verification, document review reminders, the optional retire of stale RMM assets and removal of links to deleted records.
8. Comet backup key refresh, webhook delivery, ticket automation rules, RMM alert sync and auto-ticketing, UniFi sync, endpoint agent housekeeping (including the Security module work above).
9. The loaded scripts in the table above.
10. Logs "Cron executed successfully". The Cron Manager shows the time of this line.

### Locks

- A job takes a Redis lock named after itself (for example `cron:mail_queue`) and exits quietly if another copy holds it. The lock expires on its own: main job 30 minutes, mail queue 5, mail reader 5, Outlook sync 10, CRM reminders 10, report scheduler 10, asset Trash 10, MCP expiry 5, integration worker 5, agent build check 15, certificate refresh 15, domain refresh 30, metrics roll-up 30. Where a script is loaded by the main job, only the main job's lock applies.
- Without Redis there is no lock. Two copies can then overlap if one run takes longer than the interval.
- The mail queue, mail reader and Outlook sync also keep a lock file in the app's `uploads/cron_locks` folder, which works without Redis. A lock file counts only if it belongs to the cron user, is not dated in the future, and is younger than 10 minutes (mail queue) or 5 minutes (others).
- `restore_drill.php` takes no Redis lock.

### Who can change it

Turning **Enable Cron Job** on or off, and the Cron Manager page, are administrator only. Editing a schedule from the page also needs a root-owned helper program on the server. Adding or removing cron lines is done by the server administrator: see [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

### What goes wrong

| Symptom | Likely cause |
|---|---|
| Nothing scheduled happens, no error | **Enable Cron Job** is off, or the cron lines are missing |
| Mail stays queued | Mail queue line missing, no SMTP provider, or **Enable Cron Job** off |
| A job seems stuck, **Lock held** badge | Another copy is running, or the previous one died; the lock expires on its own |
| Cron lines exist but log file is empty | The log file named in the line did not exist, so cron could not write to it |
| Domain and certificate details never refresh | Their scripts have no cron line by default |
| Security health, Wazuh findings or drift never update | **Enable Cron Job**, the endpoint agent master switch or one of the Security switches is off; Wazuh needs Provider connections and findings and Wazuh, drift needs Configuration management. The Security pages show nothing of this in the Cron Manager, because it is not a cron line |

### Not verified

- The scripts were read, not run against live services.
- The Security module work was read in RivetCore's `SecurityScheduler`, `SecurityHealthMonitor`, `WazuhScheduledSync` and `ClamAvScheduler`, not run: no real Wazuh manager or ClamAV computer was available. The "about every five minutes" and the slipping to every second pass follow from the 300 second claim and the 5 minute cron line, not from a measured run.
- The Security pages and the Compliance page say "hourly cleanup" for log and audit retention. The code deletes on every main-job pass. The "nightly cron" text on the Audit trail page ("The first check runs with the next nightly cron") matches the daily chain verification, which runs once a day.
- What `metrics_rollup.php` is described as in the Cron Manager ("Summarizes and prunes old device metrics") does not match the code, which only writes the ticket-flow rows and deletes nothing.

## Related guides

- [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md)
- [Data retention, archive, trash and delete](18-data-retention-archive-trash-delete.md)
- [Mail in and out](10-mail-in-and-out.md)
- [Recurring invoices and contracts](14-recurring-invoices-and-contracts.md)
- [System settings and maintenance](../36-system-settings-maintenance.md)
- [Reference: Enable Cron Job](../reference/02-mail-and-notifications.md#enable-cron-job)
- [Reference: scheduled jobs (Cron Manager)](../reference/10-operations-and-maintenance.md#scheduled-jobs-cron-manager)
