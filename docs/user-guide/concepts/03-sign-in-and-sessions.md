# Sign-in and sessions

## In one minute

You sign in with an email and password. RivetMSP checks the request in layers before it looks at your password: how many failures this address has had, where the form came from, and how many attempts this network and this account have had. Password failures (wrong password, unknown account, wrong login key, portal off, a contact who signs in another way, and the account and network throttles) all show the same wrong-password message, so an outsider cannot tell which accounts exist. The cross-site refusal, the address lockout, the address limiter, the per-account-and-address limit and the malformed-post limit show their own messages (a 403 or a 429). A pending second step that waited too long shows "Your login session expired" or "Your MFA session expired" (401).

Staff can add a second step (an authenticator app code, or a single-use recovery code) or sign in with a passkey. Client contacts sign in with a password or single sign-on and have no second step.

Once you are in, a session keeps you signed in until you have been idle too long, or until it reaches its maximum length (unless a valid remember-me cookie starts a new one). Changing your password ends your other sessions. Each signed-in browser is one row in a database table called `user_sessions`, which feeds the Active sessions list on your Account, Security page.

## How it works

![A flow chart of a password sign-in: address lockout, form origin check, throttling, login key and password check, role choice, second step for staff or portal check for contacts, then a new session](diagrams/d03-sign-in.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | login.php, top of file, before the POST handler (runs on every request, GET included); includes/redis_guards.php, functions rivetFailPeek, rivetFailClaim, rivetLogCountByIpKey |
| 3 | login.php, the cross-site check inside the POST handler (Sec-Fetch-Site, then Origin) |
| 4 | login.php, step 1 (credentials); includes/redis_guards.php, functions rivetLoginThrottle, rivetAuthFailReserve, rivetIp48Add, rivetTrustHas |
| 5 | login.php (uniform refusal text `$login_refusal_html`); includes/redis_guards.php, functions rivetLoginFailFloor, rivetLoginRefusalFloor, rivetLoginFailFinish |
| 6 | login.php (login key test before password_verify; fixed hash budget) |
| 7 | login.php, role choice step (pending_dual_login, pendingExpired with 120 seconds) |
| 8, 9 | login.php, agent flow; plugins/totp/totp.php, verifyOnce; includes/security_policy.php, secSecondFactorReserve, secRecoveryCodeConsume, secRememberMeMaySkipMfa |
| 10 | login.php (rivetTrustSet, session_regenerate_id); includes/security_sessions.php, secSessionStart |
| 11, 12 | includes/security_policy.php, secMfaEnforcementState and secMfaGate |
| 14, 15 | login.php, client flow; includes/security_sessions.php, secPortalSessionBegin and secPortalSessionAlive |

</details>

### The same flow as text

This is the path of the sign-in page (login.php) for a password sign-in.

1. **You:** Type your email and password on the sign-in page → go to step 2.
2. **RivetMSP:** 15 failed sign-ins from this address in 10 minutes? (checked on every request to the page, posts or not) (security check) → yes: go to step 5; no: go to step 3.
3. **RivetMSP:** Did the browser label the form as from another site? (security check) → yes: go to step 5; no: go to step 4.
4. **Redis:** Too many attempts from this address (any device), or from this network or this account (unless the device is trusted)? (security check) → yes: go to step 5; no: go to step 6.
5. **RivetMSP:** Refused: nothing is signed in. Wrong credentials and account or network throttles all show the same message; the lockout, cross-site and address-limit refusals show their own
6. **Database:** Login key right (staff only) and password right? (security check) → no: go to step 5; yes: go to step 7.
7. **RivetMSP:** Staff login or client portal login? (a dual email chooses within 2 minutes) → staff: go to step 8; client: go to step 14.
8. **RivetMSP:** Authenticator set up: code or recovery code right, or valid remember-me cookie (after the right password)? (security check) → no: go to step 9; yes, or no authenticator: go to step 10.
9. **RivetMSP:** Wrong code: try again. 5 attempts in a row less than 5 minutes apart lock the code check for 5 minutes. An unreadable authenticator seed is refused (403)
10. **Database:** New session id, CSRF token and Active sessions row; idle and maximum-length clocks start (stored data) → go to step 11.
11. **RivetMSP:** Two-factor required, not set up and grace period over? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Only your Account pages open; you are sent to two-factor set-up
13. **RivetMSP:** You land on your start page
14. **RivetMSP:** Portal switched on and this contact signs in with a local password? (security check) → no: go to step 5; yes: go to step 15.
15. **RivetMSP:** Portal session: 8 hours idle, 24 hours in all, no second step

*Note: Passkeys (staff only) and single sign-on (portal only) skip this form and use their own pages.*

## Details

### The layers of protection

| Layer | What it does | Number |
|---|---|---|
| Address lockout | Runs first, on every request to the sign-in page, posts or not. Counts failed password, failed code (MFA Failed) and failed client portal sign-in rows per address in the activity log; a portal refusal such as portal off or wrong method counts too. At 15 in 10 minutes every request from that address gets a 429 "blocked" page, even a cross-site post, and the page replaces the sign-in form. For IPv6 the count is per /64. | 15 per 10 minutes |
| Form origin | A POST that the browser labels as from another site or another subdomain (Sec-Fetch-Site not same-origin or none, or an Origin that is not this host) is refused with a 403 and its own message. A request that sends neither header is not checked. It is not counted as a failed sign-in, so a hostile page cannot lock you out. | n/a |
| Address limiter | Counts attempts that did not end in a sign-in, per address (IPv6: /64). A successful sign-in gives its attempt back. Shows its own 429 message. | 30 per 5 minutes |
| Per account and address | Attempts against one account from one address. Shows the 429 message too, except while the IPv6 /48 is over its limit, when it shows the wrong-password message. | 10 per 5 minutes |
| Per account and network | Attempts against one account from one IPv4 address or one IPv6 /48. Answered with the wrong-password message. A trusted device is let past it. | 20 per 5 minutes (2 x the per-address limit) |
| Per account | Attempts against one account from anywhere. One network adds at most 5 to this count, so it takes several networks to reach it. | 40 per 10 minutes |
| Network (IPv6 only) | Sign-in attempts from one IPv6 /48 that did not end in a successful sign-in (a success gives its count back). Over 100 in 5 minutes, sign-in from devices the account has not used before is paused. IPv4 addresses are not counted in this layer. | over 100 per 5 minutes |
| Slow failures | A failed password check (unknown account, wrong password, portal off, wrong sign-in method) is padded to at least about one second. Refusals that never reach a password check (lockout, cross-site, malformed post) and the 429 rate-limit answers (address limiter, per account and address) answer at once. Account and network throttle refusals look like wrong passwords, so they are padded the same way (the floor lets up to 8 at once per /48). | about 1 second |
| Malformed posts | Posts where the email or password is an array rather than text have their own limit, per address. A missing or empty field gets the normal wrong-password answer. | 60 per 5 minutes |

A **trusted device** is either a valid "Stay signed in" cookie (checked in the database, lasts the Remember Me Expire days) or an address (IPv6: /64) that completed a sign-in to that account before (a marker kept in Redis for 30 days). A passkey sign-in does not create a trusted-device marker; only a complete password sign-in (and a local portal sign-in) does. A trusted device is let past the account-wide and network layers, so an attacker who fills those limits cannot keep the owner out. A wider marker covers the whole /48 and exempts only the network layer. A password change, a second-factor reset or disabling the account clears the markers.

The network and account-wide layers answer with the wrong-password message, and the delay matches. The address limiter (30 per 5 minutes) and the per-account-and-address limit (10 per 5 minutes) show "Too many sign-in attempts. Please wait a few minutes" with a 429. The activity log records one **Throttled** row per address and account per 5 minutes, **Network Throttled** once per network trip, and **Account Throttled** (with an email to the owner, at most once an hour) when the account or network layer refused a known account.

**Redis.** The throttle counters, the trusted-device markers and the 15-in-10-minutes cache need Redis. Without Redis the counters count nothing and let requests through. The lockout still works because it also reads the activity log, but it scans on every request. With Redis on, the count is cached and re-read at most once every 5 seconds per address, and a found lockout is remembered for a minute, so a lockout can lag by a few seconds.

### Second step for staff

- **Authenticator app (TOTP).** A six-digit code, accepted within one 30-second step either side. The last accepted time step is stored in a small file per authenticator (under `uploads/totp_replay`, or the system temp folder). A code is refused if its time step is not newer than that one; if neither is writable, every code is refused, so keep the uploads folder writable.
- **Attempts.** Five code attempts in a row with less than 5 minutes between them lock the account's code check until 5 minutes after the fifth attempt. A correct code resets the count. A wrong code also emails the account owner (when mail is set up) and is logged as Login / MFA Failed, which counts toward the address lockout. A stored authenticator seed that cannot be read is refused with a 403 ("Your two-factor setup could not be read. Ask an administrator to reset it."); the account cannot sign in until an administrator resets it. The code counter (5 per 5 minutes, stored in the database) is shared with the mobile app sign-in. The password re-check on security changes has its own counter when Redis is on, and uses this one only without Redis. A pending sign-in also expires 120 seconds after the password step and dies after 5 wrong codes.
- **Recovery codes.** Ten single-use codes of ten characters, shown once. Each is stored only as a hash. Using one logs the sign-in and emails the owner (when mail is set up). The email states how many codes are left. On screen the count is shown only when 3 or fewer are left.
- **Who must have it.** The policy **Who must use two-factor** (nobody, administrators or all agents) and the per-user **Force MFA on next login** flag. The policy has a grace period (7 days by default, counted from the later of the date the policy was switched on and the date the account was created). The per-user flag has none. The grace period is 0 to 90 days. After it, only the Account pages open, and you are sent to the two-factor set-up page. Staff who sign in through an identity provider are exempt. Only an authenticator app counts as enrolled; a passkey does not satisfy the policy.
- **Remember-me.** The tick is labelled **Stay signed in** on the password form and **Remember Me** on the code form. It is offered and honoured for staff only; the portal never sets the cookie. It sets a cookie for **2FA Remember Me Expire** days (3 by default). While the cookie is valid, after the correct password is entered on the sign-in form it can skip the code, and a new session is started silently from it (after idle timeout, maximum length or a browser restart) with no password and no code. Both are refused for a user who has an authenticator and may not skip: never for an administrator or a user with any vault access unless **Allow remember-me to skip two-factor** is on. A user without an authenticator can be restored with no second step. When the cookie restores a session it is rotated and the expiry stays at the first issue date; using it only to skip the code does not rotate it. Replaying an already-rotated cookie from another client after a 10-second grace window revokes all of the account's remember-me cookies and sessions; replaying a cookie that a recovery replaced revokes only that device's chain.

### Passkeys

A passkey is a staff-only sign-in on its own page, with no email or password. The device must confirm who you are (PIN or biometric); presence alone is refused. If the device reports a signature counter, it must increase on each sign-in, which catches a cloned key; devices that keep no counter (always 0) are accepted. A passkey sign-in has no separate second step. Adding or removing a passkey needs your current password. A password change, an administrator password reset and **Sign out everywhere** delete all of the account's passkeys. Passkey sign-in has no throttle and is not blocked by the address lockout, so a locked-out address can still try passkeys. It is also not protected by **Require a login key**. Any failure while verifying the assertion (bad signature, user verification missing, counter not increasing, wrong challenge or origin) is logged as a failed sign-in and counts toward the lockout. Unknown passkey, inactive account, missing challenge and missing user handle are not logged.

### Sessions

| Item | Value | Where to change it |
|---|---|---|
| Idle timeout (staff) | 480 minutes (8 hours); 5 to 129600 | [Idle timeout](../reference/04-users-roles-and-security.md#idle-timeout) |
| Maximum length (staff) | 10080 minutes (7 days); 60 to 129600 | [Maximum session length](../reference/04-users-roles-and-security.md#maximum-session-length) |
| Remember-me | 3 days | **2FA Remember Me Expire** in the [Security card](../reference/04-users-roles-and-security.md#security-card) |
| Portal idle and maximum | 8 hours and 24 hours | Not a setting |
| Password reset link (portal) | 1 hour | Not a setting |

- Each staff session is one row in the **Active sessions** list on Account, Security. You can sign out one session or all. A revoked session ends on its next request.
- Background requests (live updates, polling) do not reset the idle timer, so a tab left open still times out.
- An ended session shows a notice on the sign-in page: inactivity, maximum length or "signed out from another place".
- Changing a password deletes the account's remember-me cookies and ends its other sessions. A user who is archived or disabled loses the session on the next request.
- The session cookie lasts as long as the maximum session length. Active sessions lists only rows seen within the idle window, and lowering the maximum length does not shorten rows already there.
- Staff pages also send a small background ping (keepalive) every 8 minutes, when a hidden tab is shown again and when the network returns. It only keeps the session file on the server from being cleaned up. It does not count as activity, so the idle timeout still runs, and it starts no session for a caller who has no valid session cookie.
- Session cookies are HttpOnly and SameSite Lax, and Secure whenever HTTPS-only mode is on (the default). Signing out needs the session's own token, so a link on another site cannot sign you out.
- Ended session rows and expired remember-me cookies are purged by the housekeeping job in `cron/cron.php`; without the cron job they are never removed. Session rows: live rows quiet for 30 days, revoked rows after 100 days.

### The `user_sessions` table

RivetMSP keeps one row in the database table `user_sessions` for each signed-in staff browser. The row is what the **Active sessions** list shows and what makes a revoke take effect. Client portal sessions do not use this table (see below).

| Column | What it holds |
|---|---|
| `session_row_id` | The row number. The **Sign out** button on the list sends this number. |
| `session_user_id` | The staff account the row belongs to. |
| `session_hash` | A SHA-256 hash of the browser's session id (unique). The raw session id is never stored. |
| `session_ip` | The address seen at sign-in (first 64 characters). Shown in the list. |
| `session_user_agent` | The browser's identification text (first 255 characters). The list turns it into a browser and operating system name. |
| `session_created_at` | When the row was made, which is when the session began. |
| `session_last_seen_at` | The last time the row was refreshed. |
| `session_revoked_at` | Empty while the session is live. Set when it ends for any reason. |
| `session_revoked_reason` | Why it ended (up to 40 characters). See the table below. |

How a row lives:

1. A password sign-in or a remember-me restore starts a new session, which makes a new row. The browser's session carries the row number from then on.
2. On each request RivetMSP looks the row up. If it is marked revoked, the session is emptied and the sign-in page shows "This session was signed out from another place." If a session had a row and the row is gone (purged) or belongs to another account, the session is also ended rather than given a new row.
3. The session id is changed from time to time (for example at sign-in); the row follows it by updating the stored hash.
4. `session_last_seen_at` is refreshed at most once a minute, and not by background requests such as live updates and polling.
5. Ending a session keeps the row and fills in the two revoked columns. The row is deleted later by housekeeping.

Reasons recorded in `session_revoked_reason`:

| Reason | When it is written |
|---|---|
| `signed_out` | You used **Sign out** on this browser. |
| `revoked_by_user` | You used **Sign out** next to another session in the list. You cannot revoke the browser you are using this way. |
| `sign_out_everywhere` | You used **Sign out everywhere**. |
| `password_changed` | A password change, or any action that clears an account's sessions the same way (see below). |
| `remember_me_reuse` | A remember-me cookie that was already used was presented again, which revokes the affected sessions (see [Second step for staff](#second-step-for-staff)). |
| `idle`, `absolute`, `revoked` | A session ended by the idle timeout, the maximum length, or because its row was revoked. Written only when the row is not already revoked. |

What the list shows: only rows that are not revoked, last seen within the idle timeout, and created within the longer of the idle timeout and the maximum session length. Newest activity first. The row for the browser you are using is marked **This browser**. An ended or expired session therefore drops off the list, but its row stays in the table until housekeeping removes it.

What a password change revokes: the account's remember-me cookies (all deleted), its trusted-device markers, all its passkeys, and every live `user_sessions` row with the reason `password_changed`. When you change your own password on Account, Security, this browser is signed out too. When an administrator changes their own password, their current browser is kept. When an administrator sets or resets another person's password, all of that person's sessions end. Archiving, disabling and restoring an account clear sessions and remember-me cookies the same way. **Sign out everywhere** ends every session row (reason `sign_out_everywhere`), deletes the account's remember-me cookies, mobile API tokens and passkeys, and signs this browser out. It does not clear the trusted-device markers (a password change does). A password change you make yourself on Account, Security also deletes your mobile API tokens (a password change through the API or by an administrator does not). Changing a password through the API also clears sessions this way.

Client portal sessions are separate: they hold no row in `user_sessions`. Each portal account has a session version number; a password or email or sign-in method change raises it, and any portal session started under an older number is refused.

Settings that change this: [Idle timeout](../reference/04-users-roles-and-security.md#idle-timeout) and [Maximum session length](../reference/04-users-roles-and-security.md#maximum-session-length). Lowering the maximum length does not shorten rows already there. The row cleanup times are fixed, not settings.

### Other sign-in facts

- **Login key.** With **Require a login key** on, a staff password is not even checked unless the page address carries the right key, so a wrong key looks like an unknown account. Portal contacts and passkey sign-in are not affected. See [Login key](../reference/04-users-roles-and-security.md#login-key).
- **New-device email.** A staff sign-in from an address and browser never seen before for that account sends an email when mail is set up.
- **Password storage.** Argon2id, or bcrypt when PHP lacks Argon2id. Staff hashes are upgraded at the next sign-in; portal hashes are not rehashed at sign-in.
- **Dual role.** One email that is both a staff login and a portal contact asks you to choose; the choice must be made within 2 minutes.

### What can go wrong

| Symptom | Likely cause |
|---|---|
| "Incorrect username or password" with the right password | The portal is off for a contact, the contact signs in another way, a throttle layer applies to a new device, or the login key is missing. Wait a few minutes. |
| "Your IP address has been blocked" | 15 failures in 10 minutes from that address. It clears when the window passes. |
| "Too many two-factor attempts" | 5 wrong codes in 5 minutes. Wait, then sign in again. |
| Sent to the set-up page, only Account pages open | Two-factor is required, not set up and past grace. |
| Signed out unexpectedly | Idle timeout, maximum length, password change or revoke. |

## Related guides

- [Getting started](../01-getting-started.md): the sign-in page, account menu and your own security settings.
- [Users, roles and security](../34-users-roles-security.md): the Security card and Sign-in policy card.
- [Settings reference, Users, roles and security](../reference/04-users-roles-and-security.md#security): every setting with its default.
- [Portal and guest access](04-portal-and-guest-access.md): contacts and link-based access.
- [Permissions](02-permissions-who-can-do-what.md): what a signed-in person may do.
