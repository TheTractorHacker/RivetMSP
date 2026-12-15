# Install with Docker Compose

## What this is for

This page is for the person who wants a running RivetMSP quickly, on a laptop, a test server or a small self-hosted box. Docker Compose starts the web server, PHP, Redis and a MariaDB database for you. It is **not hardened** and does **not** provide HTTPS. For a long-running production server read [Install on a server (bare metal)](02-install-baremetal.md) first.

## Before you start

- A host with Docker and the Docker Compose plugin, and `git`.
- A checkout of the RivetMSP repository. The containers use that folder as the application folder, so it must stay where it is.
- For anything beyond `localhost`: a reverse proxy that serves HTTPS and forwards plain HTTP to the container (Traefik, Caddy, nginx and similar). The container's own web server speaks HTTP only.
- Your host user's numbers: run `id -u` and `id -g`.

## What Compose starts

| Part | What it is |
|---|---|
| `app` container | nginx, PHP-FPM 8.5, a Redis server on `127.0.0.1:6380` inside the container (it saves nothing to disk) and three small loops that stand in for cron. Published on host port `APP_PORT` (default 8080). |
| `db` container | MariaDB 11, data in the named volume `itflow_db_data`. |
| The checkout | Bind-mounted at `/var/www/html` in the `app` container. `config.php`, `uploads/`, `backups/` and `vendor/` therefore live on the host and survive `docker compose down` and image rebuilds. |

The loops run `cron/cron.php` every 300 seconds and `cron/mail_queue.php` and `cron/ticket_email_parser.php` every 60 seconds. There is no loop for the restore drill, the agent build check or the integration worker. The cron job does nothing until **Enable Cron Job** is turned on (see [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md)).

## What the container does at start

### In one minute

When the `app` container starts, a start script runs first, as root, and gets the container ready. It matches the web user to your host user so the app can write files in your checkout, waits for the database, creates the upload folders and fetches PHP libraries if they are missing. Then it hands over to a supervisor that runs the web server, PHP, Redis and the cron loops. The script does **not** create `config.php` (the setup wizard does, unless you use the restore option) and does **not** change the database layout (you do that on the Update page). Use this section to understand a start-up problem or a log line.

### How it works

![Flow chart of the app container start script: match the web user, wait for the database, create upload folders, install libraries if missing, optional first-boot restore, then hand over to the supervisor](../concepts/diagrams/docker-container-start.png)

### The same flow as text

1. **Docker:** Starts the app container; the start script runs as root → go to step 2.
2. **RivetMSP:** Change the web user's numbers to DOCKER_UID and DOCKER_GID → go to step 3.
3. **RivetMSP:** Database port answers within about 60 seconds? → yes: go to step 4.
4. **RivetMSP:** Create the uploads sub-folders (each with an empty index.php if missing) and backups/; give uploads/ and backups/ to the web user → go to step 5.
5. **RivetMSP:** vendor folder missing? → yes: go to step 6; no: go to step 7.
6. **RivetMSP:** Run composer install without dev packages → go to step 7.
7. **RivetMSP:** No config.php, and both RESTORE_FROM and RESTORE_PASSPHRASE_FILE set? → yes: go to step 8; no: go to step 10.
8. **RivetMSP:** Write a placeholder config.php with random admin password, passed in the environment not the command line (security check) → go to step 9.
9. **RivetMSP:** Run restore script with the passphrase file → go to step 10.
10. **RivetMSP:** Hand over to the process supervisor → go to step 11.
11. **RivetMSP:** Redis, PHP-FPM, nginx and three cron loops run; the setup wizard shows if no config.php

*Note: If not, a warning is logged and start continues*
*Note: If setup_cli.php does not finish cleanly, an incomplete config.php is removed and start continues*
*Note: If restore.sh fails, config.php stays with setup still enabled, so /setup can retry; start continues*

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 10 | docker/Dockerfile (ENTRYPOINT and CMD), docker/entrypoint.sh (final `exec "$@"`) |
| 2 | docker/entrypoint.sh, function remap_www_data |
| 3 | docker/entrypoint.sh, function wait_for_db (30 tries, 2 seconds apart, about 60 seconds) |
| 4 | docker/entrypoint.sh, function ensure_upload_dirs |
| 5, 6 | docker/entrypoint.sh, function install_composer_deps |
| 7, 8, 9 | docker/entrypoint.sh, function restore_from_backup |
| 11 | docker/supervisord.conf |

