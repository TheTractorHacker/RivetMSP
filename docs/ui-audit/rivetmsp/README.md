# RivetMSP UI audit, beta 26.10.53 (DB 2.6.149), December 2026

One file per page of the user guide (`docs/user-guide/README.md` lists them): this folder has 39 of them, `00` to `37` plus `12b` and `30b`. Fixes are on their own branch (`fix/ui-audit-2026-12`); this folder is audit notes only. `docs/user-guide` was not edited.

## Result in numbers

- **Pages covered:** 39 guide pages have a file; 32 had real pages loaded and checked. 7 were not audited: 23 Reports, 32 Client portal and 33 Guest links (not crawled), 00 First-time setup (installer, code review only), and 25, 26 and 27 Endpoints, Devices and Patching (the demo has the RMM module switched off, so every page answers "RMM module off"). Page 28 is covered only for its non-RMM pages.
- **Application URLs loaded:** about 230 (agent and administration pages), as administrator; the same 121 agent pages as technician, billing clerk and read-only viewer; 125 administration pages as technician and billing clerk.
- **Findings:** 28 (6 functional, 22 cosmetic, 0 blocker). 20 fixed on the fix branch, 8 open (listed below).
- **The 17 known issues:** 15 fixed or explained, 1 not reproducible (13a), 1 could not be seen (K1, RMM off, already fixed in code).

## Method

1. Fresh demo on beta f7b10d401 (RivetMSP 26.10.53, DB 2.6.149), port 8081.
2. A headless Chromium script logged in as each role and loaded every page, recording HTTP status, raw text (`Array`, `undefined`, `NaN`, PHP warnings, `[object Object]`), pages wider than the window at 1440 px, and status pills wrapped onto two lines. Result: no raw `Array`/`undefined`/warning text on any page in the demo.
3. A second script followed every sidebar link as technician, billing clerk and viewer and compared it with what the server allowed (menu says yes, server says no = finding).
4. Fixes were applied to a scratch copy of the demo on the fix branch and the crawl repeated: 230 pages, none wider than the window except two RMM pages (open, N7), no wrapped pills.
5. Roles: administrator, technician (the demo role), billing clerk (the demo "Accountant" role), read-only viewer (temporary role, every module at level 1, since removed). The two temporary audit users were created in the demo database and removed afterwards.

## What this pass did not cover (be aware before relying on it)

The brief asks for every button, row menu, bulk action, form (valid, empty, invalid), Escape and reload mid-flow, money totals and rounding, phone width, keyboard use, dark mode, date/time zone/currency formats and a pixel comparison with the guide screenshots, for every page and role. **That was not done.** This pass is the page-load, permission and automated-check layer plus the 17 known issues. What is missing and should be the next pass:

- Form and action testing on all pages. Money pages (invoices, quotes, payments, AutoPay, payroll, expenses): totals, rounding, status changes, refund/delete/archive effects were not exercised.
- Client portal user and guest links (no portal user was set up, no guest tokens).
- The RMM and endpoint area (module off in the demo).
- Window sizes other than 1440, keyboard use, dark mode, locale formats.
- Settings: `scan-fields.py` was not run; the ~810 settings were not each toggled to confirm they do something.
- A side-by-side of each guide screenshot against the app. The re-shoot list below is based on what the fixes change, not on a visual diff.
- Viewer role on administration pages (administration is refused for every non-administrator tested).

## Permissions (what the matrix showed)

- Administration pages: administrator only. Technician and billing clerk got 403 on 112 to 114 of 125; the exceptions are include files that answer 200 with "Cannot access this file directly." (N1) and pages that live under `/agent/`.
- Menu vs server, technician: two links shown but refused (Revenues, Trips) - fixed. Billing clerk and viewer: every menu link opened.
- Technician refused (403) on Alerts, Backups, Knowledge base, Network/Firewalls, Accounts, Payments, Expenses, Recurring expenses, Revenues, Trips: consistent with the demo's Technician role.
- Viewer (level 1) refused on Alerts, Backups, Knowledge base, Network: those modules are not among the six module rows in the demo's `modules` table, so the temporary role could not grant them. Not a bug in the app, but it means the viewer role was not tested on those pages.

