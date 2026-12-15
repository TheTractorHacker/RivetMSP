# Customisation

## What this is for

This page is for the person who runs the server and wants to add their own pages or react to events with their own PHP code, or change how RivetMSP looks, without editing files that updates replace. It describes what the code provides, and, as important, what it does not.

## Before you start

- Shell access, PHP knowledge and a copy of the folder. Custom code runs with the full rights of the application, including the database login in `config.php`. Treat it like any other code you deploy.
- A backup (see [Backup and disaster recovery](05-backup-and-disaster-recovery.md)). A mistake in a handler file runs inside normal requests.

## The `custom/` folders

Eight folders are reserved for local additions. Seven hold only a `readme.php`. `agent/custom/` holds a sample page instead.

| Folder | Intended for |
|---|---|
| `agent/custom/` | Pages for staff users |
| `admin/custom/` | Administration pages |
| `client/custom/` | Client portal pages |
| `guest/custom/` | Guest-link pages |
| `api/v1/custom/` | API additions |
| `cron/custom/` | Your own scheduled scripts |
| `scripts/custom/` | Your own command-line scripts |
| `setup/custom/` | Setup additions |

`uploads/custom/` is different: it is an upload folder (with a directory-listing guard), not a code folder, and `install.sh` creates it.

What the code does with them:

- `.gitignore` ignores everything in these folders except `readme.php`, so your files are untracked. A `git pull` or the Update page does not touch or list them, and a hand-edit check does not count them. The sample files in `agent/custom/` (`index.php`, `post.php`, `includes/`) are tracked in the repository; an update may replace them. Copy them to new names before editing. (The ignore rule also whitelists `agent/custom/readme.php`, which does not exist, so that folder has no readme.)
- **Nothing loads them automatically.** There is no plug-in loader and no load order. A page there is reached only by its own address, for example `/agent/custom/index.php`. Menus, the sidebar and permissions do not know about it. A load order for these folders was looked for and not found.
- The sample in `agent/custom/` shows the pattern: `includes/inc_all_custom.php` requires `config.php`, `functions.php`, `includes/check_login.php` (so the visitor must be signed in), the shared header and top navigation, a custom sidebar (`includes/custom_side_nav.php`), the page wrapper and flash messages; the page then ends with `includes/footer.php`. `post.php` there is a copy of the staff POST handler loader. The sample page itself is a template with demo content, not something to leave in place. It calls `validateAdminRole()`, so it is limited to administrators, and it prints the signed-in user's role id. Remove or change that line if staff should see your page. `post.php` reads `$_SERVER['HTTP_REFERER']` without checking that it exists.
- A custom page is only protected if it loads `includes/check_login.php` (as the `agent/custom/` sample does). Without that, anyone who can reach the address can open it, including pages in the `admin/`, `client/`, `guest/` and `setup/` custom folders; there is no loader that adds a sign-in. `guest/custom/` has no sign-in concept at all. Calling `validateAdminRole()` (redirects back to the previous page; the redirect target is empty if the browser sent no referer) or `enforceAdminPermission()` (shows the access-denied page) after `check_login.php` restricts a page to administrators.
- The web server rules in [Hardening and web routes](03-hardening-and-web-routes.md) apply. `admin/custom/`, `agent/custom/`, `client/custom/`, `guest/custom/` and `setup/custom/` serve PHP normally. `cron/custom/` and `scripts/custom/` are refused over HTTP. `api/v1/custom/*.php` is also refused (403) by the web server, because every `api/v1/<folder>/<file>.php` is blocked; a custom API endpoint cannot be a standalone file there.

**Check it worked:** sign in and open the page address. **Undo:** delete your file.

## The event hook: `custom/custom_action_handler.php`

The application calls `customAction('<trigger>', $id)` after many actions. If the file `custom/custom_action_handler.php` exists in the **application root** (a `custom` folder next to `functions.php`; it does not exist by default), it is included. `custom/` in the application root is not covered by the `.gitignore` rules for the eight folders above (checked: no root `custom/` rule), so the file shows as untracked in git and a `git clean` would remove it. Back it up with your other local files. The code changes into the application root while it runs and restores the previous folder afterwards.

How to write one, from the code:

- The file runs inside the function, so `$trigger` and `$entity` are in scope (the trigger name and the record id). Use `global $mysqli;` for the database.
- It is included with `include_once`: **only the first `customAction` call in a request runs it.** A request that fires two triggers (a ticket update followed by a close, for example) calls your file once. Handle the first trigger you get, or look the record up yourself. This follows from the code and has not been tested.
- It runs inside the user's request or the cron run. Keep it fast, catch your own errors, and do not echo output. `customAction()` does nothing if the file is absent, and runs the handler for every trigger in every context: staff pages, the client portal, the guest portal (including `guest/payment_webhook.php`), the API (`api/v1/tickets/resolve.php`) and cron. A fatal error in the handler breaks those requests, payment webhooks included.

Triggers found in the code (the second column is where they fire):

