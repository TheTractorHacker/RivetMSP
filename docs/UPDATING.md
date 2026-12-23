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

## PHP version

This release needs PHP 8.5 or newer (`composer.json`). `deploy/update.sh`, `scripts/update_cli.php --update` / `--force_update` and Update App read the requirement from the incoming release and stop, before any app file or database change, when the command-line PHP or the PHP-FPM serving the site is older.

**A server's first update to a release with this check still runs its old scripts, so nothing stops it.** Before updating a server from an older release, run `php -v` and look at the site's `fastcgi_pass` socket; if either is below 8.5, do the steps here first. A server that was already updated on 8.4 answers every page with "Composer detected issues in your platform": the same steps fix it, then run the update again.

The root-owned copy of the tooling in `/usr/local/lib/rivetmsp-deploy` is not refreshed by an update: the release notes say how to refresh it.

As root, with `<app>` the install folder:

```bash
# Ubuntu 24.04 only (26.04 ships PHP 8.5 itself)
add-apt-repository -y ppa:ondrej/php
apt-get update
apt-get install php8.5-fpm php8.5-cli php8.5-mysql php8.5-curl php8.5-gd php8.5-mbstring php8.5-intl php8.5-xml php8.5-zip php8.5-bcmath
cp <app>/deploy/templates/php-hardening.ini /etc/php/8.5/fpm/conf.d/99-itflow-hardening.ini
systemctl enable --now php8.5-fpm
update-alternatives --set php /usr/bin/php8.5      # cron jobs run /usr/bin/php
sed -i 's#php8\.4-fpm\.sock#php8.5-fpm.sock#g' /etc/nginx/snippets/itflow-locations.conf
nginx -t && systemctl reload nginx
```

The nginx snippet is shared by every RivetMSP instance on the box, and `/usr/bin/php` by every cron job: move them together. Copy any settings you changed in the old version's `php.ini` or pool file, and check other nginx files (`grep -r fpm.sock /etc/nginx`), for example a hand-added `/mcp` block.

## Shared group arrangement

```
chgrp -R www-data <app>            # or a dedicated group that holds both users
chmod -R g+rwX <app>
find <app> -type d -exec chmod g+s {} +
git -C <app> config core.sharedRepository group
git config --system --add safe.directory <app>
```

Update App refuses to start (with the check's explanation) when `exec`, git, the repository, `.git` writability or the app files fail, instead of running half a pull.
