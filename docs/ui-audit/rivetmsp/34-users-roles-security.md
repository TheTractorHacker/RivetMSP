# Users, roles and security

Guide page: `docs/user-guide/34-users-roles-security.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/admin/users.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/roles.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_security.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/audit_log.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/audit_trail.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/app_log.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/api_keys.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K10a | admin | Roles > edit a role | Readable module names | Raw names such as Kb, Rmm_scripts, Rmm_remote_connect | cosmetic | - | Fixed (branch fix/ui-audit-2026-12): "Knowledge Base", "RMM Scripts", "RMM Remote Connect" |
| K10b | admin | Users > row menu of an archived user | Restore only | Activate and Restore both shown; Activate left the user archived | functional | - | Fixed (branch fix/ui-audit-2026-12) |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
