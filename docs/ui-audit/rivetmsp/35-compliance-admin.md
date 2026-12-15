# Compliance administration

Guide page: `docs/user-guide/35-compliance-admin.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/admin/settings_compliance.php` | 200 | 403 | 403 | - | pills wrapped: No preset | after fixes: clean |
| `/admin/compliance_status.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/compliance_report.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K16 | admin | Compliance page vs Security card | Same retention schedule | Compliance said hourly, Security said nightly. cron.php runs hourly (cron.d `0 * * * *`) so "hourly" is right | cosmetic | - | Fixed (branch fix/ui-audit-2026-12): Security card and Compliance text say hourly |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
