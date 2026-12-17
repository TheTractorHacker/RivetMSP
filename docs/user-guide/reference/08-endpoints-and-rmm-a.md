# Endpoints, RMM and device integrations: settings reference

This chapter lists every setting on **Administration → Settings → Connections & data → Endpoint agent** (the built-in RMM module and its agent) and on the **Remote access (MeshCentral) setup** wizard. It follows the ten tabs of the Endpoint agent page in the order they appear. The task-by-task walk-through is in [Endpoints and RMM overview](../25-endpoints-rmm-overview.md), [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md), [RMM patching, software and remote](../27-rmm-patching-software-remote.md) and [Alerts, backups and the network panel](../28-alerts-backups-network-panel.md); this chapter is the lookup list behind them.

**How to read this chapter.** Each tab has a table with one row per setting: the label as it appears on screen, the value a fresh install starts with, and one line on what it does. Settings that touch security, data loss, updates and rollouts, outside systems, or whose wrong value is hard to notice have a **detailed block** below the table; the row links to it. Defaults come from the database schema and the RivetCore code (`vendor/rivet/rivet-core`), not from what a form shows when it is empty. All names, addresses and device numbers are example data from the demo company "Lakeshore Managed IT"; there is no real agent, MeshCentral, PostgreSQL or GitHub connection behind the demo.

> **Where the vendor RMM, backup, firewall and UniFi settings are.** The Tactical RMM, Level and Action1 links, the Comet backup link, the Sophos firewall link and the UniFi link are not on the Endpoint agent page. They live on **Administration → Settings → Connections & data → Integrations** (the old addresses `settings_rmm.php`, `settings_comet.php` and `settings_unifi.php` only redirect there). Those settings are listed in the Integrations chapter of this reference and in [Integrations](../29-integrations.md). The built-in agent works beside them: enrolling a device is optional per device.

