# Security controls overview

This page explains the controls that protect every request, starting with the CSRF token, and ends with the trust model of the Security module ([The Security module and its trust model](#the-security-module-and-its-trust-model)). Other controls have their own pages: [Sign-in and sessions](03-sign-in-and-sessions.md), [Permissions](02-permissions-who-can-do-what.md), [Portal and guest access](04-portal-and-guest-access.md), [API authentication and rate limits](07-api-authentication-and-rate-limits.md), [Encryption keys and the vault](05-encryption-keys-and-the-vault.md) and [Audit log and chain](06-audit-log-and-chain.md).

## In one minute

CSRF (cross-site request forgery) is an attack where a hostile web page makes your browser send a request to RivetMSP while you are signed in, so the request carries your session cookie. To stop it, RivetMSP gives each sign-in a secret random value, the CSRF token. Every form and button that changes data sends that token back with the request, and RivetMSP refuses the change if the token is missing or wrong. A hostile page cannot read the token, so it cannot make a valid request.

You never handle the token yourself. If you see "CSRF token verification failed. Try again, or log out to refresh your token.", your page is out of date or your session changed: reload, or sign out and in again.

The token protects browser sessions only. Programs that identify themselves with their own key (API, MCP, endpoint agents) and people who open a guest link have no session cookie to abuse, so they are not asked for it.

## How it works

![A flow chart: a token is made at sign-in, placed in forms, sent back with each change and compared with the session's token before the permission checks run](diagrams/d21-csrf-token.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | login.php (password sign-in for staff and for portal contacts); passkey_auth_complete.php; client/login_oidc.php and client/login_microsoft.php (single sign-on); includes/auth_check.php (remember-me restore); all use randomString(32) |
| 3 | includes/footer.php and includes/modal_footer.php (window.csrfToken); hidden csrf_token field in forms, for example includes/top_nav.php |
| 4 | js/app.js (editor uploads and AI reword requests send csrf_token); forms and links built by the page |
| 5 | functions.php, function validateCSRFToken (is_string and hash_equals against the session token) |
| 6 | functions.php, function validateCSRFToken (warning in the session, redirect to index.php, exit) |
| 7 | the same post handlers, for example agent/post/ticket.php, which call validateCSRFToken first and enforceUserPermission after (agent/kb_article_upload.php and agent/ticket_attachment_upload.php check permission first) |

</details>

### The same flow as text

1. **You:** Sign in (password, passkey, single sign-on or remember-me) → go to step 2.
2. **RivetMSP:** Make a new random token and keep it in your session (stored data) → go to step 3.
3. **RivetMSP:** Put the token in every form and in the page for scripts → go to step 4.
4. **Browser:** You click Save, Delete or another action; the token is sent back → go to step 5.
5. **RivetMSP:** Is a token sent, and does it match the session's token? (security check) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Refused: warning shown, nothing changed, back to the start page
7. **RivetMSP:** Check module permission and client access (in most handlers this runs after the token check; a few upload endpoints check permission first) (security check) → allowed: go to step 8.
8. **RivetMSP:** Make the change and write the activity log entry where the action logs one (security, configuration and money actions also go to the audit trail when auditing is on)

## Details

**Where the token is made.** A new 32-character random token is created each time a session is started: password sign-in (staff and portal contacts), passkey sign-in, single sign-on for portal contacts, and the session restored from a remember-me cookie. It is made only after the whole sign-in (password and second factor) succeeds, lives in the server-side session, and signing in again gives a new one. It is not rotated when permissions change, only at sign-in and remember-me restore (the session id is also regenerated at sign-in). Staff have no single sign-on path that makes a token in this build. Session cookies are HttpOnly, Secure on HTTPS, strict-mode and SameSite=Lax, which is a second layer against cross-site posts. See [Sign-in and sessions](03-sign-in-and-sessions.md).

**Where it is checked.** Each save handler calls the check itself; there is no single gate, and a few admin handlers (for example admin/post/settings_webhooks.php and agent_build_poll.php) use their own copy of the same comparison. It is called with the value from the form (POST) or, for links the page builds (delete, archive, export), from the address (GET). The check compares the sent value to the session value with a timing-safe comparison. The handlers that call it include the agent handlers (agent/post/*.php, agent/ajax.php), the admin handlers (admin/post/*.php, several admin settings pages), the portal (client/post.php) and shared handlers (post/misc.php, agent/user/post/profile.php). A failed check stops the request: a warning is stored and you are sent to a relative index.php page (which one depends on the area), and nothing is changed. A script that calls a handler other than the JSON endpoints below therefore gets a redirect to an HTML page, not a JSON error. In most handlers the permission and client-access checks run after it, in the same handler; a few upload endpoints check permission first ([Request lifecycle](01-architecture-and-request-lifecycle.md)).

**Variations, still token based.**
- Some JSON endpoints answer 403 with a message instead of redirecting: the lead pipeline drag and drop in agent/ajax.php ("Session expired, reload the page") and the portal's Stripe set-up call (client/post.php), which also accepts the token in an X-CSRF-Token header.
- The editor image upload (KB articles, shared by every rich-text editor) requires the token and also a same-origin check: a request that the browser says came from another site is refused ("Cross-site upload refused"). Same-site requests (for example from a sibling subdomain) are refused too. A request with neither Sec-Fetch-Site nor Origin passes this check but still needs the token. Here the permission check (Write on KB, support or client) runs before the token check.
- Sign out needs the token too. A bare link to the logout address shows a "Sign out?" confirmation page whose button posts the token, so a hostile image or link cannot sign you out. When the server itself ends your session (for example after a password change) it uses a one-time flag valid for 60 seconds instead.
- The sign-in form has no session yet, so it has no token. It uses a different guard: a sign-in post that the browser says came from another site (Sec-Fetch-Site, then Origin) is refused with a 403; requests the browser marks same-site (for example from a sibling subdomain) are refused as well. One "Login / Cross-site Refused" log entry is written per address (IPv6 per /64) per 10 minutes, and can be skipped when the limiter is unavailable. A client that sends neither header, such as a script, is allowed. That refusal does not count toward the address lockout.

**What is exempt, and why.**

| Entry point | Why no CSRF token | What protects it instead |
|---|---|---|
| Guest links (guest/) | There is no session; the long private link in the request is the key | The link itself; see [Portal and guest access](04-portal-and-guest-access.md) |
| API (api/v1) | Callers send a bearer token (Authorization header) or a legacy API key (X-Api-Key header preferred; a key in the URL or body still works but is deprecated); a browser does not attach these on its own | Key or token, per-resource permissions, rate limits; see [API authentication](07-api-authentication-and-rate-limits.md) |
| Remote MCP | Bearer calls with an OAuth token | Token scopes and the owner's permissions (the owner's client list is applied with no administrator bypass, stricter than the web app). Write tools are off by default and only queue proposals that a technician approves; a client-supplied idempotency key stops a repeated call queuing a duplicate; see [Remote MCP](08-remote-mcp.md) |
| Endpoint agent and device API | Each device sends its own device credential | The device token; see [Endpoint agent lifecycle](20-endpoint-agent-lifecycle.md) |

**Links carry the token.** Links the page builds for delete, archive, export and disconnect put the token in the address, so it can appear in browser history, server or proxy logs and the Referer header. Sign-out avoids this with a one-time flag.

**Limits.** The token is per session, not per form, so one token works for every change in that session until it ends. Pages and handlers that do not call the check are not covered by it; the code relies on each handler doing so, and the same-site cookie setting is the backstop. Not verified: a complete list of handlers that lack the check; the list above names the ones confirmed in code.

**Who can change it.** Nothing here is a setting: there is no switch to turn the token off. Session length is set in the Security settings ([Settings reference, Users, roles and security](../reference/04-users-roles-and-security.md#security-card)), and the task page is [Users, roles and security](../34-users-roles-security.md).

**What goes wrong.** A form left open past the session's end, a second tab signed in as someone else, or a stale page after signing in again sends an old token and gets the warning above. Reload the page. A proxy that strips the Sec-Fetch-Site and Origin headers does not break normal pages, which use the token, but can matter for the editor upload and sign-in checks.

## The Security module and its trust model

The Security module (Administration, Endpoint agent, Security module) connects each client to its own security tools: Wazuh today, ClamAV scans on the endpoint agent, and configuration management for a security tool's settings. Because it holds credentials for other systems and can change what runs on managed computers, it follows a fixed set of rules. The rules below are read from the code, not from a run against a real Wazuh manager or a real ClamAV computer.

**1. Everything is off until an administrator turns it on.** There are five switches and all five default to off: Security (`security_config`, the parent), Provider connections and findings (`security_providers`), Wazuh (`wazuh`), ClamAV (`clamav`) and Configuration management (`config_management`). A child switch has no effect while its parent is off. Wazuh and ClamAV need both Security and Provider connections and findings; Configuration management needs Security. Turning a parent off turns its children off in the same save, so a stored child switch never outlives its parent. The endpoint agent (RMM) module must be on as well. While a switch is off, its pages show a "switched off" notice, its scheduled work runs no query on a security table, and the actions refuse.

**2. Secrets are sealed and write-only.** A connection's secrets (for Wazuh, the Manager API password and the Indexer password) are sealed together in one encrypted envelope that is bound to the client and the provider, using the same key ring as the other encrypted settings ([Encryption keys and the vault](05-encryption-keys-and-the-vault.md)). They are never stored in clear, never returned by any read, and never written to the audit log: the log keeps only the names of the secrets and whether they were replaced. A page shows "set" and a Replace box, never the value. To remove a stored secret you tick its clear box. When the install has no usable key file, the module answers "not configured" for connections and Wazuh instead of storing a secret under a weaker key.

**3. TLS is always on.** Every Wazuh address (manager, Indexer, dashboard) must be an `https://` address without a user name or password in it. The connection verifies the certificate and the host name, never follows a redirect, caps the answer at 8 MiB, and has no setting that turns verification off. A pinned CA certificate (PEM) can replace the system store for that connection. A certificate that does not verify gives "TLS verification failed: the certificate is not trusted or does not match the host." Error messages never include the address's query, headers or body.

**4. The manager-address guard.** The manager address is checked before each call so that RivetMSP cannot be pointed at its own network by mistake or on purpose. The host must resolve only to public addresses, and the connection is pinned to the addresses that were checked, which stops DNS rebinding. Loopback, link-local (including the cloud metadata address), multicast and reserved ranges are refused even if listed. A manager on a private network is accepted only when that network is listed in the connection's "Internal networks the manager may live in (CIDR)" field. Only a super administrator can change that list: when anyone else saves the connection, the stored list is kept unchanged. A refused address gives "The Wazuh address is not allowed (https is required and the host must resolve to a permitted address)."

**5. The approval rule for configuration changes.** With Configuration management on, a published revision of a configuration profile is opened for approval according to its author's role:

| Author's role | Needs approval? | Who can approve |
|---|---|---|
| Super administrator (an administrator role) | No | not applicable |
| Technician (every other active staff account, including an unknown, inactive or archived one) | Yes | a super administrator or a manager. A technician cannot reach the pages that publish a revision, so this row applies to an existing revision only |
| Manager | Yes: only the super administrator role is exempt, and a role that is not exempt needs approval | a super administrator or another manager |

Nobody approves or rejects their own revision, whatever the rule says, and a decision is made once. RivetMSP has no separate manager role: a user counts as a manager only while the setting "RMM scripts level 3 users may approve" is on and the role has the Scripts permission at level 3 or higher. That setting is off by default, so by default only administrators can approve. Whether approval is required at all, and which roles approve, is configurable in Core per layer (a stricter rule for a client than for a device); a role whose own changes need approval cannot change that rule. An unapproved revision cannot be deployed.

**6. RivetCore decides every action, per client.** The Security pages decide nothing themselves. Each read and each write is a call into RivetCore as the signed-in user, and Core checks in this order: the switch, the right to view devices, the client scope (the user's allowed clients), and then the specific ability. The abilities and what RivetMSP grants for them:

| Ability | What it covers | Granted to |
|---|---|---|
| `security.view` | Read connections (never secrets), findings and device state | Endpoint agent permission at read or higher |
| `security.manage` | Create, change, test and delete a client's connection; change a finding's status; queue ClamAV scans and quarantine actions; Wazuh sync | Administrators, or endpoint agent permission at write or higher |
| `config.edit` | Author configuration drafts | Scripts permission at level 2 or higher |
| `config.approve` | Approve a published revision | Administrators; Scripts level 3 only while "level 3 users may approve" is on; never the author |
| `config.deploy` | Deploy an approved revision | Scripts permission at level 3 or higher |
| `wazuh.manager.edit` | Create Wazuh groups | Administrators only |

An ability Core does not know is denied. Client-portal contacts, disabled accounts and archived accounts hold none of them. Saving, testing or removing a connection needs an administrator on top of these checks. Connection creation, change and removal, and the approval steps, are written to the audit trail ([Audit log and chain](06-audit-log-and-chain.md)). A request that fails because the Security tables are missing answers "Security data is not available. Run Update Database" rather than an error page.

**Not verified:** no real Wazuh manager or ClamAV computer was available, so the connection test, sync, scan and the agent-side apply of configuration have been read in code only. The scheduled work is described in [Scheduled jobs and cron](19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job).

### Compliance status: how the backup check reaches its result

![Compliance status: how the backup check reaches its result](diagrams/compliance-backup-check.png)

#### The same flow as text

1. **You:** Open Compliance status → go to step 2.
2. **RivetMSP:** Run every automatic check, one after another → go to step 3.
3. **Database:** Read the newest successful run in the backup run log (stored data) → go to step 4.
4. **RivetMSP:** Is the log missing or unreadable? → yes: go to step 5; no: go to step 7.
5. **RivetMSP:** Show Needs attention: not available
6. **RivetMSP:** Can the web process read the newest run's file, and is it a plain zip, gzip or tar? (security check) → yes: go to step 9; no: go to step 10.
7. **RivetMSP:** Is there a successful backup on record? → no: go to step 8; yes: go to step 6.
8. **RivetMSP:** Show Fail: no successful backup
9. **RivetMSP:** Mark the backup as not encrypted → go to step 11.
10. **RivetMSP:** Keep the assumption that it is encrypted (also when the file is missing, unreadable or unrecognised) → go to step 11.
11. **RivetMSP:** Older than 14 days, or not encrypted? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Show Fail with the age and notes
13. **RivetMSP:** Older than 8 days, schedule off or no off-site copy? (security check) → yes: go to step 14; no: go to step 15.
14. **RivetMSP:** Show Needs attention with the notes
15. **RivetMSP:** Show Pass


## Related guides

- [Sign-in and sessions](03-sign-in-and-sessions.md): when a session and its token start and end.
- [Architecture and request lifecycle](01-architecture-and-request-lifecycle.md): where the check sits among the other gates.
- [Portal and guest access](04-portal-and-guest-access.md): the doors that do not use a session.
- [API authentication and rate limits](07-api-authentication-and-rate-limits.md) and [Remote MCP](08-remote-mcp.md).
- [Users, roles and security](../34-users-roles-security.md).
- [Scheduled jobs and cron](19-scheduled-jobs-and-cron.md#security-module-work-in-the-main-job): the Security module's scheduled work.
- [Endpoint agent overview](../25-endpoints-rmm-overview.md): where the Security module tab sits.