## The 17 known issues

| # | Disposition |
|---|---|
| 1 | Already fixed in code after 26.10.53; not visible in the demo (RMM off). Confirm with RMM on. |
| 2 | Template list: fixed. Apply Credit: unreleased feature (modal unreachable, handler commented out), intended; decide to finish or delete. |
| 3 | Fixed. |
| 4 | Fixed for every page (CSS). |
| 5 | Fixed (Trash label; row menu follows permission levels). |
| 6 | Fixed. |
| 7 | Fixed. |
| 8 | Fixed (not exercised on screen: no signed worksheet in the demo). |
| 9 | Fixed. |
| 10 | Fixed (module names, Activate on archived users). |
| 11 | "Partially Managed" fixed with DB 2.6.150; "New Service" spacing uncertain. |
| 12 | Fixed; the same defect existed for Trips. |
| 13 | Standards column fixed; Roles hint clipping not reproduced. |
| 14 | Fixed in markup; not re-shot. |
| 15 | Fixed (renamed "Waiting on customer", counts SLA-pausing statuses). |
| 16 | Fixed: both now say hourly (the cron runs hourly). |
| 17 | Installer sidebar and Update page text fixed; "Setup menu" wordmark not found. |

## Open items

K1 (confirm with RMM on), K2b (decision), K13a (not reproduced), K17c (not located), N1, N3, N4, N7. See the page files.

## Guide pages and screenshots to re-shoot (changes made by the fix branch)

| Guide page | Screenshot(s) to re-shoot | Why |
|---|---|---|
| 00 First-time setup | installer sidebar (top-left name) | ITFlow wordmark replaced by the product name |
| 02 Dashboard | any dashboard shot showing the "Waiting on employee" tile | now "Waiting on customer" |
| 04 Client workflows and compliance | compliance overview (Standards column) | full standard names |
| 05 Service desk: tickets | New Ticket, Assignment tab | stray text removed; tickets list if it shows status pills (no more wrapping) |
| 06 Worksheets | signed worksheet, ticket worksheet section | read-only when signed, no delete icon |
| 07 Requests | Requests list, view/convert pop-ups | badge wording "Unverified sender" |
| 09 Projects | project template details | Add Ticket Template button position |
| 11 Assets | Assets list row menu (technician), Asset Trash | row menu levels, Trash column "Client" |
| 14 Credentials | credential History tab | stray text gone |
| 15 Invoices, 16 Contracts | invoices, quotes, contracts lists | pills no longer wrap |
| 16 Contracts | contract template list, New/Edit template type list | filled SLA/rate columns, "Partially Managed", minutes in headers |
| 18 Expenses, revenues, accounts | Finance menu (technician), Accounts | Revenues/Trips menu items hidden without Financial |
| 34 Users, roles, security | role editor (module names), users row menu (archived user) | readable names, no Activate on archived |
| 35 Compliance, 36 System settings | Security card (log retention text), Update page error | wording |
| any page with a pill table | ticket status list, notifications, assets (Deployed), contacts, RMM dashboard tiles | nowrap pills |

## Beyond this audit: work that exists only on the live MSP checkout

Before this audit, MSP UI work had been deployed to the live site (itflow.foleyit.com) that is not in GitHub beta: the Comet "Auto-create tickets" switch gating, merge attribution, CRM pipeline pill colours, styled selects across the RMM pages, Assets list filters, the script picker and the script-page styling. They are preserved on local branch `restore-lost` of the RivetMSP working repo and need a PR; they would also change the guide screenshots for the CRM pipeline, Assets list and the RMM script pages. The network-interface subnet/gateway/DNS work is already on GitHub beta as DB 2.6.148.
