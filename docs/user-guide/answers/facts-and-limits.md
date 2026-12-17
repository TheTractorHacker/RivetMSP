# Facts and limits

One page of exact numbers, defaults and rules for RivetMSP release 26.10.53 (database 2.6.151, a beta; with the UI audit fixes). Use it to check an answer before you give it. Every row comes from a concept or operator page of this guide, and each of those pages cites the code it was read from, so a maintainer can re-check any row.

How to read the tables:

- **Value** is what the code does out of the box, with the allowed range and the unit. "Fixed" means no screen, file or command changes it.
- **Where it can change** names the setting exactly as it is on screen, or says "Fixed". Settings are described in the [settings reference](../reference/README.md).
- **At the limit** is written into the Value cell where it matters (what the person sees or what stops).
- A value marked "not verified" was read from code but not tried on a live system (for example anything that needs Stripe, QuickBooks, Xero, Pax8, Microsoft or a real mail server).

Contents: [Sign-in and sessions](#sign-in-and-sessions), [Permissions](#permissions), [API and rate limits](#api-and-rate-limits), [Remote MCP](#remote-mcp), [Webhooks and event rules](#webhooks-and-event-rules), [Mail](#mail), [Tickets and SLA](#tickets-and-sla), [Files and uploads](#files-and-uploads), [Backups and keys](#backups-and-keys), [Audit log](#audit-log), [Agent and updates](#agent-and-updates), [Security, configuration and My to-do](#security-configuration-and-my-to-do), [Money](#money-invoices-payments-autopay-late-fees-payroll-accounting-sync), [CRM](#crm), [Portal and guest links](#portal-and-guest-links), [Retention and deletion](#retention-and-deletion), [Servers, versions and requirements](#servers-versions-and-requirements), [What is NOT in this edition](#what-is-not-in-this-edition).

## Sign-in and sessions

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Password storage | Argon2id. Staff hashes are upgraded at the next sign-in | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Shortest staff password | 12 characters; allowed 8 to 128. A password also cannot exceed 1024 characters or equal the user's name, username or email | **Minimum length** in the sign-in policy ([reference](../reference/04-users-roles-and-security.md#minimum-length)) | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Breached-password check | Off by default. When on, a password found in the Have I Been Pwned range data is refused; if that service cannot be reached the check lets the password through | Sign-in policy, Security settings | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Address lockout | 15 failed password or code attempts in 10 minutes from one address (IPv6: one /64) gives every request from it a 429 "blocked" page | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Address limiter | 30 attempts that did not end in a sign-in per 5 minutes per address; shows "Too many sign-in attempts. Please wait a few minutes and try again." with a 429 | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Per account and address | 10 attempts in 5 minutes against one account from one address; shows the same 429 "Too many sign-in attempts" message as the address limiter. Only the account-wide and network layers look like a wrong password | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Per account, from anywhere | 40 attempts in 10 minutes (one network adds at most 5). Shows the wrong-password message, not a 429 | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Network layer | Over 100 failed or refused attempts in 5 minutes from one IPv6 /48 pauses sign-in from devices the account has not used before. IPv4 is not counted in this layer | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Malformed posts | 60 per 5 minutes per address (email or password sent as an array) | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Slow failure | A failed password check takes at least about 1 second, so timing does not reveal which accounts exist | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Trusted device marker | Kept 30 days in Redis; exempts the account-wide and network layers. A password change, second-factor reset or disabling the account clears it | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Needs Redis | Throttle counters and trusted-device markers count nothing without Redis. The address lockout still works (it also reads the activity log) | Administration, Maintenance, Redis | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md), [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |
| Authenticator code | 6 digits, accepted one 30-second step either side; a used code cannot be reused | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Code attempts | 5 per account in 5 minutes, then "Too many two-factor attempts. Please wait a few minutes and sign in again." The counter is shared with the mobile app sign-in | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Pending sign-in | Expires 120 seconds after the password step, or after 5 wrong codes | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Recovery codes | 10 single-use codes of 10 characters, shown once, stored as hashes | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Who must use two-factor | Nobody (default), administrators or all agents. Grace period 7 days by default, allowed 0 to 90. The per-user **Force MFA on next login** flag has no grace. A passkey does not count as enrolled | **Who must use two-factor** and grace days in the sign-in policy | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Remember-me | Staff only, 3 days by default. Never skips the code for an administrator or a user with vault access unless **Allow remember-me to skip two-factor** is on. The portal never sets it | **2FA Remember Me Expire** (days), **Allow remember-me to skip two-factor** | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Staff idle timeout | 480 minutes (8 hours); allowed 5 to 129600. Background polling does not reset it | **Idle timeout** ([reference](../reference/04-users-roles-and-security.md#idle-timeout)) | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Keepalive ping | Staff pages call `/keepalive.php` every 8 minutes, on return to a visible tab and when the browser comes back online. It only refreshes the session file. It never starts a session for a caller with no valid session cookie, and it does not reset the idle timeout | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Staff maximum session length | 10080 minutes (7 days); allowed 60 to 129600 | **Maximum session length** ([reference](../reference/04-users-roles-and-security.md#maximum-session-length)) | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Session list clean-up | Rows quiet for 30 days are purged; revoked rows after 100 days | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Password change | Ends the account's other sessions and deletes its remember-me cookies (and, for passkeys, all of its passkeys) | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Dual role choice | One email that is both staff and portal contact must pick a role within 2 minutes | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Passkeys | Staff only. No throttle, not blocked by the address lockout, not covered by **Require a login key** | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Login key | With **Require a login key** on, a staff password is not checked unless the address carries the key. Portal contacts are not affected | **Require a login key** ([reference](../reference/04-users-roles-and-security.md#login-key)) | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Portal sessions | 8 hours idle, 24 hours absolute. Not listed under Active sessions | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Portal password reset link | Works 1 hour. At most 10 reset requests per address per hour (needs Redis) and 3 reset emails per account per hour | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Portal second step | None. Portal contacts have no two-factor and no passkeys | Fixed | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md), [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| HTTPS-only | Sign-in is refused (with a plain text notice) unless the request arrived over HTTPS, either directly or with `X-Forwarded-Proto: https` from a proxy. Default on | `$config_https_only` in `config.php` | [Config file and environment variables](../operators/08-config-and-env-reference.md) |

## Permissions

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Module levels | 0 None, 1 Read, 2 Modify, 3 Full. Each includes the one below | Role editor, **Roles** | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| Admin Access | A role with **Admin Access** has Full on every module and opens the Administration area. There is no separate admin account | Role editor | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md), [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| Built-in roles | Administrator, Technician and Accountant. Administrator cannot be edited. "Billing clerk" and "Read-only viewer" are demo roles you create yourself | **Roles** | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| Client list | No ticks: all clients. One or more ticks: only those. A client created later is not added to an existing list | User, **Access** tab | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| Who the client list does not bind | Administrators in the web app. It does bind administrators over the API and over remote MCP | Fixed | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md), [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md), [Remote MCP](../concepts/08-remote-mcp.md) |
| Archive a client | **Client** Modify | Role editor | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md), [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Delete a client | **Client**, **Sales** and **Financial** all Full. With financial records it also needs an administrator and a second confirmation | Role editor | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Delete a payment | **Sales** Full and **Financial** Full | Role editor | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Add or charge a payment | **Sales** Modify and **Financial** Modify | Role editor | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Delete a quote or invoice | **Sales** Full | Role editor | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Payroll | Administrators only, whatever the other levels are. Needs **Show Payroll** on | **Show Payroll** | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Portal contact pages | **Primary** sees everything; **Billing** sees invoices, quotes, recurring invoices and saved payment methods; **Technical** sees assets, contacts, contracts, documents, domains, certificates and all tickets; no tick: own tickets, request menu and knowledge base | The contact's three ticks | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Denial text | Pages: "You are not permitted to do that!" naming the internal module key. Wrong client: "Access Denied - You do not have permission to access that client!" | Fixed | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |
| When a role change applies | On the person's next click (role and clients are re-read on every request) | Fixed | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |

## API and rate limits

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Default per-key limit | 120 requests per minute per key or token; 0 turns it off; maximum 100000 | **Requests per minute, per key** under Administration, **API Keys** ([reference](../reference/04-users-roles-and-security.md#api-rate-limit)) | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Per-address limit | 3 times the per-key value, per network address, per minute | Follows the setting above | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Window | Fixed 60 seconds, not sliding. At the limit: HTTP 429, `Retry-After` header in seconds, JSON body `{"error":"Rate limit exceeded","retry_after":N}` | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Audit entry | One `api.rate_limited` event per key (or address) per minute | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| The older "300 per 60 seconds" figure | **Stale.** It is still printed in `docs/API.md`, in the public page at `/api/v1/docs` and in a code comment. The code uses the setting above (default 120). The administrator's API Docs page prints the real number | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| `docs/ARCHITECTURE.md` on UniFi sync | **Stale.** It says the UniFi sync is not in `cron.php` and needs its own cron line. `cron.php` now syncs each enabled controller at most every 15 minutes | Fixed | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Token | 64 characters, stored as a SHA-256 hash. Removed after 90 days without use; the next call answers 401 "Session expired. Please log in again." | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Legacy API key | At least 32 characters and at least 12 different characters. Acts as the lowest-id active staff user. Can be limited to one client and made read-only. Refused on `/me` and `/credentials` | **New API Key**: Permission, Client Access, Expiration Date | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Wrong API key values | 20 wrong values in 5 minutes from one address (IPv6: one /48) gives 429 with `Retry-After: 300` | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| API sign-in rate | `POST /auth` and `GET /auth`: 30 calls per minute per address; passkey challenge: 10 per minute | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| API sign-in guesses | One account from one address: 5 wrong passwords in 5 minutes gives 429 "Try again in 5 minutes". One account from anywhere: 40 in 10 minutes gives a plain 401 | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Public endpoints | `/docs`, `/openapi`, `/branding`: 60 per minute per address; `/crash-reports`: 20 per 5 minutes; `/csat`: 60 per 5 minutes | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Own-password changes through `/me` | 10 tries per 10 minutes per person (`Retry-After: 600`) | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Without Redis | Per-key and per-address limits switch off (calls work). `POST /auth` and the passkey challenge are refused with 429 `Retry-After: 60`, so nobody can get a token. Existing tokens keep working | Redis settings | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Live notification stream | Closes itself after 60 seconds; clients reconnect. Not counted against the key limit | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |
| Two-factor over the API | A right password on a two-factor account without `totp_code` answers 200 `{"requires_2fa": true}` and issues no token | Fixed | [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md) |

## Remote MCP

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Default state | Off. The `/mcp` address answers a bare 404 until **Turn on Remote MCP** and built-in sign-in are on. `RIVETMSP_MCP_ENABLED=0` is a hard off switch | **Turn on Remote MCP** (Administration, Settings, Remote MCP); environment variable | [Remote MCP](../concepts/08-remote-mcp.md), [Config file and environment variables](../operators/08-config-and-env-reference.md) |
| Sign-in pages in this code tree | The `/oauth/` pages that issue tokens are **not present** in this code tree, so an AI app cannot finish signing in. Not verified end to end | Not a setting | [Remote MCP](../concepts/08-remote-mcp.md) |
| Access token | 15 minutes | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Refresh token | 30 days, renewed at each use | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Approval of an app | 180 days, then approve again | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Sign-in code | 60 seconds; authorization code with PKCE (S256 only) | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Rate limits | 60 tool calls per minute per person (answer `RATE_LIMITED`); 600 requests per minute per address on `/mcp` (HTTP 429). Both held in Redis and fail open | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Rows returned | Read tools return at most 25 rows. Ticket text is cut at 6,000 characters and each reply at 3,000; asset notes at 4,000; a knowledge base article at 20,000; a search excerpt is 240 | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Write actions | Off by default. Proposals wait under **Service Desk**, **AI actions**. At most 25 waiting per person. A proposal expires after **Proposals expire after (hours)**: default 24, allowed 1 to 168 | **Let MCP apps propose changes**, **Proposals expire after (hours)** | [Remote MCP](../concepts/08-remote-mcp.md) |
| Self-approval | Off. The person who proposed cannot approve it unless **Allow the person who queued a proposal to approve it themselves** is on | That setting | [Remote MCP](../concepts/08-remote-mcp.md) |
| Registered apps | 500 at once, 5 return addresses each. Self-registration: 10 successful per address per hour, 30 requests per hour | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Request size | 1 MiB, one request per call, no batches | Fixed | [Remote MCP](../concepts/08-remote-mcp.md) |
| Client scope | No administrator exception. A client flagged as opted out of AI is hidden from every caller (no screen sets that flag in this release) | Fixed | [Remote MCP](../concepts/08-remote-mcp.md), [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md) |
| Per-client AI opt-out | Column `clients.client_ai_opt_out` (0 = AI allowed, the default; 1 = opted out). **No screen sets it**: an operator changes it with SQL, for example `UPDATE clients SET client_ai_opt_out = 1 WHERE client_id = 42;` (42 is an example). Setting it to 1 hides that client from every remote MCP read tool and blocks proposing changes for it, for every caller. It also makes the ticket summary, reply draft and reword controls, and the AI steps of ticket automation rules, refuse with "AI is disabled" for that client. It is not read for the document template generator, which sends no client data. Takes effect at the next request; set it back to 0 to undo. Back up the database first | Database only; **AI Features** (Administration, Settings) is the separate company-wide switch | [Remote MCP](../concepts/08-remote-mcp.md), [AI and remote MCP](../30c-ai-and-remote-mcp.md) |

## Webhooks and event rules

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Webhook attempts | 5 in total (the first try and four retries), waiting 1, 5, 30 and 120 minutes. Then **Failed for good** on the Job queue until someone presses **Retry** | Fixed | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Rule action attempts | 3, with the same waits | Fixed | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Timeout | 10 seconds (5 to connect), no redirects followed, TLS always verified | Fixed | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Address rules | https only unless **Allow plain http://** is ticked for that destination. The host must resolve only to public addresses. Loopback, link-local and cloud metadata addresses are never allowed | **Allow plain http://**, **Internal network access** | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Signing | `X-Rivet-Signature-V2` is `t=<unix timestamp>,v1=<hex HMAC-SHA256 of "<timestamp>.<body>">` using the signing secret; reject old timestamps (`X-Rivet-Timestamp` carries the same value). Older headers `X-RivetMSP-Signature` and `X-ITFlow-Signature` carry `sha256=<HMAC-SHA256 of the body alone>` | Signing secret per webhook | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Events never sent | Prefixes `payroll.`, `account.`, `account_transfer.`, `stripe.`, `accounting.` and `payment_provider.` are logged in the audit log but never reach webhooks or event rules, even for `*` | Fixed | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Rule matching | Exact event name only (no `ticket.*`), every condition is an exact text match and all must match. Needs the `core.automation.enabled` module flag | Event rules | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Rule fires rules? | Never. The "rule fired" record is written straight to the audit table | Fixed | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| Needs cron | Retries wait for cron: the main job makes a pass every 5 minutes; `integration_worker.php` (own cron line, not installed by the installer) can run every minute | Cron lines | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Needs Redis | No | n/a | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md) |
| `RIVETMSP_WEBHOOK_ALLOW_PRIVATE=1` | Lifts the address-range test for all webhooks and rule webhooks. For test rigs only | Environment variable | [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md), [Config file and environment variables](../operators/08-config-and-env-reference.md) |

## Mail

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Messages per sender per hour | 20 (1 to 100000). Past 50 held Requests in an hour, further mail from that sender is only logged | Mailboxes, mail intake settings | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Failures before quarantine | 3 (1 to 50) | Same card | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Max attachment size | 25 MB per file (1 to 1024); 50 MB per message (1 to 4096); inline image cap 1024 KB (0 to 102400, 0 = no cap). A file over a limit is not imported and the stored message lists it | Same card | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Virus scan | Off. Needs `clamdscan` and a running `clamd`. If the scanner is missing or fails the file is let through | Same card | [Mail in and out](../concepts/10-mail-in-and-out.md), [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Outbound rate | 120 messages per minute (1 to 100000); the rest wait for the next run | Same card | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Poller alerts | Failed polls before alert 3 (1 to 1000); poller silent after 15 minutes (5 to 10080); repeat an alert at most every 6 hours (1 to 720) | Same card | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Sender verification default | **Warn only**. Modes: Off, Warn only, Hold unverified mail for review. A mailbox can override. Microsoft 365 and Google mailboxes are trusted automatically; Standard IMAP needs **Trusted authserv-id(s)** | **Sender verification (default)** | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Outbound retry | After failed attempt 1, 2, 3, 4 the next try waits 5, 15, 60, 240 minutes. After the 5th failure the row is "exhausted" and raises **Outbound email gave up**. A row stuck in "sending" over 10 minutes goes back to the queue | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Bad addresses | A bad sender or recipient address, or a recipient domain with no MX record, fails at once and is never retried | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Ticket tag in a subject | Matched only as `[<prefix><number>]`, default prefix `TCK-` | Ticket prefix setting | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Similar-subject match | 95 percent alike, same client, open ticket, last 7 days, subject longer than 10 characters | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Reading limits | Microsoft Graph: 25 messages per page, 40 pages (1000 messages) per run | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Mail folders | Processed mail is moved to a mailbox folder named `ITFlow`, failing mail to `ITFlow-Quarantine`. These are product names inherited from the upstream project | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Held copies | Carry no attachments; body cut at 20000 characters | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Reply to a closed ticket | Does not reopen it. The sender always gets the "ticket is closed" email | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Which job reads mail | `ticket_email_parser.php`, every minute. It checks **Email-to-ticket parsing**, not **Enable Cron Job** | **Email-to-ticket parsing** | [Mail in and out](../concepts/10-mail-in-and-out.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Which job sends mail | `mail_queue.php`, every minute. It exits when **Enable Cron Job** is off or no SMTP provider is set | **Enable Cron Job** | [Mail in and out](../concepts/10-mail-in-and-out.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Mail clean-up | Queue rows and mail alerts deleted after 90 days; pending intake counters after 30 days | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md), [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| API and MCP tickets | Always non-billable; **Default to Billable** is ignored for them | Fixed | [Mail in and out](../concepts/10-mail-in-and-out.md), [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |

## Tickets and SLA

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Charge line from logged time | Time rounded **up** to the next half hour (minimum 0.5) times the labor type rate. 50 minutes becomes 1.0 | Labor types | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Invoice from a ticket | One line from the total logged time rounded to the **nearest 15 minutes** (7 minutes 30 seconds or less rounds down) times the client's hourly rate. It does not use the Charges card | **Hourly rate** on the client | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Ready to bill | Closed, billable, not archived and no invoice. The dashboard figure is logged time times the hourly rate, an estimate | Fixed | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Contract included hours | Tracked and shown, never billed against: Remote and Onsite included hours per month, counted as a flat 0.5 h or 1 h per ticket | Contract Remote and Onsite included-hours fields | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md), [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md) |
| SLA targets | Per policy, response and resolution minutes for Low, Medium and High. Critical and any other priority use the High targets. A target of 0 counts as blank | SLA policies | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| SLA is off for a ticket | When **Count toward SLA** is off or the category is **SLA exempt**. Beats every other rule | Ticket switch, category | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Calendar time zone | The calendar's **Timezone** is saved but the calculation uses the application time zone | **Timezone** (General settings) | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| SLA pause | Status with **Pauses the SLA clock** (or listed on the policy). Cron repairs at most 2000 mismatched tickets per run | Status settings | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| First response | Stamped by the first Public reply (or by resolve, merge or bulk reply if none) | Fixed | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Time worked field | HH:MM:SS, 0 to 838 hours (error text: "Time worked must be HH:MM:SS (0 to 838 hours)"). Read from the code; no other page states it | Fixed | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Close checks | An unsigned outtake form or an unfinalized required worksheet blocks resolve and close on every path. Open tasks also block the Resolve, Close and bulk resolve buttons | Worksheet **Is Required** | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| Automation run log | Shows the 200 newest runs; no search; no clean-up of old rows. A rule whose conditions do not match leaves no row | Fixed | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| Rules that fire "Ticket created" | Agent add-ticket form, email or converted Request, API, monitoring alert, MCP. **Not** the client portal, recurring tickets, bulk-created, project-generated, backup (Comet), event-rule or endpoint-panel tickets | Fixed | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| Workflow task title | Up to 255 characters. A run with no tasks stays In Progress; a cancelled run is frozen | Workflow templates | [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md) |
| Resolved to closed | The main cron job closes resolved tickets after the configured number of hours | Ticketing settings | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |

## Files and uploads

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Per-file limit in the application | 500 MB, and the extension must be on the allow-list for that upload. A rejected upload is reported as invalid or unsupported type. Read from the upload check in the code; no other page states it | Fixed | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Server limits that may be lower | PHP `upload_max_filesize` and `post_max_size` are 100M after `harden.sh`; `max_execution_time` 120; the shipped nginx site file allows 500M. Raise PHP and nginx together | `deploy/templates`, site file | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Stored file names | A random 128-bit name plus the extension, so a file cannot be guessed from its content | Fixed | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Upload folder serving | Everything under `uploads/` is served as a download with `X-Content-Type-Options: nosniff` and a sandbox policy; scripts there never run | Web server rules | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Backup `.zip` upload (**Credential restore** and setup restore) | `.zip` file, at most 500 MB | Fixed | [System settings and maintenance](../36-system-settings-maintenance.md) |
| Mail attachments | See the Mail table. Files outside the extension allow-list are dropped and only a "Blocked attachment" activity-log line is written | Mail intake settings | [Mail in and out](../concepts/10-mail-in-and-out.md) |
| Quote file uploads (guest) | At most 5 files per request, 20 per quote, 10 requests per 10 minutes per address | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Shared item link life | 1 hour (default), 1 day, 1 week or 1 month, chosen when sharing. **Delete after view** limits it to one view | Chosen per share | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Agent program upload | 64 MiB per file unless `EA_BINARY_MAX_BYTES` says otherwise | `config.php` | [Config file and environment variables](../operators/08-config-and-env-reference.md), [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Script size for agent jobs | 100 KiB | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Agent check-in body | 1 MiB; inventory 64 KiB; at most 100 checks and 100 buffered samples | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Knowledge base import | `.docx` and PDF only | Fixed | [Knowledge base](../13-knowledge-base.md) |

## Backups and keys

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| In-app backup passphrase | 16 or more characters. The in-app backup refuses to run without it | **Backup encryption passphrase** | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| In-app backups kept | Newest 7 by default (1 to 90), manual and automatic together, pruned after each successful backup | **Keep last N backups** | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| `backup.sh` archive | AES-256-CBC with PBKDF2, 600000 rounds, mode 600, owner root, plus a `.sha256` and a separate `.settings-key` file | Fixed | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| Local retention | 14 days by default (`--retention-days`) | `--retention-days` | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| Off-site retention | Template value 30 days (`OFFSITE_RETENTION_DAYS`). Methods: rclone, s3, sftp, local | `/etc/itflow/offsite.conf` | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| Backup timer | The installer's backup timer starts from 02:30; the encrypted-archive drill timer runs at 03:30; the cron restore drill line runs at 03:45 | Timer and cron files | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md), [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |
| Stale backup alert | Newest good backup older than 26 hours (**Backup stale after (hours)**); the same alert repeats after 24 hours (**Repeat the same alert after (hours)**) | Those settings | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| Restore drill check | Row counts must be within the drill tolerance of the snapshot (default 5 percent, allowed 1 to 50); the scratch database `drill_<date>` is always dropped | Drill tolerance field in the Backup recovery panel | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md) |
| What is not in a backup | `config.php`, the settings key, the key file, the passphrase, the audit anchor file, Redis, web server and PHP settings | Keep offline copies | [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md), [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| Key file | `/etc/rivetmsp/keys.json`, owner `root`, group `www-data`, mode 0640; directory 0755 (or `root:www-data` 0750). Each key is 64 hex characters or `base64:` plus 32 bytes | `$config_keyfile`, `RIVETMSP_KEYFILE` | [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md), [Config file and environment variables](../operators/08-config-and-env-reference.md) |
| Stored secret format | `v3:<key id>:` plus base64, AES-256-GCM. Older `ENC2:` and `ENC:` stay readable | `$config_crypto_v3_settings` | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| Key age warning | The panel and `keys_cli.php status` warn when the active key is 12 months old | Fixed | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md), [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| Rewrap | A click on the **Encryption keys** card works for about 20 seconds; click again until nothing is left | Fixed | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| Vault step-up | Password asked again after 15 minutes (0 to 1440, 0 never asks); 5 wrong step-up passwords lock for 5 minutes | **Ask for the password again after** ([reference](../reference/04-users-roles-and-security.md#vault-step-up-and-reveal-limit)) | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| Reveal limit | 30 shows or copies per user per 10 minutes (1 to 1000); at the limit the button is blocked and administrators are notified. One export of more than 30 credentials can use the whole limit | **Reveal limit** | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md) |
| Vault master key | 16 random characters at setup; each user's copy is wrapped by their password (PBKDF2-SHA256, 100,000 rounds). Vault v3 is off by default and an update never switches it on | `vault_v3_cli.php` | [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md), [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) |
| Redis default | `127.0.0.1` port **6380** (not 6379), database 0 | Environment, `redis.env`, Maintenance, Redis | [Config file and environment variables](../operators/08-config-and-env-reference.md), [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |

## Audit log

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Audit trail retention | 365 days by default; 0 keeps forever; any positive value is held to at least 90 days, and a compliance preset can raise the floor | **Audit trail retention** (Compliance) | [The audit log and its chain](../concepts/06-audit-log-and-chain.md), [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Log retention | 90 days on a new install, 2555 on installs that crossed an old database update (not every upgrade); 0 keeps everything | **Log retention** | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Retention clean-up timing | The log and audit deletes run on every pass of the main cron job (about every 5 minutes) with no time-of-day check. The Compliance page and the Security card both say "hourly" after the UI audit fixes (one said "nightly" before) | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md#automatic-clean-up) |
| Chain modes | With a settings key: keyed HMAC-SHA256. Without: plain SHA-256 (catches casual edits only) | `$config_settings_enc_key` | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| Anchor file | `config/audit_chain_head.json` (mode 0600) plus `.era`. Missing: new entries are not sealed (`seal_blocked`) | `$config_audit_anchor_file` | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| Daily check | First cron run of each UTC day. Alerts: "Audit trail anchor file missing" or "Audit trail tampering suspected" | Fixed | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| "Sealed late" window | An entry unsealed, future-dated or out of order by more than 30 minutes raises an alert | Fixed | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| File or syslog copy | Off by default. Path absolute, outside the app folder, ending `.log`, `.jsonl`, `.ndjson`, `.json` or `.txt`. Syslog tag `rivetmsp-audit` | Compliance settings | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |
| Re-anchor | Needs your own password; accepts the chain as it is now; refuses when the settings key changed | Audit trail page | [The audit log and its chain](../concepts/06-audit-log-and-chain.md) |

## Agent and updates

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Module state | Off until an administrator enables it; while off the agent address answers "503 module_disabled" | **Endpoint agent** switch | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Enrollment token | Form `rvte1.<12 hex>.<40 hex>`. Life 1 hour up to **Longest enrollment token life (h)** (default 72); uses 1 to 5000; shown once | Token form, that setting | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Device token | 64 characters, hash stored, valid 365 days from enrollment (not extended by check-ins; not tested on a live fleet) | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Check-in interval | 300 s default, allowed 60 to 3600. **Offline after** 900 s, **Stale after** 604800 s (7 days) | Endpoint agent page, policies | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Per-device limits (Redis) | 40 check-ins per minute, 120 job calls per minute, 60 update calls per minute, 10 update downloads per hour per device, version and CPU. **Not applied when Redis is off** | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md), [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Enrollment limits (database) | 10 or more failures, or 60 or more attempts, from one address in 10 minutes. Installer: 10 failures and 30 attempts per address and 30 downloads per token in 10 minutes. Refusals carry `Retry-After: 600`. These always apply | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Jobs at a time | At most 5 per request, each signed. Job expires after **Job expires if not started (s)** (3600); harmless jobs are offered again after **Acknowledgement wait (s)** (120) up to **Attempts (harmless jobs)** (3); a reboot is never offered twice | Those settings | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Pending reinstalls | At most 5 per device; older ones are dropped and audited | Fixed | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Approval request | Lapses after 48 hours by default; content is frozen and hashed | Execution control settings | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Approval chain for System scripts | Off by default. When on: technician run needs a second approver and an administrator (three people); administrator run needs one other final approver | **Enforce the approval chain for System scripts** | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Rollout bucket | Each device has a fixed bucket 0 to 99 per version; offered when its bucket is below **Rollout %**. Default 10 for `endpoint_agent_publish.php`. A small pilot ring at 10 percent often gets none | **Rollout %** | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Server never downgrades | Pausing (0 percent or untick **Active**) keeps devices already updated. To go back, publish a newer fixed version | Fixed | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Failed versions remembered | Up to 20 per device | Fixed | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Build host rules | Version higher than every hosted and GitHub version; one open build per version; at most 3 open builds; at most 20 build hosts; source refs `main`, `vX.Y.Z` or `agent-vX.Y.Z` | Fixed | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Build host call limits (Redis) | 300 per minute per address, 120 per minute per host (600 for uploads), 20 failed tokens per minute per address | Fixed | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Asset Trash | 30 days, built in, up to 100 assets per pass per step. A tab of the single Assets entry; its client column is labelled Client | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Update check | Daily, first cron run at or after 03:00 in the application time zone; one in-app notice if behind | Fixed | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Update page presses | Without the update helper, at most 3 **Update App** presses per minute (needs Redis) | Install the helper | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |
| Release channels | **Production** (branch `master`) or **Beta** (branch `beta`). A server never moves backwards | **Release channel** | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |

## Security, configuration and My to-do

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Switches | Five, all off by default: Security, Provider connections and findings, Wazuh, ClamAV, Configuration management. A child has no effect while its parent is off; turning a parent off turns its children off | Administration, Endpoint agent, **Security module** | [Security controls overview](../concepts/21-security-controls-overview.md) |
| Security tables | Created by the 2.6.151 **Update Database** step (RivetCore migrations 0066 to 0072). Until then the Security pages show no tables | Run Update Database | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |
| Stale signatures | A ClamAV signature older than **3 days** (259200 s) is marked Stale and counted on the Overview. Rules older than 7 days are stale rule sets | Fixed (the page does not expose it) | [Security controls overview](../concepts/21-security-controls-overview.md) |
| Provider health snapshot | Flagged out of date after 6 hours. Health check about every 300 s, Wazuh sync about every 900 s, each at the pace of the main cron job (about 5 minutes) | Fixed | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job) |
| Drift check | Every **6 hours** (21600 s) at most, only while Configuration management is on, for computers with a verified earlier deployment. A drift you accepted or ignored stays decided while the same hash is reported | Fixed | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job) |
| Deployment size | Up to 1000 computers in one deployment | Fixed | [Security controls overview](../concepts/21-security-controls-overview.md) |
| What can be deployed | ClamAV settings only | Fixed | [Security controls overview](../concepts/21-security-controls-overview.md) |
| Abilities | View: RMM Read. Manage (findings, scans, quarantine, Wazuh sync): RMM level 2 or an administrator. Edit configuration: Scripts level 2. Deploy: Scripts level 3. Approve: administrator, or Scripts level 3 only while "level 3 users may approve" is on; never the author. Wazuh groups: administrators only | Role editor; the "level 3 users may approve" setting | [Security controls overview](../concepts/21-security-controls-overview.md) |
| Wazuh connection | One per client; manager and indexer addresses must be `https://`, TLS always verified, answers over 8 MiB refused, a private manager address needs its network in the connection's CIDR list (super administrator only). A list shows up to 500 agents | Security connections | [Security controls overview](../concepts/21-security-controls-overview.md) |
| ClamAV scans | A check or scan is a signed job the computer answers at its next check-in; needs the ClamAV and Jobs switches and an agent build with ClamAV support. The computers list shows the first 200 per client. Not run on a real computer (not verified) | ClamAV tab | [Security controls overview](../concepts/21-security-controls-overview.md) |
| My to-do: open items | Up to **2000** open items per person; a subtask counts. Set in RivetCore's `TodoRules` | Fixed | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md#my-to-do) |
| My to-do: text | Title 500 characters, notes 5000, list name 100. One level of subtasks only. Finishing a task finishes its open subtasks; deleting it deletes them | Fixed | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md#my-to-do) |
| My to-do: access | Off by default (**Show personal To-do list**, needs Update Database 2.6.150). Shown to administrators and roles with Tickets access. Nobody else sees an item | Administration, Modules | [Permissions: who can do what](../concepts/02-permissions-who-can-do-what.md#my-to-do) |
| Linux fleet | Read-only. Needs the endpoint agent module, the **Patch management** (`patching`) switch and the right to view patches | Administration, Endpoint agent | [Endpoints and RMM overview](../25-endpoints-rmm-overview.md#linux-fleet) |
| Agent binaries list | One row per version; only the two newest versions are shown, older ones sit under Older versions | Fixed | [Agent updates](../28b-agent-updates-how-they-work.md) |

## Money (invoices, payments, AutoPay, late fees, payroll, accounting sync)

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Invoice statuses | Draft, Sent, Viewed, Partial, Paid, Cancelled, Non-Billable. There is **no stored Overdue status**: an invoice counts as overdue when Sent, Viewed or Partial with a past due date | Fixed | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Quote statuses | Draft, Sent, Viewed, Accepted, Declined, Invoiced. Only an Accepted quote can be invoiced; only a Draft can be marked sent | Fixed | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Quote expiry | A client can answer until the end of the expiry date; an agent who answers for the client is not checked | Quote **Expiry** date | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Invoice from a quote | Creates a Draft invoice, due date today plus the client's net terms | Client **Invoice Net Terms** | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Payment amount | Above zero, at most 99,999,999,999.99 and no more than the balance (compared in whole cents) | Fixed | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Payment date | A real date, not before the year 2000, and not more than 7 days ahead by default | `config_payment_date_future_days` (not on a screen) | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Cancel, Non-Billable, delete | Refused while any payment exists | Fixed | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Delete a payment | Recalculates the invoice (Paid, Partial or Sent), writes "Payment deleted" to the history and audit trail, deletes the row. **No call to Stripe, so no refund**; nothing is reversed in QuickBooks or Xero | Fixed | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Overdue reminders | On days 1, 30, 60, 90 ... up to 570, then 590, 620, 650, 680, 710, 740 past the due date. Match is exact: a day the scheduler missed is not made up | **Client Overdue Reminders** (on by default; the late fee also needs it) | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Late fee | Off by default (**Enable Late Fee**, percent 0.00). When on: only from day 30, a line named **Late Fee** worth **Late Fee %** of the balance still owed. It **compounds**: day 60 uses a balance that already includes the day 30 fee. Needs cron and reminders on | **Enable Late Fee**, **Late Fee %** ([reference](../reference/11-billing-contracts-and-payments.md#late-fees)) | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Internal Overdue Alerts | Stored, but the reminder job does not read it | n/a | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Recurring invoices | Frequencies: month or year only. The job picks Active ones whose **Next Date** equals today (a past date never fires); the invoice is created as **Sent**; the next date is counted from the run day | Recurring invoice | [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md) |
| Contract end | Setting a contract to Expired or Cancelled, or deleting it, sets its Active recurring invoices Inactive. A passed renewal date changes nothing | Contract status | [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md) |
| AutoPay trigger | Only on the invoice's due date, status Sent or Viewed (not Partial). One claim per invoice per day. A decline is not retried | Recurring invoice AutoPay | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| AutoPay amount | The balance still owed in the currency's smallest unit. The provider **Threshold** is compared with the invoice total | Payment provider **Threshold** | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| Payment provider | Stripe is the only payment provider in the code | Administration, Billing, Payment Providers | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| Charge attempt blocks | `processing` 900 seconds (a guest-page intent 3,600); `pending` bank debit 10 days. An unfinished guest-page payment is cancelled at Stripe after an hour (up to 50 per run). An old attempt's key is reused for up to 23 hours | Fixed | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| Stripe webhook | Needs `payment_intent.succeeded`, `.processing`, `.requires_action`, `.payment_failed`, `.canceled`, `charge.refunded`, `charge.dispute.created`, `charge.dispute.funds_withdrawn`, `charge.dispute.funds_reinstated` and `charge.dispute.closed`. Bad signature or empty body: 400; no active Stripe provider: 503. Each event id is stored once | Stripe dashboard | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| Refunds and disputes | Recorded as a reversal row, history line, notice and audit entry. The payment and invoice are **not** changed. No screen or job issues a refund | Fixed | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| Accounting sync | Pushes invoices, quotes (as estimates) and agent-recorded payments to QuickBooks Online or Xero. One-way. Tax and invoice-level discount are not sent | **Auto-push**, **Sync enabled** | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Accounting queue | At most 50 due jobs per run. Retry after 5 minutes, 30 minutes, 2 hours, 6 hours; the 5th failure marks it **failed** until **Retry**. Delivered and failed rows are removed after 30 days | Fixed | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Not queued for accounting | Payments made by AutoPay, the Stripe webhook, the portal or the guest pay page | Use **Sync now** | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Pax8 | Pulled at most once per 24 hours. Read-only toward Pax8. Billing back needs **Automated Billing** and the client's switch | Pax8 settings | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Payroll scope | Gross pay only: no tax is calculated or withheld. Net pay is gross minus fixed deductions you enter | Fixed | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Payroll overtime | Threshold 40 hours per workweek, multiplier 1.5. A zero or negative value is replaced by the default | Payroll settings | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Payroll run states | A draft run is recomputed on **Recalculate**; a finalized run and its period are locked and cannot be undone from the screens | Fixed | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Archiving a duplicate payroll run or period | Administrator only, a reason of at least 5 characters; a finalized one also needs the administrator's password | Fixed | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |

## CRM

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| What a lead is | A client row with the lead flag on, plus source, status, owner and score | Fixed | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| Convert | Turns the flag off and sets status **Converted**. Copies and creates nothing: no quote, invoice, hourly rate, terms or tax ID. There is no Undo | Fixed | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| Reminder timing | Sent by the main cron job (about every 5 minutes), once per activity, as an in-app **CRM Follow-up** notification. No email is sent | **Enable Cron Job** | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| Permissions | Add, edit, move, convert, archive leads: **Client** Modify. Opportunities: **Sales** Modify to add, **Sales** Full to delete (permanent) | Role editor | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| Deleting a client | Leaves its CRM activities and opportunities behind as orphan rows | Fixed | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md), [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |

## Portal and guest links

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Link key | A record number plus a 32-character random key (about 192 bits), matched exactly including case. No sign-in, no CSRF token | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Device pickup and worksheet signing | A 64-character random token, works once | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Invoice and ticket links | Never expire | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Quote link | Viewing never expires; answering stops at the end of the expiry date | Quote expiry | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Task and change approval links | A client's task approval link (Approve Task) changes state on a plain GET once someone has the address, so a link prefetcher can trigger it. Change approval and rejection are POST buttons and a GET does not trigger them. The `url_key` alone authorizes both, with no sign-in and no CSRF token | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Rating (CSAT) links | One click on a star rates a closed ticket; first rating wins. A rating at or below the low-rating threshold (default 2 of 5) reopens the ticket | **Customer satisfaction (CSAT)** setting | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Quote viewed notice | At most once an hour per quote; every view still writes a history row | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Credential shares | Encrypted with a one-off key kept after `#` in the link, which browsers do not send to the server | Fixed | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Entra tenant pin | With **Entra tenant (ID or domain) for the client portal sign-in** blank, any work or school tenant can reach the sign-in. A contact is bound to one Microsoft identity at first sign-in | Identity provider settings | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Turning the portal off | **Enable Client Portal** (on by default) off refuses every portal sign-in and ends open portal sessions on their next request | **Enable Client Portal** | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |

## Retention and deletion

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Archive | Hides a record and keeps it. Most record types can be restored | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Trash | Only assets have one: 30 days, then the agent device is revoked and the asset is deleted for good | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Delete | Permanent at once for most records. No trash, no undo; restore means restoring a backup | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Archived asset | After 30 days still archived and not in the Trash, its live agent device is retired (daily). Unarchive cancels | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Ticket delete | Only a ticket that is not closed is deleted. A closed ticket is left as it is | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Invoice delete | Refused when Paid or with any payment | n/a | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md), [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Client with financial records | Archive only for an ordinary user. An administrator can delete after a second confirmation, which destroys the financial history; counts and totals are written to the audit trail first and the delete is refused if that fails | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Archiving a client | Switches off every active recurring invoice (single archive only). **Restore** does not switch them back on | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Archived staff user | Password replaced by a random one, personal encryption key cleared, API tokens, remember-me cookies and sessions ended, open tickets reassigned | n/a | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md), [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| Dismissed notifications | Deleted 90 days after dismissal | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Legacy webhook queue table (delivered or failed) | Deleted after 30 days by the main cron job. Current webhook and rule-action jobs are not cleaned up automatically: an administrator can purge completed ones older than 30 days from the Job queue page, and rows that Failed for good stay until removed by hand | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Domain change history | Newest 25 entries per domain | Fixed | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Everything above, except the Job queue purge, runs in the main cron job | If cron is off none of it happens | **Enable Cron Job** | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |

## Servers, versions and requirements

| Fact | Value | Where it can change | Source page |
|---|---|---|---|
| Release and database | Release 26.10.53, database 2.6.151 (a beta; RivetCore 1.0.0-rc.87). The UI audit fixes add a database step (numbered 2.6.150 on that branch; renumbered when merged) that renames the stored contract template type "Partialy Managed" to "Partially Managed". `LATEST_DATABASE_VERSION` decides whether `/health/ready.php` answers 503 | Updates | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md) |
| PHP | 8.5 or newer (`composer.json` says `>=8.5`). The README line "PHP 8.4" is out of date | Fixed | [Install on a server (bare metal)](../operators/02-install-baremetal.md) |
| `install.sh` and PHP | `deploy/install.sh` still installs `php8.4-*` packages and points nginx at the PHP 8.4 socket, so on a stock server it gives a stack the code refuses to run on | Fixed | [Install on a server (bare metal)](../operators/02-install-baremetal.md) |
| Docker image | `php:8.5-fpm`, MariaDB 11, Redis inside the app container (port 6380, saves nothing to disk). Not hardened, no HTTPS, no fail2ban or sign-in rate limit | `.env`, proxy | [Install with Docker Compose](../operators/01-install-docker.md), [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Operating system | `install.sh`: Ubuntu or Debian (apt-based) only. nginx is the supported web server; Apache needs `AllowOverride FileInfo Indexes Limit AuthConfig Options`, `Options FollowSymLinks`, `mod_headers`, `mod_rewrite`, `mod_alias` | Server | [Install on a server (bare metal)](../operators/02-install-baremetal.md), [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Redis | Optional. Without it the app works but sign-in throttles, API limits, cron locks, live updates and the endpoint read cache stop | Redis settings | [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |
| Cron | System cron every 5 minutes (`cron.php`), every minute (`mail_queue.php`, `ticket_email_parser.php`), 03:45 (`restore_drill.php`), every 5 minutes (`agent_build_check.php`); the last two are bare-metal installer only (the Docker loops run `cron.php`, `mail_queue.php` and `ticket_email_parser.php`). Inert until **Enable Cron Job** (off after setup) | `/etc/cron.d/itflow-<domain>` | [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Main cron lock | 30 minutes in Redis; with no Redis, two copies can overlap | Fixed | [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md) |
| Health | `/health/live.php` always 200 `{"status":"ok"}`. `/health/ready.php`: 200 ready, 503 not_ready (database down or behind), 404 disabled (database unreachable, which is the usual cause on an updated install, or readiness switched off). Redis never fails readiness | Database setting (no screen) | [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md) |
| nginx sign-in limit | `/login.php` and `/setup.php`: 5 requests per minute per address, burst 3 (bare metal only) | `deploy/templates` | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| fail2ban jail `itflow-auth` | Ban 3600 seconds after 5 failures in 600 seconds (bare metal only) | `deploy/templates` | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| MariaDB hardening | Listens on 127.0.0.1, `max_connections=150`, `local-infile=0` | `deploy/templates` | [Hardening and web routes](../operators/03-hardening-and-web-routes.md) |
| Database grants (installer) | SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES, LOCK TABLES, CREATE TEMPORARY TABLES on its own database only | Server | [Install on a server (bare metal)](../operators/02-install-baremetal.md) |
| Telemetry | None. Nothing about the installation is sent anywhere | n/a | [Config file and environment variables](../operators/08-config-and-env-reference.md) |
| Custom code | Eight `custom/` folders exist; only `custom/custom_action_handler.php` loads automatically, when the app calls `customAction()` after an event. No load order exists | Files you add | [Customisation](../operators/09-customisation.md) |

## What is NOT in this edition

| Not available | What is true instead | Source page |
|---|---|---|
| Tax calculation or withholding in payroll | Gross pay minus fixed deductions only | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Pulling data back from QuickBooks or Xero | One-way push. QuickBooks has optional manual **Import** buttons; Xero has none | [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md) |
| Refunds issued from RivetMSP | Refund in Stripe. The Stripe webhook records a reversal and notifies | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md), [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Any payment provider except Stripe | Stripe only | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| An "Overdue" invoice status | Overdue is worked out from the due date | [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md) |
| Passkeys or two-factor for portal contacts | Local password or single sign-on (Microsoft Entra, OpenID Connect) | [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md), [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Portal roles | Three ticks per contact: Primary, Billing, Technical | [Portal and guest access](../concepts/04-portal-and-guest-access.md) |
| Contract included-hours billing | Not checked; time stays billable unless marked No | [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md) |
| One-step rollback or an uninstall script | Restore the pre-update backup, then put old code back; remove an instance by hand | [Upgrade and rollback](../operators/04-upgrade-and-rollback.md), [Install on a server (bare metal)](../operators/02-install-baremetal.md) |
| Downgrading an agent from the server | The server never sends a downgrade | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| A per-device ring box | Only a policy's **Update ring** moves an existing device | [Agent build and rings](../operators/11-agent-build-and-rings.md) |
| Remote control inside the agent | Your own MeshCentral server is opened in a new tab | [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md) |
| Remote MCP sign-in pages | Not present in this code tree | [Remote MCP](../concepts/08-remote-mcp.md) |
| An unlock for AutoPay retries | A declined AutoPay is not tried again; collect by hand | [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md) |
| A restore button for archived software, accounts, contracts, knowledge base articles or structured documents | No restore control was found in the code | [Data retention: archive, trash, delete](../concepts/18-data-retention-archive-trash-delete.md) |
| Undo for lead conversion | Edit the client and tick **Is Lead**; the status stays Converted | [CRM: from lead to client](../concepts/17-crm-lead-to-client.md) |
| A multi-company install | One install serves one MSP company; run `install.sh` again for another company | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md), [Install on a server (bare metal)](../operators/02-install-baremetal.md) |
| The Internal IT edition's features (Department, Person) | A separate product. This guide describes RivetMSP only | [Architecture and the life of a request](../concepts/01-architecture-and-request-lifecycle.md) |

RivetMSP has billing, quotes, invoices, payments, AutoPay, recurring invoices, payroll, accounting sync and a CRM. The Internal IT edition is a different product and is not covered here.

## Related guides

- [Frequently asked questions](faq.md) for the answers people most often get wrong.
- [Troubleshooting](troubleshooting.md) for messages and symptoms.
- [Glossary](glossary.md) for the terms.
- [Settings reference](../reference/README.md) for every setting on screen.
