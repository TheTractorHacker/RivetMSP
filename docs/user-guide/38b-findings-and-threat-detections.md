# Findings and Threat detections

The **Findings** and **Threat detections** tabs of the **Security** menu are where a technician works through what the security tools reported: read it, say who is on it, close it, or move an infected file into quarantine. Rivet does not detect anything itself. Wazuh and ClamAV detect; Rivet stores a summary per client and keeps the status of each finding. This page was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | Sidebar → **Security** → tab **Findings** (`/agent/security_findings.php`) or tab **Threat detections** (`/agent/security_threats.php`). |
| **Who can use it** | Reading needs the permission module **RMM** at **Read** (level 1) or higher. The buttons **Acknowledge**, **Resolve**, **Ignore**, **Reopen** and **Quarantine** need **RMM** at **Write** (level 2) or higher, or an administrator. Without that you see the lists and the console links, and no buttons. You see only the clients you may see. |
| **Turn it on** | An administrator switches on the RMM module, then under **Administration** → **Endpoint agent** → **Security module** the switches **Security** and **Provider connections and findings**. **Wazuh** and **ClamAV** switch on the tools themselves. See the [settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). With a switch off the page says so and shows nothing. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no Wazuh manager and no computer with ClamAV: the findings were stored by a demo seed, and the console addresses on them point at an example host. How the pages behave against live tools was read from the code and not verified. See [Limits in this release](#limits-in-this-release).

## What it's for

- See everything the tools reported for one client in one list, most severe first.
- Show that someone is handling a finding (**Acknowledge**), close it (**Resolve**), or dismiss a false alarm or accepted risk (**Ignore**), and undo that later (**Reopen**).
- Narrow the list to real detections (malware, virus, intrusion) on **Threat detections**.
- Jump from a finding to the tool's own console for the detail.
- Move the file a ClamAV detection names into quarantine, in one click.

## At a glance

| | |
|---|---|
| **One client at a time** | Both tabs show the client chosen in the **Client** list. There is no **All clients** choice here; the [Overview](28c-security-overview.md) is the cross-client page. The page opens on the first client with a security connection. |
| **Order and size** | Most severe first (Critical, High, Medium, Low, Info), then newest first. At most 200 rows are shown; when there are more, the page says "Showing the most severe 200. Narrow the filters to see the rest." |
| **Columns** | **Severity**, **Finding** (title, console link, and the kind in small type, for example `vulnerability` or `malware`), **Device** (links to the computer), **Tool**, **Status**, **Last seen**, and the buttons. |
| **Source of the rows** | The stored summary the Wazuh sync and the ClamAV reports fill. Opening the page makes no call to any tool. |
| **Audit** | A status change is made through RivetCore's technician API as the signed-in user, which checks the client and the permission again and writes an audit entry ("Security finding status changed to ..."). |

## Read the Findings tab

1. Click **Security** in the sidebar, then the tab **Findings**.
2. Choose the client in the **Client** list. The page reloads at once. With only one client visible, the list is replaced by the client's name.
3. Read from the top: the first rows are the most severe and the newest.

![The Findings tab for one client: filters, findings of two tools, the console link and the row buttons](images/security-module/38b-01-findings.png)

*Figure 1 — The **Findings** tab for Granite Peak Manufacturing. (1) **Status** filter. (2) **At least** filter, a minimum severity. (3) **Tool** filter. (4) The small link icon, which opens the finding in the tool's console. (5) The buttons of an open finding. Example data, not a live connection.*

The **Findings** tab shows every kind of finding: vulnerabilities, failed configuration checks (**sca**), file changes (**fim**) and detections. A Wazuh finding is a summary, such as a count with a link to the Wazuh dashboard; open the link for the individual items.

## Filter the list

Pick values and click **Filter**. The filters combine, and **Any** removes a filter.

| Filter | Choices | What it does |
|---|---|---|
| **Status** | **Any**, **Open**, **Acknowledged**, **Resolved**, **Ignored** | Shows findings in that status. With **Any**, the Findings tab shows all four statuses. |
| **At least** | **Any**, **Critical**, **High**, **Medium**, **Low**, **Info** | Shows findings of that severity or worse. |
| **Tool** | **Any**, **Wazuh**, **Clamav** | Shows the findings of one tool. The tool name is shown as stored, so ClamAV appears as **Clamav**. |

The filters are in the address of the page, so a filtered view can be bookmarked or sent to a colleague. After you press a status button the page returns to the same filtered view.

## Handle a finding

A finding has four states. The buttons on a row depend on its state.

| State | Meaning | Buttons on the row |
|---|---|---|
| **Open** | Reported and not dealt with. | **Acknowledge**, **Resolve**, **Ignore** |
| **Acknowledged** | Someone is on it. | **Resolve**, **Ignore** |
| **Resolved** | Dealt with, or the tool stopped reporting it. | **Reopen** |
| **Ignored** | A false alarm or an accepted risk. | **Reopen** |

Each button changes the status at once and shows a message, for example "Finding marked acknowledged." If the finding already had that status (a colleague was faster), the message says "It already had that status." There is no confirmation question and no comment field. Acknowledging does not make the alert quiet: while a high or critical finding is open or acknowledged, its alert stays open, as described in [The Security module](38-security-module.md#alerts).

![The Findings tab filtered to Resolved, with a Reopen button](images/security-module/38b-02-findings-resolved.png)

*Figure 2 — **Status** set to **Resolved**. (1) The **Status** filter. (2) **Reopen**, the only button on a resolved or ignored row. Example data, not a live connection.*

A finding a tool no longer reports is resolved by the next sync. A problem that is reported again after you resolved it starts again as open.

## Read the Threat detections tab

**Threat detections** is the same list narrowed to detections: findings whose kind is **threat**, **malware**, **virus**, **detection** or **intrusion**. Vulnerabilities and configuration findings are left out. The filters and buttons work exactly as on **Findings**, with one difference in what is shown by default: with **Status** on **Any**, resolved and ignored detections are hidden, so the list is the work still to do. Choose **Resolved** or **Ignored** to see those.

![The Threat detections tab for a client whose detections come from Wazuh](images/security-module/38b-03-threats-wazuh.png)

*Figure 3 — **Threat detections** for Lakeview Family Credit Union. (1) The **Status** filter. (2) The severity of the detection. (3) The link to the Wazuh console. Wazuh rows have no **Quarantine** button. Example data, not a live connection.*

The page for an empty list says **No detections** (or **No findings** on the Findings tab) and "Nothing matches. If a tool is connected, results arrive after its next sync." Check the filters first, then the connection on the [Overview](28c-security-overview.md).

## Open the tool's console

When a finding carries a plain `https://` address, a small link icon sits after its title. It opens the finding in the tool's own console in a new browser tab. A finding without an address, or with an address that is not plain `https://`, has no icon. Rivet keeps a summary and this link, not a copy of the tool's data, so use the console for the detail: which CVE, which rule, which files.

## Quarantine a ClamAV detection

On a ClamAV detection, an extra red button **Quarantine** appears next to the status buttons. It is shown only when all of these hold:

- the finding comes from **ClamAV**,
- it names a computer (the **Device** column links to one),
- its status is **Open** or **Acknowledged**,
- you have **RMM** at **Write** or higher.

![The Threat detections tab for a client with a ClamAV detection and the Quarantine button](images/security-module/38b-04-threats-clamav.png)

*Figure 4 — A ClamAV detection. (1) The **Tool** filter. (2) **Quarantine**. Example data, not a live connection.*

1. On the detection's row, click **Quarantine**.
2. Confirm the question "Move the file this finding names into quarantine on the computer? You can restore it later."
3. Rivet shows "Quarantine requested. The computer answers at its next check-in; the finding is resolved when it confirms." The request is a signed job for the endpoint agent.
4. At its next check-in the computer moves the file. When it confirms, the finding becomes **Resolved** and a record appears on the **Quarantine** tab. Until then the finding stays as it was.

The file path never comes from the form. RivetCore takes it from the finding itself, so the button cannot be used to quarantine another file. The file stays on its computer, locked away from running. To put it back, or to mark it as a false alarm or delete it, use the **Quarantine** tab; see [The Security module](38-security-module.md#quarantine). If the computer is offline the job waits for its next check-in and may expire; the finding then stays open and you can click **Quarantine** again.

## Where else findings show up

- The [Overview](28c-security-overview.md) lists **Devices with the most open findings** and **Recent detections**; its links **All findings** and **Threat detections** open these tabs for the same client.
- A computer's own **Security** tab lists its open findings and links to **All findings of this client**.
- High and critical open findings raise an alert through the same path as RMM alerts; see [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md).

## Limits in this release

- One client at a time; there is no all-clients list, no search box, no sorting and no export.
- At most 200 rows, 500 read from RivetCore before the **Tool** and detection filtering. A very long list is narrowed with the filters, not paged.
- There is no note or comment on a finding, no assignment to a person, and no way to change several findings at once. The page does not show who changed a status; that is in the audit trail.
- Only Wazuh and ClamAV exist as tools. In this release only ClamAV reports a detection of its own (kind **malware**, severity **High**); Wazuh findings are summaries.
- **Quarantine** exists only for ClamAV findings. Nothing here isolates a computer or kills a process.
- ClamAV is on-demand, not real-time protection, so a detection appears only after a scan reported it.
- The demo has no live tool, so the quarantine round trip with a real computer was read from the code and not run.

## Tips and good practice

- Work **Threat detections** first, then **Findings** filtered with **At least** set to **High**.
- Use **Acknowledge** so a colleague can see the detection is being handled; use **Ignore** only for a known false alarm.
- Prefer **Quarantine** over deleting by hand; it keeps a record and can be undone.
- Check the finding's console link before you resolve something you cannot explain.
- A resolved finding that comes back is a real signal: **Reopen** is for your own mistakes, a returning problem opens by itself.

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| No **Findings** or **Threat detections** tab | The module is off, or your role lacks **RMM** at **Read**. Check the **Security** and **Provider connections and findings** switches. |
| The tabs show no buttons | Your role has **RMM** below **Write**. Ask an administrator. |
| No **Quarantine** button | The finding is not from ClamAV, has no computer, or is already resolved or ignored. |
| **No detections** but you expect some | **Status** may hide them (resolved and ignored are hidden on **Threat detections** unless chosen), or the finding's kind is not a detection kind. Look on **Findings**. |
| Only the 200 most severe are shown | Narrow with **Status**, **At least** and **Tool**. |
| The link icon is missing | The tool gave no plain `https://` address for that finding. |
| Quarantine was requested but the finding is still open | The computer has not checked in yet, or the job expired. Click **Quarantine** again after it is online. |

## Related guides

- [The Security module](38-security-module.md)
- [Security overview](28c-security-overview.md)
- [Wazuh tab and Security connections](28d-wazuh-and-security-connections.md)
- [How the Security module works](concepts/22-security-module-how-it-works.md)
- [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model)
- [Endpoints and RMM settings reference: Security module tab](reference/08-endpoints-and-rmm-b.md#security-module-tab)
- [Users, roles and security](34-users-roles-security.md)