| Trigger | When |
|---|---|
| `ticket_create`, `ticket_update`, `ticket_assign`, `ticket_resolve`, `ticket_close`, `ticket_merge`, `ticket_delete`, `ticket_schedule`, `ticket_unschedule`, `ticket_feedback` | Ticket actions from staff, the client portal, the guest portal, the API, recurring tickets, mail intake and cron |
| `ticket_reply_agent_internal`, `reply_reply_agent_public`, `ticket_reply_client` | Replies (the public staff reply trigger really is spelled `reply_reply_agent_public`) |
| `recurring_ticket_update` | Recurring ticket changes |
| `quote_create`, `quote_accept`, `quote_decline` | Quotes |
| `invoice_create`, `invoice_pay` | Invoices and payments (including recurring invoices and AutoPay) |
| `contact_create`, `contact_update` | Contacts, including ones created by mail intake |

Most people need events outside the server rather than PHP code. [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) do that without touching files.

## Look and name

- The product name, logo and icon are defined in `includes/branding.php` (the repository's `REBRANDING.md` explains them; see the next section). An uploaded company logo and favicon (see the reference chapter below) take precedence everywhere (a file `uploads/favicon.ico`, if present, wins over the company logo used as favicon; the agent and client portal navigation logos can also be overridden by the portal logo in the Portal branding settings), including the sign-in page, setup and the app's mobile chrome. The built-in RivetMSP artwork is only the fallback when no logo is uploaded. Legacy names such as "ITFlow" resolve to RivetMSP; a custom name in `$config_app_name` is kept. See [Reference: General and appearance](../reference/01-general-and-appearance.md).
- Extra image or analytics sources for the content security policy go in `config.php`: [Config file and environment variables](08-config-and-env-reference.md).
- Do not edit product files for branding. They are tracked, and an update that touches them refuses with "local changes would be overwritten" or, if forced, overwrites your edit.

## The rebrand file: `REBRANDING.md`

### In one minute

The file `REBRANDING.md` in the application root is the maintainers' note on the product's name and artwork. RivetMSP is the MSP edition of ITFlow and was renamed. The note lists what changed, what did not, and which files hold the logo. You do not need it to run the product. Read it before you change branding, so you know which parts are safe to change and which are kept for compatibility.

### Details

What the file says, checked against `includes/branding.php`:

- **Where identity is defined.** `includes/branding.php` sets the product name (`RivetMSP`) and three asset addresses: the full logo (`/img/branding/rivetmsp-logo.png`), the small mark (`/img/branding/logo-mark.svg`) and the browser icon (`/img/branding/favicon.svg`). A root `favicon.ico` also exists.
- **Old names resolve to the new one.** If the saved application name is empty, `ITFlow`, `ITFlow MSP`, `ITFlow MSP Edition` or `ITFlow — MSP Edition`, the screen shows RivetMSP. Any other name is shown as you typed it. Existing configuration files are not rewritten.
- **Your logo wins.** A logo uploaded under company settings replaces the product artwork on the sign-in page, setup, admin navigation and the client portal. The RivetMSP artwork is the fallback when none is uploaded. Set it as described in [Reference: General and appearance](../reference/01-general-and-appearance.md) (the Theme and Company sections).
- **What was not renamed.** Per the file: repository URLs, update remotes, database identifiers, PHP namespaces, environment variables, API routes, webhook headers, mailbox folder names and backup paths keep their old names so existing installs and integrations keep working. The ITFlow credit and the GPL licence stay. Do not rename these on your own.
- **Public branding endpoint.** `GET /api/v1/branding` needs no token. It returns only the company name and, if a logo is uploaded, a `/uploads/settings/` path, which is what the sign-in page already shows. It is limited to 60 requests per minute per address, but that limit needs Redis: without Redis the limit is not applied. Its answer may be cached for 5 minutes (`Cache-Control: public, max-age=300`).

To change the logo or name, use the settings screens, not file edits. The files under `img/branding/` and `includes/branding.php` are tracked, so an edit makes the next update refuse with local changes (see the table below).

## What can go wrong

| Symptom | Cause and fix |
|---|---|
| Your page shows a login screen or a blank page | A path that is wrong in the `require_once` lines (the sample uses `../../` from `agent/custom/`). |
| Your handler never runs for a later trigger | `include_once`: only the first call in a request runs it. |
| Handler edit does nothing | PHP caches the old file until its time check passes (about 2 seconds). Wait, and reload PHP-FPM only if the change still does not appear. |
| An update refuses with local changes | You edited a tracked file. Move the change into `custom/` and restore the file. |
| Page works for admins only, or for everyone | Set by whether the page loads `check_login.php` and calls `validateAdminRole()` or `enforceAdminPermission()`. |

## Related guides

- [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md)
- [Architecture and the request lifecycle](../concepts/01-architecture-and-request-lifecycle.md)
- [Config file and environment variables](08-config-and-env-reference.md)
- [Hardening and web routes](03-hardening-and-web-routes.md)
- [Upgrade and rollback](04-upgrade-and-rollback.md)
