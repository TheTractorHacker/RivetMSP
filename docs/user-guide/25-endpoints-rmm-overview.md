# Endpoints and RMM: overview, fleet and adding devices

The **Endpoints** group of the sidebar is where RivetMSP watches and manages the computers and network gear you support. It can do this in two ways, side by side. You can connect a **vendor RMM** you already run (Tactical RMM, Level.io, Action1, and Sophos Central for firewalls), or you can enroll computers in RivetMSP's own **endpoint agent**, a small program that reports health, inventory and checks, and runs maintenance jobs you queue from the browser. This page explains how to choose, how to switch each one on, and how to read the dashboard and the fleet list. It also covers adding a device. Later pages cover [what you can do to a device](26-rmm-devices-jobs-policies.md), [patching, software and remote access](27-rmm-patching-software-remote.md), and [alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md).

| | |
|---|---|
| **Where to find it** | Sidebar → **Endpoints**, which has these sub-groups: **Overview** (**RMM Dashboard**, **Agent Fleet**, **Alerts**), **Devices** (**Add device**, **Device groups**, **Device approvals**, **Hypervisors**, **Assets**, **Network**), **Automation**, **Patching and software** (which also holds **Linux fleet**) and **Logs**. **Alerts**, **Automation**, **Patching and software** and **Assets** are one sidebar entry each, with a tab strip across the top of the page. The two switches live on their own settings pages: **Administration** → **Settings** → **Endpoint agent** (built-in agent) and **Administration** → **Settings** → **Integrations** → **RMM** (vendor RMM). |
| **Who can use it** | Looking: the role permission **RMM** (module `module_rmm`) at **Read**. The **Open alerts** tab (vendor RMM alerts) and the central **Alerts** item at the top of the sidebar also need **RMM alerts**. The **Linux fleet** page needs the patching switch and the right to view patching (`rmm.patch.view`). The **Trash** tab of **Assets** needs **Support** at **Full**. Running scripts and rebooting need **RMM scripts**, and remote sessions need **RMM remote connect** (see page 26 and page 27). Turning the module on, minting enrollment tokens, **Add device**, approving unknown devices, changing **Device groups** and every setting on the **Endpoint agent** page are for **administrators** only (other roles can look at groups and at what is waiting for approval). Since 26.10.52, rebooting a device needs **RMM scripts** at **Modify** and a free-form command needs it at **Full**; linking, unlinking, syncing and assigning vendor-RMM assets need **RMM** at **Write**. A technician limited to some clients sees only those clients' devices. |
| **Turn it on** | Both layers are **off by default**. Built-in agent: **Administration** → **Settings** → **Endpoint agent** → **Overview** tab → **Switch the RMM module on**. Vendor RMM: **Administration** → **Settings** → **Integrations** → **RMM** → **Enable RMM module**, then **Add Integration**. |

All screens in this guide show example data for a fictional company, Lakeshore Managed IT. Nothing on them is a live connection to a real agent or service: the devices, alerts and backup jobs were created for this guide. In particular, the install, patching and remote-access paths have not been verified on a live service.

**Note — permission modules.** A fresh RivetMSP install does not create the permission modules **RMM**, **RMM scripts**, **RMM remote connect** and **RMM alerts**. Until an administrator adds them (they are in the demo), only administrators can use the Endpoints menu. See [Users, roles and security](34-users-roles-security.md).

## What it's for

- See at a glance which computers are online, offline or silent, which are short of disk or memory, and which are waiting for a restart.
- Enroll a Windows PC, a Windows or Linux server, or a Linux machine in a few clicks, with the installer already carrying the client name and a one-use token.
- Keep a single list of every managed device, joined to its **Asset** record so documentation, tickets and health live on one page.
- Keep using a vendor RMM you already pay for, and still get its alerts, devices and backups in one place.

### Which layer should I use?

