# System settings and maintenance

Guide page: `docs/user-guide/36-system-settings-maintenance.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/admin/index.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_company.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_default.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_localization.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_appearance.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_theme.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_notification.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_module.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/modules.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_portal_branding.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_redis.php` | 200 | 403 | 403 | - | pills wrapped: Connected | after fixes: clean |
| `/admin/settings_telemetry.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_mcp.php` | 200 | 403 | 403 | - | pills wrapped: Off | after fixes: clean |
| `/agent/mcp_actions.php` | 200 | 200 | 403 | 403 | clean | after fixes: clean |
| `/admin/settings_custom_fields.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/maintenance.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/backup.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/update.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/cron.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/server_status.php` | 200 | 403 | 403 | - | pills wrapped: Mostly healthy | after fixes: clean |
| `/admin/custom_link.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K17a | admin | Update page error text | No ITFlow forum link | Text pointed to the ITFlow Forum | cosmetic | - | Fixed (branch fix/ui-audit-2026-12) |
| K17c | admin | "Setup menu" wordmark | RivetMSP name | Could not find an ITFlow wordmark in the Setup menu in code | cosmetic | - | Open - not located |
| N1 | technician, billing | Open /admin/database_updates.php directly | 403 | Returns 200 with the text "Cannot access this file directly." (the file is an include; nothing runs). Harmless, but should be 403 | cosmetic | - | Open |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
