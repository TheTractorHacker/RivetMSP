# Glossary

Every product term used in RivetMSP release 26.10.53, with a one-line meaning and a link to the page that explains it. Terms are in alphabetical order. A term in **bold** inside a definition is also in this list. Terms that belong to the Internal IT edition and do not exist here are in the last table.

## Terms

| Term | Meaning | Page |
|---|---|---|
| **Absolute session length** | The longest a staff session can last. It is a setting: default 7 days, minimum 1 hour, maximum 90 days. A portal session ends 24 hours after sign-in or after 8 hours without activity, and neither can be set | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Access tab** | The tab on a user where you tick the clients that person may see. No ticks means every client | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Active sessions** | The list on Account, Security of every staff sign-in, each revocable. Portal sessions are not listed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Admin Access** | The role setting that gives Full on every module and opens the Administration area. It is the only thing that makes someone an administrator | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Agent (staff)** | In the code and in the `agent/` area, a technician or staff user. Not the **endpoint agent** | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **Agent binary** | An endpoint agent program file published on your server under Administration, Endpoint agent | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **Allowed-clients list** | The set of clients a staff user is limited to. See **client scope** | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Anchor (audit)** | The signed file `config/audit_chain_head.json` that remembers the newest audit entry, so cutting off the end of the log is detected | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **API key (legacy)** | A key sent in `X-Api-Key` that acts as the lowest-id active staff user. Can be limited to one client or made read-only | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| **API token** | A 64-character bearer token made by `POST /api/v1/auth`. It acts as the person who signed in and ends after 90 days without use | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| **Approval chain** | The optional rule that a System script run needs a second approver and an administrator. Off by default | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Archive** | Hides a record and keeps it; most record types can be restored. Not the same as **Trash** or **Delete** | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| **Asset** | A device or item in documentation: computers, network gear, anything you track for a client. An asset can have an endpoint agent device | [Assets](../11-assets.md) |
| **Asset Trash** | The 30-day waiting room for deleted assets (the Trash tab of Assets). After 30 days the agent device is revoked and the asset is deleted for good | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| **Audit chain** | Each **audit trail** entry is linked to the one before it with a keyed hash, so an edited, removed or reordered entry is detected | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Audit log** | The plain activity log of what people do. Different from the **audit trail** | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Audit trail** | The stricter, chained record of sign-ins, setting changes, credential reveals, payments and similar. Needs **Record the audit trail** on | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **authserv-id** | The server name at the start of an `Authentication-Results` mail header. Standard IMAP mailboxes need theirs listed before mail can be marked Verified | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| **AutoPay** | Charges a saved card on the due date of an invoice made from a recurring invoice. Stripe only; a decline is not retried | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **Automation Run Log** | The 200 newest runs of ticket automation rules, with the result text. Under Ticketing, Ticket automation | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| **Backup passphrase** | The secret that encrypts backups. The in-app one needs 16 or more characters; the `backup.sh` one lives in `/etc/itflow/backup-passphrase` | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| **Billable** | A ticket flag saying the work is chargeable. A category can force it off; API and MCP tickets are always non-billable | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Bound directory** | A Microsoft directory a portal contact has been tied to at first single sign-on. Reset it to allow another | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Bucket (rollout)** | A fixed number 0 to 99 given to each device per agent version. A device is offered the update when its bucket is below **Rollout %** | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **Build host** | A machine you own, with Docker, that builds the agent program and uploads it to your server. The server never connects to it | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **Canonical vault key** | The copy of the vault master key kept in the settings, sealed like any stored secret, used to repair a user's own copy | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Charge (ticket charge)** | A line on the ticket's Charges card made from logged time. Separate from the invoice, which is built from logged time | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Charge attempt** | A row claimed before any card charge (AutoPay, agent, portal, guest page) so only one live attempt exists per invoice. States: processing, pending, succeeded, failed | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **CIMD** | Client ID Metadata Document: an AI app identifies itself by the address of a published metadata file. Off by default | [Remote MCP](../concepts/08-remote-mcp.md) |
| **ClamAV** | A virus scanner that stays a separate program on each computer. In the Security module the endpoint agent starts it on request or on a schedule, reads the result (version, signature age, detections) and, when a person asks, moves one file into quarantine. Not the same as the optional mail attachment scan on the server | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Client** | RivetMSP's name for a customer organisation of the MSP. The Internal IT edition calls this a Department | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **Client portal** | The area at `client/` where a **contact** signs in and sees their own client's data. Local password or single sign-on; no two-factor | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Client scope** | The rule that no rows in a user's allowed-clients list means all clients, and any rows means only those. Web administrators ignore it; the API and MCP do not | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Closed / Resolved** | Ticket states. Closed is a fixed state in this edition (there is no "counts as closed" flag). Only a **Pauses the SLA clock** flag exists on statuses | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Configuration profile** | A named set of settings for one security tool (only ClamAV settings can be deployed so far), written as a draft, validated and then published as a **Revision**. Configuration management is **Administration** → **Configuration**, for administrators and managers, while its switch is on | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Contact** | A person at a client. A contact with a portal login is a user of type 2. The Internal IT edition calls this a Person | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Contract** | A record of what you agreed to provide: dates, SLA hours and included support hours. Its status is set by hand. Ending it pauses linked recurring invoices | [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md) |
| **Cron / Enable Cron Job** | The server scheduler and the setting that switches the main job on. Off after setup, and nothing scheduled runs while it is off | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| **CSAT** | Customer satisfaction rating. A one-click star link per ticket; a low rating reopens the ticket | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **CSRF token** | A per-session token every staff save must carry. Guest pages use the link key instead | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **Dead-letter ("Failed for good")** | A job whose attempts are used up. It stays on the Job queue until someone presses **Retry** | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| **Delete** | Permanent at once for most records, with no undo. Restoring means restoring a backup | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| **Deployment** | The sending of one approved **Revision** to chosen computers, with optional **Test first** computers, Start, Promote to the rest, Cancel, per-computer Retry and Roll back. A computer is successful only when it reports the revision's hash with a healthy service | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Device approvals** | The queue of endpoint devices that matched no asset or are new reinstalls, waiting for an administrator | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Device token** | The 64-character credential an enrolled endpoint agent holds. Valid 365 days; only its hash is stored | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Dispute** | A card dispute reported by Stripe. Recorded as a reversal and staff are notified; the invoice is not changed | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **Drift** | A computer reports a configuration whose hash differs from the revision last verified on it. Recorded by a check at most every 6 hours; you Accept or Ignore it, and RivetMSP never redeploys by itself | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job) |
| **Drill (restore drill)** | A nightly test that restores the newest backup into a scratch database, checks it and drops it | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| **Dual role** | One email address that is both a staff user and a portal contact. The sign-in page asks which to use | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **ENC2** | The older format of stored secrets, sealed with the `config.php` key. Still readable | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Endpoint agent** | The small program on a managed computer. It enrolls once, checks in and runs jobs. Its Windows service is named `RivetITAgent` | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Enrollment token** | A secret built into an installer, of the form `rvte1.<12 hex>.<40 hex>`, shown once. It has an expiry and a maximum number of uses set when it is created | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Entra tenant pin** | The setting that limits portal Microsoft sign-in to one tenant | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Escrow** | Keeping copies of keys, `config.php` and passphrases apart from the backups, readable by two people | [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| **Event rule** | A **When / If / Then** rule inside RivetMSP that reacts to an event: create a ticket, notify technicians or send a web address | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| **Execution context** | The identity a script runs as on a device: System, Restricted or Current User | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Failed for good** | See **Dead-letter** | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| **Finding** | One issue a security tool reported for a computer, with a severity and a status (open, acknowledged, resolved, ignored). A technician with RMM level 2 changes the status; a ClamAV finding also has a **Quarantine** button | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Floor (audit)** | The first surviving audit entry, recorded in the anchor. Deleting old entries by hand breaks it | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Force MFA on next login** | A per-user flag that requires two-factor at the next sign-in, with no grace period | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Grace period** | Days an unenrolled person may still sign in after two-factor becomes required. 7 by default, 0 to 90 | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Guest link** | A private address that opens one record and lets the holder do one thing with it (view, pay, accept, sign, rate, approve), with no sign-in | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Hold mode** | The Sender verification setting that sends unproven mail to **Requests** | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| **Idempotency key** | A value sent to Stripe so a repeated charge request returns the first payment instead of making a second one | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **Idle timeout** | Minutes without a page request before a staff session ends. 480 by default | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Integration worker** | `cron/integration_worker.php`, an optional extra cron line that runs queued webhook and rule jobs every minute | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| **Job (endpoint)** | Work queued for a device: a script, patch, reboot or software task. Fetched and signed per request, at most 5 at a time | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Job queue** | The admin page listing queued webhook and rule jobs, with **Failed for good** and **Retry** | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| **Keepalive** | A background request the staff pages send to `/keepalive.php` every 8 minutes, when the tab becomes visible again and when the network returns. It only refreshes the session file on the server. It starts no session for a caller without a valid session cookie and does not reset the idle timeout | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Key file** | `/etc/rivetmsp/keys.json`, the file of encryption keys by id, kept outside the web folder | [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| **Key id (kid)** | The name of a key in the key file, such as `k1`. Stored in front of each `v3:` value | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Late fee** | A line named **Late Fee** added by the scheduled job on each reminder day from day 30 past due (30, 60, 90 and so on, up to 740; not every day). It is a percent of the balance still owed on that day, and it needs Late Fee and invoice reminders both switched on. Compounds | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| **Lead** | A client record with the lead flag on, plus source, status, owner and score. Convert switches the flag off | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| **Login key** | An optional secret in the sign-in address. With it required, a staff password is not checked without it | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **MCP (Remote MCP)** | Model Context Protocol: lets an approved AI app read, and propose changes to, tickets, clients, contacts, assets and articles | [Remote MCP](../concepts/08-remote-mcp.md) |
| **MeshCentral** | Your own remote-desktop server. RivetMSP opens it in a new tab for a device. The agent itself has no screen control, but it has built-in remote tools (services, file transfer) when remote management is on | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Module level** | A role's setting for one module: None, Read, Modify or Full (0 to 3) | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Module switch** | A company-wide on/off for a feature (for example the client portal, Knowledge Base, Payroll). Menus normally need both the switch and the role | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **My to-do** | A private list per technician under Work, with List and Board views, priority, list names and one level of subtasks. Off by default (Administration, Modules). Nobody else sees it, administrators included | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md#my-to-do) |
| **Net terms** | Days from invoice date to due date for a client | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| **Non-Billable** | An invoice status chosen by an agent; refused if the invoice has any payment | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| **Opportunity** | A sales deal on the CRM pipeline. Winning one does not convert a lead | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| **Outtake form** | A hand-over document a customer signs on a private page. An unsigned one stops a ticket being resolved | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Parked (starter pack)** | A newer starter-pack script text stored as a further, not-current version because an administrator had edited the script. Shown as an update waiting for review | [Devices, jobs and policies](../26-rmm-devices-jobs-policies.md) |
| **Pause the SLA clock** | A status flag that freezes the SLA clock while a ticket is in that status | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Pax8** | A cloud marketplace. RivetMSP pulls your cost and subscriptions and can optionally write licences onto a recurring invoice | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| **Payment provider** | The saved payment gateway under Administration, Billing. Stripe is the only one | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **PaymentIntent** | Stripe's record of one attempted charge. Only one payment is ever recorded per PaymentIntent | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **Pending action (proposal)** | A change an AI app proposed through MCP. It waits under **Service Desk**, **AI actions** until a technician approves it | [Remote MCP](../concepts/08-remote-mcp.md) |
| **Pilot / Stable** | The two update **rings** for the endpoint agent | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Policy (endpoint)** | A set of defaults and rules assigned to devices, including **Update ring** and check-in interval | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| **Portal ticks** | A contact's three flags that decide what they see: **Primary**, **Billing** and **Technical** | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **Poison message (quarantine)** | An email that made processing fail the set number of times (default 3, range 1 to 50). It is set aside and listed under Quarantined mail | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| **Quarantine (security)** | A ClamAV file moved aside on its computer by the Quarantine button on a finding. The Quarantine tab lists them with Restore, Not a threat and Delete. Not the same as a **Poison message (quarantine)** in mail | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Ready to bill** | A ticket that is closed, billable, not archived and not on an invoice | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Recovery codes** | Ten single-use codes for two-factor sign-in, shown once | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Recurring invoice** | A saved set of lines turned into a real invoice every month or year by the scheduled job | [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md) |
| **Redis** | An optional in-memory service for rate limits, locks, live updates and a read cache. Default port 6380. The app works without it | [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |
| **Re-anchor** | The audit trail action that accepts the chain as it is now and re-signs the anchor. Needs your own password | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Release channel** | **Production** (branch `master`) or **Beta** (branch `beta`) for updates | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |
| **Remember-me ("Stay signed in")** | A staff cookie that starts a new session without a password. 3 days by default | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Request (mail)** | An email held for a person to review under **Requests**, instead of becoming a ticket | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| **Retire / Revoke (device)** | Retiring ends an agent device after its asset has been archived 30 days; revoking ends its credential at once | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| **Reveal limit** | How many vault shows or copies a person may make: 30 per 10 minutes by default | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Revision** | One published, fixed version of a **Configuration profile**. A manager's revision needs approval from an administrator or another manager (Scripts level 3 while that setting is on); an administrator's needs none; nobody approves their own | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Rewrap** | Moving stored secrets to the active key. Run until nothing is left to move | [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| **Ring** | A group of devices for staged agent updates: pilot or stable. A release is offered to a ring at a **Rollout %** | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **Role** | A person's set of module levels. **Admin Access** makes it an administrator role | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Rollout %** | The share of a ring's devices offered a release, by fixed **bucket**. Raising it only adds devices | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **RPO / RTO** | Recovery point objective (data you can lose) and recovery time objective (time to get back). Filled in once and reviewed each quarter | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| **Seal / sealed** | An audit entry is sealed when its hash is chained to the previous entry. New entries are not sealed while the anchor file is missing | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Sender verification** | A mail setting (Off, Warn only, Hold) that uses your provider's recorded verdict to mark mail Verified, Not verified or Not checked | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| **Service URL** | The https address agents connect to. Needed to host installers and updates | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| **SLA calendar and policy** | The business hours and the response and resolution targets used to work out due dates | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **SLA exempt** | A category flag that switches the SLA off for its tickets | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **SSE** | Server-sent events: the live stream for notifications and ticket chat. Needs Redis | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| **Starter pack** | Ready-made endpoint scripts, check sets and policy drafts. Nothing runs by itself | [Devices, jobs and policies](../26-rmm-devices-jobs-policies.md) |
| **Step-up** | Asking for your password again before a vault reveal after 15 minutes without one | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Stripe** | The card-payment service. RivetMSP never stores card numbers | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| **Tamper-evident** | A record in which edits can be detected, but not prevented. The audit trail is tamper-evident, not tamper-proof | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| **Technician** | A staff user whose role is not an administrator role; also a built-in role name | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| **Test first** | A tick beside a computer on the new deployment form. Those computers get the revision first; the rest wait until you promote | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Throttle** | A limit that slows or refuses repeated attempts, such as sign-in layers and API rate limits | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Trash** | The 30-day waiting room that only assets have | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| **Trusted device** | A device with a valid remember-me cookie, or an address that completed a sign-in before. Kept 30 days in Redis; exempt from the account-wide throttles | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| **Update helper** | The root-owned `web-update.sh` plus one `sudoers` rule that lets the Update page update safely | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |
| **URL key (`url_key`)** | The 32-character random secret in a guest link, matched exactly with the record number | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| **v3 envelope** | The stored secret format `v3:<key id>:` plus base64, sealed with AES-256-GCM | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Vault** | The credential vault: client logins kept per client. Each user has their own copy of the vault key, locked by their password | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| **Wazuh** | A security monitoring system that a client runs. RivetMSP stores a sealed, write-only connection per client and shows its agents, groups, findings and detections; creating Wazuh groups is limited to administrators | [Security controls overview](../concepts/21-security-controls-overview.md) |
| **Webhook** | A signed message sent to another system when an event happens. Tried 5 times | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| **Worksheet** | A checklist on a ticket. When marked **Is Required** the ticket cannot be resolved until it is finalized | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| **Workflow (client)** | A checklist run for onboarding or offboarding a client or person. Ticking a task changes nothing else | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| **Workweek** | The payroll setting that decides how a pay period is cut into weeks for overtime | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |

## The products and the names

| Term | Meaning | Page |
|---|---|---|
| **RivetMSP** | The managed-service-provider edition this guide covers: service desk, billing, CRM, documentation and endpoint management in one application | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **RivetCore** | The shared library under the application (in `vendor/`) that provides the endpoint, workflow, webhook and MCP engines | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **RivetCore switches** | On/off settings in the database. Four are set to 1 by the 2.6.66 database update (`config_core_webhooks_enabled`, `config_core_workflow_enabled`, `config_core_automation_enabled`, `config_core_health_enabled`) and have no screen in Administration. Others default to off and have a screen: `config_core_todo_enabled` (Administration, Modules, added by DB 2.6.150) and the five Security module switches (Administration, Endpoint agent, Security module) | [RivetCore switches](../operators/08-config-and-env-reference.md#rivetcore-switches) |
| **RivetIT / Internal IT edition** | A separate product that reuses the same code for internal IT teams. It is out of scope here. Its name still appears in a few places, such as the endpoint agent's service name | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| **ITFlow** | The upstream open-source project RivetMSP started from. Its name survives in mail folder names, file names and some headers | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |

## Terms from the other edition that do not exist here

| Term | What is true in RivetMSP |
|---|---|
| **Department** | Called **Client** here. The Asset Trash client column used to be labelled "Department"; with the UI audit fixes it reads "Client" |
| **Person** | Called **Contact** here |
| **Counts as closed** | There is no such status flag. Statuses only have **Pauses the SLA clock**; Closed is a fixed state |
| **Kiosk** | No such feature was found in the code |

## Related guides

- [Facts and limits](facts-and-limits.md)
- [Frequently asked questions](faq.md)
- [Troubleshooting](troubleshooting.md)