> **Product note.** RivetMSP and RivetIT share the endpoint agent. The **Security module** tab (Wazuh, ClamAV and configuration management switches, and the per-client Wazuh connection) is in [part 2](08-endpoints-and-rmm-b.md#security-module-tab). RivetMSP stores no metric history of its own for this module (the Overview tab says so on the RMM module card); the Inventory and logs tab still shows the database tables the module uses.

**Rules that apply to the whole page.**

- **Permission:** the page needs the administrator role. Inside it, every save is checked again against the RMM ability `rmm.admin` (administrators only); publishing agent files and creating installers need `rmm.binary.publish` and `rmm.token.manage`, which administrators hold as well. A technician cannot open the page.
- **Numbers are clamped, not refused.** The "Service and defaults" form silently moves a number to the nearest allowed value (for example 5 becomes 60 for the check-in interval). The limits behind the Inventory, Patching, Software, Hypervisors and Security cards are refused with a message that names the allowed range, and nothing is saved from that form.
- **Switching a feature off keeps what you built.** Agents stop using a sub-feature within one check-in; policies, scripts, catalogs and history stay.
- **Every save is audited** (in the audit log, under the modules RMM and Endpoint Agent), and secrets (tokens, keys, passwords) are stored encrypted and never shown again.

- [RMM module and service defaults (Overview tab)](#rmm-module-and-service-defaults-overview-tab)
- [Agent updates tab](#agent-updates-tab)
- [Checks tab](#checks-tab)
- [Remote and Mesh tab](#remote-and-mesh-tab)
- [Remote access (MeshCentral) setup wizard](#remote-access-meshcentral-setup-wizard)
- [Inventory and logs tab](08-endpoints-and-rmm-b.md#inventory-and-logs-tab) (part 2)
- [Patching tab](08-endpoints-and-rmm-b.md#patching-tab) (part 2)
- [Software deployment tab](08-endpoints-and-rmm-b.md#software-deployment-tab) (part 2)
- [Hypervisors tab](08-endpoints-and-rmm-b.md#hypervisors-tab) (part 2)
- [Security and policy tab](08-endpoints-and-rmm-b.md#security-and-policy-tab) (part 2)

---

## RMM module and service defaults (Overview tab)

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Overview**. **Permission:** administrator role (`rmm.admin`). **Turn on:** this tab holds the module switch itself, so it opens while the module is off.

![Endpoint agent, Overview tab](../images/reference/endpoints/01-overview.png)

*Figure 1: The Overview tab with the RMM module card and the Service and defaults form (demo, module on).*

Below the two cards the tab shows the devices waiting for approval and the device list; those are lists, not settings. The module is **off by default**. While it is off the device pages are hidden and the agent service answers `503 module_disabled` without touching the database.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Switch the RMM module on / off** (button) | Off | Sets both switches the module needs (the install flag `config_core_rmm_enabled` and the service switch) in one step. Needs `$config_settings_enc_key` in config.php, otherwise the button is disabled. [Details](#rmm-module-switch). |
| **Features when switching on** <!--f:settings_endpoint_agent.php#feature_preset--> | Keep the current set | Shown only while the module is off. Choose **Light** (monitoring and updates), **Standard** (monitoring, metrics, jobs, remote, updates) or keep the current set. [Details](#rmm-module-switch). |
| **Service URL agents connect to** <!--f:settings_endpoint_agent.php#service_url--> | empty (the placeholder shows your site address) | The `https://` address agents call. It is written into installers and deployment commands. [Details](#service-url-agents-connect-to). |
| **Check-in interval (s)** <!--f:settings_endpoint_agent.php#check_in_interval_s--> | 300 | Seconds between agent check-ins. Allowed 60 to 3600 (see the Note below). A policy can override it per device. Shorter means faster alerts and more traffic. |
| **Collect interval (s)** <!--f:settings_endpoint_agent.php#collect_interval_s--> | 60 | Seconds between the agent's own readings of CPU, memory and disk. Allowed 30 to 3600 (see the Note below). |
| **Offline after (s)** <!--f:settings_endpoint_agent.php#offline_after_s--> | 900 | A device that has not checked in for this long shows Offline. Allowed 60 to 86400. Keep it at three check-in intervals or more. [Details](#offline-after-and-stale-after). |
| **Stale after (s)** <!--f:settings_endpoint_agent.php#stale_after_s--> | 604800 (7 days) | A device quiet for this long shows Stale. Allowed 3600 to 31,536,000. [Details](#offline-after-and-stale-after). |
| **Failures before an alert** <!--f:settings_endpoint_agent.php#failure_debounce--> | 3 | A check must fail this many check-ins in a row before an alert opens (1 to 20). Also used by patch compliance, change monitoring, log rules and hypervisor alerts. Raise it if short blips create noise. |
| **Successes before it recovers** <!--f:settings_endpoint_agent.php#recovery_debounce--> | 2 | Good results in a row before an open alert closes (1 to 20). |
| **Check-in retention (days)** <!--f:settings_endpoint_agent.php#retention_days--> | 30 | Days the raw check-in records are kept before the daily housekeeping deletes them (1 to 400). |
| **Job history retention (days)** <!--f:settings_endpoint_agent.php#job_retention_days--> | 180 | Days finished jobs, approvals and schedule rows stay (at least 1, at most 3650). Raise it if auditors ask for proof of what ran. |
| **Job output limit (bytes)** <!--f:settings_endpoint_agent.php#job_output_max_bytes--> | 65536 | Largest output kept from one job; the rest is cut off. Allowed 1024 to 200,000. |
| **Default job timeout (s)** <!--f:settings_endpoint_agent.php#job_default_timeout_s--> | 300 | Time a job may run when the script gives no timeout (5 to 3600). |
| **Maximum job timeout (s)** <!--f:settings_endpoint_agent.php#job_max_timeout_s--> | 3600 | Largest timeout any script, schedule, patch or software job may ask for (30 to 86,400). |
| **Job expires if not started (s)** <!--f:settings_endpoint_agent.php#job_expiry_s--> | 3600 | A queued job that the device has not picked up by then is marked Expired (60 to 604,800). A laptop that is off overnight misses a one-hour job; raise it for devices that are often offline. |
| **Acknowledgement wait (s)** <!--f:settings_endpoint_agent.php#job_ack_timeout_s--> | 120 | How long the server waits for a device to say "running" before it treats the offer as lost (30 to 3600). [Details](#acknowledgement-wait-and-attempts). |
| **Attempts (harmless jobs)** <!--f:settings_endpoint_agent.php#job_max_attempts--> | 3 | How often a harmless job is offered again when the device never answered (1 to 10). Reboots and other destructive jobs are never offered twice. [Details](#acknowledgement-wait-and-attempts). |
| **Longest enrollment token life (h)** <!--f:settings_endpoint_agent.php#enroll_max_ttl_h--> | 72 | Ceiling for the "Hours" box on every installer and enrollment token (1 to 720). A token asked for longer is cut to this. |
| **A device that matches no asset** <!--f:settings_endpoint_agent.php#unmatched_policy--> | Wait for an administrator to approve it | What happens to a new device that matches no asset. The other choice creates an asset automatically. [Details](#a-device-that-matches-no-asset). |
| **Allow Linux devices to enroll** <!--f:settings_endpoint_agent.php#allow_linux_enroll--> | On | When off, a Linux computer that tries to enroll is refused with "device.os is invalid"; devices already enrolled are not affected. Saved with its own **Save** button. Forced on if `EA_ALLOW_NON_WINDOWS` is set in config.php. |

**Note.** The two interval boxes accept lower numbers than the server keeps: the form allows 30 for the check-in interval and 10 for the collect interval, but RivetCore clamps them to 60 and 30. Type 60 and 30 or more to see the number you typed come back. A **Save settings** press also saves the Checks tab, because both tabs belong to one form.

#### RMM module switch
- **What it affects:** whether the whole endpoint agent module runs. Off: device pages hidden, the agent service answers `503 module_disabled`, enrolled agents keep their data and back off to one attempt an hour, housekeeping and queued work wait. Nothing is deleted. The first time it is switched on, the server creates the instance signing key (Ed25519); agents use its public half to check every job and update.
- **Default:** off. The preset box (**Features when switching on**) is shown only while it is off.
- **Example:** choose **Light** when you only want device inventory, checks and agent updates; the remote, jobs and metrics switches stay off and you can add them later on their tabs.
- **If set badly:** without `$config_settings_enc_key` in config.php the button stays disabled and the page warns you (the key seals the signing key; back it up with config.php because it cannot be recovered). If the state file in the backups folder cannot be written, agents may keep getting "disabled" after you switch on; the page shows a yellow warning with the folder to fix.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

#### Service URL agents connect to
- **What it affects:** the address every installer, deployment command and hosted agent update points to. Agents also use it to reach the server after install.
- **Default:** empty. Until it is set, installers cannot be built and hosted updates are not offered ("Set an https:// service URL first").
- **Example:** `https://msp.lakeshoremsp.example` (example data). No user name, no query string, at most 500 characters.
- **If set badly:** an `http://` address is refused ("must be an https:// address that agents can reach"), and nothing on the form is saved. A name that devices cannot resolve gives enrolled machines that never check in. Changing it later does not rewrite installers you already handed out.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

#### Offline after and Stale after
- **What it affects:** the Online, Offline, Stale and Never badges and the counts at the top of the page, the dashboard and the device list, and the "device offline" event used by alerts, patch scheduling and software scheduling.
- **Default:** 900 seconds (three check-ins at the default interval) and 604800 seconds (7 days).
- **Example:** with a 300-second check-in interval and Offline after 900, a laptop that closes its lid at 10:00 shows Offline from 10:15. At the default Stale after it shows Stale after seven quiet days.
- **If set badly:** an Offline value below two or three check-in intervals makes healthy devices flap to Offline; a very large one hides real outages. A short Stale value fills the Stale list with holiday laptops.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md).

#### Acknowledgement wait and Attempts
- **What it affects:** what the job queue does when a device never confirms a job it was offered.
- **Default:** 120 seconds and 3 attempts.
- **Example:** a "collect inventory" job is offered, the device is off the network and never says "running". After 120 seconds the server offers it again, up to 3 times in all. A reboot job is offered once only; if no result arrives it becomes Failed with the reason `result_lost`, and a late real result from the agent still replaces that.
- **If set badly:** a very long wait makes a lost job look stuck; very short values re-offer jobs to devices that are only slow. A job that already reported "running" is never re-offered; past its deadline it becomes Timed out.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md).

#### A device that matches no asset
- **What it affects:** how a newly enrolled device is linked to an asset record.
- **Default:** **Wait for an administrator to approve it.** The device appears under "Waiting for approval" on the Overview tab and is not linked or merged until you approve it. The other choice, **Create a new asset automatically**, makes a new asset for a device that matches nothing.
- **Example:** a tech installs the agent on a machine that was never added to Assets. With the default it waits; with auto-create it becomes a new asset at once.
- **If set badly:** auto-create can produce duplicate assets when a name differs slightly. A hostname match alone never links a device, and an ambiguous match always waits for approval, whatever you choose.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md), [Assets](../11-assets.md).

---

## Agent updates tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Agent updates**. **Permission:** administrator role (`rmm.admin`, `rmm.binary.publish`, `rmm.token.manage`). **Turn on:** the RMM module must be on, and the Service URL must be set to an `https://` address before a hosted file can be offered as an update.

![Agent updates tab, Agent binaries card](../images/reference/endpoints/02-agent-updates.png)

*Figure 2: The Agent binaries card. (1) Offer as update (the ring), (2) Rollout %. Below the upload form each version is one row with its builds as coloured chips; the ring and percent boxes in a row do the same for a version already uploaded.*

The tab has six cards, top to bottom: **Agent updates** (public releases on GitHub, build a new version, build hosts), **Agent binaries**, **MSI templates**, **Linux files hosted on this server**, **Deployment: per-client installer** and **Agent updates and rings** (the releases devices are offered). Only github.com and GitHub's release download hosts are ever contacted by the first card, and every file is checked (SHA-256, executable type, architecture) before it is stored.

### Agent updates: releases, builds and build hosts

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Check for updates** (button) | - | Reads the releases of the repository below whose tag starts with `agent-v`. GitHub may answer HTTP 403 when rate-limited; the card then shows the last check's result. |
| **Repository (owner/name)** <!--x:settings_endpoint_agent.php#feed_repo--> | `TheTractorHacker/rivet-core` | The GitHub repository to read agent releases from and to build in. Letters, digits, dot, dash and underscore only. Changing it deletes the saved GitHub token, the cached release list and the last build, because a token belongs to one repository. |
| **Show a "new version available" badge when a release is newer than the newest agent hosted here** <!--x:settings_endpoint_agent.php#feed_badge--> | On | Shows a badge on the Agent updates heading for administrators. |
| **Where should the build run?** (Build on GitHub / Build on my build host) <!--x:settings_endpoint_agent.php#build_provider--> | Build on GitHub | Chooses whether **Build a new version** runs on GitHub Actions or on a computer you own. |
| **GitHub token** <!--x:settings_endpoint_agent.php#gh_token--> | not saved | A fine-grained token with Actions Read and write on the one repository. Stored encrypted, sent only to api.github.com, never shown again. [Details](#github-token-and-build-hosts). |
| **Version, ring, rollout and activate options of "Build a new version"** <!--x:settings_endpoint_agent.php#build_version--><!--x:settings_endpoint_agent.php#build_ring--><!--x:settings_endpoint_agent.php#build_pct--><!--x:settings_endpoint_agent.php#build_auto--><!--x:settings_endpoint_agent.php#build_activate--> | hidden until a token is saved | The version to build (a suffix such as `0.9.2-rc1` makes a pre-release), and whether the finished build is published automatically to a ring at a rollout percentage and made current. Same rules as the Rollout % block below. |
| **Build host name** (Add build host) <!--x:settings_endpoint_agent.php#bh_name--> | empty | A short name for a computer you own (Linux with Docker and git) that builds the agents and MSI and uploads them over https. At most 20 build hosts. The token is shown once. [Details](#github-token-and-build-hosts). |

### Agent binaries

Upload the unstamped agent program for each CPU (the Windows `.exe`, or the Linux program as a self-update). The server checks the executable type and machine type and rejects a file that is already an installer. The current binary per architecture is what installers are made from; offering a binary as an update lets enrolled agents fetch it from this server.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Drop the agent files here, or click to choose them** <!--f:settings_endpoint_agent.php#agent_binary[]--> | none | One file per CPU; add the x64 and ARM64 builds together. The upload limit shown on the card is the lower of 64 MiB and the PHP limits. Larger or automated uploads use `scripts/endpoint_agent_publish.php`. |
| **Platform** <!--f:settings_endpoint_agent.php#os--> | Windows (.exe) | **Linux (self-update)** publishes the Linux agent that enrolled Linux devices update to. Every binary and release belongs to one platform; a device is never offered the other platform's file. |
| **Make current for installers** <!--f:settings_endpoint_agent.php#activate--> | On (Windows only) | Makes the uploaded file the one new per-client installers are built from. Linux files are not installer sources. The same box appears for MSI templates and Linux files. |
| **Offer as update** (ring) <!--f:settings_endpoint_agent.php#release_ring--> | No | **No** only stores the file. **Pilot ring** or **Stable ring** also creates a release row for that ring. [Details](#agent-updates-and-rings-ring-eligibility-and-rollout). |
| **Rollout %** <!--f:settings_endpoint_agent.php#rollout_pct--> | 10 | Share of eligible devices that are offered the release, 0 to 100. Not "10 percent of everyone": see [Rollout %](#rollout-). |
| **Version** <!--f:settings_endpoint_agent.php#version--> | read from the file name | Needs the form `1.4.2` (a suffix such as `-rc.1` is allowed). Detected from names like `rivetit-agent-1.4.2-windows-amd64.exe`; correct it if the name is unusual. The same box appears on the MSI template and Linux file forms and on **Publish release**. |
| **Architecture** <!--f:settings_endpoint_agent.php#arch--> | read from the file name | Windows x64 (amd64) or ARM64. The MSI template accepts x64 and ARM64 packages; an Intel (x86) package is refused. The same box appears on the installer form. |
| **Devices line** above the table (for example "14 devices: 1.4.0 (14)") | - | Counts the enrolled devices that are not retired or revoked, by the agent version they report. Shown only when at least one device has reported a version. Use it to see whether a rollout has reached the fleet before you deactivate an older version. |
| Per-version **Make current**, **pilot / stable**, percent box, **Offer as update**, **Deactivate** / **Reactivate** <!--x:settings_endpoint_agent.php#version_action--> | - | One row per version. Its builds (Windows or Linux, x64 or ARM64, with size) are chips in the row: green is the current build, blue is available, grey is inactive, and a red **Wrong platform** chip marks a file that is not an executable of its platform. A button acts on every build of that version in one press, and each build still goes through the same checks as a single click. **Make current** touches only the Windows builds (Linux files are not installer sources) and is hidden while the version is already current. **Offer as update** offers every active build to the chosen ring at the percentage in the row box (default 10). **Deactivate** keeps the files but removes them from installers and updates and asks for confirmation. A version with no active build shows **Reactivate** instead, which touches only inactive builds. The result message counts the builds changed and names any that failed. |
| **Details** → **Advanced: per build** | - | Opens, per version, one line per build with its SHA-256 and the single-file buttons (**Make current**, ring, percent, **Offer as update**, **Deactivate**, **Reactivate**). Acts on that one file only. It does what the older one-row-per-file table did. |
| **Older versions (N)** | folded | The table shows every version newer than the current one, the current one and the one before it. With no current version it shows the two newest. Older versions fold under this link; they keep their buttons. |

### MSI templates

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **MSI template (.msi)** <!--f:settings_endpoint_agent.php#msi_template--> | none | Optional. The unstamped `rivetit-agent-windows-amd64.msi` from the release (largest file 64 MiB). Installers built with Format **msi** are a copy of it with the client's server address and one-time token appended; the stored file is never changed. The MSI is unsigned, so SmartScreen may warn; upgrade, repair and uninstall are not yet tested. |

### Linux files hosted on this server

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Linux files** <!--x:settings_endpoint_agent.php#linux_files[]--> | none | Up to 5 files at once: `install-linux.sh`, `rivetit-agent-linux-amd64`, `rivetit-agent-linux-arm64` and optionally the tarballs. The file name decides what a file is, so keep the release names. Hosted here so the Add device page can give a one-command Linux install. |
| Version, Offer as update, Rollout %, Make current | as above | The same boxes as the Windows upload. An agent program stored here is also published as a Linux binary, so **Offer as update** applies to enrolled Linux devices. |

### Deployment: per-client installer

Creates an audited enrollment token for one client and an installer that already contains the server address, the token, the client and (if set) your CA certificate. The **Security and policy** tab has a second form that creates a token only. See also [Endpoints and RMM overview](../25-endpoints-rmm-overview.md). The **Endpoints** → **Devices** → **Add device** page (administrators) is the day-to-day version of this form: one card with the client, an optional location, update ring and device type, **Windows x64 / Windows ARM64 / Linux x64 / Linux ARM64** buttons, an **Advanced** section (**Token lifetime (hours)**, **Label**, **Works for up to 25 machines**) and one button per kind of installer. It creates the same audited tokens.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Client** <!--x:settings_endpoint_agent.php#client_id--> | none | Required. The client the new devices belong to. |
| **Architecture** <!--f:settings_endpoint_agent.php#arch--> | Windows x64 | The CPU the installer is built for. |
| **Location** <!--f:settings_endpoint_agent.php#location_id--> | 0 (no location) | Optional location number of that client; new devices get it. The same box is called **Location id** on the token form. |
| **Update ring** <!--f:settings_endpoint_agent.php#ring--> | stable | The ring the new devices start in. `pilot` devices also see pilot releases. [Details](#agent-updates-and-rings-ring-eligibility-and-rollout). The same box is on the token form and on **Publish release**. |
| **Hours** <!--f:settings_endpoint_agent.php#ttl_hours--> | 72 | Life of the embedded token, 1 up to the "Longest enrollment token life" (the box's maximum follows that setting). Cover the whole rollout; an expired token cannot enroll. |
| **Max uses** <!--f:settings_endpoint_agent.php#max_uses--> | 25 | How many devices may enroll with this token (1 to 5000). Keep it small if the installer will sit on a share. |
| **Label** <!--f:settings_endpoint_agent.php#label--> | empty | Free text (up to 100 characters) shown in the token list. |
| **Format** <!--f:settings_endpoint_agent.php#format--> | exe | `exe` is a self-installing program; `msi` needs a current MSI template for that CPU. |
| **Also install the MeshCentral agent** (tick box) <!--x:settings_endpoint_agent.php#install_mesh_agent--> | off | Appears only when the MeshCentral install settings are complete. The installer downloads the Mesh agent after the RivetMSP agent is in place; a failure never fails the RivetMSP install. |
| **Download installer** / **Show deployment commands** | - | Each press creates a new audited token. The commands (PowerShell, MSI, Intune and Group Policy hints) show the token once; keep them out of tickets and chat. |

### Agent updates and rings

Releases the devices are offered, with their ring, minimum version and rollout percentage. Releases created from a hosted binary appear here as "hosted"; **Publish release** adds a package served from another https address.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Package URL (https)** <!--f:settings_endpoint_agent.php#url--> | empty | For a package hosted elsewhere. It must be an `https://` address on the same host as the service URL; no credentials in the address; at most 500 characters. |
| **SHA-256 of the package** <!--f:settings_endpoint_agent.php#sha256--> | empty | 64 hexadecimal characters. Agents refuse a download that does not match; the server signs this hash with the instance key. |
| **Min version** <!--f:settings_endpoint_agent.php#min_version--> | 0.0.0 | The oldest agent version allowed to take this release directly. [Details](#agent-updates-and-rings-ring-eligibility-and-rollout). |
| **Ring** and **Rollout %** of **Publish release**, per-row percent box, **Active** tick box | stable, 10, active | The per-row **Save** changes the percentage and the Active switch of one release. Untick Active to stop offering a release without deleting it. |

#### Agent updates and rings: ring, eligibility and rollout
- **What it affects:** which enrolled agents are offered which release, and so which devices change version. This is how every agent update happens; there is no "push update now" button.
- **Default:** a device's ring is `stable` unless the enrollment token or installer set `pilot`; no screen changes a device's stored ring after enrollment, but a policy with **Update ring** changes which builds the device is offered at check-in (see [Agent updates: how they work](../28b-agent-updates-how-they-work.md#find-out-why-a-device-is-not-offered-an-update)). A new release created by uploading a file starts at the percentage in the form (10).
- **How a device decides, step by step** (verified in `vendor/rivet/rivet-core/src/Rmm/Update/UpdateService.php`, `offeredRelease()`). For each active release the device is checked in this order, and the first failing rule ends the check for that release:
  1. **Ring:** a device in the `pilot` ring may take `pilot` and `stable` releases; a device in the `stable` ring takes `stable` releases only.
  2. **Platform and architecture:** a release is for one operating system, and a hosted release is for one CPU. A Linux device is never offered a Windows file or the other way round; an ARM64 device is never offered an x64 file.
  3. **Never the same or an older version:** a release must be newer than the version the agent reports. There is no downgrade.
  4. **Minimum version:** the agent's current version must be at least the release's **Min version**. If a release needs 1.3.0 and a device runs 1.2.0, the device is not offered it until an intermediate release that it can take (for example 1.3.0 itself) is installed first.
  5. **Failed versions are skipped:** when the agent reports `failed` or `rolled_back` for a version, that version is not offered to that device again until an administrator clears it (publishing the release again, with **Offer as update**, **Publish** or **Publish release**, clears the record for that version for every device of that operating system; no screen clears a single device).
  6. **Rollout %:** see the next block.
  Of the releases that pass, the highest version is offered.
- **Example:** device 7 runs 1.3.4 in the `stable` ring. Releases 1.4.0 (stable, min 0.0.0) and 1.4.1 (pilot, min 1.4.0) exist. Device 7 is not offered 1.4.1 because it is a pilot release and the device is in the stable ring; it takes 1.4.0 only if it is inside that release's rollout percentage.
- **If set badly:** a release set only to the `pilot` ring never reaches stable devices. A `min_version` higher than most of the fleet's current version leaves most devices without an update. An https service URL that is empty means hosted releases are not offered at all.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md), [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md), [Agent updates: how they work and how to roll them out](../28b-agent-updates-how-they-work.md).

#### Rollout %
- **What it affects:** how many of the devices that are already eligible (ring, platform, CPU, version rules above) are offered one release. It is a per-release setting, 0 to 100, changed with the percent box next to the release or the box in the upload form.
- **How it is calculated** (`UpdateService::inRollout()`): a device is inside the rollout when `crc32(device_id . '|' . version) % 100` is below the release's rollout percentage. So 0 offers the release to nobody and 100 offers it to every eligible device. The number is worked out from the device id and the release version only, so every device sits in a **fixed bucket from 0 to 99 for that version**. The bucket does not change from one check-in to the next, and it does not depend on the ring.
- **Raising the percentage only ever adds devices.** A device in bucket 8 is inside at 10 percent and stays inside at 25, 50 and 100. Lowering the percentage removes devices from the offer (devices that already updated keep the new version).
- **The ring is not the rollout.** The device ring only decides eligibility: pilot-ring devices see pilot and stable releases, stable-ring devices see stable releases only. It does not move a device into the rollout. A pilot ring at 10 percent therefore leaves about 90 percent of your test devices **outside** the rollout until you raise the percentage.
- **Example** (example data; release version 1.4.1, device ids 1 to 10, bucket = `crc32(id|1.4.1) % 100`):

  | Device id | 1 | 2 | 3 | 4 | 5 | 6 | 7 | 8 | 9 | 10 |
  |---|---|---|---|---|---|---|---|---|---|---|
  | Bucket | 11 | 74 | 78 | 48 | 76 | 41 | 89 | 4 | 8 | 63 |

  At **10 percent** only devices 8 and 9 are offered 1.4.1. At **25** devices 1, 8 and 9. At **50** devices 1, 4, 6, 8 and 9. At **100** all ten. A different version number gives the devices different buckets, so the same ten machines are not always the first ones.
- **To update a particular test device to a new pilot build, set that release to 100 percent** (and make sure the device is in the pilot ring, that its current version is older, and that it meets the min version). Setting it back to a lower number afterwards stops offering it to devices that have not taken it yet.
- **Default:** 10 in every upload form and when a release is offered from a stored file. A manually published release uses the value you type.
- **If set badly:** 10 percent of a pilot ring that has only a handful of machines often means none of them. Setting 100 on a stable release updates the whole fleet on the next check-ins. A rollout of 0 keeps a release in the list but offers it to nobody. A failed or rolled-back version stays skipped on the devices that reported it, even at 100 percent.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

**Note.** The page text says a device receives a release "only when it falls inside the rollout percentage for its ring". The code does not take the ring into the bucket (see the calculation above); the ring only limits which releases a device may see.

#### GitHub token and build hosts
- **What it affects:** who can start a build of the agent from this server, and where the built files come from.
- **Default:** no token and no build host. Without a token the card shows three manual steps (start the build on GitHub, wait about ten minutes, press **Check for updates**, then **Publish**).
- **Example:** create a fine-grained token on the one repository with only **Actions: Read and write**, paste it, press **Save token**. The server tests it and stores it encrypted. For a build host, press **Add build host**, copy the token (shown once) into `/etc/rivetit/build-host.conf` on the Linux build computer, and it polls this site every minute.
- **If set badly:** a token with more rights than needed is a larger risk if the database is exposed. The build host account needs Docker, which is root-equivalent for that account; the card says so and the one-line installer creates a locked-down account. A repository other than your own may be the default `TheTractorHacker/rivet-core`; point it at the repository you trust before you save a token. Rotating a host token invalidates the old one.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

---

## Checks tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Checks**. **Permission:** administrator role (`rmm.admin`). **Turn on:** the RMM module (Overview tab). Checks are sent to every enrolled device; a policy (Security and policy tab, feature **Policies**) can replace them for a client, site, group, tag or one device.

![Checks tab](../images/reference/endpoints/03-checks.png)

*Figure 3: What the agent checks. Pick a ready-made set, then adjust the options.*

The check schedule is edited as plain options, never as JSON. A stored check that these options cannot express (a CPU, web address or certificate check, a disk check on one drive, a service that must be stopped) is listed under "Other checks already in your schedule", keeps running as stored, and is removed only if you untick it. **Nothing changes until you press Save settings** (the same form as the Overview tab). The saved list is shown read-only under "Advanced: technical view of the saved schedule".

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Start from a ready-made set** (Recommended, Light, Strict, Restore defaults) <!--x:settings_endpoint_agent.php#cs[reset]--> | Recommended | Fills the options below. Recommended: low disk space, a waiting restart and three core Windows services every 15 minutes. Light: very low disk space and the event log, once an hour. Strict: earlier disk warning, more services, every 5 minutes. **Restore defaults** clears the stored schedule so the built-in one applies again. |
| **How often to check** <!--x:settings_endpoint_agent.php#cs[every]--> | Every 15 minutes | Every 5 minutes, 15 minutes, 30 minutes or hour (a stored value such as 2 hours is kept as an extra choice). More often finds problems sooner and sends more traffic. |
| **Low disk space** <!--x:settings_endpoint_agent.php#cs[disk_on]--> | On | Warns when a disk is nearly full; it turns critical at about half the free-space figure below. |
| **Warn me when free space falls below** <!--x:settings_endpoint_agent.php#cs[disk_free]--> | 15% free | 5, 10, 15, 20, 25 or 30 percent free. Raise it for file servers that grow fast. |
| **Waiting for a restart** <!--x:settings_endpoint_agent.php#cs[reboot_on]--> | On | Warns while Windows has changes that finish only after a restart; clears itself after the restart. |
| **Important services stopped** (tick boxes) <!--x:settings_endpoint_agent.php#cs[svc][]--> | Windows event log, Windows Update, Microsoft Defender, Windows time service | Alerts when a ticked service stops or is missing. Also offered: Print Spooler, Remote Desktop, Veeam Agent for Windows, and for Linux SSH server, cron, chrony and rsyslog. A check ticked for one OS is only sent to devices of that OS (up to 30 services in all). |
| **Add another service (one name per line)** <!--x:settings_endpoint_agent.php#cs[svc_extra]--> | empty | Service names, not display names (on Windows read the service's properties; on Linux the unit name such as `nginx`). Letters, digits and `. _ @ $ -` and spaces, up to 128 characters each. |
| **A new name added here is a service on** <!--x:settings_endpoint_agent.php#cs[svc_extra_os]--> | Windows | The platform the extra names are checked on. |
| **Advanced: run your own script** (name, stop-after time, script body) <!--x:settings_endpoint_agent.php#cs[scripts]--> | none | A check script of up to 8 KiB, stopped after 10, 30 or 60 seconds. It reports OK on exit 0, warning on 1 and failure on anything else. [Details](#advanced-run-your-own-script). |
| **Other checks already in your schedule** (tick boxes) <!--x:settings_endpoint_agent.php#cs[keep][]--> | all kept | Shown only when such checks exist. Untick one to remove it from the schedule. |
| **Clean up checks that no longer apply** (button) | - | Removes the stored results of checks a device is no longer given (the other OS's checks, checks taken off the schedule) and resolves their open alerts with "This check no longer applies to the device"; no ticket is created. Safe to press again. Without it this happens at each device's next check-in. |

#### Advanced: run your own script
- **What it affects:** every enrolled computer runs the script on the check schedule, as the agent's account (SYSTEM or root).
- **Default:** none. Up to 10 script checks.
- **Example:** a short PowerShell that exits 1 when a backup folder is older than a day, so the device shows a warning.
- **If set badly:** a script that hangs is stopped at its time limit and counts as a failure; a script that deletes or changes data does it on the whole fleet. The server signs the script before it is sent, but it does not review what the script does. Only add code you wrote or fully trust.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md).

---

## Remote and Mesh tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Remote and Mesh**. **Permission:** administrator role (`rmm.admin`). Technicians use the result with the permission "RMM remote connect" (and, for the remote tools, RMM scripts level 3). **Turn on:** the RMM module. The tab has three cards: **Remote tools**, **File transfer** and **MeshCentral remote access**. The tab shows an amber dot until MeshCentral is configured.

![Remote and Mesh tab](../images/reference/endpoints/04-remote-and-mesh.png)

*Figure 4: Remote tools and File transfer cards (demo, MeshCentral not yet set up).*

### Remote tools

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Allow the remote tools (services, processes, terminal and files)** <!--x:settings_endpoint_agent.php#feature_remote_tools--> | Off | Lets technicians list and restart services, list and end processes, and open a terminal or file browser through MeshCentral. Nothing runs until a technician starts an action. [Details](#allow-the-remote-tools). Saved with **Save remote tools settings**. |
| **Level 3 script users with remote access may use the remote tools** <!--x:settings_endpoint_agent.php#remote_manage_lvl3--> | Off | Administrators can always use the tools. A technician needs RMM scripts level 3, the "RMM remote connect" permission and this box. Uploading a file to a device and changing these settings stay administrator-only. |

#### Allow the remote tools
- **What it affects:** the Services, Processes, Terminal and Files actions on a device page.
- **Default:** off.
- **Example:** a technician at level 3 restarts the print spooler on a client PC. The action asks for confirmation, is sent once and never retried, and the audit log records who did it on which device.
- **If set badly:** a terminal is a shell on the device, and stopping a service or ending a process can interrupt the person using the computer. The agent refuses to stop itself or a short list of critical services. Older agents do not announce the service and process managers; the card shows how many devices do.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

### File transfer

Copies one file from a device to the server so a technician can download it, and lets an administrator send one file to a device. It is off until you turn it on and name folders.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Allow file transfer** <!--x:settings_endpoint_agent.php#feature_filetransfer--> | Off | The master switch. [Details](#allow-file-transfer). |
| **I understand, and my security policy permits file transfer** <!--x:settings_endpoint_agent.php#accept_filetransfer_risk--> | unticked | Required each time you switch file transfer on; without it the save is refused. |
| **Windows devices** <!--x:settings_endpoint_agent.php#allow_windows--> | empty | Folders a transfer may touch on Windows, one per line, at most 10. Each must be at least two levels deep (for example `C:\Data\Shared`). A whole drive is refused. |
| **Linux devices** <!--x:settings_endpoint_agent.php#allow_linux--> | empty | The same for Linux, for example `/srv/shared`. `/etc`, `/root` and `/home` are refused. |
| **Largest file** (+ unit) <!--x:settings_endpoint_agent.php#transfer_max_bytes--><!--x:settings_endpoint_agent.php#transfer_max_bytes_unit--> | 50 MB | From 1 KB to 512 MB. The agent has the same hard cap. |
| **Keep a transfer for** (+ unit) <!--x:settings_endpoint_agent.php#transfer_ttl_s--><!--x:settings_endpoint_agent.php#transfer_ttl_s_unit--> | 1 day (24 hours) | From 10 minutes to 7 days. The stored copy is deleted after this. |
| **Space for stored transfers** (+ unit) <!--x:settings_endpoint_agent.php#transfer_store_max_bytes--><!--x:settings_endpoint_agent.php#transfer_store_max_bytes_unit--> | 1 GB | From 1 MB to 100 GB. A new transfer is refused when it would not fit. 1 MB means 1,048,576 bytes. |
| **Create folder** (button) | - | Creates the transfer folder (`backups/endpoint-transfer` by default) with mode 0700. Safe to press twice. The folder is blocked from the web and is not part of the in-app backup. |

#### Allow file transfer
- **What it affects:** whether files can leave managed devices (to the server, for download by a technician) or be put on them (by an administrator).
- **Default:** off, with no folders listed. Nothing is allowed until folders are listed.
- **Example:** allow `C:\Data\Shared` on Windows and `/srv/shared` on Linux, keep the 50 MB limit and one day of retention.
- **If set badly:** anything inside an allowed folder can leave the device, including documents with customer or personal data, and a file sent to a device can be a program that runs later. Password databases (`*.kdbx`), private keys and certificates, the `.ssh` and `.gnupg` folders, system credential stores, `/proc`, `/sys`, `/dev`, page and hibernation files and the agent's own files are refused on the server and again on the device and cannot be unlocked here. Every transfer is audited, but a copied file cannot be un-copied.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md), [Credentials and vault](../14-credentials-and-vault.md).

### MeshCentral remote access

Technicians open a one-click session from the device or asset page. RivetMSP signs a MeshCentral login token for **one limited MeshCentral account** (no shared administrator credential) at the moment of the click; nothing is stored or logged. A **Remote access (MeshCentral) setup** link at the top of the page opens the five-step wizard (next section), which saves the same settings.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable remote sessions through MeshCentral** <!--f:settings_endpoint_agent.php#mesh_enabled--> | Off | When off, the Remote buttons stay disabled. It also drives the "remote" feature of the module. |
| **MeshCentral address** <!--f:settings_endpoint_agent.php#mesh_url--> | empty | The web address you sign in to MeshCentral with: `https://` only, no user name, no path, no query. A bad address refuses the save. |
| **Domain** <!--f:settings_endpoint_agent.php#mesh_domain--> | empty | Only if your MeshCentral serves your account under its own domain name. Usually empty. |
| **MeshCentral account** <!--f:settings_endpoint_agent.php#mesh_account_template--> | `rivetit-support` | The MeshCentral user the login token is for. `{username}` or `{user_id}` in the text gives one account per technician. |
| **Session policy** <!--f:settings_endpoint_agent.php#mesh_policy--> | Unattended | Unattended, Attended (user consent) or Both. The consent prompt itself is enforced by the MeshCentral device group settings. |
| **Login token key** <!--f:settings_endpoint_agent.php#mesh_login_key--> | not saved | Write-only; leave empty to keep the stored key. [Details](#login-token-key). |
| **Token lifetime (s)** <!--f:settings_endpoint_agent.php#mesh_token_ttl_s--> | 300 | Allowed 60 to 3600. Informational: MeshCentral applies its own login token timeout. |
| **Hide MeshCentral interface elements (0 to 255)** <!--x:settings_endpoint_agent.php#mesh_hide--> | 31 | MeshCentral's hide bitmask for the screen view: 1 header, 2 top bar, 4 footer, 8 titles, 16 left bar and device list, 32 back button. 31 shows only the remote screen; 0 is the full MeshCentral. Not yet checked against a live MeshCentral version. |
| **Hide for Terminal and Files (optional)** <!--x:settings_endpoint_agent.php#mesh_hide_tools--> | empty | Same bitmask for the terminal and file views. Empty means the same value as above. |
| **Device group id secret** (with **Show the group id**) <!--x:settings_endpoint_agent.php#mesh_group_id--> | empty | Paste the download address MeshCentral shows (device group, Add Agent, Windows 64-bit) or only its 64-character `meshid`. Write-only. [Details](#device-group-id-and-certificate-pin). |
| **Mesh server certificate pin** (with **Read it from the server**) <!--x:settings_endpoint_agent.php#mesh_server_cert_pin--> | empty | SHA-384 (96 hex) or SHA-256 (64 hex) of the server certificate. Leave empty for a public CA such as Let's Encrypt. [Details](#device-group-id-and-certificate-pin). |
| **Offer the agent's node for approval when it differs from a node an administrator mapped by hand** <!--x:settings_endpoint_agent.php#mesh_auto_map_overwrite--> | Off | Off keeps your hand-set node and shows a hint. On also shows the node the agent reports as waiting for approval, with an Approve button. A node already mapped to another live device is never taken over. |
| **Agent id for each platform** (linux/386, linux/amd64, linux/arm64, windows/386, windows/amd64, windows/arm64) <!--x:settings_endpoint_agent.php#mesh_agent_id[linux/386]--><!--x:settings_endpoint_agent.php#mesh_agent_id[linux/amd64]--><!--x:settings_endpoint_agent.php#mesh_agent_id[linux/arm64]--><!--x:settings_endpoint_agent.php#mesh_agent_id[windows/386]--><!--x:settings_endpoint_agent.php#mesh_agent_id[windows/amd64]--><!--x:settings_endpoint_agent.php#mesh_agent_id[windows/arm64]--> | empty (built-in numbers) | MeshCentral numbers its agent downloads by platform (1 to 255). Change one only if your MeshCentral version uses a different number. The Windows x64 number (4) was checked against a real MeshCentral; the Linux numbers were not. |
| **Extra install arguments** (linux, windows) <!--x:settings_endpoint_agent.php#mesh_install_arg[linux]--><!--x:settings_endpoint_agent.php#mesh_install_arg[windows]--> | empty (built-in arguments) | Words added to the Mesh install command, separated by spaces. Verify against your own Mesh server before a fleet rollout. |
| **Save** / **Save and test connection** | - | The test contacts the saved address and reports whether MeshCentral answered. |

#### Login token key
- **What it affects:** the one-click sign-in from RivetMSP to MeshCentral. Anyone with the key can mint a login for the account above.
- **Default:** not saved.
- **Example:** on the MeshCentral server run `node node_modules/meshcentral --loginTokenKey` and paste the printed key (a hexadecimal string). The key is stored encrypted and never shown again.
- **If set badly:** a wrong key makes every Remote click open the MeshCentral login page instead of the device. Rotate the key in MeshCentral, then paste the new one; leaving the box empty keeps the old one.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

#### Device group id and certificate pin
- **What it affects:** which MeshCentral group new agents join, and whether the installer trusts your Mesh server's certificate.
- **Default:** both empty.
- **Example:** with a public certificate leave the pin empty (it renews every 60 to 90 days and a pin would break). For a private CA or a self-signed certificate press **Read it from the server**, compare the fingerprint with the one MeshCentral shows, then save it as the pin. The button only proposes a pin and never saves it.
- **If set badly:** the group id is like an invitation key: anyone who has it and can reach your Mesh server can download an agent that joins the group. A pin on a certificate that renews breaks installs at every renewal. A pasted download address for a host other than the saved MeshCentral address is saved with a warning.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

---

## Remote access (MeshCentral) setup wizard

**Where:** Administration → Settings → Connections & data → **Remote access (MeshCentral) setup**. **Permission:** administrator role. **Turn on:** the RMM module.

![Remote access setup wizard](../images/reference/endpoints/10-mesh-wizard.png)

*Figure 5: Step 1 of the wizard (demo, nothing saved yet, "0 of 5 steps done").*

Above the steps a collapsible **Don't have a MeshCentral server yet? How to get one** helper (open until an address is saved) explains what MeshCentral is, what to have ready, first-account and sign-up hardening, reverse-proxy and WebSocket rules and the Linux / BSD agent choice; it is text only and has no settings. Five steps with a green tick each (steps 2 and 5 cover Linux servers too): connect the server, create the device group, set how installers trust the server, tick **Also install the MeshCentral agent** in the installer, and test Remote on one enrolled device. The wizard saves the same settings as the Remote and Mesh tab through the same code (`RmmAdmin::saveMesh`); the names below are the wizard's own form fields.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Turn on remote access** <!--x:rmm_mesh_wizard.php#mesh_enabled--> | ticked while no address is saved | Same as **Enable remote sessions through MeshCentral**. The wizard pre-ticks it until an address is saved, so the first **Save** switches remote access on. |
| **MeshCentral address** <!--x:rmm_mesh_wizard.php#mesh_url--> | empty | Same as on the Remote and Mesh tab; `https://` only. |
| **Domain (usually empty)** <!--x:rmm_mesh_wizard.php#mesh_domain--> | empty | Same as on the Remote and Mesh tab. |
| **Login token key** <!--x:rmm_mesh_wizard.php#mesh_login_key--> | not saved | Write-only, always shown empty. |
| **Device group address or id secret** (with **Show it**) <!--x:rmm_mesh_wizard.php#mesh_group_id--> | empty | Paste the whole download address or the 64-character id; RivetMSP picks out the group. |
| **Server certificate pin (optional)** (with **Read it from the server**) <!--x:rmm_mesh_wizard.php#mesh_server_cert_pin--> | empty | Same as the pin above. Save step 1 first so the button knows the address. |
| **Save**, **Save and test connection**, **Save the device group**, **Save trust setting** | - | One button per step (`wiz_save1`, `wiz_test`, `wiz_save2`, `wiz_save3`); **Read it from the server** only proposes a pin. |

**Note.** The wizard's own text says the token key is "a hexadecimal string"; MeshCentral prints it that way and the server stores it lowercased and encrypted. The Troubleshooting list at the bottom of the wizard covers "Remote opens the MeshCentral home page instead of the device" (the node id is not mapped, or the Mesh agent is not installed), certificate errors, and "the server answered HTTP 404".

---

---

The Inventory and logs, Patching, Software deployment, Hypervisors and Security and policy tabs continue in [part 2](08-endpoints-and-rmm-b.md).
