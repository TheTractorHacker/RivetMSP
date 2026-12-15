# Alerts, backups, network and RivetPanel

Guide page: `docs/user-guide/28-alerts-backups-network-panel.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/alerts.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/backups.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_alerts.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_agent_alerts.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_escalations.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_logs.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_log_rules.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_maintenance.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_hypervisors.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_hypervisor_host.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_hypervisor_vm.php` | 403 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/panel_deploy.php` | 200 | 200 | 200 | 200 | clean | after fixes: clean |
| `/admin/comet_status.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_comet.php` | 200 | 403 | 403 | - | clean | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| K1 | admin | Open a hypervisor host page | Node names and a readable Last backup time | Reported: "Nodes: Array, Array" and escaped `<time>` markup. In the current code the node list and time cells already render correctly (`includes/rmm_hypervisor_ui.php` lines 290 and 394); the demo has the RMM module off so it could not be seen on screen | functional | not reproduced (module off) | Already fixed in code after 26.10.53; confirm on a demo with RMM on |

## Not covered on this page

Hypervisor pages are behind the RMM module (off in the demo), so known issue 1 could not be reproduced visually. Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