</details>

### Details

**What the start script changes**

| Part | What it does |
|---|---|
| User numbers | Sets the container's `www-data` user and group to `DOCKER_UID` and `DOCKER_GID` (both default to 33, the image's own numbers, when unset; `.env.example` sets 1000). With the default it logs a hint to set them. |
| Database wait | Tries the host `DB_HOST` (default `db`) on port `DB_PORT` (default 3306) every 2 seconds, for about 60 seconds in total. After that it logs a warning and starts anyway, so pages show a connection error until the database is up. |
| Folders | Creates `uploads/` sub-folders `contracts`, `clients`, `custom`, `documents`, `document_templates`, `expenses`, `recurring_tickets`, `settings`, `users`, `tmp`, `tickets` and `ticket_templates`, each with an empty `index.php` if missing, and `backups/`. It then gives `uploads/` and `backups/` to `www-data`. |
| Libraries | Runs `composer install --no-dev --optimize-autoloader` only if `composer.json` exists and `vendor/` does not. |
| Config file | Writes `config.php` only in the first-boot restore case (both `RESTORE_FROM` and `RESTORE_PASSPHRASE_FILE` set, no `config.php` yet). The database and admin passwords go to the setup script through the environment, not on a command line. If `setup_cli.php` does not finish cleanly, the start script removes an incomplete `config.php`. If `deploy/restore.sh` then fails, `config.php` stays with setup still enabled, so `/setup` can retry. Either way, start continues. If `RESTORE_FROM` is set without `RESTORE_PASSPHRASE_FILE`, it logs a warning, writes nothing and the setup wizard is used. The restore itself is described under "Restore at first boot" below. |
| Database changes | None. The start script never runs migrations. Apply them from Administration, Maintenance, Update (see [Upgrade and rollback](04-upgrade-and-rollback.md)). |

**What the supervisor runs.** Six programs, all restarted if they stop and all logging to the container log: Redis (port 6380, bound to `127.0.0.1`, saves nothing to disk), PHP-FPM, nginx, and three loops that run as `www-data`: `cron/cron.php` every 300 seconds, `cron/mail_queue.php` and `cron/ticket_email_parser.php` every 60 seconds. Each job stays idle until its feature is enabled in the app settings (see [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md) and the [Operations and maintenance reference](../reference/10-operations-and-maintenance.md)).

**What the container's nginx does.** The web server listens on port 80 with plain HTTP and no TLS; PHP-FPM listens on `127.0.0.1:9000` inside the container. Behind that:

- It accepts uploads up to 500 MB. PHP is set to the same limit (`upload_max_filesize` and `post_max_size`), and PHP requests may run for 300 seconds.
- It sends the headers `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` and `Permissions-Policy` (camera, microphone and location off).
- It answers 404 for dotfiles (except `.well-known`), `.git`, `config.php` and the folders `config`, `deploy`, `docker`, `docs`, `scripts` and `backups`. It denies `tests`, `vendor`, `src`, `includes`, `odoo_addons` and `mcp_server`, files ending in `.md`, `.lock`, `.sql`, `.yml`, `.yaml`, `.sh`, `.bak` or `.dist` (the one exception is `/api/v1/openapi.yaml`), and PHP files in `cron/` and `scripts/`.
- Files in `uploads/` are always sent as downloads with a Content-Security-Policy of `default-src 'none'; sandbox`, and no script files (`.php`, `.phtml`, `.phar` and similar) are served from there.
- PHP files under `plugins/` are never served. Static files in `plugins/`, `fonts/` and `css/` are cached for a year, `js/` for an hour.
- The routes `/api/v1/` and `/api/v2/` go to their `index.php`. The sign-in page, the setup page and the live ticket stream (`sse_ticket_stream.php`) have their own PHP rules, and the live stream and `/api/v1/index.php` are not buffered.

This is the same rule set as the bare-metal install, kept in step by hand in two files. Page-by-page detail is in [Hardening and web routes](03-hardening-and-web-routes.md).

