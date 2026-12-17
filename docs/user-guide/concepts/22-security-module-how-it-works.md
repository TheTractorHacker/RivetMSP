# How the Security module works

The Security module connects RivetMSP to the security tools on your clients' computers and keeps a summary of what they report. This page explains the moving parts: the five switches, where a finding comes from, what happens when a technician acts on it, and what runs by itself. The rules that protect it (sealed secrets, TLS, the address guard, approvals, abilities) are in [Security controls overview](21-security-controls-overview.md#the-security-module-and-its-trust-model). The task walk-through is [The Security module](../38-security-module.md).

## In one minute

Rivet orchestrates and records; the tool detects. Wazuh runs on a manager you or your client host. ClamAV runs on each computer and is started by the endpoint agent. Rivet asks, stores a summary in its own database and shows it per client. A technician can then acknowledge or resolve a finding, or ask a computer to scan or quarantine a file. Nothing is copied wholesale: a Wazuh finding is a count with a link to the Wazuh dashboard, and a quarantined file stays on its computer.

Everything is off until an administrator switches it on, and a switch that is off means no menu entry, no page, no scheduled work and no database write for that part.

## How it works

![A flow chart: switches decide whether anything runs, the tools report, Rivet stores a summary, a technician reads it and acts, RivetCore decides each action, and alerts are raised from the stored state](diagrams/d22-security-module-flow.png)

### The same flow as text

1. **Administrator:** Turn on Security, then Provider connections and findings, then Wazuh or ClamAV (Endpoint agent, Security module) → go to step 2.
2. **RivetMSP:** Is the parent switch on, and the tool's own switch too? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing runs: no menu entry, no page, no scheduled work, no database write
4. **Administrator:** Save the client's Wazuh connection (password sealed); enrolled computers need the agent with ClamAV jobs and ClamAV installed → go to step 5.
5. **Tool:** Wazuh manager answers health and counts; ClamAV on the computer answers a signed job at its next check-in (outside service) → go to step 6.
6. **RivetMSP:** Keep health, device state, one summary finding per Wazuh agent and kind, ClamAV findings, quarantine records and job history (stored data) → go to step 7; go to step 11.
7. **Technician:** Read Overview, Findings, Threat detections, Quarantine, Scan history or a computer's Security tab (stored rows, no call to the tool) → go to step 8.
8. **RivetMSP:** Acknowledge, resolve, ignore, quarantine or scan: does RivetCore allow it (switch, device view, client scope, security.manage)? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Refused with a sentence; nothing changes
10. **RivetMSP:** A status changes at once; a scan or quarantine action is queued as a signed job and the record updates when the computer confirms
11. **RivetMSP:** An open high or critical finding, or an unhealthy connection, raises one alert; it resolves when the condition clears

## Details

**The switches nest.** `security_config` is the parent. `security_providers` (connections and findings) needs it. `wazuh` and `clamav` need both. `config_management` needs only the parent. Saving with a parent off turns its children off in the same save, and Core checks the rule again, so the stored value never says "on" under an "off" parent. All five default to off.

**Where findings come from.**

| Source | One finding is | Severity | Kind |
|---|---|---|---|
| Wazuh | One per linked agent and kind: a count such as "2 vulnerabilities (2 high)", "6 failed SCA checks" or "38 files under file integrity monitoring", with the dashboard link. A count of zero produces none. | The worst vulnerability severity; **Medium** for failed checks; **Info** for file integrity | `vulnerability`, `sca`, `fim` |
| ClamAV | One per threat found in a scan, "threat in path" | **High** | `malware` |

A repeated run refreshes the same finding (it is keyed by client, tool and an external id), so counts do not pile up. Wazuh findings carry a computer only when the agent is linked: Rivet links an agent to a computer only when exactly one computer has the same host name.

**What is live and what is stored.** The Overview, Findings, Threat detections, Quarantine and Scan history pages, and the Security tab of a computer, read stored rows. **Managed agents** and **Test connection** call the Wazuh manager at that moment, for one client. Pages therefore load quickly and keep working when a manager is down; the age of a row (**Checked**, **Seen**) tells you how fresh it is.

**ClamAV is a round trip through the agent.** A check, a scan, a quarantine or a restore is a signed job for one computer. It waits until the computer checks in, runs, and returns a report; Rivet applies each report once. A finding is resolved when the computer confirms the quarantine, and a quarantine record changes when the computer confirms a restore, a "not a threat" decision or a delete. An offline computer's job waits and may expire. ClamAV is not real-time protection. Signatures older than 3 days are marked stale.

**What runs by itself.** From the main scheduled job's housekeeping pass, each step does nothing, and queries no security table, while its switch is off:

| Step | How often | Needs |
|---|---|---|
| Apply finished ClamAV reports, queue due ClamAV scans | Every pass | `clamav` |
| Health check of each connection, then the alerter | About every 5 minutes | `security_providers` |
| Wazuh sync: link agents, write the findings summary | About every 15 minutes | `wazuh` |
| Release due scheduled deployments, send and apply configuration jobs | Every pass | `config_management` |
| Drift check of computers with a verified baseline | About every 6 hours | `config_management` |

Slow steps claim their time slot with one database statement, so two cron processes never run the same one. Under load, scans are not queued, and under heavier load nothing runs. A step that fails is logged and the others still run. See [Scheduled jobs and cron](19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job).

**Alerts.** An alert is raised through the same path as RMM alerts, so your channels, tickets and rules apply. Two conditions: an open high or critical finding seen in the last 7 days, and a connection whose stored health is down or degraded. Each condition alerts once per episode; the alert resolves when the finding is resolved or ignored, or the connection is healthy again. An acknowledged finding keeps its alert open. A failure to raise an alert is retried at the next run.

**Who decides.** Pages decide nothing. Every read and write is a call into RivetCore as the signed-in user, which checks the switch, the right to view devices, the client scope and then the ability (`security.view`, `security.manage`, `config.edit`, `config.approve`, `config.deploy`, `wazuh.manager.edit`). See [Permissions: who can do what](02-permissions-who-can-do-what.md).

## Not verified

No real Wazuh manager or ClamAV computer was available to the people who wrote this. The sync, the connection test, scans, quarantine and the agent-side apply of configuration were read from the code. The Security module card in the settings says the same: try one client and one pilot computer first.

## Related

- [The Security module](../38-security-module.md) (task walk-through with screenshots)
- [Security overview](../28c-security-overview.md)
- [Wazuh tab and Security connections](../28d-wazuh-and-security-connections.md)
- [The endpoint agent: enrolling, checking in, jobs and updates](20-endpoint-agent-lifecycle.md)
- [Audit log and its chain](06-audit-log-and-chain.md)
