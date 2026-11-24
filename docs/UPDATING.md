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
| Composer files are clean | `git status` of `vendor/composer` | nothing: Update App resets them itself |
| No hand-edited files | other modified tracked files | commit/stash, or FORCE Update App |
| Database matches the code | `LATEST_DATABASE_VERSION` vs the stored one | press Update Database; never run code older than the database |
| PHP libraries are present | `vendor/autoload.php`, Composer (informational) | `composer install --no-dev` |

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
