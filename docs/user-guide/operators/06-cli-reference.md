# CLI reference

## What this is for

This page lists every command-line script that ships with RivetMSP: what it is for, its options, an example and when to use it. It is for the person who runs the server. Scripts in `deploy/` are shell scripts that run as root. Scripts in `scripts/` are PHP and run as the account named in each entry. The web server refuses to serve both folders.

## Before you start

- A shell on the server. `<app-dir>` is the application folder, for example `/var/www/msp.example.com`.
- Run PHP scripts as the web user unless the entry says otherwise: `sudo -u www-data php <app-dir>/scripts/<name>.php`. PHP scripts read `config.php`, so they need the application's own files.
- Root shell scripts that run privileged work (`backup.sh`, `restore.sh`, `restore_drill.sh`, `update.sh`) must be run from the root-owned copy in `/usr/local/lib/rivetmsp-deploy`, written `<tools>` below. See [Upgrade and rollback, Step 0](04-upgrade-and-rollback.md#step-0-one-time-setup-of-the-root-tooling).
- Exit codes matter in scheduled jobs. Where known they are listed.

## Quick table

| Script | Run as | Use it to |
|---|---|---|
| `deploy/install.sh` | root | Stand up a server or a new instance |
| `deploy/harden.sh` | root | Apply or re-apply server hardening |
| `deploy/backup.sh` | root | Make an encrypted backup |
| `deploy/restore.sh` | root | Restore an encrypted backup |
| `deploy/restore_drill.sh` | root | Prove an encrypted backup restores |
| `deploy/update.sh` | root | Update with a backup first |
| `deploy/install-trusted-tooling.sh` | root | Install the root-owned tooling copy |
| `deploy/install-web-update.sh`, `deploy/web-update.sh` | root | Let the Update page update safely |
| `deploy/setup-build-host.sh` | root | Install the agent builder |
| `scripts/setup_cli.php` | web user | First-time setup without a browser |
| `scripts/update_cli.php` | owner of the files | Pull code, update the database |
| `scripts/keys_cli.php` | root or key file owner | Manage the key file |
| `scripts/rewrap_cli.php` | web user | Move stored secrets to the active key |
| `scripts/vault_v3_cli.php` | web user | Switch the vault to the v3 format |
| `scripts/unifi_sync_cli.php` | web user | Sync UniFi by hand |
| `scripts/endpoint_agent_publish.php` | web user or root | Publish an agent program |
| `scripts/build_host_setup.php`, `rmm_postgres_backup_env.php`, `rmm_store_bootstrap.php` | internal | Called by other scripts |
| `scripts/check_openapi_drift.sh` | developer | Compare the API router and its spec |

## Install and operate (`deploy/`)

### `install.sh`

Purpose: stand up an instance. Options, stages and examples are on [Install on a server](02-install-baremetal.md). Example: `sudo deploy/install.sh --domain=msp.example.com --email=admin@example.com`. Use it once per instance, or with `--restore-from` to build a server from a backup.

### `harden.sh`

Purpose: [Hardening and web routes](03-hardening-and-web-routes.md). Options: `--dry-run`, `--domain`, `--app-root`, `--php-sock`, `--ssl-cert`, `--ssl-cert-key`, `--proxy-mode`, `--trusted-proxy`, `--default-vhost`, `--allow-port`, and the `--skip-*` switches. Example: `sudo deploy/harden.sh --dry-run`.

### `backup.sh`

Purpose: encrypted backup. Options: `--app-dir` and `--passphrase-file` (both required), `--retention-days` (default 14), `--dest`, `--offsite[=<config>]`, `--no-offsite`, `--offsite-retention-days`. Example: `sudo <tools>/backup.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase`. Exit 0 ok, 3 off-site copy failed (local archive fine), other non-zero failure. See [Backup and disaster recovery](05-backup-and-disaster-recovery.md).

### `restore.sh`

Purpose: replace an instance's database and uploads with an archive. Options: `--app-dir`, `--backup`, `--passphrase-file`, `--confirm-restore` (all required), `--key-file`, `--key-file-dest`, `--settings-key-file`, `--no-pre-restore-backup-confirmed`, `--unattended`. Normally used on a clean instance; also used for a rollback, see [Upgrade and rollback](04-upgrade-and-rollback.md#roll-back). It drops and recreates the database. See [Restore an encrypted archive](05-backup-and-disaster-recovery.md#restore-an-encrypted-archive).

### `restore_drill.sh`

Purpose: prove the newest archive restores. Options: `--app-dir`, `--passphrase-file` (required); `--backup`, `--dest`, `--settings-key-file`, `--php`. Exit 0 pass or warning, 1 fail, 2 not set up. Needs the scoped `drill_` database account.

### `update.sh`

Purpose: update with a mandatory backup choice. Options: `--app-dir` (required), exactly one of `--passphrase-file` or `--no-backup-confirmed`, `--unattended`. Example: `sudo <tools>/update.sh --app-dir=<app-dir> --passphrase-file=/etc/itflow/backup-passphrase`. See [Upgrade and rollback](04-upgrade-and-rollback.md).

### `install-trusted-tooling.sh`

Purpose: copy `deploy/` (without `.md` files) to `/usr/local/lib/rivetmsp-deploy` as root. Options: `--dest=<path>`, `--web-user=<name>` (records the web user in `/etc/rivetmsp/web-user.conf`; refuses `root`). Run it after every update that changes `deploy/`.

### `install-web-update.sh` and `web-update.sh`

`install-web-update.sh` options: `--app-dir`, `--web-user` (default `www-data`), `--passphrase-file` or `--no-backup-confirmed`. It writes the helper configuration and one `sudoers` rule. `web-update.sh` is what that rule runs; it takes only an optional `--branch=<name>` that must be a valid name and a branch the remote already has, forward only. Do not call it by hand.

### `setup-build-host.sh`

Purpose: the agent builder. Options include `--check`, `--yes`, `--uninstall`, `--app-dir`, `--name`, `--site-url`. See [Agent build and rings](11-agent-build-and-rings.md).

### Environment switches for the root scripts

`RIVETMSP_ALLOW_UNTRUSTED_TOOLING=1` and `RIVETMSP_ALLOW_UNTRUSTED_GIT=1` let a root script run from, or against, a tree the web user can write. They exist for an operator who has reviewed the tree. The shipped systemd units never set them. Leave them unset.

## Application scripts (`scripts/`)

### `setup_cli.php`

Purpose: first-time setup without a browser: writes `config.php`, imports `db.sql`, seeds default categories, statuses and roles, creates the first administrator and the audit-chain genesis anchor.

Run from the `scripts` folder as the web user. The options are in [First-time setup](../00-first-time-setup.md#install-from-the-command-line). Two things to know:

- Passwords can come from the environment: `ITFLOW_DB_PASSWORD` and `ITFLOW_ADMIN_PASSWORD`. The administrator password must meet the staff policy (12 or more characters, not the name or email).
- **Exit codes cannot prove success.** A missing argument, an unreachable database, a bad host or a bad `--settings-enc-key` end with `die("message")`, which exits 0. A failure after `config.php` is written removes that file and exits 1. In scripts, check `config.php` for the last line `$config_enable_setup = 0;` as `install.sh` does.
- `RIVETMSP_SKIP_KEYFILE=1` skips the attempt to create `/etc/rivetmsp/keys.json`.

If `config.php` already exists the script prints that and stops.

### `update_cli.php`

Purpose: update the code and database. Must run as the **owner** of the file (it exits with a hint such as `sudo -u www-data php update_cli.php` otherwise). Refuses to run from a web request.

| Option | Does |
|---|---|
| `--update` (default) | Runs `git fetch fork` (60 second timeout), moves onto the release channel branch (forward only), then runs a plain `git pull fork <branch>` (no `--ff-only`, so it merges or fails; the in-page Update App without the helper pulls fast-forward only). A refused branch switch exits 1 with `Update stopped:`; a failed pull exits 1. |
| `--force_update` | `git fetch --all`, then `git reset --hard fork/<channel branch>`. **Discards local changes.** (Older repository notes say `origin/master`; the code uses the channel branch on the `fork` remote.) |
| `--update_db` | Applies every pending database step, in order, to the latest version. Prints the old and new version, or that it is already current. A refused step exits 1 with the reason; a held migration lock exits 1. The step for database 2.6.151 (RivetCore migrations 0066 to 0072, the Security module tables) skips itself and leaves the version at 2.6.150 when `rivet/rivet-core` is not installed; the command then still prints `Database updated from version 2.6.150 to 2.6.150.` and exits 0, so compare the printed new version with `The latest database version is ...`. |
| `--rewrap_secrets` | Wraps secrets still stored in plain text with the settings key. Safe to repeat. Exits 1 if the key is missing. |
| `--help` | Usage. |

Git runs with repository hooks and `core.fsmonitor` switched off, so commands configured inside `.git` are not run. The script does not set git's `safe.directory`: if git reports "dubious ownership", see [Git ownership and the shared group](04-upgrade-and-rollback.md#git-ownership-and-the-shared-group-update-page-without-the-helper).

Example: `cd <app-dir>/scripts && sudo -u www-data php update_cli.php --update_db`. An install already at database 2.6.150 runs this after deploying the new code to get the Security tables (see [Database steps to know about](04-upgrade-and-rollback.md#database-steps-to-know-about)); the Update page's **Update Database** does the same. Use `deploy/update.sh` instead of `--update` on a server, so a backup happens first.

### `keys_cli.php`

Purpose: the key file. Commands: `status [--json] [--inventory]`, `generate [--fresh] [--path=<file>]`, `fingerprint [<kid>]`, `add-key [--no-activate]`, `set-active <kid>`, `retire <kid> [--force]`. It prints key ids, fingerprints, ages and counts, never keys. Run as root for `/etc/rivetmsp/keys.json`. Example: `sudo php <app-dir>/scripts/keys_cli.php status --inventory`. All procedures are on [Key rotation and escrow](07-key-rotation-and-escrow.md). `--force` on `retire` can make stored values unreadable.

### `rewrap_cli.php`

Purpose: move every stored encrypted value to the active key. Options: `--dry-run`, `--status`, `--only=<table or table.column>`, `--vault`, `--batch=N` (default 200), `--max-batches=N`, `--passes=N` (default 5), `--actor=<user id>`, `--json`, `--help`. Exit 0 clean, 1 failures or conflicts remain, 2 usage or refusal. Run `--dry-run` first, then repeat without it until a pass changes nothing. See [Key rotation and escrow](07-key-rotation-and-escrow.md).

### `vault_v3_cli.php`

Purpose: the credential vault v3 format. Commands: `status`, `prepare`, `enable`, `disable`. The flag stays off until you run `enable`, and an update never changes it. Order: `keys_cli.php generate`, `rewrap_cli.php`, `vault_v3_cli.php prepare`, `rewrap_cli.php --vault --dry-run`, `rewrap_cli.php --vault`, `vault_v3_cli.php enable`. Take a database dump first. Exit 1 when refused, 2 for a bad command.

### `unifi_sync_cli.php`

Purpose: sync every enabled UniFi integration (local and cloud) by hand and print a line per step. You do not need to schedule it: `cron/cron.php` already syncs each enabled controller automatically, at most once every 15 minutes, once **Enable Cron Job** is on. Use the script only for a manual run. See [Integrations](../29-integrations.md).

### `endpoint_agent_publish.php`

Purpose: publish an agent program to the server, with the same checks as Administration, Endpoint agent, Agent binaries. Run as the web user or root.

```
sudo -u www-data php <app-dir>/scripts/endpoint_agent_publish.php dist/agent-windows-amd64.exe --version 1.2.0 --arch amd64 --activate --release pilot --rollout 10
```

Options: `--version X.Y.Z` and `--arch amd64|arm64` (required), `--os windows|linux` (default windows), `--activate` (Windows: the program new installers are made from), `--release stable|pilot`, `--rollout N` (default 10), `--notes <text>`, `--msi` (the file is an installer template; no release options apply). Needs the endpoint agent tables (`php scripts/update_cli.php --update_db`). Rings and rollout are in [Agent build and rings](11-agent-build-and-rings.md).

### Internal scripts

`build_host_setup.php` is called by `setup-build-host.sh` to create or rotate the build host and prints a token on standard output; do not run it by hand. `rmm_postgres_backup_env.php` lets `backup.sh` and `restore.sh` reach the optional PostgreSQL RMM store without printing its password. `rmm_store_bootstrap.php` is the bootstrap file for the RivetCore store migrate and verify scripts under `vendor/rivet/rivet-core/scripts/`; `deploy/update.sh` restores those scripts after composer removes them. `scripts/vendor-fixups/sync-rmm-postgres-cli-scripts.sh` does that.

### `check_openapi_drift.sh`

For developers and CI. Exits 1 when the API router and `api/v1/openapi.yaml` disagree, 2 if a file is missing. The Android client check runs only if `APISERVICE_KT` points at that file.

## Scheduled scripts (`cron/`)

The `cron/*.php` scripts are run by cron, not by hand. They are listed with the lines the installer writes on [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md), and in the Cron Manager ([Reference: Scheduled jobs](../reference/10-operations-and-maintenance.md#scheduled-jobs-cron-manager)).

## Check it worked, undo, what can go wrong

- Each command prints its result. For `update_cli.php` and `keys_cli.php` re-run `--help` or `status` to confirm.
- Undo is per command: restore from a backup for database changes, `keys_cli.php` only edits the key file (keep an offline copy first), `harden.sh` leaves `.bak-<timestamp>` files.
- "This script must be run by the file owner": use `sudo -u <owner>`. "can only be run from the command line": you called it through the web, which the web server also refuses.

## Related guides

- [Install on a server (bare metal)](02-install-baremetal.md)
- [Upgrade and rollback](04-upgrade-and-rollback.md)
- [Backup and disaster recovery](05-backup-and-disaster-recovery.md)
- [Key rotation and escrow](07-key-rotation-and-escrow.md)
- [Config file and environment variables](08-config-and-env-reference.md)
- [System settings and maintenance](../36-system-settings-maintenance.md)
