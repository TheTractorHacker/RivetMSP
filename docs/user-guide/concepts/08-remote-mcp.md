# Remote MCP

## In one minute

MCP (Model Context Protocol) is a standard way for an AI app, such as Claude, to call tools on another system. RivetMSP's Remote MCP lets an AI app that one of your technicians has approved look things up: clients, contacts, tickets, assets and knowledge base articles.

The AI app never gets more than the technician who approved it. It sees only that person's clients, and never a client flagged as opted out of AI (in this release that flag can only be set in the database). Reading happens at once. Changing anything does not: the AI can only propose a reply, a status change or a new ticket, and a technician must approve it on screen before anything is saved.

Remote MCP is off until an administrator turns it on, and the part that lets people approve an app and sign it in is not present in this code tree (see the warning below).

## How it works

![A flow chart of an AI app calling Remote MCP: server switches, address limit, token check, then either a read path or a propose path that waits for a technician to approve](diagrams/d20-remote-mcp.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | mcp_server/index.php (top: McpConfig::load, OAuthConfig::load); src/Mcp/McpConfig.php |
| 3 | mcp_server/index.php (rivetRateLimit 'mcp:ip', 600 per 60 seconds) |
| 4 | src/Mcp/BuiltinTokenAuth.php, function validate; src/Mcp/OAuth/OAuthStore.php, liveAccessToken; src/Mcp/OAuth/OAuthConfig.php (ACCESS_TTL) |
| 5, 6 | src/Mcp/McpPipeline.php (RATE_LIMIT 60 per 60 seconds); vendor RivetCore Mcp ToolPipeline, function run (rate limit, allow check, body, audit order); mcp_server/index.php, switch on tools/call (McpWriteActions::isWriteTool) |
| 7 | src/Mcp/ReadTools.php (the allow check of each tool) |
| 8 | src/Mcp/McpAccess.php, functions clientScope and aiOptOutExcluded; src/Mcp/ReadTools.php (searchKb, getKbArticle) |
| 9 | vendor RivetCore Mcp ToolPipeline (audit event mcp.tool_call) |
| 10 | src/Mcp/WriteTools.php, function call; src/Mcp/WriteConfig.php |
| 11 | src/Mcp/PendingActions.php, function queue; src/Mcp/WriteConfig.php (MAX_PENDING_PER_USER) |
| 12, 13 | agent/mcp_actions.php; src/Mcp/PendingActions.php, functions approve, deniedReason, oauthSourceStillLive |
| 14 | src/Mcp/McpWriteActions.php, function execute |
| 15 | mcp_server/index.php (404, 429); ToolPipeline envelopes |
| 16 | cron/mcp_actions_expire.php; src/Mcp/PendingActions.php, function expireStale |

</details>

### The same flow as text

1. **AI app:** Calls /mcp with a bearer token to list or run a tool → go to step 2.
2. **RivetMSP:** Remote MCP switched on, built-in sign-in on, not forced off by the server? (security check) → no: go to step 15; yes: go to step 3.
3. **Redis:** More than 600 requests a minute from this address? (security check) → yes: go to step 15; no: go to step 4.
4. **Database:** Token valid: not expired (15 minutes), consent not revoked, app enabled and trusted, person still active staff? (security check) → no: go to step 15; yes: go to step 5.
5. **RivetMSP:** Under 60 calls a minute for this person (read and propose tools together)? (security check) → no: go to step 15; yes: go to step 6.
6. **RivetMSP:** Read tool or propose-a-change tool? → propose: go to step 10; read: go to step 7.
7. **RivetMSP:** Role allows the tool (Client, Support or Knowledge base, at Read)? (security check) → no: go to step 15; yes: go to step 8.
8. **Database:** Only rows in the person's own client scope and not opted out of AI (client records, contacts, tickets, assets and client KB articles; KB articles with no client are open to anyone with Knowledge base Read) (security check) → go to step 9.
9. **RivetMSP:** Read answered; the call is recorded as mcp.tool_call in the audit log (best effort)
10. **RivetMSP:** Write actions on, token holds mcp:write, Support at Modify, client in scope? (a call that passes the role check is audited too) (security check) → no: go to step 15; yes: go to step 11.
11. **Database:** Proposal queued, nothing changed. At most 25 waiting per person; an identical one is not queued twice (stored data) → go to step 12; no answer: go to step 16.
12. **You:** A technician reviews it under AI actions and approves or rejects → approve: go to step 13.
13. **RivetMSP:** Approver has Support at Modify and the client; is not the requester (unless allowed); requester and consent still valid? (security check) → no: go to step 15; yes: go to step 14.
14. **RivetMSP:** The change is made in one step and recorded in the audit log
15. **RivetMSP:** Refused, nothing changed: 404 (off), 429 with Retry-After (address limit), or a tool error such as PERMISSION_DENIED, RATE_LIMITED or NOT_FOUND
16. **Cron:** Not approved in time (24 hours by default): marked expired by a cron job

## Details

### Is it working in this release? Read this first

- The MCP endpoint itself (`/mcp`) is in `mcp_server/index.php`. It answers 404 unless **Turn on Remote MCP** is on, the server has not been forced off (see below) and **built-in sign-in** is on.
- The pages that issue tokens (`/oauth/authorize.php`, `/oauth/token.php`, `/oauth/revoke.php`, `/oauth/register.php`) are **not present in this code tree**. The Remote MCP settings page shows a warning saying so when `oauth/authorize.php` is missing. Without them an AI app cannot complete sign-in here, so no token can be issued. The OAuth rules below describe what the server code enforces; they were **not verified end to end** with a real AI app.
- Tokens from an external identity provider (the **Issuer URL** and **Audience** fields) are not accepted by `/mcp`. With an external provider alone, nothing answers.
- The `/.well-known/oauth-authorization-server` address is routed to `mcp_server/index.php` in the nginx example on the settings page, but that script answers only `/mcp` and `/.well-known/oauth-protected-resource` (anything else is 404). The `.htaccess` rules route only `/mcp` and `/.well-known/oauth-protected-resource`. Two text blocks on the settings page are also out of date: one says this edition does not ship `mcp_server/`, which it does.

Treat Remote MCP as experimental until the sign-in pages are present.

### What a refused call looks like

The refusals differ on the wire. Switched off: a bare HTTP 404 with no body. Over 600 requests a minute from one address: HTTP 429 with `Retry-After: 60` and no body. `initialize`, `ping` and `tools/list` need no token (`tools/list` shows the read tool names); only `tools/call` does. A missing or invalid token on `tools/call` gives HTTP 200 with `isError` and `PERMISSION_DENIED` "MCP authorization failed.", not 401, so a client or proxy that watches status codes will not see a failure. Over 60 calls a minute for one person: `RATE_LIMITED` "Too many requests. Retry in Ns.". A role failure gives `PERMISSION_DENIED`. A write tool while write actions are off gives `NOT_FOUND` "Unknown tool".

**Audit.** Every tool call made with a valid token is recorded as an `mcp.tool_call` audit event (ok, denied, not_found, rate_limited or error), as best effort. Calls with no valid token, a write tool name while write actions are off, and the `initialize`, `ping` and `tools/list` requests are not recorded.

### What the AI app can read

All ten read tools return at most 25 rows. They never return passwords, credential-vault rows or contact PINs.

| Tool | Needs | Returns |
|---|---|---|
| `rivetmsp_my_profile` | any signed-in technician | the person's name and email |
| `rivetmsp_list_clients`, `rivetmsp_search_contacts` | Client module, Read | clients; contacts |
| `rivetmsp_recent_tickets`, `rivetmsp_search_tickets`, `rivetmsp_get_ticket` | Support module, Read | tickets; one ticket with its 10 latest replies, public and internal |
| `rivetmsp_search_assets`, `rivetmsp_get_asset` | Support module, Read | assets |
| `rivetmsp_search_kb`, `rivetmsp_get_kb_article` | Knowledge base module, Read | articles (see text limits below) |

Two filters apply, inside the database query, to client records, contacts, tickets and assets, and to knowledge base articles that belong to a client:

1. **Client scope.** The same rule the person's own screens use: no rows in their client list means every client; otherwise only the listed ones. Unlike the web app, MCP has **no administrator exception**: a restricted administrator stays restricted.
2. **AI opt-out.** A client flagged as opted out of AI is hidden from every tool for every caller. In this release no screen sets this flag (the guide could not find one), so it can only be set in the database.

Knowledge base articles that are not tied to a client (client id 0) bypass both filters: anyone with Knowledge base **Read** gets them from `rivetmsp_search_kb` and `rivetmsp_get_kb_article`, including a client-restricted person.

An out-of-scope record and a missing record give the same "not found" answer.

**Text limits.** `rivetmsp_get_ticket` cuts ticket details at 6,000 characters and each reply at 3,000. `rivetmsp_get_asset` cuts notes at 4,000. `rivetmsp_search_kb` returns a 240-character excerpt; only `rivetmsp_get_kb_article` is cut at 20,000. Contacts include email, phone and mobile. Ticket text and asset notes are returned as stored, so a secret pasted into a note or ticket can be read by the app.

### Proposing changes (write actions)

Off by default. When **Let MCP apps propose changes** is on, an app that was granted the `mcp:write` permission sees four more tools:

| Tool | Proposes |
|---|---|
| `rivetmsp_propose_ticket_reply` | A reply or internal note (up to 10,000 characters) on an open ticket |
| `rivetmsp_propose_ticket_update` | A status, priority (Low, Medium, High) or assignee change on an open ticket. Closing or resolving is not available |
| `rivetmsp_propose_create_ticket` | A new ticket for a client (subject up to 200 characters) |
| `rivetmsp_get_proposal_status` | Checks a proposal: pending_approval, approved, rejected, expired, executed or failed |

A proposal saves nothing to a ticket. It waits under **Service Desk** → **AI actions**. Rules:

- The person who proposed needs Support at **Modify** and the client in scope.
- At most **25** proposals can wait for one person. An identical waiting proposal is returned instead of queued twice. An app can send an `idempotency_key` (8 to 64 characters) so a retry returns the original.
- Approving needs Support at **Modify** and the client in the approver's scope. The person who asked cannot approve their own proposal unless **Allow the person who queued a proposal to approve it themselves** is on (default off).
- Before running, the server re-checks that the requester still has Support at Modify and the client, and that the app's consent (the exact one the proposal was made under) is still live and the app not disabled.
- Approving changes the ticket as the approver, with a note "via MCP, requested by X, approved by Y". A public reply is stored visible in the portal but no email is sent. Approving needs write actions to still be on. A technician with Support at Modify and the client can also reject (optional note up to 255 characters; audited as `mcp.action_rejected`). If applying fails, the transaction is rolled back and the proposal is marked failed (`mcp.action_failed`). The approvals page also expires stale rows when it loads, so the cron job is housekeeping.
- Approval claims the proposal in one atomic step, so two people cannot both approve. The change is made in a database transaction and recorded in the audit log (`mcp.action_queued`, `mcp.action_approved`, `mcp.action_executed`, `mcp.action_failed`).
- A proposal expires after **Proposals expire after (hours)**: default 24, allowed 1 to 168. A cron job (`mcp_actions_expire.php`, run from the main cron) marks expired ones; an approval that never finished within 15 minutes is marked failed.

### Numbers at a glance

| Item | Value | Where it comes from |
|---|---|---|
| Access token life | 15 minutes | Fixed |
| Refresh token life | 30 days, renewed at each use (rotation, reuse detection) | Fixed |
| A person's approval of an app (consent) | 180 days, then approve again | Fixed |
| Sign-in code life | 60 seconds | Fixed |
| Sign-in method | OAuth 2.1 authorization code with PKCE (S256 only) | Fixed |
| Apps kept at once | 500 registered; 5 return addresses each | Fixed |
| Self-registration | 10 successful per address per hour, 30 requests per hour | Fixed |
| Calls per person | 60 per minute for all tools together; over it the answer is RATE_LIMITED | Fixed |
| Requests per network address | 600 per minute on `/mcp`, then 429 | Fixed |
| Request size | 1 MiB; one request per call, no batches | Fixed |
| Pending proposals per person | 25 | Fixed |
| Proposal expiry | 24 hours (1 to 168) | **Proposals expire after (hours)** |

Both rate limits are held in Redis and let calls through if Redis is down.

### Who can approve an app, and how an app is trusted

An app is trusted in one of three ways: you add it by hand (**Registered apps**), it registers itself (**Let MCP apps register themselves**, recommended off), or it identifies itself with the address of a published metadata document (CIMD, "Client ID Metadata Document"). The metadata setting is **Off** (default), **Only the hosts listed** (default list: claude.ai) or **Any https website**. If you turn trust off later, tokens of apps that no longer qualify stop working on their next call. Revoking a connection, disabling an app or archiving the person also stops the token on its next call; nothing is cached.

### Settings that change this

Administrators only, on Administration → **Settings** → **Remote MCP** ([reference](../reference/09-integrations-automation-ai.md#remote-mcp)):

| Setting | Reference | Default |
|---|---|---|
| **Turn on Remote MCP** | [reference](../reference/09-integrations-automation-ai.md#turn-on-remote-mcp) | off |
| Use built-in sign-in | [reference](../reference/09-integrations-automation-ai.md#connection-and-sign-in) | off |
| Let MCP apps register themselves | [reference](../reference/09-integrations-automation-ai.md#self-registration-of-apps) | on once built-in sign-in is on (the page recommends off) |
| Let MCP apps propose changes; self-approval; **Proposals expire after (hours)** | [reference](../reference/09-integrations-automation-ai.md#write-actions-and-self-approval) | off; off; 24 |
| Metadata document mode and trusted hosts | [reference](../reference/09-integrations-automation-ai.md#metadata-document-mode) | Off; claude.ai |

A hard off switch exists outside the screen: the environment variable `RIVETMSP_MCP_ENABLED=0` turns Remote MCP off whatever the setting says. `RIVETMSP_MCP_ISSUER` and `RIVETMSP_MCP_AUDIENCE` override the issuer and audience fields. The MCP address is built from the installation's base address, never from a request header.

The task page is [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md).

### What can go wrong

| Symptom | Likely cause |
|---|---|
| `/mcp` answers 404 | Remote MCP off, `RIVETMSP_MCP_ENABLED=0`, built-in sign-in off, or the web server is not sending `/mcp` to `mcp_server/index.php` |
| The AI app cannot finish signing in | The `/oauth/` pages are missing in this code tree (see the warning above) |
| "MCP authorization failed" in a tool answer | No token, an expired token (15 minutes), a revoked connection, or the person is disabled |
| A tool says not found for a record you can see | The client is outside the person's scope, or opted out of AI |
| The write tools do not appear | Write actions are off, or the app was not granted `mcp:write` |
| "You cannot approve an action you requested yourself" | Self-approval is off: ask another technician |
| A proposal shows expired | Not approved within the expiry hours |

## Related guides

- [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md)
- [Permissions](02-permissions-who-can-do-what.md): the module levels used above.
- [API sign-in and rate limits](07-api-authentication-and-rate-limits.md)
- [Webhooks and event rules](09-webhooks-and-event-rules.md)
- [Settings reference: Remote MCP](../reference/09-integrations-automation-ai.md#remote-mcp)
