# Endpoints overview

Guide page: `docs/user-guide/25-endpoints-rmm-overview.md` (branch `claude/user-guide-2026-11`). Audited against the RivetMSP demo on beta 26.10.53, DB 2.6.149, 2026-12-15.

**Roles tested:** administrator (alex.morgan), technician (priya.nair), billing clerk (the demo "Accountant" role), read-only viewer (a temporary role with every module at level 1). Client portal user and guest link: not part of this page.

## Pages loaded, status by role

Status is the HTTP status of the page for that role (200 = opens, 403 = refused). "Page checks" are automated: raw text such as Array, undefined, NaN, PHP warnings, `[object Object]`; horizontal overflow at 1440 px; status pills wrapped onto two lines.

| Page | Admin | Tech | Billing | Viewer | Page checks (current beta) | Page checks (with the audit fixes) |
|---|---|---|---|---|---|---|
| `/agent/rmm_dashboard.php` | 200 | 403 | 403 | 403 | pills wrapped: 0 need reboot, 0 pressured, 0 maintenance | after fixes: clean |
| `/agent/rmm_fleet.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_assets.php` | 200 | 403 | 403 | 403 | page wider than window 1445>1440 | after fixes: page wider than window 1445>1440 |
| `/agent/rmm_asset.php` | 200 | 403 | 403 | 403 | page wider than window 1445>1440 | after fixes: page wider than window 1445>1440 |
| `/agent/rmm_add_device.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/agent/rmm_agent_device.php` | 200 | 403 | 403 | 403 | clean | after fixes: clean |
| `/admin/settings_rmm.php` | 200 | 403 | 403 | - | clean | after fixes: clean |
| `/admin/settings_endpoint_agent.php` | 200 | 403 | 403 | - | pills wrapped: Off, Online, Offline | after fixes: clean |
| `/admin/rmm_mesh_wizard.php` | 200 | 403 | 403 | - | pills wrapped: 0 of 5 steps done, To do, not saved | after fixes: clean |

## Findings

| ID | Role | Action | Expected | Actual | Severity | Screenshot | Fix status |
|---|---|---|---|---|---|---|---|
| N3 | admin, technician | Open any RMM page with the module off | Clear message | Page answers HTTP 403 with a faint, low-contrast box "RMM module off" and no link to the setting | cosmetic | img/rmm403.png | Open |
| N7 | admin | RMM Assets and RMM device page at 1440 px | No horizontal scroll | Page is 5 px wider than the window (1445 > 1440) | cosmetic | - | Open |

## Not covered on this page

The RMM module is OFF in the demo, so every endpoint page answers 403 "RMM module off". The real endpoint screens were not audited. Re-run with the module switched on. Buttons, forms (valid, empty and invalid input), pop-ups, narrow windows, keyboard use and dark mode were NOT exercised on this page in this pass. Only the page loads, the role matrix and the automated page checks above were. See README.md, section "What this pass did not cover".

## Guide screenshots to re-shoot

None from the fixes in this pass.
