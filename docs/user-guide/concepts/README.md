# How RivetMSP works: concepts, flow charts and security

Plain explanations of how RivetMSP works and how it keeps data safe, each with a flow chart and the same flow as text. Every page starts with a one-minute version and then goes into the details administrators need.

| Page | What it covers |
|---|---|
| [Architecture and the life of a request](01-architecture-and-request-lifecycle.md) | RivetMSP is one PHP web application with one database. |
| [Permissions: who can do what](02-permissions-who-can-do-what.md) | Every staff member has one **role**. |
| [Sign-in and sessions](03-sign-in-and-sessions.md) | You sign in with an email and password. |
| [Portal and guest access](04-portal-and-guest-access.md) | People outside your team reach RivetMSP in two ways. |
| [Encryption keys and the vault](05-encryption-keys-and-the-vault.md) | RivetMSP stores secrets such as mail passwords, API keys, webhook secrets and two-factor seeds in the database, but never in readable form. |
| [The audit log and its chain](06-audit-log-and-chain.md) | RivetMSP keeps two records of what people do. |
| [API sign-in and rate limits](07-api-authentication-and-rate-limits.md) | The RivetMSP API is how scripts, integrations and the Android app talk to your install. |
| [Remote MCP](08-remote-mcp.md) | MCP (Model Context Protocol) is a standard way for an AI app, such as Claude, to call tools on another system. |
| [Webhooks and event rules](09-webhooks-and-event-rules.md) | Whenever something happens in RivetMSP (a ticket is created, a sign-in fails, a credential is revealed), the system announces it as an event with a name such as `ticket.created`. |
| [Mail in and out](10-mail-in-and-out.md) | RivetMSP reads support mailboxes and turns each email into a ticket reply, a new ticket, or a held "Request" for a person to review. |
| [Ticket lifecycle, SLA and billing](11-ticket-lifecycle-sla-and-billing.md) | A ticket records a piece of work for a client. |
| [Workflows and the automation log](12-workflows-and-the-automation-log.md) | RivetMSP has two different things that people call automation, and this page keeps them apart. |
| [Quote, invoice and payment flow](13-quote-invoice-payment-flow.md) | A quote is an offer, an invoice is the bill and a payment is the money that settles it. |
| [Recurring invoices and contracts](14-recurring-invoices-and-contracts.md) | A recurring invoice is a saved set of invoice lines that RivetMSP turns into a real invoice every month or every year, on a date you choose. |
| [AutoPay and Stripe](15-autopay-and-stripe.md) | AutoPay charges a client's saved card automatically when an invoice made from a recurring invoice reaches its due date. |
| [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md) | Three money features sit beside invoicing. |
| [CRM: from lead to client](17-crm-lead-to-client.md) | A lead in RivetMSP is not a separate record. |
| [Data retention: archive, trash, delete and automatic clean-up](18-data-retention-archive-trash-delete.md) | RivetMSP removes data in four different ways, and the difference matters. |
| [Scheduled jobs and cron](19-scheduled-jobs-and-cron.md) | Much of what RivetMSP does happens without anyone clicking: sending queued email, reading the support mailbox, raising recurring tickets and invoices, sending reminders, taking backups, cleaning old data. |
| [The endpoint agent: enrolling, checking in, jobs and updates](20-endpoint-agent-lifecycle.md) | The endpoint agent is a small program that runs on a computer you manage. |
| [Security controls overview](21-security-controls-overview.md) | CSRF (cross-site request forgery) is an attack where a hostile web page makes your browser send a request to RivetMSP while you are signed in, so the request carries your session cookie. |
| [Security headers and the content security policy](21-security-headers-and-csp.md) | Every page RivetMSP sends carries a few instructions for the browser that limit what the page may do. |
| [How the Security module works](22-security-module-how-it-works.md) | Rivet orchestrates and records; the tool detects. |

## Flow charts

Every chart, in one place. Each links to the page that explains it step by step.

### Updating: check, back up first, pull, migrate, reload

![Updating: check, back up first, pull, migrate, reload](diagrams/backup-update-and-recovery-b.png)

### Backups: made, copied off the server, tested and watched

![Backups: made, copied off the server, tested and watched](diagrams/backup-update-and-recovery.png)

### Calendar feed: how a link is checked

![Calendar feed: how a link is checked](diagrams/calendar-feed-link-check.png)

Explained in [04-portal-and-guest-access.md](04-portal-and-guest-access.md).

### Compliance status: how the backup check reaches its result

![Compliance status: how the backup check reaches its result](diagrams/compliance-backup-check.png)

Explained in [21-security-controls-overview.md](21-security-controls-overview.md).

### One request through RivetMSP: who may get in, and what is checked on the way

![One request through RivetMSP: who may get in, and what is checked on the way](diagrams/d01-architecture-request-lifecycle.png)

