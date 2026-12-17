# Build and release the agent: rings, rollout and the build host

## In one minute

The endpoint agent is updated from your own server. You put a new agent program on the server, offer it to a **ring** (pilot or stable) at a **Rollout %**, and enrolled agents pick it up when they check in. You can build the program on GitHub, on a build host you own, or upload one you built yourself.

The rollout works in fixed buckets. Each device has a bucket from 0 to 99 for each version, and it is offered the update when its bucket is below the release's **Rollout %**. The ring only decides which releases a device may see. So a pilot ring at 10 percent often reaches none of a small pilot group. To test on one machine, set the pilot release to 100 percent.

The **Agent binaries** card lists one row per version, with a chip for each build (Windows or Linux, x64 or ARM64). Make current, Offer as update, Deactivate and Reactivate act on the whole version at once. Features that need new agent code, such as the ClamAV scans, only work on devices whose agent was built with that code, so publish and roll out a new agent version before you switch them on.

This page is for the administrator who publishes agent versions and runs the build host. How the agent works is in [The endpoint agent: enrolling, checking in, jobs and updates](../concepts/20-endpoint-agent-lifecycle.md).

## How it works

Which devices are offered a release, and how the download is checked:

![A flow chart of an agent update: ring, operating system, version, failed-version and rollout checks, then the signed offer and the checked download](../concepts/diagrams/d17c-update-rings-and-rollout.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 to 8 | vendor/rivet/rivet-core/src/Rmm/Update/UpdateService.php, functions offeredRelease and inRollout; vendor/rivet/rivet-core/src/Rmm/Checkin/CheckinService.php, function handle |
| 9 | UpdateService::manifestFor (signed with the instance key) |
| 10 to 12 | vendor/rivet/rivet-core/src/Rmm/Http/DeviceApi.php, function update; UpdateService::hostedBinaryFor and openBinary |
| 13, 14 | UpdateService::recordResult |

</details>

### The same flow as text

1. **Agent:** Check in and report the running agent version → go to step 2.
2. **RivetMSP:** Pick the ring: the ring a policy sets, else the device's own ring → go to step 3.
3. **RivetMSP:** Active release in an allowed ring, for this operating system and CPU? (pilot device: pilot and stable; stable device: stable only) → no: go to step 7; yes: go to step 4.
4. **RivetMSP:** Newer than the running version, and the running version at least the release's Min version? → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Version not on this device's list of failed updates? → no: go to step 7; yes: go to step 6.
6. **RivetMSP:** Fixed bucket 0 to 99 for this device and version is below the release's Rollout %? → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** No update in the answer; the agent keeps its version
8. **RivetMSP:** Take the highest version that passed; a hosted file needs an https service URL → go to step 9.
9. **RivetMSP:** Offer carries the package SHA-256 signed with the instance key (and the release signature, if stored) (security check) → go to step 10.
10. **Agent:** Ask agent_update for the file, with its device token → go to step 11.
11. **RivetMSP:** Is this the release offered to this device, file size and SHA-256 intact, right executable type, under 10 downloads an hour (needs Redis)? (security check) → no: go to step 12; yes: go to step 13.
12. **RivetMSP:** 404 when this is not the release offered; 429 over 10 downloads an hour; 503 when the stored file is missing, damaged or the wrong platform (a wrong-platform file is also switched off)
13. **Agent:** Check the signature, install, and report ok, failed or rolled back at the next check-in → go to step 14.
14. **Database:** A failed or rolled-back version is skipped for this device until the release is published again (not for a wrong-platform failure) (stored data)

How a build on your own build host reaches the release list:

![A flow chart of a build on a build host: the request checks, the poll with the host token, the upload, server-side verification and the publish step](../concepts/diagrams/d17d-agent-build-host.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | includes/rmm_agent_localbuild.php, function LocalBuild::request (version rules, ref pattern, at most 3 open builds) |
| 4 | endpoint_agent_build_jobs, same file |
| 5 | api/v1/agent_build_host.php; LocalBuild::authenticate and poll |
| 6, 7 | LocalBuild::poll, status, upload (LEASE_S 900, CHUNK_MAX 1 MiB) |
| 8, 12 | LocalBuild::complete and the verification helpers (hash lists, executable type, RIVETIT_BUILD_VERSION marker) |
| 9, 10, 11 | LocalBuild::complete and rivetLocalBuildPublisher; KEEP_BUILT_S 604800 |

</details>

### The same flow as text

1. **You:** Administrator asks for a build: version, source ref, and whether to publish automatically → go to step 2.
2. **RivetMSP:** Version higher than every hosted and GitHub version, ref allowed, no other open build of it, fewer than 3 open builds? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with the reason in words; nothing is queued
4. **Database:** Build job queued (stored data) → go to step 5.
5. **Build host:** Poll with the build host token; only this server is called, never the other way round (security check) → token accepted: go to step 6.
6. **Build host:** Claim the job (15 minute lease), build in Docker, send progress → go to step 7.
7. **Build host:** Upload the files in 1 MiB chunks, then call complete → go to step 8.
8. **RivetMSP:** Files re-assembled and re-hashed; hashes match the list; executable type, CPU and embedded version right? (security check) → no: go to step 12; yes: go to step 9.
9. **RivetMSP:** Publish automatically? → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Published, to the chosen ring and rollout, as the requesting administrator (automatic) or the administrator who presses Publish (manual)
11. **You:** Build waits as built for 7 days; press Publish → go to step 10.
12. **RivetMSP:** Job failed; files in the quarantine folder are removed

## Details

### Before you start

- You are an administrator. Publishing, tokens and the Agent updates tab need the administrator role.
- The RMM module is on (Administration, Settings, Connections & data, **Endpoint agent**). See [RMM module switch](../reference/08-endpoints-and-rmm-a.md#rmm-module-switch). It needs `$config_settings_enc_key` set in `config.php`; back it up with `config.php`.
- **Service URL agents connect to** is an `https://` address. Without it, hosted files cannot be offered as updates and installers cannot be made. See [Service URL agents connect to](../reference/08-endpoints-and-rmm-a.md#service-url-agents-connect-to).
- Agent programs are stored in `backups/endpoint-agent/` (or the folder in `EA_BINARY_DIR` in `config.php`) under random names. Keep that folder closed to the web: the shipped web server rules already deny `backups/`. The size limit per file is 64 MiB unless `EA_BINARY_MAX_BYTES` says otherwise.

### Publish a version

Pick one route. All three run the same checks: the file must be an executable for the stated operating system and CPU, within the size cap, and not already carry an installer footer (RIVETIT-EMBED). A version and CPU that is already published with different contents is refused (use a new version number); publishing the identical file again changes nothing. A Linux program must contain its version string.

1. **Take it from GitHub.** On the **Agent updates** tab, **Agent updates** card, press **Check for updates**, then publish the release you want. Every Windows file is downloaded and its SHA-256 checked first; nothing is stored unless every file verified.
2. **Build it.** In the same card use **Build a new version** (GitHub, needs a saved GitHub token) or **Build on my build host** (see below). Tick the publish-automatically option only when you also choose a ring and a rollout.
3. **Upload or publish from the shell.** On the **Agent binaries** card upload the file (set **Platform** to Linux for a Linux program) and choose **Offer as update** and **Rollout %**. Or on the server, as the web user:

```
sudo -u www-data php scripts/endpoint_agent_publish.php rivetit-agent-windows-amd64.exe --version 1.2.0 --arch amd64 --activate --release pilot --rollout 10
```

`--activate` makes it the program new installers are made from (Windows only). `--release pilot|stable` also offers it as an update; `--rollout` defaults to 10. `--os linux` publishes a Linux program for self-update (no `--activate`). `--msi` stores an MSI template and never an update. Run it as the web user or root.

### Manage binaries by version

The **Agent binaries** card (Agent updates tab) shows one row per version, newest first, with the upload time of its newest build. Each build is a chip such as `Windows x64 12.3 MiB` or `Linux arm64 9.8 MiB`. The chip is green for the current build, blue for an available one and grey for an inactive one. A red **Wrong platform** chip means the stored file is not an executable of the platform named on the chip; it is never served to a device, so upload the right file under a new version.

- **Fleet line.** Above the table, when any enrolled device has reported a version, one line gives the number of devices and how many run each agent version. Revoked and retired devices are not counted.
- **Which versions are shown.** Every version newer than the current one, the current version and the one before it. All older versions are folded under **Older versions (n)**. With no current version, the two newest are shown.
- **Buttons on a version row.** **Make current** (shown while no build of the version is current) makes the version's Windows builds the ones installers are made from; Linux builds are not touched, because installers use Windows programs only. **Offer as update** uses the ring and percent boxes in the same row and offers every active build of the version. **Deactivate** (after a confirmation) switches off every build: they stop being used for installers and updates, and the files are kept. A version with no active build shows **Reactivate** instead.
- **Result message.** The page reports, for example, "Version 1.2.0: 2 build(s) offered to the pilot ring." If some builds fail, it names each one (such as "Linux arm64") with the reason, and the others stay changed.
- **One build only.** **Details** on a row opens **Advanced: per build**: the SHA-256 of each build and the same buttons for that single file.

The ring and Rollout % of a release you already offered are changed in the **Agent updates and rings** card, not here.

### Roll out safely

1. Publish to **pilot** at 100 percent (on the **Agent binaries** card, set the version's row to ring pilot and 100, then **Offer as update**) if your pilot group is small (a handful of machines), or at a lower number if it is large. Make sure the pilot machines are in the **Pilot** ring and run an older version.
2. Wait for the pilot machines to check in (default every 300 seconds) and look at their **Agent version** on the device list. A hosted update is downloaded from the server and the agent reports ok, failed or rolled back at its next check-in.
3. Publish the same version to **stable** at a low number, such as 10. Raise it with the percent box and **Save** in the **Agent updates and rings** card (25, 50, 100). Raising only ever adds devices.
4. Where an agent must pass through an intermediate version, set **Min version** on the later release; a device older than that is not offered it directly.

### How to check it worked

- The **Agent updates and rings** card lists the release with its ring, percent and Active state.
- The device list on the **Overview** tab shows each device's version and ring. A device inside the bucket updates at its next check-in after the download.
- The audit log has "Agent Release Published", "Agent Update Downloaded" (one row per device and release per hour) and, on a failure, "Agent Update Failed".

### Pause, undo and recover

- **Pause:** set the release's percent to 0, or untick **Active** and **Save**. To withdraw a whole version, use **Deactivate** on its row in the **Agent binaries** card; **Reactivate** brings the builds back. Devices that already updated keep the new version; the server never sends a downgrade. To go back you publish a newer, fixed version.
- **A device skips a version:** after a failed or rolled-back update that version is not offered to that device again. Publishing the release again clears the record for that version for every device. There is no per-device clear button in the web pages. Through the technician API, `POST endpoint_devices/{id}/agent_update_push` with a `version` (needs the manage right on the device) offers one active, hosted version to that device whatever its ring and rollout, and clears its failure mark for that version; `GET endpoint_devices/{id}/agent_update` says in words why the device is or is not offered an update. A failure whose text says wrong platform is not recorded, so the device can take a corrected package. Up to 20 failed versions are remembered per device.
- **Move a device between rings:** a device's ring is set when its enrollment token or installer is made. The only way to change it for an existing device in the web pages is **Update ring** in a policy that reaches the device (while the policies sub-switch is on). The policy ring beats the device's own ring in the check-in offer and in the download check; the stored ring does not change. There is no per-device ring box.

### Settings that change this

| Setting | Where | Page |
|---|---|---|
| Ring and Rollout % of a release, Min version, Active | Agent updates and rings card | [reference](../reference/08-endpoints-and-rmm-a.md#agent-updates-and-rings-ring-eligibility-and-rollout), [Rollout %](../reference/08-endpoints-and-rmm-a.md#rollout-) |
| Offer as update (ring) and Rollout % on upload, and whole-version actions | Agent binaries card | [Agent binaries](../reference/08-endpoints-and-rmm-a.md#agent-binaries) |
| Update ring of new devices | enrollment token, Add device page | [Enrollment tokens](../reference/08-endpoints-and-rmm-b.md#enrollment-tokens), [Enroll a Windows PC](../25-endpoints-rmm-overview.md#enroll-a-windows-pc) |
| Update ring in a policy | Endpoints, Policies | [Policies](../26-rmm-devices-jobs-policies.md#policies) |
| Service URL | Overview tab | [Service URL agents connect to](../reference/08-endpoints-and-rmm-a.md#service-url-agents-connect-to) |
| GitHub token, build host | Agent updates card | [GitHub token and build hosts](../reference/08-endpoints-and-rmm-a.md#github-token-and-build-hosts) |

### What can go wrong

| Symptom | Cause and fix |
|---|---|
| Nothing updates at 10 percent | A small ring often has no device inside the bucket. Set 100 for a test. |
| A pilot device sees no stable release | Eligible only if its version is older, its operating system and CPU match, and **Min version** allows it. |
| "Set an https service URL first" | The Service URL is empty or not https. |
| Release is listed but never downloads | The download answers 503 when the stored file is missing, damaged or a wrong-platform file; the server switches such a binary and its releases off and audits "Agent Binary Invalid". Upload it again. |
| Download gives 404 (this is not the release offered to that device) | The device is no longer offered that release: it was withdrawn, deactivated or its percent changed after the check-in. The offer and the download both use the device's effective ring (the policy ring when a policy sets one, else its own), and the download reads the release table afresh, so a rollout change moments ago does not cause it. Wait for the next check-in. |
| ClamAV scan or status jobs are refused with "This device's agent does not support that yet. Update the agent first." | The agent was not built with the ClamAV jobs. It must announce the capabilities `clamav:status`, `clamav:scan` and `clamav:quarantine`. Publish a newer agent version that has them and let the device update; ClamAV itself must also be installed on the computer. |
| Many 429 answers on download | Ten downloads an hour per device, version and CPU. This limit needs Redis; without Redis it is not applied, nor are the check-in and job limits. Enrollment and installer limits are kept in the database and always apply. |

### Build on your own build host

A build host is a machine you own, with Docker, that builds the agent program and the MSI and uploads them over https. The server never connects to it; the host polls the server.

**Install it on the server itself.** As root, from the application folder:

```
sudo deploy/setup-build-host.sh --check    # shows what it would do, changes nothing, needs no root
sudo deploy/setup-build-host.sh            # asks first; add --yes to skip the question
sudo deploy/setup-build-host.sh --uninstall   # removes it (add --purge-docker to remove Docker too)
```

`deploy/install.sh` offers the same as a question during install (`--with-build-host`, `--no-build-host`). The script is safe to run again. It installs Docker, git and python3 if missing; creates a locked system account `rivetit-build` (no login) in the `docker` group; downloads the build-host script and its two systemd files from a pinned RivetCore commit and refuses unless each matches a pinned SHA-256; creates the build host in the application and writes its token to `/etc/rivetit/build-host.conf` (mode 600); and starts a timer that polls the server about once a minute.

Security: membership of the `docker` group is equal to root on that machine. Only `rivetit-build` gets it, and the script refuses to run if the web user is already in that group. The token is never printed, put on a command line or written to the audit log, and it works on the four build calls only. Do not run `scripts/build_host_setup.php create` by hand on a shared terminal; it prints the token.

**Use it.** Under Agent updates choose **Build on my build host**, enter the version and press build. Rules the server enforces: the version must be higher than every hosted and GitHub version and must not already be built or published on a build host; one open build per version; at most 3 open builds; source refs must be `main` or a tag like `v1.2.3` or `agent-v1.2.3`; at most 20 build hosts. A claimed job returns to the queue if unstarted after 15 minutes; a job with no status for 60 minutes expires. Uploads are 1 MiB chunks with fixed file names. The server re-hashes every file, checks the executable type, CPU and any embedded version marker, then either publishes as the administrator who asked (when publish-automatically was ticked) or keeps the build for 7 days until you press **Publish**, and then it is published as you, with the ring, rollout and make-current values chosen at request time. Both ways re-check the publish permission for that person. The quarantine folder `backups/endpoint-build/<job>` is emptied on publish, failure, cancel and expiry. A newer build host also uploads the optional Linux files (the two Linux programs, `install-linux.sh` and two tarballs). They are verified and stored at publish time: the Linux programs are offered to enrolled Linux devices as a self-update with the chosen ring and rollout, and the script and tarballs go to the hosted files. Older build hosts that send no Linux files still work.

Rate limits on the build calls: 300 a minute per address, 120 a minute per host (600 for uploads), 20 failed tokens a minute per address; a refused call is audited at most once a minute per address. These limits need Redis and are not applied when Redis is off or unreachable.

**GitHub builds** follow a run through a fine-grained token with Actions read and write on one repository. A cron entry every 5 minutes runs `cron/agent_build_check.php` as the web user; it does nothing unless a build is running. Its overlap guard needs Redis, so without Redis two runs can overlap.

**Undo:** cancel a queued, claimed, building, uploading or built job in the list; uninstall the host with `--uninstall`; rotate or delete the host's token on the page.

### Installers

The **Add device** page (Endpoints, Devices) and the client page header make a per-client installer: choose the client, optional location, ring, platform and format (exe or msi). The installer holds the server address and a one-time enrollment token, so treat the file like a secret until the token expires; the server answers a plain 404 for any token that is not usable. Linux uses a command that fetches the installer script and program with a short-lived key derived from the token (not the token itself). MSI needs an MSI template, published with `--msi` or on the **MSI templates** card; an ARM64 PC uses the exe unless an ARM64 template is published. See [Enroll a Windows PC](../25-endpoints-rmm-overview.md#enroll-a-windows-pc).

### Not verified

The MSI installer and the Windows agent on a real Windows machine, the Windows execution contexts, the pushed MeshCentral install on Windows, and Linux self-update on real Proxmox or Hyper-V hosts have only been tested against fixtures or mocks. Release-key rollover and the offline release signature are relayed by the server but the server cannot create them.

## Related guides

- [The endpoint agent: enrolling, checking in, jobs and updates](../concepts/20-endpoint-agent-lifecycle.md)
- [Endpoints and RMM overview](../25-endpoints-rmm-overview.md)
- [Endpoints settings reference](../reference/08-endpoints-and-rmm-a.md)
- [Key rotation and escrow](07-key-rotation-and-escrow.md)
