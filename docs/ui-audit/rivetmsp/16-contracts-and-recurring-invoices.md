# Contracts and recurring invoices

Guide page: `docs/user-guide/16-contracts-and-recurring-invoices.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/contracts.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/recurring_invoices.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/recurring_invoice.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/admin/contract_template.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/sla_policies.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/sla_calendars.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K2a | admin | Open Administration > Templates > Contract Templates | SLA and hourly-rate columns show the template values | Columns were blank and the server log got warnings: the page read `sla_low_response_time` etc. instead of `contract_template_sla_*` and `contract_template_rate_*` | functional | img/f_ctpl.png (after) | Fixed (branch fix/ui-audit-2026-12, DB-free) |
| K2b | admin | Apply Credit pop-up on an invoice | Pop-up opens and applies credit | Nothing links to `agent/modals/payment/invoice_apply_credit.php` and the handler in `agent/post/payment.php` is commented out ("Apply Credit Not ready for use 2025-08-27"). The feature is unfinished, not broken in use | functional | - | Intended (unreleased). Decide: finish it or delete the modal file |
| N5 | admin | Contract template list with one template | Type and SLA cells on one line, SLA headers say what the numbers are | "Partially Managed" broke into 5 lines; SLA numbers had no unit | cosmetic | img/f_ctpl.png | Fixed (branch fix/ui-audit-2026-12) |
| K11a | admin | New/Edit contract template > Type | "Partially Managed" | Misspelled "Partialy Managed" (contracts already used the right spelling). DB 2.6.150 renames stored values | cosmetic | - | Fixed (branch fix/ui-audit-2026-12, DB 2.6.150 - run Administration > Updates) |
| N4 | admin | Contract Templates page header | Breadcrumb names the page | Breadcrumb reads "All templates / Contract Template" on the list itself; empty state says only "No Results" | cosmetic | img/f_ctpl.png | Open |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
