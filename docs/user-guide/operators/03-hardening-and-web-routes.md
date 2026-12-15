# Hardening and web routes

## What this is for

This page is for the person who runs the server. It explains what `deploy/harden.sh` changes, which web addresses the web server refuses to serve and why, how to tell RivetMSP which proxies to trust for the visitor's address, and what Apache needs. It protects against exposed source and backup files, scripts running from the upload folder, forged visitor addresses and brute-force sign-in.

## Before you start

- Root access with `sudo`. The scripts refuse to run otherwise.
- The server was built by `install.sh`, or is an existing nginx, PHP-FPM and MariaDB server on Ubuntu or Debian. `harden.sh` hardens what is there; it refuses to run unless nginx, the PHP-FPM service and MariaDB are already installed (it does install `fail2ban`, `ufw` and `unattended-upgrades` itself if they are missing).
- Know your PHP version. `harden.sh` reads it from the `php` command. The shared nginx snippet it deploys still names the PHP 8.4 socket (see [Install on a server](02-install-baremetal.md#read-this-first-the-php-version)); check the socket path after running it.

## What `install.sh` already does, and what `harden.sh` adds

`install.sh` applies its own copy of the PHP, MariaDB, fail2ban and firewall steps from the same template files. It does **not** call `harden.sh`, although comments in `harden.sh` itself and in two template files say it does. Run `harden.sh` once after the install for the two extra steps (database cleanup and automatic security updates). It compares each file with what is on disk and skips what is already in place, so it is safe to repeat.

## Steps

1. Preview. Nothing is changed:
   ```
   sudo deploy/harden.sh --dry-run
   ```
2. Apply box-wide hardening:
   ```
   sudo deploy/harden.sh
   ```
   To also render one site's nginx file hardened:
   ```
   sudo deploy/harden.sh --domain msp.example.com --app-root /var/www/msp.example.com \
     --ssl-cert /etc/ssl/certs/msp.example.com.crt --ssl-cert-key /etc/ssl/private/msp.example.com.key
   ```
   Add `--proxy-mode` and `--trusted-proxy <addr/CIDR>` (a space, not `=`) for a site behind a front proxy; this only takes effect together with `--domain`, because the real-IP lines go into the vhost the script renders. Without `--trusted-proxy` the script only warns that every visitor will look like the proxy. Also available: `--default-vhost`, and `--allow-port <port[/proto]>` for extra firewall rules.
3. Skip parts you manage yourself: `--skip-php`, `--skip-mariadb`, `--skip-mysql-secure`, `--skip-fail2ban`, `--skip-ufw`, `--skip-unattended-upgrades`, `--skip-nginx`.

### What it applies

| Part | What changes |
|---|---|
| PHP-FPM | `99-itflow-hardening.ini` in the PHP-FPM `conf.d` folder: hides the PHP version, disables `phpinfo`, `show_source`, `highlight_file`, `posix_kill`, `posix_mkfifo`, `putenv`, `create_function`, `system` and `passthru`; secure, HttpOnly, SameSite=Lax session cookies and strict session mode; `upload_max_filesize` and `post_max_size` 100M; `max_execution_time` 120; OPcache keeps checking file times (`validate_timestamps=1`, `revalidate_freq=2`) so an update is picked up. `exec`, `shell_exec`, `popen` and `proc_open` stay allowed on purpose: the updater, backups, PDF import and the restore drill need them. |
| MariaDB | `99-itflow-hardening.cnf`: listen on `127.0.0.1` only, `local-infile=0`, `max_connections=150`, slow query log and error log under `/var/log/mysql/`. Restarting drops open connections. |
| Database cleanup | Removes anonymous database users and the `test` database. Skipped with a warning if `mysql -u root` does not work through the socket. |
| fail2ban | Jails `sshd` and `itflow-auth` (ban 3600 seconds after 5 failures in 600 seconds). `itflow-auth` reads `/var/log/nginx/access.log` for `POST /login.php` answered 401, 403 or 429. The pattern also names `/post.php`, which does not exist at the web root, so portal sign-ins and `/admin/post.php` are not covered. |
| Firewall | `ufw` allows every SSH port found in `sshd_config`, 80 and 443 (8443 in proxy mode) before it is enabled. SSH is never disabled. |
| Updates | `unattended-upgrades` for the distribution's `-security` origin only, automatic reboot off. |
| nginx | The rate-limit zone `itflow_login` (5 requests a minute per address) and the shared rules file. With `--domain`, that site's file. |

PHP-FPM, MariaDB (`mariadbd --help --verbose`), fail2ban and nginx changes are each tested before the service is reloaded or restarted. On failure the PHP, MariaDB and fail2ban files are put back. For nginx only the per-domain file (given with `--domain`) is put back: the shared snippet and the rate-limit file stay as written, and the script still ends with "Hardening pass complete". Read the printed output and fix or revert them from the `.bak` file before you reload nginx yourself. A changed file is saved as `<name>.bak-<timestamp>` first.

## Which web addresses are refused

The shared rules file (`/etc/nginx/snippets/itflow-locations.conf`, one copy for every instance on the box) is the web server's side of this. Apache uses the repository's `.htaccess` files for the same rules (the file rules only: `harden.sh` adds the sign-in rate limit and fail2ban jail for nginx, and Apache has no equivalent here); the Docker image has its own copy in `docker/nginx.conf`. That copy has no sign-in rate limit, and Docker has no fail2ban jail: the 5 requests a minute limit and the fail2ban jail apply to bare-metal installs only, so a Docker install has neither brute-force layer in front of the application's own sign-in limits.

| Request | Answer | Why |
|---|---|---|
| `.git`, `.github`, `config.php` | 404 | Source history and database login. |
| Any dotfile (`.env` and the like), except `/.well-known/` | 404 | Settings files. The certificate challenge path stays open. |
| `deploy/`, `docker/`, `docs/`, `scripts/` | 404 | Tooling and documentation. |
| `config/`, `backups/` | 403 on nginx and Docker, 404 on Apache | The key and anchor files, and backup archives. |
| `tests/`, `vendor/`, `src/`, `includes/`, `mcp_server/`, `setup/setup_functions.php`, `odoo_addons/` | refused | Code that is included, never requested. |
| Files ending `.md`, `.lock`, `.sql`, `.yml`, `.yaml`, `.sh`, `.bak`, `.dist` at any depth except under `uploads/` (where files download as attachments and only script types are refused), and `composer.json` | refused | Dumps and metadata. `api/v1/openapi.yaml` is the one exception: the API documentation links to it. |
| `cron/*.php`, `scripts/*.php` | refused | Command-line only. |
| `api/v1/<resource>/<file>.php` | 403 | The old per-file endpoints would skip the API router's checks. |
| `uploads/*.php` and similar script types (`.phtml`, `.phar`, `.cgi`, `.pl`, `.sh`) | refused | Uploaded content must never run. |
| `plugins/*.php`, `plugins/TCPDF/tools/` | refused | Library code. |
| Anything under `uploads/` | served with `Content-Disposition: attachment`, `X-Content-Type-Options: nosniff` and the policy `default-src 'none'; sandbox` | A browser downloads an uploaded SVG or HTML page instead of running it. Images embedded in pages still show. The dotfile and extension rules do not apply here, so an uploaded `.sql`, `.md` or `.htaccess` file can be downloaded. |
| `/login.php` (the rule also names `/setup.php`, which does not exist in this version) | at most 5 requests a minute per address, burst 3, then an error; nginx only | Brute-force slowing in front of the application's own sign-in limits. `/setup/` has no such limit. Behind a proxy the limit counts the address nginx sees, so it needs the real-IP setup below. |

Two rules break if you edit the file by hand. The deny rules for scripts under `uploads/` and `plugins/` are nested inside their `location` blocks on purpose: removing them re-enables PHP there. Regular-expression rules are matched in order, so the `api/v1` deny and the login rate limit must stay above the generic `\.php$` rule.

The application also sends its own security headers (frame denial, `nosniff`, a referrer policy, a content security policy). Extra image sources (`$config_csp_img_src`) and a Cloudflare analytics switch (`$config_csp_cloudflare_insights`) go in `config.php`; other script sources cannot be added. See [Config file and environment variables](08-config-and-env-reference.md). Which page sends which policy is listed in [Security headers and the content security policy](../concepts/21-security-headers-and-csp.md).

### Attachments and antivirus

Incoming mail attachments pass the attachment policy. They are also scanned with `clamdscan` when you switch on **Use ClamAV** in Admin, Mailboxes, Intake settings (off by default) and `clamdscan` is installed (`/usr/bin/clamdscan`, `/usr/local/bin/clamdscan` or `/bin/clamdscan`). If the switch is off, or the scanner is missing or fails, the attachment is accepted; only a scanner result of "infected" blocks it. Files uploaded by staff are not scanned. Installing ClamAV is optional and not part of the installer.

## Client address behind a proxy

RivetMSP uses the visitor's address for sign-in lockouts, trusted-device tracking and API rate limits. Behind a proxy, PHP sees the proxy's address unless you configure one of three things. A proxy header is believed only when the connection comes from a proxy you named, because any visitor can send a header of their own.

| Setup | What to do |
|---|---|
| nginx on this server behind a front proxy | `install.sh` with `--proxy-mode --trusted-proxy=<addr/CIDR>`, or `harden.sh` with `--domain ... --proxy-mode --trusted-proxy <addr/CIDR>` (space, not `=`), writes `set_real_ip_from` lines, `real_ip_header X-Forwarded-For` and `real_ip_recursive on`. PHP then sees the visitor directly and no `config.php` setting is needed. |
| A proxy that adds `X-Forwarded-For` | In `config.php`: `define('CONST_GET_IP_METHOD', 'HTTP_X_FORWARDED_FOR');` and `define('CONST_TRUSTED_PROXIES', ['192.0.2.10']);` (an array, or a comma-separated string of addresses and `address/prefix` entries). The header is read from the right, skipping trusted hops. Without `CONST_TRUSTED_PROXIES` the header is ignored. |
| Cloudflare | `define('CONST_GET_IP_METHOD', 'HTTP_CF_CONNECTING_IP');`. Cloudflare's published address ranges are built in (copied 2026-11-16), so nothing else is needed when Cloudflare connects directly. `CONST_CLOUDFLARE_RANGES` replaces that list. |
| A proxy of your own between Cloudflare and PHP | As Cloudflare, and also list your proxy in `CONST_TRUSTED_PROXIES` (for example `'127.0.0.1'`). There is no automatic trust for local or private addresses. |

Rules that matter: list entries must be a plain address or `address/prefix` (malformed entries are ignored); your proxy must overwrite the header, never pass through a visitor's value; and PHP must not be reachable directly from outside the proxy. In Cloudflare mode (`HTTP_CF_CONNECTING_IP`), if the connection comes from an address in neither the Cloudflare ranges nor `CONST_TRUSTED_PROXIES`, Administration, Settings, Security shows a warning. In `HTTP_X_FORWARDED_FOR` mode there is no warning; an untrusted connection silently gets its own address. If the address cannot be validated at all, the request stops with "Potential Security Violation".

**Check it worked.** Sign in from a known address, then open the audit log: the recorded address should be yours, not the proxy's. **Undo:** remove the `define` lines; PHP goes back to the connection address.

**What can go wrong.** Symptom: "Your IP address has been blocked due to repeated failed login attempts" for everyone. Cause: all visitors share the proxy's address. Fix the settings above, then wait 10 minutes. The lockout limits are in [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) and [Reference: Security](../reference/04-users-roles-and-security.md#security).

## Apache

nginx is the supported web server. On Apache the repository's `.htaccess` files must be allowed to take effect.

```apache
<Directory /var/www/msp.example.com>
    AllowOverride All
    Require all granted
</Directory>
```

The exact minimum is `AllowOverride FileInfo Indexes Limit AuthConfig Options`. Details:

- Without `Options` in `AllowOverride`, the root `.htaccess` line `Options -Indexes -MultiViews` makes **every request answer HTTP 500** ("Options not allowed here" in the error log). A host that cannot allow `Options` can use `AllowOverride FileInfo AuthConfig Options=Indexes,MultiViews,ExecCGI`.
- `Options FollowSymLinks` (or `SymLinksIfOwnerMatch`) must stay on for the document root. With `Options None` every request answers 403 and the log says `AH00670`.
- `mod_headers` is required for the upload protections. Without it requests under `/uploads/` answer 500, on purpose: the alternative is serving uploads inline. On Debian and Ubuntu: `a2enmod headers`. `mod_rewrite` and `mod_alias` are also needed.
- Under PHP-FPM the `php_flag` line in `uploads/.htaccess` is ignored; scripts are blocked by the `RemoveHandler` and `FilesMatch` rules in the same file.

**Check it worked.** Request the sign-in page and a made-up file such as `/db.sql` (should be 404) and look for `Options not allowed here` in the Apache error log after every update.

## Undo

`harden.sh` keeps the previous version of each file it replaced as `<name>.bak-<timestamp>`: copy it back, test the config (`nginx -t`, `php-fpm8.x -t`), then reload nginx or PHP-FPM, or restart MariaDB or fail2ban. To stop automatic updates, remove (or set to `"0"`) `/etc/apt/apt.conf.d/20auto-upgrades`; that file is what makes the job run. Removing only `51-itflow-unattended-upgrades` returns the origin list to what the distribution's own `50unattended-upgrades` file defines instead of stopping updates. Firewall rules are removed with `ufw delete`. The database cleanup (anonymous users, `test` database) is not reversible and not needed again.

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| nginx fails its test after `harden.sh` | With `--domain`, the script restored the per-domain file. The shared snippet and rate-limit file are not restored. Read the printed output and revert them from the `.bak` file before you reload nginx. |
| `502` after hardening PHP | The socket name in the shared snippet does not match your PHP-FPM service (it names `php8.4-fpm.sock`). Fix the four `fastcgi_pass` lines. `--php-sock` changes only the per-domain file, and a re-run of `harden.sh` rewrites the snippet from the template, so repeat the fix after each run. |
| Sign-in does not stick on plain HTTP | The PHP drop-in sets `session.cookie_secure = On`, so a site without TLS (a test box) cannot keep a session. Serve it over HTTPS. The Docker image's nginx is plain HTTP: terminate TLS in a proxy in front of it. |
| A feature stops working after you add functions to `disable_functions` | Do not disable `exec`, `shell_exec`, `popen`, `proc_open` or `assert`; the file's own comments list why. |
| `403`/`404` on a file you want to serve | By design (table above). Do not loosen the rules; put public files under `uploads/` only if they are meant to download. |
| Cannot reach the site from outside | The firewall. `sudo ufw status`. |
| Large upload fails | Raise `upload_max_filesize` and `post_max_size` in PHP and `client_max_body_size` in nginx (500M in the shipped site file) together. |

## Reporting a security problem

### In one minute

If you find a security problem in RivetMSP, do not post it in a public issue or forum. The repository's security policy (`SECURITY.md` in the repository root) asks you to report it privately through a GitHub Security Advisory, so a fix can be ready before the details are public. The policy says to expect a first reply within 72 hours. RivetMSP is released on a rolling basis: fixes go into the latest version, so keep your install up to date.

### Details

- **Where to report.** The policy names GitHub Security Advisories as the security contact. Its link points at the `itflow-org/itflow` repository, the project RivetMSP was built from, not at this repository. Check that the advisory page you open is the one for the project you run. If you get no reply, the policy says to raise a forum discussion quoting only the advisory reference, never the details.
- **Supported versions.** The policy's table lists one supported version, `25.12`. This guide describes beta 26.10.53, which the table does not list. Treat the table as out of date and use the latest release.
- **Scanner results.** The policy shows a code-scanning badge. It also advises using your own judgement before storing highly confidential information in any system.
- **Internal audit reports.** The repository keeps maintainers' reports in `docs/security/`: a security audit (`MSP_SECURITY_AUDIT.md`, dated 2026-10-26, findings ranked Critical to Low with status Fixed, Mitigated, False Positive or Unresolved), a remediation report (`MSP_REMEDIATION_REPORT.md`, what changed and what still needs the owner's decision), test results (`MSP_TEST_RESULTS.md`) and nightly reviews (`nightly/`). They are written for maintainers, not as release notes.
- **They are not served by the web server.** `docs/` and files ending `.md` are refused (see the table in "Which web addresses are refused"), so these reports are only readable from a copy of the repository.
- **Check your own server.** The hardening steps on this page are the operator side of the same effort. After an update, run the checks listed under each section.

## Related guides

- [Install on a server (bare metal)](02-install-baremetal.md)
- [Config file and environment variables](08-config-and-env-reference.md)
- [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md)
- [Architecture and the request lifecycle](../concepts/01-architecture-and-request-lifecycle.md)
- [Users, roles and security](../34-users-roles-security.md)
- [Reference: Security](../reference/04-users-roles-and-security.md#security)
