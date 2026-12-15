# Client workflows and client compliance

Guide page: `docs/user-guide/04-client-workflows-and-compliance-per-client.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/client_compliance.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/compliance_clients.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/agent/client_compliance_report.php` | 404 | 404 | 404 | 404 | clean | after fixes: clean |
| `/admin/onboarding_templates.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/onboarding_template_details.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K13b | admin | Compliance overview, Standards column | Full standard names | Only the first word showed ("ISO/IEC", "NIST") | cosmetic | - | Fixed (branch fix/ui-audit-2026-12): ISO 27001, SOC 2, PCI DSS, HIPAA, NIST 800-171 |

## Not covered on this page

Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
