# Troubleshooting

Find the symptom, read the likely cause, check the thing named, then apply the fix. Messages are quoted exactly as the code shows them (some include a name or number where `...` appears). Each group ends with where to read more. If a symptom is not here, search the [FAQ](faq.md) and [Facts and limits](facts-and-limits.md).

Contents: [Sign-in and sessions](#sign-in-and-sessions), [Permissions and access](#permissions-and-access), [Keys, vault and audit log](#keys-vault-and-audit-log), [API](#api), [Remote MCP](#remote-mcp), [Webhooks and event rules](#webhooks-and-event-rules), [Mail](#mail), [Tickets, SLA and automation](#tickets-sla-and-automation), [Quotes, invoices and payments](#quotes-invoices-and-payments), [AutoPay and Stripe](#autopay-and-stripe), [Accounting, Pax8 and payroll](#accounting-pax8-and-payroll), [Portal and guest links](#portal-and-guest-links), [Cron and Redis](#cron-and-redis), [Install, update and web server](#install-update-and-web-server), [Backup and restore](#backup-and-restore), [Endpoint agent](#endpoint-agent), [Security, configuration and My to-do](#security-configuration-and-my-to-do), [Data and deletion](#data-and-deletion).

## Sign-in and sessions

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "Your IP address has been blocked due to repeated failed login attempts. Please try again later." | 15 failed sign-ins in 10 minutes from this address (IPv6: this /64). Behind a proxy that is not configured, everyone shares one address | The audit log address column: is it the proxy's? | Wait 10 minutes. Then set `--trusted-proxy` or `CONST_GET_IP_METHOD` and `CONST_TRUSTED_PROXIES` ([Hardening](../operators/03-hardening-and-web-routes.md#client-address-behind-a-proxy)) |
| "Too many sign-in attempts. Please wait a few minutes and try again." (HTTP 429) | The per-address limits (30 per 5 minutes, or 10 per account and address); the account-wide and network layers answer with the generic "Incorrect username or password" 401 instead | Whether a script or password manager is retrying | Wait a few minutes. A trusted device is not blocked by the account-wide layers. See [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md) |
| "Incorrect username or password. If you are sure your password is right, wait a few minutes and try again." with the right password | The account is throttled from a new device, a portal contact whose portal is off or who signs in another way, a missing login key, or an unknown account (the message is the same for all) | The activity log for **Throttled**, **Network Throttled** or **Account Throttled**; Enable Client Portal; whether Require a login key is on | Wait, or sign in from a device you used before. Give the contact their real sign-in method. Add the login key to the address |
| "Too many two-factor attempts. Please wait a few minutes and sign in again." | 5 wrong codes in 5 minutes (the counter is shared with the mobile app sign-in) | The authenticator's clock; whether the mobile app is retrying | Wait 5 minutes, sign in again with a current code or a recovery code |
| Every authenticator code is refused | Used codes are tracked in a file under `uploads/totp_replay` (or the temp folder) and neither is writable | Folder permissions on `uploads/` | Make `uploads/` writable by the web user |
| "Login is restricted as RivetMSP defaults to HTTPS-only" | `$config_https_only = TRUE;` and the request arrived over plain HTTP | Does the proxy send `X-Forwarded-Proto: https`? | Use HTTPS, or on a private test box only set it to `FALSE` in `config.php` ([Docker](../operators/01-install-docker.md)) |
| "Two-factor authentication is required on your account. Set it up under Account > Security before ..." | The policy or the per-user flag requires two-factor and you are in the grace period | The date in the message | Enrol an authenticator app. A passkey does not count |
| Sent to the two-factor set-up page and only Account pages open | Two-factor is required, not set up, and past the grace period | Sign-in policy: Who must use two-factor, grace days | Enrol, or an administrator sets **Force MFA on next login** off or extends the grace |
| "You were signed out after a period of inactivity." | The idle timeout (480 minutes by default) | Idle timeout setting | Sign in again. Background polling does not keep a tab alive |
| "Your session reached its maximum length. Please sign in again." | The maximum session length (7 days by default) | Maximum session length setting | Sign in again |
| Signed out with "signed out from another place" | The session was revoked, or the password changed | **Active sessions** on Account, Security | Sign in again |
| "Your vault must be unlocked (signed in with your password this session) to do this" | Shown when an administrator presses the canonical vault key action on Administration, Security without a session vault key (the session was restored without the password) | Did you use **Stay signed in**? | Sign out, then sign in with your password |
| The **New Credential** button is grayed | The vault is locked for this session | Same as above | Sign in with your password |
| Microsoft sign-in refused for a portal contact | The directory is not approved, or the contact is bound to a different Microsoft identity | Identity provider: **Approved Entra directories**, **Bound directories** | Approve the directory, or **Reset** the binding |
| "Potential Security Violation" | The visitor's address could not be validated (a wrong proxy header setting) | `CONST_GET_IP_METHOD` and `CONST_TRUSTED_PROXIES` | Fix the proxy settings or remove them |

More: [Sign-in and sessions](../concepts/03-sign-in-and-sessions.md), [Hardening and web routes](../operators/03-hardening-and-web-routes.md).

## Permissions and access

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "You are not permitted to do that!" naming a module key such as `module_support` | The role's level for that module is too low for this action (a hard stop, not a redirect) | The role on **Roles**; the action may need **Full** or two modules | Raise the level, or ask someone with it |
| "Tell your admin: write access to module_support is not permitted for your role." | Same: "write access" means level 2, **Modify** | Same | Same |
| "Access Denied - You do not have permission to access that client!" | The client is not on this person's allowed-clients list | The user's **Access** tab | Tick the client, or remove all ticks to allow every client |
| "Access Denied." with no log entry | An empty or invalid client id in the address | The address | Open the client from the list |
| "CSRF token verification failed. Try again, or log out to refresh your token." | The form token is stale or missing (a long-open page, another tab, or a changed session) | Whether the session timed out | Reload the page and retry, or sign out and in |
| "A user with the email ... already exists" | The email already belongs to another user, staff or portal (the Users form checks every user type) | **Users** (include archived) | Use another address or restore the old user |
| "Role must not in use to archive it" | People still have that role | Users on the role | Move them to another role first |
| An archived person shows **Restore** and no **Activate** | Activate would have left the person archived, so the fixed Users list offers only Restore | **Users** with archived shown | Use **Restore** (needs an administrator, a role and a new password) |
| Revenues or Trips missing from the Finance menu | Both pages need the Financial module; the fixed menu hides the link from roles that cannot open them | The role editor, **Financial** | Raise the role if that person should see them |
| "That technician is restricted to other clients" | The chosen assignee cannot see this ticket's client | The assignee's **Access** tab | Pick someone allowed |

More: [Permissions](../concepts/02-permissions-who-can-do-what.md), [Architecture](../concepts/01-architecture-and-request-lifecycle.md).

## Keys, vault and audit log

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| KEY FILE NOT REACHABLE (from `keys_cli.php status`) or a "key file not reachable" badge | The web user cannot enter `/etc/rivetmsp` | `ls -ld /etc/rivetmsp`, `keys_cli.php status` | `sudo chmod 0755 /etc/rivetmsp`; `sudo chown root:www-data /etc/rivetmsp/keys.json && sudo chmod 0640 /etc/rivetmsp/keys.json` ([Key rotation](../operators/07-key-rotation-and-escrow.md)) |
| "Refusing to store a secret: The key file ... cannot be used" | The key file exists but cannot be read or parsed | `keys_cli.php status` | Fix permissions, or restore the offline copy. Nothing is written as `ENC2:` while this lasts |
| Mail, API or webhook secrets read as empty after a restore | The settings key or key file was not restored | Which key ids the backup manifest lists | Put `config.php` and the key file back before the site serves a request |
| "Refused: ... v3 settings stage is off" | `$config_crypto_v3_settings` is false, or there is no key file | `config.php` | Remove the line or set it true, or create the key file |
| `retire` refused | Values still use that key | `keys_cli.php status --inventory` | Rewrap again until the count is 0 |
| Many values `unreadable` in the rewrap plan | The key they were sealed with is not in the file | Key ids | Restore the offline key file first |
| Reveal button blocked, "Reveal Limit" in the activity log | 30 shows or copies in 10 minutes, often after a large export | The Activity log | Wait 10 minutes or raise **Reveal limit** |
| "Decryption failed - master key is incorrect" | The master key entered for a credential restore is wrong | The vault master key from escrow | Use the right key |
| "Audit trail anchor file missing" alert | Normal after an upgrade from an older release, a restore or a host move | Audit trail page | Check what disappeared, then **Re-anchor** with your password |
| "Audit trail tampering suspected" alert, or status BROKEN | A link, hash, head or floor does not match | The page's reason (`floor_mismatch`, `floor_stale`, key changed) | Do not Re-anchor to silence it. Restore from a backup if the change was not yours |
| Status **Key changed** or **Key missing** | The settings key is not the one that sealed the chain | `$config_settings_enc_key` | Restore the old key. Re-anchor refuses |
| Re-anchor says the file cannot be written | The web user cannot write to `config/` | Folder permissions | Give write access to `config/`; nothing was changed |
| New audit entries not sealed (`seal_blocked` in the cron log) | The anchor file is missing | `config/audit_chain_head.json` | Re-anchor or use **Set up the anchor (one time)** |

More: [Encryption keys and the vault](../concepts/05-encryption-keys-and-the-vault.md), [The audit log and its chain](../concepts/06-audit-log-and-chain.md).

## API

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| HTTP 429 `{"error":"Rate limit exceeded"}` on normal use | The per-key limit (120 per minute by default) is too low, or several integrations share one address (3 times the setting) | The `Retry-After` header; `api.rate_limited` in the audit log | Wait, spread the calls, or raise **Requests per minute, per key** |
| 429 "Rate limit exceeded" with `Retry-After: 60` on `/auth` for everyone | Redis is down or unreachable, so sign-in is refused on purpose | Administration, Maintenance, Redis | Start Redis. Existing tokens keep working |
| 429 "Too many failed attempts. Try again in 5 minutes." | 5 wrong passwords for that account from that address, or 5 wrong codes from anywhere | The audit log | Wait 5 minutes |
| 401 "Invalid credentials" with the right password | The account-wide or network limit is active for this device | Wait a few minutes; use a device the account has used | Wait, or sign in from a trusted device |
| 401 "Session expired. Please log in again." | The token was unused for 90 days | Token age | Sign in again with `POST /api/v1/auth` |
| 401 "Unauthorized" with an API key | Wrong, expired or revoked key (all look the same). After 20 wrong values in 5 minutes the address gets 429 | API Keys list | Use a valid key or create a new one |
| 403 "This API key is read-only" | A Read Only key sent a change | The key's Permission | Use a Read & Write key |
| 200 `{"requires_2fa": true}` and no token | The account uses two-factor and no `totp_code` was sent | Request body | Send the same request again with `totp_code` |

More: [API sign-in and rate limits](../concepts/07-api-authentication-and-rate-limits.md).

## Remote MCP

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| `/mcp` answers a bare 404 | Remote MCP is off, `RIVETMSP_MCP_ENABLED=0`, built-in sign-in is off, or the web server does not send `/mcp` to `mcp_server/index.php` | **Turn on Remote MCP**, the environment, the web server routes | Fix the one that applies |
| The AI app cannot finish signing in | The `/oauth/` pages are not present in this code tree | The warning on the Remote MCP settings page | Not fixable from settings in this release |
| "MCP authorization failed." in a tool answer (HTTP 200) | No token, an expired token (15 minutes), a revoked connection or a disabled person | The connection under Remote MCP | Sign the app in again |
| "Too many requests. Retry in ...s." | More than 60 calls a minute for one person | The pace of the app | Slow down |
| A tool says not found for a record you can see | The client is outside the person's scope, or opted out of AI | The user's **Access** tab | Widen the list. MCP has no administrator exception |
| The write tools do not appear, or "Unknown tool" | Write actions are off, or the app was not granted `mcp:write` | **Let MCP apps propose changes** | Turn it on and re-consent |
| "You cannot approve an action you requested yourself" | Self-approval is off | **Allow the person who queued a proposal to approve it themselves** | Ask another technician |
| A proposal shows expired | Not approved within the expiry hours (24 by default) | **Proposals expire after (hours)** | Ask the app to propose again |

More: [Remote MCP](../concepts/08-remote-mcp.md).

## Webhooks and event rules

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Deliveries stay pending | No cron or worker is running; retries wait for it | Cron lines, **Enable Cron Job** | Fix cron ([Monitoring](../operators/10-monitoring-redis-and-cron.md)) |
| "endpoint URL not allowed" in a delivery | The address is not public, or its host name resolves to a private address you have not listed | The address; **Internal network access** | Use a public address, or list the internal network on purpose |
| "plain http endpoint not allowed" | The destination starts with `http://` and **Allow plain http://** is not ticked | That webhook's options | Use https, or tick it for that destination |
| "The webhook endpoint no longer exists or is disabled" under **Failed for good** | The webhook was deleted or switched off after the event was queued | The webhook | Re-create it; no delivery row was written |
| A job under **Failed for good** | All attempts failed | The delivery's HTTP code and answer | Fix the receiver, then **Retry** |
| The receiver rejects the signature | It verifies the wrong secret, or a proxy changed the body | The exact bytes received | Verify `X-Rivet-Signature-V2` with the webhook's own secret |
| An event rule never fires | The module flag `core.automation.enabled` is off, the event name differs (no patterns), or a condition compares a field the event does not carry | The rule's **Test** | Fix the name or condition |

More: [Webhooks and event rules](../concepts/09-webhooks-and-event-rules.md).

## Mail

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| A customer's email made no ticket | Suppressed as machine-generated, already imported, over the hourly cap, or no contact or domain matched and the mailbox does not queue unknown senders | Maintenance, Email Log, search the sender | Fix per the log. Free-mail domains never route |
| Every reply makes a new ticket | The reply lost both the Message-ID chain and the ticket tag (some gateways rewrite them) | The outgoing Message-ID and the reply's In-Reply-To | Keep the `[TCK-...]` tag in the subject |
| Everything is held as "Unverified sender" | Hold mode on a mailbox whose provider adds no usable `Authentication-Results` header or whose server name is not trusted | The mailbox's sender verification | Switch it to Warn only, or list the server name under Trusted authserv-id(s) |
| "Could not convert this request - it may have already been converted or dismissed." | Another person already handled the Request | Requests list | Refresh the list |
| Outbound mail stuck as Queued | The mail queue cron line is missing, no SMTP provider is chosen, or **Enable Cron Job** is off | Maintenance, Mail Queue | Fix the line or setting |
| "Failed to send email" notification | The first failed attempt for a message | The row's error | Fix SMTP login or relay |
| "Outbound email gave up" alert | The 5th attempt failed (waits 5, 15, 60, 240 minutes) | Mail Queue | Fix the cause, then press the send button on the failed row ("Email Force Sent") |
| "Mail poller silent" alert | The reader job is not scheduled, is failing before it polls, or the mailbox is not polled | The cron entries; **Email-to-ticket parsing** | Schedule `ticket_email_parser.php` |
| Quarantined mail | A message failed 3 times | Mailboxes, Quarantined mail | **Reset**, and move the message back to the Inbox by hand if it was moved to `ITFlow-Quarantine` |
| "Blocked attachment" in the activity log | The file's extension is not on the allow-list | The log line | Send it in an allowed type |
| "Email notifications are off for this ticket, so the signing link was not emailed. Turn them on for the ticket, or share the link another way." | The ticket's **Email notifications** switch is off | The ticket | Turn it on, or copy the link |

More: [Mail in and out](../concepts/10-mail-in-and-out.md).

## Tickets, SLA and automation

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "Cannot resolve ticket - ..." or "Cannot close ticket - ..." | An unsigned outtake form, an unfinalized required worksheet, or (for the buttons) an open task | The reason after the dash | Get the signature, finalize the worksheet, finish the task |
| "This worksheet was signed by the customer and cannot be unfinalized." | The customer signed it; a signed worksheet is read-only (its Save, Finalize and bin controls no longer show) | The worksheet on the ticket | None: the lock is deliberate |
| "Cannot merge into the same ticket." or "Cannot merge into that ticket." | Source and target are the same ticket, or the target ticket number was not found | The ticket numbers | Pick another target |
| An email, portal, API or recurring ticket shows no due dates | Due dates are set at creation only for agent-created, MCP and (when RMM tickets count toward SLA) monitoring tickets. Other tickets get them when an agent edit, status or flag change triggers an SLA recalculation | The ticket's SLA fields | Change the status or edit the ticket as an agent |
| Calendar hours look wrong by some hours | The calculation uses the application's time zone, not the calendar's | **Timezone** | Set the application time zone |
| A closed ticket is not in Ready to bill | Not billable, already linked to an invoice, or archived | The Billable line, the invoice link | Fix the flag |
| An automation rule never fires | Disabled, wrong trigger, conditions do not match, or the ticket came from a path that does not fire Ticket created | The rule and the Run Log | Change the trigger or conditions |
| A rule fires but nothing changes | An action was skipped (ineligible assignee, blocked close, missing AI provider) | The Result text, "Matched - no action produced a result (check error log)" | Read the activity log |
| "Ticket scheduled for ... Yet there are conflicting tickets scheduled for the same time" | Another ticket is booked at that time | The listed tickets | Reschedule or accept |
| "Invalid agent!" or "Invalid ticket!" | The assignee or ticket id is not valid | The form | Reopen the ticket and retry |
| The workflow page says "Workflows is turned off" | It names the `core.workflow.enabled` switch, which is off | Core modules | An administrator turns it on |

More: [Ticket lifecycle, SLA and billing](../concepts/11-ticket-lifecycle-sla-and-billing.md), [Workflows and the automation log](../concepts/12-workflows-and-the-automation-log.md).

## Quotes, invoices and payments

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "Only an accepted quote can be invoiced" | The quote is Draft, Sent, Viewed or Declined | The quote status | Mark the quote accepted first |
| "Quote has already been invoiced" | A Draft invoice was already made from it | The quote status | Open that invoice |
| "This quote can no longer be changed" (client side) or "This quote cannot be changed from its current status" | The quote expired or was already answered | The quote status and expiry date | Create a new quote |
| "Payments can not be added to an invoice with status ..." | The invoice is Draft, Paid, Cancelled or Non-Billable | The invoice status | Mark it Sent first, or reopen it |
| "Payment can not be more than the balance" | The amount, compared in whole cents, is above what is owed | The balance | Enter the balance or less |
| "Payment exceeds Client Balance." | A credit or payment is above the client's balance | The client page | Lower the amount |
| "This invoice has payments recorded" on cancel or delete | Cancel, Non-Billable and delete are refused while any payment exists | The payments list | Delete or reconcile the payments first |
| "The new total would be lower than the payments already recorded on this invoice" | A line change or discount lowers the total below what is paid | The payments | Reduce the payments first |
| "Payment deleted - Stripe payments must be manually refunded in Stripe" | Stripe is enabled and a payment was deleted (shown after any payment delete, whatever its method) | Your Stripe dashboard | If it was a Stripe payment, refund it in Stripe |
| No reminders or late fees at all | **Enable Cron Job**, **Client Overdue Reminders** or **Enable Late Fee** is off; or the reminder day was missed (exact days 1, 30, 60 ...; late fees start at the day-30 reminder, not day 1) | Cron, settings | Turn them on. Missed days are not made up |
| No invoice appeared on the recurring date | Cron is off or late, the recurring invoice is Inactive, or **Next Date** is not today (a past date never fires) | The recurring invoice | Set a future Next Date and Active |
| "Cron Failed to send Invoice!" in the history | Queuing the invoice email failed | The primary contact's address | Fix the address; the invoice already exists |
| Billing stopped by itself | A linked contract was set Expired or Cancelled, or deleted | The contract status | Set the recurring invoice Active again with a future Next Date |
| "Not enough stock of ... to remove ... units; nothing was changed." or "Not Enough ... in stock" | The product has less stock than the line needs | The product | Add stock or lower the quantity |

More: [Quote, invoice and payment flow](../concepts/13-quote-invoice-payment-flow.md), [Recurring invoices and contracts](../concepts/14-recurring-invoices-and-contracts.md).

## AutoPay and Stripe

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Nothing charged on the due date | Cron was down that day, the invoice is not Sent or Viewed (Partial is skipped), no saved card or provider, or the invoice is at or above the Threshold | The invoice history | Collect by hand: charge the saved card from the invoice |
| History "Autopay skipped" | The invoice total is at or above the provider's **Threshold** | The provider | Raise the Threshold or collect by hand |
| "Payment failed" | A decline, error or cancel. It is not retried | The history and log | Collect by hand |
| "Payment pending" | A bank debit is processing (up to 10 days) | The attempt | Wait for the webhook |
| "Invoice Payment Needs Review" notice | The charged amount differs from the balance, or money was taken for an invoice that stopped being payable | Stripe | Refund or credit in Stripe, then fix the invoice |
| "Payment needs review" in the history | An old attempt could not be resolved, or after 23 hours | The invoice page | An administrator clears the stuck attempt with a reason |
| "A bank payment for this invoice is still processing; it will be recorded when it clears, so it has not been charged again" (on the guest page: "A bank payment for this invoice is still processing") | A pending bank-debit attempt blocks another charge | The attempt state | Wait for the webhook |
| "An earlier payment attempt for this invoice timed out and may have been charged; billing must check Stripe before it is charged again" | An old attempt could not be resolved | Stripe | Check Stripe, then clear the attempt (an administrator, with a reason). On the guest page a live attempt shows "A payment for this invoice is in progress" |
| "The card was charged but the invoice was busy, so the payment is not recorded yet. The Stripe webhook will record it; do not charge again." | The invoice row was locked by another request | The webhook subscription | Wait; do not charge again |
| "Stripe not enabled or no client card saved" | No active Stripe provider or no saved card | Payment Providers; the client's saved methods | Add a provider or a card |
| "Payment unrecorded" and a notice | The invoice was cancelled or not payable when the money arrived | Stripe | Refund or credit it in Stripe |
| A bank debit never becomes a payment | The webhook is not subscribed to `payment_intent.succeeded`, or the signing secret is wrong | Stripe webhook events | Subscribe all listed events and re-enter the secret. A bad signature answers 400 |

More: [AutoPay and Stripe](../concepts/15-autopay-and-stripe.md).

## Accounting, Pax8 and payroll

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| A payment never reached QuickBooks or Xero | It came from AutoPay, the webhook or the portal and was never queued; or the job failed 5 times | Sync Status | **Sync now** on Recent Payments, or **Retry** |
| "Dependency never became available" | The payment's invoice never reached the books | The invoice's sync status | Fix the invoice sync, then **Retry** |
| "Auth failed" in the sync log; jobs stay pending | The access token could not be refreshed | Accounting connection | Reconnect QuickBooks or Xero |
| Accounting total differs from RivetMSP | Tax and invoice-level discount are not pushed | The sync log warning (more than one cent) | Adjust in the accounting package |
| Pax8 licences not on the invoice | **Automated Billing** off globally or for the client, no enabled rule for the product, or the 24-hour throttle | Pax8 mapping | Turn it on and press **Sync Billing Now** |
| "next run date is in the past" notice for the Pax8 recurring invoice | Its **Next Date** starts as the day it was created | The recurring invoice | Set a future Next Date |
| "This pay period is locked - hours can no longer be edited." | Its payroll run was finalized | The run | Nothing from the screens |
| "That pay period overlaps an existing pay period." | A live period already covers some of those dates | Pay periods | Change the dates |
| "This payroll run is finalized and can no longer be recalculated." | The run is final | The run | Archive a duplicate if needed |
| Overtime looks wrong | The Workweek setting, or hours entered before it changed | Payroll settings | Choose the setting before entering hours |
| Employee missing from a run | No unarchived pay rate, or the user is archived or not a technician | The employee | Add a rate or reactivate |
| "Employee not found." | The employee id is not valid or archived | Employees | Reopen from the list |

More: [Accounting, Pax8 and payroll](../concepts/16-accounting-pax8-and-payroll.md).

## Portal and guest links

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "Oops, something went wrong" | The link was cut off or changed (case matters), or the record was deleted | The full address | Send the link again |
| "No item to view" or "cannot be viewed at this time" | The share expired, was deactivated, used its views, or cannot be viewed | The Shared items list | Create a new share |
| "Incorrect URL." | A shared-item link is malformed | The address | Resend |
| "Invalid!!" or "This change can no longer be decided" | The key does not match, or the change or task was already decided | The record | Open it from the app |
| "Cannot find/approve that task" | The task or its approval no longer exists | The task | Request approval again |
| Pay button missing or refused | The invoice is Draft, Paid, Cancelled or Non-Billable, or Stripe is not set up | The invoice status | Fix the status or set up Stripe |
| "You do not have access to that page." | The contact's ticks do not allow that page | The contact's Primary, Billing, Technical ticks | Tick the right one |
| A contact cannot sign in to the portal with the right password | **Enable Client Portal** is off, the contact or client is archived, or the contact uses single sign-on | Settings, Modules | Turn the portal on or give them the right method |

More: [Portal and guest access](../concepts/04-portal-and-guest-access.md).

## Cron and Redis

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Nothing scheduled happens and no error shows | **Enable Cron Job** is off (it is off after setup), or the cron lines are missing | Administration, Settings, Notifications; Maintenance, Scheduled jobs | Turn it on; add the lines |
| "Cron: is not enabled -- Quitting.." in a cron log | **Enable Cron Job** is off | The setting | Turn it on |
| "already running. Exiting." | Another copy holds the Redis lock | The **Lock held** badge | Wait; the lock expires on its own (30 minutes for the main job) |
| Cron lines exist but the log file stays empty | The log file did not exist, so cron could not write to it | `ls -l /var/log/itflow-*.log` | Create the file with `install -m 640 -o www-data -g adm /dev/null <file>` |
| "No main cron/cron.php job is installed for this instance" although it runs | Docker supervisor loops, user crontabs and systemd timers are not listed | How the job is started | Nothing; the page only reads `/etc/cron.d` |
| Two main jobs warning | A duplicate cron line | `/etc/cron.d/itflow-<domain>` | Remove the duplicate |
| Edit schedule button missing | The root-owned helper and registration file are missing | The page notes | Edit the cron file on the server |
| A job runs twice at once | Redis is off, so there is no lock | Redis page | Start Redis |
| Domain and certificate details never refresh | Their scripts have no cron line by default | Cron file | Add `domain_refresher.php` and `certificate_refresher.php` lines |
| Redis test fails: auth, tls, unreachable or invalid | Wrong password or user, TLS handshake failed, nothing answered, or a field cannot be used | The reason on the Redis page | Fix the field named |

More: [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md), [Monitoring, Redis and cron](../operators/10-monitoring-redis-and-cron.md).

## Install, update and web server

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Every page fails, or the setup wizard's PHP check fails, after install | PHP 8.4 was installed (`deploy/install.sh` still installs `php8.4-*`); the code requires PHP 8.5 or newer (`composer.json`; the setup wizard fails below 8.5.0) | `php -v` | Install PHP 8.5 and point nginx at its socket, or use Docker |
| "scripts/setup_cli.php wrote config.php but never reached its final step" | Setup died part way (the script's own exit code can be 0) | Whether `config.php` still exists; the output above the message | Remove a half-written `config.php` and run again |
| The setup script "finished" but nothing is configured | `setup_cli.php` exits 0 on many failures | The last line of `config.php` is `$config_enable_setup = 0;` | Re-run after fixing the error |
| certbot failed | DNS does not point here, or ports 80 or 443 are closed | The printed `certbot` command | Fix DNS or the firewall, then run it |
| nginx will not start, mentions `itflow_login` | `/etc/nginx/conf.d/itflow-rate-limit.conf` is missing | The file | `sudo deploy/harden.sh` |
| 502 after hardening PHP | The shared nginx snippet names `php8.4-fpm.sock` | Your PHP-FPM service name | Fix the four `fastcgi_pass` lines |
| Apache: every request answers HTTP 500, log says "Options not allowed here" | `AllowOverride` lacks `Options` | The Apache log | `AllowOverride All` or `FileInfo Indexes Limit AuthConfig Options` |
| Apache: every request answers 403, log says AH00670 | `Options None` on the document root | The Apache log | Allow `FollowSymLinks` |
| Apache: `/uploads/` answers 500 | `mod_headers` is not enabled (on purpose) | `a2enmod headers` | Enable it |
| "Refusing to run as root from a tree the web user can modify" | A root script run from the app folder | The path | Run from `/usr/local/lib/rivetmsp-deploy` (`install-trusted-tooling.sh`) |
| "This script must be run by the file owner" | `update_cli.php` run as the wrong user | `ls -l` of the file | `sudo -u <owner> php scripts/update_cli.php` |
| "Pre-update backup failed" | The backup could not be made; nothing was touched | The log `/var/log/itflow-update.log` | Fix the backup, then update |
| "Update stopped: ..." about the channel | The chosen branch does not contain the code the server runs | Release channel | Choose the right channel; servers never move backwards |
| "Database update stopped: ..." | A step needs your decision about data | The message | Fix the data, run `--update_db` again |
| "Another database update is running" | The migration lock is held | Other update sessions | Wait and run again |
| Update page: app files are not owned by the web user | The helper is not installed | The Checks list | Install the update helper or use `update.sh` |
| Old behaviour after an update | PHP-FPM was not reloaded | The service | `sudo systemctl reload php<version>-fpm` |
| `/health/ready.php` answers 404 | The database could not be reached (on an updated install the readiness switch defaults to on, so this is almost always the cause), or readiness was switched off | The database | Check the database; live still answers 200 |
| `/health/ready.php` answers 503 `not_ready` | The database failed or is older than the code | The Update page | Press **Update Database** |
| `/uploads/` or a dotfile answers 404 or 403 | By design | The rules table | Do not loosen them |
| A large upload fails | PHP is capped at 100M after hardening | `upload_max_filesize`, `post_max_size`, `client_max_body_size` | Raise all three together |
| The Docker setup wizard cannot write `config.php` | `DOCKER_UID` and `DOCKER_GID` do not match the checkout owner | `.env` | Fix the numbers, then `docker compose up -d` |

More: [Install on a server](../operators/02-install-baremetal.md), [Hardening and web routes](../operators/03-hardening-and-web-routes.md), [Upgrade and rollback](../operators/04-upgrade-and-rollback.md), [Install with Docker Compose](../operators/01-install-docker.md).

## Backup and restore

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Backup stops with "cannot determine the web user" | `/etc/rivetmsp/web-user.conf` is missing | The file | `sudo deploy/install-trusted-tooling.sh --web-user=www-data` |
| The in-app backup refuses to run | No **Backup encryption passphrase** of 16 or more characters | The setting | Save one |
| `backup.stale` alert | The newest good backup is older than 26 hours | The timer and `/var/log/itflow-backup.log` | Fix the timer; it repeats after 24 hours |
| `backup.failed` alert and the unit shows failed (exit 3) | The off-site copy failed; the local archive is kept | `/etc/itflow/offsite.conf` | Fix the destination |
| Restore drill says "Not set up" | The scoped database account does not exist | The drill setup | Create the `drill_%` account |
| "Decryption failed" on restore | The wrong passphrase, or a damaged archive | The `.sha256` check | Use the right passphrase; check the checksum |
| Restored, but every secret is empty | The settings key or key file was not restored | The `.settings-key` file | Put them back and reload |
| "Please upload a valid .zip backup file (max 500 MB)" | The file is not a zip or is larger than 500 MB | The file | Use the zip made by the in-app backup |
| "Could not read db.sql from the uploaded zip. If the backup is encrypted, the saved backup passphrase must match the one it was made with." | The wrong passphrase | The saved **Backup encryption passphrase** | Save the matching one |
| "Another backup upload is being loaded right now. Wait a moment and upload again." | Two uploads at once | The other session | Wait |
| Drill never runs on in-app zips | The `restore_drill.php` cron line or its log file is missing | The cron file | Add them |

More: [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md).

## Endpoint agent

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| The agent address answers "503 module_disabled" | The Endpoint agent module is off | **Endpoint agent** switch | An administrator turns it on |
| Enrollment refused with 409 `conflict` | The install id is already bound to a different machine: another client's device, a device with a different machine id or serial, or an enrollment that reports no machine identity for a linked device | The device list | Revoke or retire the old device |
| Enrollment refused with `device_limit` | The installation caps live devices | The limit | Retire devices |
| Enrollment or installer refused with `Retry-After: 600` | 10 failures or 60 attempts from one address in 10 minutes | The address | Wait 10 minutes |
| A device checks in but gets no jobs | It matched no asset and waits for approval | **Device approvals** | Approve or reject it |
| Agent sees 401 `invalid_token`, `revoked` or `expired` | `revoked`: the device was revoked or retired. `invalid_token`: the token is unknown or was rotated. `expired`: its 365-day token ended | The device status | Enrol again |
| A job fails with `context_unsupported` | The agent stopped announcing it can run that context | The job | Update the agent |
| A job stored as failed with `context_mismatch` | The agent reported a different context than asked | The job output | Check the agent version |
| "Set an https service URL first" | The Service URL is empty or not https | Overview tab | Enter an https URL |
| Nothing updates at 10 percent | A small ring often has no device inside the bucket | The ring and percent | Set 100 to test |
| Update download answers 404 | A policy ring differs from the device's stored ring | Both rings | Set them to the same ring |
| Update download answers 503 | The stored file is missing, damaged or wrong-platform; the server switches it off and audits "Agent Binary Invalid" | The Agent binaries card | Upload it again |
| Many 429 answers on download | 10 downloads an hour per device, version and CPU | Redis (the limit needs it) | Wait |
| Trash tab shows "waiting" for an asset | The agent device could not be revoked, usually because remote management is off | The Trash tab of **Assets** | Turn remote management on, or restore the asset |

More: [The endpoint agent lifecycle](../concepts/20-endpoint-agent-lifecycle.md), [Agent build and rings](../operators/11-agent-build-and-rings.md).

## Security, configuration and My to-do

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| Security or Configuration pages show no tables, or "Security data is not available. Run Update Database (the Security tables come from RivetCore migrations 0066 to 0072)." | The database is still below 2.6.151. An install that was at 2.6.150 never received the Security tables before that step | **Update** page: **Database** should read **Matches the code**; the version should be 2.6.151 or higher | Run **Update Database** (or `php scripts/update_cli.php --update_db`). The step is skipped and retried if the RivetCore package is not installed |
| ClamAV page: "ClamAV data could not be read. Run Update Database (the ClamAV tables come from RivetCore migration 0068)." | The ClamAV tables are missing | Same as above | Run **Update Database** |
| Security > Wazuh or Managed agents: "The Wazuh manager did not answer." or "The Wazuh server could not be reached." | The manager or indexer address is wrong or blocked, or the manager is down. Nothing is cached, so the page shows the failure at once | **Test connection** on Administration, Endpoint agent, Security module, **Security connections** | Fix the address or the firewall. A manager on a private network also needs its network in **Internal networks the manager may live in (CIDR)**, which only a super administrator can change |
| "TLS verification failed: the certificate is not trusted or does not match the host." | The Wazuh certificate is not signed by a trusted authority or the host name does not match. There is no setting that turns the check off | The connection's address and pinned CA | Use the host name on the certificate, or paste the CA certificate (PEM) as the pinned CA |
| Wazuh pages say a connection is needed, or "Connections are set up by an administrator under Administration > Endpoint agent > Security module." | The client has no connection, or you saved from the read-only Wazuh page | Security connections, client selector | An administrator adds the connection there |
| "Connections are stored sealed, and this install has no encryption key file yet, so Wazuh cannot be connected." | No key file | Administration, Security, Encryption keys | Create the key file |
| ClamAV shows "Not checked yet", "Not installed" or no signature age | The computer has not answered a check. A check or scan is a signed job that the computer answers at its next check-in, and it needs the Jobs switch and an agent built with ClamAV support. ClamAV itself is a separate program on the computer | **Check now**, then look again after the next check-in; **Scan history** shows the job as Queued, Running or Failed | Install ClamAV on the computer, use an agent build with ClamAV support, switch Jobs on. This path was not run on a real machine, so the exact failure text a real computer returns is not documented here |
| A computer shows **Stale** under Signatures | ClamAV signatures older than 3 days | The Overview card Stale signatures | Update the signatures on the computer (for example `freshclam`) |
| A Quarantine action seems to do nothing | It is a job; the computer confirms at its next check-in, and the finding resolves only then | **Scan history** | Wait for the check-in; Restore, Not a threat and Delete need RMM level 2 |
| Configuration page refused ("Your role does not have admin access") or buttons missing | You are a technician or viewer, Configuration management is off, or you lack the ability. Only administrators and managers (Scripts level 3 with "level 3 users may approve" on) may open the pages; inside them approving needs an administrator or that manager role, deploying Scripts level 3 | Administration, Endpoint agent, Security module; your role | Turn the switch on or raise the role |
| A revision shows as waiting for approval and the author cannot approve it | Nobody approves their own revision | **Pending approvals** | Another administrator (or a Scripts level 3 user, if allowed) approves |
| Drift page is empty although computers differ | Drift is recorded only for computers with a verified earlier deployment, and the check runs at most every 6 hours while Configuration management is on and the main cron job runs | **Enable Cron Job**, the switches | Wait for the next check, or deploy first |
| "You have too many open items; finish or delete some first." | 2000 open to-do items (subtasks count) | **My to-do** | Finish or delete items |
| "The to-do list could not be loaded." followed by a hint to run Update Database first | The switch is on but the 2.6.150 step has not run | The Update page | Run **Update Database** |
| "To-do is turned off" | **Show personal To-do list** is off | Administration, Modules | An administrator turns it on |
| Linux fleet not in the menu | The Patch management switch is off, or you lack the right to view patches | Administration, Endpoint agent | Turn **Patch management** on |
| Contract template list shows blank SLA and rate columns | An old build read the wrong column names | The page after the UI audit fixes: SLA columns read "SLA response, minutes (L/M/H)" | Update to a build with the fixes |

More: [Security controls overview](../concepts/21-security-controls-overview.md), [Scheduled jobs and cron](../concepts/19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job), [Upgrade and rollback](../operators/04-upgrade-and-rollback.md).

## Data and deletion

| Symptom | Likely cause | What to check | Fix |
|---|---|---|---|
| "Client ... was not deleted: the audit trail could not record the financial history that would be destroyed." | The audit trail could not be written, so the delete was refused | The audit trail | Fix the audit trail, or archive the client |
| A client cannot be deleted; the message says to archive it | It has financial records and the delete needs an administrator and the second confirmation | Your role | Archive it, or have an administrator confirm |
| Restored a client but its recurring invoices stay off | Archiving switches them off and Restore does not switch them back on | The recurring invoices | Switch them on one by one |
| A closed ticket was not deleted and nothing was shown | Delete only removes tickets that are not closed | The ticket status | Leave it closed |
| A deleted record is gone | Permanent delete has no undo | Your backups | Restore a backup |
| "Folder ... is not empty and cannot be deleted" | The folder still has files | The folder | Move or delete the files |
| "Can't delete the default calendar. Set another calendar as default first." | It is the default calendar | Calendars | Set another default first |

More: [Data retention](../concepts/18-data-retention-archive-trash-delete.md).

## Related guides

- [Frequently asked questions](faq.md)
- [Facts and limits](facts-and-limits.md)
- [Glossary](glossary.md)
