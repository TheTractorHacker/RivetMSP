# Encryption keys and the vault

## In one minute

RivetMSP stores secrets such as mail passwords, API keys, webhook secrets and two-factor seeds in the database, but never in readable form. Each one is sealed with a key. The keys live in a key file outside the web folder, with the older key from `config.php` still in use alongside it. The database alone is therefore not enough to read a secret.

The credential vault (the logins you keep for clients) works differently. Each technician has their own copy of the vault key, locked with their own password. It is unlocked when they sign in and kept for that session only. A reveal or copy of a password asks for the password again after a short time, is limited in number, and is logged.

If the key file or the `config.php` key is lost, the secrets sealed with it cannot be read, and no one can recover them for you. Keep an offline copy. The steps are in [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md).

## How it works

![A flow chart of storing and reading a secret: a usable key is required, the value is sealed with the active key and key id, and on reading a missing key or a failed seal gives an empty value](diagrams/d04-encryption-keys.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | src/Crypto/SettingsCrypto.php, function v3Enabled (config flag if set, else true when a key file is the key source, including a key file in an error state); src/Crypto/KeyState.php, function fromFile |
| 3, 6 | src/Crypto/SettingsCrypto.php, functions encrypt and seal (refuses when the key state has an error or no active key); src/Crypto/KeyStore.php; vendor/rivet/rivet-core/src/Crypto/Envelope.php (format v3:kid:base64) |
| 4, 7 | src/Crypto/SettingsCrypto.php, function legacyEncrypt (refuses when the config.php key is missing) |
| 8 | functions.php, function encryptSetting |
| 10, 11 | src/Crypto/SettingsCrypto.php, functions decrypt and report (returns an empty string; logged once per exception class and value format per request) |
| 12 | src/Crypto/SettingsCrypto.php, function decrypt (the persist callback); functions.php, function decryptSetting |

</details>

### The same flow as text

1. **You:** Save a secret, for example a mail password or an API key → go to step 2.
2. **RivetMSP:** Is the v3 stage on? (the config.php flag if set, otherwise a key file is present) → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Does the key file hold a usable active key? (security check) → no: go to step 5; yes: go to step 6.
4. **RivetMSP:** Is the config.php key present? (security check) → no: go to step 5; yes: go to step 7.
5. **RivetMSP:** Refuse to save: a secret is never stored in cleartext
6. **RivetMSP:** Seal as v3:<key id>: with AES-256-GCM under the active key; the authenticated context is the purpose plus a name (security check) → go to step 8.
7. **RivetMSP:** Seal in the older ENC2 form under the config.php key → go to step 8.
8. **Database:** Store the sealed value (stored data) → go to step 9.
9. **RivetMSP:** Later, a page or job needs the secret → go to step 10.
10. **RivetMSP:** Is the key id in the key file, and does the seal verify? (security check) → no: go to step 11; yes: go to step 12.
11. **RivetMSP:** The value reads as empty; one error per kind of failure is logged per request
12. **RivetMSP:** Use the secret. Where the caller supports it, an old-format value is saved back as v3

The next picture shows what happens when someone shows or copies a vault password.

![A flow chart of revealing a vault password: CSRF, credential access, client access, password step-up, reveal limit, vault key present, then decrypt and log](diagrams/d04c-vault-reveal.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 16 | agent/credential_reveal.php (405 when not a POST, 403 on a bad CSRF token); includes/vault_reveal.php, function vaultReveal (400, 401, 403, 404, 429 and the 409 cases) |
| 3, 4 | includes/vault_reveal.php, functions vaultReveal and vaultUserCanAccessClient |
| 5, 6 | includes/vault_reveal.php, functions vaultStepUpDue and vaultReveal; includes/security_policy.php, function secReauthPasswordResult |
| 7, 8 | includes/vault_reveal.php, functions vaultRevealCount and vaultNotifyRateLimited (the Reveal Limit line and notification only when none exists in the last 10 minutes) |
| 9 to 13 | includes/vault_reveal.php, vaultReveal (409 vault_locked, 409 decrypt_failed); functions.php, function decryptCredentialEntry (null means locked) |
| 14 | includes/vault_reveal.php, vaultReveal (logAction "Credential" Reveal or Copy, always); src/Core/CoreBridge.php, function recordAction (returns early unless core.audit.enabled is on) |

</details>

### The same flow as text

1. **You:** Select the eye or copy button on a credential → go to step 2.
2. **RivetMSP:** Is the request a POST with a valid CSRF token? (security check) → yes: go to step 3; no: go to step 16.
3. **RivetMSP:** Do you have Credential access (or Admin Access)? (security check) → yes: go to step 4; no: go to step 16.
4. **RivetMSP:** Is the client allowed for you? (admins always; no client list means all) (security check) → yes: go to step 5; no: go to step 16.
5. **RivetMSP:** Was your password typed within the step-up time? (local-password accounts only) (security check) → yes: go to step 7; no: go to step 6.
6. **You:** Type your password again; 5 wrong tries lock the step-up for 5 minutes (security check) → right: go to step 7.
7. **RivetMSP:** Are you under the reveal limit for the last 10 minutes? (security check) → yes: go to step 9; no: go to step 8.
8. **RivetMSP:** Blocked with 429. The first block in a 10-minute window is logged as 'Reveal Limit' and active administrators are notified; further blocked tries in that window are refused silently
9. **RivetMSP:** Does this session hold the vault key? → yes: go to step 11; no: go to step 10.
10. **RivetMSP:** Refused with 409: the vault is locked. Sign in again with your password
11. **RivetMSP:** Decrypt the one field with the vault key held in your session → go to step 12.
12. **RivetMSP:** Did the value decrypt? → yes: go to step 14; no: go to step 13.
13. **RivetMSP:** Refused with 409: the value cannot be decrypted
14. **Database:** Write a Reveal or Copy line in the activity log (always). When 'Record the audit trail' is on, it is also mirrored to the audit trail as credential.reveal or credential.copy (stored data) → go to step 15.
15. **RivetMSP:** Return the value to your browser
16. **RivetMSP:** Refused: 405 (not POST), 403 (bad CSRF, no Credential access, client not allowed), 400 (bad request), 404 (credential not found), 401 (password needed or wrong), 429 (step-up locked or reveal limit)

## Details

**Two kinds of protection.**

| | Stored secrets (settings, integrations, 2FA seeds) | Credential vault |
|---|---|---|
| Used for | Mail and API passwords, webhook and OAuth secrets, RMM keys, two-factor seeds | Usernames, passwords and one-time-code seeds you keep per client |
| Key held in | The key file `/etc/rivetmsp/keys.json`, plus the `$config_settings_enc_key` value in `config.php` | One shared vault key, wrapped separately for each user by their password |
| Unlocked by | The server, always | The person's own password at sign-in |
| Lost key means | Values read as empty | The person's vault stays locked |

**Value formats.** A new value is written as `v3:<key id>:` followed by base64 text. It is sealed with AES-256-GCM and the key id, so a changed value fails its check. The authenticated context is the purpose plus a name. Two-factor seeds are bound to the user id, and the canonical vault key and the vault data-key wrap have their own contexts. Most other stored secrets share one context (`generic`), so the seal protects against edits and against moving a value between those kinds, but not between two ordinary secret columns (for example the SMTP password and an API key). Someone with database write access could swap those two. Older values (`ENC2:`, `ENC:`, or plain text on old installs) stay readable and move to v3 either when read (where the page saves it back) or when you run the rewrap.

A value that cannot be read gives an empty result and one logged error per kind of failure per request, never the value. A value shaped like an unknown format (such as `v4:`, `ENC3:` or `vw2:`) also reads as empty. It is never handed back as old cleartext.

**Key file.** The key file holds every key by id (for example `k1`, or `k` plus the date and eight random characters for a key you add). The legacy key from `config.php` becomes `k1` when you create the file, so everything already stored keeps opening. A key id has a creation date; the panel and `keys_cli.php status` warn when the active key is 12 months old. See [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md) for location, permissions and commands.

**The `config.php` key never goes away.** It still opens `ENC2:` and `ENC:` values, and the audit chain key is derived from it (see [The audit log and its chain](06-audit-log-and-chain.md)). Rotating the key file does not change it. The key-file process cannot replace it, and this guide has no supported procedure for changing it (not verified in code). A new `config.php` key makes the audit chain read **Key changed**, and Re-anchor refuses in that case. If you suspect the `config.php` key has leaked, treat it as an open problem and plan with your support contact before changing it.

**Where an administrator sees this.** Administration, Settings, Security has two cards: **Vault Encryption** and **Encryption keys**. The second lists key ids, fingerprints, age, values per key and state, and the rewrap status; it never shows key material. Add, make active and retire work from the page only when the web server can write the key file, which it normally cannot, so those are done with `scripts/keys_cli.php`. **Rewrap: dry run** and **Rewrap to the active key** work from the page (20 seconds a click; click again until it reports nothing left). All of these actions are administrator-only and audited. The cards are described in [Users, roles and sign-in security](../34-users-roles-security.md#security-settings) and [reference chapter 04](../reference/04-users-roles-and-security.md).

**How the vault key reaches you.**

- At setup a random 16-character master key is made. Each user has a copy wrapped by their password (PBKDF2-SHA256, 100,000 rounds, then AES-128-CBC). A canonical copy is kept in the settings, itself sealed like any stored secret, so a user who loses their own copy (for example an archived then reactivated user) is repaired at their next password sign-in. **Establish from my session** on the Vault Encryption card creates or replaces that canonical copy.
- At sign-in the password opens the wrap. The session keeps the key sealed with a second key that lives only in a browser-session cookie (HttpOnly, SameSite Strict, Secure when HTTPS is enforced). A session restored by "remember me" has no such cookie, so the vault is locked: sign in again with your password.
- Passkey sign-in has no password to open the wrap. The key is recovered from the passkey-wrapped copy, using the passkey cookie (90 days, set at an earlier password sign-in) or a server-side bootstrap key. If that fails, it falls back to the canonical vault key when one has been established.
- Older vault fields use AES-128-CBC, which does not detect changes. That is one reason for the vault v3 format below.

**Vault v3 (off by default).** A newer format that gives each credential field the same authenticated AES-256-GCM seal, with a vault data key wrapped by the key file and per-user wraps made with Argon2id. It is switched on from the server with `scripts/vault_v3_cli.php` after a rewrap, and an update never switches it on. With it on, a mobile app token issued before the switch has no data key and must sign in again to read v3 fields. The full order is in [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md#convert-the-vault-to-v3-optional).

**Limits and settings.**

| Setting | Default | Range | Where |
|---|---|---|---|
| **Ask for the password again after** | 15 minutes | 0 to 1440 (0 never asks) | Security, Sign-in policy; see [reference 04](../reference/04-users-roles-and-security.md#vault-step-up-and-reveal-limit) |
| **Reveal limit** | 30 per user per 10 minutes | 1 to 1000 | same |
| Wrong step-up passwords | 5 in a session, then locked for 5 minutes | fixed | not a setting |
| Password re-check counter | 5 tries per 5 minutes per account | fixed | not a setting |

Accounts without a local password (single sign-on) are not asked for the step-up. The reveal limit counts shows and copies from the activity log. The other places that show vault values (CSV export, client PDF, share and edit pages) count against the same limit, and an export or print also needs a recent password entry. A bulk disclosure writes one Reveal line per credential, up to 500 per export, and the limit is checked before those lines are written. One export of more than 30 credentials can therefore use up the whole limit and block that person's own reveal button for 10 minutes. The first block in a 10-minute window is recorded as **Reveal Limit** and active administrators receive a notification; further blocked tries in that window are refused without more lines.

The password re-check counter uses Redis when the Redis module is on. Without Redis it uses the account's database sign-in counter, so five wrong step-up passwords also pause that user's own two-factor sign-in for 5 minutes, and the once-an-hour owner notification of a lock is not sent.

**What goes wrong**

- **Secrets read as empty or "key file not reachable".** The web server user cannot traverse `/etc/rivetmsp`, or cannot read or parse `keys.json` (the card shows a "key file not reachable" badge for the first case). See [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md#where-the-key-file-lives-and-who-may-read-it) for what each case does. Run `sudo php scripts/keys_cli.php status`.
- **The New Credential button is grayed or the vault is "locked".** The session has no vault key: sign out and sign in with your password.
- **Credential reveal blocked.** The limit was reached. Wait ten minutes, or an administrator raises the limit.
- **Lost keys.** See the table in [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md#what-is-lost-if-a-key-is-lost).

**Who can change it.** Only administrators change the cards, limits and keys. Credential access for staff is a role level (Credential module): see [Permissions](02-permissions-who-can-do-what.md) and [Credentials and the vault](../14-credentials-and-vault.md#vault-settings-administrators).

## Related guides

- [Key rotation and escrow](../operators/07-key-rotation-and-escrow.md)
- [Credentials and the vault](../14-credentials-and-vault.md)
- [The audit log and its chain](06-audit-log-and-chain.md)
- [Sign-in and sessions](03-sign-in-and-sessions.md)
- [Users, roles and sign-in security](../34-users-roles-security.md)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md)
- [Reference: operations and maintenance](../reference/10-operations-and-maintenance.md#encryption-key-backup-reveal)
