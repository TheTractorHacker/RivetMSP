# Mail, notifications and templates: settings reference

This chapter lists every setting that controls how RivetMSP **sends** mail (SMTP and the From addresses), **reads** mail (mailboxes and the mail-intake limits), what the **ticket e-mails say** (templates), and which **alerts** go out (the Notifications page, including mobile push). It also covers the two pages you use to see what happened: the **Mail Queue** (outgoing) and the **Email Log** (incoming). For the task-by-task walkthrough, read [Mail: turning e-mail into tickets, and sending it out](../30-mail-intake-and-sending.md) and [System settings and maintenance](../36-system-settings-maintenance.md).

**How to read this chapter.** Each page has a table with one row per setting: the label as shown on screen, the real default, and one line on what it does. Settings that can stop mail, lose mail, cost money or are risky to get wrong also have a **detailed block** below the table (follow the *Details* link in the row).

**Permission for every page here:** these are administration pages, open to users whose role is an **administrator role** only. There is no module level to grant. Technicians never see them. **Example data:** all values in the pictures belong to the fictional Lakeshore Managed IT demo. No mail server exists in the demo, so sending, polling and the connection tests were **not verified live**; the behaviour below is taken from the code (`admin/post/*.php`, `cron/mail_queue.php`, `cron/ticket_email_parser.php`, `cron/cron.php`).

**Two things to know first**

- **Cron must be on.** Outgoing mail is queued and sent by the scheduled job `cron/mail_queue.php`. That job stops at once if **Enable Cron Job** (Settings → Notifications) is off, and does nothing if **SMTP Provider** is "None". Reading mail is done by `cron/ticket_email_parser.php`, about every five minutes.
- **Secrets are never shown again.** Passwords, client secrets and tokens are stored encrypted. After you save them the box is empty and says "(saved - leave blank to keep current)". Leaving it blank on a later save keeps the old value; there is no way to clear one by saving blank.

---

## Mail (SMTP, IMAP, From addresses, tests)

**Where:** Administration → Settings → Access & communication → **Mail**. **Permission:** administrator role. **Turn on:** nothing; sending also needs cron (above).

![The Mail settings page: SMTP provider, the legacy IMAP card, and Mail From Configuration](../images/reference/mail/01-mail-settings.png)

*Figure 1: Settings → Mail. Example data. The SMTP host, port and password boxes appear only after you choose Standard SMTP.*

The page has four cards, each with its own **Save** button: SMTP (sending), IMAP (the old single mailbox), Mail From Configuration, and test tools. A save on one card never changes the others.

### SMTP: sending

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **SMTP Provider** <!--f:settings_mail.php#config_smtp_provider--> | None (Disabled) | Chooses how mail leaves RivetMSP: None, Standard SMTP (username and password), Google Workspace (OAuth) or Microsoft 365 (OAuth). With None, nothing is sent. [Details](#smtp-provider) |
| **SMTP Host** (placeholder "Mail Server Address") <!--f:settings_mail.php#config_smtp_host--> | blank | The server name your provider gave you, for example `smtp.example.com`. Standard SMTP only. Required when that provider is chosen. |
| **SMTP Port** (placeholder "Mail Server Port Number") <!--f:settings_mail.php#config_smtp_port--> | 0 until you enter one | Usually 587 with TLS or 465 with SSL. Whole number, 0 or more. Standard SMTP only. |
| **Encryption** <!--f:settings_mail.php#config_smtp_encryption--> | None | None, TLS (STARTTLS, port 587) or SSL (port 465). Pick the one your provider names; "None" sends in clear text and skips certificate checks. |
| **SMTP Username** (placeholder "Leave blank if no auth is required") <!--f:settings_mail.php#config_smtp_username--> | blank | The login for the SMTP account, often the full address. Leave blank for a relay that needs no login. |
| **SMTP Password** <!--f:settings_mail.php#config_smtp_password--> | blank | The login password or an app password. Stored encrypted; blank on save keeps the saved one. Ignored by the OAuth providers. |

#### SMTP Provider
- **What it affects:** every outgoing message: ticket notices, invoices, quotes, reminders, test mails, campaigns.
- **Default:** None (Disabled). The mail queue job logs "SMTP sending skipped: provider not configured" and exits.
- **Example:** Microsoft 365 (OAuth) with the shared app registration filled in below. If host, port or encryption are left blank, the job uses `smtp.office365.com`, port 587, TLS (Google: `smtp.gmail.com`, 587, TLS) and signs in as the From address.
- **If set badly:** messages pile up as **Queued** in the Mail Queue and never leave; or they fail five times and stop (see Mail Queue below). A wrong port/encryption pair shows as failed messages, not as an error on this page.
- **Note:** SMTP and IMAP are chosen independently, but if either one uses OAuth, the Client ID, Secret, Tenant and tokens typed in the IMAP card are used for both.
- **See also:** [Send mail: set up SMTP](../30-mail-intake-and-sending.md).