**PHP settings in the image.** Errors are logged, not shown (`display_errors` off, `expose_php` off), and file changes are noticed by PHP within 2 seconds, which is why an update needs no reload.

**What can go wrong.**

| Symptom | Cause and fix |
|---|---|
| Log line "www-data left at the image default" | `DOCKER_UID` and `DOCKER_GID` are not set. Set them in `.env` if the checkout belongs to your user. |
| Log line "database still not reachable after 60s" | The `db` container is slow or its credentials differ from `.env`. The app starts anyway; restart `app` once the database is up. |
| Slow first start | `vendor/` was missing and `composer install` ran. It runs once per checkout. |
| No `config.php` after a restore attempt | The setup script did not complete. Check `docker compose logs app`, then use the setup wizard. |
| New columns missing after `git pull` | The start script does not migrate the database. Press **Update Database** on the Update page. |

**Who can change it.** Anyone who can edit files in the checkout and rebuild the image. The files are `docker/entrypoint.sh`, `docker/nginx.conf`, `docker/supervisord.conf` and `docker/php-overrides.ini`. They are copied into the image at build time, so run `docker compose up -d --build` after a change. There are no settings screens for them; the only inputs are the variables in `.env` (see [Config file and environment variables](08-config-and-env-reference.md)).

## Steps

1. Create your settings file and edit it:
   ```
   cp .env.example .env
   ```
   Set `DB_PASSWORD` and `DB_ROOT_PASSWORD` to long random values (Compose refuses to start without them). Set `DOCKER_UID` and `DOCKER_GID` to the numbers from `id -u` and `id -g`, so the web user inside the container can write `config.php` and `uploads/` in your checkout. Leave `APP_PORT` at 8080 or change it. `.env.example` sets both to 1000; the compose file and start script default to 33 when unset. The `db` container is not published on a host port. Replace every placeholder password from `.env.example`. Keep `.env` private; the web server refuses to serve dotfiles.
2. Build and start:
   ```
   docker compose up -d --build
   ```
   On start the entry script changes the container's `www-data` user to `DOCKER_UID`/`DOCKER_GID`, waits about 60 seconds for the database, creates the `uploads/*` folders and `backups/` and, if `vendor/` is missing, runs `composer install` (the repository commits `vendor/`, so this rarely runs).
3. Open `http://localhost:8080/`. It sends you to the browser setup wizard. When it asks for the database host, enter `db`, and use the database name, user and password from `.env`. The wizard steps are in [First-time setup](../00-first-time-setup.md).
4. Sign in. A default install refuses sign-in over plain HTTP (see "What can go wrong"). For a quick local test set `$config_https_only = FALSE;` in `config.php`. The app port is published on all host interfaces over plain HTTP, so on anything but a private machine bind it to localhost (change the `ports` line in `docker-compose.yml` to `"127.0.0.1:${APP_PORT:-8080}:80"`, not verified) or block it with a firewall. With the default `$config_https_only = TRUE`, the sign-in gate trusts `X-Forwarded-Proto` from any client (see "Behind a reverse proxy"). For anything else put the HTTPS proxy in front.
5. Turn on **Enable Cron Job** and create your first backup (see [Backup and disaster recovery](05-backup-and-disaster-recovery.md)).

## Check that it worked

- `docker compose ps` shows `app` and `db` running.
- `docker compose logs app` shows `entrypoint: database is reachable.` and the start script finished and handed over. To confirm the six programs run, use `docker compose exec app supervisorctl status` (not verified here). The loops log only what their job prints, and each job stays idle until enabled, so do not expect lines from them.
- You can sign in, and Administration, Maintenance, Update shows the version and the database version.
- `curl -s http://localhost:8080/health/live.php` answers `{"status":"ok"}`.

## Update

The checkout is the application, so an update is a code update plus a database update.

1. Take a backup first (see below).
2. In the checkout: `git pull`, then `docker compose up -d --build`.
3. Apply database steps: open Administration, Maintenance, Update and press **Update Database**, or run `docker compose exec -u www-data app php scripts/update_cli.php --update_db`. The second form is not verified in this guide's tests. `update_cli.php` only runs as the owner of the file, and `DOCKER_UID` makes that the container's `www-data`.

