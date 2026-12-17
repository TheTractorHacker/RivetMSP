# Configuration management

**Configuration management** keeps the settings of a security tool as reviewed, numbered revisions and sends one approved revision to chosen computers, a few test computers first. You write a profile, validate it, publish a revision, have it approved, deploy it, and then watch for computers that drift from it. This page was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | The **Administration** sidebar entry **Configuration** (the user menu → **Administration**, last item under **Settings**; hover text "Security tool configuration: profiles, revisions, approvals, deployments and drift"). It opens six tabs: **Profiles and templates**, **Editor**, **Revisions**, **Pending approvals**, **Deployments** and **Drift**. The pages are `/admin/config_profiles.php` and five more `/admin/config_*.php` pages. The entry exists only while its switch is on. The **Endpoints** menu, under **Automation**, also lists an entry still named **Configuration management**; it opens the same pages. |
| **Who can use it** | **Administrators**, and **managers**. A manager is a role with **RMM Scripts** at level 3 (and **RMM** Read) while **Technicians with RMM scripts level 3 may approve runs** is on. **Technicians and viewers are refused** on every page and on every button: the page answers "Tell your admin: Your role does not have admin access." with status 403, and the form handler answers "Configuration management is for administrators and managers (Administration > Configuration)." A manager sees a one-item **Administration** menu (**Configuration**, plus **Back to the app**) and every other Administration page refuses them. Inside the pages each tab still asks for an ability, answered from the **RMM** and **RMM Scripts** levels: reading needs **RMM** Read; writing profiles needs **Scripts** level 2; approving needs an administrator, or **Scripts** level 3 while the level 3 switch is on; deploying and deciding drift needs **Scripts** level 3. The **Pending approvals** and **Deployments** tabs show only to people who hold those abilities. See [Security abilities](concepts/02-permissions-who-can-do-what.md#security-abilities). |
| **Turn it on** | An administrator switches on the RMM module, then under **Administration** → **Settings** → **Endpoint agent** → **Security module** the switches **Security** and **Configuration management**. **Provider connections and findings** is not needed. See the [settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). |
| **What it can change today** | Only **ClamAV** settings can be deployed so far. Wazuh is listed as a tool but its configuration file is not on the list of files the computer will write. |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no computer with ClamAV: the state of each computer was stored by a demo seed, and the apply on a real computer was read from the code and not run. The settings page says the same ("the agent-side apply has not run on a real machine yet"). See [Limits in this release](#limits-in-this-release).

## What it's for

- Keep one client's ClamAV settings in one place, with a history of who published what and when.
- Make a change go through a second pair of eyes before it reaches any computer.
- Try a change on one or two computers, and send it to the rest only when they report success.
- Undo a change on a computer by deploying the revision before it.
- See which computers no longer match what was deployed.

## At a glance

| | |
|---|---|
| **One client at a time** | Every tab has a **Client** list. A profile belongs to one client and applies to every computer of that client. |
| **Revisions never change** | Publishing makes a new numbered revision with a fingerprint (the first 12 characters of its SHA-256 are shown). Publishing the same text again makes no new revision. |
| **Approval rule** | A super administrator's revision needs no approval. A manager's revision waits for a super administrator or another manager. A revision whose author's role is technician also waits for a super administrator or a manager, but the screens no longer let a technician publish one (see [Who can write and approve](#who-can-write-and-approve)). Nobody approves or rejects their own revision, and a decision is made once. |
| **Nothing is sent by accident** | Saving, validating and publishing send nothing. Creating a deployment sends nothing. Only **Start** and **Promote to the rest** ask computers to apply a revision. |
| **The computer has the last word** | A computer counts as **Successful** only when it reports the exact fingerprint of the revision and a healthy service. If the write fails it restores its backup and reports **Rolled back**. |
| **Drift check** | Every six hours, from the scheduled job, for computers with a verified earlier deployment. |

## How the pieces fit

1. **Profile**: a draft of one tool's settings, written as JSON.
2. **Revision**: a published, numbered copy of the profile.
3. **Approval**: needed or not, depending on the role of whoever published it.
4. **Deployment**: one approved revision sent to chosen computers, in a test wave and a main wave.
5. **Drift**: a computer reports settings that are not the ones deployed.

## Profiles and templates

1. Open the user menu → **Administration**, then click **Configuration** (the last item). The first tab is **Profiles and templates**. An address from before the move, such as `/agent/config_profiles.php?client_id=3`, redirects (HTTP 302) to the same page under `/admin/`, with its query kept, so old bookmarks still work for the people who may open the page.
2. Choose the client in the **Client** list. The page reloads at once.
3. Read the list, or create a profile in the **New profile** card at the bottom.

![The Profiles and templates tab with two ClamAV profiles and the New profile form](images/security-module/38e-01-profiles.png)

*Figure 1 — **Profiles and templates** for Granite Peak Manufacturing. (1) The **Client** list. (2) The **State** of a profile. (3) **Edit**, or **View** when you cannot write. (4) **Revisions**. (5) The **Tool** list in the **New profile** form, which lists the tools whose switch is on. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **Name** | The profile's name. |
| **Tool** | **ClamAV** or **Wazuh**. |
| **Applies to** | **Client**: every computer of the client. This release creates only client-wide profiles. |
| **Format** | **JSON**. |
| **State** | **Draft**, **Validated** or **Published**. |
| **Changed** | When the draft last changed. |
| Buttons | **Edit** (or **View**), **Revisions**, and **Delete**. **Delete** asks first; published revisions stay. |

### Create a profile

1. In **New profile**, type a **Name** (up to 120 characters).
2. Choose the **Tool**. The **Format** is **JSON**.
3. Write the settings in **Settings**. ClamAV settings are one JSON object, for example `{"clamd.MaxThreads": 8}`. The box starts with `{}`.
4. Click **Create draft**. The editor opens with "Draft created. Validate it, then publish a revision."

A draft that cannot be read comes back as "The settings are not valid:" with the first reasons. Passwords never go in a profile: a setting that is a secret is refused, and the proxy password of ClamAV has no way to be deployed.

## Editor

Open a profile with **Edit** from the list. The editor is one page for one profile.

![The profile editor with the settings text, Save draft, Validate and Publish revision](images/security-module/38e-02-editor.png)

*Figure 2 — The **Editor**. (1) The settings text. (2) **Save draft**. (3) **Validate**. (4) **Publish revision**. Nothing reaches a computer until a revision is approved and deployed. Example data, not a live connection.*

| Button | What it does |
|---|---|
| **Save draft** | Stores the text in the box as the draft ("Draft saved."). |
| **Validate** | Checks the **saved** draft: at most 1 MiB, valid text, a JSON object, no secret field, and only settings the tool accepts. "The saved draft is valid." or "Not valid:" with up to five reasons. |
| **Publish revision** | Makes a numbered revision from the **saved** draft. With an unchanged draft it says "Nothing changed since the last revision, so no new revision was made." When approval is needed it says "Revision 3 published. It waits for approval." and opens **Revisions**. |

Validate and Publish use the saved draft, so click **Save draft** first. Under the box, **Settings this tool accepts** lists the setting names the tool allows. Without the ability to edit, the box is read-only and the buttons are absent.

## Revisions

The **Revisions** tab lists the published revisions of one profile. Choose the profile in the **Profile** list.

![The Revisions tab with two revisions of a profile and the text of the newest](images/security-module/38e-03-revisions.png)

*Figure 3 — **Revisions** of one profile. (1) The **Profile** list. (2) The **Fingerprint**. (3) The **Approval** state. (4) The text of revision 2, opened with **View**. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **#** | The revision number, counted from 1 for each profile. |
| **Published by** | The approval role of the author: for example **super_admin** or **technician**. |
| **When** | When it was published. |
| **Fingerprint** | The first 12 characters of the SHA-256 of the revision. The same value shows on **Drift**. |
| **Approval** | **No approval needed**, **Waiting for approval**, **Approved** or **Rejected**, with the reason when one was given. |

Click **View** to read the text of a revision under the table. A revision can never be edited or deleted: to change settings, edit the draft and publish again.

## Pending approvals

A revision waits here when its author's changes need approval. The page's own description still reads "A technician's revision needs a super administrator or manager. You can never approve or reject your own."

1. Open **Pending approvals**. Each row shows the profile, the revision (with a **View** link to read it), the author's role and when it was published.
2. Read the revision. Type a reason if you like (up to 200 characters).
3. Click **Approve** or **Reject**. The messages are "Revision approved." and "Revision rejected."

![The Pending approvals tab with one technician revision and Approve and Reject buttons](images/security-module/38e-04-approvals.png)

*Figure 4 — **Pending approvals**. (1) The author's role. (2) The optional **Reason**. (3) **Approve**. (4) **Reject**. Example data, not a live connection.*

| Author's role when publishing | Needs approval? | Who can decide | Can publish from these screens? |
|---|---|---|---|
| Super administrator (an administrator role) | No | not applicable | Yes |
| Manager | Yes | a super administrator or another manager | Yes |
| Technician (every other role, an unknown or inactive account) | Yes | a super administrator or a manager | No: refused before the editor opens |

- **Never your own.** On your own revision the buttons are replaced by "Your own change: someone else decides."
- **Manager.** RivetMSP has no manager role of its own. A user counts as a manager only while **Technicians with RMM scripts level 3 may approve runs** is on and the role has **Scripts** at level 3. That switch is off by default, so by default only administrators can open these pages, and with a single administrator nobody can approve a manager's revision. Turning the switch off again takes the pages away from managers.
- **Rejected or waiting revisions cannot be deployed.** Only revisions that are approved, or that needed no approval, appear in the deployment form.
- With nothing to decide the page says "Nothing waiting."

### Who can write and approve

| Person | Opens the pages | Writes a profile and publishes | Approves or rejects | Deploys |
|---|---|---|---|---|
| Administrator | Yes | Yes, no approval needed | Yes, never their own | Yes |
| Manager (**Scripts** level 3, level 3 switch on) | Yes, one-item **Administration** menu | Yes, the revision waits for an administrator or another manager | Yes, never their own | Yes |
| Technician (including **Scripts** level 2) | No, refused (403) | No | No | No |
| Viewer | No, refused (403) | No | No | No |

A technician cannot author a revision through the screens. Every route to the pages (the **Administration** menu, the redirect from the old address, the **Endpoints** menu entry) ends at the administrator-or-manager check, and the form handler repeats it, so no technician can create a draft, publish a revision or approve one. The wording about a technician's revision on **Pending approvals** and the **technician** value in **Published by** come from RivetCore's approval rule, which the pages still show. The demo has one seeded revision published by "technician" so that **Approve** and **Reject** can be shown. RivetCore also still checks the client scope and the ability on every action as the signed-in user.

## Deployments

A deployment sends one approved revision to chosen computers.

![The Deployments tab with two deployments and the New deployment form](images/security-module/38e-05-deployments.png)

*Figure 5 — **Deployments**. (1) The **State** of a deployment. (2) **Open**. (3) The **Revision** list of the **New deployment** form. (4) **Test first** next to a computer. Example data, not a live connection.*

### Create a deployment

The **New deployment** form appears when the client has at least one approved revision and at least one linked computer, and you may deploy. Otherwise a note says what is missing.

1. Choose the **Revision**. Each entry names the profile, the tool and the revision number.
2. Tick the computers that should receive it.
3. Tick **Test first** beside one or two of them to make a **test wave**. The others are the **main wave** and wait until you promote.
4. Click **Create draft deployment**. Creating does not send anything.

### Run it

1. Open the deployment with **Open**. The page shows the state, a count of computers by state and one row per computer.
2. Click **Start** and confirm. The test computers (or all computers, when none is marked) are asked to apply the revision.
3. Wait for the test computers to report. Each computer's row shows **Wave** and **State**, and the reason in **Detail** when it failed.
4. When every test computer is **Successful**, click **Promote to the rest** and confirm. The main wave is sent. Promoting before then is refused.
5. Watch the rows until every computer has settled.

![One deployment with Promote to the rest, Cancel and a Roll back button for the successful test computer](images/security-module/38e-06-deployment.png)

*Figure 6 — A deployment partway through. (1) **Promote to the rest**. (2) **Cancel**. (3) The **Wave** of a computer: **Test** or **Main**. (4) **Roll back** for a computer that succeeded and has an earlier revision. Example data, not a live connection.*

| Button | Where | What it does |
|---|---|---|
| **Start** | A draft deployment | Asks the computers of the first wave to apply the revision. |
| **Promote to the rest** | After the test wave | Releases the main wave once every test computer is successful. |
| **Cancel** | Until it has finished | Stops computers that have not received it. A computer already working finishes and reports. |
| **Retry** | A computer that failed | Queues the same revision for that computer again. |
| **Roll back** | A computer that succeeded and had an earlier revision | Deploys the previous revision to that computer as a new deployment, which opens. The first computer's row becomes **Rolled back** only when the new deployment verifies. |

The states of a computer, in the order they happen: **Draft**, **Awaiting approval**, **Scheduled**, **Queued**, **Offline**, **Downloading**, **Validating**, **Applying**, **Verifying** and then **Successful**, **Failed**, **Rolled back** or **Canceled**. A computer that is offline keeps its request and applies it at its next check-in.

![A deployment where one computer failed, with its reason and a Retry button](images/security-module/38e-07-deployment-failed.png)

*Figure 7 — A computer that failed. (1) The reason in **Detail**. (2) **Retry**. Example data, not a live connection.*

### What the computer does

The computer does its own checks; it does not trust the server's. It checks the size and SHA-256 of the settings, allows only the closed list of ClamAV settings (no `Include`, `User`, listener, hook or proxy password), finds the ClamAV file in a fixed list of places, refuses a path that is a symbolic link or writable by others, backs up the current file, writes the new one atomically, restarts only the ClamAV service, reads the file back and checks the service is active. If any step from the write on fails, it puts the backup back and reports **Rolled back**; if even that fails it reports **Failed** and says the restore failed. A deployment holds up to 1000 computers.

## Drift

A computer **drifts** when the configuration it reports is not the one that was last verified on it.

1. Open **Drift**. The page opens on **Open**.
2. Pick **Open**, **Accepted**, **Ignored**, **Resolved** or **All**.
3. For an open row, click **Accept** to keep the computer's own settings as the decision, or **Ignore** to leave it.

![The Drift tab with three computers in the states Open, Accepted and Ignored](images/security-module/38e-08-drift.png)

*Figure 8 — **Drift** with the **All** filter. (1) The filters. (2) The **Expected** fingerprint, from the deployed revision. (3) The **Reported** fingerprint, from the computer. (4) **Accept**. (5) **Ignore**. Example data, not a live connection.*

| Column | What it shows |
|---|---|
| **Computer** | The computer, as a link. |
| **Expected** | The first 12 characters of the fingerprint last verified on it. |
| **Reported** | The fingerprint of what the computer says it has now. |
| **Last seen** | When it last reported that value. |
| **State** | **Open**, **Accepted**, **Ignored** or **Resolved**. |

- **Never fixed for you.** RivetMSP never redeploys on its own. To put the approved revision back, create a new deployment.
- **A decision stays.** An accepted or ignored drift stays decided while the computer reports the same fingerprint. A different fingerprint opens it again; a matching one closes it as **Resolved**.
- **Only with a baseline.** Drift is recorded only for a computer with a verified deployment. With none, there is nothing to drift from.
- **Every six hours.** The check runs from the scheduled job, so that job must be running. There is no button to check now.
- With no rows the page says "No drift" and "Every computer matches what was deployed to it."

## Limits in this release

- Only ClamAV settings can be deployed. A Wazuh profile can be written, validated and published, but a Wazuh `ossec.conf` is not on the list of files a computer will write.
- The agent-side apply was read from the code and not run on a real computer. Try one pilot computer first.
- Settings are JSON only, and every profile applies to the whole client. The layers for a site, group, operating system or device exist in RivetCore but not on these screens.
- There is no schedule for a deployment on the screen, no screen for the approval rule (it uses the defaults) and no way to check drift on demand.
- A computer needs an agent built with the configuration jobs, ClamAV installed, the **Jobs** switch on and the remote features not disabled on the agent.
- The pages show one client at a time, with no search, sorting or export.

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| No **Configuration** entry in **Administration** | The **Configuration management** or **Security** switch is off, the RMM module is off, or you are not an administrator or manager. |
| "Your role does not have admin access" (403) on a Configuration page, or on the buttons | You are a technician or viewer. Only administrators and managers (**Scripts** level 3 with the level 3 switch on) may open the pages. Ask an administrator. |
| A manager lost access | **Technicians with RMM scripts level 3 may approve runs** was turned off, or the role's **Scripts** level fell below 3. |
| **Configuration management** is in the **Endpoints** menu but the page is refused | The entry follows the abilities (**RMM** Read and **Scripts** level 2), the page follows the administrator-or-manager rule. A technician sees the entry and is refused after the redirect. |
| A page says its switch is off | The notice names the switch and where to turn it on. |
| No **Pending approvals** or **Deployments** tab | You lack the approve or deploy ability. Approving needs an administrator or **Scripts** level 3 with the level 3 switch on; deploying needs **Scripts** level 3. |
| **Publish revision** says nothing changed | The saved draft is identical to the last revision. Edit and save first. |
| You cannot approve | It is your own revision, or you are not a super administrator or a manager. |
| **New deployment** is missing | The client has no approved revision, or no linked computer, or you may not deploy. |
| **Promote to the rest** is missing or refused | Not every test computer is **Successful** yet. |
| A computer stays **Queued** | It has not checked in, or its agent lacks the configuration jobs, or **Jobs** is off. |
| **Failed** with the file restored | The service did not come back with the new settings. Read **Detail**, fix the profile, publish and deploy again. |
| **Drift** is empty although computers differ | Drift needs an earlier verified deployment, and the check runs every six hours. |
| "Security data is not available" | Run **Update Database**; the tables come from RivetCore migrations 0066 to 0072. |

## Related guides

- [The Security module](38-security-module.md#manage-a-tools-configuration-optional)
- [Security overview](28c-security-overview.md)
- [ClamAV scans and Quarantine](38c-clamav-scans-and-quarantine.md)
- [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model)
- [Who can do what](concepts/02-permissions-who-can-do-what.md#security-abilities)
- [Settings reference: Configuration management](reference/08-endpoints-and-rmm-b.md#configuration-management-pages)