### IMAP: the legacy single mailbox

A blue note on the page says this card is **superseded by Mailboxes** (below); existing settings were moved there automatically. The fields still work and are still the place where the shared Microsoft/Google app registration is entered.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **IMAP Provider** <!--f:settings_mail.php#config_imap_provider--> | None (Disabled) | None, Standard IMAP, Google Workspace (OAuth) or Microsoft 365 (OAuth). Choosing an OAuth provider reveals the OAuth fields. For new inboxes use **Ticketing → Mailboxes** instead. |
| **IMAP Host** (placeholder "Incoming Mail Server Address (for email to ticket parsing)") <!--f:settings_mail.php#config_imap_host--> | blank | Incoming server name. Standard IMAP only. OAuth defaults are `imap.gmail.com` and `outlook.office365.com`. |
| **IMAP Port** (placeholder "Incoming Mail Server Port Number (993)") <!--f:settings_mail.php#config_imap_port--> | 0 until you enter one | 993 for SSL. The connection test fills in 993 for OAuth providers when empty. |
| **IMAP Encryption** <!--f:settings_mail.php#config_imap_encryption--> | None | None, TLS or SSL. Use SSL on 993. |
| **IMAP Username** (placeholder "Username (email address)") <!--f:settings_mail.php#config_imap_username--> | blank | The mailbox login, normally its address. The field is marked required, so the browser will not let you save the card with it empty. |
| **IMAP Password** <!--f:settings_mail.php#config_imap_password--> | blank | Stored encrypted; blank keeps the saved one. Not used for OAuth. |

### OAuth settings (shared by IMAP and SMTP)

