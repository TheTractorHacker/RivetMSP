# Devices, jobs, scripts, policies and alerting

Once computers are enrolled (see [Endpoints and RMM: overview](25-endpoints-rmm-overview.md)), most day-to-day work happens in three places: the **device page** (health, jobs and remote access for one computer), the **policies and scripts** that decide what every device does, and the **alerting** pages that decide who hears about problems and when. This page covers all three for the built-in endpoint agent.

| | |
|---|---|
| **Where to find it** | A device's page: sidebar → **Endpoints** → **Agent Fleet**, then click the device (or open the asset from **Assets** and look for the RMM panel). Scripts, schedules, script approvals, execution control and audit, policies, check policies, custom fields and the starter pack are tabs of one **Automation** entry (sidebar → **Endpoints** → **Automation**). Agent alerts, maintenance windows and escalation policies are tabs of the **Alerts** entry under **Overview**. Device enrolment approvals (**Device approvals**) stay under **Devices**. |
| **Who can use it** | **RMM** (module `module_rmm`) at **Read** to see every page here. Changing policies, schedules and alert settings needs **Modify** (alert management) or an administrator. Running a saved library script and rebooting need **RMM scripts** at **Modify**; running a free-text script or a free-form command needs **RMM scripts** at **Full**. The **Run as** choice adds two more rules: **Restricted** needs **RMM scripts** at **Modify** and **Current User** needs **Full** (administrators hold everything). Linking, unlinking, syncing and assigning vendor-RMM assets need **RMM** at **Write**. Approving needs an administrator (or **RMM scripts** at **Full** only if an administrator has allowed it on the **Endpoint agent** page). Remote sessions need **RMM remote connect**. A tab of the Automation strip is drawn only when you may open its page: **Execution audit** needs the audit-read right, **Starter pack** needs an administrator and **Check policies** needs the vendor RMM module. |
| **Turn it on** | The built-in agent module (see page 25). **Policies** and **Scripts** each have their own switch on the **Endpoint agent** page (**Security and policy** tab), and a plain "Cost" note beside it. The **Policies**, **Custom fields** tabs follow the Policies switch; the **Scripts**, **Schedules**, **Script approvals**, **Execution control**, **Execution audit** and **Starter pack** tabs follow the Scripts switch. The device **Security** tab needs the **Security** switch (see [page 25](25-endpoints-rmm-overview.md)). |

All screens in this guide show example data for a fictional company, Lakeshore Managed IT. Nothing on them is a live connection: no real agent reported these figures, and running a script, queueing a reboot or sending an escalation was not verified on a live device.

## What it's for

- Check one device's health, history and software, and act on it (run a script, reboot, open a remote session).
- Define **policies** once and have them reach everything, a client, a group, a tag or one device.
- Keep a **script library** with versions, parameters and a second-person approval for risky scripts, and run it now or on a **schedule**.
- Decide which alerts matter: thresholds, quiet **maintenance windows**, and **escalation** to the right person.
- Choose in which context a script runs, stop scripts in an emergency and read who ran what (**Execution control** and **Execution audit**).

## A quick tour

### The device page

![A device page with the status badge, Run script, Reboot, tab bar and live health gauges](images/endpoints/26-01-device-overview.png)

*Figure 1 — A device's asset page, RMM Overview tab. Example data, not a live connection.*

1. The status badge (**Online**, **Offline** and so on) beside the host name, with the operating system, last seen time, agent version, ring, and the **CPU**, **RAM** and **Disk C:** chips. **Device tags** and **Groups** sit below.
2. **Run script** opens the dialog for running a library script on this device.
3. **Reboot** queues a restart. It asks you to confirm first, because it interrupts the person using the device.
4. The tab bar: **Overview**, **Inventory**, **Software**, **Jobs**, **Policy and fields**, **Alerting**, **Remote**, **Logs**, **Patches**, **Deployment**, **Changes** and **Security**. **Software** and every tab after **Jobs** appear only when the matching feature is switched on and you may use it.

A pencil beside the device name sets a **custom name**: a friendly name (up to 100 characters, for example "Reception desk PC") that the lists and the device page show in bold with the host name in small type under it. It is for display only: the computer is not renamed, no sync or agent overwrites it, and clearing it brings back the host name. Search matches either name. It needs **RMM** at **Modify** and access to the client, and each change is audited as "Device Custom Name". The same name shows on the **RMM Assets** list, the RMM dashboard and the ticket's asset card.

