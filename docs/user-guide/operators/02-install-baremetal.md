# Install on a server (bare metal)

## What this is for

This page is for the person who sets up a production RivetMSP on an Ubuntu or Debian server with `deploy/install.sh`. The script installs the packages, creates the database, sets up the web server and certificate, applies hardening, installs the scheduled jobs and runs the first-time setup. It can also stand up a new server from a backup.

Each company gets its own folder, database, database user and web server site. This is not a multi-tenant installer.

## Read this first: the PHP version

RivetMSP needs **PHP 8.5 or newer**. `composer.json` says `>=8.5`, the Docker image uses `php:8.5-fpm`, and the setup wizard's check fails below 8.5.0. `deploy/install.sh` has **not** been moved to 8.5 yet. Reading the script, it:

- installs `php8.4-*` packages (adding the `ondrej/php` package source if `php8.4-fpm` is not available),
- writes its PHP settings under `/etc/php/8.4/fpm/conf.d/`,
- points the web server at `/run/php/php8.4-fpm.sock` (the shared snippet `deploy/templates/itflow-locations.conf` names that socket in four places and is copied unchanged).

The Docker image's own comments say the same: the installer "still names php8.4 packages and must move to 8.5 too". `deploy/harden.sh` and `deploy/update.sh` are different: they find the PHP version and the PHP-FPM service name at run time, including a source-built `php<full version>-fpm` service.

What this means for you:

- On a stock server, running `install.sh` unchanged gives a PHP 8.4 stack. The code then stops every request with a fatal error from `vendor/composer/platform_check.php`.
- If you want bare metal, you need PHP 8.5 and its FPM service in place and the 8.4 names above changed to match. This guide does not give a tested recipe for that. After any install, check with `php -v` and the setup wizard's **Setup Checks** page, which reads the real version.
- If you cannot do that, use [Docker Compose](01-install-docker.md) behind your own HTTPS proxy. The README line that says "PHP 8.4" is out of date.

## Before you start

- Ubuntu or Debian (any apt-based system; the script refuses others), root access with `sudo`.
- A DNS name that points at the server and ports 80 and 443 reachable from the internet, if you want a Let's Encrypt certificate. Without them use `--skip-tls`.
- Outbound access to `github.com`: the code is cloned from there and `composer install` fetches the RivetCore library from there. When you run the script from inside an existing checkout the checkout is copied instead of cloned. The repository also contains `vendor/`, so a failed download is survivable if RivetCore is already on disk.
- PHP 8.5 (see above).
- A decision: **direct TLS** (this server gets its own certificate) or **proxy mode** (another reverse proxy terminates TLS and forwards to this server on port 8443).

## Steps

1. Get the code and read what the script will do: `sudo deploy/install.sh --help`.
2. Run it. Fresh server, direct TLS:
   ```
   sudo deploy/install.sh \
     --domain=msp.example.com \
     --email=admin@example.com \
     --company-name="Example Co" --country="United States" \
     --locale=en_US --timezone=America/New_York --currency=USD
   ```
   The administrator name, email and password are asked for on the terminal. Keep it that way: `--admin-password` ends up in your shell history.
3. Follow the output. Everything is also written to `/var/log/itflow-install.log`.
4. Open `https://msp.example.com/` and sign in with the administrator you created.
5. Do the manual follow-ups the script prints (below).

### What the script does, in order

