# Monitoring, Redis and cron

## What this is for

This page is for the person who runs the server. It covers five things: making sure the scheduled jobs (cron) are installed and running, what Redis does and how to check it, how to use the two health addresses with a monitoring tool, how to read the Server status page, and what the Debug page shows. The background is in [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

## Before you start

- A shell on the RivetMSP server with `sudo`, and the application folder path. The examples write it as `<app-dir>` and the site name as `<domain>`.
- An administrator account in the app, to switch on **Enable Cron Job** (Administration, Settings, Notifications) and to open Administration, Maintenance, Scheduled jobs.
- Redis is optional. Without it everything works, but cron overlap locks, live updates and rate limits pause.

## Part 1: cron

### What the installer sets up

`deploy/install.sh` writes one file, `/etc/cron.d/itflow-<domain with dots and other characters removed>` (for example `itflow-examplecom` for `example.com`; only letters, digits, underscore and hyphen are kept), with these lines, all run as `www-data`:

| Schedule | Script | Log file |
|---|---|---|
| every 5 minutes | `cron/cron.php` | `/var/log/itflow-cron.log` |
| every minute | `cron/mail_queue.php` | `/var/log/itflow-mail-queue-cron.log` |
| every minute | `cron/ticket_email_parser.php` | `/var/log/itflow-mail-parser-cron.log` |
| 03:45 each night | `cron/restore_drill.php` | `/var/log/itflow-restore-drill-cron.log` |
| every 5 minutes | `cron/agent_build_check.php` | `/var/log/itflow-agent-build-cron.log` |

The lines are inert until the matching switch is turned on in the app. The installer also creates each log file. A cron line that ends in `>> file` cannot create a file in `/var/log` as `www-data`, and a missing log file silently stops the job.

In the Docker image there is no cron daemon, and the supervisor sends job output to the container's standard output, not to `/var/log` files, so the log file and logrotate steps on this page do not apply there. Its Redis runs with saving switched off (`--save ""`), so it keeps nothing on disk. A supervisor program loops over `cron.php` (every 300 seconds), `mail_queue.php` and `ticket_email_parser.php` (every 60 seconds). The restore drill and the agent build check have no loop there.

### Check that cron is working

1. In the app, open Administration, Settings, Notifications and make sure **Enable Cron Job** is on. It is off after a fresh setup.
2. In the app, open Administration, Maintenance, Scheduled jobs. It lists only jobs in `/etc/cron.d` files with simple names whose command starts with `/usr/bin/php <app-dir>/cron/<script>.php`. Docker/supervisor loops, user crontabs and systemd timers do not appear, so a Docker install reports no main job although it runs. It also shows the last successful main run and a lock badge if a job is running. If it says no main job is installed, the cron file is missing.
3. On the server, read the end of the main log:

   ```
   sudo tail -n 20 /var/log/itflow-cron.log
   ```

   The main job prints a line only on some events, so a quiet log is normal. Some lines appear in normal operation and are not faults, for example a certificate notice such as "Not raising notification for LE certificate ...". Others point to something to fix: "cron: auto-backup refused (no backup passphrase)" and "cron: recovery watch found problems". "Cron: is not enabled -- Quitting.." means the switch is off.
4. Check the time of the last run in the app. The page shows "Last successful run".

### Run the main job once by hand

Warning: the main job can send real email, charge saved payment methods and write to connected systems. On a shared server review what is due first.

```
sudo -u www-data /usr/bin/php <app-dir>/cron/cron.php
```

Output "already running. Exiting." means another copy holds the Redis lock.

The **Run Now** button for the main job on the Scheduled jobs page (titled "Cron Manager") needs the Administrator user type. It allows 3 starts per minute and is refused while the cron lock is held. The per-job **Run now** buttons have the same limit of 3 per minute. The same page lists unscheduled jobs in an **Available but not scheduled here** table. If it reports no main job, its alert names a file `/etc/cron.d/rivetit-<domain>`, which differs from the installer's `itflow-` file name. The installer's file is the one to look for.

### Add a job the installer does not schedule

Jobs the installer leaves out include `integration_worker.php` (recommended every minute), `certificate_refresher.php`, `domain_refresher.php` and `outlook_schedule_sync.php`. The **Available but not scheduled here** list on the Scheduled jobs page shows the rest. Pick the ones you use. For each:

1. Create its log file first:

   ```
   sudo install -m 640 -o www-data -g adm /dev/null /var/log/itflow-<job>-cron.log
   ```

2. Add a line to the cron file from the installer (file name letters, digits, underscore and hyphen only, or cron ignores it):

   ```
   * * * * * www-data /usr/bin/php <app-dir>/cron/integration_worker.php >> /var/log/itflow-<job>-cron.log 2>&1
   ```

3. Keep the file owned by root with mode 644.
4. Reload the Scheduled jobs page. The line shows up on the next page load if the command starts with `/usr/bin/php` (or `php8.x`) followed by `<app-dir>/cron/<script>.php`.

For a busy install, extra queue workers use `--worker=2`, `--worker=3` and so on, each its own line (numbers 1 to 32).

`certificate_refresher.php` and `domain_refresher.php` also exit if **Enable Cron Job** is off. The domain refresher updates one domain per run, so a line every few hours is enough for a short list. The installer does not schedule `integration_worker.php`.

### Undo

Delete the line you added from the cron file. Turning **Enable Cron Job** off in the app stops the main job, the mail queue and the certificate and domain refreshers. The mail reader follows **Email-to-ticket parsing**. The restore drill follows its own switch under Administration, Backup, Restore drill (`drill_enabled`). The integration worker, the Outlook schedule sync and the agent build check ignore **Enable Cron Job**, so remove or comment out their cron lines to stop them.

### What can go wrong

| Problem | What to check |
|---|---|
| Jobs never run | **Enable Cron Job**, the cron file name and format, the log file exists and is writable |
| Mail stuck as Queued | Mail queue line, SMTP provider set, **Enable Cron Job** |
| Two main jobs on one install | The Scheduled jobs page warns. Remove the duplicate line |
| Edit schedule button missing | Schedule editing needs a root-owned helper (`/usr/local/sbin/rivetit-cron-schedule`) and a registration file for this install. Without them the page is read only. Not verified here |
| A job runs twice at once | The Redis lock is skipped when Redis is off, unreachable or the Redis module is off. The mail queue, mail reader and Outlook sync also keep a file lock, so they do not overlap either way |
| Run now is greyed out for a job | **Run now** is shown but disabled while the job is running or a Redis lock is held. For jobs that cannot be started from the page (the catalog marks them as sending mail or writing to outside systems, they need arguments, or the cron line is not run as `www-data`) there is no button, only a short note giving the reason. The main job's own **Run Now** button needs exactly one main cron line and **Enable Cron Job** on |

### Log files and rotation

#### In one minute

Every cron job and every deploy script appends to its own file in `/var/log`. Nothing in the RivetMSP deploy files rotates, compresses or deletes these files, so they only grow. Most of them stay small, because a healthy job prints nothing, but a job that fails every minute can fill the disk over time. You set up rotation yourself with the system's `logrotate` tool. Do it once after install.

#### Details

Files that grow by appending (the cron log files are created by `install.sh`, owner `www-data`, group `adm`, mode 640):

| File | Written by | Owner after creation |
|---|---|---|
| `/var/log/itflow-cron.log` | main cron job | `www-data:adm` |
| `/var/log/itflow-mail-queue-cron.log` | mail queue job | `www-data:adm` |
| `/var/log/itflow-mail-parser-cron.log` | email-to-ticket job | `www-data:adm` |
| `/var/log/itflow-restore-drill-cron.log` | nightly restore drill job | `www-data:adm` |
| `/var/log/itflow-agent-build-cron.log` | agent build check | `www-data:adm` |
| `/var/log/itflow-install.log`, `itflow-backup.log`, `itflow-update.log`, `itflow-restore.log` | the deploy scripts | `root:root`, mode 640 |
| `/var/log/itflow-restore-drill.log` | `deploy/restore_drill.sh` (path can be changed with the `DRILL_LOG_FILE` variable) | not set by the script; mode 640 when it can write it |

Any cron log you added yourself (see "Add a job the installer does not schedule") is in the same position.

The cron jobs open their log with `>>` on every run. That matters for how you rotate: `www-data` cannot create a file in `/var/log`, and a missing log file silently stops the job. So rotate with `create` (a new empty file with the right owner), not by deleting the file. If you use `copytruncate` instead, the file keeps its owner and nothing needs re-creating.

I could not find a logrotate rule shipped by RivetMSP anywhere in the repository. Whether your operating system already rotates `/var/log/itflow-*.log` is not verified: it depends on your own `/etc/logrotate.d/`.

#### Steps

1. Check what is there and how big it is:

   ```
   ls -lh /var/log/itflow-*.log
   ls /etc/logrotate.d/
   ```

2. Create `/etc/logrotate.d/itflow` as root:

   ```
   /var/log/itflow-cron.log /var/log/itflow-*-cron.log {
       weekly
       rotate 8
       compress
       delaycompress
       missingok
       notifempty
       create 640 www-data adm
   }

   /var/log/itflow-install.log /var/log/itflow-backup.log /var/log/itflow-update.log /var/log/itflow-restore.log /var/log/itflow-restore-drill.log {
       monthly
       rotate 12
       compress
       delaycompress
       missingok
       notifempty
       create 640 root root
   }
   ```

   These values are suggestions, not RivetMSP defaults. The first line lists `itflow-cron.log` separately because the pattern `itflow-*-cron.log` does not match it (it needs a dash before `cron`). Without it the main cron log is never rotated.

3. Test without changing anything:

   ```
   sudo logrotate --debug /etc/logrotate.d/itflow
   ```

#### How to check it worked

After the next scheduled rotation (or a forced one, `sudo logrotate --force /etc/logrotate.d/itflow`), `ls -l /var/log/itflow-*.log*` shows rotated copies and a fresh empty current file owned `www-data:adm`. Within a few minutes `/var/log/itflow-cron.log` should still be written whenever the job has something to say, and the Scheduled jobs page should still show a recent last run.

#### Undo

Delete `/etc/logrotate.d/itflow`. Rotated copies (`.1`, `.2.gz` and so on) stay until you remove them.

#### What can go wrong

| Problem | Cause and fix |
|---|---|
| A cron job stops writing after rotation | The new file is missing or owned by root. Create it: `sudo install -m 640 -o www-data -g adm /dev/null <file>`, and keep `create 640 www-data adm` in the rule |
| The disk is full from one log | A job fails on every run. Read the end of that file, fix the cause, then rotate or delete it |

## Part 2: Redis

### What it holds

Redis keeps live ticket and chat updates, rate-limit counters (sign-in and API, and also portal password reset, guest upload and MCP), cron job locks and a read cache for the endpoint module. It never holds the only copy of anything. If it is down, the app keeps working, but live updates pause, cron locks are skipped (so overlapping cron runs become possible), API rate limits and the web sign-in password-guessing throttle are not enforced, and the API passkey challenge endpoint answers 429 until Redis is back. Two sign-in points behave differently:

- The web sign-in password-guess counters in Redis fail open (the code comment says so), so with Redis down they do not count. The second-factor failure counter is in the database and does not depend on Redis.
- The mobile API sign-in endpoint fails closed: with Redis unavailable its rate limit refuses the request (`api/v1/includes/api_ratelimit.php`, `docs/REDIS.md`). If mobile or API sign-in stops while Redis is down, check Redis first.

Locks and rate limits also need the Redis module switch (`core.redis.enabled`) to be on, not only a reachable Redis. With the module switch off, cron jobs run without a lock and web rate limits do not apply, even though Check Redis shows a connection. The `redis` field of `/health/ready.php` only tests the connection, so it can read `ok` while locks are off. Where this switch is changed in the app is not verified.

### Where the connection comes from

In order: environment variables `RIVETMSP_REDIS_*` (or the same keys in `/etc/rivetmsp/redis.env`), then Administration, Maintenance, Redis, then the built-in default `127.0.0.1:6380`. The installer configures the box's Redis to listen on port 6380, not the usual 6379. A value supplied by the environment shows read-only on the page ("Set by the server") and wins over a saved value.

You create the env file yourself. The installer (`deploy/install.sh`) does not write `/etc/rivetmsp/redis.env`. It is read by `www-data`, so the advice in the Redis and key management docs is to own it `root:www-data`, mode 0640, in a directory the web user can enter (this advice comes from those docs, not from code). Keep real passwords only there. Details and the full key list: [Reference: Redis](../reference/10-operations-and-maintenance.md#redis).

### Check Redis

1. Open Administration, Maintenance, Redis. It shows **Not connected** or the connection state. **Test only** checks the connection and saves nothing.
2. A job lock can be read from the server. The key is `rivetmsp:lock:cron:<job>`, for example:

   ```
   redis-cli -p 6380 ttl rivetmsp:lock:cron:cron
   ```

   `-2` means no lock, a number is the seconds left. Add `-a` or the ACL options if your Redis needs a password. Do not delete lock keys while a job is running. A lock left by a crash also blocks **Run now** on the Scheduled jobs page until it expires (1800 seconds for the main job, 900 by default for others); clearing **Job locks** on the Redis page (it removes keys matching `rivetmsp:lock:*`) is the recovery step instead of deleting keys by hand. The lock keys also need the Redis module switch on.
3. The Scheduled jobs page shows a **Lock held** badge with the seconds left.

### What can go wrong

The Redis page tells the reason for a failed test: auth (wrong or missing password or user), tls (handshake failed), unreachable (nothing answered), invalid (a field cannot be used), unexpected (any other error; read the message shown). Fix the setting named, then test again.

## Part 3: health addresses

Two small addresses are meant for load balancers and monitoring tools. Both return JSON and are never cached.

| Address | Answer | Meaning |
|---|---|---|
| `/health/live.php` | Always `200` with `{"status":"ok"}` | The web server and PHP are answering. It touches nothing else |
| `/health/ready.php` | `200` with `{"status":"ready","checks":{...}}` | The database answers and its schema version is at least what this code needs. The report lists `database` and `schema` as ok or fail, and `redis` as ok or unavailable |
| `/health/ready.php` | `503` with `"status":"not_ready"` | The database query failed, or the database has not been updated to this code version. Run the database update |
| `/health/ready.php` | `404` with `{"status":"disabled"}` | The readiness check is switched off in the settings table, **or the database could not be reached at all**. The switch is the `core.health.enabled` flag (the code comment names `config_core_health_enabled` in the settings table); the flag also reads as off if the settings read fails. The switch is on after the update that introduced it, so in practice a `404` most likely means the database is down, but it does not prove it |

Redis never fails readiness. These addresses are public: nothing in `nginx.conf` or the installer limits them to a monitoring address, and `ready.php` tells anyone whether the database and schema are current. If that matters, restrict them in your reverse proxy. No host names, versions or error text are returned.

Check from the server:

```
curl -s -o /dev/null -w "%{http_code}\n" https://<domain>/health/live.php
curl -s https://<domain>/health/ready.php
```

A database outage therefore looks like a missing page (`404`), not a `503`. A load balancer or monitor that treats `404` as "not deployed" will misread it, so alert on any answer other than `200` from `ready`.

Use `live` to restart a dead web process and `ready` to take a server out of rotation. Do not use `ready` as a restart trigger: a database outage would restart a healthy web server.

The readiness switch is on after the database update that introduced it, and the app has no screen for it. A `404` normally means the database is unreachable. Turning it off needs a database change and is not verified here.

### Undo

Nothing here changes data. To stop monitoring, remove the check from your monitoring tool.

## Part 4: the Server status page

### What it is for

One screen that shows whether this server is healthy: the database version, the PHP extensions, and CPU, memory and disk. It only reads; it never changes anything. It does not check Redis, scheduled jobs or backups. Those have their own pages, and Server status links to them.

### Before you start

- An administrator account. You must be signed in (a visitor who is not signed in is sent to the login page). A signed-in user with any other role gets "Tell your admin: Your role does not have admin access."
- Nothing to switch on. Memory is read from `/proc/meminfo` (Linux). On another platform, or if PHP cannot read it, Memory shows WARN "Could not read /proc/meminfo on this platform". CPU load shows WARN "Could not read the load average on this platform" only where PHP has no load average.

### Steps

1. Open Administration, Maintenance, Server, **Server status**.
2. Read the badge at the top right: **All healthy** (no WARN or FAIL), **Mostly healthy** (at least one WARN, no FAIL) or **Needs attention** (at least one FAIL). The line below it counts OK, to review and failing checks.
3. Read the two groups of checks. Each line has a badge (OK, WARN, FAIL), a name and a short detail. See [the limits table](#what-each-check-means).
4. Press the browser reload button to check again. The page has no refresh button and no history.
5. Use the buttons on the page for the next step: Scheduled jobs, Redis, Backups, Update.

### How to check it worked

The page opens with a badge and two groups, **Application and database** and **CPU, memory and disk**. Three checks in the first group (database version, application version, PHP extensions) and three in the second (CPU load, Memory, Disk space).

### How it works

![Flow chart of the Server status page: the sign-in and administrator checks, the database version, PHP extensions, CPU, memory and disk checks, and the result](../concepts/diagrams/server-status-page.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 to 3 | includes/check_login.php and includes/auth_check.php, the sign-in check |
| 4 to 5 | admin/includes/inc_all_admin.php, the admin flag check and denyAccess |
| 6 to 7 | src/Ops/ServerStatus.php, functions app() and latestDatabaseVersion |
| 8 | src/Ops/ServerStatus.php, function app() (extension list) |
| 9 | src/Ops/ServerStatus.php, functions cpuCheck, memoryCheck, diskCheck |
| 10 | src/Ops/ServerStatus.php, the limits in those functions |
| 11 | admin/server_status.php, ServerStatus::summarize and the header badge |

</details>

### The same flow as text

1. **You:** Open Administration, Maintenance, Server status → go to step 2.
2. **RivetMSP:** Are you signed in? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Sent to the login page
4. **RivetMSP:** Is your role flagged as Administrator? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Refused: Tell your admin: Your role does not have admin access.
6. **Database:** Read the database version the install records (stored data) → go to step 7.
7. **RivetMSP:** Compare it with the version the program files need → go to step 8.
8. **RivetMSP:** Check the seven required PHP extensions are loaded → go to step 9.
9. **RivetMSP:** Read CPU load, memory and free disk space of the server → go to step 10.
10. **RivetMSP:** Mark each check OK, WARN or FAIL against fixed limits → go to step 11.
11. **Browser:** Show the header badge, counts and each check; nothing is changed

### What each check means

| Check | OK | WARN | FAIL |
|---|---|---|---|
| Database version | Database is at the version the code needs | Database is behind the code (open Administration, Update, press **Update Database**), or the version could not be read | never |
| Application version | Always OK; shows the version | never | never |
| PHP extensions | All of mysqli, curl, mbstring, gd, zip, openssl and json are loaded | never | One or more missing; they are named |
| CPU load | 1-minute load below 0.9 per core | 0.9 per core or more | 1.5 per core or more |
| Memory | Under 85% used | 85% or more used | 95% or more used |
| Disk space (the drive holding the app folder) | At least 15% and 5 GB free | Under 15% or under 5 GB free | Under 5% or under 2 GB free |

Memory counts what a new process can still get (the kernel's "available" figure), so cache does not look like use. If the core count cannot be read, CPU load is shown with no limit applied. A WARN on disk or CPU can mean the server is busy for a short time; reload to see.

### Undo

Nothing to undo. The page changes no data and has no settings.

### What can go wrong

- **Database version WARN:** it also shows when the version could not be read. After an update it means the database step was not applied. Use Administration, Update.
- **Memory shows "Could not read /proc/meminfo":** the server is not Linux, or PHP is not allowed to read `/proc`. **CPU load** shows "Could not read the load average" only where PHP has no load average. If the core count cannot be found, CPU is OK with no limit applied. **Disk space** shows "Could not read disk space for this install." when PHP could not read the app folder's space. The other checks still work.
- **Disk FAIL:** free space before the next backup, or backups fail.
- **You need Redis, cron or backup health:** this page does not test them. Use the buttons on the page, or Parts 1 and 2 above.
- Not verified: the page has not been run against a live server for this guide; the limits above come from the code.

## Part 5: the Debug page

### What it is for

A read-only page of server facts to attach to a support request: the version, the code revision, the PHP setup, the web server and operating system, whether the database matches the shipped structure, and how big the data is. It changes nothing.

### In one minute

The Debug page answers "what is this server running, and is anything set up wrong?" in one place. Each check shows a green tick or a red cross, so a missing PHP extension or a low PHP limit stands out. Support staff and AI assistants can read the same page to see your setup without asking you ten questions. It holds no passwords or keys, but it does show your site name, folder path, server software and table names, so read it before you paste it into a public place.

### Before you start

- An administrator account. You must be signed in (a visitor who is not signed in is sent to the login page). A signed-in user with any other role gets "Tell your admin: Your role does not have admin access."
- Nothing to switch on.

### Steps

1. Open Administration, Maintenance, **Debug**.
2. Read the top table: **RivetMSP release version**, **Current DB Version**, **Current Code Commit** (the git hash) and **Current Branch**.
3. Read the checks (see [what each part shows](#what-the-debug-page-shows)). A red cross means the value is below what the page expects.
4. Copy the parts you need into your support request. Reload the page to check again; there is no refresh button.

### How to check it worked

The page opens with the title Debug, the four-line version table, then System Information, PHP Extensions and Configuration, Database Structure Comparison, Uploads Directory Stats, Database Stats and Table Stats.

### What the Debug page shows

| Part | What it shows |
|---|---|
| Version table | Application version, database version, the git commit hash and the git branch of the code folder. The two git lines are empty if the folder is not a git checkout or `git` cannot run. |
| System Information | Operating system line, web server software, kernel version and database server version. |
| PHP Extensions | A tick or cross for mysqli, intl, curl, mbstring, gd, zip and xml. |
| PHP Configuration | `shell_exec` enabled; `upload_max_filesize` and `post_max_size` at least 500M; `memory_limit` at least 128M; `max_execution_time` at least 300 seconds; PHP at least 8.5.0. |
| Shell Commands | Whether `whois`, `dig` and `git` are found (shows the path, or "Not Found"; "shell_exec Disabled" when shell_exec is off). |
| SSL Checks | Whether you reached the page over HTTPS, and whether the certificate for that host name is inside its valid dates ("Unable to retrieve certificate" if the page cannot connect to itself). |
| Domain Checks | Whether the host name in the address bar looks like a full domain name. |
| File Permissions | Whether the web server user can write to the web root folder, and that folder's path. |
| Database Structure Comparison | Compares the live database with the `db.sql` file shipped with the code: missing or extra tables and columns, and column type mismatches. "No discrepancies found" is the clean result. |
| Uploads Directory Stats | Number of files and total size of the uploads folder. |
| Database Stats and Table Stats | Totals for tables, fields, rows and size, then per table the fields, rows and size in MB. |

### How it works

1. You open the page. RivetMSP sends anyone who is not signed in to the login page and refuses signed-in users who are not administrators.
2. It reads the version numbers, runs `git` for the commit and branch, and reads PHP and server settings (system information, extensions, configuration).
3. It runs the shell commands, HTTPS and certificate, host name and web root writable checks.
4. It counts the files in the uploads folder.
5. It reads the database stats (a row count of every table, with table and column details), then compares the live structure with `db.sql`.
6. It shows every result on one page. Values in the tables below the version table are HTML-escaped. The version table (release version, database version, git commit, git branch) is printed as is.

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | admin/includes/inc_all_admin.php, the admin flag check and denyAccess |
| 2 to 5 | admin/debug.php, the sections built before the page markup (Shell Commands, SSL, Domain, File Permissions, Uploads Directory Stats, Database Stats, Database Structure Comparison, in that order) |
| 6 | admin/debug.php, the page markup (htmlspecialchars on the tables below the version table; the version table, near "RivetMSP release version", prints APP_VERSION, CURRENT_DATABASE_VERSION, the commit hash and the branch with plain `echo`) |

</details>

### Details

- **Counts every row.** The page runs a row count on every table each time it loads. On a very large database it can be slow.
- **Not a security report.** The ticks compare against fixed numbers in the page (500M, 128M, 300 seconds, PHP 8.5.0). A cross is a hint, not proof of a fault. A command-line PHP can have different limits from the web server's PHP; this page shows the web server's values.
- **Extra columns or tables** in the comparison can be harmless (custom additions). Missing ones usually mean a database update did not finish: see Administration, Update.
- **What to leave out when sharing.** The host name, the web root path, server software and table names are shown as they are. Remove them if your support channel is public. No setting hides them.
- **Settings:** the page has none. The database update is covered in [Server status](#part-4-the-server-status-page) and the reference chapter below.
- **If `shell_exec` is disabled:** `admin/debug.php` calls `shell_exec('git log ...')` and `shell_exec('git rev-parse ...')` at the top, before it checks whether `shell_exec` is enabled. The page can then raise a PHP error or warning instead of showing empty git lines. The code does not guard against this.
- Not verified: the page has not been run against a live server for this guide.

### Undo

Nothing to undo. The page changes no data and has no settings.

### What can go wrong

- **Git lines empty:** the code folder is not a git checkout, or `git` is not installed.
- **SSL certificate "Unable to retrieve certificate":** the server cannot connect to its own host name on port 443 (for example behind a proxy).
- **Red cross on PHP limits:** raise the value in the PHP configuration for the web server and reload PHP.
- **Page is slow:** the row counts above. Reload once the database is smaller or the server is quiet.

## Related guides

- [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md)
- [Data retention, archive, trash and delete](../concepts/18-data-retention-archive-trash-delete.md)
- [Architecture and the request lifecycle](../concepts/01-architecture-and-request-lifecycle.md)
- [Reference: Scheduled jobs (Cron Manager)](../reference/10-operations-and-maintenance.md#scheduled-jobs-cron-manager)
- [Reference: Redis](../reference/10-operations-and-maintenance.md#redis)
- [Reference: Enable Cron Job](../reference/02-mail-and-notifications.md#enable-cron-job)
- [Key rotation and escrow](07-key-rotation-and-escrow.md)
- [Reference: Server status](../reference/10-operations-and-maintenance.md#server-status)
- [Reference: Debug](../reference/10-operations-and-maintenance.md#debug)
