# Mail intake and sending

Guide page: `docs/user-guide/30-mail-intake-and-sending.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/admin/mailbox.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_mail.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_mail_templates.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/mail_queue.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/email_log.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

No findings beyond the global ones in [README.md](README.md) for the pages and roles listed above.

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