| Stage | What happens |
|---|---|
| Packages | nginx, MariaDB, Redis, certbot, ufw, fail2ban, git, composer, rsync, openssl, unattended-upgrades (installed, not configured until `harden.sh`) and the PHP packages. Redis gets no password or TLS from the installer and is shared by all instances on the box. Anything already installed is left alone. |
| Redis | If nothing listens on `127.0.0.1:6380`, it sets Redis to port 6380 on localhost and restarts it. Redis is shared by every instance on the box. A failure here is a warning, not fatal. |
| Application code | Copies the current checkout into the app folder (default `/var/www/<domain>`), or clones branch `master` of the project repository. Runs `composer install --no-dev`. If `config.php` already exists it leaves the code alone. |
| Folders and permissions | Creates the `uploads/*` folders and `backups/`. Sets the whole folder to `www-data:www-data`, folders 750, files 640, and widens only `uploads/` and `backups/` to group-writable. Records the web user in `/etc/rivetmsp/web-user.conf`. |
| Update remote | Adds a git remote named `fork` as a copy of `origin`. The updater pulls from `fork`; without it updates would fail. Tells git to ignore file-mode changes. |
| Database | Creates a random 32-character password, a database and a same-named user bound to `localhost`, with these grants on that database only: SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES. No global rights. The password goes into `config.php` and is not printed. If the database already exists it is left alone. |
| Certificate and site | A self-signed certificate first (nginx needs one to start), the shared rate-limit zone (`/etc/nginx/conf.d/itflow-rate-limit.conf`, 5 requests a minute for `login.php` and `setup.php`), the shared locations snippet, then the site file. certbot then requests a real certificate, unless you chose proxy mode or `--skip-tls`. If certbot fails the self-signed certificate stays and the site shows a browser warning. |
| Hardening | The PHP and MariaDB settings from `deploy/templates`, MariaDB: restart with automatic rollback if it fails. PHP-FPM: `php-fpm8.4 -t` before the restart; if the test fails the installer stops and leaves the new file in place for you to fix. (`harden.sh` does restore the previous file.) Details: [Hardening and web routes](03-hardening-and-web-routes.md). |
| Firewall and fail2ban | Allows SSH (port detected), 80 and 443 (and 8443 in proxy mode) before enabling `ufw`. Installs the `sshd` and `itflow-auth` fail2ban jails. |
| Cron | Writes `/etc/cron.d/itflow-<domain without dots>` (for example `itflow-mspexamplecom`) and the log files. The lines are listed on [Monitoring, Redis and cron](10-monitoring-redis-and-cron.md). `cron.php` and `mail_queue.php` do nothing until **Enable Cron Job** is on. The mail parser waits for its own Email-to-ticket setting, the restore drill for its own switch, and the agent build check only acts while a build runs. |
| Backup timers | Only with `--install-backup-timers`: see [Backup and disaster recovery](05-backup-and-disaster-recovery.md). |
| Application setup | Runs `scripts/setup_cli.php` as `www-data`, which writes `config.php`, imports `db.sql` and creates the first administrator. Then, as root, it tries to create the key file `/etc/rivetmsp/keys.json` (`keys_cli.php generate`); if that fails it warns and the install keeps using the `config.php` key. |
| Database update | Runs `scripts/update_cli.php --update_db` until it reports the latest version (one run applies every pending step; the loop is a safeguard). |
| Agent build host | Only with `--with-build-host`, or if you answer yes when asked on a terminal. See [Agent build and rings](11-agent-build-and-rings.md). |

### Options

| Option | Meaning |
|---|---|
| `--domain=<fqdn>` | Required. Letters, digits, dots and hyphens only. |
| `--app-dir=<path>` | Folder for this instance. Default `/var/www/<domain>`. Must be an absolute path. |
| `--db-name=<name>` | Database and user name, `[a-z0-9_]` only. Default: the domain with dots and hyphens turned into underscores. |
| `--proxy-mode` | Another proxy terminates TLS. No certbot, a self-signed backend certificate on port 8443, redirects stay relative. |
| `--trusted-proxy=<addr/CIDR>` | With `--proxy-mode`: the proxy's address (repeat, or separate with commas). nginx then takes the visitor's address from `X-Forwarded-For`. Without it the script warns that every visitor looks like the proxy and one person's failed sign-ins can lock everyone out. |
| `--default-vhost` | Make this site the answer for requests sent to the server's IP address. Only one site per port. |
| `--skip-tls` | No certbot, self-signed certificate served directly. |
| `--email=<address>` | Let's Encrypt contact. Required unless `--proxy-mode` or `--skip-tls`; with `--restore-from` it is only waived together with `--non-interactive` (an interactive run still asks). |
| `--install-backup-timers` | Install the encrypted-backup and restore-drill timers. |
| `--with-build-host`, `--no-build-host` | Install or skip the agent builder. |
| `--skip-firewall`, `--skip-fail2ban` | Leave `ufw` or fail2ban alone. |
| `--non-interactive` | Fail instead of asking. Then `--admin-name`, `--admin-email`, `--admin-password`, `--locale`, `--timezone`, `--currency`, `--company-name` and `--country` are required, plus `--email` unless proxy mode or `--skip-tls` (a restore run is exempt too). |
| `--admin-name`, `--admin-email`, `--admin-password` | First administrator (password: 12 or more characters, see the staff password policy). |
| `--locale`, `--timezone`, `--currency`, `--company-name`, `--country`, `--address`, `--city`, `--state`, `--zip`, `--phone`, `--company-email`, `--website` | Company details. Ignored with `--restore-from`. |
| `--restore-from=<archive>`, `--restore-passphrase-file=<file>`, `--restore-key-file=<file>` | Build the new server from a `backup.sh` archive. The first two go together. See below. |

### More than one company on a server

Run the script again with a different `--domain` and `--db-name`. Packages, Redis, `ufw`, fail2ban and the rate-limit zone are shared and not duplicated. Pass `--default-vhost` on one site only (normally production), so requests sent to the server's IP address do not land in the wrong instance.

### Proxy mode

```
sudo deploy/install.sh --domain=msp.example.com --proxy-mode --trusted-proxy=192.0.2.10 ...
```

