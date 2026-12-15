# Mail in and out

## In one minute

RivetMSP reads support mailboxes and turns each email into a ticket reply, a new ticket, or a held "Request" for a person to review. It also sends every notification and reply through a queue, so a slow or broken mail server delays mail instead of losing it.

Because anyone can write any address in the From line, RivetMSP also looks at the verdict your own mail provider recorded about the sender. Depending on a setting, it can mark mail it cannot vouch for, or hold it for review.

Machine-generated mail (out-of-office replies, bounces, RivetMSP's own notices coming back) never becomes a ticket, so two systems cannot answer each other forever.

## How it works

### Incoming mail: the checks

![A flow chart of incoming email: set-aside check, attachment limits and virus scan, the provider's sender verdict, duplicate check, auto-reply check, hourly sender cap and the Hold step](diagrams/d07-mail-in.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | cron/ticket_email_parser.php (stops when Email-to-ticket parsing is off; one copy at a time) |
| 2 | cron/ticket_email_parser.php, functions pollMailbox, pollMailboxImap, pollMailboxMicrosoftGraph |
| 3, 4 | cron/ticket_email_parser.php (IntakeStore isQuarantined); src/Mail/IntakeStore.php |
| 5 | cron/ticket_email_parser.php, function intakeHandleNormalized and mailIntakeLimits; src/Mail/InboundPreparer.php; src/Mail/AttachmentPolicy.php; src/Mail/ClamScanner.php |
| 6 | cron/ticket_email_parser.php, function processInboundMessage; src/Mail/SenderAuth.php, functions assessForMailbox and assess |
| 7, 8 | src/Mail/InboundRouter.php, function preRoute (isImported) |
| 9, 10 | src/Mail/AutoReplyDetector.php, function classify; cron/ticket_email_parser.php, function handleInboundNdr |
| 11, 12 | src/Mail/InboundRouter.php (rate_cap); src/Mail/IntakeStore.php, senderMessageCount; cron/ticket_email_parser.php (rate_limited case) |
| 13, 14 | cron/ticket_email_parser.php, function processInboundMessage (auth_block, held_would_route, reason unverified_sender) |
| 16 | cron/ticket_email_parser.php, function intakeRecordFailure; src/Mail/IntakeStore.php, recordFailure |

</details>

### The same flow as text

Applies to every mailbox type. The sender verdict is worked out first and used at the Hold step.

Applies to every mailbox type. The sender verdict is worked out first and used at the Hold step.

1. **Cron:** The mail reader runs for each active mailbox → go to step 2.
2. **Email server:** Fetch each unread message: Microsoft 365 over Graph, others over IMAP (outside service) → go to step 3.
3. **RivetMSP:** Set aside earlier after repeated failures? → yes: go to step 4; no: go to step 5.
4. **RivetMSP:** Skipped and marked read
5. **RivetMSP:** Apply attachment size limits; virus scan if switched on (security check) → go to step 6; processing throws an error: go to step 16.
6. **RivetMSP:** Read the provider's sender verdict: top Authentication-Results header from a trusted server (security check) → go to step 7.
7. **Database:** Message-ID already imported? → yes: go to step 8; no: go to step 9.
8. **RivetMSP:** Logged as duplicate; message moved out of the inbox
9. **RivetMSP:** Auto-reply, out of office, bounce or our own mail looping back? (security check) → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Logged as suppressed. No ticket, no reply. A bounce also tells admins
11. **RivetMSP:** Sender over the hourly cap (default 20)? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Held under Requests as Rate limited (up to 50 per sender per hour, no attachments); further mail is only logged. One alert per sender per alert window (default 6 h)
13. **RivetMSP:** Sender verification set to Hold, and sender not verified or not checked? (security check) → yes: go to step 14; no: go to step 15.
14. **RivetMSP:** Mail that would be filed by itself is held under Requests as Unverified sender
15. **RivetMSP:** Go on to routing: reply, new ticket or Request
16. **RivetMSP:** An error while processing is counted per message; at the failure limit (default 3) it is set aside: moved to ITFlow-Quarantine (an unplaceable message is flagged and marked read in place) and admins are alerted

*Note: Warn (the default) files mail as usual and drops Cc watchers unless the sender is Verified. A note is left for Not verified mail; for Not checked mail only when Cc watchers were dropped (replies: at most once a day per sender). Off skips the verdict.*

### Incoming mail: where it goes

![A flow chart of mail routing: thread match, ticket number, similar subject, known contact, client domain, unknown sender, then the reply checks](diagrams/d07b-mail-routing.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | src/Mail/InboundRouter.php, function preRoute; src/Mail/IntakeStore.php, resolveThread; src/Mail/MessageId.php, threadCandidates |
| 3 | cron/ticket_email_parser.php, function processInboundMessage (subject_has_tag) |
| 4 | cron/ticket_email_parser.php, function processInboundMessage (similar_text, 95 percent, 7 days, open tickets) |
| 5, 6, 10 | cron/ticket_email_parser.php (steps 3 and 4); includes/inbound_routing.php, functions inboundTrustedContact and inboundDomainOwnerClient; functions.php, function addTicket |
| 7, 8, 9 | cron/ticket_email_parser.php (step 5, bad_from_pattern, mail_log outcome ignored); functions.php, function createMailRequestFromInbound |
| 11, 12 | functions.php, function addReply, after the closed check (inboundAddressKey, inboundContactOfClient, createMailRequestFromInbound) |
| 13, 14 | functions.php, function addReply (ticket status 5: notice queued to the From address, outcome ticket_closed; runs before the contact check) |
| 15 | src/Mail/QuotedTextStripper.php, stripReply; functions.php, function addReply (status set to 2, technician email) |

</details>

### The same flow as text

1. **RivetMSP:** A message that passed the checks needs a home → go to step 2.
2. **Database:** In-Reply-To or References match a Message-ID we stored? → yes: go to step 13; no: go to step 3.
3. **RivetMSP:** Subject carries [your prefix + number] of an existing ticket? → yes: go to step 13; no, or no such ticket: go to step 4.
4. **Database:** Known contact or client domain, same client, open ticket, last 7 days, subject 95 percent alike? → yes: go to step 13; no: go to step 5.
5. **Database:** Sender is a registered contact of one client? → yes: go to step 10; no: go to step 6.
6. **Database:** Sender's domain listed by exactly one client with Route inbound mail on? → yes: a contact is created: go to step 10; no: go to step 7.
7. **RivetMSP:** Mailbox queues unknown senders, and the address has none of daemon, postmaster, bounce, mta? → yes: go to step 8; no: go to step 9.
8. **RivetMSP:** Held under Requests as Unknown sender, for an admin to convert or dismiss
9. **RivetMSP:** No match: logged as ignored and left flagged. An address with those words is handled as a bounce: admins told, nothing held
10. **RivetMSP:** New ticket: Low priority, source Email, email notifications always on
11. **RivetMSP:** Sender is the ticket's contact or another contact of that client? (security check) → no: go to step 12; yes: go to step 15.
12. **RivetMSP:** Held under Requests as Not the ticket contact. Never added to the ticket
13. **RivetMSP:** Ticket already closed? → yes: go to step 14; no: go to step 11.
14. **Email server:** The sender, whoever they are, is emailed to open a new ticket; nothing is held and the reply is not added
15. **RivetMSP:** Quoted history stripped; reply added; ticket status set to Open; assigned technician told

### Outgoing mail

![A flow chart of outgoing email: ticket email switch, queue row, cron and SMTP checks, address checks, send, retries at 5, 15, 60 and 240 minutes, and giving up after five attempts](diagrams/d07c-mail-out.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | functions.php, function addToMailQueue (ticketSendsEmail, email_override); includes/ticket_flags.php |
| 4 | functions.php, function addToMailQueue; src/Mail/MessageId.php, generate |
| 5, 6 | cron/mail_queue.php (config_enable_cron, SMTP provider check) |
| 7 | src/Mail/MailQueuePolicy.php, reapStuck (STUCK_MINUTES = 10) |
| 8, 9 | cron/mail_queue.php, function deliverQueueRow (PERMANENT = 99) |
| 10 | cron/mail_queue.php, function sendQueueEmail; src/Mail/MailQueuePolicy.php, sendBudget |
| 11 to 15 | cron/mail_queue.php, function deliverQueueRow; src/Mail/MailQueuePolicy.php (BACKOFF_MINUTES, MAX_ATTEMPTS, retryDueSql); src/Mail/MailHealth.php |

</details>

### The same flow as text

1. **RivetMSP:** Something sends an email: a reply, a notice, an invoice → go to step 2.
2. **RivetMSP:** Names a ticket whose Email notifications switch is off? → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Dropped before it is queued (unless the agent chose Email this reply anyway)
4. **Database:** Queue row saved with its own Message-ID and the ticket id (stored data) → go to step 5.
5. **Cron:** Enable Cron Job on and an SMTP provider chosen? → no: go to step 6; yes: go to step 7.
6. **Cron:** The job exits; mail waits in the queue
7. **Cron:** Rows stuck in sending for over 10 minutes go back to queued → go to step 8.
8. **RivetMSP:** Sender and recipient addresses valid, recipient domain has an MX record? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Marked failed for good: no retries, app notification
10. **RivetMSP:** Send over SMTP with Auto-Submitted, X-Auto-Response-Suppress and X-RivetMSP-Auto headers; at most 120 a minute → go to step 11.
11. **Email server:** Server accepts the message? → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Marked sent
13. **RivetMSP:** Was that the 5th failed attempt? → yes: go to step 15; no: go to step 14.
14. **RivetMSP:** Wait 5, 15, 60 or 240 minutes after failure 1, 2, 3 or 4, then try again (address checks run again; the first failure raises an app notification) → go to step 8.
15. **RivetMSP:** Gave up: one alert, Outbound email gave up. The send button on the failed row resets it to queued

## Details

**Mailbox types.** A **Microsoft 365** mailbox is read through Microsoft Graph. **Google Workspace** and **Standard IMAP** mailboxes are read over IMAP. Processed mail is moved to a folder named `ITFlow` in the mailbox, and failing mail to `ITFlow-Quarantine`. Connecting each type is in [Mail: turning e-mail into tickets, and sending it out](../30-mail-intake-and-sending.md#receive-mail-add-a-mailbox).

**What counts as machine-generated mail.** Any one of these: an `Auto-Submitted` header other than `no`; `Precedence` of bulk, junk, list or auto_reply; `X-Auto-Response-Suppress` containing All, OOF or AutoReply; an `X-Autoreply`, `X-Autorespond` or `X-Auto-Reply` header; an empty `Return-Path`; the header `X-RivetMSP-Auto` (or the sibling edition's `X-RivetIT-Auto`); or an out-of-office style subject. A delivery report or a bounce-style subject is treated as a bounce: admins are told and a system note is left on the original ticket. Nothing is deleted; find these under Maintenance → Email Log with the filter for auto-replies. A real person's mail from a system that stamps `Precedence: bulk` on everything is therefore dropped.

**Sender verification.** The From address is the sender's own claim. RivetMSP reads the `Authentication-Results` header your provider added, but only the topmost one, and only when the server name at its start is one you trust. Microsoft 365 and Google mailboxes are trusted automatically. A Standard IMAP mailbox needs its server name listed in **Trusted authserv-id(s)**. Three results are possible:

| Result | Meaning |
|---|---|
| **Verified** | The provider reports a DMARC pass, or an SPF or DKIM pass that matches the sender's own domain. |
| **Not verified** | The sender's domain is non-ASCII or an `xn--` name (always, whatever the headers say), or a trusted header is present but shows no matching pass, shows a DMARC failure, or cannot be read. |
| **Not checked** | No usable header: IMAP behind a forwarder, a server name you did not list, a header that cannot be read from an untrusted server, or no header at all. |

The setting **Sender verification (default)** has three modes, and a mailbox can override it: **Off** (no check), **Warn only** (the default: mail is filed as before and Cc watchers are dropped unless the sender is Verified. A note is left on the ticket for Not verified mail; for Not checked mail only when Cc watchers were dropped, and on a reply at most once a day per sender) and **Hold unverified mail for review**. In Hold mode, mail that is not verified or not checked, and that would otherwise have been filed on its own, goes to **Requests** with the reason "Unverified sender". Mail that would not have been filed anyway keeps its old outcome. Unproven mail is counted in its own hourly bucket, so someone forging a client's address cannot use up that client's allowance. Details and screens: [Check who really sent a message](../30-mail-intake-and-sending.md#check-who-really-sent-a-message) and [reference chapter 02, Sender verification](../reference/02-mail-and-notifications.md#sender-verification).

**Limits you can change** (Mailboxes → Mail intake settings, see [reference chapter 02](../reference/02-mail-and-notifications.md#mail-intake-settings-below-the-mailbox-table)):

| Setting | Default | Allowed range |
|---|---|---|
| Messages per sender per hour | 20 | 1 to 100000 |
| Failures before quarantine | 3 | 1 to 50 |
| Max attachment size (MB), per file | 25 | 1 to 1024 |
| Max attachments per message (MB) | 50 | 1 to 4096 |
| Inline image cap (KB) | 1024 | 0 to 102400 (0 = no cap) |
| Virus scan attachments | off | on or off |
| Outbound emails per minute | 120 | 1 to 100000 |
| Failed polls before alert | 3 | 1 to 1000 |
| Poller silent after (minutes) | 15 | 5 to 10080 |
| Repeat an alert at most every (hours) | 6 | 1 to 720 |

A file over a limit is not imported and the stored message ends with a list of what was left out. Inline pictures up to the cap are embedded in the body; larger ones become ordinary attachments. The virus scan needs `clamdscan` and a running `clamd`. If the scanner is missing or fails, the file is let through, so a broken scanner never stops intake.

**Rate cap and held copies.** Once a sender already has 50 rate-limited Requests in the last hour, further mail from them is only logged, yet it is still marked handled and moved out of the inbox. Held copies carry no attachments and the body is cut at 20000 characters. The alert is sent once per sender per **Repeat an alert at most every** window (default 6 hours).

**Subject tag.** The ticket number in a subject is matched only in the form `[<your ticket prefix><number>]` (default prefix `TCK-`). If that ticket does not exist, the message goes on to the similar-subject, contact, domain and unknown-sender steps. A reply to a closed ticket, by thread or by tag, always gets the "ticket is closed" email at the From address, whoever sent it and without a noreply filter, and nothing is held. In Warn mode a forged From address can therefore make the system send that one canned email to a third party; the `Auto-Submitted` headers limit loops.

**Domain routing safeguards.** Free-mail domains (gmail.com, outlook.com and similar) and archived domains never route. A contact whose address is held by several clients, or whose domain is owned solely by another client, is not trusted. Archived contacts are ignored.

**Attachments.** Files on tickets and replies are filtered by an extension allow-list. Other files are dropped without notice and only an activity-log line "Blocked attachment" is written. Held Requests keep all files, stored as `.bin`, until the Request is converted.

**Reading limits and clean-up.** Graph polling reads at most 25 messages per page and 40 pages (1000 messages) per run. The IMAP reader fetches an unplaced message again every minute; each time it is logged as ignored and counts toward the sender's hourly cap. The daily cron job deletes queue rows and mail alerts after 90 days and pending intake-failure counters after 30 days.

**Emails the system sends on arrival.** A new ticket from email queues an acknowledgement (the "Ticket created" template) and a staff notification to the new-ticket notification address, when those are set up.

**API and MCP tickets.** Tickets created through the API or the remote assistant (MCP) are always non-billable; **Default to Billable** is ignored for them.

**Threading and quoted text.** A reply lands on its ticket by the Message-ID in `In-Reply-To` or `References` first, then by the ticket tag in the subject, then by a close subject match (95 percent alike, same client, open ticket, last 7 days, subject longer than 10 characters). On a reply, quoted history is removed and only the new text is kept; if removing it would leave nothing, the original is kept. A reply moves the ticket's status to Open. A reply from someone who is not the ticket's contact or another contact of that client is held under Requests, never added to the ticket, because ticket numbers can be guessed.

**Bad messages.** A message that makes processing fail is counted by its Message-ID. After the **Failures before quarantine** limit it is set aside: moved to `ITFlow-Quarantine` (or flagged and marked read in place if the move fails), listed under Mailboxes → Quarantined mail and reported by one alert. **Reset** gives the message a fresh set of attempts, but a message already moved to `ITFlow-Quarantine` must be moved back to the Inbox by hand before it is read again. **Dismiss** removes the entry. A message that cannot be placed (no matching contact or domain on a mailbox that does not queue unknown senders) is counted the same way and ends up flagged and read.

**Outgoing details.**

- Every queued message gets its own Message-ID, stored with the ticket id, so a customer's reply threads back even if the subject changes. Automatic mail carries `Auto-Submitted: auto-generated`, `X-Auto-Response-Suppress: All` and `X-RivetMSP-Auto: 1`.
- A ticket whose **Email notifications** switch is off gets no queued mail. Switching it off also cancels mail already waiting for that ticket. A ticket created from an inbound email always keeps the switch on. The agent can still send one reply with **Email this reply anyway**.
- The queue sends at most 120 messages a minute by default. The rest wait for the next run.
- After failed attempt 1, 2, 3 or 4 the next try waits 5, 15, 60 or 240 minutes. After the fifth failure the row is "exhausted", is not retried and raises one **Outbound email gave up** alert. The send (paper-plane) button on a failed row in Mail Queue (flash: "Email Force Sent") resets it to queued with 0 attempts. It also appears on cancelled and permanently failed rows. Each retry runs the address and MX checks again and uses send budget, and the first failed attempt raises an in-app notification, "Failed to send email". A bad sender address, a bad recipient address or a recipient domain without an MX record fails at once and is never retried.
- A row stuck in "sending" for over 10 minutes (a killed run) goes back to the queue.
- The sending job exits at once when **Enable Cron Job** is off or no SMTP provider is chosen. The mailbox reader does not check **Enable Cron Job**; it checks **Email-to-ticket parsing** ([reference chapter 03](../reference/03-tickets-and-service-desk.md#email-to-ticket-parsing), [reference chapter 02](../reference/02-mail-and-notifications.md#enable-cron-job)).
- The installer schedules both jobs every minute. Each job also guards against running twice at once.

**What goes wrong**

| Symptom | Likely cause | Where to look |
|---|---|---|
| A customer's email made no ticket | Suppressed as machine-generated, already imported (duplicate), over the hourly cap, or no contact or domain matched and the mailbox does not queue unknown senders (an address containing daemon, postmaster, bounce or mta is handled as a bounce) | Maintenance → Email Log, search the sender |
| Every reply makes a new ticket | The reply lost both the Message-ID chain and the ticket number (some gateways rewrite them) | Check the outgoing mail's Message-ID header and the reply's In-Reply-To |
| Everything is held as Unverified sender | Hold mode on a mailbox whose provider adds no usable `Authentication-Results` header or whose server name is not trusted | Switch the mailbox to Warn only, or list the server name |
| Outbound mail stuck | SMTP login, relay or recipient problem; five attempts used | Maintenance → Mail Queue, then the send button on the failed row |
| "Mail poller silent" alert | The reader job is not scheduled, is failing before it polls, or the mailbox is active but not being polled. No alert is raised when Email-to-ticket parsing is off | Cron entries and Settings → Ticketing |

**Who can change it.** All mail administration pages are for administrator roles ([reference chapter 02](../reference/02-mail-and-notifications.md#mailboxes-incoming-mail)).

**Not verified.** No mail server exists in the documentation environment. The behaviour above is taken from the code and has not been run against a live mailbox or SMTP server.

## Related guides

- [Mail: turning e-mail into tickets, and sending it out](../30-mail-intake-and-sending.md)
- [Reference: mail, notifications and templates](../reference/02-mail-and-notifications.md)
- [Ticket lifecycle, SLA and billing](11-ticket-lifecycle-sla-and-billing.md)
- [Service Desk: Tickets](../05-service-desk-tickets.md)
- [Portal and guest access](04-portal-and-guest-access.md)