Shown when either provider is Google or Microsoft. One app registration serves SMTP, the legacy IMAP and every Microsoft 365 mailbox. [Details](#oauth-app-registration)

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **OAuth Client ID** <!--f:settings_mail.php#config_mail_oauth_client_id--> | blank | The Application (client) ID of your app in Microsoft Entra or Google Cloud. |
| **OAuth Client Secret** <!--f:settings_mail.php#config_mail_oauth_client_secret--> | blank | The secret value (not the secret ID). It expires at the date you chose in Entra; renew it before then. Stored encrypted. |
| **Tenant ID (Microsoft 365 only)** <!--f:settings_mail.php#config_mail_oauth_tenant_id--> | blank | Your Microsoft directory (tenant) ID. Required for Microsoft; hidden for Google. |
| **Refresh Token** <!--f:settings_mail.php#config_mail_oauth_refresh_token--> | blank | Filled in automatically by **Connect Microsoft 365**. Paste one by hand only if you obtained it elsewhere. Stored encrypted. |
| **Access Token (optional – will refresh if expired)** <!--f:settings_mail.php#config_mail_oauth_access_token--> | blank | Leave blank. RivetMSP fetches a short-lived one from the refresh token and shows "Expires at" under the box. |

The **Microsoft OAuth Connect (Web)** row shows the callback address to register in Entra (`<your address>/admin/oauth_microsoft_mail_callback.php`) and the **Connect Microsoft 365** button. Clicking it first saves the IMAP card, then sends you to Microsoft to approve. It refuses to start unless IMAP Provider is Microsoft 365 and Client ID, Secret and Tenant ID are set. **Setup Guide** opens a step-by-step pop-up.

#### OAuth app registration
- **What it affects:** outgoing mail (when SMTP Provider is an OAuth one) and every Microsoft 365 mailbox on the Mailboxes page.
- **Default:** empty.
- **Example (made-up values):** Client ID `00000000-0000-0000-0000-000000000000`, Tenant ID `11111111-1111-1111-1111-111111111111`.
- **If set badly:** an expired or wrong secret shows as **Mailbox sign-in failed** alerts and failed outgoing mail. Saving the SMTP card does not touch these fields (an older bug that blanked them was fixed), but saving the IMAP card with a blank Client ID or Tenant ID does clear them.
- **Note:** the legacy "Connect Microsoft 365" button asks for the Exchange Online IMAP and SMTP scopes; the Mailboxes page connects through Microsoft Graph instead. Both use this one registration.
- **See also:** [Mail guide](../30-mail-intake-and-sending.md), [Integrations](../29-integrations.md).

### Mail From Configuration

Each address must be allowed to send through the SMTP account above, or your provider will reject the message.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **System Default: From Email** (placeholder "Email Address (ex noreply@yourcompany.com)") <!--f:settings_mail.php#config_mail_from_email--> | blank | Sender for system mail such as share links and anything without its own address. Also needed before the Test Email card appears. |
| **System Default: From Name** (placeholder "Name (ex YourCompany)") <!--f:settings_mail.php#config_mail_from_name--> | blank | Display name next to it. Letters, digits and spaces only: anything else is removed on save. |
| **Invoices: From Email** (placeholder "Email (ex billing@yourcompany.com)") <!--f:settings_mail.php#config_invoice_from_email--> | blank | Sender of invoice, payment and overdue-reminder mail. |
| **Invoices: From Name** (placeholder "Name (ex CompanyName Billing)") <!--f:settings_mail.php#config_invoice_from_name--> | blank | Display name for invoice mail. |
| **Quotes: From Email** (placeholder "Email (ex sales@yourcompany.com)") <!--f:settings_mail.php#config_quote_from_email--> | blank | Sender of quote mail. |
| **Quotes: From Name** (placeholder "Name (ex YourCompany Sales)") <!--f:settings_mail.php#config_quote_from_name--> | blank | Display name for quote mail. |
| **Tickets: From Email** (placeholder "Email (ex support@yourcompany.com)") <!--f:settings_mail.php#config_ticket_from_email--> | blank | Sender of ticket e-mails. A ticket that arrived through a mailbox is answered from **that mailbox's** address instead. [Details](#from-addresses) |
| **Tickets: From Name** (placeholder "Name (ex YourCompany Support)") <!--f:settings_mail.php#config_ticket_from_name--> | blank | Display name for ticket mail; also the fallback when a mailbox has no From Name. |

#### From addresses
- **What it affects:** who customers see as the sender, and whether the message is delivered at all.
- **Default:** all blank. In the demo only the System Default pair is filled (`support@lakeshoremsp.example`, "Lakeshore Managed IT"), as Figure 1 shows.
- **Example:** invoices from `billing@lakeshoremsp.example`, tickets from `support@lakeshoremsp.example`. Publish SPF and DKIM for that domain ([Mail guide](../30-mail-intake-and-sending.md)).
- **If set badly:** an address the SMTP account may not use makes the provider reject the mail (it shows as Failed in the Mail Queue). An address that is not a valid e-mail is **silently saved as blank** with the message "Mail From Settings updated". Names lose punctuation: "Lakeshore IT, Inc." becomes "Lakeshore IT Inc".
- **See also:** [Mailboxes](#mailboxes-incoming-mail), [Mail guide](../30-mail-intake-and-sending.md).

### Test tools (appear only when ready)

These cards show up only when enough is saved: the **Test Email Sending** card needs a host, port and System Default From (or a complete OAuth set); **Test IMAP Connection** needs the IMAP login; **Test OAuth Token Refresh** needs the OAuth fields. They are not visible in the demo.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Select an Email Address to send from** (`test_email`) <!--f:settings_mail.php#test_email--> | none chosen | Picks which From identity to test: System Default, Invoices, Quotes or Tickets (only ones that have an address). |
| **Email address to send to** (`email_to`) <!--f:settings_mail.php#email_to--> | blank | Where the test message goes. **Send** puts "Test email from RivetMSP" into the Mail Queue; it does not send directly. Watch the queue to see whether it reaches **Sent**. |

The **Test** button on the IMAP card logs in to the server and reports "Connected successfully" or the server's error. **Test OAuth Token Refresh** asks the provider for a new access token and stores it. Neither test sends or reads mail. (Not verified live: the demo has no mail server.) Note that the IMAP test does not verify the server's certificate.

---

## Mailboxes (incoming mail)

**Where:** Administration → Ticketing → Email intake → **Mailboxes** (`mailbox.php`). **Permission:** administrator role. **Turn on:** Settings → Ticketing → **Email-to-ticket parsing**, an **Active** mailbox, cron enabled.

![The Mailboxes page with its table, Quarantined mail card and the start of Mail intake settings](../images/reference/mail/02-mailboxes.png)

*Figure 2: Ticketing → Mailboxes. Example data: one mailbox and one quarantined message. The blue note appears until the Mail intake settings card has been saved once.*

![The Add Mailbox pop-up](../images/reference/mail/04-mailbox-add.png)

*Figure 3: Add Mailbox. The Edit Mailbox pop-up has the same fields, filled in, plus Connect or Reconnect Microsoft 365 for OAuth types.*

Add and Edit share the same fields, so each row carries two markers (add, then edit). Differences: in Edit the password box says "Leave blank to keep current password", and an OAuth mailbox shows a **Connect / Reconnect Microsoft 365** button once saved. The Delete button archives the mailbox (it is hidden from the list, mail stops being read).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Mailbox Name** <!--f:modals/mailbox/mailbox_add.php#mailbox_name--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_name--> | blank (required, 200 characters) | A label for staff, for example "Support Inbox". Shown in the list and in the Email Log filter. |
| **Email Address** <!--f:modals/mailbox/mailbox_add.php#mailbox_email--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_email--> | blank (required) | The address customers write to. Tickets that arrive here are answered **from** this address. An invalid address is refused ("a valid email address is required"). |
| **From Name** <!--f:modals/mailbox/mailbox_add.php#mailbox_from_name--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_from_name--> | blank | Display name on replies for tickets from this mailbox. Blank uses the Tickets From Name from Settings → Mail. |
| **Mailbox Type** <!--f:modals/mailbox/mailbox_add.php#mailbox_type--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_type--> | Standard IMAP (Username/Password) | Standard IMAP or Microsoft 365 (OAuth). Google Workspace exists in the backend but is hidden because it has no working sign-in step in this release. [Details](#mailbox-type) |
| **IMAP Username** <!--f:modals/mailbox/mailbox_add.php#mailbox_imap_username--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_imap_username--> | blank (required) | The login; for OAuth, the mailbox address. |
| **IMAP Host** (add: "Incoming Mail Server Address") <!--f:modals/mailbox/mailbox_add.php#mailbox_imap_host--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_imap_host--> | blank | Incoming server for Standard IMAP. Hidden for OAuth types. |
| **IMAP Port** <!--f:modals/mailbox/mailbox_add.php#mailbox_imap_port--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_imap_port--> | blank (hint 993) | Port number; 993 for SSL. Hidden for OAuth types. |
| **IMAP Encryption** <!--f:modals/mailbox/mailbox_add.php#mailbox_imap_encryption--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_imap_encryption--> | SSL (in Add) | None, TLS or SSL. Edit shows what is stored. |
| **IMAP Password** (edit: "Leave blank to keep current password") <!--f:modals/mailbox/mailbox_add.php#mailbox_imap_password--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_imap_password--> | blank | Use an app password. Stored encrypted; saved only for Standard IMAP. |
| **Queue unknown senders as Requests** <!--f:modals/mailbox/mailbox_add.php#mailbox_parse_unknown_senders--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_parse_unknown_senders--> | Off (unchecked in Add) | On: mail from people who match no contact or domain waits on **Requests** for a technician. Off: it is left unread in the mailbox and logged as Ignored. [Details](#unknown-senders-and-default-client) |
| **Default Client (for unmatched senders)** <!--f:modals/mailbox/mailbox_add.php#mailbox_default_client_id--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_default_client_id--> | None (guest / unassigned) | Send tickets from unknown senders to one client. Archived clients cannot be chosen. [Details](#unknown-senders-and-default-client) |
| **Sender verification** (Edit only) <!--f:modals/mailbox/mailbox_edit.php#sender_auth_mode_mb--> | Use the default (Mail intake settings) | **Use the default**, **Off**, **Warn only** or **Hold unverified mail for review**, for this mailbox alone. Stored as the choice for this mailbox; "Use the default" removes it. [Details](#sender-verification) |
| **Trusted authserv-id(s) for this mailbox** (Edit only) <!--f:modals/mailbox/mailbox_edit.php#sender_auth_authserv_ids_mb--> | blank (up to 250 characters) | Server names from the start of the `Authentication-Results` header. Blank uses the global list; a list here **replaces** the global list for this mailbox (the built-in Google and Microsoft names still apply). `none` as the whole value ignores the global list for this mailbox. A bad name refuses the whole edit ("nothing was saved"). |
| **Active** <!--f:modals/mailbox/mailbox_add.php#mailbox_active--> <!--f:modals/mailbox/mailbox_edit.php#mailbox_active--> | On | Only active mailboxes are polled. Untick to pause one without deleting it; the Health column then reads Inactive. |

*Note on the field list:* the scanned "default 1" for the two checkboxes is only their submit value. In the code, **Queue unknown senders** starts unchecked and **Active** starts checked in Add.

#### Mailbox Type
- **What it affects:** how RivetMSP signs in to read the mailbox and which fields are used.
- **Default:** Standard IMAP.
- **Example:** `support@lakeshoremsp.example`, Standard IMAP, host `imap.example.com`, port 993, SSL, with an app password. Or Microsoft 365 (OAuth): save the mailbox, edit it again, click **Connect Microsoft 365**.
- **If set badly:** switching an existing mailbox to OAuth saves its host, port and password as empty; switching back means typing them again. An OAuth mailbox that is not connected shows **Needs reconnect** in the Connected? column and is never read.
- **See also:** [Add a mailbox](../30-mail-intake-and-sending.md).

#### Unknown senders and Default Client
- **What it affects:** what happens to mail from people RivetMSP does not know. This decides whether strangers can create tickets.
- **Default:** unknown senders are **not** queued; no default client.
- **Example:** Queue unknown senders on, Default Client blank: a stranger's mail appears under Requests for review. Default Client "Northshore Dental" (example): unmatched mail becomes tickets for that client, with no review step.
- **If set badly:** with a Default Client set, spam and mail loops can create tickets for that client. With both off, customers who write from a new address see nothing happen (the Email Log says Ignored). The hourly per-sender cap below limits floods either way.
- **See also:** [Recurring tickets, request catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md).

### Mail intake settings (below the mailbox table)

One form, one **Save**. Values outside the allowed range are **clamped** to the nearest limit, not rejected; a non-number is rejected. Everything is validated first and saved together: if one value is refused the answer is "Nothing was saved." and none changes. Until the form has been saved once, a blue note **New: sender verification** appears above it. Stored in a separate key/value table, so a missing value means the default. These are shared by all mailboxes and by the outgoing queue. Only the fields with a marker below are in the field scan; the others are listed for completeness.

![The Mail intake settings card](../images/reference/mail/03-mail-intake-settings.png)

*Figure 4: Mail intake settings. Default values shown.*

| Setting | Default (range) | What it does, and when to change it |
|---|---|---|
| **Messages per sender per hour** | 20 (1 to 100000) | More than this from one sender in an hour and the sender is held as a request. Loop and flood protection. Raise it for a monitoring tool that mails often. |
| **Failures before quarantine** | 3 (1 to 50) | A message that fails processing this many polls is set aside. [Details](#quarantine-and-alerts) |
| **Max attachment size (MB)** | 25 (1 to 1024) | Per file; larger files are not imported and the ticket says so. |
| **Max attachments per message (MB)** | 50 (1 to 4096) | Total attachments of one message. |
| **Inline image cap (KB)** | 1024 (0 to 102400) | Larger inline pictures become attachments. 0 means no cap. |
| **Outbound emails per minute** | 120 (1 to 100000) | The Mail Queue job never sends more than this per rolling minute; the rest waits. Lower it if your provider throttles you. |
| **Failed polls before alert** | 3 (1 to 1000) | Consecutive failed polls before a "Mailbox unreachable" alert and the Failing badge. |
| **Poller silent after (minutes)** | 15 (5 to 10080) | Alert, and the Not polled badge, when an active mailbox has not been polled this long. Usually means cron is off. |
| **Repeat an alert at most every (hours)** | 6 (1 to 720) | Stops the same alert repeating. |
| **Alert email address(es)** <!--f:mailbox.php#alert_email--> | blank (up to 250 characters) | Comma separated. Blank emails every active administrator. Alerts also show as in-app notifications. A bad address is rejected by name. |
| **Virus scan attachments** (**Use ClamAV**) <!--f:mailbox.php#clamav_enabled--> | Off | Scans attachments with `clamdscan` when it is installed on the server; the label says "clamdscan not installed" in red otherwise. Turning it on without the program does not scan. |
| **Sender verification (default)** <!--f:mailbox.php#sender_auth_mode--> | Warn only (default) | **Off**, **Warn only (default)** or **Hold unverified mail for review**. Uses the SPF/DKIM/DMARC verdict your mail provider wrote in the `Authentication-Results` header. A mailbox can override it in its Edit pop-up. [Details](#sender-verification) |
| **Trusted authserv-id(s)** <!--f:mailbox.php#sender_auth_authserv_ids--> | blank (up to 250 characters) | Server names that begin the `Authentication-Results` header, comma or space separated, each optionally starting with `*.`. They are **added** to the built-in Google (`mx.google.com`) and Microsoft 365 names and never replace them. Needed for Standard IMAP mailboxes; without one their mail is never verified. The word `none` is refused here. |

#### Sender verification
- **What it affects:** whether mail whose From address cannot be proven is filed under a client or ticket. The From address is written by the sender; the only evidence is the verdict your own provider recorded, read from the **topmost** `Authentication-Results` header and only when its authserv-id is trusted. A message is **verified** with a DMARC pass, or an SPF or DKIM pass for the sender's own domain; look-alike (non-ASCII) sender domains never are. Results: verified, **not verified** (a trusted header with no passing check, or unreadable), **not checked** (no usable header).
- **Default:** **Warn only**. Mail is filed as before; mail that is not verified or not checked gets no Cc watchers; a failed one gets an internal note "Unverified sender" on the ticket, a reply with no verdict gets a softer "Sender not verified" note (at most once per ticket and sender per day). **Hold** sends mail that is not verified or not checked, and that would otherwise have been filed automatically, to **Requests** with the reason "Unverified sender". **Off** does nothing. Unverified mail counts in its own hourly bucket for the per-sender limit.
- **Example:** Microsoft 365 and Google mailboxes are trusted with no setup, so **Hold** works for them. A Standard IMAP mailbox: open a received message's headers, copy the name that starts `Authentication-Results:` (for example `mail.example.com`) into **Trusted authserv-id(s)**, then switch to **Hold**.
- **If set badly:** **Hold** on IMAP behind a forwarder or filter that adds no header (or with the wrong id) holds all mail, because nothing can be verified. An id that is too broad lets a header written elsewhere count. In **Requests** the badges are **Unverified sender**, **Not verified**, **Not checked** and (pop-ups only) **Verification not recorded**.
- **See also:** [Check who really sent a message](../30-mail-intake-and-sending.md#check-who-really-sent-a-message), [Recurring tickets, request catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md).

#### Quarantine and alerts
- **What it affects:** messages that keep failing, and who is told about mail problems.
- **Default:** quarantine after 3 failures; alerts to all administrators, at most every 6 hours per problem.
- **Example:** a damaged message fails 3 polls and appears under **Quarantined mail** with its last error. **Reset** gives it a fresh set of attempts (then move it back to the Inbox as unread); **Dismiss** removes the entry.
- **If set badly:** a very high failure limit makes the poller retry one bad message on every run; setting the alert address to a mailbox that is itself broken means nobody hears about it. The in-app notification is always raised as a safety net.
- **See also:** [Handle quarantined mail](../30-mail-intake-and-sending.md).

---

## Email Log (what happened to incoming mail)

**Where:** Administration → Maintenance → Activity & diagnostics → **Email log**. **Permission:** administrator role. **Turn on:** nothing; it fills as the poller runs. It is read-only.

![The Email Log with search, outcome and mailbox filters](../images/reference/mail/05-email-log.png)

*Figure 5: Maintenance → Email Log. Example rows, one per outcome; the demo has never polled a mailbox. The top two rows are held requests whose sender was not verified or not checked.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search from, subject, or detail** (`q`) <!--f:email_log.php#q--> | blank | Finds rows by sender name or address, subject or the detail text. Start here when a customer says their mail never became a ticket. |
| **Outcome** filter <!--f:email_log.php#outcome--> | All Outcomes | One of Ticket Created, Reply Added, Queued as Request, Bounce (NDR), Ignored, Suppressed (auto-reply), Duplicate (skipped), Rate limited, Quarantined. Meanings are in the [Mail guide](../30-mail-intake-and-sending.md). |
| **Mailbox** filter <!--f:email_log.php#mailbox_id--> | All Mailboxes | Limits the list to one (non-archived) mailbox. |

The funnel button opens a **Date range** picker (default: all time). Sorting is by Timestamp, newest first. Mailbox connection failures are not here; they are in **App Logs**, category Cron-Email-Parser.

---

## Mail Queue (outgoing mail)

**Where:** Administration → Maintenance → Jobs & mail → **Mail queue** (the page heading reads "Email Queue"). **Permission:** administrator role. **Turn on:** nothing.

![The Mail Queue page](../images/reference/mail/06-mail-queue.png)

*Figure 6: Maintenance → Mail Queue. Example data: a campaign waiting for the scheduled sender; nothing is sent from the demo.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search mail queue** (`q`) <!--f:mail_queue.php#q--> | blank | Searches id, From, To, names and subject. A date-range picker sits behind the funnel button. |
| **Row check boxes** (`email_ids[]`) <!--f:mail_queue.php#email_ids[]--> | none ticked | Select messages that are not yet **Sent**, then use **Bulk Action** to **Cancel** or **Delete** them. [Details](#queue-actions) |

#### Queue actions
- **What it affects:** mail waiting to go out. Statuses: Queued, Sending, Failed, Sent.
- **Default:** a message is retried after 5, 15, 60 and 240 minutes (five attempts in all). After the fifth failure it stops, an "Outbound email gave up" alert is raised, and a green paper-plane button on the row gives it a fresh set of attempts. A message stuck in Sending for more than 10 minutes is put back in the queue.
- **Cancel** does not remove the row: it marks it Failed with 99 attempts, which is never retried or alerted. The paper-plane button also appears on cancelled rows, so a cancelled message can be revived.
- **Delete** removes the row for good (the eye icon shows a message before you do).
- **If used badly:** bulk-deleting a pile of queued invoices means the clients never get them and nothing re-queues them. Prefer Cancel.
- **See also:** [Watch the outbound queue](../30-mail-intake-and-sending.md).

---

## Email templates

**Where:** Administration → Settings → Access & communication → **Email templates**. **Permission:** administrator role. **Turn on:** nothing; the "Send this email" switch is per template.

![An open template: switch, subject, blocks and live preview](../images/reference/mail/07-email-template-open.png)

*Figure 7: The "Ticket created" template, opened. Example data in the preview.*

Seven e-mails, one card each: **Ticket created**, **Ticket reply**, **Ticket resolved**, **Ticket closed**, **Ticket assigned** (to the technician), **Client portal password reset** and **Client portal password reset confirmation**. Each card has the fields below; Save, **Send test email to me** (queues a copy to your own address, subject prefixed "[TEST]") and **Reset to default** are per card. The shared header and footer are one extra card at the bottom.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Send this email** (`enabled`) <!--f:settings_mail_templates.php#enabled--> | On | Off stops that e-mail completely. Turning off Ticket created means clients get no acknowledgement. [Details](#template-body-and-reply-marker) |
| **Subject** | built-in text, for example `Ticket Created - [{ticket_number}] - {subject}` (max 500 characters) | Must not be empty. Click a placeholder button to insert it. Keep `[{ticket_number}]`: replies are matched back to the ticket by it. |
| **Body** (`body`, built from blocks) <!--f:settings_mail_templates.php#body--> | built-in blocks | Drag blocks: Text, Quote box, Button, Divider, Spacer, Reply marker, Advanced HTML. A live preview shows sample data. The server rebuilds the final HTML from the blocks when you save. Maximum about 1,000,000 characters. [Details](#template-body-and-reply-marker) |
| **Header HTML** <!--f:settings_mail_templates.php#header_html--> | blank | Replaces the logo or company name at the top of **every** template. Visual or HTML source tabs. No placeholders. Blank restores the default. |
| **Footer HTML** <!--f:settings_mail_templates.php#footer_html--> | blank | Added at the bottom of every template: a disclaimer, an address. No placeholders. |

A template shows **Customized** once saved and **Disabled** when switched off. Unknown placeholders are left blank, never shown raw. Values are HTML-escaped, except the three built by RivetMSP itself (`ticket_details`, `ticket_reply`, `csat_rating_html`).

#### Template body and reply marker
- **What it affects:** what customers read, and whether their replies thread back into the ticket cleanly.
- **Default:** each template ships with working text; Ticket created, Ticket reply and Ticket resolved start with the **Reply marker** (`##- Please type your reply above this line -##`) as the first block.
- **Example:** add a Text block with "Our hours are 8 to 6" above the signature. Keep the marker first.
- **If set badly:** the save is **not blocked**, but a yellow warning says what is wrong: "the reply marker is missing" or "is not the first block" (a customer's reply is cut at that line, so otherwise everything above it is copied into the ticket), or "there is no {portal_link}" (the customer has no way back into the ticket). Ticket created, reply, resolved, closed and password reset should keep a portal link.
- **Note:** an empty subject or body is refused ("Subject and body cannot be empty").
- **See also:** [Change what the ticket e-mails say](../30-mail-intake-and-sending.md), [Ticketing setup and templates](../37-ticketing-setup-and-templates.md).

---

## Notifications

**Where:** Administration → Settings → Access & communication → **Notifications**. **Permission:** administrator role. **Turn on:** this page *is* the switch for cron.

![The Notifications page](../images/reference/mail/08-notifications.png)

*Figure 8: Settings → Notifications. Example data; push is not configured in the demo.*

The top form (Scheduler to Expiration Alerts) has one **Save Settings** button. The Mobile App Push card below has its own buttons. Customer-facing mail on this page is only sent when SMTP is configured.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable Cron Job** <!--f:settings_notification.php#config_enable_cron--> | Off in a fresh install (demo: On) | Master switch for scheduled work: queued mail, mail polling, reminders, expiry alerts, recurring invoices and tickets. Also needs the server cron entries. [Details](#enable-cron-job) |
| **New Ticket Alert Email** <!--f:settings_notification.php#config_ticket_new_ticket_notification_email--> | blank (off) | Sends an internal message to this one address for every new ticket (from the portal, e-mail, cron or an agent). Blank disables it. Use a shared dispatch address. |
| **Client Portal Notifications** <!--f:settings_notification.php#config_ticket_client_general_notifications--> | On | Master switch for ticket e-mails **to clients**: created, replies, resolved, closed, CSAT reminders. Off means clients hear nothing. [Details](#client-ticket-notifications) |
| **Client Overdue Reminders** <!--f:settings_notification.php#config_send_invoice_reminders--> | On | E-mails clients about overdue invoices the day after the due date, then every 30 days. **Also gates late fees.** [Details](#client-overdue-reminders) |
| **Internal Overdue Alerts** <!--f:settings_notification.php#config_invoice_overdue_reminders--> | stored value (blank in a new database; setup scripts write `1,3,7`) | Described as "Notify staff when invoices become overdue". Not verified: no code reads the saved value (the line that used it in `cron/cron.php` is commented out). In-app "Invoice Overdue" notices come from Client Overdue Reminders. Leave it alone. |
| **Invoice Paid Notification** <!--f:settings_notification.php#config_invoice_paid_notification_email--> | blank (off) | E-mails this address when an invoice is paid online, by the portal, a recorded payment or autopay. Blank disables it. |
| **Recurring Invoice Emails** <!--f:settings_notification.php#config_recurring_auto_send_invoice--> | On | E-mails the client when a recurring invoice is generated. A recurring invoice also has its own e-mail switch; both must be on. |
| **Quote Accepted Notification** <!--f:settings_notification.php#config_quote_notification_email--> | blank (off) | E-mails this address when a client accepts **or declines** a quote through the guest link. The same value is also on the Quotes settings page. Needs SMTP host (not OAuth only), see the note below. |
| **Domain & Certificate Expiry** <!--f:settings_notification.php#config_enable_alert_domain_expire--> | On | Raises in-app alerts 45, 7 and 1 days before a domain or certificate expires. Turn off if you track expiry elsewhere. |

All five e-mail boxes accept one valid address; an invalid one is **saved as blank**. Each save is written to the audit log.

#### Enable Cron Job
- **What it affects:** nearly everything that happens without someone clicking: sending queued mail, polling mailboxes, reminders, recurring invoices, expiry alerts, clean-up.
- **Default:** off after setup (the column default is 0); the demo has it on.
- **Example:** an MSP that switched it on but never added the cron entries sees mail stuck as Queued and the "Mail poller silent" alert after 15 minutes.
- **Note:** the scheduler no longer posts a "Cron successfully executed" notice after each run (the bell no longer fills up). Runs are shown in the Cron Manager and the app log; the **Scheduled tasks ran** notification category is a leftover with nothing to show.
- **If set badly:** off means no e-mail leaves, no mailbox is read, no recurring invoice is made, with no error on screen except the alerts and the queue. The jobs exit with "Cron: is not enabled".
- **See also:** [System settings and maintenance](../36-system-settings-maintenance.md), [Webhooks, event rules and the job queue](../30b-webhooks-event-rules-and-jobs.md).

#### Client ticket notifications
- **What it affects:** the ticket e-mails defined in Email templates: created, reply, resolved, closed, plus the CSAT reminder and the "notify contact" tick-box on a ticket (which starts ticked when this is on).
- **Default:** On. Needs an SMTP provider or host as well.
- **If set badly:** turned off by mistake, clients stop receiving acknowledgements and replies although technicians see nothing wrong. Turned off on purpose, use it as an emergency stop.
- **Note:** a single ticket can also switch its e-mails off; that switch always wins.

#### Client Overdue Reminders
- **What it affects:** the overdue loop in the daily cron: for each unpaid, non-draft invoice it raises an in-app "Invoice Overdue" notice, e-mails the primary contact (from the Invoices From address), and, if **late fees** are enabled in Settings → Invoices, adds the late-fee line to the invoice.
- **Default:** On. Reminder days are fixed in code: 1, 30, 60, 90 days and so on, up to 740 days after the due date. The "every 30 days" text on screen is accurate after the first day.
- **Example:** invoice due 1 June; reminder on 2 June, 1 July, 31 July. With a 5% late fee configured, each of those runs after day 1 adds 5% of the balance.
- **If set badly:** **switching this off also stops late fees and the in-app overdue notice**, because they live in the same block. Switching it on with late fees enabled means money is added to invoices automatically. Check late-fee settings first.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

**Note (Quote Accepted Notification).** Quote accept and decline mail is only queued when an SMTP **host** is saved (`guest/guest_post.php` checks `config_smtp_host`). With an OAuth-only SMTP provider and no host, the notice may be skipped. Not verified live.

### Mobile App Push Notifications

Below the form. Push needs a Firebase project, the one-time setup steps listed on the page, and staff logged in to the mobile app. Nothing here can run in the demo (not verified live).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Paste service account JSON** (`firebase_service_account_json`; Update Key when already connected) <!--f:settings_notification.php#firebase_service_account_json--> | not configured | The Firebase service-account key file. Must be valid JSON with `type` = `service_account`, `project_id`, `private_key` and `client_email`. [Details](#firebase-service-account-key) |
| **Notification categories allowed to push** (Tickets; Invoices & Expenses; Quotes; Expirations; Backups; System & Admin) | all on | Switches, saved with **Save Categories**. Staff can only enable push for categories on here; turning one off disables it for everyone. |
| **Manage devices** (Revoke) | n/a | Lists each mobile-app login with owner, push status and last activity (Active means used in the last 7 days). **Revoke** deletes the login: the device is signed out. |
| **Send Test Push (mine)** | n/a | Appears when your own account has a registered device; sends to your devices only. **Remove** (bin icon) deletes the saved key. |

#### Firebase service account key
- **What it affects:** all mobile push. It is saved as a file, `config/firebase_service_account.json`, **not** in the database.
- **Default:** no file; the card shows "Push notifications are not configured".
- **Example:** paste the key text downloaded from your Firebase project (never share or commit it).
- **If set badly:** "Could not write configuration file - check server file permissions on config/" means the web server cannot write there. Because it is a file, it is **not** covered by a database backup and is lost on a rebuild: store the original safely. The private key sits readable on the server; limit who can read `config/`.
- **See also:** [API and mobile](../31-api-and-mobile.md).

---

## Odd behaviour noted while documenting

- **Note:** the Mail From card silently turns an invalid address into blank and strips punctuation from names, yet reports success.
- **Note:** "Internal Overdue Alerts" appears to do nothing (see above).
- **Note:** Mail Queue **Cancel** marks messages as Failed rather than removing them; Delete is the only way to remove a row.
