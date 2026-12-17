# Scan history

The **Scan history** tab of the **Security** menu is the log of every ClamAV request RivetMSP has sent to a client's computers: scans, status checks and quarantine jobs, newest first, with who or what started each one and how it ended. Use it to answer "did that scan run, and what came of it?" without opening each computer. This page was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | Sidebar → **Security** → tab **Scan history** (`/agent/security_scans.php`). |
| **Who can use it** | **RMM** at **Read** (level 1) or higher. The tab has no buttons, so nothing on it needs **Write**. RivetCore checks the client again on every read, so you see only the clients you may see. |
| **Turn it on** | An administrator switches on the RMM module, then under **Administration** → **Settings** → **Endpoint agent** → **Security module** the switches **Security**, **Provider connections and findings** and **ClamAV**. With one of them off the page says so and shows nothing. See the [settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). This tab has no settings of its own. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no computer with ClamAV: the rows were stored by a demo seed. How the tab fills from a real computer was read from the code and not run. See [Limits in this release](#limits-in-this-release).

## What it's for

- Check that a scan or a status check you started was picked up and finished.
- See a failed, timed-out or refused request and which computer it was for.
- Read how many files a scan covered and how many were infected.
- Tell scans a person started (**Manual**) from scans RivetCore started on a schedule (**Scheduled**).
- Confirm that a quarantine job, started from the **Quarantine** tab or from the **Quarantine** button on a detection, was carried out.

## At a glance

| | |
|---|---|
| **One client at a time** | The tab shows the client chosen in the **Client** list. There is no **All clients** choice. The page opens on the first client with a security connection. |
| **Order and size** | Newest request first. 50 rows per page, with **Newer** and **Older** buttons and a count under the table ("5 in all"). |
| **Columns** | **Requested**, **Computer** (links to the computer), **Kind**, **Source**, **Result**, **Files** and **Summary**. |
| **Filters** | **Kind** and **Result**. They are in the address of the page, so a filtered view can be bookmarked. |
| **Read only** | The tab only reads. It queues nothing and changes nothing. |
| **No file or threat names** | The history says that a scan ran and what it counted, never which file or threat. Those are on [Threat detections](38b-findings-and-threat-detections.md) and on the **Quarantine** tab. |

## Read the history

1. Click **Security** in the sidebar, then the tab **Scan history**.
2. Choose the client in the **Client** list. The page reloads at once. With only one client visible, the list is replaced by the client's name.
3. Read from the top. The first row is the most recent request.

![The Scan history tab for one client with its filters and five requests](images/security-module/38d-01-scan-history.png)

*Figure 1 — **Scan history** for Granite Peak Manufacturing. (1) The **Client** list. (2) **Kind** filter. (3) **Result** filter. (4) **Source**: **Scheduled** for a scan RivetCore started. (5) **Files**: the count of files scanned, with the infected count in red. (6) A **Failed** request. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **Requested** | When the request was made, as "2 h ago". |
| **Computer** | The computer's name, as a link to its page. |
| **Kind** | **Scan**, **Status** (a status check from **Check now**) or **Quarantine**. |
| **Source** | **Manual** when a person asked, **Scheduled** when RivetCore started it on a schedule. The tab does not say which person. |
| **Result** | The state of the request: a green **Succeeded**, a red **Failed**, **Timed out** or **Refused**, an amber **Queued**, **Running**, **Cancelled** or **Expired**, or a grey **Unknown** when the request has no job record. |
| **Files** | For a scan that reported its count: the number of files scanned and, in red, how many were infected. A dash for anything else. |
| **Summary** | For a scan with a count: "18422 files scanned, 1 infected". For other requests the outcome text the computer sent back, or the state when there is none. Cut off after 200 characters. |

A request is a signed job: the computer picks it up at its next check-in, so a new request shows as **Queued** until then and a result may take a while. The [ClamAV and Quarantine page](38c-clamav-scans-and-quarantine.md) says how to start one.

## Filter the list

Pick values and click **Filter**. The two filters combine and **Any** removes a filter.

| Filter | Choices | What it does |
|---|---|---|
| **Kind** | **Any**, **Scan**, **Status check**, **Quarantine** | Shows one kind of request. |
| **Result** | **Any**, **Queued**, **Running**, **Succeeded**, **Failed**, **Timed out**, **Cancelled**, **Expired**, **Refused** | Shows requests in that state. |

![Scan history filtered to failed scans](images/security-module/38d-02-scan-history-filtered.png)

*Figure 2 — **Kind** set to **Scan** and **Result** to **Failed**: one request, with its computer and time. (1) **Kind**. (2) **Result**. (3) The **Failed** pill. Example data, not a live connection.*

Changing the client keeps no filter; choose the filters again. When a filter matches nothing, the page says "Nothing yet. Scans and checks appear here after they are requested." Check the filters first.

**Result** filters on the state of the job, not on what a scan found. A scan that found an infected file still has the result **Succeeded**; read the infected count in **Files**.

## Page through a long history

When there are more than 50 requests, **Older** appears under the table, and **Newer** once you are past the first page. The count beside them is the total for the client and the filters you chose. Filters stay when you page.

## Things the history is good for

- **A scan seems to do nothing.** Look for the request. **Queued** means the computer has not checked in yet. **Running** means it started. **Expired** means it was not picked up in time; start it again once the computer is online.
- **A scan failed.** Filter **Result** to **Failed**, note the computer and the summary, then see the computer's own ClamAV state on the **ClamAV** tab.
- **Did the quarantine happen?** Filter **Kind** to **Quarantine**. A **Succeeded** row means the computer confirmed; the record then shows on the **Quarantine** tab and the finding is resolved.
- **Is the scheduled scan running?** Look for rows with **Source** **Scheduled**.

## Limits in this release

- One client at a time, and no search box, date filter, sorting or export. The route behind the page can also filter by computer; the tab has no control for it.
- Read only. There is no button to retry, cancel or delete a request.
- No file or threat names, and no name of the person who made the request.
- RivetMSP has no screen to create a scan schedule. Rows with **Source** **Scheduled** appear only if RivetCore runs scheduled scans.
- The tab shows only ClamAV. Wazuh has no equivalent history here.
- The demo has no live computer, so the round trip from request to result was read from the code and not run.

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| No **Scan history** tab | The Security module is off or your role lacks **RMM** at **Read**. Check the **Security**, **Provider connections and findings** and **ClamAV** switches. |
| "Nothing yet" | No request has been made for this client, or the filters match nothing. Choose **Any** in both filters. |
| A request stays **Queued** | The computer has not checked in, or the **Jobs** switch is off, or its agent was built without ClamAV support. |
| **Unknown** in **Result** | The request has no job record to read a state from. Wait and reload; if it stays, check the computer on the **ClamAV** tab. |
| An error message instead of the table | RivetCore could not read the history. If it mentions the database, run Update Database (RivetMSP 2.6.151 adds the Security tables to existing installs). |

## Related guides

- [The Security module](38-security-module.md#scan-history)
- [ClamAV scans and Quarantine](38c-clamav-scans-and-quarantine.md)
- [Findings and Threat detections](38b-findings-and-threat-detections.md)
- [Security overview](28c-security-overview.md)
- [How the Security module works](concepts/22-security-module-how-it-works.md)
- [Endpoints and RMM settings reference: Security module tab](reference/08-endpoints-and-rmm-b.md#security-module-tab)
