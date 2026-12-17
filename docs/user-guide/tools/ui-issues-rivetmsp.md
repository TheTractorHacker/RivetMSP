# RivetMSP UI issues found while documenting beta 26.10.53

Found by the writers who re-shot the user guide against the demo (beta 26.10.53, DB 2.6.151 (audit run on 2.6.149)), and by reading the code behind each page.
Nothing here was fixed; the app code was not changed. Severity: **functional** = something does not work or is wrong; **cosmetic** = layout, wording or label.

"Seen" means the writer saw it in the demo. "Code" means it was read in the code and not reproduced.

| # | Severity | Where | Problem | Evidence |
|---|---|---|---|---|
| 1 | functional | Hypervisor host page | Prints "Nodes: Array, Array" and shows the Last backup cell as escaped `<time>` markup. | Seen |
| 2 | functional | Contracts: template list; Apply Credit pop-up | The template list shows blank SLA and hourly-rate columns (wrong column names; PHP warnings in the server log). The Apply Credit pop-up is unreachable and broken (field name mismatch, undefined variable). | Code |
| 3 | functional | `agent/accounts.php:103` | Uses the removed `$config_stripe_account` and logs a PHP warning whenever an account has a zero balance. | Code |
| 4 | cosmetic | Mail queue and other lists | The status badges "Queued" and "Enabled" wrap onto two lines ("Queue d", "Enable d") at 1440 to 1500 px. | Seen |
| 5 | cosmetic | Asset Trash; Assets list | The Trash page labels the client column "Department". The Assets list row menu shows Archive, Restore and Move to Trash to administrators only, while the Manage and bulk menus follow the permission levels. | Seen + code |
| 6 | cosmetic | Credential, History tab | Stray text `hidden">hidden` on Password rows. | Seen |
| 7 | cosmetic | New Ticket, Assignment tab | Stray text "To-do: project, etc.". | Seen |
| 8 | functional | Ticket worksheet, signed by the customer | Save, Finalize and the bin are still shown and are refused only on click. Unfinalize is a silent no-op. | Seen |
| 9 | cosmetic | Requests (sender verification) | The badge reads "Unverified sender" in the list but "Not verified" in the pop-ups. | Seen |
| 10 | cosmetic | Roles; Users | The role editor rows show raw module names (Kb, Rmm, Rmm_scripts, Rmm_remote_connect, Rmm_alerts). Archived users show both Activate and Restore, and Activate leaves them archived. | Seen |
| 11 | cosmetic | Contract type list; Services | The misspelling "Partialy Managed". The "New Service" button label is missing a space. | Seen |
| 12 | cosmetic | Finance menu, Revenues | The Revenues link shows with Sales access, but the page needs Financial. | Code |
| 13 | cosmetic | Contacts New modal; Client compliance | The Roles hint text is clipped. The compliance overview Standards column shows only the first word of each name ("ISO/IEC", "NIST"). | Seen |
| 14 | cosmetic | Project template details page | The "Add Ticket Template" button overlaps the sidebar edge. | Seen |
| 15 | cosmetic | Dashboard widget "Waiting on employee" | RivetIT wording in the MSP product; it counts a status a fresh install does not have, so it always shows 0. | Seen |
| 16 | cosmetic | Compliance page and Security card | The Compliance page says the retention cleanup runs hourly; the Security card says nightly. | Seen |
| 17 | cosmetic | Setup menu, installer sidebar, Update page | The Setup menu and the installer sidebar still show the ITFlow wordmark. The Update page error text still says "Forum". | Seen |

## Where the user guide documents each one

The guide describes the current behaviour as a **Note** where a reader would hit it: chapters 11 (assets), 15 to 20 (billing and money), 26 to 28 (endpoints), 34 (users and roles), 36 (system settings) and the settings reference chapters 01, 04, 08, 10 and 11.