Point the front proxy at `https://<this server>:8443` (a self-signed certificate; the front proxy must accept it). The `config.php` settings for client addresses are on [Hardening and web routes](03-hardening-and-web-routes.md#client-address-behind-a-proxy).

### Building a new server from a backup

```
sudo deploy/install.sh --domain=msp.example.com --email=admin@example.com \
  --restore-from=/root/backup-<db>-<timestamp>.tar.gz.enc \
  --restore-passphrase-file=/root/passphrase \
  --restore-key-file=/root/keys.json
```

The script provisions everything as usual, writes a placeholder instance, then runs `restore.sh` over it and applies pending database steps. Company and administrator options are ignored. `--restore-key-file` is the offline copy of the key file and is needed if the old server had one. The full recovery order, including what to do before the new server talks to the outside, is on [Backup and disaster recovery](05-backup-and-disaster-recovery.md#the-recovery-order).

### Manual follow-ups

1. Turn on **Enable Cron Job** (Administration, Settings, Notifications).
2. Set up backups and **copy the backup passphrase off the server**.
3. Run `sudo deploy/harden.sh` once (it adds the database cleanup and automatic security updates that `install.sh` does not do).
4. Turn on two-factor sign-in for the administrator.
5. Rotate the database password if it was ever shown on a screen or typed on a command line.

### Apache

nginx is the supported web server. If you must use Apache, the `.htaccess` files need `AllowOverride` and a few modules: see [Hardening and web routes](03-hardening-and-web-routes.md#apache).

## Files and folders the install creates

| Path | What |
|---|---|
| `/var/www/<domain>` | The application folder, owned by `www-data`. |
| `config.php` in it | Database login, base URL, settings key. Mode 640. Not in any backup: keep an offline copy. |
| `/etc/rivetmsp/` | `web-user.conf` (root-owned, names the web user), `keys.json` (key file, root:www-data 0640), optional `redis.env`, `web-update.conf` if the update helper is installed. |
| `/etc/itflow/` | Backup passphrase and optional off-site settings (mode 700 folder). The name is older than the RivetMSP name. |
| `/etc/cron.d/itflow-<domain without dots>` | The scheduled jobs. |
| `/etc/nginx/sites-available/<domain>.conf`, `/etc/nginx/snippets/itflow-locations.conf` | The site and the shared rules. |
| `/var/log/itflow-*.log` | install, cron, mail queue, mail parser, restore drill, agent build, backup, restore, update. |

## Check that it worked

- `sudo nginx -t` and `systemctl is-active nginx mariadb` answer OK, and `php -v` shows 8.5 or newer.
- `curl -s https://msp.example.com/health/live.php` answers `{"status":"ok"}`.
- You can sign in. Administration, Maintenance, Update shows the version and **Checks**.
- The database update step is non-fatal in the installer: if `update_cli.php --update_db` fails, the install continues with only a warning. Confirm on Administration, Maintenance, Update that the database is not behind.
- `grep config_enable_setup <app-dir>/config.php` shows `$config_enable_setup = 0;`. The script's exit code alone does not prove setup finished.

## Undo

The script has no uninstall. To remove one instance: delete `/etc/nginx/sites-enabled/<domain>.conf` and the site file, reload nginx; delete `/etc/cron.d/itflow-<domain without dots>` (for example `itflow-mspexamplecom`); drop the database and user in MariaDB; delete the app folder. Shared parts (packages, firewall rules, fail2ban, the rate-limit zone) stay for other instances. If setup failed part way, check whether `config.php` still exists (the setup script removes a half-written one itself); if it does and lacks `$config_enable_setup = 0;`, delete it and run the script again: it will not redo anything that is already in place.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| Every page is a fatal PHP error after install | PHP 8.4 was installed (see the top of this page). |
| "scripts/setup_cli.php wrote config.php but never reached its final step" | Setup died partway. Read the output above the message, check whether `config.php` still exists (the setup script removes a half-written one itself); if it does, remove it and run again. |
| certbot failed | DNS does not point here yet, or ports 80/443 are closed. The self-signed certificate is in place. Run the `certbot` command the script printed once fixed. |
| Sign-in locks everyone out after a few failures (proxy mode) | The proxy's address was not given with `--trusted-proxy`. |
| Updates do nothing | The `fork` remote is missing. The script adds it; check `git remote -v` in the app folder. |
| nginx will not start, mentions `itflow_login` | The rate-limit file `/etc/nginx/conf.d/itflow-rate-limit.conf` is missing. Run `sudo deploy/harden.sh`. |

## Related guides

- [Install with Docker Compose](01-install-docker.md)
- [Hardening and web routes](03-hardening-and-web-routes.md)
- [Upgrade and rollback](04-upgrade-and-rollback.md)
- [Backup and disaster recovery](05-backup-and-disaster-recovery.md)
- [CLI reference](06-cli-reference.md)
- [Config file and environment variables](08-config-and-env-reference.md)
- [First-time setup](../00-first-time-setup.md)
