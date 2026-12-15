# Config file and environment variables

## What this is for

This page lists everything an operator can set outside the application's own Settings screens: the values in `config.php`, the constants you may add to it, the `RIVETMSP_*` environment variables, and the files under `/etc/rivetmsp`. Every name here is read by the code. Values that are only used by tests are listed at the end so you can recognise them and leave them alone.

## Before you start

- `config.php` is a PHP file in the application folder, created by setup (mode 640, owner `www-data` after `install.sh`). Edit it as root or the web user and keep your own copy outside the server: `config.php` itself is **not** in any backup. The settings key from it (`$config_settings_enc_key`) is carried in the encrypted manifest of in-app backups, and `deploy/backup.sh` writes it to a separate `.settings-key` file (mode 0600, root only) that you must move off the server. The database password, base URL and any constants are in no backup. Backups hold only a fingerprint of the keys in `/etc/rivetmsp/keys.json`, so a restore also needs your offline copy of that file. A syntax error in it stops the whole site, so check with `php -l config.php` after every edit.
- Settings that people change in the application (for example **Enable Cron Job**) live in the database, not here. Where this page names one, it links to the reference chapter.
- `define('NAME', value);` lines and `$config_name = value;` lines both go in `config.php`.

## Written by setup

| Name | Meaning |
|---|---|
| `$dbhost`, `$dbusername`, `$dbpassword`, `$database` | Database login. `$mysqli` is opened from them. `install.sh` generates the password and writes it here without printing it. Rotate it if it was ever shown. |
| `$config_app_name` | Product name shown in mail subjects. Legacy default names resolve to RivetMSP. |
| `$config_base_url` | The host name (and folder) people use, without `https://`. Used to build links, the Stripe webhook host and passkey origins. |
| `$config_https_only` | `TRUE` by default. Sign-in is refused unless the request is HTTPS (PHP sees `HTTPS` as `on`) or it arrived with `X-Forwarded-Proto: https`. The app does not check who sent that header, so your reverse proxy must overwrite or strip it on every request. Cookies are marked secure. Set `FALSE` only on a private test server. Also checked by the compliance page. |
| `$repo_branch` | `'master'`. The Update page no longer uses it; it follows the release channel. |
| `$installation_id` | Random 32-character id of this install. Goes into backup manifests and is shown on the Telemetry page; see [Telemetry and the Installation ID](../reference/01-general-and-appearance.md#telemetry-and-the-installation-id). Do not change it. |
| `$config_settings_enc_key` | 64 hex characters. Wraps stored secrets (mail and API passwords, webhook secrets, two-factor seeds, the vault master key wrap, the RMM signing key). If it is lost, those values cannot be read. Keep an offline copy. `update.sh` adds one to an old install that has none. |
| `$config_enable_setup` | `0` once setup finished. While it is missing or `1`, every request goes to the setup wizard. A restored or hand-built `config.php` without the `$config_enable_setup = 0;` line exposes the public setup wizard. |

## Optional values in `config.php`

| Name | Default | Meaning |
|---|---|---|
| `CONST_GET_IP_METHOD` | unset: the connection address | `HTTP_X_FORWARDED_FOR` or `HTTP_CF_CONNECTING_IP`: where the visitor's address comes from. Only honoured together with the proxy lists below. |
| `CONST_TRUSTED_PROXIES` | none | Addresses or `address/prefix` entries (array or comma-separated string) of proxies you trust. |
| `CONST_CLOUDFLARE_RANGES` | Cloudflare's published list, built in | Replaces the built-in Cloudflare list. |
| `$config_keyfile` | `/etc/rivetmsp/keys.json` | Key file path. `''` switches the file lookup off. Wins over the environment. |
| `RIVETMSP_KEYFILE` | | The same, as a constant, used if `$config_keyfile` is not set. |
| `$config_crypto_v3_settings` | on when a key file exists | Force v3 sealing of settings on or off. Reads accept every format regardless. |
| `$config_crypto_v3_totp` | follows the setting above | The same for two-factor seeds. |
| `$config_crypto_state_dir` | `backups/crypto-state` in the app folder, else a temp folder | Where `rewrap_cli.php` keeps its progress files. |
| `$config_web_group` | found from `www-data`, `apache`, `nginx` or `http` | Group that must be able to read the key file. |
| `$config_csp_img_src` | none | Extra image sources for the content security policy: space-separated `https://` origins, optional `*.` prefix and port. Anything else is dropped. |
| `$config_csp_cloudflare_insights` | off | `true` allows the Cloudflare analytics script and its connection. |
| `RMM_STATE_DIR` | `backups/rmm-state` | Where the endpoint module keeps its on/off state file. `''` disables the fast path. If you change it also set `RMM_GATE_STATE_DIR` in the web server's environment. |
| `EA_BINARY_DIR` | `backups/endpoint-agent` | Where published agent programs are kept. |
| `EA_TRANSFER_DIR` | `backups/endpoint-transfer` | Where files copied to or from a device wait. |
| `EA_BINARY_MAX_BYTES` | `67108864` (64 MiB) | Size cap in bytes on one uploaded agent program. Define it in `config.php` to change it. A smaller value is raised to at least 1024 bytes. |
| `EA_ALLOW_NON_WINDOWS` | off | `true` forces Linux enrolment on. The setting **Allow Linux devices to enroll** is on by default anyway. |
| `EA_ALLOW_INSECURE_HTTP` | off | Loopback test servers only. Never in production. |

The proxy settings are explained with examples on [Hardening and web routes](03-hardening-and-web-routes.md#client-address-behind-a-proxy). The key file settings are on [Key rotation and escrow](07-key-rotation-and-escrow.md).

**Not config.php values.** `config_login_key_required` and `config_login_key_secret` (the sign-in key) are database settings edited under Administration, Settings, Security; see [Reference: Login key](../reference/04-users-roles-and-security.md#login-key). Release channel, Enable Cron Job and the backup passphrase are also database settings ([Release channel](../reference/10-operations-and-maintenance.md#release-channel), [Enable Cron Job](../reference/02-mail-and-notifications.md#enable-cron-job), [Backup encryption passphrase](../reference/10-operations-and-maintenance.md#backup-encryption-passphrase)).

## Environment variables

PHP-FPM clears the environment of its workers and cron starts with a nearly empty one, so a plain `export` does not reach the application. Use the web server or pool configuration, or the env file for Redis.

| Variable | Meaning |
|---|---|
| `RIVETMSP_REDIS_HOST`, `_PORT`, `_DB` | Redis address and database number. Built-in default `127.0.0.1` port `6380`, database 0. |
| `RIVETMSP_REDIS_PASSWORD` | Redis password. |
| `RIVETMSP_REDIS_USERNAME` | ACL user. Needs a password. Empty means the default user. |
| `RIVETMSP_REDIS_TLS` | `1` to connect with TLS. |
| `RIVETMSP_REDIS_TLS_VERIFY` | `0` to skip certificate checking (testing only). Default on. |
| `RIVETMSP_REDIS_TLS_CA_FILE`, `_TLS_CERT_FILE`, `_TLS_KEY_FILE` | CA certificate, and client certificate and key for mutual TLS. The files must be readable by the web user. |
| `RIVETMSP_REDIS_ENV_FILE` | Path of the env file. Default `/etc/rivetmsp/redis.env`. |
| `RIVETMSP_KEYFILE` | Key file path (after `$config_keyfile`, before the default). |
| `RIVETMSP_MCP_ENABLED` | `0` is a hard off switch for the built-in remote MCP server that no setting can undo. |
| `RIVETMSP_MCP_ISSUER`, `RIVETMSP_MCP_AUDIENCE` | Override the remote MCP issuer and audience settings. Shown read-only in the settings page when set. |
| `RIVETMSP_WEBHOOK_ALLOW_PRIVATE` | `1` lets outgoing webhook and client-metadata fetches reach private addresses. For test rigs; not reachable from the UI. Leave unset in production. |
| `RIVETMSP_SKIP_KEYFILE` | `1` makes `setup_cli.php` skip creating the key file. |
| `RIVETMSP_ALLOW_UNTRUSTED_TOOLING`, `RIVETMSP_ALLOW_UNTRUSTED_GIT` | `1` lets root scripts run from or against a tree the web user can write. Only after you reviewed the tree. |
| `ITFLOW_DB_PASSWORD`, `ITFLOW_ADMIN_PASSWORD` | Passwords for `setup_cli.php`, so they stay off its command line. |
| `RMM_GATE_STATE_DIR` | Matches a custom `RMM_STATE_DIR` for the early API gate. |
| `APISERVICE_KT` | For `check_openapi_drift.sh` only. |

**Order for Redis.** For each Redis setting: environment, then the env file, then Administration, Maintenance, Redis, then the default. A value from the environment or file is shown read-only on the page and always wins. Format of the env file: one `KEY=VALUE` per line, `#` comments, optional quotes; only `RIVETMSP_REDIS_*` keys are read. Mode `0640`, owner `root:www-data`. The installer in this release does **not** write this file (the code comment and `docs/REDIS.md` say it does): create it yourself if you want one. See [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md) and [Reference: Redis](../reference/10-operations-and-maintenance.md#redis).

### Docker variables (`.env`)

Read by `docker-compose.yml` only: `APP_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `DOCKER_UID`, `DOCKER_GID`, `APP_BASE_URL`, `RESTORE_FROM`, `RESTORE_PASSPHRASE_FILE`. See [Install with Docker Compose](01-install-docker.md).

### Test-only variables

`RIVETMSP_TEST_*` (any name with this prefix; the ones the application reads are `QBO_TOKEN_URL`, `QBO_API_BASE`, `XERO_TOKEN_URL`, `XERO_API_BASE`, `XERO_CONNECTIONS_URL`, `PAX8_TOKEN_URL`, `PAX8_API_BASE`, `GRAPH_API_BASE`, `GRAPH_AUTHORITY`) point integrations at a mock server. `RIVETMSP_TRUST_*`, `RIVETMSP_ETC_DIR` and `RIVETMSP_PANEL_TEST_UPLOADS_DIR` exist for the test suite, and the root scripts ignore them from the environment. Other test-only names exist (`RIVETMSP_TEST_DB_*`, `RIVETMSP_TEST_AS_ROOT`, `RIVETMSP_TEST_CONFIG_STUB`, `RIVETMSP_TEST_SQL_MODE`, `RIVETMSP_TEST_XERO_CONNECTIONS_URL`). `RIVETMSP_TEST_PRIV_SKIP` and `RIVETMSP_TRUST_TEST_NONROOT` weaken the check that the web user is not root-equivalent in `deploy/lib/common.sh`. Never set any of these on a server.

## Files under `/etc/rivetmsp`

| File | Owner and mode | Purpose |
|---|---|---|
| (the folder) | `root`, `0755` | The product creates it as root, mode 0755. A tighter `root:www-data` `0750` also works if the web group can enter it, but nothing in the product sets it up. The web user must be able to enter it. A `root:root` `0750` folder hides the files from the web server. |
| `keys.json` | `root:www-data` `0640` | The key file. See [Key rotation and escrow](07-key-rotation-and-escrow.md). |
| `redis.env` | `root:www-data` `0640` | Redis settings (optional). Mode and owner are a recommendation because the file can hold the Redis password: the code only needs it to be readable. |
| `web-user.conf` | `root:root` `0644` | `WEB_USER=<name>`. The root scripts take the web user only from here (or `web-update.conf`), never from the app folder, and refuse an account that is root-equivalent. |
| `web-update.conf` | `root:root` `0644` | Written by `install-web-update.sh`: `APP_DIR`, `WEB_USER`, `PASSPHRASE_FILE` or `NO_BACKUP_CONFIRMED`, optional `RELEASE_REMOTE` (default `fork`). The helper refuses it if it is not root-owned or is writable by others. |

Related files elsewhere: `/etc/itflow/backup-passphrase` and `/etc/itflow/offsite.conf` (mode 600, root), `<app-dir>/config/audit_chain_head.json` (audit anchor), `/usr/local/lib/rivetmsp-deploy` (root-owned tooling copy).

## RivetCore switches

### In one minute

RivetCore is the shared library under RivetMSP. Four switches exist for the whole install: webhooks, workflows, event rules (called automation) and the readiness health address. Only three of them change behaviour: workflows, automation and health. The webhooks switch is stored but nothing reads it. Each switch is a stored setting in the database, not a value in `config.php`. All four are set to on after a fresh install and after the database update to 2.6.66, so most installs never touch them. This release has no screen in Administration for these four. Changing one means editing the `settings` table directly.

### Details

| Switch (setting column) | What it controls | When it is off | Where it is covered |
|---|---|---|---|
| `core.workflow.enabled` (`config_core_workflow_enabled`) | Client workflows (Onboarding & Offboarding) and the workflow template pages | The pages show "Workflows is turned off" and name the switch. The sidebar entry is hidden. Nothing is deleted | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| `core.automation.enabled` (`config_core_automation_enabled`) | Event rules: when an event is emitted, matching rules queue their actions when the job queue is on (`config_core_jobs_enabled` = 1), otherwise they run immediately during the request | Event rules do nothing and show no error | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| `core.health.enabled` (`config_core_health_enabled`) | `/health/ready.php` | The address answers `404` with `{"status":"disabled"}`. `/health/live.php` is not affected | [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md#part-3-health-addresses) |
| `core.webhooks.enabled` (`config_core_webhooks_enabled`) | Nothing. It is stored, but no code reads it | Setting it to `0` changes nothing. Whether a webhook goes out is decided by each webhook's own Enabled setting. Delivery goes through the job queue when `config_core_jobs_enabled` = 1, and through the older `webhook_queue` table when it is 0 | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |

How the switches are set:

- A fresh install loads `db.sql`, where all four columns default to `1`.
- On an existing install the update from 2.6.65 to 2.6.66 sets all four to `1`, whatever they were before. The columns had been added earlier as off by default.
- A switch counts as on only when the stored value is exactly `1`. If RivetCore is not installed, the database cannot be reached or the column is missing, it counts as off.
- The value is read from the `settings` row for company 1 and kept for the rest of the request.

To turn one off (for example when support asks you to), take a database backup first, then run:

```sql
UPDATE settings SET config_core_workflow_enabled = 0 WHERE company_id = 1;
```

Use `1` to turn it on again, which is also the undo. To check it worked, open the page or address named in the table.

Other RivetCore switches differ. Audit recording (`config_core_audit_enabled`) is edited on Administration, Compliance. `config_core_rmm_enabled` and `config_core_panel_enabled` default to `0` and are managed from the Endpoint agent settings. Only Redis, jobs and Problems & Changes are database-only switches with default `1`. Problems & Changes (`config_core_itsm_enabled`) is described in [Problems and changes](../10-problems-and-changes.md).

## Check it worked, undo, what can go wrong

- **Check.** `php -l <app-dir>/config.php`, confirm it contains `$config_enable_setup = 0;` and is readable by the web user (mode 640, group www-data), then load the sign-in page. For keys: `keys_cli.php status`. For Redis: Administration, Maintenance, Redis shows which fields are "Set by the server". For client addresses: the audit log address.
- **Undo.** Remove the line you added; the default in the table applies again. Keep a copy of `config.php` before editing.
- **Problems.** A white page after an edit is a PHP syntax error. "KEY FILE NOT REACHABLE" means `/etc/rivetmsp` permissions (above). Environment values that do nothing were set where PHP-FPM cannot see them.

## Related guides

- [Install on a server (bare metal)](02-install-baremetal.md)
- [Hardening and web routes](03-hardening-and-web-routes.md)
- [Key rotation and escrow](07-key-rotation-and-escrow.md)
- [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md)
- [CLI reference](06-cli-reference.md)
- [Remote MCP](../concepts/08-remote-mcp.md)
- [Reference: Operations and maintenance](../reference/10-operations-and-maintenance.md)
