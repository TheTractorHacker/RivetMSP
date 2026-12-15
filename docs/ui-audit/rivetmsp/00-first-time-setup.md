# First-time setup

Guide page: `docs/user-guide/00-first-time-setup.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K17b | - | Installer sidebar | RivetMSP name | Showed the ITFlow wordmark (setup/index.php) | cosmetic | - | Fixed (branch fix/ui-audit-2026-12) |

## Not covered on this page

The browser installer (setup/index.php) is only reachable before install; it was reviewed in code, not loaded. Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