Explained in [01-architecture-and-request-lifecycle.md](01-architecture-and-request-lifecycle.md).

### Can this person do this? How a technician request is decided

![Can this person do this? How a technician request is decided](diagrams/d02-permission-check.png)

Explained in [02-permissions-who-can-do-what.md](02-permissions-who-can-do-what.md).

### Signing in with a password: what is checked, in order

![Signing in with a password: what is checked, in order](diagrams/d03-sign-in.png)

Explained in [03-sign-in-and-sessions.md](03-sign-in-and-sessions.md).

### Stored secrets: how a secret is sealed and read

![Stored secrets: how a secret is sealed and read](diagrams/d04-encryption-keys.png)

Explained in [05-encryption-keys-and-the-vault.md](05-encryption-keys-and-the-vault.md).

### Rotating the encryption key, step by step

![Rotating the encryption key, step by step](diagrams/d04b-key-rotation.png)

### Showing or copying a vault password

![Showing or copying a vault password](diagrams/d04c-vault-reveal.png)

Explained in [05-encryption-keys-and-the-vault.md](05-encryption-keys-and-the-vault.md).

### The audit trail: sealing each entry and the nightly check

![The audit trail: sealing each entry and the nightly check](diagrams/d05-audit-seal-and-verify.png)

Explained in [06-audit-log-and-chain.md](06-audit-log-and-chain.md).

### Re-anchor: accepting the audit trail as it is now

![Re-anchor: accepting the audit trail as it is now](diagrams/d05b-audit-reanchor.png)

Explained in [06-audit-log-and-chain.md](06-audit-log-and-chain.md).

### An API call: how it is signed in, checked and throttled

![An API call: how it is signed in, checked and throttled](diagrams/d06-api-auth-and-rate-limits.png)

Explained in [07-api-authentication-and-rate-limits.md](07-api-authentication-and-rate-limits.md).

### Incoming email: what is checked before it is routed

![Incoming email: what is checked before it is routed](diagrams/d07-mail-in.png)

Explained in [10-mail-in-and-out.md](10-mail-in-and-out.md).

### Incoming email: reply, new ticket or Request

![Incoming email: reply, new ticket or Request](diagrams/d07b-mail-routing.png)

Explained in [10-mail-in-and-out.md](10-mail-in-and-out.md).

### Outgoing email: from the queue to the recipient

![Outgoing email: from the queue to the recipient](diagrams/d07c-mail-out.png)

Explained in [10-mail-in-and-out.md](10-mail-in-and-out.md).

### A ticket from creation to close: category rules, SLA clock and the close checks

![A ticket from creation to close: category rules, SLA clock and the close checks](diagrams/d08-ticket-sla.png)

Explained in [11-ticket-lifecycle-sla-and-billing.md](11-ticket-lifecycle-sla-and-billing.md).

### From closed ticket to invoice: time, charges and Ready to bill

![From closed ticket to invoice: time, charges and Ready to bill](diagrams/d08b-ticket-billing.png)

Explained in [11-ticket-lifecycle-sla-and-billing.md](11-ticket-lifecycle-sla-and-billing.md).

### A ticket automation rule: when it runs and what is logged

![A ticket automation rule: when it runs and what is logged](diagrams/d08c-automation-rules.png)

Explained in [12-workflows-and-the-automation-log.md](12-workflows-and-the-automation-log.md).

### How an SLA due date is counted in business time

![How an SLA due date is counted in business time](diagrams/d08c-sla-due-date-math.png)

Explained in [11-ticket-lifecycle-sla-and-billing.md](11-ticket-lifecycle-sla-and-billing.md).

### Quote to invoice to payment: what changes the status

![Quote to invoice to payment: what changes the status](diagrams/d09-quote-invoice-payment.png)

Explained in [13-quote-invoice-payment-flow.md](13-quote-invoice-payment-flow.md).

### Recurring invoices and contracts: when the next invoice appears

![Recurring invoices and contracts: when the next invoice appears](diagrams/d10-recurring-invoices-contracts.png)

Explained in [14-recurring-invoices-and-contracts.md](14-recurring-invoices-and-contracts.md).

### AutoPay: what happens on the due date

![AutoPay: what happens on the due date](diagrams/d11-autopay-charge.png)

Explained in [15-autopay-and-stripe.md](15-autopay-and-stripe.md).

### Stripe webhook: how an event becomes a payment

![Stripe webhook: how an event becomes a payment](diagrams/d11b-stripe-webhook.png)

Explained in [15-autopay-and-stripe.md](15-autopay-and-stripe.md).

### Accounting sync: what is pushed, when, and what if it fails

![Accounting sync: what is pushed, when, and what if it fails](diagrams/d12-accounting-sync.png)

