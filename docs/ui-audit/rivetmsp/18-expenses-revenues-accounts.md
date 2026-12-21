# Expenses, revenues and accounts

Guide page: `docs/user-guide/18-expenses-revenues-accounts.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/expenses.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |
| `/agent/recurring_expenses.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |
| `/agent/revenues.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |
| `/agent/accounts.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |
| `/agent/transfers.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |
| `/agent/trips.php` | 200 | 403 | 200 | 200 | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K3 | admin | Open Accounts with a zero-balance account | No warnings; Archive offered unless the account receives online payments | `agent/accounts.php` read the removed `$config_stripe_account`, logging a warning per zero-balance account. The online-payment account now comes from `payment_providers.payment_provider_account` | functional | - | Fixed (branch fix/ui-audit-2026-12) |
| K12 | technician (Sales access, no Financial) | Finance and Billing menus | Menu shows only pages the role can open | Revenues link was shown but the page answered 403 (confirmed with a technician login). Trips had the same problem (found in this pass) | cosmetic | - | Fixed (branch fix/ui-audit-2026-12) |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
