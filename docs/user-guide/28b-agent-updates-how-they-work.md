# Agent updates: how they work and how to roll them out

The endpoint agent on each enrolled computer updates itself from your own RivetMSP server. You put a new agent build on the server, offer it to a **ring** (pilot or stable) at a **Rollout %**, and each agent picks it up the next time it checks in. This page explains where builds come from, how a device decides whether it is offered one, what happens when an update fails, and a routine that keeps a bad build away from most of your clients. It was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87, the version in the `vendor` folder.

| | |
|---|---|
| **Where to find it** | **Administration** → **Settings** → **Connections & data** → **Endpoint agent**, tab **Agent updates**. That tab holds the cards **Agent updates**, **Agent binaries**, **MSI templates**, **Linux files hosted on this server**, **Deployment: per-client installer** and **Agent updates and rings**. The ring of a policy is set under sidebar → **Endpoints** → **Automation** → **Policies**. One device is checked on its device page (**Endpoints** → **Overview** → **Agent Fleet**, then the device). The log is **Administration** → **Maintenance** → **Audit log**. |
| **Who can use it** | Everything that publishes, builds, offers or changes a release is for **administrators** only (the **Endpoint agent** page sits in Administration). To look at one device's agent version, ring and last update result you need the permission module **RMM** (`module_rmm`) at **Read** for that client. Reading the **Audit log** is an Administration task. |
| **Turn it on** | The **RMM module** must be on (**Endpoint agent** → **Overview** tab → **Switch the RMM module on**). There is no separate switch for updates: they are part of the module's default feature set and of the **Light** and **Standard** choices under **Features when switching on**. A hosted build is offered only when **Service URL agents connect to** (**Service and defaults** card, **Overview** tab) starts with `https://`. |

