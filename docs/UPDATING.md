# Updating from the Admin page

Administration > Update runs `git fetch`/`git pull` as the web user (`www-data`) inside the app folder. When the folder was cloned by another user (the person who administers the server) the two must share it. The **Checks** panel on that page tests each requirement and prints the fix; it never contacts the remote.

| Check | What it looks at | Typical fix |
| --- | --- | --- |
| Git is installed / PHP can run git | `git --version` through `exec()` | install git; remove `exec` from `disable_functions` |
| This folder is a git checkout | `.git` exists and git accepts the owner | `git config --system --add safe.directory <app>` (git's "dubious ownership") |
| The web user can write to .git | `.git`, `objects`, `refs`, `index`, `HEAD`, `FETCH_HEAD` | shared group (below) |
| The web user can write to the app files | app folder, `includes`, `admin`, `vendor/composer`, the DB-version files | `chmod -R g+rwX <app>` with the shared group |
| The update source is set | `remote.fork.url` (config only); for SSH, a readable key for the web user | add the remote; create a read-only deploy key |
| Updates have been downloaded before | `refs/remotes/fork/<branch>` exists, `FETCH_HEAD` time | fix the items above, reload |
| PHP is new enough for the next release | `require.php` in the fetched `composer.json` against this PHP and `/usr/bin/php` | [install the newer PHP](#php-version) |
| Composer files are clean | `git status` of `vendor/composer` | nothing: Update App resets them itself |
| No hand-edited files | other modified tracked files | commit/stash, or FORCE Update App |
| Database matches the code | `LATEST_DATABASE_VERSION` vs the stored one | press Update Database; never run code older than the database |
| PHP libraries are present | `vendor/autoload.php`, Composer (informational) | `composer install --no-dev` |

## Who owns the application folder

`deploy/update.sh` and Update App run `update_cli.php` and composer as the owner of the application files. That owner must be an ordinary account, normally the web user (`www-data`), as `deploy/install.sh` sets it up. They stop, before anything is run or changed, when the owner is root or has sudo rights (a `sudo`, `admin`, `wheel`, `docker` or `lxd` group member, or a sudo rule other than the Update App one). `deploy/install-web-update.sh` refuses such a layout too.

If the folder belongs to an administrator account, choose one of these:

1. **Move to a folder owned by the web user** (or by another account without sudo rights). Make a fresh clone of the official repository as that account, then copy `config.php` and `uploads/` into it, also as that account, and point the web server at the new folder. `deploy/update.sh` and Update App then work. Do not change the owner of the old folder in place: the web user can write parts of it, so a recursive change there can hand over files that were planted in it.
2. **Keep the administrator as owner and update from the web page only.** Set up the [shared group arrangement](#shared-group-arrangement) and use Administration > Update > Update App, which then runs as the web user. This works only without the Update App helper: if it was installed, remove `/etc/sudoers.d/rivetmsp-web-update` and `/etc/rivetmsp/web-update.conf`. Do not run git, `update_cli.php` or composer in that folder with the administrator account.

**After an update, refresh the installed tools.** Update App, and backups run from `/usr/local/lib/rivetmsp-deploy`, use a root-owned copy of `deploy/` that an app update does not change. Bring it up to date from a fresh download in a root-only folder, never from the app folder (the web user can write there). From a root shell, with the tag of the release you are running:

```
umask 022
d=$(mktemp -d /root/rivetmsp.XXXXXX) && git clone --depth 1 --branch <release tag> https://github.com/TheTractorHacker/RivetMSP.git "$d" && git -C "$d" rev-parse HEAD
# go on only if this is the release commit id shown on the release page
bash "$d"/deploy/install-web-update.sh --app-dir=<app folder> --web-user=www-data --passphrase-file=<file>
stat -c '%a %n' /usr/local/lib/rivetmsp-deploy /usr/local/lib/rivetmsp-deploy/lib    # both lines must start with 755
```

`--no-backup-confirmed` instead of `--passphrase-file` also means no automatic backup before updates. If you only use the backup tools and not Update App, run `bash "$d"/deploy/install-trusted-tooling.sh --web-user=www-data` instead.

## Running the server tools as root

The application folder belongs to the web server account, so nothing in it may be run as root: whoever controls that account could change the file first. Every script in `deploy/` checks its own folder before it loads anything, and stops when another account can change it.

- **Day to day** use the root-owned copy: `sudo /usr/local/lib/rivetmsp-deploy/backup.sh ...` (also `restore.sh`, `restore_drill.sh`, `update.sh`, `harden.sh`; `setup-build-host.sh` needs `--app-dir=<app folder>` from there).
- **To install or refresh that copy**, start from a fresh download that only root can write, from a root shell:

```
umask 022
d=$(mktemp -d /root/rivetmsp.XXXXXX) && git clone --depth 1 --branch <release tag> https://github.com/TheTractorHacker/RivetMSP.git "$d" && git -C "$d" rev-parse HEAD
bash "$d"/deploy/install-trusted-tooling.sh --web-user=www-data
```

If you use Update App, run `install-web-update.sh` from the same download instead (see the next sections). `install.sh` may also be run with `sudo` from a clone in your own home folder.

## Scheduled backups after an update

Installs up to v26.10.53 run the nightly backup and restore drill from the app folder. The newer scripts refuse to run there, so **no backup is made until the installed tools are refreshed**. Admin > Backup and Admin > Update say so, and a notification and e-mail are sent.

Refresh the tools as described under [Who owns the application folder](#who-owns-the-application-folder) ("After an update, refresh the installed tools"). Both installers then:

- point the `rivetmsp-backup-*`, `rivetmsp-restore-drill-*`, `itflow-backup*` and `itflow-restore-drill*` units that RivetMSP installed at `/usr/local/lib/rivetmsp-deploy` and reload systemd, printing each line before and after. Only the script path changes; options and drop-ins are kept. `install-trusted-tooling.sh --no-repoint-units` leaves them alone.
- on a server with a second installation whose `config.php` belongs to another account than the recorded web user, switch that installation's job off: it may neither run the installed tools as the wrong user nor keep running, as root, a script that account can edit. At a terminal the installer says so first, and answering `n` stops it with nothing changed (the job stays unsafe); without a terminal it goes on. The unit then only prints why and fails (`systemctl --failed`), the old unit is kept beside it as `*.before-refuse`, and **no scheduled backup is made for that installation** until both run under the same account and you run the installer again, which brings the job back.
- name any other unit that still runs a script from the app folder, for you to change. A cron job that runs `backup.sh` is yours to change too.

Then start the backup unit once (`systemctl start <unit>.service`) and check that Admin > Backup shows the run.

Also from 26.10.54 or earlier: the Update page's "Back up first" switch is new and on by default. Without a backup passphrase (Admin > Backup) Update Database stops and says so; set one first, or switch "Back up first" off for that update.

## Updating from 26.10.54 or earlier

- **Command line:** `scripts/update_cli.php --update` on 26.10.54 is refused with "local changes would be overwritten", because Composer rewrote files under `vendor/composer`. Nothing changes and the site stays up. As the app's owner run `git -C <app> checkout -- vendor plugins/vendor`, then `update_cli.php --update` and `update_cli.php --update_db` from `<app>/scripts`; or run `deploy/update.sh` from a fresh download. Update App is not affected.
- **502 with the old update helper:** the page can answer "502" although the update arrived. Wait a minute, reload and check the version before doing anything else.

## Updating from 26.10.55 or earlier

The web server rules of earlier releases serve the `restore/` folder, where the Docker restore flow keeps a backup and its passphrase file. Updating the app files alone does not change nginx.

**Docker**

1. Move the backup and the passphrase file out of `restore/`. You can do this before updating.
2. In the app folder: `git pull`, then `docker compose up -d --build`. The rebuild is needed because the nginx rules are part of the image.

**Servers set up by `deploy/install.sh` (or hardened with `deploy/harden.sh`)**

1. Update the app (Update App, or `deploy/update.sh`).
2. Refresh the installed server tools from a fresh download of this release, as under [Running the server tools as root](#running-the-server-tools-as-root). Do not skip this: `harden.sh` copies the rules that lie next to it, so the old copy writes the old rules.
3. `sudo /usr/local/lib/rivetmsp-deploy/harden.sh --dry-run`, read it, then run it without `--dry-run`. It copies the nginx rules, tests them and reloads nginx; a replaced file is kept as `<file>.bak-<time>`. It also re-applies the other hardening steps: a run restarts MariaDB and fail2ban, reloads PHP-FPM and turns `ufw` on (`--skip-ufw` if you manage the firewall another way). It is safe to run again.

At the end `harden.sh` puts a test file in each site's `restore/` folder, asks this server's web server for it and removes it. Its exit status says what happened:

| Exit status | Meaning |
| --- | --- |
| 0 | Done, and `restore/` is refused on every RivetMSP site nginx serves here. |
| 1 | It stopped, or `restore/` is still served. The message says which. Checks that can stop it run before anything is changed or restarted. |
| 2 | The steps ran, but `restore/` could not be checked (for example no nginx site was found, or the site did not answer locally). Do the check below by hand. |

**Older copies of the server tools.** An update does not change a copy already on the server, or an old download, and nothing in this release can change how they behave: their `harden.sh` and `install.sh` write the older rules. Refresh the installed tools and delete old downloads. An older `harden.sh` stops before the web server rules when `/etc/nginx/conf.d/itflow-rate-limit.conf` is the one `install.sh` or this release wrote, after it has already restarted services; do not rely on that, and run the check below after using any older tool. From this release on, `harden.sh` refuses to run when it is older than the installed rules or the application.

**Your own nginx configuration:** add `restore` to the rule that hides `deploy/` and `backups/`. Apache installs get the rule from the repository's `.htaccess` with the update.

**Check:** `curl -s -o /dev/null -w '%{http_code}\n' https://<your server>/restore/check.sql`: `404` means fixed; `403` or `200` means the old rules are still in place.

If `restore/` held a backup on a server that others could reach, set a new backup passphrase, make a new backup, treat the old one as disclosed, and consider changing the passwords and keys stored in the application.

## PHP version

This release needs PHP 8.5 or newer (`composer.json`). `deploy/update.sh`, `scripts/update_cli.php --update` / `--force_update` and Update App read the requirement from the incoming release and stop, before any app file or database change, when the command-line PHP or the PHP-FPM serving the site is older.

**Install PHP 8.5 first.** A server's first update to this release runs its OLD update script, and nothing in the new release can stop it. On PHP 8.4 that update ends by saying everything was updated, but the site is down: every page answers "Composer detected issues in your platform". The database has not been touched and `update_cli.php --update_db` changes nothing. So before updating, run `php -v` and look at the site's `fastcgi_pass` socket; if either is below 8.5, do the steps below first. If it has already happened, either do the steps and run the update again, or put the previous code back as the app's owner: `git -C <app> checkout -- vendor/composer && git -C <app> reset --keep 'HEAD@{1}'` (check `git -C <app> reflog` shows the old release there), then reload PHP-FPM.

The root-owned copy of the tooling in `/usr/local/lib/rivetmsp-deploy` is not refreshed by an update: refresh it afterwards as described under [Who owns the application folder](#who-owns-the-application-folder).

As root, with `<app>` the install folder:

```bash
# Ubuntu 24.04: add or move the PHP source first, see "PHP package source" below (26.04 ships PHP 8.5 itself)
apt-get update
apt-get install php8.5-fpm php8.5-cli php8.5-mysql php8.5-curl php8.5-gd php8.5-mbstring php8.5-intl php8.5-xml php8.5-zip php8.5-bcmath
cp <app>/deploy/templates/php-hardening.ini /etc/php/8.5/fpm/conf.d/99-itflow-hardening.ini
systemctl enable --now php8.5-fpm
update-alternatives --set php /usr/bin/php8.5      # cron jobs run /usr/bin/php
sed -i 's#php8\.4-fpm\.sock#php8.5-fpm.sock#g' /etc/nginx/snippets/itflow-locations.conf
nginx -t && systemctl reload nginx
```

The nginx snippet is shared by every RivetMSP instance on the box, and `/usr/bin/php` by every cron job: move them together. Copy any settings you changed in the old version's `php.ini` or pool file, and check other nginx files (`grep -r fpm.sock /etc/nginx`), for example a hand-added `/mcp` block.

### PHP package source

Ubuntu 26.04 ships PHP 8.5 and Ubuntu fixes it: add no third-party source there. Ubuntu 24.04 ships PHP 8.3, which is too old, so PHP 8.5
comes from [packages.sury.org/php](https://packages.sury.org/php/); `deploy/install.sh` adds it there through the publisher's
keyring package, after checking that the package's key files hold only the signing key `15058500A0235D97F5D10063B188E2B695BD4743`.
That check is about the keys only: installing the package runs its scripts as root, so what you trust is HTTPS to packages.sury.org.
Its keyring package also adds its key system-wide (`/etc/apt/trusted.gpg.d/`), and the repository upgrades some system libraries (for
example libpcre2), so `apt upgrade` lists more than PHP.

Other systems (22.04, Debian and so on) are not tested. The installer goes on there only when PHP 8.5 and its extensions are already
installed or offered by the sources you configured; it adds no repository, and keeping PHP updated is your job.

**`ppa:ondrej/php` is frozen and gets no more PHP security updates.** Its packages moved to packages.sury.org. The installer, the Update page and `update_cli.php` say so on a server
that still has it; nothing is switched for you. On 24.04:

```bash
sudo apt update
sudo apt install debsuryorg-repository-php
sudo add-apt-repository --remove ppa:ondrej/php
sudo apt update
sudo apt upgrade      # read the list before you answer yes
sudo systemctl restart php8.5-fpm
```

On 26.04, if the PPA was added: `sudo add-apt-repository --remove ppa:ondrej/php && sudo apt update`. Packages already installed from the
PPA stay until Ubuntu's version is newer (`apt policy php8.5-fpm` shows which one is installed).

To add the source to a 24.04 server by hand (not needed after `deploy/install.sh`, or after the commands above). Paste it into a root
shell; it adds no source when the download or the key check fails, or when `php.sources` already exists:

```bash
apt-get update && apt-get install ca-certificates curl gpg
d=$(mktemp -d)
want=15058500A0235D97F5D10063B188E2B695BD4743
if [ -e /etc/apt/sources.list.d/php.sources ]; then
    echo "STOPPED: /etc/apt/sources.list.d/php.sources already exists; it was not changed. Look at it first."
elif curl -fsSL --proto '=https' --proto-redir '=https' -o "$d/keyring.deb" https://packages.sury.org/debsuryorg-archive-keyring.deb &&
     dpkg-deb -x "$d/keyring.deb" "$d/x" && [ -f "$d/x/usr/share/keyrings/debsuryorg-archive-keyring.gpg" ] &&
     ( find "$d/x/usr/share/keyrings" "$d/x/etc/apt/trusted.gpg.d" ! -type d 2>/dev/null | while read -r f; do
           [ ! -L "$f" ] && [ "$(gpg --homedir "$d" --show-keys --with-colons "$f" |
               awk -F: '$1 == "pub" { p = 1; next } p && $1 == "fpr" { print $10; p = 0 }')" = "$want" ] || exit 1
       done ) &&
     dpkg -i "$d/keyring.deb"; then
    printf 'Types: deb\nURIs: https://packages.sury.org/php/\nSuites: noble\nComponents: main\nSigned-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg\n' \
        > /etc/apt/sources.list.d/php.sources && echo "Source added."
else
    echo "STOPPED: the download, the key check or the package install failed; no source was added."
fi
rm -rf "$d"
apt-get update
```

## MariaDB and MySQL

RivetMSP is supported on MariaDB. The database update also runs on MySQL 8.0 and 8.4, from database version 2.6.137 (26.10.53) on. On an older MySQL, or with an older database on any MySQL, the Update page, `deploy/update.sh` and `update_cli.php` refuse before anything is applied.

## Database privileges

Updates need the app's database account to hold `CREATE VIEW` and `SHOW VIEW` (the `rpt_*` reporting views). Accounts created by an earlier `deploy/install.sh` have neither. The update tools and the Update page check this first and print the exact statement; on a server you can also run it ahead of time in `sudo mysql` (database and user names are in `config.php`):

```sql
GRANT CREATE VIEW, SHOW VIEW ON `<database>`.* TO '<user>'@'localhost';
```

Check `SHOW GRANTS FOR '<user>'@'localhost';` first. MariaDB uses only the most specific database entry, so name exactly what is already there (for example `` `itflow\_%` `` if the account's rights are on a pattern): a narrower name would replace the pattern for this database and the account would lose its other rights. The updater prints the right statement for your account.

Without it the update stops before the first database step (also on the first update, when the old update script has already pulled the new files) and prints the statement: run it, then run the update again.

## Shared group arrangement

```
chgrp -R www-data <app>            # or a dedicated group that holds both users
chmod -R g+rwX <app>
find <app> -type d -exec chmod g+s {} +
git -C <app> config core.sharedRepository group
git config --system --add safe.directory <app>
```

Update App refuses to start (with the check's explanation) when `exec`, git, the repository, `.git` writability or the app files fail, instead of running half a pull.

## Client IP behind a proxy (config.php)

`CONST_GET_IP_METHOD` selects where the client address comes from. A proxy header is believed only when the immediate peer (`REMOTE_ADDR`) is a proxy you trust, otherwise any client could forge its address and dodge the login lockouts and rate limits.

- `HTTP_X_FORWARDED_FOR`: honoured only with `CONST_TRUSTED_PROXIES` (array or comma list of addresses/CIDRs); read from the right, skipping trusted hops.
- `HTTP_CF_CONNECTING_IP`: honoured only when the peer is in `CONST_TRUSTED_PROXIES` or in the Cloudflare ranges. The Cloudflare edge ranges (Cloudflare's published v4 and v6 lists, `includes/cloudflare_ranges.php`, copied 2026-11-16) are built in, so a Cloudflare-direct install needs no setting; define `CONST_CLOUDFLARE_RANGES` (array or comma list) in config.php only to replace that list. There is NO private/loopback fallback: a proxy on the same host or LAN (Zoraxy, nginx, a load balancer) that sits between Cloudflare and PHP must be listed in `CONST_TRUSTED_PROXIES` (for example `'127.0.0.1'`), and that proxy MUST overwrite `CF-Connecting-IP` (set it from the connection it received, or pass Cloudflare's value only when the connection came from Cloudflare's ranges) and must never forward a client-supplied value. A listed proxy that passes the header through untouched, or a PHP port reachable directly by anyone, lets any visitor choose their own address. List entries must be a plain address or `address/prefix` (digits, in range); malformed entries are ignored. When the mode is on and the connection you are using is in neither list, Administration > Security shows a warning.

## Apache

nginx is the supported web server (`deploy/templates/`). On Apache the repository `.htaccess` files need the vhost to allow them to override:

```apache
<Directory /var/www/itflow>
    # Simplest: AllowOverride All
    # Exact minimum (comments must be on their own line; Apache rejects a trailing "# ..." on a directive line):
    #   AllowOverride FileInfo Indexes Limit AuthConfig Options
    AllowOverride All
    Require all granted
</Directory>
```

`Options` and `AuthConfig` are the easy ones to miss (the `Require` rules need `AuthConfig`, the `Header` and redirect rules `FileInfo`): without it in `AllowOverride` the root `.htaccess` line `Options -Indexes -MultiViews` (and `uploads/.htaccess`) makes **every request answer HTTP 500** ("Options not allowed here").

- **Narrow `AllowOverride`:** use `AllowOverride FileInfo AuthConfig Options=Indexes,MultiViews,ExecCGI` (plus `Indexes Limit` if you like). It needs no file edits and is the recommended narrow form.
- **Hosts that cannot allow `Options` at all:** delete the `Options` line from the root `.htaccess` and `uploads/.htaccess` and set `Options -Indexes -MultiViews` (and `-ExecCGI` for `uploads/`) in the vhost's `<Directory>` blocks. These are tracked files: the next update that touches `.htaccess` refuses with "local changes would be overwritten" (and a forced update restores the line and brings the 500 back), so repeat the edit after every such update.
- **`Options FollowSymLinks` (or `+SymLinksIfOwnerMatch`) must stay on** for the document root: mod_rewrite in `.htaccess` (the root file and `api/v1/`) requires it. A hardened vhost with `Options None` makes every request answer HTTP 403 with `AH00670 ... Options FollowSymLinks and SymLinksIfOwnerMatch are both off` in the error log.
- **`mod_headers` is required** for the upload protections (`Content-Disposition: attachment`, `nosniff`, a sandboxing CSP). `uploads/.htaccess` is intentionally not wrapped in `<IfModule mod_headers.c>`: without the module (`a2enmod headers` on Debian/Ubuntu) requests under `/uploads/` answer HTTP 500 instead of serving files inline, so enable it. `mod_rewrite` and `mod_alias` are needed for the redirect and deny rules.
- Under PHP-FPM the `php_flag` line in `uploads/.htaccess` is wrapped in `<IfModule mod_php.c>` and is ignored (the PHP-off rule there is the `RemoveHandler`/`FilesMatch` pair).
- After an update, request any page: a 500 with `Options not allowed here` in the Apache error log is the first case; `tests/msp_rt1121_r6_htaccess_lint.php` checks every tracked `.htaccess` for lines Apache rejects.
