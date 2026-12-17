# Upgrade and rollback

## In one minute

RivetMSP updates in two parts. First the program files are brought up to date with `git pull` from the release channel you follow (Production or Beta). Then the database is brought up to the version the new files expect. A good update takes a backup before it starts, because the database part cannot be undone by the program. A server only moves forward: it never installs older code by itself. If an update goes wrong, the way back is the backup you took first.

## How it works

![Flow chart of an update: the daily check, the root-owned tooling and git checks, the backup, git pull, composer, database steps and the PHP reload](../concepts/diagrams/backup-update-and-recovery-b.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | includes/update_check_schedule.php, UPDATE_CHECK_HOUR and updateCheckClaim; functions.php fetchUpdates |
| 2 | admin/post/update.php (helper mode, update checks); deploy/web-update.sh (require_git_tree_trusted, before it starts update.sh) |
| 3, 4 | deploy/update.sh main() order: parse_args, require_root, validate_args (backup choice), then require_trusted_tooling |
| 5, 6 | deploy/lib/common.sh, require_trusted_tooling |
| 7 | deploy/update.sh run_pre_update_backup |
| 8, 9 | deploy/update.sh determine_owner (require_git_tree_trusted, after the backup; the helper path checks before it as well) |
| 10, 11 | deploy/update.sh run_git_pull; scripts/update_cli.php --update; includes/release_channel.php, releaseChannelEnsureBranch |
| 12, 13 | deploy/update.sh run_composer_install, sync_rmm_postgres_cli_scripts |
| 14 | deploy/update.sh ensure_settings_key |
| 15, 16 | deploy/update.sh run_db_migrations; scripts/update_cli.php --update_db; admin/database_updates.php |
| 17, 18, 19 | deploy/update.sh reload_php_fpm; deploy/lib/common.sh php_fpm_unit |

</details>

### The same flow as text

This is the root update path (deploy/update.sh, also used by the page when the update helper is installed). Neither path can undo a database step; the pre-update backup is the way back.

1. **Cron:** Once a day after 03:00 (app time zone), fetch the update source and notify technicians if behind → go to step 2.
2. **You:** Press Update App on Administration > Update, or run update.sh as root → go to step 3.
3. **RivetMSP:** Was exactly one of a backup passphrase file or an explicit no-backup choice given? → neither or both: go to step 4; exactly one: go to step 5.
4. **RivetMSP:** Neither or both given: refused, nothing is touched
5. **RivetMSP:** Is the tooling root-owned and closed to other users' writes? (security check) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Refused with the reason; the program files and database are not touched
7. **RivetMSP:** With a passphrase file, run backup.sh first (it also makes the off-site copy when one is configured; if backup.sh exits non-zero, even only for the off-site copy, the update stops here). With the no-backup choice, no backup is taken → backup ok: go to step 8.
8. **RivetMSP:** Is the git folder free of other users' writes? (update.sh checks after the backup; the Update page helper, web-update.sh, checks before starting update.sh and update.sh checks again) (security check) → yes: go to step 10; no: go to step 9.
9. **RivetMSP:** Refused with the reason; the program files and database are not touched (a fresh backup is left behind only if a passphrase file was given)
10. **RivetMSP:** Move to the release channel branch (forward only) and git pull as the file owner → failed: go to step 11; ok: go to step 12.
11. **RivetMSP:** git pull failed (unreachable remote, missing fork remote, refused branch change, or git could not merge): stop, database untouched
12. **RivetMSP:** Refresh PHP libraries with composer install (skipped with a warning if composer.json or the composer command is missing; the update continues) → ok: go to step 14; failed: go to step 13.
13. **RivetMSP:** composer install failed: code is new, database not updated; fix and re-run. (A failed RMM PostgreSQL script restore after composer only warns)
14. **RivetMSP:** Add the settings key to config.php if the file has none → go to step 15.
15. **Database:** Apply every pending database step in order up to the latest version → failed: go to step 16; ok: go to step 17.
16. **RivetMSP:** A step failed or refused: code is new, database may be behind; investigate
17. **RivetMSP:** Reload PHP-FPM so old code is not served from cache → ok: go to step 19; failed: go to step 18.
18. **RivetMSP:** No PHP-FPM unit found or reload failed: code and database are updated but old bytecode may be served; reload by hand
19. **RivetMSP:** Update complete; check the Update page, then keep the pre-update backup

## Before you start

- A recent backup, and the passphrase file for it. See [Backup and disaster recovery](05-backup-and-disaster-recovery.md).
- Which path you use (pick one):
  - **The Update page** (Administration, Maintenance, Update). Works without the helper when the web user owns the program files, or when a shared-group setup passes the Checks (git, repository and `.git` writable, files writable). Otherwise it refuses and points to the helper. The reliable setup is the **update helper** (below).
  - **`deploy/update.sh`** as root, from the root-owned tooling copy.
  - **Docker:** see [Install with Docker Compose](01-install-docker.md#update).
- If the server already runs an earlier beta, read [Database steps to know about](#database-steps-to-know-about) first: an install at database 2.6.150 needs **Update Database** to receive the Security module tables.
- The release channel you want. Administration, Maintenance, Update, **Release channel**: **Production** (branch `master`, tested) or **Beta** (branch `beta`, early access, may carry unfinished work). Keep a live system on Production. See [Reference: Release channel](../reference/10-operations-and-maintenance.md#release-channel) and [Release channels and cutovers](#release-channels-and-cutovers).
- A server that can reach the update source. The updater fetches a git remote named `fork`; `install.sh` creates it from `origin`.

## Step 0: one-time setup of the root tooling

The root scripts refuse to run from a folder the web user can write, because that user could change the script and become root at the next run. After `install.sh`, the application folder is owned by `www-data`, so install the root-owned copy:

```
sudo deploy/install-trusted-tooling.sh
```

It copies `deploy/` (without `.md` files) to `/usr/local/lib/rivetmsp-deploy`, root-owned and read-only for others. Run `backup.sh`, `restore.sh`, `restore_drill.sh` and `update.sh` from there. **Run it again after every update that changes `deploy/`**: nothing refreshes that copy for you. `install.sh --install-backup-timers` does this step itself.

### The update helper (for the Update page)

```
sudo deploy/install-web-update.sh --app-dir=/var/www/msp.example.com --web-user=www-data --passphrase-file=/etc/itflow/backup-passphrase
```

Use `--no-backup-confirmed` instead of `--passphrase-file` only if you take backups some other way. It copies the whole `deploy/` folder to the same place (`cp -a`, so unlike `install-trusted-tooling.sh` it also copies `.md` files and `stress/`), writes `/etc/rivetmsp/web-user.conf` and `/etc/rivetmsp/web-update.conf` (both root-owned) and one `sudoers` rule that lets the web user run `web-update.sh` and nothing else. After that, **Update App** runs the helper: it takes the backup, updates as the owner of the files, runs composer and the database steps and reloads PHP-FPM, and reports a failure with the log tail (`/var/log/itflow-update.log`). With the helper installed, **FORCE Update App** is refused: the button still shows, but pressing it only displays an error telling you to run `deploy/update.sh` or `git reset --hard` on the server. The **Back up first** switch has no effect then; the helper's own config decides.

**Undo:** delete `/etc/sudoers.d/rivetmsp-web-update` and `/etc/rivetmsp/web-update.conf`. This leaves `/etc/rivetmsp/web-user.conf` and the tooling copy in `/usr/local/lib/rivetmsp-deploy` in place; the other root scripts still use both, so keep them.

## Steps

### With `update.sh` (recommended on a server)

1. Note where you are: `git -C <app-dir> rev-parse --short HEAD`. You will need it for a rollback.
2. Run:
   ```
   sudo /usr/local/lib/rivetmsp-deploy/update.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase
   ```
   Exactly one of `--passphrase-file` (take a backup first; abort if it fails) or `--no-backup-confirmed` is required; with neither, or with both, it refuses before touching anything. It checks its arguments (including the backup choice) before it checks the root-owned tooling. It runs `backup.sh` without `--no-offsite`: when an off-site copy is configured and fails, `backup.sh` exits 3 and `update.sh` treats that as a failed backup and stops, even though the local archive is fine. `--unattended` writes only to the log file. It does not use `--force_update` on purpose, so a hand edit on the server is merged or fails loudly, never discarded.
3. Read the end: `Code updated: <old> -> <new>` (or `Code unchanged (still at ...)` when nothing changed) and `=== Update complete for <app-dir> ===`. The log is `/var/log/itflow-update.log`.

What the script does, in order: backup, then check the git folder is trustworthy, then add the `fork` remote if missing, then set `core.fileMode=false` in the checkout's `.git/config` (so file-mode differences do not block a pull), then `git pull` through `scripts/update_cli.php --update` as the file owner (restoring `vendor/composer` first, which composer rewrites on every server), `composer install --no-dev --optimize-autoloader` (skipped with a warning, and the update continues, if `composer.json` or the `composer` command is missing, so the libraries may be stale; a failed composer run stops the update), copies the five RMM PostgreSQL helper scripts back into `vendor/` if the package stripped them (a failure here only warns), adds `$config_settings_enc_key` to `config.php` if there is none (back `config.php` up afterwards), applies the database steps, and reloads the PHP-FPM service (`php<full version>-fpm`, else `php<major.minor>-fpm`). If no PHP-FPM service is found it stops with an error and tells you to reload by hand.

### With the Update page

1. Open Administration, Maintenance, **Update**. Read the headline and **Checks**; each failed check shows a **Fix**.
2. Leave **Back up first** on.
3. Press **Update App**. Without the update helper, at most three presses a minute are accepted (needs Redis; with Redis off there is no limit). With the helper installed there is no press limit. Without the helper, Update App stops if the in-app backup cannot be built, for example when no Backup encryption passphrase (16 or more characters) is saved, unless **Back up first** is off.
4. If the headline says the database is behind, press **Update Database** (the helper already does this). Update Database takes a full backup first (it reuses one younger than 10 minutes) unless **Back up first** is off, and holds a lock for up to 900 seconds (needs Redis; with Redis off there is no lock). The three-a-minute limit applies only to Update App.

Without the helper, the Update page does only three things: backup, switch to the channel branch and pull. It runs no composer install, no RMM script restore, no settings-key creation, no PHP-FPM reload and no database steps (`vendor/` is tracked, so the pull brings the packages). You press **Update Database** yourself afterwards. Those other steps happen only through `update.sh` or the helper. Update App is shown only when the database is not behind; when it is behind, only Update Database is shown.

Update App refuses to start, and says why, when `exec`, git, the repository, `.git` writability or the app files fail. The table of checks and the shared-group arrangement for a non-helper setup are in the repository's `docs/UPDATING.md`; the helper makes them unnecessary. Do not combine the shared-group setup (`chmod g+rwX`) with the root scripts: they refuse a git folder that group or others can write. The reason is security: a git repository the web user can write can make git run code as the file owner (for example through `core.sshCommand`, a filter smudge command or `credential.helper`). The scripts switch off hooks and `fsmonitor` only, so they require everything under `.git`, and the app folder itself, to be owned by the file owner or root and not group- or other-writable.

### Git ownership and the shared group (Update page without the helper)

**What it is for.** Without the update helper, the Update page runs `git` as the web user (for example `www-data`) inside the app folder. If someone else cloned the folder, git refuses to work in it ("dubious ownership"), and the web user cannot write to `.git`. The Checks panel finds both problems and prints the fix. The fix is a **system-wide git setting** plus a **shared group** that holds both people.

**Before you start.** Root access on the server. The name of the web user and the app folder path (`<app>`). If you use the update helper or run `update.sh`, skip this section: the helper makes it unnecessary, and the shared group below conflicts with the root scripts (see "What can go wrong").

![Flow chart of the Update page checks for git ownership, .git write access and app folder write access](../concepts/diagrams/update-git-ownership-checks.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 to 7 | includes/update_checks.php updateChecks(): checks "exec", "git" and "repo" (no .git folder) return early |
| 8, 9 | check "repo" (looks for "dubious ownership" in git's output; any other git error is the second failure) |
| 10, 11 | check "gitwrite" (is_writable on each path) |
| 12, 13 | check "treewrite" (is_writable on each path) |
| 14 | admin/post/update.php: Update App is refused when a check with id exec, git, repo, gitwrite or treewrite has status fail |

</details>

### The same flow as text

1. **You:** Open Administration, Maintenance, Update → go to step 2.
2. **RivetMSP:** Is PHP exec() available? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Check exec fails; no other check runs → go to step 14.
4. **RivetMSP:** Does git run as the web user? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Check git fails; no other check runs → go to step 14.
6. **RivetMSP:** Is there a .git folder? (security check) → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Check repo fails; no other check runs → go to step 14.
8. **RivetMSP:** Can git read the repository as the web user? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Check repo fails. Dubious ownership: Fix adds a system safe.directory. Any other read error: Fix says to check the web user can read .git. The next checks still run → go to step 10.
10. **RivetMSP:** Can the web user write to .git, objects, refs (heads, remotes), index, HEAD and FETCH_HEAD, where they exist? (security check) → no: go to step 11; yes: go to step 12.
11. **RivetMSP:** Check gitwrite fails; Fix says to set up the shared group. The next check still runs → go to step 12.
12. **RivetMSP:** Can the web user write to the app folder, includes, admin, vendor/composer and the two database-version files? (security check) → no: go to step 13; yes: go to step 14.
13. **RivetMSP:** Check treewrite fails; Fix says to give the shared group write access → go to step 14.
14. **RivetMSP:** Every failing check is shown together, each with its own Fix. Update App is refused if any of exec, git, repo, gitwrite or treewrite failed

**Steps** (as root; use your own paths):

1. Let git accept the folder for every user: `git config --system --add safe.directory <app>`
2. Put the folder in a group that holds both users, and let the group write:
   ```
   chgrp -R www-data <app>            # or a dedicated group that holds both users
   chmod -R g+rwX <app>
   find <app> -type d -exec chmod g+s {} +
   git -C <app> config core.sharedRepository group
   ```
   If you use a dedicated group, add the web user and the administrator to it.
3. Reload Administration, Maintenance, Update.

**Check it worked.** "This folder is a git checkout", "The web user can write to .git" and "The web user can write to the app files" show as passing.

**Undo.** Remove the `safe.directory` line with `git config --system --unset-all safe.directory` (this removes every `safe.directory` entry, so re-add others you need), and take group write back with `chmod -R g-w <app>`. That does not undo the rest: also restore the group with `chgrp -R <owner> <app>`, remove the setgid bit from folders (`find <app> -type d -exec chmod g-s {} +`), unset `git -C <app> config --unset core.sharedRepository`, and remove the web user from the dedicated group if you made one.

**What can go wrong.**

- The shared group makes `.git` group-writable. The root scripts (`update.sh`, `web-update.sh`) refuse a git folder that group or others can write, so do not combine the two setups.
- The scripts in `deploy/` and `scripts/` do not set `safe.directory` themselves; they run git as the owner of the files, who owns the checkout.
- Update App refuses to start, with the failing check's explanation, until these checks pass.

### Command-line pieces

`scripts/update_cli.php` (run as the owner of the file, from anywhere): `--update` (runs `git fetch fork` with a 60 second timeout, then a plain `git pull fork <branch>`; a refused branch switch exits 1 with `Update stopped:`), `--force_update` (fetch, then hard-reset to the channel branch: **discards local changes**), `--update_db`, `--rewrap_secrets`. No option means `--update`. See [CLI reference](06-cli-reference.md).

## Check that it worked

- Administration, Maintenance, Update: headline **Up to date**, **Database** equals the latest version, no failed **Checks**.
- The version is shown on the page and in `includes/app_version.php`. The **RivetCore** tile shows the package version that came with the code (1.0.0-rc.87 in this release, pinned in `composer.json` and `composer.lock`).
- When you ran the database steps from the command line, the last lines read `Database updated from version <old> to <new>.` and `The latest database version is <latest>.`. If `<new>` is lower than `<latest>`, a step was skipped: see [Database steps to know about](#database-steps-to-know-about).
- `curl -s https://msp.example.com/health/ready.php` answers `{"status":"ready",...}` with HTTP 200; 503 `not_ready` if the database schema is behind the code; 404 `disabled` while readiness checks are off ([Monitoring](10-monitoring-redis-and-cron.md)).
- Open a client and a ticket. Run **Run drill now** on the backup page after the next backup.
- Look at the cron log for new errors.

## Database steps to know about

One run of **Update Database** applies every pending step in order, so a server several versions behind needs only one run. These steps are the ones that change what you must do or see:

| Step | What it does | What you do |
|---|---|---|
| 2.6.150 | Adds the column behind **Show personal To-do list** (Administration, Modules). The switch is off by default. Creates the to-do table through RivetCore (rc.83 and later). | Nothing. Turn the list on when you want it. |
| 2.6.151 | Runs RivetCore's migrations 0066 to 0072: the Security module tables (provider connections and findings, device state, ClamAV, configuration profiles, approvals, deployments, drift). The module's switches stay off (Administration, Endpoint agent, Security module). | An install that was already at 2.6.150 **must run Update Database** (the Update page button, or `php scripts/update_cli.php --update_db` as the file owner) after the new code is in place. Before this step only a fresh install (`db.sql`) had these tables; an install at 2.6.150 reported "already at the latest version" and never created them. |

The 2.6.151 step is skipped, and the version is not advanced, when the RivetCore package is not installed. The next **Update Database** retries it. Every run also ends with a RivetCore migration catch-up, which is idempotent and keeps its own record (`rivet_core_migrations`); it likewise does nothing when the package is missing.

After the step, confirm that the Update page shows **Database** as **Matches the code**.

**RivetCore from rc.80 to rc.87.** The release moves the pinned package from 1.0.0-rc.80 to 1.0.0-rc.87. The package arrives with the pull because `vendor/` is tracked; `update.sh` and the helper also run composer. Update Database applies the Core migrations the newer package brings (0058 to 0065, which include the to-do list and its subtasks, and 0066 to 0072 for Security). The changelog lists the user-visible parts; the rc.87 change makes the Approvals queue, the Deployments list and the revision picker read RivetCore's `security_config/revisions` and `security_config/deployments` routes, and the ClamAV tab read `security_state/devices`. It changes no database structure.

**UI audit fixes (branch `fix/ui-audit-2026-12`, not merged into `beta` when this page was written).** If your server follows a build that includes it, the latest database version is higher than 2.6.151 (the step is numbered 2.6.150 on the branch and is renumbered when merged). That step changes the stored contract template type "Partialy Managed" to "Partially Managed" and does nothing else. The branch also changes screens only (status pills, menus by permission level, read-only signed worksheets, wording on the installer and Update page), not the update process.

## Roll back

There is no one-step rollback. Database steps only go forward, and the Update page flags a database newer than the code as a failed check ("Database is newer than this code ... Do not run more updates"), and `docs/UPDATING.md` says never to run code older than the database. So a real rollback is **restore the pre-update backup, then put the old code back**. This sequence is reasoned from the scripts and has not been run on a live server.

1. Stop the site or put it behind maintenance in the proxy. Stop cron.
2. Restore the backup taken at the start of the update with `restore.sh`, run against this live instance ([steps](05-backup-and-disaster-recovery.md#restore-an-encrypted-archive)). It needs `--confirm-restore`, the passphrase file, the `.settings-key` file next to the archive (`--settings-key-file`), `--key-file` if the old server had a key file, and `/etc/rivetmsp/web-user.conf`. It takes a safety backup of the current state first, then drops and recreates the whole database and replaces `uploads/`. If the import fails, the database is left empty or partial; use the safety backup to recover.
3. Put the old code back as the file owner: `git checkout <old commit>` (the commit you noted), then `git checkout -- vendor/composer`. A checkout of a commit leaves the folder on a detached head; the next `Update App` moves it back onto the channel branch, forward only.
4. Reload PHP-FPM. Check the Update page: the **Database** version must equal what that code expects.
5. Start cron and the site.

If you only need to undo something small, restore from the backup without changing code when the new code is not the cause.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| "Refusing to run as root from a tree the web user can modify" | Run the script from `/usr/local/lib/rivetmsp-deploy` (Step 0). |
| "Refusing to run git/composer as ...: ... could be changed by another account" | The app folder or `.git` is group- or other-writable or owned by another user. Fix owner and mode as the message says. |
| "Pre-update backup failed" | The app was not touched. Fix the backup problem and run again. This also appears when only the off-site copy failed (`backup.sh` exit 3): fix the off-site destination, or the local archive is fine but the update still stopped. |
| `git pull` fails, or "Update failed" | Unreachable remote, a missing `fork` remote, a refused branch change, or git could not merge. Nothing else was run. A pull that fails is no longer reported as success. |
| "Update stopped: ..." about the channel | The branch you chose does not contain the code the server runs. A server never moves backwards. |
| The Update page says "Git refuses to work here because the folder is owned by a different user" (git's "dubious ownership") | Run `git config --system --add safe.directory <app>` as root, then set up the shared group. See [Git ownership and the shared group](#git-ownership-and-the-shared-group-update-page-without-the-helper). Or use the update helper instead. |
| The Update page says the app files are not owned by the web user | Install the update helper, or use `update.sh`. |
| "Database update stopped: ..." | A step refused because data needs your decision. Nothing of that step was applied. Read the message, fix the data, run `--update_db` again. |
| The database stays at 2.6.150 after **Update Database**, the headline still says **Database update needed**, and `update_cli.php --update_db` prints `Database updated from version 2.6.150 to 2.6.150.` | The 2.6.151 step skipped itself because the RivetCore package (`rivet/rivet-core`) is not installed or not loadable, so the Security tables were not created. The command still exits 0. Bring the package back (`composer install --no-dev --optimize-autoloader` as the file owner; `update.sh` runs composer for you), then run **Update Database** again. |
| "Another database update is running" | The RivetCore migration lock is held. Wait and run again. |
| A hand-edited tracked file such as `.htaccess` | It shows as a warning on the Checks panel (No hand-edited files). git refuses the pull only if the new release changes that same file; then commit or stash the edit. |
| Old behaviour after the update | PHP-FPM was not reloaded. `sudo systemctl reload php<version>-fpm`. (Not for Docker: see [Install with Docker Compose](01-install-docker.md#update).) |

## Details

- **Release process.** See [Release channels and cutovers](#release-channels-and-cutovers).
- **Database version.** `LATEST_DATABASE_VERSION` in `includes/database_version.php` (2.6.151 in this release, application version 26.10.53, RivetCore 1.0.0-rc.87). One run of `update_cli.php --update_db`, or one press of **Update Database**, applies every pending step in order. `db.sql` is the schema for new installs, not an exact snapshot of an upgraded database, which is why upgrades go through the steps.
- **Daily check.** The first cron run at or after 03:00 in the app's time zone fetches the update source and sends an in-app notice to technicians when the server's commit differs from the head of the channel branch. That is also true when the server is ahead of or diverged from it, and the notice repeats on each daily check while it stays true. The check does nothing if the settings column `config_update_check_last_at` is missing (code newer than the database), so a server whose database has not been updated gets no daily notices. Opening the Update page checks on demand.
- **`config.php` branch line.** `config.php` still contains `$repo_branch = 'master';`. The Update page ignores it and follows the release channel.
- **Docker** updates are `git pull`, rebuild, then the database step.

## Release channels and cutovers

### In one minute

RivetMSP is released on two lines. **Production** (the stable line, git branch `master`) is what live systems run. **Beta** (git branch `beta`) gets new work first and may carry unfinished features. Each server follows one line, chosen on the Update page. A release is cut by moving `master` forward to the tested state of `beta`; `master` never goes backwards. A cutover is a one-time change of which branch a server deploys from (the project's own example retires an old branch name in favour of `master`). It changes where the next update comes from, not your data, and a server never installs older code than it already runs.

### How it works

1. **Work lands on `beta`.** Short-lived feature branches are merged into `beta`. Beta servers follow it.
2. **A release is cut.** (This step comes from the release process in `docs/RELEASING.md`, not from application code.) After testing on a beta server, the changelog heading and `includes/app_version.php` carry the same version. Then `master` is fast-forwarded to `beta` (a pure fast-forward; if git refuses, `master` is merged into `beta` first) and that commit gets an annotated tag `vYY.MM.N`, for example `v26.10.16`. A beta pre-release tag, when needed, is `vYY.MM.N-beta.K`.
3. **Your server follows its channel.** The **Release channel** setting (Production or Beta) names the branch. **Update App** and `update_cli.php --update` fetch the `fork` remote, move onto the channel branch (forward only), then pull it. The daily update check and the Update page only fetch and compare; they change no files.
4. **Switching channel is checked first.** Saving a different channel fetches and compares. If your server runs commits the other channel does not have yet, the save is refused with the reason (installing older code on a newer database is unsafe). Saving does not install anything; the switch happens on the next **Update App**.
5. **A cutover on an installed server** means the checkout is moved onto the new deploy branch. If the old and new branch point at the same commit, no files change. Any branch that is not `beta` is treated as Production, so a server on a retired branch name is moved onto `master` at its next update, provided `master` contains everything the server runs. If it does not, the update is refused and nothing is changed.

### Details

- **What decides the channel.** The stored **Release channel** setting. If none is stored, the channel is taken from the checked-out branch. When the database update that adds the setting first runs, it is filled from the branch the server is on (`beta` gives Beta, anything else gives Production). Default after a fresh install: Production. Reference: [Release channel](../reference/10-operations-and-maintenance.md#release-channel).
- **Who can change it.** An Administrator, on Administration, Maintenance, Update. The change is written to the audit log. The setting only exists after **Update Database** has run; before that, saving shows a message asking you to run it.
- **Forward only.** The update helper (`web-update.sh`) applies the same rule on the server: it refuses a branch that does not contain the code the server runs. Without the helper, **Update App** refuses a diverged history (your commits and the channel's commits that the other lacks) before touching any file, and pulls fast-forward only. Through the helper or `update.sh`, the pull is a plain `git pull` (`update_cli.php --update`): a diverged history is merged or the pull fails, and the update stops. Only **FORCE Update App** (page, no helper) or `update_cli.php --force_update` hard-resets to the channel branch and discards local work. With the helper installed the FORCE button still shows, but pressing it only displays an error and does nothing.
- **New installs** are cloned from `master`, so they start on Production.
- **Tags.** `v1.x` and `v2.x` tags are legacy and are kept. The Update page shows the nearest tag, so never tag a commit a live server runs except as part of a release, and never move or delete a published tag. Use a branch for a rollback pointer, not a tag.
- **Generated files.** `vendor/composer/*` is rewritten on every server by composer. The updaters restore it before switching branch or pulling; never commit it from a server checkout.
- **What a cutover is not.** The maintainer's cutover plan (`docs/BRANCH_CUTOVER.md`) is a worked example for one site: take a rollback branch and a database dump, point the live checkout at `master` with an upstream, test `beta` on a copy, fast-forward `master`, update the live box, and delete the old branch name only after a few clean days. Its own header says the steps had not been run when it was written, so treat it as a plan, not as a tested procedure. The code-backed rules are the ones above.
- **Do before any cutover:** take the backup first ([Backup and disaster recovery](05-backup-and-disaster-recovery.md)) and note `git rev-parse --short HEAD`, as in [Steps](#with-updatesh-recommended-on-a-server).
- **If it goes wrong:** see [What can go wrong](#what-can-go-wrong) ("Update stopped" about the channel) and [Roll back](#roll-back).

## Related guides

- [Backup and disaster recovery](05-backup-and-disaster-recovery.md)
- [CLI reference](06-cli-reference.md)
- [Install on a server (bare metal)](02-install-baremetal.md)
- [System settings and maintenance: Update RivetMSP](../36-system-settings-maintenance.md#update-rivetmsp)
- [Reference: Update (release channel)](../reference/10-operations-and-maintenance.md#update-release-channel)
- [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md)
