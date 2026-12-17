# Security overview

The **Security overview** is the first tab of the **Security** menu. It answers one question at a glance: are the security tools on our clients' computers connected, covering the devices, and free of serious findings? It shows one client or all the clients you may see, and it reads only what the tools last reported. It was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | Sidebar → **Security** → tab **Overview** (`/agent/security.php`). The other tabs next to it are **Managed agents**, **Wazuh**, **ClamAV**, **Threat detections**, **Quarantine**, **Scan history** and **Findings**. |
| **Who can use it** | A technician whose role has the permission module **RMM** (`module_rmm`) at **Read** or higher and who may view devices. Each client also needs the Security ability `security.view`, which RivetMSP grants with RMM at read or higher. You see only the clients you are allowed to see. |
| **Turn it on** | An administrator switches on the RMM module, then under **Administration** → **Endpoint agent** → **Security module** the switches **Security** and **Provider connections and findings**. See the [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). With either switch off the page says it is switched off and shows nothing. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no real Wazuh manager or ClamAV computer; the rows on the screens were stored by a demo seed. How the page behaves against a live provider was read from the code and not verified. See [Limits in this release](#limits-in-this-release).

## What it's for

- See on one screen which clients have a broken or slow security connection.
- See what share of enrolled computers report to a security tool at all.
- Find the clients and devices with the most critical and high findings, and the newest detections.
- Spot computers whose signatures or rules have not been updated for days.

## At a glance

| | |
|---|---|
| **Source of the numbers** | The tables that the Wazuh sync, the connection health check and the ClamAV reports fill. The page makes no call to Wazuh or any other provider, so it loads fast and works while a provider is down. |
| **Scope** | **All clients** (the default) or one client from the **Client** list. A technician limited to some clients sees only those. |
| **Five tiles** | **Connections healthy**, **Devices covered**, **Critical findings**, **Open findings**, **Stale signatures**. |
| **Up to four lists** | **Connections**, **Devices with the most open findings**, **Recent detections**, **Out-of-date signatures and rules**, and, when configuration management has deployments, **Configuration deployments**. |
| **Read-only** | There is no button on this page that changes data. Findings are acknowledged or resolved on the **Findings** tab. |

## Open the page and choose a client

1. Click **Security** in the sidebar. The **Overview** tab opens.
2. Choose a client in the **Client** list. The page reloads at once; there is no **Show** button. **All clients** shows everything you may see. With only one client visible the list is replaced by the client's name.
3. Read the tiles first, then the lists.

![The Security overview for all clients: client list, five tiles, and the lists of connections, devices, detections and out-of-date signatures](images/endpoints/28c-01-security-overview.png)

*Figure 1: The Security overview for all clients. (1) **Client** list, (2) the five tiles, (3) **Connections**, (4) **Devices with the most open findings**, (5) **Recent detections**, (6) **Out-of-date signatures and rules**. Example data, not a live connection.*

## The five tiles

| Tile | What it counts | When it turns a warning colour |
|---|---|---|
| **Connections healthy** | Connections whose last health check said healthy, out of all connections of the clients in view (for example `1/3`). The small line says how many are degraded or down. | Amber when any connection is degraded or down. |
| **Devices covered** | The percentage of enrolled computers for which a security tool has reported state, with "7 of 8" below. Computers that are revoked, retired or RivetPanel devices are not counted. Shows `-` when there are no computers. | Never. |
| **Critical findings** | Open findings of severity critical; the small line gives the open **high** findings. | Red when at least one. |
| **Open findings** | All findings whose status is **Open** (acknowledged, resolved and ignored findings are not counted). | Never. |
| **Stale signatures** | Computers whose signatures are older than 3 days; the small line adds the number of **stale rule sets** (older than 7 days). | Amber when at least one signature is stale. |

A computer counts as covered when any provider has reported state for it, so a computer with only ClamAV is covered even if Wazuh is not installed on it.

## The lists

**Connections.** One row per connection: **Client**, **Provider**, **State**, **Checked** and **Message**. State is **Healthy**, **Degraded**, **Down** or **Unknown** (no check has run yet). The words **out of date** next to the state mean the last check is older than 6 hours or missing, so the state may no longer be true. **(disabled)** after the provider name means the connection is saved but switched off. Connections are set up by an administrator under **Administration** → **Endpoint agent** → **Security module** → **Security connections**; see [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model).

**Devices with the most open findings.** Up to ten computers, ranked by critical findings, then high, then the total. Columns **Device**, **Client**, **Critical**, **High**, **Medium**, **Low**, **Open**. The device name links to its asset page. The link **All findings** opens the **Findings** tab for the same client.

**Recent detections.** The ten newest open or acknowledged findings whose kind is a detection (threat, malware, virus, detection or intrusion), newest first, with **Severity**, **Detection**, **Device**, **Client** and **Seen**. When the provider gave a web address for a finding, a small link icon opens it in the provider's own console in a new tab. The link **Threat detections** opens that tab.

**Out-of-date signatures and rules.** Computers whose antivirus signatures are older than 3 days or whose rule sets are older than 7 days, with **Device**, **Client**, **Provider**, **Kind** (**Signatures** or **Rules**) and **Age**. The list shows the oldest 50 of each kind, while the tile counts all of them. A computer that never reported a time is not listed as stale; its age is unknown.

**Configuration deployments.** Shown only when **Configuration management** has deployments to list: **Deployment**, **Client**, **Device**, **State** and **Created**.

A list that has no rows is left out of the page instead of shown empty.

## One client

Pick a client to see only its connections, devices and findings. The tiles then speak about that client alone.

![The Security overview for one client with a degraded connection](images/endpoints/28c-02-security-overview-one-client.png)

*Figure 2: One client. (1) The **Client** list, (2) the **Connections healthy** tile reads `0/1` because the connection is **Degraded**, (3) the **Connections** list gives the reason in **Message**. Example data.*

A client with no connection, no covered device and no open findings shows **Nothing connected yet** with the button **Open Wazuh**, which goes to the Wazuh tab for that client.

![The empty state of the Security overview](images/endpoints/28c-03-security-overview-empty.png)

*Figure 3: A client with nothing connected yet. (1) The notice and the **Open Wazuh** button.*

## When the numbers update

The page shows the stored state, so it is only as fresh as the work that stores it. According to the RivetCore code, the Security part of the RMM module's regular housekeeping pass (started by the main scheduled job, about every 5 minutes) checks each connection about every 5 minutes and runs the Wazuh sync about every 15 minutes, and ClamAV results arrive when a scan report is applied. The time in **Checked** and **Seen** tells you how fresh a row is. If the scheduled job is not running, the page does not fail; it keeps showing the old numbers, and **out of date** appears beside connection states after 6 hours.

## Limits in this release

- The page is a summary. It does not filter, sort, export or print. Use **Findings** for filters and status changes.
- The thresholds (3 days for signatures, 7 days for rules, 6 hours for a stale health check, ten rows in the top lists) are fixed; there is no setting for them.
- The provider name is shown as stored, so ClamAV appears as **Clamav**.
- Only Wazuh has a connection record. ClamAV results appear in the tiles and lists, but ClamAV has no row in **Connections**.
- What Wazuh and ClamAV deliver in a real installation was not verified: the demo has no provider and the figures come from seeded rows.

## Tips and good practice

- Start the day here: fix **Down** and **Degraded** connections first, because every number below them may be out of date.
- A low **Devices covered** percentage usually means agents are missing, not that the computers are safe. Compare the list of enrolled computers under **Endpoints** with the devices in the lists on this page, and check the **Wazuh** tab for the client.
- Choose one client before a customer call; the **All clients** figures mix every client you may see.

## Related guides

- [Endpoints and RMM: overview](25-endpoints-rmm-overview.md)
- [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md) (the **Security** tab on a device page)
- [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md)
- [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab) (the five Security switches and Security connections)
- [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model)
- [Scheduled jobs and cron](concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job)
- [Users, roles and security](34-users-roles-security.md)
