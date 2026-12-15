# Architecture and the life of a request

## In one minute

RivetMSP is one PHP web application with one database. One install serves one company (the MSP), and that company manages many clients. The site is split into four areas: **agent** (day-to-day work for technicians), **admin** (the same sign-in as technicians, but only for roles with **Admin Access**), **client** (the client portal) and **guest** (pages opened with a private link, no account). The API and the remote MCP endpoint are two more doors for programs and AI assistants.

Every request is checked again from scratch. RivetMSP does not trust what it remembered about you last time: on each page it reloads your account, role and client list from the database. If you are disabled or archived, or your role changes, the next click shows it.

Read this page first. [Permissions: who can do what](02-permissions-who-can-do-what.md) explains the role and client rules that steps 14 and 15 apply.

## How it works

![A flow chart of one request: the area is chosen from the address, each area has its own entry check, technicians are re-loaded from the database, saves check the CSRF token, module level and client access, and the change is written to the activity log and audit trail](diagrams/d01-architecture-request-lifecycle.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | Top-level folders agent/, admin/, client/, guest/, api/v1/, mcp_server/; root index.php sends a signed-in client to /client/, a signed-in technician to the start page, everyone else to /login.php |
| 3 | guest/guest_view_invoice.php (a record is found only when its id and its url_key both match, BINARY compare); guest/outtake_sign.php and guest/guest_view_item.php (signing token, and item_expire_at for shared items); guest/includes/inc_all_guest.php sets strict security headers (X-Frame-Options DENY, nosniff, a Content-Security-Policy that allows only the site's own scripts and connections) and starts a PHP session through session_init.php but has no sign-in include |
| 5 | client/includes/check_login.php (session, type 2, status, archived, portal switch, client archived, password fingerprint, contact still active) |
| 6 | api/v1/index.php (bearer token joined to an active technician, user_type 1; tokens unused for 90 days are rejected; legacy api_key); mcp_server/index.php, function mcp_authenticated; src/Mcp/McpAccess.php |
| 7 | includes/check_login.php, includes/session_init.php, includes/auth_check.php (remember-me restore, redirect to /login.php) |
| 8 | includes/load_user_session.php (destroys the session and redirects to /login.php for a wrong type, disabled or archived user) |
| 9 | includes/load_company_settings.php, includes/load_global_settings.php (required by includes/check_login.php before any admin check) |
| 10 | includes/check_login.php, function secMfaGate in includes/security_policy.php (redirects to /agent/user/mfa_enforcement.php) |
| 11 | admin/includes/inc_all_admin.php (denyAccess unless $session_is_admin, after check_login.php) |
| 12 | admin/post.php loads the one handler named after the path of the HTTP Referer header (post/$module.php); a request with no matching Referer loads no admin handler; agent/post.php loads every agent/post/*.php handler (except *_model.php) and each handler checks its own action |
| 13 | functions.php, function validateCSRFToken, called by each handler, not centrally |
| 14 | functions.php, functions lookupUserPermission and enforceUserPermission, called per handler |
| 15 | functions.php, function enforceClientAccess, called per handler where one client is involved |
| 17 | functions.php, function logAction; src/Core/CoreBridge.php (AUDITED_TYPES, switch core.audit.enabled (Compliance: Record the audit trail, config_core_audit_enabled), on by default; recording stops only if an administrator switches it off or the audit classes are missing); src/Audit/ChainedAudit.php |
| Redis note | includes/redis_functions.php, function getRedisClient (returns null when the connection fails); Redis is also used for cron and job locks, sign-in failure counters, step-up re-auth counters and trusted-device markers (includes/redis_guards.php, includes/security_policy.php) |

</details>

### The same flow as text

Client portal and API requests follow their own checks (steps 5 and 6) and then the same module and client rules where they apply. Save handlers run their own CSRF, module and client checks; the order and presence differ per handler.

1. **You:** Open a RivetMSP address in your browser or app → go to step 2.
2. **RivetMSP:** Which part of the site is it? → guest/: go to step 3; client/: go to step 5; api/v1, MCP: go to step 6; agent/, admin/: go to step 7.
3. **RivetMSP:** Guest link: do the record and the private key in the address match one record (and, for shared items, has the link not expired)? (security check) → yes: go to step 4; no: go to step 18.
4. **RivetMSP:** Show only that record. No sign-in, no account
5. **RivetMSP:** Client portal: is the portal session valid (8 hours idle, 24 hours total), the portal on, and the client and contact active? (security check) → no: go to step 18.
6. **RivetMSP:** API and MCP: is the token valid (bearer token, legacy API key or MCP access token) and its owner an active technician? (security check) → no: go to step 18.
7. **RivetMSP:** Technician pages: is the session valid and within its time limits? If not, try the remember-me cookie, else sign-in page (security check) → yes: go to step 8; no: go to step 18.
8. **Database:** Reload the user every request: technician type, active, not archived. Re-read role and client list (security check) → not active or not type 1: go to step 18; active, type 1: go to step 9.
9. **Database:** Load company settings and feature switches (stored data) → go to step 10.
10. **RivetMSP:** Two-factor required but not set up (and past any grace period)? Then only account pages are open (security check) → no, or an account page: go to step 11; yes: sent to 2FA set-up: go to step 18.
11. **RivetMSP:** Administration pages only: does the role have Admin Access? (security check) → no: go to step 18; yes, or not an admin page: go to step 12.
12. **RivetMSP:** Show the page, or hand the form to its save handler → a save: go to step 13.
13. **RivetMSP:** Save: does the form's CSRF token match your session? (each save handler checks this itself) (security check) → yes: go to step 14; no: go to step 18.
14. **RivetMSP:** Does your role reach the needed level on the module? (checked by the save handler) (security check) → yes: go to step 15; no: go to step 18.
15. **RivetMSP:** If the action touches one client: is it inside your allowed clients (if you have a list)? (most handlers check this) (security check) → yes: go to step 16; no: go to step 18.
16. **RivetMSP:** Make the change → go to step 17.
17. **Database:** Write the activity log entry (where the action logs one); for security, configuration and money actions also the audit trail, when auditing is on (stored data)
18. **RivetMSP:** Refused: sign-in page, 401 for API and MCP, access denied, or an error answer

*Note: Redis (live updates, rate limits, locks and sign-in counters) is a side channel for page loads. If it is down the page still works and live pushes are skipped.*

## Details

**The four areas**

| Area | Who it is for | How it knows who you are |
|---|---|---|
| agent/ | Technicians and staff | A signed-in staff account (user type 1) |
| admin/ | Staff whose role has **Admin Access** | The same sign-in as agent/, plus the role check. There is no separate administrator login or account type |
| client/ | Contacts at your clients | A separate portal session for a user of type 2 linked to one contact |
| guest/ | Anyone with a link | The record id and the private key in the address must match one record (shared items also must not be expired). No sign-in or account is needed |

Staff and portal users share one sign-in page and one user table, separated by user type. One email address can have one of each type; the sign-in page then asks which to use.

**What is kept in the session and what is not.** After sign-in the session holds your user id, a logged-in flag, a CSRF token and session bookkeeping (lifetime, alert messages, two-factor flags). Your role, admin flag, module levels and allowed clients are not stored there: they are read again on every request. This is why disabling a person, archiving them, or changing their role takes effect on their next click, with no need to sign them out.

**Two layers decide what a technician sees.** A company-wide feature switch (for example the Knowledge Base module or the client portal) decides whether a feature exists at all. The role then decides who may use it. Menus normally need both. CRM has no company switch and depends only on the role (Sales). The Projects menu entry needs the role (Support) and the Ticketing module switch; a Projects page opened by address needs only Support.

**Who can change it.** The feature switches and roles are changed by administrators only: see [System settings](../36-system-settings-maintenance.md) and [Users, roles and sign-in security](../34-users-roles-security.md). The settings are listed in [reference chapter 04](../reference/04-users-roles-and-security.md) (users, roles, security, sign-in policy).

**Client portal sessions.** A portal session ends after 8 hours without a page request or 24 hours in all. It also ends when the contact's password changes, the portal is switched off, the client is archived, or the contact is archived or removed.

**Not every save goes through one gate.** Each save handler runs its own CSRF, module-level and (where the action touches one client) client-access checks, normally in that order. The order and presence are per handler. Some endpoints, such as the endpoint agent (rmm) posts, use their own entry code instead of agent/post.php, and about 33 agent handlers never call the client-access check.

**Two-factor enforcement.** A technician who must use two-factor and has not set it up (outside the grace period) is sent to the two-factor set-up page and can open only account pages; the shared post and ajax endpoints stay closed.

**Redis is optional for page loads.** Live updates, rate limits, cron and job locks, sign-in failure counters, step-up re-authentication counters and trusted-device markers use Redis. When the connection fails, the page and the save still work and only the live push is skipped. Per-token API rate limits are not enforced while Redis is down. The API sign-in (the auth endpoint, for every call except logout) is refused instead (see [API and mobile](../31-api-and-mobile.md)).

**Live ticket updates (the live stream).** An open ticket page, for a technician or a portal contact, keeps one long-lived connection to the server so a new reply, a status change or a chat line appears without a reload. This uses Redis publish and subscribe: when a reply, status change or chat message is saved (by a technician, a portal contact, or the API), or an approved status change is made through remote MCP, the save finishes first and then an event is published to that ticket's channel; every open stream for the ticket passes it to the browser. Points to know:

- Who may open a stream. Not signed in: redirected to sign-in (also when a portal session has expired or been revoked). Technician without the Support module (`module_support`, Read is enough): refused with the permission message, not a 404. Ticket missing, outside the person's client list, or (portal) not theirs: plain 404. The portal stream needs the ticket to belong to the contact's own client and the contact to own the ticket, be the primary contact or be a technical contact. The technician check allows tickets with no client and does not exempt administrators from the client list.
- Redis is required for the stream. I found no other Redis use on the ticket pages (agent/ticket.php, client/ticket.php), but a full audit of every Redis use is not verified here. With Redis down the stream sends an "error" event ("Live updates unavailable") and closes; the page code has no error handler, so the browser's built-in retry reconnects about every 3 seconds (the retry interval is the browser's default, not set by RivetMSP). The ticket, replies and saves work as normal and you reload to see changes. See [Redis in the settings reference](../reference/10-operations-and-maintenance.md#redis).
- The ticket page chat runs only when the Live chat module (`config_module_enable_live_chat`) is on. The live reply and status notices do not depend on it.
- A stream normally ends after about 45 seconds (it can run up to about 60 seconds if an event arrives late); the browser reconnects on its own. A heartbeat comment is sent whenever 15 seconds pass with no event, to keep proxies from closing the connection. Slots are counted per person in Redis: at most 6 at once for a technician and 3 for a portal contact. Over the limit the answer is HTTP 429 with a 60 second retry hint, and the browser stops retrying instead of looping. Each new stream refreshes a 90 second expiry on the count, so the count clears 90 seconds after the last stream opened.
- Who publishes events. Technicians (replies, status changes, chat), portal contacts (client/post.php: reply, chat, resolve, reopen, close), the API (replies, status, chat) and remote MCP (status changes only, from the approval workflow). The calendar sync (Outlook) publishes only reply events of type System, which customers never receive. A `status_changed` event sent from functions.php is ignored by the page, which handles only status, reply and chat.
- The portal stream never carries internal notes: a reply event is passed on only when its type is Public or Client, and an event whose payload cannot be read is dropped. Status and chat events are passed on to the customer unfiltered. A status event includes the name of the person who made the change.
- A background stream does not keep a session alive: it is checked, but does not extend the idle timer.

![Flow chart: how a reply or status change reaches an open ticket page through Redis, with the 404, Redis-down and stream-limit refusals](diagrams/live-ticket-updates-sse.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | js/live_ticket.js, function connect (opens sse_ticket_stream.php) |
| 2 | agent/sse_ticket_stream.php (check_login redirect, enforceUserPermission module_support, then the 404 query); client/sse_ticket_stream.php (portal check_login redirect, 404 when the ticket is missing, not in the session client, or the contact is not owner, primary or technical) |
| 4, 5 | includes/sse_ticket_stream.php (getRedisClient returns null, "Live updates unavailable") |
| 6, 7 | includes/sse_ticket_stream.php (sse_streams slot counter, 90 s expiry, 429 with Retry-After); caps set in the two wrapper files (6 and 3) |
| 8 | includes/sse_ticket_stream.php (max_runtime 45 checked before each wait, heartbeat_interval 15 as the stream_select timeout, subscribe to the ticket channel) |
| 9, 10 | includes/redis_functions.php, function publishTicketEvent; callers: agent/post/ticket.php, agent/post/ticket_chat.php, client/post.php, api/v1/tickets.php, functions.php (status_changed, ignored by js/live_ticket.js), src/Mcp/McpWriteActions.php (status only), cron/outlook_schedule_sync.php (System replies only) |
| 11, 12 | includes/sse_ticket_stream.php, function ssePortalMayReceive |
| 13 | js/live_ticket.js (status, reply and chat handlers) |

</details>

### The same flow as text

1. **Browser:** Ticket page opens a live stream for that ticket → go to step 2.
2. **RivetMSP:** Signed in, allowed to use Support, and is this your ticket? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** No stream: not signed in goes to sign-in, no Support gets the permission message, ticket missing or not yours gets 404
4. **Redis:** Is Redis reachable? → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Send 'Live updates unavailable' and close; page still works
6. **Redis:** Does this person already hold the maximum open streams? (security check) → yes: go to step 7; no: go to step 8.
7. **RivetMSP:** Answer 429, ask to retry after 60 seconds
8. **RivetMSP:** Subscribe to this ticket's channel and wait; send a heartbeat whenever 15 seconds pass with no event → go to step 11.
9. **Someone (technician, portal contact, API, MCP, sync):** Someone replies, changes status or chats; the save succeeds first → go to step 10.
10. **Redis:** Event is published to the ticket's channel (outside service) → go to step 8.
11. **RivetMSP:** Portal stream only: is it a reply that is not Public or Client (such as an internal note)? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Drop the event; the customer never sees it
13. **Browser:** Event arrives: status badge, chat line or new-reply notice updates → go to step 14.
14. **RivetMSP:** After about 45 seconds (up to about 60 if an event arrives late) the stream ends and the browser reconnects

**Pasting a picture into a ticket reply.** The reply editor uploads a pasted screenshot to a small endpoint (agent/ticket_attachment_upload.php). It needs the Support module at level 2 (write), a valid CSRF token, and access to the ticket's client. It accepts only JPG, JPEG, GIF, PNG and WebP, checks the file contents against the extension, stores it under the ticket's own upload folder and returns the address for the editor to embed. Anything else is refused with a JSON error (404 unknown ticket, 400 missing or disallowed file). The size limit comes from the shared upload check (not verified here).

**The API and MCP doors.** A few API endpoints are public and skip the token check: auth (sign-in, 30 per minute per address, refused without Redis), openapi, docs, csat and crash-reports. The other API calls and remote MCP resolve the caller to a staff account and then apply that person's module levels and client list. The API accepts bearer tokens (deleted and rejected after 90 days without use) and legacy API keys (X-Api-Key). A legacy key has no identity of its own: it acts as the lowest-id active staff user, can be limited to one client or made read-only, and is never locked out. Wrong or expired key values are counted per source address (IPv6 per /48); after 20 in 5 minutes that address gets HTTP 429 (Retry-After 300). A valid key is never refused because of that count. The counter uses Redis, with an APCu fallback. Remote MCP uses an OAuth access token from the built-in OAuth server, tied to a consent grant with scopes; it stops working at once if the grant or the user is disabled. MCP hides clients that opted out of AI access from every caller. The remote MCP endpoint is stricter than the web app in one way: an administrator is not exempt from the allowed-clients list there (see the next page).

**What goes wrong**

- A page opened without the needed module level stops with "You are not permitted to do that!" and names the internal module key and read, write or full. This is a hard stop, not a redirect.
- A technician who opens a client outside their list is sent back to the Clients list with "Access Denied - You do not have permission to access that client!". An empty or invalid client id gets a plain "Access Denied." and no log entry.
- A failed CSRF check returns you to the index page of the area you were in (in agent/ that carries on to the start page) with the warning "CSRF token verification failed. Try again, or log out to refresh your token." Retry, or sign out and in again.
- A disabled or archived person is sent to the sign-in page on their next request.

## Related guides

- [Knowledge base: how media and embeds are served](../13-knowledge-base.md#how-attachments-images-and-embeds-are-served)
- [Permissions: who can do what](02-permissions-who-can-do-what.md)
- [Users, roles and sign-in security](../34-users-roles-security.md)
- [Client portal](../32-client-portal.md)
- [Guest links](../33-guest-links.md)
- [API and mobile](../31-api-and-mobile.md)
- [AI and remote MCP](../30c-ai-and-remote-mcp.md)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md)
- [Security controls overview](21-security-controls-overview.md): the CSRF token and which doors skip it.