Next to **Reboot**, the green **Remote desktop** button opens a MeshCentral session (see [page 27](27-rmm-patching-software-remote.md#a-quick-tour-remote-access-with-meshcentral)).

![The live health area with CPU, memory and disk gauges and 24-hour charts](images/endpoints/26-02-device-health.png)

*Figure 2 — Live health and performance. Example data, not a live connection.*

The **Overview** tab shows gauges for **CPU**, **Memory** and **Disk C:**, plus **Network** receive and send, **Uptime** (and whether a restart is pending) and **Agent contact** (how long ago, and when it will be considered offline). Under **Performance**, 24-hour charts for CPU, memory, disk and network keep a one-point-per-hour summary for a limited time, and **Show the numbers** gives the figures behind each chart. A reading the agent could not take shows as "no data", never as zero.

![The Checks card of a device, listing each check with its last result and 24-hour trend](images/endpoints/26-03-device-checks.png)

*Figure 3 — Checks on one device. Example data, not a live connection.*

1. Each row shows the check's **Status** (Passing, warning or failing), its name, the **Last result** with when it was reported, **Last change**, a **Trend (24 h)** and any **Alert**. **History** opens the earlier results.

The 24-hour trends are not read while the page is built. Each trend cell first says **Loading history**, and the page fetches the cells of up to 20 checks from `agent/rmm_check_trends.php` once the Checks card comes near the screen, so a page you never scroll down does not pay for them. If the fetch fails a cell reads "History unavailable." A device with check history switched off (retention 0) has no trend column.

### Jobs and running scripts

![The Jobs tab with the Run a library script on this device card and the Jobs and scripts list](images/endpoints/26-04-device-jobs.png)

*Figure 4 — The Jobs tab. Example data, not a live connection.*

The **Jobs** tab has two parts. **Run a library script on this device** lets you pick a script, an optional timeout and fill in its parameters, then press **Run on this device**. **Jobs and scripts** lists the last 15 jobs for the device; their output has secrets redacted and is size-capped. A new device shows "No jobs yet".

![The Run a script dialog with the What to run list and the script library](images/endpoints/26-05-run-script-dialog.png)

*Figure 5 — The Run script dialog from the device header. Example data, not a live connection.*

1. **What to run** offers the **Script library**, scripts you saved earlier, scripts synced from a vendor RMM, and free text. The library list is grouped by risk (**Read only** first) and filtered to scripts that run on this device's operating system.
2. **Run script** is greyed out until you choose a script. A destructive script asks you to tick **This script changes or removes things (destructive)**, and a free-text run asks you to confirm that it may run as SYSTEM (Windows) or root (Linux).

### Run as: System, Restricted or Current User

A script can run in one of three **contexts**. The **Run as** list appears on the library script form of the **Jobs** tab, on the **Run script** dialog, on the script's own **Run this script** card, on the schedule form and, as **Default context of this version**, on the script editor. **The version's default** means the context the script version was saved with.

| Context | Runs as |
|---|---|
| **System** | The agent itself: root on Linux, Local SYSTEM on Windows. This is how scripts ran before. |
| **Restricted** | One fixed, non-administrative account the agent creates on the device. It cannot change the system. |
| **Current User** | Inside the session of the person logged on to the device, with that person's rights. An optional **Session** box (an account name or session id) picks one person when several are signed in; empty means the one signed-in user. |

![The Jobs tab of a Linux server with the Run as list and the What the contexts mean text](images/endpoints/26-20-run-as-context.png)

*Figure 6 — Run as on a Linux server. 1 is the context list and 2 the explanation of each context. Example data, not a live connection.*

Only the contexts you may use are offered. **Restricted** and **Current User** appear only for a device whose agent announced them (in the demo only the Linux server does; the Windows contexts are off in this edition), and only to people who hold the matching ability (see **Who can use it**). When nothing but **System** is possible the list is not shown at all. The vendor RMM (Tactical) path never offers a context. This was not verified on a real agent.

On the device's **Jobs and scripts** list, a job's context is written under its state ("Context: Restricted"), with "ran as" when the agent reports another one. A job the agent refused shows as **Refused** (it executed nothing, so it is not "Failed"), and a result from a different context than requested shows **Context mismatch** because the result is not trusted. The reason is spelled out in plain words, for example "The agent started the job after its allowed start time". While script execution is suspended for a device, its page shows a red banner with a link to **Execution control**.

Every action is queued as a signed job that the agent verifies, and it is written to the audit log with your name. Job results are kept for the retention period set on the **Endpoint agent** page (180 days in the demo).

### Policy and fields, alerting

![The Policy and fields tab with Effective policy and Settings in force](images/endpoints/26-06-device-policy-fields.png)

*Figure 7 — Policy and fields. Example data, not a live connection.*

**Policy and fields** shows the **Effective policy** for this device: how many policies reach it, its check-in and collection intervals, which features are on, its update ring and a configuration version. **Settings in force** explains each setting: its value, which policy set it, the scope it came from and why it won. Custom field values for this device are edited here too.

![The Alerting tab with the depends-on setting and the alerting state of each check](images/endpoints/26-07-device-alerting.png)

*Figure 8 — Alerting. Example data, not a live connection.*

The **Alerting** tab tells you whether a **maintenance window** is open for this device, lets you choose a **parent device** (**Depends on**) so alerts do not pile up when a switch or hypervisor above it is down, and lists the **Alerting state of each check** (status, threshold level, last value, flapping and alert). Under **Thresholds** you can set warning and critical limits for this device only, for checks that measure a number.

### The Security tab

![The Security tab of an asset's RMM panel with the tools table, the open findings and the link to the client's findings](images/endpoints/26-26-device-security.png)

*Figure 9 — The read-only Security tab. 1 is the tab and 2 the link to the client's findings. The demo has no security tool connected, so both lists are empty. Example data, not a live connection.*

The **Security** tab is drawn only while the **Security** switch is on, the signed-in person may see the computer and RivetCore's technician API answers for it; otherwise there is no tab. It is read-only: acting on findings stays on the Security pages. **Security tools on this computer** lists each tool that reports for it with its **Version**, **Health**, **Updated** (the signature or rules age, with a **Stale** mark when they are old) and **Last seen**; a computer no tool reports for says "No security tool reports for this computer yet." **Findings** shows the count of open findings and up to 25 of them, most severe first, with **Severity**, the finding, **Tool**, **State** and **Last seen**. **All findings of this client** opens the client's page under **Security** → **Findings**. This guide's demo has no security data, so what a filled tab looks like was not verified.

## Policies

A **policy** tells the devices it reaches how often to check in, which features to use, which update ring to follow and which checks to run. Open **Endpoints** → **Automation** → **Policies** tab. Like every Automation page it shows the shared tab strip across the top (see [page 25](25-endpoints-rmm-overview.md)).

![The Policies list with call-outs on New policy, the status switch and the Assigned column](images/endpoints/26-08-policies.png)

*Figure 10 — Policies. Example data, not a live connection.*

1. **New policy** creates one.
2. **Status**: **On** or **Off**. A policy that is off keeps its assignments but reaches no device.
3. **Assigned** is the number of assignments the policy has, and **Reaches** names the places they point at (the first three, then "and N more"; "nothing" when it is not assigned). A place is everything, a client, a site, a group, a tag or one device. Groups are made on **Devices** → **Device groups** (see [page 25](25-endpoints-rmm-overview.md#group-devices)). To give one policy to many computers at once, tick them on the **Assets** page and use **Bulk Action** → **Assign policy** (page 28).

Each row can be edited, turned on or off, or deleted. Rows marked **Starter** come from the starter pack (see below).

![The Starter policies card on the Policies page](images/endpoints/26-08b-starter-policies.png)

*Figure 11 — Starter policies. Example data, not a live connection.*

Starter policies ship switched off. Read each one, switch it on and assign it. Nothing reaches a device until you have done both.

![A policy page with the What this policy does card, the grouped settings with their badges and the Assignments card](images/endpoints/26-09-policy-edit.png)

*Figure 12 — A policy's page. 1 is the summary card, 2 the Reporting schedule group, 3 an Inherited or Set by this policy badge and 4 the Assignments card. Example data, not a live connection.*

A policy page is a stack of cards: **What this policy does**, **Settings**, **Assignments**, **Versions** and **Explain a device**.

**What this policy does** sums the policy up in plain sentences, read from the stored settings and assignments: for example "Devices check in with the server every 600 seconds (the global setting is 300)". It lists only the settings the policy sets, adds a note when the policy is **off** ("it reaches no device until it is turned on"), and ends with where it applies ("Applies to 1 place: ...") or "Not assigned, so it reaches no device".

**Settings** (administrators edit; everyone else sees a read-only table) holds the name, description and **Policy is on**, then four groups, each with a help line:

- **Reporting schedule**: **Check-in interval** (60 to 3600 seconds) and **Reading interval** (30 to 3600 seconds).
- **Features**: **Software inventory**, **Script checks** and **Checks**, each **Not set (inherit)**, **On** or **Off**. A policy can only narrow what an administrator allowed on the **Endpoint agent** page: **On** does not switch on a feature that is off there.
- **Update ring**: **Not set (inherit)**, **Stable** or **Pilot**.
- **Checks**: checks this policy adds to its devices (**Add a check**, up to 50). A check with the same key as one in the global list replaces it.

Every setting has a badge. **Inherited** means the policy has no opinion (**Not set (inherit)**) and the device takes the value from a less specific policy or the global setting. **Set by this policy** means it sets a value. **Not used by this policy** is shown for an interval set to **Do not use (ignore this setting here)**. The badge follows the choice in the list as you change it, before you save. Saving a change to the settings makes a new version and keeps the old one.

![The Assignments card with the two-step Assign form: what it applies to, a search box with the matching clients, priority and Enforce](images/endpoints/26-24-policy-assign.png)

*Figure 13 — Assigning a policy. 1 is step 1 (what it applies to), 2 the search box, 3 the list of matches and 4 the Assign button. Example data, not a live connection.*

**Assignments** lists where the policy applies (**Applies to**, **Priority**, **Enforced**, how many settings are changed there) with a **Remove** button, and under it **Assign this policy** in two steps. Step 1, **Choose what it applies to**: **Everything**, **Client**, **Site**, **Group**, **Tag** or **Device** (**Group** is preselected; **Everything** needs no second step). Step 2, **Choose which one**: type part of a name in the search box and pick from the list below it. The page no longer carries a list of every client, site, group, tag and device. The list fills from `agent/rmm_scope_options.php` when you type (after a short pause) or, for the Device picker, when you click into the box; it shows at most 100 matches, says "Showing the first 100; type to narrow the list" when there are more, and only offers clients, and the sites, groups, tags and devices of clients, that you may see. A device is matched by host name, a site by its name or its client's. Then set **Priority** (0 to 1000000, default 100; a higher number wins inside the same place) and **Enforce** (nothing more specific may change these settings) and press **Assign**. A policy with no assignment shows a warning that it reaches no device.

![The Explain a device card with a device found by searching, and the start of its effective policy](images/endpoints/26-25-policy-explain.png)

*Figure 14 — Explain a device. 1 is the search box and 2 the start of the result (the picture is cut short; the real result continues with Settings in force, the policies that reach the device and the checks it receives). Example data, not a live connection.*

**Explain a device** uses the same search box: type part of a host name, pick the device and press **Show its effective policy**. It shows how many policies reach the device, its intervals, features and update ring, **Settings in force** (value, policy, scope and why it won), **Policies that reach this device** and **Checks this device receives**.

How conflicts are settled: the more specific scope wins (global, then client, site, group, tag, device). A setting marked **Enforce** wins over everything more specific, and inside one scope a higher priority number wins. Use **Explain a device** to see the outcome for one device. See also [Agent updates: how they work and how to roll them out](28b-agent-updates-how-they-work.md#rings-and-how-a-device-gets-one) for what the **Update ring** setting does.

## Scripts

![The script library with call-outs on New script, Starter pack, Filter and the Flags column](images/endpoints/26-10-script-library.png)

*Figure 15 — Endpoints → Automation → Scripts. 5 is the tab strip shared by every Automation page, 1 to 4 are described below. Example data, not a live connection.*

1. **New script** creates a library script. Every change to the text makes a new, signed version. Older versions stay readable, and a schedule or a pending approval keeps the version it was set up with.
2. **Starter pack** opens the ready-made scripts.
3. **Filter** narrows by search text, language (**PowerShell**, **Bash**, **Python**) and tag. **Include retired** shows retired ones.
4. **Flags** show **Read only**, **Changes the system** or **Disruptive** (and whether approval is needed).

5. The tab strip: **Scripts**, **Schedules**, **Script approvals**, **Execution control**, **Execution audit**, **Policies**, **Check policies**, **Custom fields** and **Starter pack**, in that order, each drawn only when you may open it. Under it, **Library** and **Synced from** are the tabs of the Scripts page itself.

The vendor RMM's own scripts are on the separate **Synced from** tab (this guide's demo shows **Synced from Lakeshore RMM (Tactical)**).

![The Starter pack page with the installed counts and the script list](images/endpoints/26-11-starter-pack.png)

*Figure 16 — Starter pack. Example data, not a live connection.*

The **Starter pack** installs 73 scripts (41 for Windows, 32 for Linux), check sets and three policy drafts. Nothing runs by itself. You can install or uninstall a selection and see which have an update waiting for review or were edited by you.

![A script's page with About, Run this script, Edit script and Versions](images/endpoints/26-12-script-run.png)

*Figure 17 — One script's page. Example data, not a live connection.*

The script page has **About this script** (language, runs on, version, SHA-256, tags and flags), **Run this script** (version, timeout, **Run as**, **Run on** one device, a tag, a group or a client, and the parameters), **Edit script** (text, version note, tags, **Needs approval**, **Destructive**, and parameters), **Versions** with **Show the differences**, **Recent runs** and **Signature**. A parameter reaches the script as an environment variable named `RIVETIT_PARAM_<name>`, never spliced into the code. The parameter editor no longer has a "Longest, bytes" box (Tactical RMM has no such setting); a length saved earlier is kept and otherwise RivetCore's default applies. A secret parameter is never stored in the job record or shown in output. A run on several devices, a whole client or all devices asks you to confirm first, and a larger run may need a second person. Since this release, a script run through Tactical RMM (**Scripts** → **Run**, the device **Run command**, or an automation's "run script" action) passes the same gate as an agent run: an active suspension stops it and the decision goes into the execution audit. While the approval chain is enforced such a run is refused, because it cannot follow the chain; run the script through the RivetMSP agent instead.

## Schedules, approvals and fields

![The Schedules list with call-outs on New schedule, a schedule waiting for approval and an active schedule](images/endpoints/26-13-schedules.png)

*Figure 18 — Script schedules. Example data, not a live connection.*

A **schedule** runs one version of a library script again and again on a target. Times show in the company time zone (the cron timetable itself is written in UTC, as the **Cadence** column shows). Administrators manage schedules; anyone with access can see them.

1. **New schedule** creates one.
2. A schedule for a script that needs approval is **Waiting for approval**, and links to its request. Its **Next run** reads "after it is approved".
3. An **Active** schedule shows its next run and last run, and can be edited, paused or deleted.

![The Approvals page with the state filter and a request waiting for a decision](images/endpoints/26-14-approvals.png)

*Figure 19 — Script approvals. Example data, not a live connection.*

A run on many devices, or of a script that needs approval, waits on the **Script approvals** tab of **Automation** (the page is titled **Approvals**; it used to be a separate entry under **Devices**) until a second person approves it. The request shows the **Context**, the **Chain** (**One approval**, **A second person**, **A final approver** or **A second person, then a final approver**), the stage it is **Waiting for** and who approved which stage; the final approval needs an administrator. Nobody can approve their own request, and a request nobody decides expires on its own.

1. Filter by **State** (**Waiting**, **Approved**, **Rejected**, **Cancelled**, **Expired**, **All**) and **Kind** (runs, schedules, patches, software).
2. The row shows who asked, how many devices and when it expires.
3. **Details and decision** opens the script version and targets, with the buttons to approve or reject.

**Custom fields** (**Endpoints** → **Automation** → **Custom fields** tab) hold facts you want scripts to use, per client, site or device (for example a cost center, or a support account password stored as a **Secret**, which is write-only). Put `{{field.name}}` in a script parameter and it is filled in with the value that applies to the device the script runs on.

![The Custom fields page with field definitions](images/endpoints/26-18-custom-fields.png)

*Figure 20 — Custom fields. Example data, not a live connection.*

## Execution control and execution audit

Two tabs of **Endpoints** → **Automation**, **Execution control** and **Execution audit** (both follow the **Scripts** switch), govern how scripts run. Both read and write through RivetCore as the signed-in user, so RivetCore decides again.

![Execution control with the Suspensions list, the suspend form and a reason typed in](images/endpoints/26-21-execution-control.png)

*Figure 21 — Execution control. 1 is the list of active suspensions, 2 the required reason and 3 the Suspend execution button. Example data, not a live connection.*

**Suspensions** is the emergency stop. Under **Suspend script execution** choose a scope (**All devices**, **A client**, **A site**, **A group** or **One device**), type a **Reason** (required, kept in the audit trail) and press **Suspend execution**. New script jobs on that scope are refused and queued ones are cancelled; check-ins, monitoring and inventory carry on. A group or the whole instance needs access to every client, and the whole instance needs an administrator. The list shows each active suspension with who made it and how many queued jobs were cancelled, and a **Resume** box that needs its own reason. A lifted suspension leaves the list but stays in the audit. In the demo nothing is suspended; the form in the picture was filled in but never sent.

A Tactical-managed asset has no RivetMSP agent device, so a group or device suspension does not reach it; instance, client and site suspensions do.

![The Execution policy card with the approval chain switch and the approval mode lists](images/endpoints/26-22-execution-policy.png)

*Figure 22 — Execution policy (administrators). 1 is the approval chain switch, 2 the Restricted mode and 3 the administrator self-approval box. Example data, not a live connection.*

**Execution policy (instance default)** is for administrators. **Enforce the approval chain for System scripts** is **off by default**: with it off a System run is decided exactly as before. While it is on, a System script run by a technician needs a second technician and then a final approval, and an administrator's run needs one other final approver. Scripts run through Tactical RMM and by automations cannot follow the chain and are refused. Before you turn it on, empty the approval queue and decide how automations run. Turning it off is immediate and audited; requests asked while it was on keep their chain. **Restricted context** and **Current User context** each choose **One person: the requester needs the run permission**, **A second person must approve** or **The full chain: a second person, then a final approver**. **An administrator may approve his own request** is needed only for automation that runs as an administrator identity. Press **Save the policy** and confirm.

![The Execution audit list with filters and the suspension and approval events](images/endpoints/26-23-execution-audit.png)

*Figure 23 — Execution audit (administrators). 1 is the filter row and 2 the events. Example data, not a live connection.*

**Execution audit** is a read-only, paged list of who asked to run which script where, in which context and with what result, who approved it, and every denial, refusal, context failure and suspension. Filter by **Event**, **Context requested**, **Context it ran as**, **Result**, device, client, requester, approver, job and dates. Script text, parameters and output are never kept here. The rows are added to the audit trail's hash chain the next time the chain is extended.

## Agent alerts, maintenance windows and escalation

![The Agent alerts page with state filter, grouping buttons and the alert table](images/endpoints/26-15-agent-alerts.png)

*Figure 24 — Endpoints → Alerts → Agent alerts. Example data, not a live connection.*

**Agent alerts** (**Endpoints** → **Overview** → **Alerts**, **Agent alerts** tab; **Maintenance windows** and **Escalation policies** are tabs of the same entry) are the alerts raised by the built-in agent. A critical alert can open a ticket. Acknowledging stops the escalation, and resolving closes the alert by hand.

1. Filter by **State** (the default is **Active (open or acknowledged)**), **Severity**, **Client**, **Device** and **Check key**.
2. **List**, **Grouped by device** and **Grouped by check** change the view, which helps when one device or one check is noisy.
3. Each row has **Acknowledge**, **Resolve** and **Create ticket**. The four tiles count open critical, open warning, **Acknowledged** and **Flapping** alerts. A check that keeps flipping between good and bad is marked **Flapping**.

Tickets made from alerts follow the settings on **Integrations** → **RMM** (see page 25).

![Maintenance windows with call-outs on New window, the Mode column and the Schedule column](images/endpoints/26-16-maintenance.png)

*Figure 25 — Maintenance windows. Example data, not a live connection.*

While a **maintenance window** is open, alerts of the devices it covers are muted or not evaluated, so planned work does not page anyone.

1. **New window** creates one.
2. **Mode**: **Mute** keeps the window from alerting.
3. **Schedule**: a recurring pattern with duration and time zone (for example "Every Tuesday 22:00, 2 h, America/Chicago"), or a single period. **Covers** is all devices, a client, a group or a tag.

Starter windows (for example server patching on Saturday night) are created switched off.

![Escalation policies with call-outs on the steps, the fallback contact and storm control](images/endpoints/26-17-escalation.png)

*Figure 26 — Escalation policies. Example data, not a live connection.*

An **escalation policy** says who is told when an alert stays open: after how many minutes, and whether it is repeated. Acknowledging or resolving stops it.

1. **Steps**: for example "After 0 min: Devon Park; after 30 min: Morgan Reyes", repeated every hour at most three times, for **Critical only** alerts.
2. **Fallback contact**: told when a step reaches nobody and copied on every critical alert. It is set on the **Endpoint agent** page.
3. **Storm control** holds back new alerts (they are not lost) once too many arrive in ten minutes, and raises one summary alert instead.

## The vendor RMM check list

![Check Policies, grouped by operating system, with a deploy count for each](images/endpoints/26-19-check-policies.png)

*Figure 27 — Endpoints → Automation → Check policies. Example data, not a live connection.*

**Check Policies** is for the vendor RMM only (Tactical RMM). Each policy has a check type (**Disk Space**, **CPU Load**, **Memory**, **Windows Service**, **Event Log**, **Ping**), warning and critical thresholds, an interval, a count of agents it is **Deployed** to, and a status. **Push All Windows to Agents** (and the Linux and macOS equivalents) sends the checks to the vendor RMM, and only Tactical RMM integrations act on a push.

**Note.** The **Push to integration** list on this page also lists a Sophos Central connection and labels it "(Tactical RMM)", although the push is only carried out for Tactical RMM.

## Common tasks

### Run a library script on one device

1. Open the device and press **Run script** in the header (or use the **Jobs** tab).
2. Choose the script under **What to run** → **Script library**. Read its description and fill in any parameters.
3. Press **Run script** (**Queue job** in the dialog for other sources). The job appears under **Jobs and scripts**.

### Add a policy for one client

1. **Endpoints** → **Automation** → **Policies** tab → **New policy**. Give it a name and description.
2. Set only what you want to change, for example **Check-in interval**, and leave the rest on **Not set (inherit)**. Press **Create policy**.
3. On the policy page, in **Assignments**, choose **Client** (step 1), type part of the client's name and pick it (step 2), then press **Assign**. Make sure **Policy is on**.
4. Use **Explain a device** (search for a host name) to confirm the result.

### Schedule a script

1. **Endpoints** → **Automation** → **Schedules** tab → **New schedule**.
2. Choose the script and version, the target, the cadence and what happens if a run overlaps.
3. If the script needs approval, a second person approves the request on the **Script approvals** tab before the first run.

### Quiet an alert during planned work

1. **Endpoints** → **Alerts** → **Maintenance windows** tab → **New window**.
2. Choose the devices it covers, **Mute** and the time, then save.

## Reference

| Item | Values |
|---|---|
| Script flags | **Read only**, **Changes the system**, **Disruptive**; **Needs approval** and **Destructive** are set per script |
| Script languages | **PowerShell**, **Bash**, **Python** |
| Approval states | **Waiting**, **Approved**, **Rejected**, **Cancelled**, **Expired** |
| Alert severities (agent) | **Critical**, **Warning** (the vendor RMM list also has **Error** and **Info**) |
| Maintenance mode | **Mute** (alerts of covered devices are muted) |
| Custom field types | text, yes or no, one of a list, secret (write-only) |

## Tips and good practice

- Prefer **Read only** scripts to look first, then run one that changes things.
- Turn on **Needs approval** for any script that resets passwords or deletes data, so a second person sees the exact version.
- Use tags (for example **Domain controller**) and assign server policies to the tag, not to individual machines.
- Set **Depends on** for devices behind a switch or hypervisor so one outage does not raise dozens of alerts.
- Check **Flapping** alerts first: a check that flips constantly usually needs a better threshold.

## Related guides

- [Endpoints and RMM: overview](25-endpoints-rmm-overview.md) (the menu and the tab strips)
- [Patching, software, logs, hypervisors and remote access](27-rmm-patching-software-remote.md)
- [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md)
- [Assets](11-assets.md)
- [Service desk tickets](05-service-desk-tickets.md)
