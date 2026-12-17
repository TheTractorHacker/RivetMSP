# ClamAV scans and Quarantine

The **ClamAV** and **Quarantine** tabs of the **Security** menu are where a technician asks a client's computer to check its virus scanner, scans folders on demand, and then decides what happens to a file ClamAV flagged: put it back, record that the scanner was wrong, or delete it. ClamAV stays a separate program on each computer. Rivet starts it through the endpoint agent, reads what it reports and keeps a record; it is **not** real-time protection. This page was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | Sidebar → **Security** → tab **ClamAV** (`/agent/security_clamav.php`) or tab **Quarantine** (`/agent/security_quarantine.php`). |
| **Who can use it** | Reading needs the permission module **RMM** at **Read** (level 1) or higher. **Scan...**, **Restore**, **Not a threat** and **Delete** are shown only to people with **RMM** at **Write** (level 2) or higher, or an administrator. **Check now** is shown to everyone who can open the tab. RivetCore checks the client and the permission again on every request. You see only the clients you may see. |
| **Turn it on** | An administrator needs three things. In **Administration** → **Settings** → **Endpoint agent** → **Security module**, switch on **Security**, **Provider connections and findings** and **ClamAV**. The **Jobs** switch of the endpoint agent must be on, because every check, scan and quarantine action is a job. The computer needs an agent built with ClamAV support and ClamAV installed. See the [settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). With a switch off the page says so and shows nothing. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no computer with ClamAV: the versions, signature ages and quarantine records were stored by a demo seed. **This feature has not been run on a real machine.** What the buttons do was read from the code, and the settings page itself carries the same warning, so try it on one pilot computer first. See [Limits in this release](#limits-in-this-release).

## What it's for

- See, per client, which computers report a ClamAV version, whether the scanner is healthy and how old its signatures are.
- Ask one computer to report its ClamAV version and signatures again (**Check now**).
- Scan named folders on one computer, now.
- Restore a quarantined file, mark it as a false alarm, or delete it for good, with a record of who did what.

## At a glance

| | |
|---|---|
| **One client at a time** | Both tabs show the client in the **Client** list. With only one client visible the list is replaced by its name. |
| **Everything is a signed job** | A check, a scan, **Restore**, **Not a threat** and **Delete** are signed jobs for the endpoint agent. The computer answers at its **next check-in**, so nothing is immediate and a computer that is off waits (the job may expire). |
| **One job at a time** | If a job of the same kind is already waiting for that computer, Rivet says "A job for this computer is already waiting. Its answer arrives at the next check-in." and queues no second one. |
| **Where results show** | The ClamAV tab updates its columns. A scan that finds something adds a finding under **Threat detections** (kind **malware**, severity **High**). Every request and how it ended is on **Scan history**. See [Findings and Threat detections](38b-findings-and-threat-detections.md). |
| **The file never reaches Rivet** | A quarantined file stays on its computer, locked away from running. Rivet keeps only a record: threat name, original path, size and status. |
| **Audit** | The actions are made through RivetCore's technician API as the signed-in user, which checks the switch, the client and the permission again. |

## Read the ClamAV tab

1. Click **Security** in the sidebar, then **ClamAV**.
2. Choose the client in the **Client** list.
3. Read one row per enrolled computer. Computers that were revoked or retired are not listed; the tab shows at most 200 and says so when there are more.

![The ClamAV tab with one row per computer, a Stale signature warning and the Check now and Scan buttons](images/security-module/38c-01-clamav-tab.png)

*Figure 1 — The **ClamAV** tab for Granite Peak Manufacturing. (1) The **Client** list. (2) **Stale**, shown beside signatures older than 3 days. (3) **Check now**. (4) **Scan...**. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **Computer** | The host name, linked to the computer's page when it has an asset, and its operating system. |
| **ClamAV** | The installed ClamAV version, **Not installed** when the computer reported none, or a dash when it has not reported yet. |
| **State** | **Healthy**, **Degraded** or **Down** as the computer last reported the scanner service, or **Not checked yet** when nothing has been reported. |
| **Signatures** | How old the virus signatures are, for example "5 h old" or "6 d old". Older than **3 days** adds a **Stale** badge. The 3-day limit is fixed. |
| **Last reported** | When the computer last sent ClamAV state, in UTC, shown as a relative time. |

A computer that shows **Not checked yet** has never answered a ClamAV job. Press **Check now** on it, or wait for a scan, to fill the row.

## Check a computer now

**Check now** asks the computer what ClamAV version and signatures it has. It reads only; nothing is scanned, moved or deleted.

1. On the computer's row, click **Check now**.
2. Rivet answers "Requested. The computer answers at its next check-in." and shows the page again.
3. After the next check-in, reload the tab. **ClamAV**, **State**, **Signatures** and **Last reported** are filled in, and the request appears on [Scan history](38-security-module.md#scan-history) as a **Status check**.

## Scan folders on a computer

![The Scan form open under a computer's row, with the folders box, Include subfolders and Start scan](images/security-module/38c-02-scan-form.png)

*Figure 2 — The **Scan...** form. (1) **Folders to scan**, one full path per line. (2) **Include subfolders**, ticked by default. (3) **Start scan**. The form is drawn in full here; in the product the edge of the list can cut it off (see [Limits](#limits-in-this-release)). Example data, not a live connection.*

1. On the computer's row, click **Scan...**. A small form opens.
2. Type one **full folder path** per line, for example `C:\Users` on Windows or `/home` on Linux. The box shows the example for that computer's operating system. Rivet takes at most **20** folders and **1,024** characters in all.
3. Leave **Include subfolders** ticked to go into the folders below, or clear it to scan only the files directly in each folder.
4. Click **Start scan**. The form says "Nothing is moved or deleted by a scan."

Paths must be absolute and clean: a drive letter or a leading `/`, no `.` or `..` parts, and no doubled or trailing separators. A path the agent will not accept is refused with a message that names the rule. The scan is limited to 200 findings and 60 minutes by default.

When the computer has run the scan, read the outcome on **Scan history** (files scanned, files infected, how it ended) and the detections on **Threat detections**. A scan never quarantines anything by itself; quarantining is a separate step, see [Findings and Threat detections](38b-findings-and-threat-detections.md#quarantine-a-clamav-detection).

## Work the Quarantine tab

A file reaches quarantine when someone clicks **Quarantine** on a ClamAV detection. The tab lists those records for the chosen client, newest first (at most 200).

![The Quarantine tab with a file in quarantine and a file marked as not a threat](images/security-module/38c-03-quarantine.png)

*Figure 3 — **Quarantine**. (1) The **Status** filter. (2) The status of a record. (3) **Restore**. (4) **Not a threat**. (5) **Delete**. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **Threat** | The name ClamAV gave the file, for example `Win.Trojan.Agent-9981`. |
| **File** | The full path the file had before it was moved. |
| **Computer** | The computer that holds it, linked to its page. |
| **Size** | The size in KB. |
| **Status** | **In quarantine**, **Restored**, **Not a threat** or **Deleted**. |
| **Since** | When it was quarantined. |

Choose a **Status** and click **Filter** to narrow the list; **Any** shows all four.

### What each button does

The buttons appear only on a record whose status is **In quarantine**, and only to people with RMM at Write or higher. Each asks for confirmation first.

| Button | What it asks the computer to do | The record becomes |
|---|---|---|
| **Restore** | Put the file back where it was. It can run again. | **Restored** |
| **Not a threat** | Restore the file, and record that ClamAV was wrong about it. | **Not a threat** |
| **Delete** | Delete the file from the computer for good. This cannot be undone. | **Deleted** |

![The question Delete asks before it queues the job](images/security-module/38c-04-delete-question.png)

*Figure 4 — The confirmation for **Delete**: "Delete this file from the computer for good? This cannot be undone." Nothing is queued until you click **Confirm**. Example data, not a live connection.*

The record does **not** change when you click. The button queues a signed job, Rivet says "Requested. The computer answers at its next check-in.", and the status changes only when the computer confirms at its next check-in. Until then the file is still **In quarantine** and the buttons are still there; if a job is already waiting you get the "already waiting" message instead of a second one.

Prefer **Not a threat** over **Restore** when the scanner was wrong, so the decision is recorded. Use **Delete** only when you are sure; there is no copy on the server to get back.

## Tips and good practice

- Try one pilot computer first. The feature has not been run on a real machine.
- Press **Check now** after installing ClamAV, to confirm the version and signatures before you rely on a scan.
- Treat **Stale** as a task: the computer has not updated its signatures for more than 3 days, so a clean scan means less.
- Scan the folders where users download and save files rather than whole drives, and keep the list short.
- Wait for the status to change before you act again on the same file.

## Limits in this release

- **Not run on a real machine.** Every statement above about how a computer answers comes from the code, not from a live ClamAV.
- **On demand only.** There is no real-time protection. RivetCore can run scans on a schedule, but RivetMSP has no screen to create one yet; scheduled scans would only appear in **Scan history** with the source **Scheduled**.
- **Nothing is immediate.** Every action waits for the computer's next check-in, and a job for an offline computer can expire.
- **The Scan... form can be cut off.** It opens to the right of its button, inside the list. On a narrow window or a short list part of it can be hidden by the edge of the page. Widen the window or zoom out.
- **Check now is not limited to writers.** The button is shown to anyone who can open the tab; it only reads.
- The signature age limit (3 days) and the scan limits (20 folders, 1,024 characters, 200 findings, 60 minutes) are the defaults (the maxima are 500 findings and 480 minutes).

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| The tab says the feature is off or shows nothing | An administrator has not switched on **Security**, **Provider connections and findings** and **ClamAV**. |
| "ClamAV data could not be read. Run Update Database" | The ClamAV tables are missing. An administrator runs **Update Database** (RivetCore migration 0068). |
| "No enrolled computers" | No computer of this client has the endpoint agent. Enrol one first. |
| A row stays at **Not checked yet** | The computer has not checked in since you pressed **Check now**, or its agent was built without ClamAV support, or the **Jobs** switch is off. |
| **Not installed** in the **ClamAV** column | The computer answered, but ClamAV is not installed on it. |
| "A job for this computer is already waiting" | An earlier request has not been answered yet. Wait for the check-in. |
| No **Scan...**, **Restore**, **Not a threat** or **Delete** buttons | You have RMM at Read only. Ask an administrator for Write. |
| A quarantine record did not change after confirming | The computer has not checked in, or the job expired. Look at **Scan history**, kind **Quarantine**, then try again once it is online. |

## Related guides

- [The Security module](38-security-module.md)
- [Findings and Threat detections](38b-findings-and-threat-detections.md)
- [Security overview](28c-security-overview.md)
- [RMM devices, jobs and policies](26-rmm-devices-jobs-policies.md)
- [How the Security module works](concepts/22-security-module-how-it-works.md)
- [Endpoints and RMM settings reference: Security module tab](reference/08-endpoints-and-rmm-b.md#security-module-tab)
