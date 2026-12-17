# The endpoint agent: enrolling, checking in, jobs and updates

## In one minute

The endpoint agent is a small program that runs on a computer you manage. It phones home to your RivetMSP server; the server never phones the computer. First the agent **enrolls** once, using a one-time **enrollment token** that was built into its installer. After that it **checks in** every few minutes to report its health, and it picks up **jobs** (such as a script or a reboot) that a technician queued for it.

Everything the server tells the agent to do is signed with a key that only your server holds, and the agent only trusts the key it saw at enrollment. A computer that the server cannot match to one of your assets waits for an administrator to approve it, and until then it gets no jobs. Updates to the agent itself are offered in **rings** (pilot and stable) and in percentage steps, so a bad build reaches a few machines first. A technician can ask the server why one device is or is not offered an update, and can push one version to one device past its ring and rollout step.

The whole module is off until an administrator switches it on. While it is off, the agent address answers "503 module_disabled" and the server does no database work for it.

## How it works

Part 1 is enrollment. Part 2 is the repeating check-in and the running of a job. Update rings have their own chart in [Update rings and rollout](#update-rings-and-rollout).

### Part 1: enrollment

![A flow chart of enrolling an endpoint agent: HTTPS and module check, attempt limit, token check, asset matching, and the device token being issued](diagrams/d17a-agent-enrolment.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | api/v1/includes/agent_device_api.php (ea_dispatch, DeviceApi::DISABLED_UNIFORM); api/v1/rmm_gate.php; vendor/rivet/rivet-core/src/Rmm/Http/DeviceApi.php (requireTls, 426) |
| 3 | vendor/rivet/rivet-core/src/Rmm/Enrollment/EnrollmentService.php, function checkRate; vendor/rivet/rivet-core/src/Rmm/RmmProtocol.php (ENROLL_RATE_MAX_FAILURES 10, ENROLL_RATE_MAX_ATTEMPTS 60, ENROLL_RATE_WINDOW_S 600) |
| 4 | EnrollmentService, functions authenticateToken and enroll (use_count < max_uses, revoked_at, expires_at) |
| 5 | EnrollmentService, function recordAttempt (audit "Enrollment Failed") |
| 6 | EnrollmentService, functions placeDevice and matchAsset (serial and MAC matches combined; hostname is only a hint) |
| 7 | EnrollmentService, function placeDevice (pending_approval); vendor/rivet/rivet-core/src/Rmm/Job/JobService.php, function offer (not linked: no jobs) |
| 8 | EnrollmentService, function placeDevice (token_hash, RmmProtocol DEVICE_TOKEN_VALID_DAYS 365) |

</details>

### The same flow as text

1. **You:** Run the installer; it carries the server address and a one-time enrollment token → go to step 2.
2. **RivetMSP:** Is the call over HTTPS and the module switched on? (security check) → no: go to step 5; yes: go to step 3.
3. **Database:** 10 or more failed, or 60 or more total, enrollment attempts from this address in the last 10 minutes? (security check) → yes: go to step 5; no: go to step 4.
4. **Database:** Token secret right, not revoked, not expired, uses left? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Refused with a specific code (426, 503, 429, 401 or 403). Failed token and device checks are recorded and audited; TLS, module-off and rate-limit refusals are not recorded
6. **RivetMSP:** Exactly one unowned asset of this client matches by serial or MAC? (hostname alone never links) (security check) → yes: go to step 10; no: go to step 7.
7. **RivetMSP:** Matches no asset at all, and the setting creates an asset automatically? (security check) → no: go to step 9; yes: go to step 8.
8. **RivetMSP:** Asset created and device linked at once → go to step 10.
9. **RivetMSP:** Device waits for approval (several matches, hostname only, other client, asset already owned): it checks in but is given no jobs → go to step 10.
10. **Database:** Device row saved; device token shown once, only its hash is kept, valid 365 days (stored data) → go to step 11.
11. **Agent:** Device token stored by the agent; it starts checking in

### Part 2: check-in and jobs

![A flow chart of an agent check-in and a job: device token check, repeated sequence numbers, what the server answers, the job gate, and the check that the job ran in the context that was asked for](diagrams/d17b-agent-checkin-and-jobs.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | vendor/rivet/rivet-core/src/Rmm/Checkin/CheckinService.php, function handle (seq, collected_at, agent_version); Settings check_in_interval_s (database default 300) |
| 2 | vendor/rivet/rivet-core/src/Rmm/Device/DeviceRepository.php, function authenticate; DeviceApi::checkin and deviceRateLimit; RmmProtocol RATE_CHECKIN [40, 60] |
| 3 | DeviceApi, function guard and ApiError codes invalid_token, revoked, expired, rate_limited |
| 4 | CheckinService::handle (INSERT IGNORE into endpoint_agent_checkins by device_id and seq) |
| 5 | CheckinService::handle (response: next_check_in_s, jobs_pending, config, update); src/Core/Adapter/Endpoint/EndpointBridge.php (alerts become rmm_alerts rows) |
| 6 | vendor/rivet/rivet-core/src/Rmm/Job/JobService.php, function offer (link_state, executionGate suspension check, deviceCanRun, context capability check) |
| 7 | DeviceApi::jobs (GET offers jobs, POST reports); JobService::jobObject (Signer::jobMessage signature) |
| 8 | JobService::report and vendor/rivet/rivet-core/src/Rmm/Exec/ExecutionContext.php, function verifyActual |
| 9, 10 | JobService::report (stored state; reason context_mismatch) |

</details>

### The same flow as text

1. **Agent:** Check in every 300 seconds by default, with a sequence number, readings and check results → go to step 2.
2. **RivetMSP:** Device token valid, device not revoked or retired, under 40 check-ins a minute (needs Redis)? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with an error code (401, 403, 413, 422, 426, 429 or 503). Readings are not stored; a rejected timestamp is noted on the device
4. **Database:** Same sequence number seen before? → no: go to step 6; yes: go to step 5.
5. **Database:** Only last-seen is updated; readings are not stored twice → go to step 6.
6. **RivetMSP:** Store readings and inventory; open or close alerts; answer with next check-in time, jobs waiting and any update offer → go to step 7.
7. **RivetMSP:** Device linked, no suspension in force, and the agent announced the run context? (security check) → yes: go to step 8; no: go to step 12.
8. **Agent:** Fetch the signed job, check the signature, run it in the chosen context, report the result → go to step 9.
9. **RivetMSP:** Did the job run in the context that was asked for? (security check) → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Result stored; job shows its true final state
11. **RivetMSP:** Job stored as failed (context mismatch); the output is kept as evidence
12. **RivetMSP:** No job sent. Not linked: nothing offered. Execution suspended: script jobs not yet offered are cancelled. Context not announced: job fails as context_unsupported

## Details

### Enrollment tokens

A token looks like `rvte1.<12 hex>.<40 hex>`. It is created for one client, an optional location and a ring, with a life of 1 hour up to the **Longest enrollment token life (h)** (default 72) and a use count of 1 to 5000. Only a hash of the secret part is stored, and the token is shown once. Downloading an installer needs a token that is still valid and has uses left, but the download itself does not use one up; each device that enrolls uses one. A token can be revoked at any time. A token can also be marked "managed by another RMM", in which case devices that enroll with it start with automation switched off, so scheduled scripts, patch installs and software deployment never run on them.

Settings and pages: [Enrollment tokens](../reference/08-endpoints-and-rmm-b.md#enrollment-tokens), [Longest enrollment token life](../reference/08-endpoints-and-rmm-a.md#rmm-module-and-service-defaults-overview-tab), and the task page [Enroll a Windows PC](../25-endpoints-rmm-overview.md#enroll-a-windows-pc).

### Who is who: asset matching and approval

The server identifies a device by its own device id, which survives updates and reinstalls. The same install id enrolling again is the same device and gets a new credential, unless that install id is already bound to another client's device: then enrollment is refused with 409. A new install id with a known machine id or serial is treated as a reinstall: if the existing device is linked, the newcomer becomes a separate pending device and the real agent keeps working until an administrator approves or rejects the newcomer. At most 5 pending reinstalls of one device wait together; past that the oldest is dropped and audited.

A device is linked to an asset only when exactly one asset of the token's client matches by serial or network (MAC) address and no other live device owns it. Several matches, a match in another client, or an asset already owned wait for an administrator. A hostname match alone is only ever a suggestion. A device that matches nothing waits too, unless the setting **A device that matches no asset** is set to create an asset automatically. A device that is waiting can check in, so you can see it, but it is offered no jobs and never gets the long-wait job request. When the device also reported its own MeshCentral node, approving that node approves the device with it, but only when the device matched no asset and has no candidate assets; the device is then created as a new asset. In every other case the node is mapped and the device still waits for you to choose its asset. **Reject** revokes its credential. A device that was revoked or retired is refused at enrollment until an administrator allows re-enrollment.

A new install id whose machine id or serial belongs to another client's device never takes that device over; it becomes a new pending device. An install id that is already bound to another client's device is refused with 409 "conflict". An installation can also cap the number of live devices; past the cap, enrollment is refused with "device_limit".

Settings and pages: [A device that matches no asset](../reference/08-endpoints-and-rmm-a.md#a-device-that-matches-no-asset), [Approve a device that matched no asset](../25-endpoints-rmm-overview.md#approve-a-device-that-matched-no-asset), [Rotate, revoke or retire a device](../25-endpoints-rmm-overview.md#rotate-revoke-or-retire-a-device).

### The device credential

After enrollment the agent holds a 64-character device token. The server keeps only its hash. The token is valid for 365 days from enrollment; The check-in code does not extend it, so an agent has to enroll again before it ends (read from the code, not tested in a live fleet). It stops working at once when the device is revoked, retired or rotated, and the agent then sees 401 with the code `revoked` or `invalid_token`. The server also gives the agent the public half of its signing key at enrollment; the agent uses that key to check checks, jobs and update offers.

### Check-in

The agent sends a sequence number with every check-in. A repeated number is acknowledged without storing readings twice, so a retry after a lost answer is safe. The normal answer (next check-in, jobs waiting, update offer) is still returned. Limits: 40 check-ins a minute per device (needs Redis, see "Which limits need Redis" below), a request body of at most 1 MiB, at most 100 checks and 100 buffered samples, an inventory of at most 64 KiB. Readings outside a believable range are dropped, never clamped. When the server is overloaded it sheds load in levels: level 1 ignores old buffered samples, level 2 doubles the check-in interval (capped at twice the 3600 s maximum, so up to 7200 s), level 3 refuses check-ins with a retry time.

Defaults you can change on the Endpoint agent page: **Check-in interval (s)** 300 (allowed 60 to 3600), **Offline after (s)** 900, **Stale after (s)** 604800. A policy can set a different check-in interval for some devices. See [RMM module and service defaults](../reference/08-endpoints-and-rmm-a.md#rmm-module-and-service-defaults-overview-tab) and [Offline after and Stale after](../reference/08-endpoints-and-rmm-a.md#offline-after-and-stale-after).

When a check fails often enough in a row, the server opens an alert. It does not create tickets itself: the existing alert auto-ticketing in the scheduled job does that, and only while the vendor RMM module switch is on and the list of alert severities for auto-ticketing is not empty. See [Alerts, backups and the network panel](../28-alerts-backups-network-panel.md).

### Which limits need Redis

Some limits are kept in the database and always apply: the enrollment limit (10 or more failures, or 60 or more attempts, from one address in 10 minutes) and the installer limits (10 failures and 30 attempts per address in 10 minutes, 30 downloads per token in that window, and a cap of failed tries per token selector). A refused enrollment or installer call carries a Retry-After of 600 seconds.

The per-device limits (40 check-ins a minute, 120 job calls a minute, 60 update calls a minute, 10 update downloads an hour per device, version and CPU) and the build host call limits are kept in Redis. They are **not applied when Redis is off or unreachable**: those calls are allowed through. If you rely on these limits, keep Redis running. The cron guard of `cron/agent_build_check.php` also fails open without Redis, so two runs can overlap.

### Jobs

A job is queued by a technician, a schedule, patching, software deployment or an automation. The agent asks for jobs (the check-in answer says how many are waiting) and gets at most 5 at a time, each signed. A linked device may ask the server to hold the request open for up to 5 seconds. A job that nobody picks up expires after **Job expires if not started (s)** (default 3600). A harmless job that the agent never acknowledged is offered again after **Acknowledgement wait (s)** (120), up to **Attempts (harmless jobs)** (3); a destructive job such as a reboot is never offered twice. Script size is limited to 100 KiB. Job states are queued, running, succeeded, failed, timed_out, cancelled, expired and refused. A refused job means the agent executed nothing. The agent reports `refused` with a reason: `context_unavailable`, `context_unsupported`, `session_unavailable`, `identity_failed`, `policy`, or `start_not_confirmed` (the server did not confirm the start of the job with a success answer). Any other value is stored as `policy`.

The server also guesses when a job is lost: a job that was never reported running ends as failed with the reason `never_started`, and one whose result did not arrive ends as failed with `result_lost`. These are guesses, so the agent may still report the job. If the job has not expired, and a destructive job was guessed lost no more than 10 minutes ago, a `running` report reopens it (reason `late_start`) and its result is kept as a late result. A `running` report the server refuses is answered 409 with the code `start_refused`, and the agent must not start that job. A technician can also cancel a job in one of these guessed states.

**Job types beyond scripts.** Besides script jobs, the agent runs fixed job types whose parameters are checked on the server and again in the agent; none takes a shell command.

| Job type | Switch that registers it | Needs the agent to announce | What it does |
|---|---|---|---|
| `service_list`, `service_control`, `process_list`, `process_kill`, `file_get`, `file_put` | the remote tool switches | one capability per group (services, processes, files) | the remote tools; `process_kill` and `file_put` are destructive and `file_put` is for administrators |
| `storage_scan` | **storage_scan** (needs **jobs**) | `remote:storage` (the agent withdraws it when its local remote switch is off) | reads sizes and paths of folders and files, never contents; not destructive; parameters depth 1 to 4, top folders 1 to 100, top files 0 to 100, a time budget of 5 to 1800 seconds and at most 16 mount points |
| `clamav_status`, `clamav_scan`, `clamav_quarantine` | **clamav** (needs Security and Provider connections on) | `clamav:status`, `clamav:scan`, `clamav:quarantine` | report the ClamAV version and signature date; scan absolute paths (up to the limits in the job's parameters); quarantine, restore, delete or list one file. `clamav_quarantine` is destructive, so it is offered at most once |
| `mesh_install`, `mesh_uninstall` | registered with the other remote job types | `job:mesh_install`, `job:mesh_uninstall` | push or remove the MeshCentral agent; the parameters come from the stored Mesh settings, never from the caller |

The ClamAV jobs run only on an agent built with ClamAV support (the build that contains the ClamAV package); an older agent never announces the three capabilities and is never given those jobs. ClamAV itself must be installed on the computer. The jobs are registered the first time the job list is read while the **clamav** switch is on, so a server with the switch off has exactly the job types it had before. Viewing the ClamAV status needs the Security view ability and scanning or quarantining needs the Security manage ability.

Not verified: how the ClamAV and storage scan jobs behave on a real computer. The ClamAV and Wazuh settings page itself says the ClamAV integration has not run on a real machine yet.

See [Acknowledgement wait and Attempts](../reference/08-endpoints-and-rmm-a.md#acknowledgement-wait-and-attempts) and [Jobs and running scripts](../26-rmm-devices-jobs-policies.md).

### Execution contexts

A script can run in one of three identities:

| Context | Runs as | Who may ask (RivetMSP roles) |
|---|---|---|
| System | the agent's own identity: Local SYSTEM on Windows, root on Linux | RMM scripts level 2 or higher for library scripts; free-form text needs level 3 |
| Restricted | one fixed, non-administrative account the agent creates | RMM scripts level 2 or higher for library scripts; free-form text needs level 3 |
| Current User | the person signed in at the device | RMM scripts level 3 |

Only script jobs can use Restricted or Current User. The server uses a context only if the agent announces that it can run it; an agent that announced nothing is never assumed to. The System context ability is checked only while **Enforce the approval chain for System scripts** is on; otherwise the saved-script or free-form script ability decides. If it later stops announcing it, a queued job fails with the reason `context_unsupported` instead of running as System. After a job runs, the agent reports which context it really used; a report that names a different context, names something that is not a context, or says nothing for a non-System job is stored as failed with reason `context_mismatch`, and the output is kept as evidence. A System job with no context in the report is accepted (old agents).

Not verified: how the agent behaves on real Windows machines. This repository holds only the server side.

See [Run as: System, Restricted or Current User](../26-rmm-devices-jobs-policies.md#run-as-system-restricted-or-current-user).

### Approvals and emergency stop

Two settings decide whether a script run waits for other people. They are separate and both are off or relaxed by default.

- **Enforce the approval chain for System scripts** (default off). While it is off, a System run behaves as it did before the chain existed: it waits for one other approver only when the script is flagged as needing approval or the run reaches more devices than the bulk threshold (default 0, which means never). While it is on, a technician's System run needs a second approver and then a final approval from an administrator, three different people in all; an administrator's own System run needs one other final approver, unless **An administrator may approve his own request** is on.
- **Restricted context** and **Current User context** approval modes: one person (the default), a second person, or the full chain.

Nobody approves their own request or two stages of the same request. An approval request lapses after 48 hours by default and its content is frozen and hashed, so an approved request cannot be pointed at another script, context or device. Only administrators hold the final approval, the suspension and the execution audit in RivetMSP; a named technician cannot be made a final approver in this edition. Scripts run through Tactical RMM and automation run scripts are refused while the chain is on.

**Suspend** stops script execution for all devices, a client, a site, a group or one device; queued script jobs there that the agent has not yet been offered are cancelled and each decision is audited. A job the agent already holds is not cancelled and not offered again; if the agent reports `running` for it, the answer is 409 and the job ends as cancelled by the suspension. If the agent ran it anyway, the result is kept as evidence with the reason `ran_after_suspension` and is audited. Check-ins and monitoring continue. A Tactical-managed asset has no agent device, so a group or device suspension does not reach it.

See [Execution control and audit](../reference/08-endpoints-and-rmm-b.md#execution-control-and-audit), [Execution control and execution audit](../26-rmm-devices-jobs-policies.md#execution-control-and-execution-audit) and [Permissions: who can do what](02-permissions-who-can-do-what.md).

### Remote access

Remote control is not built into the agent. A remote launch goes through a **remote access provider**, chosen per client (no choice stored means MeshCentral). MeshCentral is the only provider shipped. Any other provider is unusable while the `remote_providers` switch is off (the default), and a stored provider that is not registered is never replaced by MeshCentral: the launch is refused with 409 `provider_unavailable` and audited. The Rivet Console link works only with MeshCentral; for another provider the launch is refused with 409 `unsupported`. The technician abilities, the client session policy, the single-use redeem code and the audit rows do not depend on the provider. With MeshCentral, RivetMSP opens your own server in a new browser tab: it signs the technician in with a short-lived login cookie made from the **Login token key** and a per-technician account name, and goes to the device's node. The launch is refused if the module is not configured, the device is retired or revoked, it is not mapped to a MeshCentral node, MeshCentral does not answer, or the device looks offline (the technician can choose to launch anyway). The MeshCentral agent can be installed together with the RivetMSP agent from the installer, or pushed later to an enrolled device.

The remote tools (service and process lists, file download, terminal and file views), the storage scan and file transfer are separate switches and are off by default; each action is authorised again on the server and audited. Sending a file to a device and changing the remote settings are for administrators only. RivetCore has a per-client "person at the device must be told or approve" policy, but there is no screen for it in RivetMSP, so this guide does not describe it (not verified).

See [Remote access with MeshCentral](../27-rmm-patching-software-remote.md#a-quick-tour-remote-access-with-meshcentral) and [Open a remote session](../27-rmm-patching-software-remote.md#open-a-remote-session).

### Update rings and rollout

![A flow chart of an agent update: ring, operating system, version, failed-version and rollout checks, then the signed offer and the checked download](diagrams/d17c-update-rings-and-rollout.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | vendor/rivet/rivet-core/src/Rmm/Checkin/CheckinService.php, function handle (calls UpdateService::withEffectiveRing); vendor/rivet/rivet-core/src/Rmm/Update/UpdateService.php, function withEffectiveRing; vendor/rivet/rivet-core/src/Rmm/Policy/EffectivePolicy.php, function ringFor |
| 3 | vendor/rivet/rivet-core/src/Rmm/Update/UpdateService.php, function evaluate (rings, AgentOs, arch; offeredRelease and explainOffer both call it) |
| 4 | UpdateService::evaluate (version_compare against agent_version and min_version) |
| 5 | UpdateService::evaluate (failedVersions) and recordResult |
| 6 | UpdateService::inRollout and bucket (crc32 of device id, a bar and the version, modulo 100) |
| 8 | UpdateService::manifestFor and updateUrl (serviceBase needs https) |
| 9 | UpdateService::manifestFor (Signer::signManifest) and releaseSignature |
| 10, 11 | vendor/rivet/rivet-core/src/Rmm/Http/DeviceApi.php, function update (rate limit 10 per hour per device, version and arch); UpdateService::hostedBinaryFor (withEffectiveRing, offeredReleaseUncached) and openBinary |
| 13, 14 | UpdateService::recordResult (failed_versions, last 20 kept) |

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

**The rule in short.** A device is eligible for a release when its ring allows it, the operating system and CPU match, the release is newer than the running version, the running version is at least the release's **Min version**, and the version is not on the device's failed list. Whether an eligible device is offered it is decided by the bucket: `crc32(deviceId|version) % 100` compared with **Rollout %**. The ring only decides eligibility; it does not move a device into the rollout. A pilot ring at 10 percent leaves most pilot devices outside the rollout. Raising the percentage only ever adds devices, and 0 offers the release to nobody.

A pilot device may take pilot and stable releases and a stable device only stable ones. A policy that sets **Update ring** replaces the device's own ring for the offer; the stored ring on the device is not changed. The policy ring applies only while the policies sub-switch is on. One function (`withEffectiveRing`) decides this ring, and the check-in offer, the file download, the explanation and the push all call it, so a device that is offered a release can download it. Before Core rc.83 the download checked the stored ring and an offer under a different policy ring could be answered with 404. The download also reads the release table directly, not the shared cache, so a device that has been offered a release a moment ago can fetch it even when a rollout change has not reached every cache. This comes from reading the code and was not run (not verified).

Other facts: the highest eligible version wins and an agent is never offered the same or an older version. Hosted releases created from an uploaded file get **Min version** 0.0.0. On the **Agent binaries** card the builds of one version are listed in one row, and the whole-version buttons (**Make current**, **Offer as update** with a ring and a percentage, **Deactivate**, **Reactivate**) run the same per-build check on each build of that version; **Details** keeps the per-build buttons. A failed or rolled-back version is skipped on that device until the release is published again, which clears the record for every device; the web pages have no per-device clear button. A failure whose text says wrong platform (not a valid ELF or PE, MZ header, exec format, wrong OS or architecture, machine type) is not skip-listed, so the device can take a corrected package. A release can be offered only for one operating system. Every offer carries the package SHA-256 signed with the instance key, and an optional offline release signature and key rollover messages are relayed if the release owner stored them (the server cannot create them).

**Why a device is not offered an update, and pushing one version.** The server can explain an offer in words with the same evaluator the check-in uses (technician API `GET endpoint_devices/{id}/agent_update`, needs the device view ability). The answer has `offered`, `version`, a `reason` code, a plain message, the device's bucket (0 to 99), the release's rollout percentage, any forced version and one verdict per active release. The reason is the first failed check in this order: `no_build_for_os_arch`, `wrong_ring`, `not_newer`, `below_min_version`, `version_marked_failed`, `outside_rollout`, `no_https_service_url`, `no_binary_stored`; `ok` means the release is offered at the next check-in. `updates_feature_off` is given when the updates sub-switch is off. `no_binary_stored` means a hosted release has no active stored file for that platform and CPU that still matches the release SHA-256.

A technician with the device manage ability for the client can push one active, hosted version to one device (`POST endpoint_devices/{id}/agent_update_push` with `{"version":"1.2.3"}`). The version is offered whatever its ring or rollout bucket, and it is removed from that device's failed list in the same write. The release must still exist for the device's platform and CPU, be hosted here with its matching stored file, be newer than the running version, satisfy **Min version** and have an https service URL. Otherwise the answer is 422 with the reason as its code (`no_active_release`, `no_build_for_os_arch`, `not_newer`, `below_min_version`, `no_https_service_url`, `no_binary_stored` or `invalid`), or 409 `updates_feature_off`. A release that is not hosted on this server cannot be pushed (`no_binary_stored`). The push is audited as "Agent Update Pushed". The forced marker is dropped when the device reports that version as ok or failed; a report about another version leaves it. The web pages have no button for either action (read from the code); they are API calls. Not run on a live fleet (not verified).

Settings and pages: [Agent updates and rings: ring, eligibility and rollout](../reference/08-endpoints-and-rmm-a.md#agent-updates-and-rings-ring-eligibility-and-rollout), [Rollout %](../reference/08-endpoints-and-rmm-a.md#rollout-), [Publish agent versions](../25-endpoints-rmm-overview.md#publish-agent-versions), and the operator page [Build and release the agent](../operators/11-agent-build-and-rings.md).

### Installers

An installer is a copy of the current agent program (or an MSI template) with a small block added at the end that holds the server address, the enrollment token, the client name and, if set, your CA certificate. The download needs the token in the request body or header, never in the address, and answers a plain 404 for any token that is not currently usable. Limits per address in 10 minutes: 10 failures and 30 attempts; one token may be downloaded 30 times in that window. Windows (exe or MSI) and Linux are supported. The MSI is built on Linux and was never run on Windows; the page says so, and it is unsigned, so SmartScreen may warn.

### What can go wrong

| Symptom | Likely cause |
|---|---|
| Enrollment answers 401 | the body names the reason: code `invalid_token`, `revoked` or `expired` |
| Enrollment answers 403 "no uses left" or "device limit" | token used up, or the installation's device cap reached. The installer download answers a plain 404 for every unusable token; only the audit log says why |
| Enrollment answers 429 | 10 or more failures, or 60 or more attempts, from one address in 10 minutes |
| Device shows pending approval | no single clear asset match; an administrator decides |
| Calls answer 426 | the call was not over HTTPS (or the web server does not pass HTTPS on) |
| 503 "module_disabled" | the module or its service switch is off |
| Device never gets the update | wrong ring, rollout bucket, Min version, failed-version skip, or no https Service URL |
| Job shows Refused or context mismatch | the agent could not or did not run in the asked context; see the job's reason |

## Related guides

- [Build and release the agent](../operators/11-agent-build-and-rings.md)
- [Endpoints and RMM overview](../25-endpoints-rmm-overview.md)
- [RMM devices, jobs and policies](../26-rmm-devices-jobs-policies.md)
- [Patching, software and remote access](../27-rmm-patching-software-remote.md)
- [Endpoints settings reference](../reference/08-endpoints-and-rmm-a.md) and [part 2](../reference/08-endpoints-and-rmm-b.md)
- [Who can do what](02-permissions-who-can-do-what.md)
- [The audit log and its chain](06-audit-log-and-chain.md)