PHP-FPM re-reads changed files by itself (`opcache.validate_timestamps` is on), so no reload is needed. Details of what an update does are on [Upgrade and rollback](04-upgrade-and-rollback.md).

## Back up

- **In-app backup.** Administration, Maintenance, Backups. Set the **Backup encryption passphrase**, then use **Save to Server** or the schedule (needs cron). The zip lands in `backups/` in your checkout. Copy it off the host.
- **Database dump from the `db` container.** Not verified here: `docker compose exec db sh -c 'exec mariadb-dump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' > rivetmsp.sql`. The container's own variables are set by `docker-compose.yml`.
- **Back up what is outside the volumes.** `config.php` (it holds the settings key) is in your checkout. A key file at `/etc/rivetmsp/keys.json` would live inside the container and is lost when the container is rebuilt unless you mount a volume there first. See [Key rotation and escrow](07-key-rotation-and-escrow.md).

The encrypted `deploy/backup.sh` archives and the timers described on the backup page are made for a bare-metal host. They refuse to run from a folder the web user can write (see [Backup and disaster recovery](05-backup-and-disaster-recovery.md)), and the checkout bind-mounted into the container is one. Whether they can be made to run inside the container is not verified.

## Restore at first boot (`RESTORE_FROM`)

`.env.example` and the README describe putting a `deploy/backup.sh` archive and its passphrase file under `./restore/` (mounted read-only at `/var/www/restore`, so the paths in `RESTORE_FROM` and `RESTORE_PASSPHRASE_FILE` must start with `/var/www/restore/`) and setting `RESTORE_FROM` and `RESTORE_PASSPHRASE_FILE`. On first boot (only when no `config.php` exists) the entry script writes a placeholder `config.php` and calls `deploy/restore.sh`. Reading the code, `restore.sh` first checks that its own folder is owned by root and closed to others, and needs `/etc/rivetmsp/web-user.conf` to name the web user. Neither is true in the image. **This path has not been run and is likely to be refused.** The reliable way to restore a zip into Docker is the setup wizard's **Restore Backup** step ([First-time setup](../00-first-time-setup.md#restore-a-backup-instead)).

## Behind a reverse proxy

The container sees the proxy's address, not the visitor's. Sign-in lockouts and API rate limits then count the proxy as one visitor. Fix it in `config.php` (a persistent file on the host): see [Hardening and web routes](03-hardening-and-web-routes.md#client-address-behind-a-proxy). The proxy must also send `X-Forwarded-Proto: https`; the sign-in page accepts that header as proof of HTTPS. It is not restricted to a trusted proxy: any client that sends `X-Forwarded-Proto: https` over plain HTTP passes the gate. The app port is published directly in Docker, so it must not be reachable except through the proxy.

## Undo

- Stop: `docker compose down` (keeps data). Remove the database too: `docker compose down -v`, which **deletes** the `itflow_db_data` volume.
- Your files stay in the checkout. Delete `config.php` only if you want the setup wizard again, and drop the database first or the wizard will import over it.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| Sign-in page says "Login is restricted as RivetMSP defaults to HTTPS-only" | `config.php` has `$config_https_only = TRUE;`. Use HTTPS (proxy with `X-Forwarded-Proto: https`) or, on a private test box only, set it to `FALSE`. |
| The wizard cannot write `config.php` | `DOCKER_UID`/`DOCKER_GID` do not match the owner of the checkout. Fix `.env`, then `docker compose up -d`. |
| `app` starts but pages show a database error | The database was not ready or the credentials differ from `.env`. The entry script waits about 60 seconds and then starts anyway. |
| After `docker compose down -v` everything is gone | `-v` removes the database volume. Restore a backup. |
| Key file errors after rebuilding | `/etc/rivetmsp` was inside the container. Mount a volume there before creating a key file. |
| PHP version fatal error | The image uses PHP 8.5. The code needs PHP 8.5 or newer. |

## Related guides

- [Install on a server (bare metal)](02-install-baremetal.md)
- [Config file and environment variables](08-config-and-env-reference.md)
- [Hardening and web routes](03-hardening-and-web-routes.md)
- [First-time setup](../00-first-time-setup.md)
- [Reference: Backups](../reference/10-operations-and-maintenance.md#backups-scheduled-backups)
