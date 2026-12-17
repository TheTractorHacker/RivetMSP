# Endpoints, RMM and device integrations: settings reference (part 2)

Part 2 of the Endpoint agent settings reference: the **Inventory and logs**, **Patching**, **Software deployment**, **Hypervisors**, **Security module** and **Security and policy** tabs of Administration → Settings → Connections & data → **Endpoint agent**. [Part 1](08-endpoints-and-rmm-a.md) covers the module switch, service defaults, Agent updates, Checks, Remote and Mesh and the MeshCentral wizard, including the rules that apply to the whole page (permission, clamped numbers, audit). How to read the tables is explained there: one row per setting, a detailed block for the ones that touch security, data, updates or outside systems.

- [Inventory and logs tab](#inventory-and-logs-tab)
- [Patching tab](#patching-tab)
- [Software deployment tab](#software-deployment-tab)
- [Hypervisors tab](#hypervisors-tab)
- [Security module tab](#security-module-tab)
- [Security and policy tab](#security-and-policy-tab)

---

## Inventory and logs tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Inventory and logs**. **Permission:** administrator role (`rmm.admin`). **Turn on:** the RMM module; each card has its own switch (all off on a fresh install except "Send extra health details"). Each card has its own **Save** button.

![Inventory and logs tab](../images/reference/endpoints/05-inventory-and-logs.png)

*Figure 6: The first two cards of the tab: Software inventory and history, and Change monitoring. Log collection, Scale settings, Metric storage, Data store and External metric store follow below.*

The tab has seven cards. The first three collect data from devices; the last four only matter for large installs.

### Software inventory and history

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Collect installed software** <!--f:settings_endpoint_agent.php#inventory_software--> | Off | Agents report installed software (registry uninstall entries on Windows; dpkg, rpm, snap and flatpak on Linux). It shows on each device's Software tab and feeds the fleet filters and the outdated-software report. Switching it off makes agents stop within one check-in. Needs agent RivetCore 1.0.0-rc.9 or later. |
| **Check history retention (days)** <!--f:settings_endpoint_agent.php#check_history_days--> | 7 | How long each check keeps its status trend (the dots on the device page). 0 records none; allowed 0 to 365. |
| **Software change history retention (days)** <!--f:settings_endpoint_agent.php#software_history_days--> | 365 | How long installs, upgrades and removals are kept (1 to 3650). Raise it if you must show what was on a machine a year ago. |
| **Send extra health details** <!--f:settings_endpoint_agent.php#metrics_extended--> | On | Memory and disk sizes, load per core, disk activity, network errors and battery. They fill the charts on the device page and add about 15 readings per device per check-in. Turn it off to keep less data. |

### Change monitoring

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Record changes on enrolled computers** <!--f:settings_endpoint_agent.php#change_monitor--> | Off | Records what changed and when: watched configuration files and folders, registry values, local administrators and scheduled tasks (Windows). Shown on the device's Changes tab. This release has the switch and the read-only list; choosing exactly what is watched comes later. [Details](#record-changes-on-enrolled-computers). |
| **I understand what is stored and where (needed to turn it on)** <!--f:settings_endpoint_agent.php#accept_change_storage--> | unticked | Required to switch change monitoring on; without it the save is refused. |

#### Record changes on enrolled computers
- **What it affects:** what this server's database stores about every monitored device.
- **Default:** off.
- **Example:** with it on, adding a user to the local Administrators group on a client PC creates a record with the user and program, where Windows reports them.
- **If set badly:** the records can contain user names, host names, paths and program command lines, and the lines added to or removed from configuration files. Values that look like secrets are never read, hashed or stored, and credential stores (SAM, SECURITY, shadow files, private keys) are refused, but what remains can still be personal data. The data is capped per device and for the whole fleet, and old records are deleted; watch the storage figure on the card before you turn it on for a large fleet.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

### Log collection

Reads Windows event-log channels and Linux system-log entries on devices and stores them here so technicians can search them and raise alerts on a pattern. It is the heaviest optional part of the RMM and is off until you turn it on. The card ends with "What the limits add up to" (worst case for one device and for the fleet) and a link to the Logs page.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Collect logs from devices** <!--x:settings_endpoint_agent.php#feature_logs--> | Off | Master switch. On the first switch-on, if nobody has ever chosen presets, the recommended compliance presets are stored for you. [Details](#collect-logs-from-devices). |
| **I understand how much this stores, and I will watch the figures below** <!--x:settings_endpoint_agent.php#accept_logs_storage--> | unticked | Required to switch collection on. |
| **Apply compliance baseline** (button) | - | Adds the recommended presets to what is already chosen; never unticks anything. |
| **Windows security event-log presets** (tick boxes) <!--x:settings_endpoint_agent.php#presets[]--> | the seven recommended ones ticked on screen, nothing saved yet | Account changes, Group membership changes, Repeated failed logons, Event log cleared, Scheduled task created or changed, New service installed, Audit policy changed (all "Recommended for compliance") and New device detected (not recommended). A preset reads only events Windows writes: if the matching Advanced Audit Policy subcategory is off on a device, that preset collects nothing from it. An unticked box collects nothing, even with the switch on. |
| **Windows event-log channels** - Channel, Severities, Only these event ids, Only entries containing <!--x:settings_endpoint_agent.php#log_win[0][channel]--><!--x:settings_endpoint_agent.php#log_win[0][levels][]--><!--x:settings_endpoint_agent.php#log_win[0][event_ids]--><!--x:settings_endpoint_agent.php#log_win[0][contains]--> | none | Up to 20 channels. A row with no severity ticked uses Critical, Error and Warning. Event ids and phrases narrow the match (one phrase per line). Use narrow sources. |
| **Linux system log (journald)** - Services, Program names, Severity, Only entries containing <!--x:settings_endpoint_agent.php#log_lin[0][units]--><!--x:settings_endpoint_agent.php#log_lin[0][identifiers]--><!--x:settings_endpoint_agent.php#log_lin[0][min_level]--><!--x:settings_endpoint_agent.php#log_lin[0][contains]--><!--x:settings_endpoint_agent.php#log_lin[0][keep]--> | none | Up to 20 rows. A row with no service and no program name collects every service at the chosen severity (default Warning and worse). An empty list collects nothing beyond the presets. |
| **Keep entries for (days)** <!--x:settings_endpoint_agent.php#logs_retention_days--> | 7 | 1 to 90. Older entries are deleted in small batches. |
| **Most entries per device** <!--x:settings_endpoint_agent.php#logs_device_max_rows--> | 20,000 | 100 to 1,000,000. The oldest are trimmed; a device that overshoots is refused and counted. |
| **Most entries for the whole fleet** <!--x:settings_endpoint_agent.php#logs_fleet_max_rows--> | 2,000,000 | 1,000 to 200,000,000. Compare it with the free space on the database disk. |
| **Entries one device may send per minute** <!--x:settings_endpoint_agent.php#logs_rate_per_min--> | 600 | 10 to 6,000. The agent applies the same budget. |
| **How often a device sends (seconds)** <!--x:settings_endpoint_agent.php#logs_interval_s--> | 60 | 30 to 3,600. Each batch is at most 200 entries. |

#### Collect logs from devices
- **What it affects:** database size and write load, and what personal data sits on this server.
- **Default:** off. At most 20,000 entries per device (about 11 MB worst case at 600 bytes each) and 2,000,000 for the fleet (about 1.1 GB), kept 7 days.
- **Example:** tick the seven recommended presets and add one Windows channel `Application` with only Error and Critical. Check the "What the limits add up to" figures against the free space on the database disk before you save.
- **If set badly:** it multiplies database size and write load by the number of devices, and log text can contain user names, addresses and other personal data. A wide source (Information from every channel) fills the per-device cap in minutes and the oldest entries vanish. Presets that need an audit-policy subcategory collect nothing until that subcategory is on; RivetMSP cannot read a device's audit policy to tell you.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

### Scale settings

For installs with hundreds to many thousands of devices. The defaults suit a small team; change a value only when the Scale and capacity panel on the Agent fleet page tells you to. A refusal shows the allowed range.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Keep fleet figures fresh for (seconds)** <!--x:settings_endpoint_agent.php#cache_fresh_s--> | 15 | Counts and lists on the fleet pages are reused for this long (0 to 3600). 0 turns the cache off. |
| **Then serve the old figure for up to (seconds)** <!--x:settings_endpoint_agent.php#cache_stale_s--> | 300 | While one page view refreshes a figure, others get the old one (0 to 86,400). |
| **Most ingest jobs running at once (0 = no limit)** <!--x:settings_endpoint_agent.php#ingest_max_running--> | 0 | Only used when the ingest mode is "queued"; this install runs "sync". 0 to 10,000. |
| **Ingest jobs one worker takes per pass** <!--x:settings_endpoint_agent.php#ingest_batch--> | 50 | 1 to 200. |
| **Warm start after an outage** <!--x:settings_endpoint_agent.php#warm_on--> | Off | After the module is switched back on or after a long quiet gap, admit only a growing share of check-ins so devices do not all return at once. [Details](#warm-start-and-per-client-check-in-limit). |
| **Ramp length (seconds)** <!--x:settings_endpoint_agent.php#warm_start_s--> | 600 when switched on (0 when off) | 1 to 7,200. |
| **Start with this share of check-ins (%)** <!--x:settings_endpoint_agent.php#warm_start_pct--> | 10 | 1 to 100. Devices that are turned away try again a little later. |
| **A quiet gap of this long counts as an outage (seconds)** <!--x:settings_endpoint_agent.php#warm_quiet_s--> | 120 | 30 to 86,400. |
| **Limit check-ins per client** <!--x:settings_endpoint_agent.php#bucket_on--> | Off | Gives each client a token bucket so one noisy client cannot starve the rest. [Details](#warm-start-and-per-client-check-in-limit). |
| **Burst (tokens)** <!--x:settings_endpoint_agent.php#client_bucket_burst--> | 0 (off); suggested 240 | How many check-ins one client can make at once (up to 1,000,000). Both numbers must be above 0 for the limit to apply. |
| **Refill (check-ins per minute)** <!--x:settings_endpoint_agent.php#client_bucket_per_min--> | 0 (off); suggested 60 | How fast the bucket refills. |
| **Do not refresh an unchanged check more often than (seconds)** <!--x:settings_endpoint_agent.php#check_touch_s--> | 0 | 0 to 3,600. A check result that changes nothing normally still updates its "last reported" time on every check-in; a value above 0 skips that write inside the window. 0 keeps the old behaviour. |

#### Warm start and per-client check-in limit
- **What it affects:** how the server answers a flood of check-ins after an outage, and how much one client's devices may call in.
- **Default:** both off.
- **Example:** with warm start on (600 s, 10 %), after the module is switched back on only about one in ten check-ins is admitted at first, rising over ten minutes. With the per-client limit at 60 per minute and a burst of 240, a client whose 500 devices all restart together is told to retry shortly; other clients are unaffected.
- **If set badly:** a limit lower than a client's normal check-in rate (devices divided by the interval) makes that client's devices look offline. The warm-start gate reads a small state file (`rmm_herd.json`) so a turned-away check-in costs no database query.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

### Metric storage and partitioning

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Check this server** (button) | - | Creates and removes a tiny scratch table to prove the database account may partition. Nothing else is touched. |
| **Days per partition** <!--x:settings_endpoint_agent.php#partition_span_days--> | 1 | 1 to 7. Set before enabling; changing it later affects only partitions created afterwards. |
| **Partitions created in advance** <!--x:settings_endpoint_agent.php#partition_ahead--> | 7 | 1 to 60. Housekeeping keeps this many empty partitions ready. |

Time partitioning is optional, off by default and worth it only for tens of thousands of devices: expired rows are normally deleted in small batches, partitioning drops a whole period instead. It is MariaDB only; once the history is on PostgreSQL the controls are refused.

### Data store

Where the busy RMM tables live. Default **MariaDB** (this application's own database). **PostgreSQL** is optional for very large installs; the recommended single-server form is PostgreSQL on the same machine over its unix socket with peer authentication (no password stored). Not exercised in the demo (no PostgreSQL there); the fields below are from the code and the card text.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Host** <!--x:settings_endpoint_agent.php#host--> | 127.0.0.1 | A host name, an IP address, or a unix socket directory starting with `/` (recommended on the same machine, for example `/var/run/postgresql`). |
| **Port** <!--x:settings_endpoint_agent.php#port--> | 5432 | 1 to 65535. |
| **Database** <!--x:settings_endpoint_agent.php#database--> | empty | Use a database name no other RivetCore edition on the server uses. |
| **Role** <!--x:settings_endpoint_agent.php#user--> | empty | The PostgreSQL role (for example `www-data` for peer authentication). |
| **Password** <!--x:settings_endpoint_agent.php#password--> | empty | Leave blank for peer authentication over a unix socket; required otherwise. Sealed, never stored in the clear. |
| **SSL mode** <!--x:settings_endpoint_agent.php#sslmode--> | prefer | disable, allow, prefer, require, verify-ca or verify-full. Use verify-full (with a CA file) for a database that is not on this machine. |
| **Schema** <!--x:settings_endpoint_agent.php#schema--> | public | The PostgreSQL schema. |
| **I accept an unencrypted or unverified connection to a remote PostgreSQL host** <!--x:settings_endpoint_agent.php#allow_insecure_transport--> | unticked | Only for a remote host you cannot yet set to verify-full or verify-ca. Recorded in the audit log, not stored: it must be given again on every save or test that needs it. |
| **Save connection**, **Test connection** | - | Save stores the connection; test checks it without switching. |
| **New password** (Test and save new password) <!--x:settings_endpoint_agent.php#rotate_password--> | empty | Change the PostgreSQL password there first, then type the same new one here. It is tested against the real connection before it replaces the stored one; a failed test changes nothing. |
| **Switching the data store does not move existing history** <!--x:settings_endpoint_agent.php#acknowledge_no_data_move--> | unticked | Acknowledgement needed to switch to the other store without migrating. Existing history stays in the old store and is no longer shown; switching back shows it again. |
| **Switch to PostgreSQL / Switch back to MariaDB** (buttons) | - | Changes which store is active. [Details](#data-store-and-external-metric-store). |
| **Direction** (MariaDB to PostgreSQL, PostgreSQL to MariaDB), **Dry run**, **Start migration** <!--x:settings_endpoint_agent.php#rmm_ds_migrate_to--> | MariaDB to PostgreSQL | Copies the RMM history between the stores, verifies it, then cuts over, as a background job whose progress the card polls. Retention and rollups pause for the active store meanwhile. Run a dry run first. |

### External metric store

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Copy metric history to an external store** <!--x:settings_endpoint_agent.php#extstore_enabled--> | Off | Copies metric history to a separate time-series database (VictoriaMetrics). Meant for installs well beyond 10,000 devices; below that leave it off. Needs a write address. |
| **Write address** <!--x:settings_endpoint_agent.php#extstore_write_url--> | not set | `https://` only, on a public address (or one listed under allowed webhook networks); no user name or password in the address. |
| **Read address** <!--x:settings_endpoint_agent.php#extstore_read_url--> | not set | For example `https://vm.example.com/select/0/prometheus` (example data). Reads of history use the store first and fall back to RivetMSP's own tables. |
| **Bearer token** <!--x:settings_endpoint_agent.php#extstore_token--> | not set | Sent as `Authorization: Bearer ...`. Stored encrypted and never shown again; empty keeps the saved one. At most 500 characters. |
| **Save external store settings**, **Test connection** | - | The test uses what you typed, or the saved value for any empty field; nothing is written to the store. |

#### Data store and external metric store
- **What it affects:** where every device reading is kept, and whether a copy leaves this server.
- **Default:** MariaDB, external store off.
- **Example:** an install with 12,000 devices migrates to a PostgreSQL database on the same server: save the connection, press **Test connection**, run a **Dry run**, then **Start migration** and watch the progress.
- **If set badly:** switching without migrating makes the existing history disappear from the pages until you switch back. An unencrypted remote connection can be read or downgraded in transit, and the history it carries is sensitive. A bearer token for the external store is a credential; anyone holding it can write to the store.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

---

## Patching tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Patching**. **Permission:** administrator role (`rmm.admin`). Technicians use the result with the patch rights (`rmm.patch.view`, `rmm.patch.manage`, `rmm.patch.install`). **Turn on:** the RMM module, then the **Patch management** switch here. Needs an agent of RivetCore 1.0.0-rc.20 (agent 0.8.0) or later.

![Patching tab](../images/reference/endpoints/06-patching.png)

*Figure 7: Patch management settings with the Live installs switch off (the default).*

Detect first, install gated: a device reports which updates it is missing, a person (or a rule you wrote) approves them, and an installation happens only for approved updates, only where a patch policy allows it, only inside its install window and never faster than the limits below. The agent never restarts a machine by itself. Switching it on adds Patch compliance, Patch approvals and Patch policies to the Endpoints menu and a Patches tab to each device. The card warns that the Windows install path has not been run on a real machine: start with a dry run on one pilot machine.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Patch management** <!--f:settings_endpoint_agent.php#feature_patching--> | Off | Every device is asked about once a day for its list of missing updates (a short read-only check, no download); the list and install history are kept in the database. It installs nothing by itself. |
| **Scan every (hours)** <!--f:settings_endpoint_agent.php#patch_scan_hours--> | 24 | 1 to 168 hours. Scans are spread so a fleet never scans at once. |
| **Overdue after (days)** <!--f:settings_endpoint_agent.php#patch_overdue_days--> | 14 | A critical or security update missing longer than this makes a device non-compliant; twice this is a failure. 1 to 365. |
| **Installs at once, all clients** <!--f:settings_endpoint_agent.php#patch_max_installs--> | 25 | Ceiling on simultaneous patch installs across the whole fleet (1 to 10,000). |
| **Installs at once, per client** <!--f:settings_endpoint_agent.php#patch_max_installs_per_client--> | 5 | Ceiling per client (1 to 1,000). Keeps one client's rollout from using every slot. |
| **Keep history (days)** <!--f:settings_endpoint_agent.php#patch_history_days--> | 365 | Days of patch and install history kept (30 to 3,650). |
| **Let the scheduler install approved updates** <!--f:settings_endpoint_agent.php#patch_live_install--> | Off | Allows automatic installs. [Details](#let-the-scheduler-install-approved-updates). |
| **I understand that updates will be installed on devices without anyone clicking Install** <!--f:settings_endpoint_agent.php#patch_live_confirm--> | unticked | Required only when turning live installs on; without it the save is refused ("tick the confirmation box as well"). |

#### Let the scheduler install approved updates
- **What it affects:** the scheduler's automatic installs across the whole fleet. It does not stop a technician with the install right from pressing **Install now** on one device's Patches tab (with their own confirmation, written to the audit log).
- **Default:** off. While off, the scheduler queues dry runs only, one a day per device.
- **Example:** on, a device whose patch policy allows installing installs its approved updates inside the policy's install window, within the two "Installs at once" limits.
- **If set badly:** updates install and reboots may be needed on devices without anyone clicking. Patches on a server or a line-of-business machine can break software. Turn it on after a dry run on one pilot machine, with a policy window outside working hours.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

---

## Software deployment tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Software deployment**. **Permission:** administrator role (`rmm.admin`). Technicians use the result with `rmm.software.view`, `rmm.software.manage` and `rmm.software.deploy`. **Turn on:** the RMM module, then the **Software deployment** switch. Needs an agent of RivetCore 1.0.0-rc.21 or later.

![Software deployment tab](../images/reference/endpoints/07-software-deployment.png)

*Figure 8: Software deployment settings (live installs off).*

You keep a catalog of packages (a Windows MSI or EXE pinned by its SHA-256, or a package from the machine's own signed apt or dnf repositories), assign a package to everyone, a client, a site, a group, a tag or one device, and a report shows deployed against expected. An installer can only come from a host an administrator listed on the Software catalog page (not here). The card warns that the Windows install path has not been run on a real machine.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Software deployment** <!--f:settings_endpoint_agent.php#feature_software_deploy--> | Off | Adds Software catalog, Software assignments and Software report to the Endpoints menu and a Deployment tab to each device. Once you assign a package, every device in that scope is asked what it has about once a day. Nothing is installed until live installs are on; until then you only see what would be installed. |
| **Ask each device every (hours)** <!--f:settings_endpoint_agent.php#software_detect_hours--> | 24 | How often a device in an assignment's scope reports what it has (1 to 168). Spread so a fleet never answers at once. |
| **Installs at once, all clients** <!--f:settings_endpoint_agent.php#software_max_installs--> | 25 | Simultaneous installs and removals across the fleet (1 to 10,000). |
| **Installs at once, per client** <!--f:settings_endpoint_agent.php#software_max_installs_per_client--> | 5 | Per client (1 to 1,000). |
| **Keep history (days)** <!--f:settings_endpoint_agent.php#software_deploy_history_days--> | 365 | Days of deployment history kept (30 to 3,650). |
| **Let the scheduler install and remove software** <!--f:settings_endpoint_agent.php#software_live_install--> | Off | Allows automatic installs and removals. [Details](#let-the-scheduler-install-and-remove-software). |
| **I understand that software will be installed on and removed from devices without anyone clicking Install** <!--f:settings_endpoint_agent.php#software_live_confirm--> | unticked | Required only when turning live installs on. |

#### Let the scheduler install and remove software
- **What it affects:** the scheduler's automatic installs and removals across the fleet. A technician with the deploy right can still press **Install now** on one device's Deployment tab (with their own confirmation, audited).
- **Default:** off; the scheduler queues dry runs only, one a day per device and package.
- **Example:** on, devices that an assignment reaches (after their ring's delay, outside a "leave this device alone" window, within the limits) get the package installed or removed without anyone clicking Install.
- **If set badly:** an assignment to everyone with a wrong package installs it on the whole fleet. Removing an assignment never uninstalls anything. A package marked "two people" always needs a second person for every assignment and every manual run, whatever this switch says.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md).

---

## Hypervisors tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Hypervisors**. **Permission:** administrator role (`rmm.admin`); viewers need `rmm.hypervisor.view`. **Turn on:** the RMM module, then the **Hypervisor visibility** switch. Needs an agent of RivetCore 1.0.0-rc.29 or later.

![Hypervisors tab](../images/reference/endpoints/08-hypervisors.png)

*Figure 9: Hypervisor visibility settings and the six alert classes.*

With this on, an agent on a Proxmox VE or Hyper-V host also reports its guests, storage and cluster, read-only (no VM configuration, no console and no credential is read). A machine that is not a hypervisor is asked once every 10 minutes whether it is one, and otherwise sends nothing. Nothing here has been run against a real Proxmox VE or Hyper-V host; try one host first.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Hypervisor visibility** <!--f:settings_endpoint_agent.php#feature_hypervisor--> | Off | Adds Hypervisors to the Endpoints menu. A host that announces the capability gets a signed configuration and reports its guests; the data is kept in four tables. |
| **Full report every (seconds)** <!--f:settings_endpoint_agent.php#hypervisor_full_interval_s--> | 600 | Full list of guests (300 to 86,400). |
| **Summary report every (seconds)** <!--f:settings_endpoint_agent.php#hypervisor_summary_interval_s--> | 120 | Short summary of state changes in between (60 to 600). Cannot be above the full interval. |
| **VMs per host, at most** <!--f:settings_endpoint_agent.php#hypervisor_max_vms--> | 1000 | 1 to 1000. |
| **Keep history (days)** <!--f:settings_endpoint_agent.php#hypervisor_retention_days--> | 30 | A missing VM or storage is purged after this long. The form accepts up to 3650 but RivetCore refuses more than 365 (see the Note below). |
| **State changes kept per VM** <!--f:settings_endpoint_agent.php#hypervisor_history_per_vm--> | 20 | How many state changes are kept for each VM. The form accepts 1 to 500; RivetCore accepts 5 to 100 (see the Note below). |
| **Snapshot old after (days)** <!--f:settings_endpoint_agent.php#hypervisor_snapshot_days--> | 7 | A snapshot older than this raises the "snapshot is old" alert (1 to 365). |
| **Backup stale after (days)** <!--f:settings_endpoint_agent.php#hypervisor_backup_days--> | 2 | A VM with no good backup for this long raises the backup alert (1 to 365). |
| **A stopped VM resolves after (hours)** <!--f:settings_endpoint_agent.php#hypervisor_vm_down_resolve_h--> | 24 | After this long a stopped VM is taken as switched off on purpose and its alert resolves (1 to 720). |
| **Storage warning at (%)** <!--f:settings_endpoint_agent.php#hypervisor_storage_warn_pct--> | 85 | Cannot be above the critical percent. [Details](#hypervisor-thresholds). |
| **Storage critical at (%)** <!--f:settings_endpoint_agent.php#hypervisor_storage_crit_pct--> | 95 | 1 to 100. |
| **Alert classes**: A VM stops unexpectedly, A VM's backup failed or is stale, A snapshot is old, Storage is low on space, A ZFS pool or Ceph is degraded, A cluster lost quorum <!--x:settings_endpoint_agent.php#hypervisor_alert_vm_down--><!--x:settings_endpoint_agent.php#hypervisor_alert_backup--><!--x:settings_endpoint_agent.php#hypervisor_alert_snapshot--><!--x:settings_endpoint_agent.php#hypervisor_alert_storage--><!--x:settings_endpoint_agent.php#hypervisor_alert_pool--><!--x:settings_endpoint_agent.php#hypervisor_alert_quorum--> | all On | Switch off one class without turning the module off. The event still fires for audit; only the check, and so the alert, is not raised. |

**Note.** Several of these boxes accept a wider range than RivetCore does. If you type a value RivetCore refuses (for example 500 state changes per VM) the save is refused with a message such as "Limit hypervisor_history_per_vm must be a whole number from 5 to 100" and nothing from the form is saved. This comes from reading the code (`RmmSettings::LIMIT_RANGES`); it was not tried on the demo, because saving a settings form is not done there.

#### Hypervisor thresholds
- **What it affects:** when a guest, snapshot, backup or storage problem raises an alert (through the normal alert pipeline, with the debounce from the Overview tab).
- **Default:** warning 85 percent, critical 95 percent, snapshot 7 days, backup 2 days.
- **Example:** a Proxmox storage at 88 percent raises a warning; at 96 percent a critical alert. A VM backed up four days ago raises the backup alert at the default of 2.
- **If set badly:** a warning percentage above the critical one is refused ("must not exceed the critical one"), and so is a summary interval above the full interval. Setting snapshot or backup days very high hides stale snapshots and missed backups.
- **See also:** [RMM patching, software and remote](../27-rmm-patching-software-remote.md), [Alerts, backups and the network panel](../28-alerts-backups-network-panel.md).

---

## Security module tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Security module** (between Hypervisors and Security and policy). **Permission:** administrator role (`rmm.admin`); a save is audited under the module RMM as "Settings Changed". **Turn on:** the RMM module. Everything on this tab is **off by default**. With the parent switch off there is no menu entry, no page, no scheduled work and no database write for the Security module.

![Security module tab](../images/reference/endpoints/09a-security-module.png)

*Figure 10: The Security module card. (1) Security, (2) Provider connections and findings, (3) Wazuh, (4) ClamAV, (5) Configuration management, (6) the Security connections button (a Wazuh form per client).*

The task walk-through of everything these switches turn on is [The Security module](../38-security-module.md); how it works inside is [How the Security module works](../concepts/22-security-module-how-it-works.md). Working the findings those switches produce, with their filters and status buttons, is in [Findings and Threat detections](../38b-findings-and-threat-detections.md), and the ClamAV and Quarantine tabs those switches add are in [ClamAV scans and Quarantine](../38c-clamav-scans-and-quarantine.md).

The tab is one card with five switches and one **Save Security module settings** button, then a **Connections** block with the **Security connections (Wazuh)** button. The switches nest as the card shows them. A child counts only while its parent is on, and the form enforces that when you save: a parent that is off turns its children off in the same save, so the stored value never says on under an off parent. RivetCore checks the same rule again on every save. The audit line lists the switches that end up on.

### The five switches

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Security (`security_config`)** <!--f:settings_endpoint_agent.php#feature_security_config--> | Off | The parent switch. Turning it on shows the Security section in the menu to technicians whose role allows it, and adds a **Security** tab to a computer's page. Turning it off turns the other four switches off. |
| **Provider connections and findings (`security_providers`)** <!--f:settings_endpoint_agent.php#feature_security_providers--> | Off | Needs Security. Cost: a health check of each connection and a pass over findings about every five minutes; findings and device state are kept in the database. Adds the Overview, Endpoint security, Managed agents, Threat detections, Findings and Reports tabs to the Security menu. Turning it off turns Wazuh and ClamAV off. |
| **Wazuh (`wazuh`)** <!--f:settings_endpoint_agent.php#feature_wazuh--> | Off | Needs Security and Provider connections. Connects each client to its own Wazuh manager (the Manager API, optionally the Indexer): health, agents linked to your devices by host name, groups, and vulnerability, configuration-assessment and file-integrity counts as findings. Needs Wazuh 5.x. It reads; the only thing it changes is Wazuh groups, and only for administrators (see [Managed agents](../28e-managed-agents.md)). The card states that it has not been run against a real Wazuh manager yet: try one client first. [Details](#wazuh-and-clamav-switches). |
| **ClamAV (`clamav`)** <!--f:settings_endpoint_agent.php#feature_clamav--> | Off | Needs Security and Provider connections. Scans on demand or on a schedule through the endpoint agent, with quarantine (restore, false positive, delete) and signature age. Needs an agent built with the ClamAV jobs and ClamAV installed on the computer. The card states that it has not been run on a real machine yet: try one pilot computer first. [Details](#wazuh-and-clamav-switches). |
| **Configuration management (`config_management`)** <!--f:settings_endpoint_agent.php#feature_config_management--> | Off | Needs Security only (not Provider connections). Profiles, revisions, approvals and staged deployments of a security tool's configuration, with a drift check every six hours. A manager's change waits for a super admin or another manager (a role with scripts level 3 while **Technicians with RMM scripts level 3 may approve runs** is on); a super admin's needs none; nobody approves their own change. Technicians and viewers cannot open the pages. Adds Administration → Configuration (administrators and managers). The card states that the agent-side apply has not run on a real machine yet. |
| **Save Security module settings** (button) <!--x:settings_endpoint_agent.php#save_security_module--> | - | Saves the five switches together. When nothing differs from the stored state it answers "No change to save." and writes nothing. |

#### Wazuh and ClamAV switches
- **What it affects:** whether the Security menu shows Wazuh and ClamAV pages, whether the five-minute health and findings pass runs for them, and whether the Security connections page opens.
- **Default:** off.
- **Example:** turn on Security, Provider connections and Wazuh, then connect one pilot client on the Security connections page before any other client.
- **If set badly:** a switch left on without a working connection only shows "Not connected" or a down health pill; nothing is deleted when you turn a switch off. ClamAV on a computer without ClamAV, or with an agent built without the ClamAV jobs, queues jobs the computer cannot answer.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md), [Managed agents (Wazuh)](../28e-managed-agents.md), [ClamAV scans and Quarantine](../38c-clamav-scans-and-quarantine.md).

### Security connections (Wazuh)

Opened by the **Security connections (Wazuh)** button, or at `/admin/settings_security_connections.php`. The button is greyed out, with the hint "Turn on Security, Provider connections and Wazuh first.", until the three switches are on. A direct visit while the module or one of the three switches is off shows a notice that names the switch and points back to this tab. The page is for administrators; technicians see a read-only status on Security → Wazuh with an **Edit in Administration** link for administrators. Every call also goes through RivetCore as the signed-in user, which checks the switches, the client scope and the abilities `security.manage` and `wazuh.manager.edit`.

![Security connections: Wazuh](../images/reference/endpoints/09b-security-connections.png)

*Figure 11: The connection form for one client, not yet connected (demo; there is no Wazuh manager behind the demo). (1) Manager API URL, (2) Manager API password, (3) Pinned CA certificate, (4) Internal networks.*

A **Client** box at the top chooses whose connection you edit; each client has its own manager. The card header shows **Not connected**, **Enabled** or **Disabled**. If the install has no encryption key file, the page shows "Connections are stored sealed, and this install has no encryption key file yet, so Wazuh cannot be connected" and no form; create the key under Administration → Security → Encryption keys first.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Client** (box at the top) | first client you may see | Switches the form to another client. It submits when you pick one. |
| **Manager API URL (https, port 55000)** <!--x:settings_security_connections.php#manager_url--> | empty, required | The address of the Wazuh Manager API. Must be `https://`, without a user name or password in it; at most 2,048 characters. |
| **Manager API user** <!--x:settings_security_connections.php#api_user--> | empty, required | The Wazuh API account Rivet logs in with. |
| **Manager API password** <!--x:settings_security_connections.php#secret_api_password--> | Not set, required for a new connection | Stored sealed and never shown again. Once set, the box says "Set. Leave empty to keep it." and a tick box **Remove the stored value** appears. At most 1,024 characters. |
| **Indexer URL (https, port 9200)** <!--x:settings_security_connections.php#indexer_url--> | empty | Optional. The Wazuh Indexer. Same address rules as the manager URL. When it is set, an Indexer user and password are required. |
| **Indexer user** <!--x:settings_security_connections.php#indexer_user--> | empty | Required only when an Indexer URL is set. |
| **Indexer password** <!--x:settings_security_connections.php#secret_indexer_password--> | Not set | Stored sealed, same handling as the manager password. Required only when an Indexer URL is set. |
| **Dashboard URL (for links)** <!--x:settings_security_connections.php#dashboard_url--> | empty | Optional `https://` address of the Wazuh dashboard, used to link from a finding or agent to it. |
| **Dashboard link template ({agent_id}, {kind})** <!--x:settings_security_connections.php#dashboard_link_template--> | empty | Optional `https://` address pattern in which `{agent_id}` and `{kind}` are replaced when a link is built. A value that is not an `https://` address once the placeholders are filled in is refused. |
| **Pinned CA certificate (PEM); empty uses the system store** <!--x:settings_security_connections.php#ca_pem--> | empty | Paste the PEM of the CA that signed the manager's certificate when it is private or self-signed. Must be a valid certificate (`-----BEGIN CERTIFICATE-----`). Leave empty to trust the server's system certificate store. [Details](#wazuh-connection-security). |
| **Internal networks the manager may live in (CIDR)** <!--x:settings_security_connections.php#allowed_networks--> | empty | One address or CIDR per line (up to 50), for example `10.0.0.0/24`. An internal manager needs its network listed here. Only a super administrator can change it; for other administrators the box is read-only and the stored list is kept. [Details](#wazuh-connection-security). |
| **Connection enabled** <!--x:settings_security_connections.php#enabled--> | On | Switch for this client's connection. Off keeps the saved settings and stops reading from the manager. |
| **Connect** / **Save** (button) | - | **Connect** creates the connection ("Connected. Use Test connection to check it."); **Save** changes an existing one ("Connection saved."). A refused value comes back as "The settings are not valid:" with the first reasons. |
| **Test connection** (button) | - | Shown once a connection exists. Asks the manager for its health now. The message is "The manager answered and looks healthy." or "The manager reports:" with the status and a reason. A manager that answers but is not healthy is shown as information, not as a failed request. |
| **Remove connection** (button) | - | Shown once a connection exists; asks for confirmation. Deletes the stored passwords and the connection. Linked agents and findings stay. |

#### Wazuh connection security
- **What it affects:** which addresses Rivet will call and whom it trusts when it does.
- **Default:** no connection; no network listed; the system certificate store.
- **Example:** `https://wazuh.birchwood.example:55000` as the manager URL, a read-only API user, the PEM of the client's internal CA, and `10.20.0.0/24` under Internal networks (example data).
- **If set badly:** a manager outside the listed networks is refused; loopback, link-local and cloud-metadata addresses are never allowed whatever you list. A wrong pinned CA makes every call fail the certificate check. Passwords are never read back, so a wrong one is replaced, not corrected. Which Wazuh role the API user needs has not been verified; a 403 from the manager is reported as "the API user is not allowed".
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

### Configuration management pages

Opened at **Administration** → **Configuration** (`/admin/config_profiles.php` and the five `/admin/config_*.php` pages beside it; the old `/agent/config_*.php` addresses redirect with HTTP 302) while the **Configuration management** switch is on. Only administrators and managers (RMM scripts level 3 while the level 3 switch is on) may open them; technicians and viewers are refused on every page and on the form handler. These pages have no settings of their own to save; the boxes below are the fields you fill in. Every action goes through RivetCore as the signed-in user, which checks the switch, the client and the ability again. The walk-through is [Configuration management](../38e-configuration-management.md).

![Profiles and templates](../images/security-module/38e-01-profiles.png)

*Figure 11b: The Profiles and templates tab with its New profile form. Example data.*

| Field | Default | What it does, and when to change it |
|---|---|---|
| **Client** (list on every tab) <!--x:config_profiles.php#client_id--> | first client you may see | Chooses whose profiles, revisions, deployments and drift you see. It submits when you pick one. |
| **Name** (New profile) <!--x:config_profiles.php#name--> | empty, required | The profile's name, up to 120 characters. |
| **Tool** <!--x:config_profiles.php#provider--> | first tool whose switch is on | **ClamAV** or **Wazuh**. Only ClamAV settings can be deployed so far. |
| **Format** <!--x:config_profiles.php#format--> | JSON | JSON is the only choice. ClamAV settings are one object such as `{"clamd.MaxThreads": 8}`. |
| **Settings** (New profile and Editor) <!--x:config_editor.php#body--> | `{}` | The settings text, up to 1 MiB. No password or other secret is accepted. In the Editor, **Save draft**, **Validate** and **Publish revision** all work on the saved text. |
| **Profile** (Revisions tab) <!--x:config_revisions.php#profile_id--> | none | Chooses whose revisions to list. It submits when you pick one. |
| **Reason (optional)** (Pending approvals) <!--x:config_approvals.php#reason--> | empty | Up to 200 characters, kept with the decision and shown in the **Approval** column of **Revisions**. Used by **Approve** and **Reject**. |
| **Revision** (New deployment) <!--x:config_deployments.php#revision_id--> | first approved revision | Only revisions that are approved or needed no approval are offered. |
| **Computers** and **Test first** (New deployment) <!--x:config_deployments.php#device_ids--> | none ticked | The linked computers of the client. A ticked computer receives the revision; one that also has **Test first** ticked is in the test wave and goes first. A deployment holds 1 to 1000 computers. |
| **Open, Accepted, Ignored, Resolved, All** (Drift) <!--x:config_drift.php#status--> | Open | Filters the drift list. |

#### Configuration management pages: buttons
- **What it affects:** the profiles, revisions, approvals and deployments of one client, and through a deployment the ClamAV files on that client's computers.
- **Default:** nothing exists until you create it; no button sends anything to a computer except **Start**, **Promote to the rest**, **Retry** and **Roll back**.
- **Example:** write `{"clamd.MaxThreads": 8}`, **Save draft**, **Validate**, **Publish revision**. As an administrator it needs no approval, so create a deployment with one computer ticked **Test first**, **Start**, wait for **Successful**, then **Promote to the rest**.
- **If set badly:** a setting the tool does not accept is refused when you validate or publish. A setting that makes ClamAV fail to start makes the computer report **Failed** and restore its previous file. Publishing a revision as a manager blocks deployment until an administrator or another manager decides.
- **See also:** [Configuration management](../38e-configuration-management.md), [The Security module](../38-security-module.md), [Security abilities](../concepts/02-permissions-who-can-do-what.md#security-abilities).


---

## Security and policy tab

**Where:** Administration → Settings → Connections & data → **Endpoint agent**, tab **Security and policy**. **Permission:** administrator role (`rmm.admin`). **Turn on:** the RMM module. The three feature switches here take effect only while the module is on. The tab shows an amber dot when an attention item exists.

![Security and policy tab](../images/reference/endpoints/09-security-and-policy.png)

*Figure 12: Certificate and policy, and the first of the Policies, scripts and alerting switches. Approvals, alerting, the signing key and enrollment tokens follow below.*

### Certificate and policy

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **CA certificate (PEM, optional)** <!--f:settings_endpoint_agent.php#ca_pem--> | empty | Only for servers whose certificate comes from a private CA. Per-client installers embed it so the agent trusts this server. Leave empty for a public CA. It is public information, not a secret. [Details](#ca-certificate-pem). |
| **Coexistence and ownership policy (shown to technicians)** <!--f:settings_endpoint_agent.php#coexistence_policy--> | empty | Free text, at most 4,000 characters, shown to technicians. The agent never removes or reconfigures another RMM, antivirus/EDR, backup or remote-access agent, and retiring a device does not uninstall MeshCentral. Write your own rule about who owns what on a managed device. |

#### CA certificate (PEM)
- **What it affects:** whether an agent trusts your server's certificate at install and afterwards.
- **Default:** empty.
- **Example:** paste the PEM of your private issuing CA (`-----BEGIN CERTIFICATE-----`). New installers carry it.
- **If set badly:** a wrong or expired CA stops new installs from reaching the server. Installers you handed out before the change do not get it. One to five PEM certificates, at most 8,000 characters; text that is not valid PEM or a certificate that cannot be parsed is refused.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

### Policies, scripts and alerting

Three optional parts of the endpoint agent, each off until you switch it on. Roll out an agent of RivetCore 1.0.0-rc.10 or later first; older agents keep working but do not use them. Each switch shows an Endpoints menu entry for the technicians who may use it.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Policies** <!--f:settings_endpoint_agent.php#feature_policies--> | Off | Settings and check templates assigned to everything, a client, a site, a group, a tag or one device; the most specific wins. Cost: one extra database query per check-in plus re-signing the device's check list. |
| **Scripts: library, schedules and approvals** <!--f:settings_endpoint_agent.php#feature_scripts--> | Off | Signed, versioned scripts with parameters, runs on a device, tag, group or client, schedules, a second person's approval and custom fields. Scripts run as SYSTEM or root on the device unless a **Run as** context says otherwise ([Execution control and audit](#execution-control-and-audit)). [Details](#scripts-library-schedules-and-approvals). |
| **Alerting** <!--f:settings_endpoint_agent.php#feature_alerting--> | Off | Warning and critical thresholds, flap detection, maintenance windows, device dependencies, alert storm control and escalation. A healthy check-in costs nothing extra; escalation is worked by the minute cron. |
| **Technicians with RMM scripts level 3 may approve runs** <!--f:settings_endpoint_agent.php#approve_scripts_lvl3--> | Off | Lets level 3 technicians approve a script run besides administrators. A request is never approved by the person who made it, so a second person is always needed. Saved in the RivetMSP settings, not in RivetCore. |
| **Approval needed above (devices)** <!--f:settings_endpoint_agent.php#approval_bulk_threshold--> | 0 | A run or schedule on more devices than this needs a second person. 0 means never (a script marked "requires approval" always does). 0 to 100,000. |
| **Approval request expires after (hours)** <!--f:settings_endpoint_agent.php#approval_expiry_h--> | 48 | 1 to 720. |
| **Scheduled jobs per minute** <!--f:settings_endpoint_agent.php#schedule_batch--> | 200 | Most jobs one scheduler pass queues (10 to 5,000). 200 reaches 5,000 devices in about 25 minutes; halved or paused automatically when the server is under load. |
| **Most devices in one run** <!--f:settings_endpoint_agent.php#bulk_run_max--> | 1000 | A larger run is refused (1 to 100,000). |
| **Escalation contact** <!--f:settings_endpoint_agent.php#escalation_contact--> | empty | Email addresses or user ids, separated by commas, spaces or semicolons, up to 10. Told whenever an escalation step reaches nobody, and copied on every critical alert. A user id must belong to an active user. [Details](#escalation-contact-and-storm-control). |
| **Storm control: alerts per client** <!--f:settings_endpoint_agent.php#storm_client_max--> | 100 | Most alerts one client may open in 10 minutes; the rest wait and one summary alert says so. 0 turns the limit off. [Details](#escalation-contact-and-storm-control). |
| **Storm control: alerts in total** <!--f:settings_endpoint_agent.php#storm_global_max--> | 500 | Across all clients in 10 minutes. 0 turns it off. |
| Storm control windows (fixed 600 seconds, hidden) <!--x:settings_endpoint_agent.php#storm_global_window_s--><!--x:settings_endpoint_agent.php#storm_client_window_s--> | 600 | Posted with the form but not editable on screen. |

#### Policy editor (Endpoints → Automation → Policies)
Not part of the Endpoint agent page. The fields of a policy are grouped under four headings, and each setting carries a badge saying where its value comes from: **Inherited** (Not set), **Set by this policy**, or **Not used by this policy** (the interval choice "Do not use"). A **What this policy does** card above the editor sums the stored settings up in sentences.

| Group | Fields | What they do |
|---|---|---|
| (top) | **Name**, **Description**, **Policy is on** | A policy that is off keeps its assignments but reaches no device. |
| **Reporting schedule** | **Check-in interval** and **Reading interval**: *Not set (inherit)*, *Set a value* or *Do not use*, then seconds | Check-in 60 to 3600, reading 30 to 3600. The help text names the global setting that applies when the field is not set. |
| **Features** | **Software inventory**, **Script checks**, **Checks**: *Not set (inherit)*, *On*, *Off* | A policy only narrows what an administrator allowed on the Endpoint agent page; On does not switch on a feature that is off there. |
| **Update ring** | **Ring**: *Not set (inherit)*, *Stable*, *Pilot* | Which group of devices gets new agent releases first. |
| **Checks** | check rows | A check with the same key as one in the global list replaces it. Whole numbers only. |

The **Assignments** card chooses the place with a row of buttons (Everything, Client, Site, Group, Tag, Device), then a search box whose list fills while you type; **Priority** (0 to 1000000, higher wins in the same place) and **Enforce** follow. **Explain a device** uses the same search box.

#### Scripts: library, schedules and approvals
- **What it affects:** whether technicians can run code on managed devices.
- **Default:** off. When on, the scheduler works from the minute cron: about 4 database statements per device per scheduled run (a daily schedule on 5,000 devices adds about 5,000 job rows a day), and nothing runs between schedules.
- **Example:** a library script "Clear temp files" is scheduled weekly for one client; a second person approves it because it targets more devices than the approval threshold.
- **If set badly:** scripts run as SYSTEM or root by default, so a wrong script is a fleet-wide change. Leave the approval threshold at a number that makes a bulk run need a second person, and keep **Technicians with RMM scripts level 3 may approve runs** off unless you trust them.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md).

#### Execution control and audit
Not part of the Endpoint agent page: two pages under **Endpoints** → **Automation** that go with the **Scripts** switch (RivetCore 1.0.0-rc.80, database 2.6.144). The context choice itself is a **Run as** list on the script dialogs, the schedule form and the script editor.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Run as** / **Default context of this version** <!--x:rmm_exec_ui.php#execution_context--> | The version's default (System) | **System** (root or Local SYSTEM), **Restricted** (a fixed non-administrative account the agent creates) or **Current User** (the signed-in person's session, with an optional **Session** box <!--x:rmm_exec_ui.php#user_session-->). Shown only when a device announced the context and you hold RMM scripts level 2 (Restricted) or 3 (Current User). Windows contexts are off in this edition. |
| **Suspend script execution for** <!--x:rmm_exec_control.php#sus_type--> | One device | **All devices** (needs an administrator), **A client**, **A site**, **A group** (needs access to every client) or **One device**. Queued script jobs on the scope are cancelled. |
| **Reason** (suspend and resume) <!--x:rmm_exec_control.php#reason--> | empty, required | Up to 500 characters, kept in the audit trail. |
| **Enforce the approval chain for System scripts** <!--x:rmm_exec_control.php#exec_approval_enforcement--> | Off | While on, a technician's System run needs a second technician and a final approval (administrators); an administrator's run needs one other final approver. Tactical RMM runs and automations are refused. Turn it on only after the approval queue is empty. Off is immediate and audited. |
| **Restricted context** / **Current User context** <!--x:rmm_exec_control.php#restricted_approval--><!--x:rmm_exec_control.php#current_user_approval--> | One person | **One person: the requester needs the run permission**, **A second person must approve**, or **The full chain**. |
| **An administrator may approve his own request** <!--x:rmm_exec_control.php#allow_admin_self_approval--> | Off | Needed only for automation that runs as an administrator identity. |
| Execution audit filters <!--x:rmm_exec_audit.php#event--> | Any | Event, **Context requested**, **Context it ran as**, **Result**, device id, client id, requester, approver, job id and a date range. Read-only; administrators only. |

- **What it affects:** who may run scripts in which identity, and whether all script execution can be stopped at once.
- **If set badly:** switching the chain on while requests are queued leaves them on their old chain; a suspension of **All devices** stops every script run until someone resumes it.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md#execution-control-and-execution-audit).

#### Escalation contact and storm control
- **What it affects:** who hears about alerts nobody owns, and how many alerts one burst may create.
- **Default:** no contact; 100 per client and 500 in total per 10 minutes.
- **Example:** `ops-lead@lakeshoremsp.example, 7` (example data: an address and the id of an active user). A bad entry is refused ("neither an email address nor a user id"). Escalation steps themselves are set under Endpoints, Escalation policies; a critical alert that escalates also opens or reuses a ticket.
- **If set badly:** with no contact, an escalation that reaches nobody is silent. A storm limit that is too low hides a real incident behind one summary alert; 0 removes the protection against a ticket flood.
- **See also:** [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md), [Alerts, backups and the network panel](../28-alerts-backups-network-panel.md).

### Signing key

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Rotate signing key** (button) <!--x:settings_endpoint_agent.php#rotate_signing_key--> | - | Creates a new instance signing key. [Details](#rotate-signing-key). |

#### Rotate signing key
- **What it affects:** every job and update the agents verify. Agents trust the public key they received at enrollment.
- **Default:** one key is created the first time the module is switched on; the page shows its id, creation time and public key. The private key is stored encrypted.
- **Example:** rotate only after a suspected leak of the settings encryption key or the database.
- **If set badly:** after a rotation every device must re-enroll (Rotate credential on the device) before it accepts jobs again; until then the fleet cannot be managed. The result message says how many devices must re-enroll.
- **See also:** [Endpoints and RMM overview](../25-endpoints-rmm-overview.md).

### Enrollment tokens

Creates a token only (no installer). It is shown once and only its hash is stored; anyone holding it can enroll a device into the chosen client until it expires or is revoked. The list below the form shows label, client, ring, device type, uses, expiry and state, with a Revoke action.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Client** <!--x:settings_endpoint_agent.php#client_id--> | none | Required. |
| **Location id** <!--f:settings_endpoint_agent.php#location_id--> | 0 | Optional location of that client. |
| **Update ring** <!--f:settings_endpoint_agent.php#ring--> | stable | Ring the enrolled devices start in. |
| **Hours** <!--f:settings_endpoint_agent.php#ttl_hours--> | 24 | Life of the token, capped by "Longest enrollment token life". |
| **Uses** <!--f:settings_endpoint_agent.php#max_uses--> | 1 | Devices that may enroll with it (1 to 5000). |
| **Label** <!--f:settings_endpoint_agent.php#label--> | empty | Free text, up to 100 characters. |