Explained in [16-accounting-pax8-and-payroll.md](16-accounting-pax8-and-payroll.md).

### Pax8: cost pull and optional billing back

![Pax8: cost pull and optional billing back](diagrams/d12b-pax8-sync.png)

Explained in [16-accounting-pax8-and-payroll.md](16-accounting-pax8-and-payroll.md).

### Payroll: from hours to a finalized run

![Payroll: from hours to a finalized run](diagrams/d13-payroll.png)

Explained in [16-accounting-pax8-and-payroll.md](16-accounting-pax8-and-payroll.md).

### A CRM lead becomes a client, and a follow-up reminder fires

![A CRM lead becomes a client, and a follow-up reminder fires](diagrams/d14-crm-lead-to-client.png)

Explained in [17-crm-lead-to-client.md](17-crm-lead-to-client.md).

### What the system cron runs and when

![What the system cron runs and when](diagrams/d15-scheduled-jobs-and-cron.png)

Explained in [19-scheduled-jobs-and-cron.md](19-scheduled-jobs-and-cron.md).

### Endpoint agent: enrolling a device

![Endpoint agent: enrolling a device](diagrams/d17a-agent-enrolment.png)

Explained in [20-endpoint-agent-lifecycle.md](20-endpoint-agent-lifecycle.md).

### Endpoint agent: check-in and running a job

![Endpoint agent: check-in and running a job](diagrams/d17b-agent-checkin-and-jobs.png)

Explained in [20-endpoint-agent-lifecycle.md](20-endpoint-agent-lifecycle.md).

### Agent updates: who is offered a release, and how it is downloaded

![Agent updates: who is offered a release, and how it is downloaded](diagrams/d17c-update-rings-and-rollout.png)

Explained in [20-endpoint-agent-lifecycle.md](20-endpoint-agent-lifecycle.md).

### Building a new agent version on your own build host

![Building a new agent version on your own build host](diagrams/d17d-agent-build-host.png)

### Who can see what without a staff login?

![Who can see what without a staff login?](diagrams/d18-portal-and-guest-access.png)

Explained in [04-portal-and-guest-access.md](04-portal-and-guest-access.md).

### From an event to a webhook delivery or a rule action

![From an event to a webhook delivery or a rule action](diagrams/d19-webhooks-and-event-rules.png)

Explained in [09-webhooks-and-event-rules.md](09-webhooks-and-event-rules.md).

### An address you type into an integration: how it is checked

![An address you type into an integration: how it is checked](diagrams/d19b-outbound-address-guards.png)

Explained in [09-webhooks-and-event-rules.md](09-webhooks-and-event-rules.md).

### An AI app uses Remote MCP: reads at once, changes only after a person approves

![An AI app uses Remote MCP: reads at once, changes only after a person approves](diagrams/d20-remote-mcp.png)

Explained in [08-remote-mcp.md](08-remote-mcp.md).

### The CSRF token: minted at sign-in, checked on every change

![The CSRF token: minted at sign-in, checked on every change](diagrams/d21-csrf-token.png)

Explained in [21-security-controls-overview.md](21-security-controls-overview.md).

### Deleting a client with money records, and the asset Archive and Trash clocks

![Deleting a client with money records, and the asset Archive and Trash clocks](diagrams/d21-retention-archive-trash.png)

Explained in [18-data-retention-archive-trash-delete.md](18-data-retention-archive-trash-delete.md).

### Which security headers does a page get?

![Which security headers does a page get?](diagrams/d22-security-headers-and-csp.png)

Explained in [21-security-headers-and-csp.md](21-security-headers-and-csp.md).

### The Security module: from a switch to a finding to an action

![The Security module: from a switch to a finding to an action](diagrams/d22-security-module-flow.png)

Explained in [22-security-module-how-it-works.md](22-security-module-how-it-works.md).

### What the app container does at start

![What the app container does at start](diagrams/docker-container-start.png)

### Live ticket updates: how a reply reaches an open ticket page

![Live ticket updates: how a reply reaches an open ticket page](diagrams/live-ticket-updates-sse.png)

Explained in [01-architecture-and-request-lifecycle.md](01-architecture-and-request-lifecycle.md).

### Testing an event rule: a dry run that changes nothing

![Testing an event rule: a dry run that changes nothing](diagrams/rule-dry-run.png)

Explained in [09-webhooks-and-event-rules.md](09-webhooks-and-event-rules.md).

### Server status: what the page checks when you open it

![Server status: what the page checks when you open it](diagrams/server-status-page.png)

### Update page: the git and file-write checks

![Update page: the git and file-write checks](diagrams/update-git-ownership-checks.png)

---

This page is generated from the pages in this folder by `tools/build-section-indexes.py` (23 pages). Do not edit it by hand.
