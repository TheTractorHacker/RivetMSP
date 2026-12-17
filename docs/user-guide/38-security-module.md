# The Security module

The Security module lets RivetMSP watch, and in a few cases act on, the security tools on your clients' computers: **Wazuh** (one manager per client) and **ClamAV** (virus scans through the endpoint agent). Rivet does not replace either tool and does not detect anything itself. The tool detects, and Rivet stores a summary, shows it per client and lets a technician acknowledge, resolve, scan or quarantine. This page is the end-to-end walk-through: turn it on, connect a client, read the results, handle a detection and manage a tool's configuration. The pages for single tabs are linked from each section; the ClamAV and Quarantine tabs have their own page, [ClamAV scans and Quarantine](38c-clamav-scans-and-quarantine.md).

| | |
|---|---|
| **Where to find it** | Sidebar → **Security**, a page with the tabs **Overview**, **Managed agents**, **Wazuh**, **ClamAV**, **Threat detections**, **Quarantine**, **Scan history** and **Findings**. The switches and the Wazuh connection form are under **Administration** → **Settings** → **Endpoint agent** → tab **Security module**. Configuration management is **Administration** → **Configuration** (administrators and managers only). |
| **Who can use it** | Reading needs the permission module **RMM** at **Read** or higher. Acknowledging or resolving a finding, scanning and quarantine need **RMM** at **Write** or higher, or an administrator. Saving a connection, creating Wazuh groups and the switches are for administrators. Every action is checked again, per client, by RivetCore. The full table is in [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model). |
| **Turn it on** | **Administration** → **Settings** → **Endpoint agent** → **Security module**. There are five switches and all five are **off** by default. With them off there is no menu entry, page, scheduled work or database write. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no Wazuh manager and no computer with ClamAV: the numbers, findings, quarantine records and scan history on the screens were stored by a demo seed, and the **Managed agents** tab shows what it shows when a manager cannot be reached. How RivetMSP behaves against a live Wazuh manager or a real ClamAV computer was read from the code and has not been verified. See [Limits in this release](#limits-in-this-release).

## What it's for

- See on one screen whether each client's security tools are connected and healthy, how many computers report, and how many serious findings are open.
- Keep one list of findings per client, with who dealt with each and when.
- Start a ClamAV status check or scan on a computer, and move a file a scan found into quarantine, restore it, mark it as not a threat or delete it.
- See a computer's security tools and open findings on its own page.
- Author, approve and roll out the settings of a security tool as numbered revisions, with a drift check (an optional part; it has its own switch).

## At a glance

| | |
|---|---|
| **Five switches** | **Security** (`security_config`, the parent), **Provider connections and findings** (`security_providers`), **Wazuh** (`wazuh`), **ClamAV** (`clamav`) and **Configuration management** (`config_management`). A child has no effect while its parent is off; **Wazuh** and **ClamAV** also need **Provider connections and findings**. |
| **What is stored** | Health of each connection, what each tool last reported per computer, findings, quarantine records and ClamAV job history. Rivet keeps a summary and a link, not a copy of the tool's data. |
| **What reads a tool live** | Only **Managed agents** (it asks the client's Wazuh manager for its agents and groups) and the **Test connection** button. Every other page reads the stored rows. |
| **Actions** | Finding status (**Acknowledge**, **Resolve**, **Ignore**, **Reopen**), ClamAV **Check now**, **Scan...**, **Quarantine**, **Restore**, **Not a threat**, **Delete**, Wazuh **Link agents to computers**, group creation and assignment. |
| **Audit** | Connection changes and the configuration approval steps are written to the audit trail. |

## Turn the module on

1. Sign in as an administrator and open **Administration** → **Settings** → **Endpoint agent**. The built-in endpoint agent (RMM) must be on; see [Endpoints and RMM: overview](25-endpoints-rmm-overview.md).
2. Open the tab **Security module**.
3. Switch on **Security**, then **Provider connections and findings**, then the tool or tools you use: **Wazuh**, **ClamAV**. Switch on **Configuration management** only if you plan to manage a tool's settings from here.
4. Click **Save Security module settings**. Turning a parent off turns its children off in the same save.

![The Security module card with the five switches, the save button and the Security connections button](images/security-module/38-01-switches.png)

*Figure 1 — The **Security module** card. (1) **Security**. (2) **Provider connections and findings**. (3) **Wazuh**. (4) **ClamAV**. (5) **Configuration management**. (6) **Save Security module settings**. (7) **Security connections (Wazuh)**, which stays greyed out until the first three switches are on. Every box is explained in the [settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab).*

Each switch has a cost. **Provider connections and findings** adds a health check of each connection and a pass over findings about every five minutes, and keeps findings and device state in the database. The ClamAV and Wazuh switches add their own scheduled work, and **Configuration management** adds a drift check every six hours. All of it runs from the scheduled job described in [Scheduled jobs and cron](concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job), so that job must be running.

## Connect a client to Wazuh

Each client brings its own Wazuh manager. An administrator stores its address and an API account per client under **Security connections (Wazuh)**: the Manager API address (`https://`, usually port 55000), the API user and password, optionally the Indexer, a pinned CA certificate and the internal networks the manager may live in. The password is stored sealed and is never shown again. **Test connection** asks the manager for its health. Every field, the address rules and who may change the networks are in [Wazuh tab and Security connections](28d-wazuh-and-security-connections.md).

What Wazuh delivers is a summary. About every 15 minutes Rivet links each Wazuh agent to a computer **only when exactly one computer has the same host name** (it never creates a computer and never guesses), and writes at most one finding per linked agent and kind: **vulnerability**, **sca** (failed configuration checks) or **fim** (files under file integrity monitoring). A finding is a count and a link to the Wazuh dashboard, for example "6 failed SCA checks (Wazuh agent 003)". A finding the next pass no longer reports is resolved, but only after a pass in which the manager answered healthy and the Indexer query worked.

## Read the Overview

The **Overview** tab is the first thing to open. Choose a client (or **All clients**) and read the five tiles: **Connections healthy**, **Devices covered**, **Critical findings**, **Open findings** and **Stale signatures**. Below them are the **Connections**, **Devices with the most open findings**, **Recent detections** and **Out-of-date signatures and rules** lists. It makes no call to any tool, so it loads quickly and works while a manager is down.

![The Security overview for one client with the tab bar, client list and the five tiles](images/security-module/38-02-overview.png)

*Figure 2 — The **Overview** for Granite Peak Manufacturing. (1) The tab bar, which starts on **Overview**. (2) The **Client** list. (3) The five tiles. A signature counts as stale after 3 days and a rule set after 7. Example data, not a live connection.*

The tiles and lists are explained in [Security overview](28c-security-overview.md).

## Handle a finding

The **Findings** tab lists everything the tools reported for one client: vulnerabilities, configuration problems, file changes and detections. Filter by **Status**, by **At least** a severity and by **Tool**; the page shows the 200 most severe, newest first. Each row has a link to the tool's own console when the finding carries a plain `https://` address.

A finding has four states:

| State | Meaning | Buttons on the row |
|---|---|---|
| **Open** | Reported and not dealt with. | **Acknowledge**, **Resolve**, **Ignore** |
| **Acknowledged** | Someone is on it. An acknowledged high or critical finding keeps its alert open. | **Resolve**, **Ignore** |
| **Resolved** | Dealt with, or the tool stopped reporting it. | **Reopen** |
| **Ignored** | A false alarm or an accepted risk. | **Reopen** |

The buttons need RMM at **Write** or higher. A reopened or newly reported problem starts again as open.

### Threat detections

The **Threat detections** tab is the same list narrowed to detections: findings of kind threat, malware, virus, detection or intrusion. It hides resolved and ignored ones unless you pick a **Status**. In this release only ClamAV reports a detection of its own (kind **malware**, severity **High**); the Wazuh summary findings are counts.

![The Threat detections tab with the filters and a ClamAV detection](images/security-module/38-05-threats.png)

*Figure 3 — **Threat detections**. (1) The **Status** filter. (2) The status of the detection. (3) **Quarantine**, offered on an open or acknowledged ClamAV finding that names a computer. Example data, not a live connection.*

## Scan a computer with ClamAV

ClamAV stays a separate program on each computer. Rivet starts it through the endpoint agent, reads what it finds and, when a person asks, moves one file into quarantine. It is **not** real-time protection. A check or a scan is a signed job: the computer answers at its next check-in, so a result is not immediate. The computer needs an agent built with ClamAV support, ClamAV installed, and the **Jobs** switch on.

The **ClamAV** tab lists the client's enrolled computers with the installed version, the state (**Healthy**, **Degraded**, **Down**, or **Not checked yet**), how old the signatures are and when the computer last reported.

![The ClamAV tab with one row per computer and the Check now and Scan buttons](images/security-module/38-04-clamav.png)

*Figure 4 — The **ClamAV** tab. (1) **Stale**, shown when the signatures are more than 3 days old. (2) **Check now**, which asks the computer for its ClamAV version and signatures. (3) **Scan...**, which opens a small form. Example data, not a live connection.*

To scan:

1. On the computer's row, click **Scan...**.
2. Enter one full folder path per line, for example `C:\Users` (up to 20 folders, 1,024 characters in all). Leave **Include subfolders** ticked to go into them.
3. Click **Start scan**. A scan moves and deletes nothing.
4. If a job for that computer is already waiting, Rivet says so instead of queuing a second. Read the result later under **Scan history** and **Threat detections**.

### Quarantine

On an open ClamAV detection, **Quarantine** asks the computer to move the file the finding names into quarantine. The path never comes from the form: RivetCore takes it from the finding itself. The finding is resolved when the computer confirms. The file stays on its computer, locked away from running; Rivet keeps only a record on the **Quarantine** tab.

![The Quarantine tab with a file in quarantine and a file marked as not a threat](images/security-module/38-06-quarantine.png)

*Figure 5 — **Quarantine**. (1) The **Status** filter: **In quarantine**, **Restored**, **Not a threat**, **Deleted**. (2) **Restore** puts the file back where it was. (3) **Not a threat** restores it and records that ClamAV was wrong. (4) **Delete** removes it from the computer for good. Each button asks for confirmation. Example data, not a live connection.*

Restore, **Not a threat** and **Delete** are signed jobs too: the record changes when the computer confirms, at its next check-in.

### Scan history

**Scan history** lists every ClamAV request sent to the client's computers, newest first: scans, status checks and quarantine jobs, with who or what started each (**Manual** or **Scheduled**), how it ended and, for a scan, how many files were scanned and how many were infected. File and threat names are on **Threat detections** and **Quarantine**.

![The Scan history tab with the Kind and Result filters](images/security-module/38-07-scan-history.png)

*Figure 6 — **Scan history**. (1) **Kind**: **Scan**, **Status check** or **Quarantine**. (2) **Result**: **Queued**, **Running**, **Succeeded**, **Failed**, **Timed out**, **Cancelled**, **Expired** or **Refused**. (3) **Files**, with the infected count in red. Example data, not a live connection.*

The history shows 50 rows at a time; use **Newer** and **Older** to page. The full walk-through is [Scan history](38d-scan-history.md).

## Look at the managed Wazuh agents

The **Managed agents** tab asks the client's Wazuh manager, live, for its agents and groups and shows each agent's status, address, version, groups and the computer it is linked to. An administrator can click **Link agents to computers** (match by host name; nothing is created), create a Wazuh group and add a computer's agent to a group. Group changes change the Wazuh manager itself, so they are limited to administrators. The full walk-through is [Managed agents (Wazuh)](28e-managed-agents.md).

![The Managed agents tab when the manager cannot be reached](images/security-module/38-03-managed-agents.png)

*Figure 7 — **Managed agents** in the demo. (1) The notice shown when the manager cannot be reached: here the demo address is not an allowed public address. With a reachable manager the page lists agents and groups instead. Example data, not a live connection.*

## See a computer's own security status

A read-only **Security** tab appears on a computer's page (the RMM panel on its asset) while **Security** is on and you may see the computer. It lists the tools that report for it, with version, health and age, and up to 25 open findings, most severe first, with a link to all findings of the client.

![The Security tab of a computer with ClamAV and Wazuh rows and two open findings](images/security-module/38-08-device-security.png)

*Figure 8 — The **Security** tab of SRV-GPM-DC01. (1) The tab. (2) The tools table: ClamAV healthy, Wazuh **Degraded** and rules 5 days old. (3) **All findings of this client**. Example data, not a live connection.*

More on the computer page is in [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md#the-security-tab).

## Alerts

With **Provider connections and findings** on, two conditions raise an alert through the same path as RMM alerts (so your notification channels, tickets and rules apply): an **open** finding of severity high or critical that was seen in the last 7 days, and a connection whose stored health is **Down** or **Degraded**. Each condition alerts once while it holds and resolves when it clears. If it comes back, it opens a new alert. See [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md) and [Webhooks, event rules and jobs](30b-webhooks-event-rules-and-jobs.md).

## Manage a tool's configuration (optional)

Switch on **Configuration management** to keep a security tool's settings as reviewed, numbered revisions instead of editing them on each computer. It adds **Administration** → **Configuration** with six tabs, for administrators and for managers (a role with RMM Scripts level 3 while the level 3 switch is on). Technicians and viewers are refused. The full walk-through, with the approval rule, deployments and drift, is [Configuration management](38e-configuration-management.md).

| Tab | What it is for |
|---|---|
| **Profiles and templates** | A profile is one tool's configuration for one client, written as JSON (ClamAV settings look like `{"clamd.MaxThreads": 8}`). Passwords never go in a profile. |
| **Editor** | Edit the draft, **Save draft**, **Validate**, then **Publish revision**. Validate and Publish use the saved draft, so save first. |
| **Revisions** | Published revisions never change. Each shows who published it, a fingerprint and its approval state. |
| **Pending approvals** | A manager's revision waits for a super administrator or another manager to **Approve** or **Reject** it, with an optional reason. Nobody decides their own change. An administrator's revision needs no approval. Technicians cannot publish a revision from these pages. |
| **Deployments** | Send one approved revision to chosen computers. Tick **Test first** on some computers to send to them first and wait until you click **Promote to the rest**. A deployment can be started, cancelled, retried per computer and rolled back per computer. Creating a draft deployment sends nothing; **Start** does. |
| **Drift** | A computer drifts when the configuration it reports differs from the revision deployed to it. **Accept** keeps the change; **Ignore** leaves it. The next deployment puts the approved revision back. |

![The Profiles and templates tab with one validated ClamAV profile and the New profile form](images/security-module/38-09-profiles.png)

*Figure 9 — **Profiles and templates**. (1) The state of the profile (**Draft**, **Validated**, **Published**). (2) **Edit**. (3) The **Tool** list in the **New profile** form, which lists the tools whose switch is on. Example data, not a live connection.*

![The profile editor with the settings text, Save draft, Validate and Publish revision](images/security-module/38-10-editor.png)

*Figure 10 — The **Editor**. (1) The settings text. (2) **Save draft**. (3) **Validate**. (4) **Publish revision**. Nothing reaches a computer until a revision is approved and deployed. Example data, not a live connection.*

Who may do what: authoring needs the **Scripts** permission at level 2 or higher, deploying needs level 3, and approving is for administrators plus level 3 only while "RMM scripts level 3 users may approve" is on. See [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model).

## Limits in this release

- Wazuh and ClamAV were not run against a real manager or a real computer here. The Wazuh connection test, the sync, scans, quarantine and the agent-side apply of configuration were read from the code. The settings page itself says the same for each switch.
- The Wazuh tab is read-only. A Wazuh finding is a count with a link, not a list of individual vulnerabilities; open the link for the detail.
- ClamAV is on-demand. RivetCore can run scans on a schedule, but RivetMSP has no screen to create a schedule yet; scans on a schedule only show up in **Scan history** with the source **Scheduled** if they exist.
- Only Wazuh and ClamAV exist as tools. The tab names (**Threat detections**, **Findings**) do not mean other products are supported.
- The signature and rule age thresholds (3 and 7 days) are fixed.
- A job to a computer that is offline waits for its next check-in and may expire.

## Tips and good practice

- Start with one pilot client and one pilot computer before you switch it on for everyone.
- Fix **Down** and **Degraded** connections first: every number below them may be out of date.
- A low **Devices covered** percentage usually means agents are missing, not that the computers are safe.
- Use **Acknowledge** so a colleague can see the detection is being handled, and **Ignore** only for a known false alarm.
- Prefer **Not a threat** over **Restore** when ClamAV was wrong, so the decision is recorded.
- Name Wazuh agents after the computers' host names; Rivet links by exact host name only.
- Keep configuration profiles free of passwords and publish small revisions.

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| No **Security** entry in the sidebar | The module is off, or your role lacks **RMM** at **Read**. Check the **Security** switch. |
| A page says a switch is off | The notice names it and where to turn it on. |
| **Security connections (Wazuh)** is greyed out | **Security**, **Provider connections and findings** and **Wazuh** must all be on. |
| "Connections are stored sealed, and this install has no encryption key file yet" | Wazuh cannot be connected until an administrator creates the key file under **Administration** → **Security** → **Encryption keys**. |
| **Managed agents** says the Wazuh address is not allowed | The address must be `https://` and resolve to a permitted address; an internal manager needs its network under **Internal networks**. Loopback, link-local and cloud metadata addresses are never allowed. |
| A scan or check never answers | The computer answers at its next check-in. Check it is online, the **Jobs** switch is on and the agent has ClamAV support. |
| **Not checked yet** on a computer | No ClamAV state has been reported yet. Click **Check now** and wait for the next check-in. |
| "Security data is not available" | Run **Update Database**; the Security tables come from RivetCore migrations 0066 to 0072. |
| An agent shows **Not linked** | Zero or several computers have the agent's host name. Rename one so exactly one matches, then **Link agents to computers**. |

## Related guides

- [Configuration management](38e-configuration-management.md)
- [Security overview](28c-security-overview.md)
- [Wazuh tab and Security connections](28d-wazuh-and-security-connections.md)
- [Managed agents (Wazuh)](28e-managed-agents.md)
- [How the Security module works](concepts/22-security-module-how-it-works.md)
- [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model)
- [Endpoints and RMM settings reference: Security module tab](reference/08-endpoints-and-rmm-b.md#security-module-tab)
- [Endpoints and RMM: overview](25-endpoints-rmm-overview.md)
- [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md)
- [Users, roles and security](34-users-roles-security.md)