| | Built-in endpoint agent | Vendor RMM (Tactical RMM, Level.io, Action1) |
|---|---|---|
| What reports | RivetMSP's agent, enrolled per device | The vendor's own agent; RivetMSP syncs through the vendor's API |
| Switch | **Endpoint agent** → **RMM module** card | **Integrations** → **RMM** → **Enable RMM module** |
| Where devices appear | **Agent Fleet**, plus the **RMM** panel on each asset page | **Assets** (its **Vendor RMM view** button opens the vendor's own list) and the same asset page |
| Alerts | **Endpoints** → **Alerts** → **Agent alerts** tab, and the central **Alerts** page | **Endpoints** → **Alerts** → **Open alerts** tab, and the central **Alerts** page |
| Actions | Jobs, scripts, policies, patches, software, remote (pages 26 and 27) | Whatever the vendor offers through RivetMSP: **Connect**, scripts synced from the vendor, check policies |

You can run both at once. A device that both RMMs track can be given a preference for the **Connect** button (**Prefer Tactical RMM for Connect/Remote**).

## A quick tour

![The Endpoints sidebar group expanded, with call-outs on the group heading, Alerts, Assets, Automation, Linux fleet and Logs](images/endpoints/25-01-sidebar.png)

*Figure 1 — The Endpoints group of the sidebar with every sub-group open. 1 is the group heading, 2 Alerts, 3 Assets, 4 Automation, 5 Linux fleet and 6 Logs. Example data, not a live connection.*

1. **Endpoints** holds every RMM page. Its entries are folded into sub-groups, and each sub-group opens and closes on its own (the browser remembers which). The group that holds the page you are on is always open. Many entries appear only after the matching feature is switched on in the **Endpoint agent** settings (for example the patch, software and **Hypervisors** pages).
2. **Alerts** (under **Overview**) is one entry. Its tabs are **Open alerts**, **Agent alerts**, **Maintenance windows**, **Escalation policies** and **Log rules**. This is not the red-badge **Alerts** item at the top of the sidebar, which is the central list that merges every source (see [page 28](28-alerts-backups-network-panel.md)).
3. **Devices** is the sub-group for working with individual computers: **Add device**, **Device groups**, **Device approvals**, **Hypervisors**, **Assets** and **Network**. **Assets** is one entry with **Active** and **Trash** tabs.
4. **Automation** is one entry. Its tabs are **Scripts**, **Schedules**, **Script approvals**, **Execution control**, **Execution audit**, **Policies**, **Check policies**, **Custom fields** and **Starter pack**. The queue that used to be the **Approvals** entry is now the **Script approvals** tab (see [page 26](26-rmm-devices-jobs-policies.md)).
5. **Patching and software** is one entry. Its tabs are **Compliance**, **Patch approvals**, **Patch policies**, **Software catalog**, **Assignments** and **Software report**. Above it in the same sub-group, **Linux fleet** is its own entry (see below).
6. **Logs** is a plain link. A sub-heading that would cover only one entry of the same name is drawn as that entry, so there is no **Logs** heading above **Logs**; the same happens to **Automation** or **Patching and software** when nothing else shares the sub-group. With the Configuration management switch on, **Configuration management** is listed under **Automation** (it opens the pages that now live under **Administration** → **Configuration**, and only administrators and managers pass the check there), and with the Security switches on, **Security** is its own entry below the **Endpoints** group. **Backups** and **Client Overview** below that belong to other tools.

A tab is drawn only when its page is available to you: its switch on, the right it needs held, and for the vendor pages the vendor RMM module on. A group with nothing available draws no sidebar entry and no tab strip, and a group left with one tab draws no strip. Every page keeps its own address and permission check, so a bookmark to a page still works.

![The Automation page with the tab strip across the top: Scripts, Schedules, Script approvals, Execution control, Execution audit, Policies, Check policies, Custom fields and Starter pack](images/endpoints/25-18-automation-tabs.png)

*Figure 2 — A grouped page. 1 is the tab strip and 2 the tab for the page you are on. Under Scripts a second row, **Library** and **Synced from** the vendor RMM, switches between the script lists. Example data, not a live connection.*

**Device approvals** is the entry to open when a new computer is waiting for a decision (see below). **Add device** is shown to administrators only, and **Device groups**, **Device approvals** and **Agent Fleet** need the built-in agent switched on. The **RMM Dashboard** entry is shown while the vendor RMM module is on.

### Assets: Active and Trash

![The Assets list with the Active and Trash tabs, the Source filter and the Vendor RMM view button](images/endpoints/25-19-assets-tabs.png)

*Figure 3 — Endpoints → Assets. 1 is the Active / Trash strip, 2 the Source filter and 3 the Vendor RMM view button. Example data, not a live connection.*

**Assets** replaces the former vendor-RMM asset list and **Asset Trash** with one entry. The **Active** tab is the company-wide asset list. The **Trash** tab lists assets that were deleted and are waiting out their 30 days before they are removed for good; it is drawn only for people with **Support** at **Full** (the same level that may delete assets), and its client column is labelled **Client**. See [Assets](11-assets.md). The **Source** filter on **Active** offers **Agent-managed**, **Vendor RMM** (only while the vendor RMM module is on), **Intune** (only when an asset has an Intune link), **Hypervisor hosts** (only with the Hypervisors switch on) and **Unmanaged**. The **Vendor RMM view** button, shown while the vendor RMM module is on, opens the vendor's own device list (the **All Assets** button of the dashboard opens the same list). The **Active** row menu follows the permission levels: **Archive** and **Restore** need **Support** at **Modify** and **Move to Trash** needs **Full**. The per-client **Assets** page under a client is unchanged and keeps its own **Trash** button.

### Linux fleet

![The Linux fleet page with the group filter, the totals and one card per group](images/endpoints/25-20-linux-fleet.png)

*Figure 4 — Endpoints → Linux fleet. 1 is the filter and 2 one group's card. Example data, not a live connection.*

**Linux fleet** is a read-only health view of Linux servers. It needs the patching switch (**Administration** → **Settings** → **Endpoint agent** → **Patching**) and the right to view patching. The filter picks one **Group** or all groups and can show **Needs attention only**. Tiles count **Servers**, **Healthy**, **Need attention**, **Down** and **Security updates pending**. Each device group is a card (a cluster) with a count such as "1 of 2 healthy". Per server the table shows **Status** (**Healthy**, **Attention** or **Down**), **Updates** (security and other, or **Never scanned**), **Restart**, **Last scan**, **Checks** (the failing ones), **PostgreSQL** and **Why**. Only the first 60 servers (those not online first) are read for one view; a notice tells you how many were left out and to choose a group to see them. A card can also carry notes such as "OS versions differ" or the number of servers that need a restart. Servers that are not enrolled and approved do not appear. The page reads through RivetCore as the signed-in user, so your abilities and client limits apply. A button leads to **Patch compliance**. There is no tab strip on this page.

### Switching the built-in agent on

![The Endpoint agent settings page: header counts, the tab bar and the RMM module card](images/endpoints/25-02-endpoint-agent-settings.png)

*Figure 5 — Administration → Settings → Endpoint agent, Overview tab. Example data, not a live connection.*

1. The **RMM module** card. Its **On** badge and the **Switch the RMM module off** button are one switch for two settings (the install setting and the service setting), so you never set them separately. While the module is off, device pages are hidden and the agent service answers "module disabled". Nothing is deleted, and switching it on again resumes everything. The first time it is switched on, RivetMSP generates a signing key (see **Security and policy**) that agents use to verify jobs and updates.
2. The tab bar: **Overview**, **Agent updates**, **Checks**, **Remote and Mesh**, **Inventory and logs**, **Patching**, **Software deployment**, **Hypervisors**, **Security module** and **Security and policy**. A dot on a tab means something needs attention (here, a device is waiting for approval).
3. Live counts in the header: **Online** (checked in within the offline limit), **Offline**, **Stale** (not seen for 7 days or more) and **Never** (enrolled, no check-in yet).

![The Service and defaults card with call-outs on the service URL, the offline limit and the unmatched-device choice](images/endpoints/25-03-service-defaults.png)

*Figure 6 — Service and defaults. Example data, not a live connection.*

1. **Service URL agents connect to**: the https address installers carry and agents call. TLS is required.
2. **Offline after (s)** (60 to 86,400 seconds): how long a device may be silent before it shows as **Offline**. **Stale after (s)** is the longer limit, and **Failures before an alert** and **Successes before it recovers** stop one bad reading from raising or clearing an alert.
3. **A device that matches no asset**: **Wait for an administrator to approve it (recommended)** is the safe choice. A hostname match alone never links a device to an asset, and ambiguous matches always wait for approval.

The same card has the check-in and collect intervals, retention periods, job time limits and **Longest enrollment token life (h)** (1 to 720). Change a value and press **Save settings**. **Allow Linux devices to enroll** is a separate switch: when off, Linux machines are refused, while devices already enrolled are not affected.

### Switching a vendor RMM on

![The Integrations page, RMM tab, with call-outs on the tab, the enable switch and the Automatic Ticket Creation card](images/endpoints/25-04-vendor-rmm-settings.png)

*Figure 7 — Administration → Settings → Integrations → RMM. Example data, not a live connection.*

1. The **RMM** tab of **Integrations** (the others are **Backups**, **Firewalls**, **UniFi**, **Accounting** and **Pax8**).
2. **Enable RMM module** shows RMM features on asset and client pages. Press **Save Module Settings**.
3. **Automatic Ticket Creation**: tick the alert severities (**Critical**, **Error**, **Warning**, **Info**) that should open a ticket on their own.

Further down the same page you choose a ticket category for tickets made from alerts, can add "special cases" (a check family, a source or a severity mapped to a category and priority), and can decide whether such tickets count toward SLA or send email. By default, tickets made from RMM alerts are maintenance work: they do not count toward SLA and send no email. The **RMM Integrations** table lists each connection with **Test** and **Sync Now**. Adding one is covered in [page 28](28-alerts-backups-network-panel.md#connect-a-vendor-rmm).

### The RMM Dashboard

![The RMM Dashboard top: tiles, fleet health and patch compliance](images/endpoints/25-05-dashboard.png)

*Figure 8 — Endpoints → RMM Dashboard. Example data, not a live connection.*

1. **Add device** starts an enrollment (see below). **All Assets** opens the vendor RMM list, **Alerts** the **Open alerts** tab, and **Sync Now** pulls from the default vendor RMM.
2. The tiles: **Online**, **Offline**, **Managed** (every device both layers know about), **New Alerts** (with how many are critical), **Open Tickets** and **Script Runs** in the last 24 hours.
3. **Fleet Health** lists the worst devices with colored **CPU**, **RAM** and **DISK** figures. The pills at the top count devices needing a reboot, under pressure, or in maintenance.
4. **Patch Compliance** shows devices up to date, pending and unknown, and links to the devices needing updates.

![The lower half of the RMM Dashboard: offline assets, new alerts, client health and recent script runs](images/endpoints/25-06-dashboard-lower.png)

*Figure 9 — The lower half of the dashboard. Example data, not a live connection.*

1. **Offline Assets** with their last-seen time.
2. **New Alerts**, newest first, with **Ack All** and the per-alert eye and ticket buttons.
3. **Client Health**: assets, offline devices, alerts and tickets per client, worst first.
4. **Recent Script Runs** from the vendor RMM and the library, with who ran them.

Charts above these cards show **Alert Volume (last 30 days)**, **Alerts by Severity** and the noisiest assets and clients.

### Agent Fleet

![The Agent fleet page with call-outs on Add device, Quick download, the approval card and the offline list](images/endpoints/25-07-fleet.png)

*Figure 10 — Endpoints → Agent Fleet. Example data, not a live connection.*

1. **Add device** opens the full installer page.
2. **Quick download** is the short way for one Windows PC: choose a client and get an installer.
3. **Devices needing approval** lists unknown computers waiting for a decision, with **Review in administration**.
4. **Offline and stale** lists the devices that need a look, with how long each has been quiet.

Tiles at the top count **Online**, **Offline**, **Stale**, **Never seen**, **Need approval** and **Open alerts**. Below them are **Fleet health**, **Recent job failures**, **Agent versions and rings** (with whether every device is on the hosted version), **Outdated software** and a **Performance and capacity** card for administrators.

![The fleet device list with a filter row and status badges](images/endpoints/25-08-fleet-devices.png)

*Figure 11 — The device list at the bottom of Agent Fleet. Example data, not a live connection.*

1. Filters: **Hostname or serial**, status, update ring, tag, group (see **Device groups**), and **Has software (name)**.
2. **Approval** marks a device that checked in but is not linked to an asset yet.
3. **Never seen** means the device enrolled but has not yet reported.

Click a device name to open its asset page ([page 26](26-rmm-devices-jobs-policies.md)).

## Common tasks

### Enroll a Windows PC

1. Go to **Endpoints** → **Devices** → **Add device** (or **Agent Fleet** → **Add device**). The page is one card: pick the client, then the kind of machine, then press a button. Every button creates its own audited enrollment token, so nothing is typed on the PC.
2. Choose the **Client** (required) and optionally a **Location**. Pick the **Update ring**: **Stable** or **Pilot**. **Device type** can stay on **Detect automatically**, or you can force **Laptop**, **Desktop**, **Server**, **Virtual machine** or **Hypervisor**.
3. Under **Platform** press **Windows x64** or **Windows ARM64** (the buttons also offer **Linux x64** and **Linux ARM64**). Tick **Also install the MeshCentral agent (after the device is approved)** if remote desktop should be set up once the device is linked to an asset.
4. Open **Advanced: how long the token works, how many machines** to change **Token lifetime (hours)**, give a **Label (optional)**, or tick **Works for up to 25 machines** so one installer can enroll a whole group of PCs before it expires.
5. Under **Windows**, press **Download .exe installer**. The installer already holds the server address, the token, the client and your certificate authority. Run it on the PC and accept the administrator prompt. For deployment tools run it with `setup --silent`.

![The Add device page: client, ring and platform choices, then the Windows installer](images/endpoints/25-09-add-device.png)

*Figure 12 — Add device. 1 is the client, 2 the update ring, 3 the platform buttons and 4 the .exe download. Example data, not a live connection.*

Next to the installer the page offers an **MSI (.msi)** card (disabled until an administrator uploads an MSI template under **Administration** → **Settings** → **Endpoint agent** → **Agent updates**) and **Silent install commands (Intune, GPO, your RMM)**: **Show silent-install commands** prints ready-to-paste PowerShell for an RMM, Intune platform script or group policy startup script. **Apps to install with the agent** lists catalog packages (a package that needs approval is marked **needs a second person**; see [page 27](27-rmm-patching-software-remote.md)). At the bottom, **What this server can build right now** lists the Windows installers, the MSI template and the Linux files with their version or **not published**. **Quick download** (top right) is the short way for one PC.

### Enroll a Linux machine

1. On **Add device**, choose the client and press **Linux x64** or **Linux ARM64** under **Platform**.
2. In the **Linux (systemd)** section, press **Create install command** under **One command, run as root**.
3. Run the printed command as root on the server.

![The Linux section of Add device with the Advanced settings open and the Create install command button](images/endpoints/25-10-add-device-linux.png)

*Figure 13 — The Linux section, with Advanced open (1) and the command button (2). Example data, not a live connection.*

The command downloads `install-linux.sh` and the agent from this server, checks both against the SHA-256 values printed in the command and installs them, so the machine only needs to reach this server. If no Linux release is published on the server, the page says so and the command expects the agent file to sit next to it; publish a release under **Agent updates** to get commands that download and verify the agent themselves. **Allow Linux devices to enroll** on the **Endpoint agent** page must be on, or Linux machines are refused (it is on by default). A Linux server enrolled this way appears in **Agent Fleet** like any other device and can run the Linux scripts of the starter pack.

### Approve a device that matched no asset

A device that checks in without a matching asset waits for a decision (with the recommended setting). There are two places to decide, and both give the same result.

1. Open **Endpoints** → **Devices** → **Device approvals** (or **Review in administration** on Agent Fleet, which opens the same list on the **Endpoint agent** page under **Waiting for approval**).
2. Read **Why it waits**, such as "No asset has this serial number or MAC address", and how many possible assets there are.
3. For one device, choose an asset and press **Link to asset**, or press **New asset** (it uses the device type shown), or press **Reject** (this also revokes its credential, so it would have to enroll again).
4. For many devices, tick them (or **Select all**) and press **Approve selected**. A device with exactly one matching asset is linked to it, a device with none gets a new asset, and a device with several matches is left for you to choose. At most 100 are handled at a time.

![The Device approvals page with Select all, Approve selected and the per-device decision buttons](images/endpoints/25-17-device-approvals.png)

*Figure 14 — Device approvals. 1 selects every row, 2 approves the selected rows, 3 is the asset list and 4 links the device. Example data, not a live connection.*

Only an administrator can decide; other roles see what is waiting. The page has no count badge in the menu. Decisions are made by RivetCore as the signed-in user and are audited.

![The Waiting for approval card on the Endpoint agent page with call-outs on the asset list and the three action buttons](images/endpoints/25-11-waiting-approval.png)

*Figure 15 — The same decisions on Administration → Settings → Endpoint agent → Waiting for approval. 1 is the asset list, 2 links, 3 creates a new asset and 4 rejects. Example data, not a live connection.*

### Group devices

A **device group** collects devices so a policy, a script run, a patch policy or a report can target them together. Open **Endpoints** → **Devices** → **Device groups**.

![The Device groups list with the new-group form, the device count and the Open button](images/endpoints/25-15-device-groups.png)

*Figure 16 — Device groups. 1 is the new group name, 2 the device count and 3 opens a group. Example data, not a live connection.*

1. Type a **New group name** (and an optional description) and press **Create group**.
2. The list shows each group's description, how many devices it has and any tags it follows. The bin button deletes a group after a confirmation; the devices stay as they are, and policies or scripts aimed at the group lose that target.
3. **Open** shows the members. Rename the group with **Save**. Under **Add devices**, search by name or serial, tick the results and press **Add selected** (up to 200). A member added by hand shows **Added by hand** and has a **Remove** button; a member that joins because it carries one of the group's tags shows **By tag** and can only leave by changing the tag.

![A group's page with its members, the Added by hand and By tag marks, and the search that adds devices](images/endpoints/25-16-device-group-members.png)

*Figure 17 — One group. 1 is the member list, 2 the search and 3 adds the ticked devices. Example data, not a live connection.*

You can also tick devices on the **Assets** page and use **Bulk Action** → **Add to group** (see [page 28](28-alerts-backups-network-panel.md#open-alerts-and-the-vendor-rmm-asset-list)). Everything runs through RivetCore as the signed-in user, so only an administrator can create, change or fill groups, and RivetCore's own refusal text is shown if it says no. Editing the tags a group follows is not on this page yet. The "None exist yet" line of the policy and script pickers links here.

### Rotate, revoke or retire a device

On the **Overview** tab, the **Devices** table at the bottom lists every enrolled device with its status, last check-in, agent version, linked asset and ring. **Rotate** invalidates the device's credential (the agent must re-enroll), **Revoke** makes it stop checking in and fetching jobs immediately, and **Retire** cancels queued jobs and stops monitoring while keeping the asset. Each asks you to confirm first. The same **Retire device** and **Revoke device** actions are in the **Manage** menu of the device's asset page (shown to people who may manage devices for that client). Archiving an asset no longer retires its agent at once: a daily job retires it 30 days after the archive if the asset is still archived, and deleting an asset moves it to the **Trash** tab of **Assets** and revokes the agent before it is removed for good. See [Assets](11-assets.md).

### Review enrollment tokens

Open the **Security and policy** tab. **Enrollment tokens** shows each token's label, client, ring, uses (for example 4 / 10), expiry and state (**Active**, **Used up**, **Expired**, **Revoked**), with **Revoke** for active ones. The card's form (**Client**, **Location id**, **Update ring**, **Hours**, **Uses** and **Label**, then **Create**) mints a token by hand. A token's secret is shown once, when it is created, and only its hash is stored. Treat a token like a password.

![The Enrollment tokens card on the Security and policy tab](images/endpoints/25-12-enrollment-tokens.png)

*Figure 18 — Enrollment tokens. The call-out marks the token list. Example data, not a live connection.*

### Publish agent versions

Agents update themselves from release **rings**. The **Agent updates** tab lists releases of the public agent repository and publishes one (**Check for updates**, then **Publish**, which checks each file against the release's SHA-256 list before storing it), offers **Build a new version** on GitHub or on your own build host, and holds the agent binaries, the MSI templates and the hosted Linux files. **Agent binaries** is listed by version: each row shows its Windows x64 and ARM64 builds and its rings, with **Current** on the version installers use, **Make current**, **Offer as update**, **Deactivate** and **Details**. In the demo no live agent is involved, so the updates tab shows stub files. See also [Agent updates: how they work and how to roll them out](28b-agent-updates-how-they-work.md) for where builds come from, how rings and **Rollout %** decide who gets one, and a safe rollout routine.

![The Agent updates tab](images/endpoints/25-13-agent-updates-tab.png)

*Figure 19 — Agent updates. Example data, not a live connection.*

### Choose what the agent checks

The **Checks** tab sets the default check list in plain options: low disk space (a percentage of free space), a restart waiting, important services (for example **Windows Update**, **Windows time service** or **SSH server**) and your own scripts, plus **how often** they run. Policies (page 26) can refine this per client, group, tag or device.

![The Checks tab with disk space, restart and service options](images/endpoints/25-14-checks-tab.png)

*Figure 20 — The Checks tab. Example data, not a live connection.*

## Reference

### Device status on the fleet

| Status | Meaning |
|---|---|
| **Online** | Checked in within the **Offline after** limit |
| **Offline** | Quiet for longer than that, but not yet stale |
| **Stale** | Not seen for the **Stale after** limit (7 days by default in the demo) |
| **Never seen** | Enrolled, but has not checked in |
| **Approval** | Waiting for you to link it to an asset (see **Device approvals**) |

### Switches that add menu entries

Several features are switched on separately on the **Endpoint agent** tabs, and each adds a page, a tab or an entry to the **Endpoints** menu (the **Scripts** switch also adds the **Schedules**, **Script approvals**, **Execution control** and, with the audit right, **Execution audit** tabs of **Automation**): **Policies**, scripts and alerting (**Security and policy** / **Checks**; **Alerting** adds the **Agent alerts**, **Maintenance windows** and **Escalation policies** tabs of **Alerts**, **Policies** adds **Policies** and **Custom fields** tabs), **Patching** (the **Compliance**, **Patch approvals** and **Patch policies** tabs and **Linux fleet**), **Software deployment** (the **Software catalog**, **Assignments** and **Software report** tabs), **Inventory and logs** (**Logs** and the **Log rules** tab of **Alerts**), **Hypervisors** and **Remote and Mesh**. Each switch shows a plain "Cost" line explaining what it adds to your server. Patch and software installs are further gated by a separate **live installs** switch (see page 27).

## Tips and good practice

- Start with one pilot PC per client in the **Pilot** ring, then move on.
- Keep **A device that matches no asset** on the approval setting. It stops a duplicate hostname from attaching a device to the wrong client.
- Use a **Label** on every token (for example "Front office rollout") so the token list is readable later.
- Short token lifetimes are safer. Revoke any token you no longer need.
- A device that is **Never seen** after a day usually means the installer never ran or could not reach the **Service URL**.

## Related guides

- [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md)
- [Patching, software, logs, hypervisors and remote access](27-rmm-patching-software-remote.md)
- [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md)
- [Assets](11-assets.md) (Trash, and the Manage menu on the asset page)
- [Users, roles and security](34-users-roles-security.md)
