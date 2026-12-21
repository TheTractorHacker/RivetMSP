# Recurring tickets, Request Something, CSAT and Requests

Guide page: `docs/user-guide/07-recurring-tickets-catalog-csat-requests.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/recurring_tickets.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/service_catalog.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/csat.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/mail_requests.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/admin/mail_requests.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/service_catalog.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/catalog_setup.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K9 | admin | Requests list and pop-ups | One wording | List said "Unverified sender", pop-ups said "Not verified" | cosmetic | - | Fixed (branch fix/ui-audit-2026-12) |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