All screens in this guide show example data for a fictional company, Lakeshore Managed IT. No live agent updated anything while they were made, and no build host was connected. The steps below were read from the code and checked against the screens; how a real agent behaves on a real machine was not verified on a live service. See [Limits in this release](#limits-in-this-release).

## What it's for

- Move every enrolled Windows and Linux computer to a new agent version without visiting it.
- Try a new version on a few of your own computers first, then on a small share of the fleet, then on everything.
- Stop a release quickly if it misbehaves, and know which devices took it.
- Work out for one computer why it has not yet received a version.

## At a glance

| | |
|---|---|
| **What an update is** | At each check-in the server may offer one newer build. The agent downloads it, checks it, swaps it in and restarts. |
| **Where a build comes from** | **Build a new version** (on GitHub or on your own build host), **Publish** on a GitHub release, or an upload under **Agent binaries** or **Linux files hosted on this server**. |
| **What controls who gets it** | The device's **ring** (**pilot** or **stable**, default stable), the release's **Rollout %**, the version rules, and an https **Service URL**. |
| **Safe routine** | One Windows and one Linux pilot device at 100 percent, then stable at 10 percent, then 100 percent. |
| **Stop a release** | Set its **Rollout** to 0 (or clear **Active**) and press **Save**. Devices that already updated keep the new version. |
| **Limits** | No screen that says why a device is not offered an update and none that pushes one version to one device (RivetCore has both as technician API routes), no button to clear one device's failed updates, no screen to change a device's ring after it enrolled. The Windows agent is unsigned and lightly tested. See [Limits in this release](#limits-in-this-release). |

## Where agent builds come from

Windows and Linux builds are separate files, one per CPU: x64 (`amd64`) and ARM64 (`arm64`). A device is only ever offered the build for its own operating system and CPU. The MSI template is for installers only and never an update.

1. Open **Administration** → **Settings** → **Connections & data** → **Endpoint agent** and the **Agent updates** tab.
2. Get a build in one of these ways.
   - **Build on GitHub.** In the box **Build a new version**, leave **Where should the build run?** on **Build on GitHub**, type the **New version** (three numbers such as `1.4.2`; a suffix such as `-rc1` makes a pre-release) and press **Build**. It builds from the `main` branch of the repository named on the card (there is no branch field) and needs a saved GitHub token (under **GitHub token for building**). Without a token the box shows three steps for starting the build on GitHub yourself.
   - **Build on my build host.** Choose **Build on my build host**, type the **New version**, choose the **Source** (**main branch** or **a tag (type it)**, then type the tag in **Tag**, for example `v1.4.2` or `agent-v1.4.2`) and press **Build on my build host**. A computer you own builds the agents and the MSI and uploads them over https; it only makes outbound requests to this server. The build host itself builds only the branches and tags its own `ALLOWED_REFS` setting allows. The version must be higher than every release known and every version hosted here, and at most three builds may wait or run at once. Setting up a build host is described in [Build and release the agent](operators/11-agent-build-and-rings.md).
   - **Publish automatically.** Under both providers, tick **Publish automatically when built** (or **Publish automatically when built and verified**) to publish without a further click, and choose the ring, rollout percent and **Make current** to use. Without it a build host's job stops at **Built** and you press **Publish** in the **Builds on build hosts** table (built files are kept for 7 days).
   - **A GitHub release.** Press **Check for updates**, then **Publish** on the release's row. The server downloads the Windows `.exe` files, the MSI template, `install-linux.sh` and the Linux agents, and checks each file against the release's `SHA256SUMS` before it stores anything. A release without `SHA256SUMS` cannot be published.
   - **An upload.** In **Agent binaries** drop the `.exe` files into **Drop the agent files here, or click to choose them**, or set **Platform** to **Linux (self-update)** and drop the Linux agent programs. The CPU and version are read from the file name (for example `rivetit-agent-1.4.2-windows-amd64.exe`) and shown in boxes you can correct. For the install script and tarballs use **Linux files hosted on this server**.
3. The server checks each file (executable type, CPU, size, SHA-256) and keeps it outside the web-served area. A file for the wrong platform is refused. The largest accepted upload is shown on the **Agent binaries** card (the lower of 64 MiB and the PHP limits).
4. The server signs the SHA-256 of the package with the instance signing key. The agent checks that signature, and the file's hash, with the public key it received when it enrolled. The version, download address and minimum version in the offer are not part of what is signed.

**Note.** Rotating the key (**Security and policy** tab, **Signing key** card, **Rotate signing key**) makes every enrolled agent refuse jobs and updates until it enrolls again. Do not rotate it to fix an update problem.

![The Agent updates tab with the Build a new version box and the choice between GitHub and your own build host](images/endpoints/25-13-agent-updates-tab.png)

*Figure 1: The top of the Agent updates tab. In this demo no GitHub token is saved, so the box shows the three-step fallback and **Start the build on GitHub** instead of the **New version** form. The choice **Build on GitHub** / **Build on my build host** is above it. Example data, not a live connection.*

## The Agent updates, Agent binaries and rings cards

Four cards on the **Agent updates** tab matter here.

**Agent updates** (GitHub releases). One row per release whose tag starts with `agent-v`, newest first, up to 40. Columns: **Version**, **Released**, **Files**, **Here**, **Devices**, **Publish**. **Here** shows what is already stored on this server: green chips such as `exe amd64`, `msi amd64` and **Linux links**, and blue chips such as `pilot 10% amd64` for each ring row that offers the release. **Devices** counts enrolled devices that report that version. The **Publish** box has a ring list (**No update offer**, **Pilot ring**, **Stable ring**), a percent box, **Make current** and the button **Publish** (**Publish again** once everything is stored). It starts on **Pilot ring**, 10 and **Make current** ticked.

**Agent binaries.** One row per **version**, not per file. Above the table a fleet line counts the enrolled devices by the agent version they report, oldest version first, for example "**14 devices:** 1.4.0 (14)". Retired and revoked devices and devices that have not reported a version are not counted. The columns are **Version**, **Builds**, **Uploaded** and the buttons.

- **Version** shows a green **Current** badge when any build of that version is the one installers are made from, and a grey **Inactive** badge when every build of it is switched off.
- **Builds** holds one chip per stored file: the platform (Windows or Linux), the CPU (`x64` for amd64, `arm64`) and the size, for example "Windows x64 4 KiB". A green chip is the current build, a blue chip an available one and a grey chip an inactive one (hold the pointer over a chip for the word). A red **Wrong platform** chip next to it marks a stored file that is not an executable of its platform; it is never served to a device.
- **Uploaded** is the time of the newest upload among the builds of that version.

The buttons of a row act on the whole version:

| Button | What it does |
|---|---|
| **Make current** | Shown only while no build of the version is current. The Windows builds of the version become the ones new installers are built from. Linux builds are left out. It offers nothing as an update. |
| Ring list (**pilot** / **stable**) and percent box (starts at **10**) with **Offer as update** | Creates or refreshes the update release of every active build of the version (Windows and Linux, each CPU) at that ring and percent. For each build it also clears that version from every device's failed-update list for that operating system. |
| **Deactivate** | Asks you to confirm. Every active build of the version stops being used for installers and is no longer offered; the files stay on the server and their release rows are switched off. |
| **Reactivate** | Shown instead of the buttons above when every build of the version is inactive. It switches the inactive builds on again. Nothing is offered again until you press **Offer as update**. |

The browser sends only the version, the action and, for **Offer as update**, the ring and percent. The server reads the builds of that version from its own list and runs the same per-build action on each one that a click on a single file runs, so the administrator's right to publish, the platform check and the audit entry (one **Binary Changed** per build) apply to every build. A build that an action does not apply to is skipped: **Reactivate** skips builds that are already active, the other three skip inactive builds, and **Make current** also skips Linux. The result is shown at the top of the page, for example "Version 1.4.0: 4 build(s) offered to the pilot ring." If some builds fail, the message names them and is a warning, for example "Version 1.4.0: 3 build(s) offered to the pilot ring, 1 failed. Linux arm64: ..." followed by the reason. "Version 1.4.0: nothing to change." appears when no build qualified.

**Details** opens **Advanced: per build**: one line per build with its chip, its full **SHA-256** and the single-file buttons (**Make current** for a Windows build that is not current, a ring list, a percent box, **Offer as update** and **Deactivate**, or **Reactivate** for an inactive file). Use it when only one CPU or one platform should change, for example to offer the Linux arm64 file alone. These buttons do what the table above says, for that one file. When some builds of a version are inactive and others active, the row shows the buttons for the active ones and the inactive file is reactivated from **Details**.

Not every version is shown. The table lists the versions newer than the current one, the current version and the version before it; when no version is current it lists the two newest. The rest are under **Older versions (n)**, a link below the table that opens them, and their rows have the same buttons. Versions are sorted from the highest number down. The card reads the 40 newest stored files; the whole-version buttons read up to 200.

The upload box above the table has **Platform**, **Make current for installers** (ticked; it does not apply to Linux), **Offer as update** (**No**, **Pilot ring** or **Stable ring**; default **No**) and **Rollout %** (default 10).

![The Agent binaries card with the fleet line, the version rows and their build chips](images/endpoints/28b-01-agent-binaries.png)

*Figure 2: The lower part of the Agent binaries card. 1 is the fleet line, 2 the build chips of version 1.4.0 (two Windows and two Linux files; green is the current build and blue an available one), 3 the ring list that goes with **Offer as update** for the whole version and 4 **Details**. Version 1.4.0 has no **Make current** button because it is already current; version 1.3.4 has one. **Older versions (2)** is the link under the table. The text on this card in the demo says "per-department installers"; they are per-client installers. Example data, not a live connection.*

![The Agent binaries card with Details open on version 1.4.0 and the older versions shown](images/endpoints/28b-02-binaries-details.png)

*Figure 3: **Details** of version 1.4.0 and **Older versions (2)** both open. 1 is **Advanced: per build**, 2 the SHA-256 of one build and 3 the link that opened versions 1.3.2 and 1.3.0. Example data, not a live connection.*

**Linux files hosted on this server.** It stores `install-linux.sh`, the two Linux agent programs and optional `.tar.gz` files that the Linux install command downloads from this server. Its upload form has **Linux files** (up to 5), **Version**, **Offer as update** (**No**, **Pilot ring**, **Stable ring**), **Rollout %** (10), **Make current** and **Upload**. The table has **File**, **Version**, **Size**, **SHA-256**, **From**, **Self-update**, **State**. A Linux agent program stored here is also published under **Agent binaries** as a Linux binary, so the ring and percent you choose offer it to Linux devices of that CPU. In **Self-update**, **Not an agent update** with the button **Add to agent binaries** marks a program that was hosted earlier and is not yet a Linux binary; **stored, not offered** means no ring was chosen. **install only** marks the script and tarballs.

**Agent updates and rings.** The releases that devices can be offered (newest 30 rows): **Version** (with "hosted" under a hosted build), **Platform** (with the CPU), **Ring**, **Min version**, **Rollout**, **Active**, **Package SHA-256**. Only the **Rollout** box and the **Active** tick can be changed later; press **Save** on the row. **Rollout** 0 pauses a release and clearing **Active** withdraws it. The form above the table, **Publish release**, adds a package that is stored somewhere else (see [Limits in this release](#limits-in-this-release)).

To move a version to another ring, press **Offer as update** on its row under **Agent binaries** again with the other ring. A release is unique by version, ring, CPU and platform, so this adds a second row for each build; it does not move the first one.

## Rings and how a device gets one

There are two rings: **pilot** and **stable**. A device on the pilot ring is offered pilot releases and stable releases. A device on the stable ring is offered stable releases only. A new device is on the stable ring unless you choose otherwise.

A device gets its ring in one of these ways.

1. **At enrollment.** In **Endpoints** → **Devices** → **Add device**, choose **Update ring** (**Stable** or **Pilot**) before you download the installer or create the command. The **Enrollment tokens** form (**Security and policy** tab) has an **Update ring** list too; it shows `stable` and `pilot` in lower case. The **Add device** link is shown to administrators only. The ring is stored on the device when it enrolls.
2. **By a policy** (the setting **Update ring**, `agent.ring`). This works only while the **Policies** switch is on (**Security and policy** tab, card **Policies, scripts and alerting**).
   1. Open **Endpoints** → **Automation** → **Policies** and press **New policy**.
   2. Under **Features and updates**, set **Update ring** to **Pilot (gets new releases first)**. **Not set** leaves the ring alone.
   3. Tick **Policy is on** and press **Create policy**.
   4. On the next page, under **Assign to**, choose a scope (everything, a client, a site, a group, a tag or one device), set **Priority** (default 100), tick **Enforce** only if nothing more specific may change the ring, and press **Assign**.
   5. Open the asset, its RMM panel, tab **Policy and fields**. The row **Update ring** under **Effective policy** shows the ring in force and **Settings in force** shows which policy set it and why it won.

The most specific scope wins: everything, then client, site, group, tag, device (the device is the most specific). A setting marked **Enforce** wins over everything more specific; between several enforced settings the outermost scope wins. Inside one scope a higher **Priority** number wins, and at equal priority the newer assignment wins.

![The Policy and fields tab with the effective policy, the Update ring row and the Settings in force table](images/endpoints/26-06-device-policy-fields.png)

*Figure 4: Policy and fields for one device. The **Update ring** row of **Effective policy** and the first row of **Settings in force** show `stable`, set by the starter policy "Pack: Windows workstation baseline" at the scope Everything (global), with the reason "Only one policy sets it." Example data, not a live connection.*

**Note.** The ring that counts is the device's **effective ring**: the ring a policy gives it (the setting **Update ring**, only while the **Policies** switch is on) when one is set, otherwise the ring stored on the device when it enrolled. The check-in offer, the download of the file and the explanation of an offer (see [Find out why a device is not offered an update](#find-out-why-a-device-is-not-offered-an-update)) all use it, so a device that a policy puts on **Pilot** can download the pilot build it is offered (RivetCore 1.0.0-rc.83). The device page row **Agent version / ring** and the **Devices** table show the ring stored on the device; the row **Update ring** under **Policy and fields** shows the ring in force. When no policy sets a ring, **Update ring** reads "the instance default" and the device uses the ring it was enrolled with.

![The Add device page with the client list, the Update ring list, the platform buttons and the exe download](images/endpoints/25-09-add-device.png)

*Figure 5: Add device. 1 is the client, 2 the **Update ring** (shown as **Stable**, the default), 3 the platform buttons and 4 the `.exe` download. Example data, not a live connection.*

## When a device is offered a build

At each check-in the server looks at every active release and offers the highest version that passes all of these checks. The table [Conditions for being offered a build](#conditions-for-being-offered-a-build) lists them with the place to check each one.

1. The module is on, the device is enrolled and not revoked or retired, and it checks in.
2. The release is **Active**.
3. The release's ring matches the device's effective ring (a pilot device matches pilot and stable).
4. A build exists for the device's operating system and CPU.
5. The release version is newer than the version the device runs. The same or an older version is never offered, so there is no downgrade.
6. The device's version is at least the release's **Min version**. Releases made from a stored binary always have `0.0.0`.
7. The version is not on that device's failed-update list (see [Failed updates and recovery](#failed-updates-and-recovery)).
8. The device is inside the release's rollout percent (next section).
9. For a hosted build, **Service URL agents connect to** starts with `https://`. Without it the card shows "The service URL is not an https address yet" and nothing is offered.

## Rollout percent in plain words

**Rollout %** says how many of the devices that pass the other checks are offered one release. Each device has a fixed bucket from 0 to 99 for each version. The bucket is `crc32(device id + "|" + version) mod 100`. A device is inside the rollout when its bucket is below the percent.

- 0 percent offers nobody. 100 percent offers every device that passes the other checks.
- 10 percent reaches only devices in buckets 0 to 9. Which devices those are depends on the device number and the version, not on the ring or the client.
- Raising the percent only adds devices. A device's bucket does not move for a version, and a different version gives the devices different buckets.
- The percent is not a share of the ring. A pilot ring with three devices at 10 percent often offers nothing.

Example (example data): version `1.4.1`, devices 1 to 10 have the buckets 11, 74, 78, 48, 76, 41, 89, 4, 8 and 63. At 10 percent devices 8 and 9 are offered it. At 25 percent devices 1, 8 and 9. At 50 percent devices 1, 4, 6, 8 and 9. At 100 percent all ten.

**To work out one device's bucket by hand.** You need the device number and the exact version of the release. The device number is shown as `#7` under the host name in the **Devices** table on the **Overview** tab, and is the number at the end of the address of the device page (`device_id=7`). Run this on any computer with PHP 8 on the command line (for example the RivetMSP server):

```
php -r 'echo crc32("7|1.4.1") % 100, "\n";'
```

It prints `89`. Device 7 is inside the rollout of version 1.4.1 only at 90 percent or more. To list several devices at once:

```
php -r 'foreach ([3, 7, 12] as $id) { echo $id, " ", crc32($id . "|1.4.1") % 100, "\n"; }'
```

This prints `3 78`, `7 89` and `12 70`. The output above was produced by running these two commands.

Defaults to remember: every form that offers an update in this product starts at 10 percent, including **Build a new version**, **Publish**, **Offer as update**, the uploads and **Publish release**. For a small pilot group choose 100.

## Failed updates and recovery

1. The agent keeps the previous file, swaps in the new one and restarts. If the new version cannot start, or never confirms that it is healthy, the agent puts the previous file back and reports `rolled_back` in a later check-in. The exact restart count and time limit are set in the agent, not on this server, and were not checked here.
2. The agent reports the result once in its next check-in as `ok`, `failed` or `rolled_back`.
3. For `failed` and `rolled_back` the server adds the version to that device's failed-update list and writes the audit event **Agent Update Failed**. The device page shows **Last agent update** with the version, the result and the detail.
4. A version on the list is not offered again to that device. A newer version is still offered.
5. A failure caused by a file for the wrong platform ("wrong platform", "not a valid ELF" and similar) is not added to the list, so the device takes the corrected file when it is published. The server also deactivates a stored binary that is not an executable for the platform, with its releases, the first time a device asks for it, and writes **Agent Binary Invalid**. Replace the file under a new version, and press **Reactivate** only after that.
6. The list keeps only the last 20 versions for each device.

To recover:

1. Find the devices: in **Audit log** choose **Endpoint Agent** in the type list (it reads **- All Types -** until you choose) and **Agent Update Failed** in the action list (**- All Actions -**), or open the device page and read **Last agent update**.
2. Read the agent log on the device (see [Logs and audit events](#logs-and-audit-events)) to learn why.
3. To stop others receiving the same build, set the release's **Rollout** to 0 and press **Save** under **Agent updates and rings**. Devices that already updated keep the new version, because an older version is never offered.
4. If the build is bad, publish a corrected build with a higher version. Devices on the failed version are offered it, because they are not on the list for the new number.
5. If the build was fine and the cause was local (disk full, antivirus), fix it on the device and press **Offer as update** on the same version under **Agent binaries** (or on one build under **Details**). This clears that version from the lists of every device of the operating system of each build offered and sets the ring and percent you give. It needs an https **Service URL**; without one the button answers "Set an https service URL first" and changes nothing. If a row for the same version, ring, CPU and platform exists, the button also resets that row's **Rollout** to the percent in the box (10 unless you change it) and sets it **Active** again. On a stable row you had raised to 100, type 100 in the box first. To retry on one computer, work out its bucket (see the previous section) and choose a percent one above it; other devices below that bucket are offered it too.

## Find out why a device is not offered an update

RivetCore can answer this in words. The technician API route `GET /api/v1/endpoint_devices/{id}/agent_update` (it needs a user API token and the right to view the device) returns whether the device is offered an update, the version, a `reason` code, a plain-English `message`, the device's rollout bucket (0 to 99), the release's rollout percent and one verdict for every active release. It uses the same checks as the check-in. No screen of this release shows that answer, and it was not called against a live server while this page was written. The `reason` codes are `ok`, `updates_feature_off`, `no_build_for_os_arch`, `wrong_ring`, `not_newer`, `below_min_version`, `version_marked_failed`, `outside_rollout`, `no_https_service_url` and `no_binary_stored`; they match the conditions in the [table below](#conditions-for-being-offered-a-build).

Without the API, work through the conditions above using these screens.

| Where to look | What it shows |
|---|---|
| Device page (**Endpoints** → **Overview** → **Agent Fleet**, then the device), card **Status**, row **Agent version / ring** | Agent version and ring. The card **Inventory**, row **OS**, shows the architecture (`amd64` or `arm64`) in brackets. Do not confuse it with the row **CPU**, which is the processor model. |
| Same card, row **Last agent update** | The last update result: version, state and detail. The row appears only after an agent has reported one. |
| **Agent Fleet** filter **Any ring**, and the card **Agent versions and rings** | Devices of one ring, counts per ring and version, and devices still on an old version. |
| **Endpoint agent** → **Overview** tab, table **Devices**, columns **Agent** and **Ring** | The version and ring of every enrolled device, with `#` the device number. |
| Asset → RMM panel → **Policy and fields** | The **Update ring** in force and which policy set it. |
| **Agent updates and rings** | The release's **Platform**, CPU, **Ring**, **Min version**, **Rollout** and **Active**. |
| **Service and defaults** | **Service URL agents connect to** starts with `https://`. |
| **Agent binaries** | The version row has the build for the device's platform and CPU (a chip such as "Linux arm64"), that chip is not grey (inactive) and has no red **Wrong platform** chip. The fleet line above the table shows how many devices run each version. |

Compare the device's row with the release's row: ring, platform and CPU, version, minimum version. Then work out the bucket and compare it with the **Rollout** value. The asset page header also shows the same version and ring in one line, for example "Agent 1.4.0 stable ring".

![An asset page with the agent line under the host name reading Agent 1.4.0 stable ring](images/endpoints/26-01-device-overview.png)

*Figure 6: The header of an asset's RMM panel. Under the host name the line reads "Windows 11 Pro 23H2 (10.0.22631) amd64 • Last seen 3 min ago • Agent 1.4.0 stable ring". The red call-outs 1 to 4 on the picture belong to [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md) and are not used here. Example data, not a live connection.*

## Logs and audit events

Two places tell you what happened. The agent's own log is on the computer; the server records what administrators and devices did.

| Where | What |
|---|---|
| Linux agent | The service is named `rivetit-agent`, so try `journalctl -u rivetit-agent`. That the agent logs to the journal was not checked here. |
| Windows agent | `%ProgramData%\RivetIT\Agent\agent.log` |
| Server | **Administration** → **Maintenance** → **Audit log**, the type list set to **Endpoint Agent**. Search, or choose an action from the action list; the table below names them. |

Build, release and binary changes made from the screens are written as **Endpoint Agent** entries with the administrator's name. The main events are in the [Reference](#audit-events-and-log-locations).

## A recommended rollout routine

1. Choose one Windows and one Linux device as pilot devices. Enroll them with **Update ring** set to **Pilot** (see [Rings and how a device gets one](#rings-and-how-a-device-gets-one)). In the **Devices** table check the **Ring** column.
2. Build or upload the new version. Offer it to **Pilot ring** at **100** percent: with only two pilot devices a lower percent may skip them. In **Publish** or **Build a new version** the percent starts at 10, so change it. Untick **Make current** for now so new installers keep the old version.
3. Wait one check-in interval (**Check-in interval (s)**, default 300 seconds), then reload the device page. **Agent version / ring** must show the new version and **Last agent update** must show `ok`. In the **Audit log** look for **Agent Update Downloaded** and for no **Agent Update Failed**.
4. If a pilot device fails, set **Rollout** of that release to 0 and press **Save**, then read the agent log (see [Logs and audit events](#logs-and-audit-events)).
5. If both pilots are healthy, press **Offer as update** on the same version row with ring **stable** (the list in the row starts on pilot, so change it) and percent **10**. This offers every active build of the version, Windows and Linux, and adds a second row for each; the pilot rows stay. The button needs an https **Service URL** and answers "Set an https service URL first" without one.
6. Wait a day. Check the **Devices** count of the version and the audit log.
7. Raise **Rollout** of the stable row to **100** and press **Save**. Do not press **Offer as update** again on that row: it resets **Rollout** to the percent in the box, 10 by default. Then press **Make current** on the version row (it has no button once a build of the version is current) so new installers carry it; the Windows builds become current and Linux builds are left alone.

**Warning.** Run the Windows pilot on a computer you can reach. The Windows agent is not code-signed (SmartScreen may warn) and has had little testing on real machines.

Checklist before you start:

- [ ] **Service URL agents connect to** starts with `https://`.
- [ ] A build exists for Windows and for Linux, for each CPU you use.
- [ ] One Windows and one Linux pilot device have the **Pilot** ring.
- [ ] The release is offered to **Pilot ring** at 100 percent.
- [ ] The new version is confirmed on both pilots after a check-in.
- [ ] No **Agent Update Failed** entry in the audit log.
- [ ] The release is offered to **Stable ring** at 10 percent, and later raised to 100.
- [ ] Old versions stay in **Agent binaries** (do not delete them) in case you need to go back.

## Limits in this release

These are things you cannot do from the screens of this release, and what to do instead.

- **No screen that says why a device was not offered an update.** The device and asset pages show the agent version, the ring and the last update result, but not whether an update is offered or why not. The reason is available from the technician API (see [Find out why a device is not offered an update](#find-out-why-a-device-is-not-offered-an-update)); otherwise work out the bucket by hand.
- **No screen to push one version to one device.** RivetCore can offer one active release to one device whatever its ring and rollout bucket (technician API `POST /api/v1/endpoint_devices/{id}/agent_update_push` with `{"version":"1.4.0"}`, which needs the right to manage the device and an https **Service URL**, and clears that version from the device's failed-update list). No button in this release calls it. From the screens, put the device on the **Pilot** ring when it enrolls, offer the release to **Pilot ring** at 100 percent, or choose a percent one above the device's bucket. If you must, run the installer again on that computer.
- **No screen to clear one device's failed updates.** Pressing **Offer as update** on the same version (or build) clears the version for every device of that operating system. To retry only one computer, use the bucket method in [Failed updates and recovery](#failed-updates-and-recovery).
- **No screen to change a device's ring after it enrolled.** The **Devices** table shows the ring but has no control for it. A policy can set a ring, but see the note under [Rings and how a device gets one](#rings-and-how-a-device-gets-one): enroll pilot devices as **Pilot**.
- **No release signature field.** If your agents were built to trust an offline release key, such an agent refuses any update that has no release signature, and these screens cannot store one. Leave that kind of build to your build process; do not turn on updates for those agents from here.
- **Minimum version.** A release made from a stored binary always has **Min version** `0.0.0`. Only the **Publish release** form sets a minimum, and it takes a package from an https address on the same host as the service URL, with its SHA-256 typed in.
- **The Windows agent has had little real testing.** It has been verified on one real Windows 11 Pro computer. The MSI is unsigned and its upgrade, repair and uninstall are not yet tested (the card says so). Other Windows editions, Windows on ARM and clean installs have no recorded test. The Windows files are not code-signed, so SmartScreen may warn. Test on one machine you can reach first.
- **Lists are cut off.** **Agent updates** shows the 40 newest GitHub releases, **Agent binaries** the 40 newest files and **Agent updates and rings** the 30 newest rows. Older rows drop off the page; they are not deleted.

## Reference

### Conditions for being offered a build

| # | Condition | Where to check it |
|---|---|---|
| 1 | Module on; device enrolled, not revoked or retired | **Endpoint agent** → **Overview** tab, **RMM module** card and **Devices** table |
| 2 | Release is **Active** | **Agent updates and rings**, **Active** |
| 3 | Release ring matches the device's effective ring (pilot devices also match stable) | **Agent updates and rings**, **Ring**; asset page, **Policy and fields**, row **Update ring**; device page, **Agent version / ring** (the ring stored on the device) |
| 4 | A build exists for the device's operating system and CPU | **Agent updates and rings**, **Platform** and CPU; device page, card **Inventory**, row **OS** (architecture in brackets, not the row **CPU**) |
| 5 | Release version is newer than the device's version | **Agent updates and rings**, **Version**; device page, **Agent version / ring** |
| 6 | Device version is at least **Min version** | **Agent updates and rings**, **Min version** |
| 7 | Version is not on the device's failed-update list | Device page, **Last agent update** (the list itself is not shown) |
| 8 | Device bucket is below **Rollout** | **Agent updates and rings**, **Rollout**; bucket by hand (see [Rollout percent in plain words](#rollout-percent-in-plain-words)) |
| 9 | Service URL starts with `https://` (hosted builds) | **Service and defaults**, **Service URL agents connect to** |

Of all releases that pass, the highest version is offered.

### Audit events and log locations

These appear in **Administration** → **Maintenance** → **Audit log** with **Type** **Endpoint Agent**. Agent logs are in [Logs and audit events](#logs-and-audit-events).

| Audit event (**Action**) | When it is written |
|---|---|
| **Agent Update Downloaded** | A device downloaded a hosted build. At most one entry per device, version and CPU per hour. |
| **Agent Update Failed** | A device reported `failed` or `rolled_back` for a version. |
| **Agent Update Failures Cleared** | Failed updates were cleared by an administrator action. No screen in this release reaches it. |
| **Agent Release Published** | A binary was offered as an update (version, CPU, platform, ring, percent), or **Publish release** added a package. |
| **Release Updated** | The **Rollout** or **Active** of a release was changed with **Save**. |
| **Binary Changed** | **Make current**, **Deactivate**, **Reactivate** or **Offer as update** was pressed. |
| **Binary Uploaded** | A file was stored under **Agent binaries**. |
| **Agent Release Downloaded** | **Publish** on a GitHub release was pressed (ring and result in the description). |
| **Agent Releases Checked**, **Agent Feed Settings Changed** | **Check for updates**, and the repository or badge setting saved. |
| **Agent Build Token Saved**, **Agent Build Token Removed** | The GitHub token for building was saved or removed. The token itself is never logged. |
| **Agent Build Started**, **Agent Build Claimed**, **Agent Build Finished**, **Agent Build Published**, **Agent Build Cancelled** | The life of a build on a build host. |
| **Agent Build Host Added**, **Agent Build Host Token Rotated**, **Agent Build Host Deleted**, **Agent Build Host Refused** | Build host administration, and a build host call that was refused. |
| **Linux File Uploaded**, **Linux File Made Current**, **Linux File Deleted** | Changes in **Linux files hosted on this server**. |
| **Agent Binary Invalid** | A device asked for a stored binary that is not an executable for its platform. The server deactivated the binary and its releases. |
| **MSI Template Uploaded**, **MSI Template Changed** | An MSI template was stored, or changed with one of its row buttons. |
| **Release Signature Stored**, **Release Rollover Stored**, **Binary Upload Refused** | A release signature or key rollover message was stored through the server's admin interface, or an upload with a malformed release signature was refused. |
| **Agent Build Token Tested** | The GitHub token for building was tested. |
| **Agent Build Host Enabled**, **Agent Build Host Disabled** | A build host was switched on or off. |

The event **Agent Update Pushed** is written when the technician API pushes a version to one device (device number, version and the person's name). No screen of this release does that.

### Defaults at a glance

| Setting | Default |
|---|---|
| Ring of a new device | **Stable** |
| **Rollout %** in every offer form | 10 |
| Ring list in **Publish** and **Build a new version** | **Pilot ring** (with **Make current** ticked) |
| **Offer as update** in the uploads | **No** |
| Ring in **Publish release** | `stable` |
| **Min version** of a hosted release | `0.0.0` |
| **Check-in interval (s)** | 300 |

## Tips and good practice

- Always test on the **Pilot** ring at 100 percent first. At 10 percent a small pilot group is often skipped.
- Keep old versions in **Agent binaries**. A device never goes back to an older version by itself, but you may need the file.
- Set the **Service URL** to `https://` before the first publish, and keep it stable. Agents download from it.
- Offer the new version to **stable** at 10 percent, wait a day, then raise it. Watching **Agent Update Failed** is the fastest early warning.
- When two rows exist for the same version (pilot and stable), a pilot device can be offered it through either row.
- Do not rotate the signing key to fix an update. It disconnects every agent until each enrolls again.

## Related guides

- [Endpoints and RMM: overview](25-endpoints-rmm-overview.md) (adding devices, enrollment tokens, the **Agent updates** tab)
- [Devices, jobs, scripts, policies and alerting](26-rmm-devices-jobs-policies.md) (the device page and policies)
- [Patching, software, logs, hypervisors and remote access](27-rmm-patching-software-remote.md)
- [Alerts, backups, network and RivetPanel](28-alerts-backups-network-panel.md)
- [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-a.md#agent-updates-tab) (every box on the **Agent updates** tab)
- [The endpoint agent: enrolling, checking in, jobs and updates](concepts/20-endpoint-agent-lifecycle.md)
- [Build and release the agent: rings, rollout and the build host](operators/11-agent-build-and-rings.md)
- [Users, roles and security](34-users-roles-security.md)
