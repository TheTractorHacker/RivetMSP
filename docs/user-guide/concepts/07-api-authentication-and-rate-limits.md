# API sign-in and rate limits

## In one minute

The RivetMSP API is how scripts, integrations and the Android app talk to your install. Every call must prove who it is. There are two ways: a **token** that belongs to one technician (made by signing in), or an **API key** that an administrator creates for a program.

The API also counts requests. If one key, token or network address sends too many, RivetMSP answers "429 Rate limit exceeded" and says how many seconds to wait. The default is 120 requests a minute for each key or token, and three times that for each network address.

The counting is done in Redis. Without Redis the request limits switch themselves off (calls still work), but the sign-in call stops working for everyone. That is deliberate: it stops someone from switching off the password-guessing protection by knocking Redis over.

## How it works

![A flow chart of an API call: sign-in checks for a token, credential checks for a token or key, the read-only check, the request limits and the permission check](diagrams/d06-api-auth-and-rate-limits.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | api/v1/index.php, the "auth" block; api/v1/includes/api_ratelimit.php, function api_rate_limit_hit (fail-closed option) |
| 4 | api/v1/auth.php, password login; includes/redis_guards.php, functions rivetAuthFailReserve and rivetIp48Add |
| 5, 6, 7 | api/v1/auth.php (requires_2fa branch, password_verify, secSecondFactorReserve, secMfaEnforcementState, token insert); includes/security_policy.php |
| 8 | api/v1/index.php, Bearer and X-Api-Key parsing |
| 9 | api/v1/index.php (api_tokens lookup by SHA-256, 90-day idle delete) |
| 10 | api/v1/index.php (api_keys lookup, failed-key counter with rivetFailAdd, 20 per 300 seconds) |
| 11 | api/v1/index.php (read-only key check before routing) |
| 12 | api/v1/includes/api_ratelimit.php, functions api_configured_limit and api_enforce_rate_limit; api/v1/index.php (stream exemption) |
| 13 | api/v1/includes/api_permissions.php, functions api_module_permission_ok, api_client_scope_sql, api_client_scope_ok |
| 15, 16 | api/v1/index.php and api/v1/includes/api_ratelimit.php (status codes and Retry-After) |

</details>

### The same flow as text

1. **You:** Send a request to /api/v1 (script, integration or the mobile app) → go to step 2.
2. **RivetMSP:** Is it the sign-in call (POST /auth)? → yes: go to step 3; no: go to step 8.
3. **Redis:** More than 30 sign-in calls a minute from this address, or Redis not running? (security check) → yes: go to step 16; no: go to step 4.
4. **Redis:** Too many wrong passwords: 5 per address and account in 5 minutes, 40 per account in 10? (security check) → yes: go to step 15; no: go to step 5.
5. **Database:** Password right, and the authenticator code right if two-factor is set up and a code was sent, two-factor rule met? (security check) → no: go to step 15; yes, code accepted or not needed: go to step 7; no code sent: go to step 6.
6. **RivetMSP:** Right password, two-factor set up, no code sent: answer 200 with requires_2fa true and no token. Send the same request again with totp_code (6-digit code or recovery code)
7. **RivetMSP:** A token is returned; only its hash is stored
8. **RivetMSP:** Which credential came with the request? → Bearer token: go to step 9; X-Api-Key: go to step 10; none: go to step 15.
9. **Database:** Token known, owner an active staff user, token used in the last 90 days? (security check) → yes: go to step 12; no: go to step 15.
10. **Database:** Key known and not expired? (wrong values are counted: 20 per 5 minutes per address) (security check) → yes: go to step 11; no: go to step 15.
11. **RivetMSP:** Read-only key trying to change something? (security check) → yes: go to step 15; no: go to step 12.
12. **Redis:** Over the per-key limit (default 120 a minute) or per-address limit (three times that)? (security check) → yes: go to step 16; no: go to step 13.
13. **Database:** Does the person's role and client access allow this resource? (security check) → no: go to step 15; yes: go to step 14.
14. **RivetMSP:** The request is answered with JSON
15. **RivetMSP:** Refused: 401, 403 or 429 with a short error message (also for a read-only key on any POST, public ones included)
16. **RivetMSP:** Refused: 429 with a Retry-After header (seconds to wait)

*Note: Public pages (docs, openapi, branding, csat, crash reports) need no credential when none is sent, and have their own per-address limits. A wrong or expired `X-Api-Key` sent to `/csat` or `/crash-reports` is counted and answered 401, and a read-only key is blocked on public POST routes because the read-only check runs first. Agent and RivetPanel device calls use device credentials.*

## Details

### The two credentials

| | Token (Bearer) | API key (X-Api-Key) |
|---|---|---|
| Made by | `POST /api/v1/auth` with a technician's email or user name and password (or a passkey) | An administrator, under **API Keys** |
| Acts as | The person who signed in, with that person's role and client access | The lowest-numbered active staff user, whatever that account's role is. The key has no identity of its own |
| Stored as | Only a SHA-256 hash of the 64-character token | Only a SHA-256 hash of the key |
| Ends | `DELETE /api/v1/auth`, **Revoke** under Mobile App Tokens, or 90 days without use (the next call deletes it and answers 401) | Its expiry date, or **Revoke** |
| Limits | The person's permissions | Client access (all, or one client) and Read Only or Read & Write |
| Refused on | Nothing extra | `/me` and `/credentials` |

A right password on an account with two-factor and no `totp_code` answers HTTP 200 `{"requires_2fa": true}` and issues no token; send the same request again with `totp_code`, a 6-digit code or a recovery code (`xxxxx-xxxxx`).

Only active, non-archived staff accounts can hold tokens. A key can also be sent as `?api_key=` or, on POST requests only, in the body (read only when no `X-Api-Key` header or `?api_key=` is present; a valid Bearer token suppresses key handling entirely); the server then adds a `Deprecation: true` header, because addresses and bodies end up in logs. Prefer the header.

A key that is not read-only can do everything its stand-in user's role allows, so keep that account long-lived and on purpose. Keys are created with at least 32 characters and at least 12 different characters. Creating a key asks for a credential decryption password and the key stores its own encrypted copy. Because the key acts as user #1, creating one is a security-sensitive act. **Revoke** only sets the expiry to now; **Delete** removes the row.

### Rate limits

Each row is a separate counter. A counter that fills answers 429 with a `Retry-After` header (seconds).

| Counter | Limit | Window | Without Redis |
|---|---|---|---|
| One key or token | The **Requests per minute, per key** setting: default 120, 0 = off, maximum 100000 | 60 seconds | Allowed |
| One network address (all callers on it) | Three times the setting above | 60 seconds | Allowed |
| `POST /auth` and `GET /auth`, per address (IPv6: the /64) | 30 calls | 60 seconds | Refused (`DELETE /auth` is allowed) |
| `GET /auth` (passkey challenge), per address | 10 calls | 60 seconds | Refused |
| Wrong API key values, per address (IPv6: the /48) | 20 wrong values, then 429 with `Retry-After: 300` | 5 minutes | Counted in memory on the web server when it can (APCu); otherwise not counted |
| Wrong password, one account from one address | 5 attempts, then 429 "Try again in 5 minutes" | 5 minutes | Not counted |
| Wrong password, one account from anywhere | 40 attempts (one address adds at most 3 to it) | 10 minutes | Not counted |
| Failed sign-ins from one network | More than 60 in 5 minutes pauses sign-in from devices not seen before | 5 minutes | Not counted |
| Authenticator code, one account (any address; shared with web two-factor and re-authentication) | 5 attempts | 5 minutes | Kept in the database, so it still works |
| `GET /docs`, `GET /openapi`, `GET /branding`, per address | 60 calls | 60 seconds | Allowed |
| `POST /crash-reports`, per address | 20 calls | 5 minutes | Allowed |
| `GET /csat`, per address | 60 calls | 5 minutes | Allowed |
| Changing your password, email or device key through `/me`, per person | 10 tries, `Retry-After: 600`. A database check also locks after 5 "Password Change Denied" log rows (5 "Step-up Key Enrol Denied" rows for device keys) in 10 minutes | 10 minutes | Redis part allowed; the database check still applies |
| Remote MCP calls | See [Remote MCP](08-remote-mcp.md) | | |

Notes:

- The window is fixed, not sliding: the count starts at the first request and resets when the window ends.
- The key and address limits are checked in that order. A caller over the key limit is told so even if the address limit is also full.
- After 10 failed attempts in 5 minutes from one IPv4 address or IPv6 /48 for a single account, that bucket refuses at once with a plain 401 "Invalid credentials" (trusted devices bypass it). A successful sign-in sets a trusted-address marker for 30 days that skips the /48 and per-identity caps; a password change clears the markers.
- The account-wide password limit and the network limit answer a plain 401 "Invalid credentials", not 429, so an outsider cannot tell that an account exists or is under attack. Only the per-address password limit answers 429.
- The two live-update streams (`/notifications/stream` and a ticket's chat with `?stream=1`) are not counted against the key limit.
- A hit on the key or address limit writes one `api.rate_limited` audit event per key (or address) per minute.
- The built-in endpoint agent and RivetPanel use device credentials and their own limits, described in [Endpoint agent](../25-endpoints-rmm-overview.md).

**The stale "300" figure.** The older `docs/API.md` file and the public reference page at `/api/v1/docs` still say "300 requests per 60 seconds per caller". That is out of date. The code uses the setting (default 120 a minute) and a per-address limit of three times it. The administrator's API Docs page prints the real number.

### What needs Redis

| Needs Redis | What happens without it |
|---|---|
| Request limits per key and per address | The API keeps working with no limit |
| `POST /auth` and the passkey challenge | Answer 429 "Rate limit exceeded" with `Retry-After: 60`: nobody can get a token, including the mobile app. Existing tokens keep working |
| Password-guess counters and the trusted-network markers | Not counted; only the 5-codes-in-5-minutes counter (database) still protects the second step |
| Live notification stream (`/notifications/stream`) | Sends one error event ("Live notifications unavailable") and closes. A stream also closes itself after 60 seconds, and clients reconnect |

Set Redis up under **Maintenance** → **Redis** ([Redis settings](../reference/10-operations-and-maintenance.md)). The first thing to check when sign-in answers 429 for everyone is that Redis is running.

### Settings that change this

| Setting | Where | Effect |
|---|---|---|
| **Requests per minute, per key** | Administration → **API Keys** ([reference](../reference/04-users-roles-and-security.md#api-rate-limit)) | The per-key limit. The per-address limit follows it. 0 turns both off (the sign-in and public-page limits stay) |
| API key **Permission**, **Client Access**, **Expiration Date** | **New API Key** ([reference](../reference/04-users-roles-and-security.md#api-key-permission-client-access-and-expiry)) | What a key may do and until when |
| Two-factor policy | Users, roles and security ([guide](../34-users-roles-security.md)) | An account that must use two-factor but has not set it up (and is past its grace period) gets no token: 403 |

Only administrators can change these. The task page for keys and the mobile app is [API, API keys and the mobile app](../31-api-and-mobile.md).

### The mobile app and live updates

The Android app uses the same sign-in and the same limits. It registers a push-notification token with `PUT /me` (`fcm_token`, stored against its API token) and receives live events over the notification stream. Push messages need a Firebase service-account file on the server; the app and Firebase were not verified here. Naming note: the `panel_*` endpoints are for RivetPanel devices, not the mobile app.

A passkey sign-in (`GET /auth` for a challenge, then `POST /auth`) goes through the 30-a-minute and 10-a-minute address limits and signature checks. In the code read for this page it does not apply the password-guess counters or the two-factor policy check that the password route applies.

### What can go wrong

| Symptom | Likely cause |
|---|---|
| 429 on `/auth` for everyone, `Retry-After: 60` | Redis is down or unreachable |
| 429 "Too many failed attempts. Try again in 5 minutes." | 5 wrong passwords for that account from that address, or 5 wrong authenticator codes for that account from anywhere, within 5 minutes |
| 401 "Invalid credentials" with the right password | The account-wide or network limit is active for this device; wait a few minutes |
| 401 "Session expired. Please log in again." | The token was unused for 90 days |
| 401 "Unauthorized" with a key | Wrong, expired or revoked key (all look the same). After 20 wrong values in 5 minutes the address gets 429 |
| 403 "This API key is read-only" | A Read Only key sent a change |
| 429 "Rate limit exceeded" on normal use | The per-key limit is too low for the integration, or several integrations share one address (three times the setting) |

## Related guides

- [API, API keys and the mobile app](../31-api-and-mobile.md): step-by-step calls with `curl`.
- [Sign-in and sessions](03-sign-in-and-sessions.md): the same layers for the web sign-in.
- [Remote MCP](08-remote-mcp.md)
- [Webhooks and event rules](09-webhooks-and-event-rules.md): push events out instead of polling.
- [Users, roles and security](../34-users-roles-security.md)
- [Settings reference: Users, roles and security](../reference/04-users-roles-and-security.md#api-keys)
