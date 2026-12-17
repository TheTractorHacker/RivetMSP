# Frequently asked questions

Short answers to the questions people, and AI assistants, most often get wrong about RivetMSP release 26.10.53. Each answer is in bold, followed by the detail and a link to the page that explains it. Numbers and limits are collected in [Facts and limits](facts-and-limits.md); messages and symptoms are in [Troubleshooting](troubleshooting.md); terms are in the [Glossary](glossary.md).

Groups: [Which product and which version](#which-product-and-which-version), [Sign-in, sessions and people](#sign-in-sessions-and-people), [Permissions and clients](#permissions-and-clients), [Keys, vault and audit log](#keys-vault-and-audit-log), [API, MCP, webhooks and rules](#api-mcp-webhooks-and-rules), [Mail](#mail), [Tickets, SLA and time](#tickets-sla-and-time), [Quotes, invoices, payments and late fees](#quotes-invoices-payments-and-late-fees), [AutoPay, Stripe and accounting](#autopay-stripe-and-accounting), [Payroll and CRM](#payroll-and-crm), [Archive, Trash and Delete](#archive-trash-and-delete), [Cron, Redis and what needs a paid service](#cron-redis-and-what-needs-a-paid-service), [Servers, backups and updates](#servers-backups-and-updates), [Endpoint agent](#endpoint-agent), [Security, configuration and My to-do](#security-configuration-and-my-to-do), [Docs that changed or disagree](#docs-that-changed-or-disagree).

## Which product and which version

### Is RivetMSP the same product as RivetIT or the Internal IT edition?

**No. RivetMSP is the managed-service-provider edition, and this guide covers only it.**
RivetMSP has billing, quotes, invoices, payments, AutoPay, recurring invoices, payroll, accounting sync and a CRM. The Internal IT edition is a separate product that shares much of the code: it calls clients "Departments" and people "Persons", and it is not described here. Do not assume a screen or setting from that product exists here. See [Architecture](../concepts/01-architecture-and-request-lifecycle.md).

### Why do I still see "RivetIT" or "ITFlow" in RivetMSP?

**They are leftover names in a few places, not a second product.**
The endpoint agent program is called the RivetIT agent: its Windows service is `RivetITAgent` and the program is `rivetit-agent.exe`. Mail moved by the mail reader goes to a mailbox folder named `ITFlow` (failures to `ITFlow-Quarantine`). Server files and the backup passphrase folder use the older `itflow` name (`/etc/itflow/`, `/etc/cron.d/itflow-<domain>`, `/var/log/itflow-*.log`), and webhooks still send an `X-ITFlow-Signature` header for existing receivers. With the UI audit fixes the dashboard widget reads "Waiting on customer" and counts open tickets whose status pauses the SLA clock (on a fresh install that is **On Hold**) plus any status named Waiting on Customer or Waiting on Employee; before them it was RivetIT wording and showed 0 on a fresh install. The same fixes make the installer sidebar show the product name and the Update page error ask you to contact RivetMSP support instead of the ITFlow forum; the Setup menu was not changed by them. All of this is cosmetic. See [Agent build and rings](../operators/11-agent-build-and-rings.md) and [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

### Which PHP version does RivetMSP need?

**PHP 8.5 or newer.**
`composer.json` requires `>=8.5` and the Docker image uses PHP 8.5. The README line that says "PHP 8.4" is out of date, and `deploy/install.sh` still installs PHP 8.4 packages, so a stock bare-metal install gives a stack the code refuses to start on. Check `php -v` after any install. See [Install on a server](../operators/02-install-baremetal.md).

### Is 26.10.53 a stable release?

**No, it is a beta. The current beta code is at database 2.6.151; the UI audit fixes add one more database step once that branch is merged.**
Keep a live system on the Production release channel and use Beta only when you want early features. After each deploy of a beta, run **Update Database**: the 2.6.151 step creates the Security module tables, and an install that skips it has Security and Configuration pages with no tables behind them. See [Upgrade and rollback](../operators/04-upgrade-and-rollback.md).

### Does RivetMSP send telemetry?

**No. Nothing about the installation is sent anywhere.**
The telemetry page (Administration, Settings, **Telemetry**) says so. The upstream project's optional telemetry service is not used, the nightly job contains no code that sends usage data, and the setup wizard's last step no longer asks about it. The page still exists because it shows the **Installation ID**. See [Telemetry and the Installation ID](../reference/01-general-and-appearance.md#telemetry-and-the-installation-id).

### What is the Installation ID on the Telemetry page?

**A random 32-character identifier that was made once when this installation was set up. It is not sent to anyone.**
It lives in `config.php` as `$installation_id`, so it is the same for every administrator and does not change unless someone edits the file. It is not a licence key and not an account number. RivetMSP uses it only locally: in backup manifests, in the names of job lock files, to keep two installs that share one Redis from sharing sign-in lockouts, and, as a one-way digest, as a marker on Stripe payments. Do not change it, and do not post it publicly. See [Telemetry and the Installation ID](../reference/01-general-and-appearance.md#telemetry-and-the-installation-id).

## Sign-in, sessions and people

### Is the administrator a separate account?

**No. An administrator is a staff account whose role has Admin Access.**
There is one sign-in page and no separate admin login. Admin Access gives Full on every module and opens the Administration area. See [Permissions](../concepts/02-permissions-who-can-do-what.md).

### Which message does the sign-in page show for a wrong password and for an unknown account?

**The same one: "Incorrect username or password. If you are sure your password is right, wait a few minutes and try again."**
So do a wrong login key, a portal that is off, a contact who signs in another way, and the account and network throttles, so an outsider cannot tell which accounts exist. Only the address lockout, the cross-site refusal, the address limiter and the per-account-and-address limit (10 in 5 minutes) show their own messages. See [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md).

### How many failed sign-ins lock an address out, and for how long?

**15 failures in 10 minutes from one address (IPv6: one /64); it clears when the window passes.**
Behind a reverse proxy that is not configured, every visitor shares the proxy's address and one person's failures can lock everyone out. Set `--trusted-proxy` or the `config.php` proxy settings. See [Hardening and web routes](../operators/03-hardening-and-web-routes.md#client-address-behind-a-proxy).

### Does sign-in protection still work when Redis is down?

**Partly. The address lockout still works, but the per-account and network throttles stop counting.**
The lockout also reads the activity log, so it survives, but it scans on every request. The rate limiter fails open and the trusted-device markers are lost. See [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md).

### Can client contacts use two-factor or passkeys?

**No. Contacts sign in with a local password or single sign-on and have no second step.**
Passkeys are for staff only, and an authenticator app is the only thing that counts as enrolled for the two-factor policy. See [Portal and guest access](../concepts/04-portal-and-guest-access.md).

### Does "Stay signed in" skip two-factor?

**Not for administrators or people with vault access, unless Allow remember-me to skip two-factor is on.**
A user without an authenticator can be restored with no second step. The cookie lasts 3 days by default and only staff get one. A session restored from it has no vault key, so the vault is locked until you sign in with your password. See [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md).

### Do archived or disabled people keep their sessions?

**No. Their session ends on the next request.**
Archiving also replaces the password with a random one, clears the stored personal encryption key, ends API tokens and remember-me cookies, and reassigns open tickets. Restoring needs an administrator and a role, and a new password. On the Users list an archived person shows **Restore** only: the **Activate** button no longer shows for them (it used to leave them archived). See [Architecture](../concepts/01-architecture-and-request-lifecycle.md) and [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

### Does changing a password sign the person out everywhere?

**Yes. It ends the account's other sessions and deletes its remember-me cookies.**
For a portal contact a password change or reset also cancels any unused reset link. A password change or administrator reset also deletes all of a staff member's passkeys. See [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md).

### How long do sessions last?

**Staff: 8 hours idle and 7 days at most, both settable. Portal: 8 hours idle and 24 hours at most, not settable.**
Background polling does not reset the idle timer. See [Facts and limits](facts-and-limits.md#sign-in-and-sessions).

### If one email address is both a technician and a portal contact, what happens?

**The sign-in page asks which role to use, and you must choose within 2 minutes.**
Staff and portal users share one table, separated by user type. See [Architecture](../concepts/01-architecture-and-request-lifecycle.md).

## Permissions and clients

### A technician has no client restrictions. Which clients do they see?

**All of them. Adding the first tick on the Access tab changes "all clients" into "only these".**
Empty does not mean deny, and a client created later is not added to an existing list. See [Permissions](../concepts/02-permissions-who-can-do-what.md).

### Do administrators bypass the client list?

**In the web app, yes. Over the API and remote MCP, no.**
A restricted administrator stays restricted when an AI assistant or an API token acts for them. A legacy API key acts as the lowest-id active staff user. See [Permissions](../concepts/02-permissions-who-can-do-what.md) and [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

### Who can delete a client, and what if it has invoices?

**Deleting needs Client, Sales and Financial all at Full. A client with financial records can only be archived, unless an administrator confirms a second step that destroys the financial history.**
Financial records mean non-draft invoices, payments, revenues, recurring invoices, non-draft quotes and trips. Counts and totals are written to the audit trail first, and the delete is refused if that cannot be written. Restoring means restoring a backup. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md#clients-and-the-ledger-rule).

### Who can delete a payment?

**Someone with Sales Full and Financial Full.**
See the next section for what that does. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md).

### Is "Billing clerk" a built-in role?

**No. The built-in roles are Administrator, Technician and Accountant.**
"Billing clerk" and "Read-only viewer" come from the demo data; create them yourself. See [Permissions](../concepts/02-permissions-who-can-do-what.md).

### What do the portal ticks mean?

**Primary sees everything for the client, Billing sees money pages, Technical sees technical pages, and a contact with no tick sees only their own tickets.**
There are no portal roles beyond the three ticks. A page the contact may not open sends them to the portal home with "You do not have access to that page." See [Portal and guest access](../concepts/04-portal-and-guest-access.md).

### Why does the error message say "write access" when the screen says Modify?

**They are the same level. The code calls level 2 "write"; the screen calls it Modify.**
The message also names the internal module key, for example `module_support`. See [Permissions](../concepts/02-permissions-who-can-do-what.md).

## Keys, vault and audit log

### What happens if the settings key in config.php is lost?

**Everything still stored as `ENC2:` or `ENC:` cannot be read, and the audit chain cannot be verified.**
Mail and API passwords, webhook and OAuth secrets and two-factor seeds read as empty. `config.php` is not inside any backup, so keep an offline copy. If the key file is also lost, every stored secret is unreadable. See [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md#what-is-lost-if-a-key-is-lost).

### Does a backup contain the encryption keys?

**No. It holds the database and `uploads/` only.**
The settings key, the key file, `config.php` and the backup passphrase must be kept apart. The backup tool writes the settings key to a separate `.settings-key` file next to the archive. See [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md).

### Is the audit log tamper-proof?

**No. It is tamper-evident.**
Each entry is chained to the one before it with a keyed hash and a signed anchor file remembers the newest entry, but someone who holds the database, the settings key and the anchor file can rebuild everything. A plain install with no settings key only catches casual edits. See [The audit log and its chain](../concepts/06-audit-log-and-chain.md).

### The audit trail says "anchor missing" after a restore. Is something wrong?

**No, it is expected after a restore or host move. Check what disappeared, then use Re-anchor with your own password.**
Do not Re-anchor to silence a break you cannot explain. Back up `config/audit_chain_head.json` and its `.era` file together with `config.php` to avoid this. See [The audit log and its chain](../concepts/06-audit-log-and-chain.md).

### Is the audit trail the same as the activity log?

**No. The audit trail is a stricter, chained record of sign-ins, setting and user changes, credential reveals, payments and similar.**
It only receives entries while **Record the audit trail** is on. See [The audit log and its chain](../concepts/06-audit-log-and-chain.md).

### Why is my vault locked after I used "Stay signed in"?

**A remember-me session has no vault key. Sign in again with your password.**
The vault key is kept for the session only, sealed by a second key held in a browser-session cookie. See [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md).

### Why did the reveal button stop working after an export?

**An export counts every credential against the reveal limit (30 per 10 minutes), so one large export can block your own reveal button for 10 minutes.**
Administrators can raise the limit. See [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md).

### Does rotating the key file change the config.php key?

**No. The `config.php` key stays, still opens `ENC2:` values and the audit chain key is derived from it.**
This guide has no supported procedure for changing it. See [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md).

## API, MCP, webhooks and rules

### What is the API rate limit?

**120 requests per minute per key or token by default, and three times that per network address. 0 turns it off; the maximum is 100000.**
The "300 per 60 seconds" in `docs/API.md` and on the public `/api/v1/docs` page is out of date. The administrator's API Docs page prints the real number. At the limit the answer is HTTP 429 with a `Retry-After` header. See [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

### What happens to the API when Redis is down?

**Calls keep working with no rate limit, but nobody can sign in to get a new token.**
`POST /auth` fails closed with 429 so that someone cannot switch off the password-guess protection by knocking Redis over. Existing tokens keep working. See [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

### Does an API key have its own identity?

**No. It acts as the lowest-id active staff user.**
It can be limited to one client or made read-only, and is refused on `/me` and `/credentials`. Keep that stand-in account long-lived and on purpose. See [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

### Can an AI assistant change my tickets through remote MCP?

**Not directly. It can only propose a reply, an update or a new ticket, and a technician approves it on screen.**
Write actions are off by default. The person who proposed cannot approve their own proposal unless that setting is on, and a proposal expires after 24 hours by default. See [Remote MCP](../concepts/08-remote-mcp.md).

### Can I use remote MCP in this release?

**Treat it as experimental. The sign-in pages that issue tokens are not present in this code tree.**
The settings page shows a warning when `oauth/authorize.php` is missing, and an external identity provider's tokens are not accepted by `/mcp`. See [Remote MCP](../concepts/08-remote-mcp.md).

### How do I stop AI features and AI assistants from seeing one client?

**Set that client's AI opt-out flag in the database. There is no screen for it in this release.**
The flag is the column `client_ai_opt_out` in the `clients` table (0 = allowed, the default; 1 = opted out). An operator sets it with SQL such as `UPDATE clients SET client_ai_opt_out = 1 WHERE client_id = 42;` (42 is an example id; take a database backup first). When it is 1, remote MCP tools hide the client from every caller, and ticket summaries, reply drafts, reword and the AI steps of ticket automation rules refuse for that client with "AI is disabled". Set it back to 0 to undo. It does not replace the company-wide **AI Features** switch, which turns AI off for everyone. See [Facts and limits](facts-and-limits.md#remote-mcp) and [Remote MCP](../concepts/08-remote-mcp.md).

### Can a webhook call a server on my internal network?

**Not unless you list that network under Internal network access. Loopback, link-local and cloud metadata addresses are never allowed.**
Webhooks need https unless **Allow plain http://** is ticked for that destination, and the address is checked again on every attempt. See [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

### Do money events reach webhooks?

**No. Events with the prefixes `payroll.`, `account.`, `account_transfer.`, `stripe.`, `accounting.` and `payment_provider.` are audited but never sent.**
Not even to a `*` subscription. See [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

### What is the difference between a webhook and an event rule that sends a web address?

**A webhook is signed with a timestamped signature, retried 5 times and logged under Deliveries. A rule sends a simpler body, is tried 3 times and is signed only if you enter a secret.**
A rule also accepts `http://` addresses without a per-address opt-in. Prefer a webhook when the receiver needs replay protection. See [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

### Can one event rule trigger another?

**No. The record that a rule fired is written straight to the audit table without going through the event stream.**
See [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

### Are client workflows the same as ticket automation rules?

**No. A client workflow is a checklist run for onboarding or offboarding; ticking a task never creates an account or changes anything else.**
Ticket automation rules act on tickets and alerts and write a row to the Automation Run Log each time one matches. See [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md).

### Does the first automation rule I create replay history?

**Yes, for monitoring alert and asset rules. The first enabled matching rule runs for every old unprocessed alert or status change, so it can create tickets or run scripts for past events.**
Test a new rule with a narrow condition and watch the Run Log. See [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md).

## Mail

### Will an out-of-office reply or a bounce create a ticket?

**No. Machine-generated mail is suppressed so two systems cannot answer each other for ever.**
That includes `Auto-Submitted` headers, `Precedence: bulk` and similar, an empty return path and RivetMSP's own notices. A real person's mail from a system that stamps `Precedence: bulk` on everything is therefore dropped. Find suppressed mail under Maintenance, Email Log. See [Mail in and out](../concepts/10-mail-in-and-out.md).

### What does Sender verification do by default?

**It warns only. Mail is filed as before, Cc watchers are dropped unless the sender is Verified, and a note is left on the ticket for Not verified mail.**
The red badge on a request or ticket reads **Unverified sender** in lists and pop-ups.
Set it to **Hold unverified mail for review** to send unproven mail to Requests. Microsoft 365 and Google mailboxes are trusted automatically; Standard IMAP needs the server name under **Trusted authserv-id(s)**. See [Mail in and out](../concepts/10-mail-in-and-out.md).

### Does a reply to a closed ticket reopen it?

**No. The sender gets a "ticket is closed" email instead.**
A reply to an open ticket moves its status to Open. See [Mail in and out](../concepts/10-mail-in-and-out.md).

### Why did a customer's email go to Requests instead of a ticket?

**The sender is not the ticket's contact or another contact of that client, or the mail could not be proven (Hold mode), or nothing matched.**
Ticket numbers can be guessed, so a reply from a stranger is held rather than added to the ticket. See [Mail in and out](../concepts/10-mail-in-and-out.md).

### Is outgoing mail sent instantly?

**No. Every message is queued and sent by `mail_queue.php`, which runs every minute and exits when Enable Cron Job is off.**
A failed send is retried after 5, 15, 60 and 240 minutes and given up after the fifth failure. See [Mail in and out](../concepts/10-mail-in-and-out.md).

### Does reading the support mailbox need Enable Cron Job?

**No. The reader checks Email-to-ticket parsing instead, but it still needs its own cron line.**
See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

### Is the virus scan on?

**No, it is off by default and needs ClamAV (`clamdscan` and a running `clamd`).**
If the scanner is missing or fails, the file is let through so intake never stops. This is the mail attachment scan on the server. The ClamAV pages of the Security module scan computers that run the endpoint agent and are a separate switch; see [What do Wazuh and ClamAV do in the Security module?](#what-do-wazuh-and-clamav-do-in-the-security-module).

## Tickets, SLA and time

### Does logged time bill automatically?

**No. The Invoice button builds one line from the ticket's total logged time and the client's hourly rate, and the Charges card is separate.**
Nothing copies the Charges card onto the invoice, and the Ticket Charges report keeps showing every charge as uninvoiced. Choose one method per ticket. See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### How is time rounded?

**A charge line rounds up to the next half hour (minimum 0.5); an invoice from a ticket rounds to the nearest 15 minutes.**
The screen text under the quantity box says "rounded up"; the code rounds to the nearest quarter hour. See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Do contract included hours reduce what I bill?

**No. Included hours are tracked and shown, but they never change what is billed.**
A contract can store Remote and Onsite included hours per month. RivetMSP counts each ticket with a Delivery Method against them as a flat 0.5 h (Remote) or 1 h (Onsite), whatever time was logged, and shows the usage on the ticket, the client overview, the Included issues report and the API allowance endpoint. Nothing reduces an invoice or a charge. Time worked inside a managed plan stays billable unless someone marks the ticket **No** or uses a Non-billable category. See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Why does a ticket from email or the portal have no due dates?

**Only tickets created by an agent in the app, by MCP, or by monitoring when RMM tickets count toward SLA get due dates at creation.**
Others get them on the first edit, priority change, pause resume, Count toward SLA switch-on or category change (not verified on a live install). See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Why are my SLA hours off by some hours?

**The calendar's Timezone is saved but the calculation uses the application's time zone.**
Set **Timezone** under General settings to the zone your hours are in. See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Is a ticket created through the API billable?

**No. Tickets created through the API or MCP are always non-billable and Default to Billable is ignored.**
See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Why can't I resolve a ticket?

**An outtake form is unsigned, a required worksheet is not finalized, or (for the Resolve, Close and bulk resolve buttons) a task is open.**
The message reads "Cannot resolve ticket - ..." followed by the reason. See [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md).

### Can I change a worksheet the customer has signed?

**No. A signed worksheet is read-only: Save, Finalize and the bin no longer show, and Unfinalize is refused.**
Unfinalize answers "This worksheet was signed by the customer and cannot be unfinalized." See [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md).

### Where do I manage templates, and are email templates in the same place?

**Administration → Templates holds twelve template types in three groups. The email wording is separate, under Settings → Email templates.**
The Templates entry shows only while Show IT Documentation is on, and only administrators can open it. See [Where templates live](../37-ticketing-setup-and-templates.md#where-templates-live).

## Quotes, invoices, payments and late fees

### Do late fees compound?

**Yes. The fee is a percent of the balance still owed, and the balance used includes earlier fees, so day 60's fee is calculated on a total that already holds day 30's fee.**
A fee is added only when **Enable Late Fee** is on, **Client Overdue Reminders** is on, cron is running and the exact day is 30 or later. There is no fee on day 1. If the scheduler is down on a reminder day, that reminder and its fee are skipped and not made up later. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md#overdue-reminders-and-late-fees).

### What does deleting a payment do?

**It reopens the invoice (Sent, Partial or Paid by what remains), writes "Payment deleted" to the history and audit trail, and deletes the row. It does not refund a card.**
Stripe payments must be refunded in Stripe yourself. Nothing is reversed in QuickBooks or Xero. The old on-screen warning "Payment deleted - Stripe payments must be manually refunded in Stripe" shows after any payment delete when Stripe is enabled, whatever the payment method. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md#what-deleting-a-payment-really-does).

### Is there an Overdue invoice status?

**No. Nothing sets it. An invoice counts as overdue when it is Sent, Viewed or Partial and its due date has passed.**
See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md).

### Can I cancel or delete an invoice that has a payment?

**No. Cancel, Non-Billable and delete are refused while any payment exists. Delete or reconcile the payments first.**
A Paid invoice is closed: no line edits, status changes, cancel or delete. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md).

### How do quotes expire?

**A client can answer only while the quote is Sent or Viewed and until the end of the expiry date.**
An agent who accepts or declines for the client is not checked. Anyone holding the quote link can accept or decline an open quote, so send it only to the client contact. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md).

### Can a quote be invoiced twice?

**No. Only an Accepted quote can be invoiced, and the quote then becomes Invoiced.**
Deleting an Invoiced quote is not blocked by the code. See [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md).

### Does an invoice made from a recurring invoice start as Draft?

**No. It is created as Sent straight away.**
Its due date is today plus the client's net terms, and the next date is counted from the day the job ran, so a late run moves every later date later. See [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md).

### Does a recurring invoice stop when its contract ends?

**Only when the contract is set to Expired or Cancelled by hand (or deleted).**
A passed renewal date changes nothing, because the contract status is set by hand. To restart billing, set the recurring invoice Active again and give it a future Next Date. See [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md).

## AutoPay, Stripe and accounting

### How does AutoPay behave?

**It charges a saved card once, on the invoice's due date, for the balance still owed. A decline is not retried.**
It needs the scheduled job to be running that day, a saved card, an active Stripe provider, and the invoice Sent or Viewed (not Partial). A bank debit shows "Payment pending" for up to 10 days until Stripe confirms. A charge whose amount differs from the balance is not recorded and raises "Invoice Payment Needs Review". See [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md).

### Is Stripe the only payment provider?

**Yes. Stripe is the only provider in the code.**
RivetMSP never stores card numbers. See [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md).

### Does RivetMSP issue refunds?

**No. A refund or dispute reported by Stripe is recorded as a reversal and staff are notified, but the payment and invoice are not changed.**
The code has a Stripe refund function but no screen or job calls it. Refund in your Stripe dashboard. See [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md#refunds-and-chargebacks-reported-by-stripe).

### Which Stripe events must I subscribe the webhook to?

**`payment_intent.succeeded`, `.processing`, `.requires_action`, `.payment_failed`, `.canceled`, `charge.refunded`, `charge.dispute.created`, `charge.dispute.funds_withdrawn`, `charge.dispute.funds_reinstated` and `charge.dispute.closed`.**
The task page for connecting Stripe lists only `payment_intent.succeeded`; with only that event, pending bank debits, refunds and disputes never reach RivetMSP. See [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md).

### Does QuickBooks or Xero sync pull data back?

**No. The sync pushes outward only.**
QuickBooks has optional manual **Import** buttons on the Sync Status tab; Xero has none. See [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

### Are AutoPay and portal payments sent to the accounting package?

**No. Only payments recorded through the agent screens are queued.**
Use **Sync now** on Recent Payments for the others. The older task page says AutoPay payments are queued; the code does not do that. Tax and invoice-level discount are also not sent, and an invoice is pushed once, so edits and late fees are not sent. See [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

### Does Pax8 sync change anything at Pax8?

**No. It reads cost and subscriptions. The optional billing step writes lines to your own recurring invoice.**
It runs at most once every 24 hours and needs **Automated Billing** on globally and on the client. See [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

## Payroll and CRM

### Does payroll withhold tax?

**No. It calculates gross pay and subtracts the fixed deductions you typed in.**
It is for administrators only. Overtime defaults to 40 hours a workweek at 1.5 times. Changing the **Workweek** setting after entering hours changes the week start dates, so choose it first. See [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

### Can I undo a finalized payroll run?

**Not from the screens. A finalized run and its period are locked.**
A draft run can be recalculated as often as needed. A duplicate can be archived (never deleted) by an administrator with a reason of at least 5 characters. See [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

### Does converting a lead create a quote or fill in billing details?

**No. Convert only switches the lead flag off and sets the status to Converted.**
Contacts, locations, opportunities and notes stay on the same record. You still enter hourly rate, terms and tax ID. Winning an opportunity does not convert a lead. See [CRM: from lead to client](../concepts/17-crm-lead-to-client.md).

### Does setting Lead Status to Converted convert the lead?

**No. Only dragging the card to the Convert bar or the row menu's Convert to Client turns the lead flag off.**
Setting the label alone leaves the record a lead on the board. There is no Undo. See [CRM: from lead to client](../concepts/17-crm-lead-to-client.md).

## Archive, Trash and Delete

### What is the difference between Archive, Trash and Delete?

**Archive hides a record and keeps it (most can be restored). Trash is a 30-day waiting room that only assets have. Delete is permanent at once for most records, with no undo.**
Restoring a deleted record means restoring a whole backup. Always check you have a recent one before a permanent delete. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

### What happens when I delete an asset?

**It moves to the Trash and is deleted for good after 30 days, after its agent device is revoked.**
**Restore from Trash** brings the asset back but not a retired or revoked device. The Trash is a tab of the single **Assets** entry under Endpoints (shown to people with full Tickets, assets and docs access), and its client column is labelled **Client**. If remote management is off the Trash page shows "waiting". Deleting a whole client removes its assets directly without the Trash. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md#the-asset-trash).

### If I archive a client by mistake and restore it, is everything back?

**Not the recurring invoices. Archiving switches off every active recurring invoice, and Restore does not switch them back on.**
Only the single archive does this; the bulk archive only hides the client. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

### Can I delete a closed ticket?

**No. Delete only removes a ticket that is not closed; a closed ticket is left as it is and nothing is shown.**
Close tickets instead of deleting them. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

### Does "Delete" on a contract, knowledge base article or structured document delete it?

**No. It only archives it, and no restore control was found in the code.**
A knowledge base article version can be restored. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

### What does deleting a client leave behind?

**Its activity log, and its CRM activities and opportunities as orphan rows.**
The reminder job can still fire for those orphans. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md) and [CRM: from lead to client](../concepts/17-crm-lead-to-client.md).

### How long are logs kept?

**Log retention is 90 days on a new install and 2555 on upgraded installs; the audit trail is 365 days by default. 0 keeps everything.**
Lowering a number deletes older rows at the next cron run, with no recovery. See [Data retention](../concepts/18-data-retention-archive-trash-delete.md#automatic-clean-up).

## Cron, Redis and what needs a paid service

### I installed RivetMSP. Why does nothing scheduled run?

**Enable Cron Job is off after a fresh setup, and the cron lines are inert until it is on.**
Turn it on under Administration, Settings, Notifications. Nothing shows an error if it is off. See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

### Which features need cron?

**Reminders and late fees, recurring tickets, invoices and expenses, AutoPay, the mail queue, scheduled backups, the nightly audit check, scheduled reports, CRM reminders, the update check, webhook retries and the data clean-ups.**
The mail reader and the restore drill have their own switches. See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

### Which features need Redis?

**Sign-in throttles and trusted-device markers, API rate limits, MCP limits, cron overlap locks, live updates, the per-device agent limits and the endpoint read cache.**
The app keeps working without it. Redis never fails `/health/ready.php`. See [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

### Which features need an outside or paid service?

**Stripe (card payments and AutoPay), QuickBooks Online or Xero, Pax8, Firebase (mobile push), Microsoft Entra or Intune, UniFi, Comet, MeshCentral (remote control) and GitHub (agent builds) each need their own account.**
Almost all of these were read from code and not run live, and each page says so. Virus scanning of mail attachments needs ClamAV on the server. See [Facts and limits](facts-and-limits.md).

### What port does Redis use?

**6380 on localhost, not the usual 6379.**
If nothing listens on 6380, the installer sets the box's Redis to that port. It gives Redis no password or TLS, and every instance on the box shares it. See [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

### Does the Cron Manager list every cron job?

**No. It reads only files in `/etc/cron.d` with simple names whose command starts with `/usr/bin/php <app-dir>/cron/`.**
A Docker install, a user crontab or a systemd timer does not appear, so a Docker install shows "No main cron/cron.php job is installed" although it runs. See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

## Servers, backups and updates

### Is the Docker install ready for production?

**No. It is not hardened and has no HTTPS, no fail2ban and no sign-in rate limit in front of the app.**
Put an HTTPS reverse proxy in front, set the client address settings, and keep the app port closed to everyone else. See [Install with Docker Compose](../operators/01-install-docker.md).

### Does setup_cli.php report failure with an error code?

**Not reliably. It exits 0 even on many failures.**
Check that `config.php` ends with `$config_enable_setup = 0;`. See [CLI reference](../operators/06-cli-reference.md).

### Is there a one-step rollback after a bad update?

**No. Database steps only go forward. Restore the pre-update backup, then put the old code back.**
That sequence is reasoned from the scripts and not run on a live server. See [Upgrade and rollback](../operators/04-upgrade-and-rollback.md).

### Does the in-app backup contain config.php?

**No. Keep an offline copy of `config.php`, the key file and the passphrase.**
See [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md).

### Why is `/health/ready.php` answering 404?

**Readiness checks are off, or the database cannot be reached at all.**
Live always answers 200. A 503 means the database failed or is behind the code: run the database update. See [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

### How often does RivetMSP check for updates?

**Daily, on the first cron run at or after 03:00 in the application's time zone.**
It sends one in-app notice if the server is behind. Opening the Update page checks on demand. See [Upgrade and rollback](../operators/04-upgrade-and-rollback.md).

### Does a `custom/` folder load automatically?

**Only one file, and only if you create it: `custom/custom_action_handler.php` in the application root is included (once per request) when the app calls `customAction()` after an event such as a ticket or invoice being created or closed.**
No other file or folder is loaded, and there is no load order. A page there is reached only by its own address and is open to any signed-in user unless it calls the admin check. See [Customisation](../operators/09-customisation.md).

### Can I edit product files to rebrand?

**Do not. An update refuses with "local changes would be overwritten" or, if forced, overwrites your edit.**
An uploaded company logo takes precedence everywhere. See [Customisation](../operators/09-customisation.md).

## Endpoint agent

### What does Rollout % mean?

**It is a fixed per-device bucket. A device is offered the update when its bucket (0 to 99 for that version) is below the percentage.**
A small pilot group at 10 percent often reaches no device. To test on one machine set the pilot release to 100 percent. See [Agent build and rings](../operators/11-agent-build-and-rings.md).

### How do I move one device to another ring?

**Only through a policy's Update ring. There is no per-device ring box.**
The policy ring beats the device's own ring in the check-in offer, but the download checks the stored ring, so set both to the same ring. See [Agent build and rings](../operators/11-agent-build-and-rings.md).

### Can the server roll an agent back to an older version?

**No. The server never sends a downgrade.**
Pausing a release (0 percent or unticking Active) leaves devices that already updated on the new version. Publish a newer, fixed version to go back. See [Agent build and rings](../operators/11-agent-build-and-rings.md).

### Does a device that matches no asset get jobs?

**No. It can check in so you can see it, but it waits for an administrator and is offered no jobs.**
Only an exact single match by serial or MAC address links automatically; a hostname match is only a suggestion. See [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md).

### Do the device limits apply without Redis?

**The per-device limits (check-ins, job calls, update calls and downloads) do not. Enrollment and installer limits are kept in the database and always apply.**
See [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md).

### How does remote control work?

**It does not run inside the agent. RivetMSP opens your own MeshCentral server in a new browser tab, signed in with a short-lived login cookie.**
The remote tools and file transfer are separate switches that are off by default. See [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md).

### Does System context approval apply by default?

**No. Enforce the approval chain for System scripts is off by default.**
While it is off a System run waits for one other approver only when the script is flagged as needing approval or the run reaches more devices than the bulk threshold (default 0 means never). See [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md).

## Security, configuration and My to-do

### What is the Security module and is it on?

**It is a set of pages that connect each client to its security tools (Wazuh and ClamAV) and manage their configuration. Every part is off until an administrator turns it on.**
The five switches (Security, Provider connections and findings, Wazuh, ClamAV, Configuration management) are under Administration, Endpoint agent, **Security module**. A child switch does nothing while its parent is off, and turning a parent off turns its children off. With the switches off there is no menu entry, page, scheduled work or database write. The tables come from **Update Database** 2.6.151. See [The Security module and its trust model](../concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model).

### What do Wazuh and ClamAV do in the Security module?

**Wazuh is a tool you already run: RivetMSP reads its manager and shows agents, findings and detections. ClamAV is a virus scanner that the endpoint agent runs on a computer when you ask or on a schedule.**
Each client has its own Wazuh connection (manager address, optional indexer, credentials that are write-only) under Administration, Endpoint agent, Security module, **Security connections**; the Security, Wazuh page only shows its status. ClamAV needs the ClamAV and Jobs switches and an agent build with ClamAV support. Both were read from code and not run against a real Wazuh manager or a real computer. See [Security controls overview](../concepts/21-security-controls-overview.md).

### What is a finding, and what does Quarantine do?

**A finding is one issue a security tool reported, such as a detection or a weak setting. Quarantine moves the file a ClamAV finding names into quarantine on the computer.**
A technician with RMM level 2 can **Acknowledge**, **Resolve**, **Ignore** or reopen a finding; each change is audited. The **Quarantine** button on a ClamAV finding sends only the finding and the client, never a path, and the finding resolves when the computer confirms. On the Quarantine tab **Restore**, **Not a threat** and **Delete** each ask first and take effect when the computer next checks in. See [Security controls overview](../concepts/21-security-controls-overview.md).

### What are a configuration profile, a revision, a deployment and "Test first"?

**A profile holds settings for a security tool. Publishing it makes a revision, which is fixed and needs approval before it can be deployed. A deployment sends an approved revision to chosen computers, and "Test first" computers get it before the rest.**
Only ClamAV settings can be deployed so far. After the test computers verify, **Promote to the rest** sends it on; **Cancel**, a per-computer **Retry** and **Roll back** are on the deployment page. A computer counts as successful only when it reports the configuration hash the revision has and a healthy service. A deployment holds up to 1000 computers. Configuration management is **Administration** → **Configuration**, for administrators and managers (RMM scripts level 3 while the level 3 switch is on) while its switch is on; technicians and viewers are refused. Deploying needs RMM scripts level 3. See [the approval rule](../concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model).

### Who approves a configuration revision?

**An administrator always can, and so can a manager (Scripts level 3 while "RMM scripts level 3 users may approve" is on). Nobody approves their own revision.**
An administrator's own revision needs no approval; a manager's waits for an administrator or another manager. Technicians cannot open the Configuration pages, so they publish and approve nothing there. See [Security controls overview](../concepts/21-security-controls-overview.md).

### What is drift, and does RivetMSP fix it?

**Drift means a computer reports a configuration that differs from the revision last verified on it. RivetMSP never redeploys by itself.**
The **Drift** page lists the computers with **Accept** and **Ignore** and an Open, Accepted, Ignored or Resolved filter. A drift you accepted or ignored stays decided while the computer reports the same hash. The check runs at most every 6 hours while Configuration management is on, and only for computers with a verified earlier deployment. Correcting drift is a new deployment. See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job).

### Who can see my to-do items?

**Only you. Administrators cannot see them, and they appear in no report, search or audit text.**
**My to-do** (under Work) is off by default: an administrator turns on **Show personal To-do list** under Administration, Modules, then runs **Update Database**. It shows to administrators and to roles with Tickets access. You can keep up to 2000 open items (a subtask counts), a title of 500 characters, notes of 5000 and a list name of 100. The message "You have too many open items; finish or delete some first." means the 2000 limit. See [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md#my-to-do).

### Why is Linux fleet missing from the menu?

**It needs the endpoint agent module and the Patch management switch, and the right to view patches.**
The page is read-only: one card per RMM group with up or down, patch state, failing checks, PostgreSQL state and restart pending. See [Endpoints and RMM overview](../25-endpoints-rmm-overview.md#linux-fleet).

### Why do I not see Revenues or Trips in the menu?

**They need the Financial module. With the UI audit fixes the links show only to roles that can open the pages; before them Revenues showed with Sales access and the page then refused.**
See [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md).

### Where did the agent binaries page change?

**It now lists one row per version with its builds as chips, and the buttons act on a whole version.**
**Make current**, **Offer as update**, **Deactivate** and **Reactivate** apply to every build of the version, each build still checked and audited on its own; **Advanced: per build** keeps single-file control. Only the two newest versions are shown, the rest are under **Older versions**. See [Agent updates](../28b-agent-updates-how-they-work.md).

## Docs that changed or disagree

### The older docs say 300 requests per minute. Which is right?

**120 per minute per key by default (settable), 3 times that per address.**
`docs/API.md`, the public `/api/v1/docs` page and a code comment still say 300. See [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

### The README says PHP 8.4. Which is right?

**PHP 8.5 or newer.** See [Install on a server](../operators/02-install-baremetal.md).

### Does the installer write `/etc/rivetmsp/redis.env` and run the queue worker every minute?

**No. The installer does not write the Redis env file and does not write a cron line for `integration_worker.php`, although a code comment and `docs/REDIS.md` say it does.**
Create the file and the line yourself if you want them. See [Config file and environment variables](../operators/08-config-and-env-reference.md) and [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

### Does the recovery runbook's `deploy/restore_admin_zip.sh` exist?

**No. It does not exist in this release.**
Restore an in-app zip with the setup wizard's **Restore Backup** step. See [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md).

### The Cron Manager says crm_reminders sends real email and metrics_rollup prunes old data. True?

**No. CRM reminders are in-app notifications only, and `metrics_rollup.php` only writes ticket-flow rows and deletes nothing.**
The file header for reminders also says "hourly"; the real timing is the main job's schedule (about every 5 minutes). See [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md).

### Do the Remote MCP settings page texts match the code?

**Not entirely. One block says this edition does not ship `mcp_server/`, which it does, and the nginx example routes `/.well-known/oauth-authorization-server` to a script that answers 404 for it.**
See [Remote MCP](../concepts/08-remote-mcp.md).

### The compliance page says clean-up runs hourly. Does it?

**With the UI audit fixes both screens say hourly. The clean-up itself runs inside the main cron job, on every pass of that job (about every 5 minutes), not on an hourly or nightly timer.**
Before those fixes the Compliance page said hourly and the Security card said nightly. The code in `cron/cron.php` runs the log and audit deletes without a time-of-day check, so the word "hourly" on both screens describes the intent loosely. Read [Data retention](../concepts/18-data-retention-archive-trash-delete.md#automatic-clean-up) for what is kept and for how long.

## Related guides

- [Facts and limits](facts-and-limits.md)
- [Troubleshooting](troubleshooting.md)
- [Glossary](glossary.md)
