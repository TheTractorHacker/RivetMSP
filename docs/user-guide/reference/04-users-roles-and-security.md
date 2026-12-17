# Users, roles, sign-in security, compliance and audit: settings reference

This chapter lists every setting on the pages where administrators manage people and protection in RivetMSP: **Users**, **Roles**, **Security**, **Compliance**, **Compliance status**, **Identity provider**, **API Keys**, **Credential restore**, and the **Audit log** and **Audit trail** pages. Every one of these pages is for administrators only (a role with **Admin Access: Yes**). For the step-by-step tasks, read [Users, roles and sign-in security](../34-users-roles-security.md), [Compliance administration](../35-compliance-admin.md) and [API and mobile](../31-api-and-mobile.md).

**How to read this chapter.** Each page has a table with one row per setting: its real default and a one-line effect. Settings that touch sign-in, passwords, keys, retention or data loss also have a detailed block under the table (the **Details** link in the row jumps to it). Defaults come from the code, not from the form: several checkboxes look ticked in the form markup but are off until you switch them on. Values shown as examples are example data.

## Users (list, New User, Edit, Archive, Restore)

**Where:** Administration → Users. **Permission:** administrators only (Admin Access: Yes). **Turn on:** nothing; always available.

![The Users list with New User, search and the archived switch](../images/access/02-users-list.png)

*Figure 1: Administration → Users. The row menu holds Edit, Skills, Disable, Archive and the two-factor actions. Example data.*

![The New User pop-up](../images/access/03-new-user.png)

*Figure 2: The New User pop-up. Edit uses the same layout plus a Security tab.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search** <!--f:users.php#q--> | empty | Finds users by name or email. |
| **Name** <!--f:modals/user/user_add.php#name--> | empty (required) | The person's display name, up to 200 characters. Shown on tickets and in the audit log. |
| **Email** <!--f:modals/user/user_add.php#email--> | empty (required) | Also the sign-in username. Must be unique; a second user with the same email is refused. |
| **Role** <!--f:modals/user/user_add.php#role--> | none (required) | The one role that sets what the person can do. Changing it later signs out that person's API/mobile sessions and is written to the Audit trail (`user.role_changed`). |
| **Password** <!--f:modals/user/user_add.php#password--> <!--f:modals/user/user_edit.php#new_password--> | empty (required on New User; blank on Edit keeps the current one) | Must meet the [minimum length](#minimum-length), differ from the name and email, and pass the [breached-password check](#breached-password-check) if it is on. An administrator-set password signs that person out everywhere. The dice button makes a random one. |
| **Force MFA on next login** <!--f:modals/user/user_add.php#force_mfa--> | off | Requires this one person to set up two-factor even when the company policy does not. [Details](#who-must-use-two-factor). |
| **E-mail the user a welcome message with their sign-in link** <!--f:modals/user/user_add.php#send_email--> | ticked | Queues a welcome mail with the username and sign-in URL (it never contains the password). Nothing is sent when mail is not configured; the pop-up then warns you. |
| **Avatar (optional)** <!--f:modals/user/user_add.php#file--> | none | A jpg, png, gif or webp picture for the user's initials circle. |
| **Skills** (tags) <!--f:modals/user/user_skills.php#tags[]--> | none | Technician tags matched against a ticket category's Required Skill by auto-dispatch. Create the tags under Administration → Tags & Categories (type Technician). |
| **Reassign Open Tickets and Recurring Tickets To** <!--f:modals/user/user_archive.php#ticket_assign--> | No one | Who takes over the leaver's open and recurring tickets. [Details](#archiving-a-user). |
| **Set a New Password** (Restore) <!--f:modals/user/user_restore.php#new_password--> | empty | Optional new password for an archived person you bring back. Leave it blank and they cannot sign in until you set one. [Details](#archiving-a-user). |
| **Role** (Restore) <!--f:modals/user/user_restore.php#role--> | the role the person had | The role the restored person gets (required). |
| **Your password** (New User) <!--f:modals/user/user_add.php#admin_current_password--> | empty | Your own password, in the footer beside **Create**. Required only when the chosen role is an administrator role; otherwise leave it empty. Wrong or missing, the user is not created. |
| **Your password** (Edit) <!--f:modals/user/user_edit.php#admin_current_password--> | empty | Your own password, in the footer beside **Save**. Required to change someone's role, sign-in email or password, to turn off anyone's two-factor sign-in or **Force MFA**, and to change your own two-factor or **Force MFA**. The same box at the top of the **Security** tab is required for **Disable** (two-factor) and the passkey trash button. Not needed for a name-only change. [Details](#administrator-password-re-entry). |
| **Your password** (Restore) <!--f:modals/user/user_restore.php#admin_current_password--> | empty | Required when the restored person gets an administrator role or a new password. |
| **Enter your account password to continue** <!--f:modals/user/user_all_reset_password.php#admin_password--> | empty | Confirms it is you before the incident-response reset. [Details](#reset-all-agent-passwords). |

In the **Archived** view the row menu (the three dots) offers only **Restore**. **Activate** and **Disable** are not shown for an archived person, because Activate would leave the account archived; use **Restore** to bring the person back.

![The row menu of an archived user showing only Restore](../images/reference/security/07-archived-user-menu.png)

*Figure 3: The Archived view. The row menu of an archived user holds **Restore** only. Example data.*

The Edit pop-up also has the **Access** tab (the clients this person may see; no tick means every client) and **Security** actions (disable two-factor, revoke remember-me tokens, delete passkeys). They are described in [the user guide](../34-users-roles-security.md#limit-a-person-to-some-clients).

![The Archive user pop-up with the ticket hand-over choice](../images/access/07-archive-user.png)

*Figure 4: Archiving a user. The ticket hand-over list defaults to **No one**.*

![The Restore user pop-up](../images/reference/security/05-restore-user.png)

*Figure 5: Restoring an archived user: optional new password, the role, and Your password (needed for an administrator role or a new password). Example data.*

#### Archiving a user

- **What it affects:** Open tickets (not resolved or closed) and all recurring tickets of that person move to the person you pick, or become unassigned. The account is renamed "(archived)", its password is replaced by a random one, its stored vault key copy is cleared, and every API and mobile token is deleted. History stays; there is no delete.
- **Default:** **No one**.
- **Example:** Archive Casey on the last day and pick the team lead: 7 open tickets and 2 recurring tickets now show the lead as assignee.
- **If set badly:** Choosing **No one** leaves tickets unowned, which looks like a dispatch gap. On **Restore**, leaving the password blank brings the account back with the random password, so the person cannot sign in. A new password that fails the policy is refused before anything is changed: the account stays archived and you see the policy message. Not exercised in the demo.
- **See also:** [Disable or archive a user](../34-users-roles-security.md#disable-or-archive-a-user), [Restore an archived user](../34-users-roles-security.md#restore-an-archived-user).

#### Administrator password re-entry

- **What it affects:** A signed-in administrator session is not enough for changes that could hand someone else control. The form asks for the password of the administrator who is signed in (not the person being edited). The check is counted: 5 wrong tries in 5 minutes pause further password re-checks, including the vault step-up, for that account. With Redis, the owner is also told once an hour (activity log entry **Re-authentication Locked**, plus an email if mail is configured). Without Redis no notice is sent, and the same lock also pauses the owner's own two-factor sign-in for 5 minutes.
- **Default:** Asked only in the cases listed in the table rows above. Roles are covered under [Roles](#roles).
- **Example:** Changing a technician to the Billing clerk role: type your password beside **Save**, or the save is refused with "Your current password is required".
- **If set badly:** Entering the person's own password (instead of yours) fails. A refused save changes nothing; type the password again.
- **See also:** [Change a role, password or name](../34-users-roles-security.md#change-a-role-password-or-name).

#### Reset all agent passwords

- **What it affects:** The **IR** item next to Export (menu: arrow beside New User). It sets a new random password for every user who is not archived, except you (disabled users too), ends their sessions and API tokens, and prints "email -- password" lines on a plain page that you must copy at once. The Audit log records "reset ALL user passwords".
- **Default:** Nothing happens until you type your own password and confirm.
- **Example:** A laptop with a signed-in browser is lost: run IR, then read each new password to its owner by phone.
- **If set badly:** It is destructive and instant, and it does not apply the minimum-length rule (the passwords are generated). Change your own password first, because yours is skipped. Send passwords by phone, never by email or chat.
- **See also:** [Export users, and the IR reset](../34-users-roles-security.md#export-users-and-the-ir-reset).

![The incident response password reset pop-up](../images/access/09-ir-reset.png)

*Figure 6: The IR pop-up.*

## Roles

**Where:** Administration → Roles. **Permission:** administrators only. **Turn on:** nothing.

![The Roles list](../images/access/10-roles-list.png)

*Figure 7: Administration → Roles. A role cannot be archived while an active user has it.*

![The role pop-up, Details tab](../images/access/11-role-details.png)

*Figure 8: New Role / Edit role, Details tab. The Permissions tab has one None / Read / Modify / Full choice per module (Figure 9).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search Roles** <!--f:roles.php#q--> | empty | Finds roles by name or description. |
| **Name** <!--f:modals/role/role_add.php#role_name--> <!--f:modals/role/role_edit.php#role_name--> | empty (required) | Role name, up to 200 characters; shown in the user list and the user pop-up. |
| **Description** <!--f:modals/role/role_add.php#role_description--> <!--f:modals/role/role_edit.php#role_description--> | empty (required) | One line saying who the role is for, up to 200 characters. |
| **Admin Access** <!--f:modals/role/role_add.php#role_is_admin--> <!--f:modals/role/role_edit.php#role_is_admin--> | No | Yes gives full access including Administration. [Details](#admin-access-on-a-role). |
| **Your password** (New Role) <!--f:modals/role/role_add.php#admin_current_password--> | empty | Your own password, beside **Create**. Required when **Admin Access** is Yes. |
| **Your password** (Edit role) <!--f:modals/role/role_edit.php#admin_current_password--> | empty | Your own password, beside **Save**. Required when the role goes from not administrator to administrator, because everyone in it is promoted. Not asked for other edits. |

The **Permissions** tab (shown only when Admin Access is No) sets, for each module: **None** (menu hidden), **Read** (view only), **Modify** (read, edit, archive) or **Full** (read, edit, archive, delete). A new role starts with **None** everywhere. Each module is listed in [What each module unlocks](../34-users-roles-security.md#what-each-module-unlocks).

![The Permissions tab of the role editor with readable module names](../images/reference/security/06-role-permissions.png)

*Figure 9: The Permissions tab for the Billing clerk role. Rows read **Client**, **Support**, **Credential**, **Sales**, **Financial**, **Reporting**, **Knowledge Base**, **RMM**, **RMM Scripts**, **RMM Remote Connect** and **RMM Alerts**. Example data.*

The module rows show readable names, not the stored names. Older versions showed `Kb`, `Rmm`, `Rmm_scripts` and `Rmm_remote_connect`. Only the label changed: the stored names (`module_kb`, `module_rmm` and so on) are the same rows, so existing roles keep their levels.

#### Security abilities come from the RMM rows

- **What it affects:** The Security pages under Endpoint management (Overview, Agents, Wazuh, ClamAV, Threats, Quarantine, Scans, Findings) and the configuration-management screens have no module row of their own. Their abilities are decided from the **RMM** and **RMM Scripts** rows. For a role without Admin Access, the table below shows what each ability needs. A role with **RMM** set to None is denied every ability in this table. Administrators hold all of them. A disabled or archived account, and a client-portal contact, is denied every one of them whatever role it carries.
- **Default:** A new role has **None** on every row, so it has no security access.
- **Example:** A technician role with **RMM** Modify and **RMM Scripts** Modify can see security data, manage findings and write configuration drafts, but cannot approve or deploy anything.
- **If set badly:** Giving a role **RMM** Modify to let it acknowledge alerts also lets it manage security integrations and finding status. **Not verified:** how each Security page looks to a role that holds only Read.
- **See also:** [What each module unlocks](../34-users-roles-security.md#what-each-module-unlocks).

| Ability | What it allows | Role needs |
|---|---|---|
| `security.view` | See security data for the clients the person may open. | **RMM** Read or higher |
| `security.manage` | Manage integrations and set a finding's status. | **RMM** Modify or higher |
| `config.edit` | Write configuration drafts. | **RMM Scripts** Modify or higher |
| `config.deploy` | Deploy an approved configuration. | **RMM Scripts** Full |
| `config.approve` | Approve a change (never your own). | **RMM Scripts** Full, and only while **RMM scripts level 3 users may approve** is on in Administration → Endpoint agent |
| `wazuh.manager.edit` | Change the Wazuh manager settings. | Admin Access only |

#### Admin Access on a role

- **What it affects:** Everyone with the role can open Administration, change users, roles, keys and every setting, and sees every module at full level. Permission choices are ignored (the Permissions tab is hidden).
- **Default:** **No - use permissions on the next tab**.
- **Example:** Keep one "Administrator" role for two owners, and a "Technician" role with Modify on Tickets, Clients and Assets.
- **If set badly:** Switching a widely used role to Yes hands out full access at once, and switching a role from Yes to No leaves only the permissions on the tab (saved as None for modules you did not set). Both changes are written to the Audit trail as `role.permissions_changed` with "administrator access GRANTED" or "REMOVED". Whether a person who is already signed in sees a role change at once is not verified.
- **See also:** [Create or edit a role](../34-users-roles-security.md#create-or-edit-a-role).

## Security

**Where:** Administration → Settings → Access & communication → Security. **Permission:** administrators only. **Turn on:** nothing. The page has five cards: **Vault Encryption**, **Encryption keys**, **Security**, **Legacy calendar feed links** and **Sign-in policy**. The legacy card has an action button instead of a save button.

![The Security card](../images/access/15-security-card.png)

*Figure 10: The Security card (login message, login key, remember-me, maximum session length, log retention).*

![The Sign-in policy card](../images/access/16-signin-policy.png)

*Figure 11: The Sign-in policy card with its default values.*

### Security card

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Login Message** <!--f:settings_security.php#config_login_message--> | empty | Text shown on the technician sign-in page, for example a legal notice. |
| **Require a login key to access the technician login page?** <!--f:settings_security.php#config_login_key_required--> | off | Technician sign-in works only from `/login.php?key=<secret>`. [Details](#login-key). |
| **Login key secret value** <!--f:settings_security.php#config_login_key_secret--> | empty | The secret for the key above: 16 to 99 letters, digits or underscores (a shorter or different secret is refused and the Security card is not saved). Stored encrypted. [Details](#login-key). |
| **2FA Remember Me Expire** <!--f:settings_security.php#config_login_remember_me_expire--> | 3 days | How long a "remember this device" token lasts. Administrators and vault users still need their second factor unless you [allow otherwise](#allow-remember-me-to-skip-two-factor). Shorter is safer. |
| **Maximum session length** <!--f:settings_security.php#config_login_session_lifetime--> | 10080 minutes (7 days) | Hard limit after which a sign-in always ends. [Details](#maximum-session-length). |
| **Log retention** <!--f:settings_security.php#config_log_retention--> | 90 days on a new install (2555 on installs upgraded from older versions); 0 keeps everything | Days before the activity, app and sign-in logs are deleted by the regular cleanup (the label says "hourly"). Same value as the Activity log retention on Compliance; a compliance preset raises a shorter number. [Details](#preset-and-retention). |

### Legacy calendar feed links card

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Legacy calendar feed links** (`calendar_legacy_links`), button **End legacy links now** | on (**Accepted**) | While on, calendar feed addresses made by older releases keep working for each staff user until that user's 7-day window after the upgrade ends or they generate a new link. The button turns the setting off for everyone and cannot be undone from this page; then only personal links work (**Ended**). Press it once everyone has had time to move to a new link. |

- **See also:** [Legacy calendar feed links](../08-dispatch-scheduling-calendar.md#legacy-calendar-feed-links) (what it breaks and how to fix it).

### Sign-in policy card

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Who must use two-factor** <!--f:settings_security.php#mfa_policy--> | Nobody | Requires an authenticator-app code for administrators or all agents. [Details](#who-must-use-two-factor). |
| **Grace period (days)** <!--f:settings_security.php#mfa_grace_days--> | 7 (0 to 90) | Days a required person without two-factor may still sign in, counted from when the policy is switched on or the account is created. After that only the set-up page opens. |
| **Allow remember-me to skip two-factor for administrators and users with vault access** <!--f:settings_security.php#remember_me_skips_mfa--> | off | [Details](#allow-remember-me-to-skip-two-factor). |
| **Minimum length** <!--f:settings_security.php#password_min_length--> | 12 (8 to 128) | Shortest staff password. [Details](#minimum-length). |
| **Reject passwords found in public breaches** <!--f:settings_security.php#password_hibp_check--> | off | [Details](#breached-password-check). |
| **Idle timeout** <!--f:settings_security.php#session_idle_minutes--> | 480 minutes (5 to 129600) | Minutes without activity before a sign-in ends. [Details](#idle-timeout). |
| **Ask for the password again after** <!--f:settings_security.php#vault_stepup_minutes--> | 15 minutes (0 to 1440; 0 = never) | Re-asks the account password before showing or copying a credential. [Details](#vault-step-up-and-reveal-limit). |
| **Reveal limit** <!--f:settings_security.php#vault_reveal_limit--> | 30 per user per 10 minutes (1 to 1000) | Past it the user is blocked and administrators are alerted. [Details](#vault-step-up-and-reveal-limit). |

The **Vault Encryption** and **Encryption keys** cards have buttons rather than fields: **Establish from my session**, **Make active**, **Retire**, **Rewrap: dry run**, **Rewrap to the active key** and **Add a new key and make it active**. They are explained with pictures in [Security settings](../34-users-roles-security.md#security-settings) (figures 15 and 16). When the web server cannot write the key file the page says so and new keys are added on the server with `scripts/keys_cli.php`. Never rotate keys without an offline copy of the key file.

**Note:** the form markup suggests the breached-password check and the remember-me skip are on by default; the code default is off for both.

#### Who must use two-factor

- **What it affects:** Staff accounts that sign in with a local password. Accounts that sign in through a company identity provider are exempt. **Administrators** means roles with Admin Access. The per-user **Force MFA on next login** box adds one person on top of the policy.
- **Default:** **Nobody**; grace period 7 days.
- **Example:** Choose **Administrators** with a 7 day grace. On day 8 an administrator without an authenticator app can open only the set-up page under Account → Security.
- **If set badly:** Switching from Administrators to All agents restarts the grace clock, so everyone has 7 more days. Setting grace to 0 locks out every required person who has not enrolled, at their next page. Keep one enrolled administrator and recovery codes before widening. Policy changes are written to the Audit trail as `settings.security_policy_changed`.
- **See also:** [Require two-factor sign-in and reset it](../34-users-roles-security.md#require-two-factor-sign-in-and-reset-it).

#### Minimum length

- **What it affects:** New and changed staff passwords: New User, Edit, Restore, and a person's own Account → Security. It does not check existing passwords. The password also may not equal the person's name or email. New hashes use Argon2id.
- **Default:** 12 characters; 8 to 128 (out-of-range values are clamped on save).
- **Example:** Set 14. A technician changing to a 12-character password is told it is too short.
- **If set badly:** Too high pushes people to predictable endings or sticky notes; below 12 weakens the vault, because the vault key is wrapped by the account password.
- **See also:** [Your own sign-in options](../34-users-roles-security.md#your-own-sign-in-options).

#### Breached-password check

- **What it affects:** When on, a new staff password found in the Have I Been Pwned range data is refused. Only the first 5 characters of the password's SHA-1 hash leave your server.
- **Default:** Off.
- **Example:** `Summer2024!` is refused with a message; a long random passphrase passes.
- **If set badly:** The server must reach the outside service. If it cannot, the password is accepted (it fails open), so a green save is not proof the check ran. Not tested against the live service in the demo.
- **See also:** [Sign-in policy](../34-users-roles-security.md#sign-in-policy).

#### Allow remember-me to skip two-factor

- **What it affects:** A remember-me cookie is a saved device. Off means that for administrators and users with vault access the cookie never replaces the second factor, and never signs them in without it.
- **Default:** Off.
- **Example:** Leave it off: a stolen laptop with an old session cookie cannot open an administrator's account without the authenticator code.
- **If set badly:** Turning it on means one stolen cookie opens an administrator or the credential vault for up to the **2FA Remember Me Expire** days.
- **See also:** [Your own sign-in options](../34-users-roles-security.md#your-own-sign-in-options).

#### Idle timeout

- **What it affects:** Ends a sign-in after this many minutes without real activity. Pages that only poll in the background do not count. The maximum session length also applies; whichever comes first ends the session.
- **Default:** 480 minutes (8 hours); 5 to 129600.
- **Example:** Set 30 for a shared front-desk machine. A technician who leaves for a long lunch signs in again.
- **If set badly:** Very short values interrupt long ticket notes. A value longer than the maximum session length has no effect.
- **See also:** [Security settings](../34-users-roles-security.md#security-settings).

#### Maximum session length

- **What it affects:** The hard limit of any sign-in, however active the person is.
- **Default:** 10080 minutes (7 days); saved values are kept between 60 and 129600 (90 days), so a smaller or larger number silently becomes the limit.
- **Example:** 1440 makes everybody sign in again each day.
- **If set badly:** 90 days keeps stolen sessions alive for a quarter. If it is lower than the idle timeout, it is the only limit that matters.
- **See also:** [Security settings](../34-users-roles-security.md#security-settings).

#### Login key

- **What it affects:** When on, the technician sign-in page works only with `/login.php?key=<secret>`. Without the correct key the technician sign-in fails exactly like a wrong password (the key is checked before any password is verified), so it cannot be used to test passwords. Client portal sign-in on the same page is unaffected. The secret is compared exactly and stored encrypted. The client portal sign-in is separate.
- **Default:** Off, secret empty. Saving an empty secret turns the switch off.
- **Example (example data):** Secret `MYSECRET`; technicians bookmark `https://psa.example.com/login.php?key=MYSECRET`.
- **If set badly:** The key is a URL, not a password: it ends up in browser history, bookmarks and the welcome email, which includes the sign-in link with the key (with the key off the link ends in `?key=`, which is harmless). A technician who loses the link cannot sign in; no recovery path is visible in the app, so keep the key in your password manager.
- **See also:** [Security settings](../34-users-roles-security.md#security-settings).

#### Vault step-up and reveal limit

- **What it affects:** **Ask for the password again after** controls how recently the account password must have been typed before someone can show or copy a username or password from the credential list. **Reveal limit** is how many shows and copies one user may do in 10 minutes. Every reveal and copy is in the audit log.
- **Default:** 15 minutes; 30 reveals.
- **Example:** Step-up 5, limit 10: a technician who bulk-copies passwords is blocked after 10 and administrators are notified.
- **If set badly:** Step-up 0 never asks again within a session, which removes the safeguard against an unattended unlocked screen. A limit that is too low blocks a technician during a real onboarding.
- **See also:** [Credentials and the vault](../14-credentials-and-vault.md).

## Compliance

**Where:** Administration → Settings → Access & communication → Compliance. **Permission:** administrators only. **Turn on:** nothing; the page asks you to run the database update first if the settings do not exist yet.

![The Compliance retention settings](../images/access/31-compliance-settings.png)

*Figure 12: Compliance: preset, audit recording and retention.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Preset** <!--f:settings_compliance.php#compliance_profile--> | No preset | Sets a minimum retention: ISO/IEC 27001, SOC 2, PCI DSS and NIST 800-171 / CMMC 365 days, HIPAA 2190 days. [Details](#preset-and-retention). |
| **Record the audit trail** <!--f:settings_compliance.php#audit_recording--> | on (upgraded installs may start off) | Writes sign-in events and settings changes to the Audit trail. A preset keeps it on; you cannot switch it off under a preset. |
| **Audit trail retention (days; 0 keeps forever)** <!--f:settings_compliance.php#audit_retention_days--> | 365 (0 to 36500) | Days before audit records are deleted. [Details](#preset-and-retention). |
| **Activity log retention (days; 0 keeps forever)** <!--f:settings_compliance.php#log_retention_days--> | same as Security → Log retention (0 to 36500) | Days before the activity, app and sign-in logs, webhook delivery log and finished jobs are deleted. [Details](#preset-and-retention). |

#### Preset and retention

- **What it affects:** How long audit records and logs are kept. A preset is a **minimum**: any positive number below it is raised to it on save (a yellow message says so), and the cleanup respects it. 0 (keep forever) is always allowed. Webhook deliveries and finished jobs follow the Activity log retention, with the same preset minimum. Whatever the preset, the audit trail is never deleted sooner than 90 days: with no preset, a lower positive number is raised to 90 at cleanup time and the page does not show it.
- **Default:** No preset, audit trail 365 days, audit recording on.
- **Example:** Choose HIPAA and type 365: it is saved as 2190 days. The "In effect now" table shows "raised from 365 days by the preset".
- **If set badly:** Deleting is permanent: lowering the number removes older records at the next cleanup, and you cannot get them back. A preset helps with a retention requirement; it does not make you compliant and the figures are starting points, not legal advice.
- **Note:** the Compliance page and the Security card's **Log retention** label both say the cleanup is "hourly" (older versions said "nightly" in one place and "hourly" in another). The code does not run it on an hourly timer: the activity, app and sign-in logs, webhook delivery log and finished jobs are cleaned on every main cron run (every 5 minutes by default), and the audit trail at most once a day and never to less than 90 days. Read "hourly" as "by the regular cron job". Both need **Enable Cron Job** (Settings → Notifications) and `cron/cron.php` scheduled. The audit trail is not cleaned while the hash chain fails to verify (BROKEN, key changed or missing anchor); **Entries not covered** does not stop it. The Audit trail page still says the first integrity check runs "with the next nightly cron".
- **See also:** [Choose a retention preset](../35-compliance-admin.md#choose-a-retention-preset).

## Compliance status

**Where:** Administration → Settings → Access & communication → Compliance status. **Permission:** administrators only. **Turn on:** nothing.

![The manual checklist with Record review](../images/access/34-manual-checklist.png)

*Figure 13: The manual checklist. Record review opens the four fields below.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Reviewed by** <!--f:compliance_status.php#reviewer_name--> | your name | Who did the review (required, up to 200 characters). Type the real reviewer if it was not you. |
| **Reviewed on** <!--f:compliance_status.php#reviewed_on--> | today | Date of the review. The form limits it to today; the server allows at most one day ahead to cover time zones. |
| **Next due (optional)** <!--f:compliance_status.php#next_due_on--> | empty | When it is due again. Blank uses the item's own interval (90, 180 or 365 days). Not before the review date. |
| **Note / evidence** <!--f:compliance_status.php#note--> | empty | Where the proof lives, up to 2000 characters, for example "Access review exported, stored in Policies library". |

The automatic checks above the checklist have no settings of their own; their results come from other settings and records. How each result is decided, including the backup check, is in [What the catalog contains and how checks run](../35-compliance-admin.md#what-the-catalog-contains-and-how-checks-run).

## Identity provider

**Where:** Administration → Settings → Access & communication → Identity provider. **Permission:** administrators only. **Turn on:** the Client Portal must be enabled (Administration → Settings), otherwise the Identity provider entry is not listed. This page signs in **client portal contacts**; staff sign-in is not changed by it. Sandbox note: no provider was reachable from the demo, so this is documented from code.

![The Identity provider page](../images/reference/security/03-identity-provider.png)

*Figure 14: Identity provider: the Microsoft Entra card above, the OpenID Connect card below. Nothing here is configured in the demo.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **MS Entra OAuth App (Client) ID** <!--f:identity_provider.php#azure_client_id--> | empty | Application (client) ID from your Entra app registration. The dropdown above it only shows Disabled or Microsoft Entra; it cannot be changed. |
| **MS Entra OAuth Secret** <!--f:identity_provider.php#azure_client_secret--> | empty | The client secret. Stored encrypted and never shown again; leave blank to keep the saved one. |
| **Entra tenant (ID or domain) for the client portal sign-in** <!--f:identity_provider.php#portal_entra_tenant--> | empty (any work or school tenant) | Pins the portal's Microsoft sign-in to one tenant: a domain such as `contoso.onmicrosoft.com` or a tenant GUID. Strongly recommended; a single-tenant app registration needs it. [Details](#portal-entra-tenant-and-approved-directories). |
| **Approved Entra directories (tenant GUIDs, one per line)** <!--f:identity_provider.php#portal_entra_allowed_tids--> | empty | Used when no single tenant is set. A contact binds to its first Microsoft identity only if that identity's directory is the pinned tenant or is listed here. Up to 1000 GUIDs; anything else stops the whole save. Already bound contacts are not affected. [Details](#portal-entra-tenant-and-approved-directories). |
| **Enable Client Portal SSO** <!--f:identity_provider.php#oidc_enabled--> | off | Turns on OpenID Connect sign-in for portal contacts whose login is set to OpenID Connect. |
| **Link logins on first sign-in by email** <!--f:identity_provider.php#oidc_link_by_email--> | off | Lets the first sign-in claim a contact by matching email. [Details](#portal-sso-email-linking). |
| **Require the provider to confirm the email is verified** <!--f:identity_provider.php#oidc_require_verified_email--> | on | Refuses a sign-in unless the provider says the email is verified. [Details](#portal-sso-email-linking). |
| **Issuer URL** <!--f:identity_provider.php#oidc_issuer--> | empty | The exact `issuer` from the provider's `.well-known/openid-configuration`. HTTPS is required. |
| **Client ID** <!--f:identity_provider.php#oidc_client_id--> | empty | The client ID your provider gave to RivetMSP. Register `https://<your host>/client/login_oidc.php` as the exact redirect URI. |
| **Client secret** <!--f:identity_provider.php#oidc_client_secret--> | empty | The provider's client secret. Stored encrypted; leave blank to keep the saved one. |
| **Allow a private (LAN) address for this provider** <!--f:identity_provider.php#outbound_allow_private--> | off | Off: the issuer must be a public host. Turn on only for an identity provider on your own network. Link-local, cloud metadata and this server's own (loopback) addresses are never allowed. |

The **Bound directories** line under the Entra fields lists each directory with its number of contacts and a **Reset** button (an unbind, with a confirm box). It is not a setting. <!--x:identity_provider.php#reset_entra_directory-->

#### Portal Entra tenant and approved directories

- **What it affects:** Which Microsoft directories can sign a portal contact in. With a tenant pinned, only that tenant is used. With it blank, any work or school tenant reaches the sign-in and a contact is matched on the sign-in name; the **Approved Entra directories** list then decides which directories may bind a contact (the first sign-in binds the contact to that Microsoft identity and directory). A yellow warning shows while contacts are unbound and no tenant is set.
- **Default:** Both empty. Contacts whose directory is not approved (and not yet bound) cannot sign in.
- **Example (example GUID):** Tenant blank; list `11111111-2222-3333-4444-555555555555` for one client's directory. Only that directory can bind. After a client moves tenants, press **Reset** on the old directory and approve the new one.
- **If set badly:** A typo in a GUID refuses the whole save ("Nothing was saved"). An unapproved directory is refused without a hint to the person signing in. Approvals are global, not per client. Sandbox note: not tested against a live Entra tenant.
- **See also:** [Single sign-on](../32-client-portal.md#single-sign-on).

#### Portal SSO: email linking

- **What it affects:** A contact's portal login set to OpenID Connect has no provider subject at first. With linking on, the first sign-in is tied to the provider account when the email matches exactly one such login. After that only the provider's subject is used, so later email changes do not matter.
- **Default:** Linking off; verified-email check on.
- **Example:** Add the contact in the client record, set their portal login to OpenID Connect, switch linking on, ask them to sign in once, then switch linking off again.
- **If set badly:** With the verified-email check off, anyone who can set their email at the provider to a contact's address can claim that login. Turn it off only when the provider sends no verified flag and only administrators can create users or change emails there. Sandbox note: not tested against a live provider.
- **See also:** [Client portal](../32-client-portal.md).

## API Keys

**Where:** Administration → API Keys. **Permission:** administrators only. **Turn on:** nothing. Pairs with the API documentation in [API and mobile](../31-api-and-mobile.md).

![The API Keys page](../images/reference/security/01-api-keys.png)

*Figure 15: API Keys: the rate limit card above and the key list (empty in the demo).*

![The New Key pop-up](../images/reference/security/02-new-api-key.png)

*Figure 16: New Key, Details tab. The Keys tab shows the generated key and decryption password once.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Requests per minute, per key** <!--f:api_keys.php#api_rate_limit_per_minute--> | 120 (0 to 100000; 0 = off) | Rate limit for every API key and app sign-in. [Details](#api-rate-limit). |
| **Search keys** <!--f:api_keys.php#q--> | empty | Finds keys by name. |
| **Row tick boxes** <!--f:api_keys.php#api_key_ids[]--> | unticked | Select keys for the Bulk Action menu (delete). |
| **Key Name** <!--f:modals/api/api_key_add.php#name--> | empty (required) | A label saying who or what uses the key, for example "Zapier tickets"; up to 255 characters. |
| **Expiration Date** <!--f:modals/api/api_key_add.php#expire--> | empty (required) | Last day of use. [Details](#api-key-permission-client-access-and-expiry). |
| **Client Access** <!--f:modals/api/api_key_add.php#client--> | ALL CLIENTS | Limits the key to one client. [Details](#api-key-permission-client-access-and-expiry). |
| **Permission** <!--f:modals/api/api_key_add.php#permission--> | Read & Write | Read Only allows GET requests only. [Details](#api-key-permission-client-access-and-expiry). |
| **I have made a copy of the key(s)** <!--f:modals/api/api_key_add.php#ack--> | unticked (required) | Confirms you copied the key and the decryption password from the Keys tab. Only a hash of the key is stored, so it cannot be shown again. |

The list shows **Name**, **Client**, **Secret** (masked), **Permission**, **Created** and **Expires**. **Revoke** (live keys) sets the expiry to now; **Delete** is offered only for expired keys.

#### API key permission, client access and expiry

- **What it affects:** What a key can do. A key acts as the active staff user with the lowest user id (normally the first administrator). A **Read & Write**, **ALL CLIENTS** key can do whatever that user's role allows. **Read Only** answers any request that is not GET with HTTP 403 "This API key is read-only". **Client Access** limits it to one client (enforced now; older versions stored the choice but did not apply it).
- **Default:** Read & Write, ALL CLIENTS, no default date.
- **Example:** A reporting tool gets **Read Only**, one client, expiry in 90 days; a ticket-import script gets **Read & Write** and one client.
- **If set badly:** The date is a day, read as the start of that day: a key made with today's date is already expired, and a key is valid until the beginning of its last date. The **Secret** column shows the last four characters of the stored hash, not of your key, so you cannot match it to a copy; name keys carefully. Also keep the decryption password with the key: it is shown only once. Rate and expiry checks also feed the compliance check on API key expiry.
- **See also:** [API and mobile](../31-api-and-mobile.md), [Compliance administration](../35-compliance-admin.md).

#### API rate limit

- **What it affects:** Requests per minute for each key, token or user, plus three times that number per source address. Over the limit the API answers HTTP 429 with a Retry-After header, and one `api.rate_limited` event per key per minute goes to the Audit trail. Counted in Redis, so the limit is active only when Redis is available; if Redis is down the API keeps working with no limit, except the sign-in endpoint, which answers 429 when Redis is down.
- **Default:** 120; 0 turns it off.
- **Example:** An integration polling every second (60 a minute) is fine at 120; a sync loop sending 300 a minute gets 429 errors.
- **If set badly:** 0 or a Redis outage removes the abuse guard silently. A value that is too low breaks the mobile app and integrations behind one office address, which shares the 3x address limit.
- **See also:** [API and mobile](../31-api-and-mobile.md).

## Credential restore

**Where:** Administration → Maintenance → Credential restore. **Permission:** administrators only. **Turn on:** nothing.

![The Credential Restore page](../images/reference/security/04-credential-restore.png)

*Figure 17: Credential Restore before any backup is loaded; the master key box is disabled until one is.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Backup file (.zip)** <!--f:credential_restore.php#backup_zip--> | none | A manual backup zip made by the Backup tool. Its credentials and clients tables are loaded into temporary tables for browsing. |
| **Old master key** <!--f:credential_restore.php#master_key--> | empty | The old vault key that encrypted the backup. [Details](#old-master-key). |
| **Search name / username / client** <!--f:credential_restore.php#q--> | empty | Appears after a successful decrypt; filters the rows of the loaded backup. |

#### Old master key

- **What it affects:** Used only to decrypt the loaded backup's usernames and passwords for display. It is not stored. **Restore** on a row re-encrypts that username and password under the current vault and writes them over the live credential.
- **Default:** Empty; disabled until a backup is loaded.
- **Example:** A password was changed by mistake last week. Load last week's zip, enter the old key, find the row, restore it.
- **If set badly:** A wrong key shows garbled or blank values. Restore overwrites the live value, so compare first. Do not paste the master key into chat or tickets. Not exercised in the demo: no backup zip was available.
- **See also:** [Credentials and the vault](../14-credentials-and-vault.md).

## Audit log

**Where:** Administration → Maintenance → Audit log. **Permission:** administrators only. **Turn on:** nothing.

![The Audit log with filters](../images/access/18-audit-log.png)

*Figure 18: The Audit log (the plain activity log), newest first.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search audit logs** <!--f:audit_log.php#q--> | empty | Matches type, action, description, IP address, browser, user name and client name. |
| **Client** <!--f:audit_log.php#client--> | any | Shows entries for one client. Applies when you pick it. |
| **User** <!--f:audit_log.php#user--> | any | Shows entries made by one person. |
| **Type** <!--f:audit_log.php#type--> | any | One kind of entry, for example User, Settings or API Key. |

The date range is under the filter button and defaults to the page's standard range.

## Audit trail

**Where:** Administration → Maintenance → Audit trail. **Permission:** administrators only. **Turn on:** Compliance → **Record the audit trail**. The code default is on, but upgraded installs may start with it off; check the Compliance page.

![The Audit trail with hash chain and copy settings](../images/access/19-audit-trail.png)

*Figure 19: The Audit trail: integrity check, file and syslog copy, and filters.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Your current password** (Set up the anchor / Re-anchor) <!--f:audit_trail.php#admin_current_password--> | empty (required) | Your own password, required by both forms. Details: [Anchor and re-anchor](#anchor-and-re-anchor). |
| **Start a new chain from here.** <!--f:audit_trail.php#confirm_new_chain--> | unticked | Shown only when entries exist but none is sealed. Accepts them as they are and starts the chain from now on. [Details](#anchor-and-re-anchor). |
| **JSON-lines file (empty = off)** <!--f:audit_trail.php#audit_sink_path--> | empty (off) | Writes each new entry to this file as one JSON line. [Details](#audit-trail-copy-to-a-file). |
| **Also send each entry to syslog (facility auth, tag rivetmsp-audit)** <!--f:audit_trail.php#audit_sink_syslog--> | off | Also sends each entry to the server's syslog. Saved together with the file path. |
| **Search** <!--f:audit_trail.php#q--> | empty | Matches the summary, id or IP address. |
| **Event** <!--f:audit_trail.php#type--> | All events | One event group, with its count, for example `auth` or `user`. |
| **Who** <!--f:audit_trail.php#actor--> | Anyone | One person who made entries. |
| **From** <!--f:audit_trail.php#from--> | empty | First day to show. |
| **To** <!--f:audit_trail.php#to--> | empty | Last day to show. **Export CSV** keeps these filters and exports up to 50,000 rows. |

#### Anchor and re-anchor

- **What it affects:** Next to its hashes the chain keeps a signed anchor file (newest sealed entry), so removing the newest rows is detectable. The badge reads **Intact**, **BROKEN**, **Nothing sealed yet**, **Key changed**, **Key missing** or **Entries not covered** (sealed entries verify, but unsealed ones sit below the head; the daily check alerts and the audit cleanup still runs; for the other statuses the audit cleanup is skipped). **Set up the anchor (one time)** appears only when the last check found the anchor file missing (after an upgrade, restore or move): it checks every entry with the settings key, then writes the anchor, and refuses if an entry was changed back to unsealed. **Re-anchor** (in the folded **Re-anchor after a restore or an upgrade** section) accepts the rows as they are now as the new signed baseline: use it after restoring a backup, when the anchor file was lost, or to move an older chain onto the keyed one. Edited or reordered entries are refused; deleted ones are accepted.
- **Default:** Nothing happens until you type your password and press the button.
- **Example:** After restoring last night's backup on a new server the badge reads BROKEN with "anchor file is missing". Check which entries disappeared are expected, then Re-anchor.
- **If set badly:** Re-anchor can hide a cut if used without looking; do not use it to silence an alert you have not explained. **Start a new chain from here** is for an install whose entries were never sealed: the entries before today are then not protected against earlier edits. Both actions are written to the Audit log with your name, the previous head and (for a new chain) "NEW CHAIN STARTED". See `docs/AUDIT_CHAIN.md`.
- **See also:** [Audit log and Audit trail](../34-users-roles-security.md#audit-log-and-audit-trail).

#### Audit trail copy to a file

- **What it affects:** A second copy of every audit entry, with its hashes, outside the database. **Verify now** checks the hash chain on demand; the same check runs every night.
- **Default:** Off.
- **Example (example data):** `/var/log/rivetmsp/audit.jsonl`, in a folder the web server user owns, shipped to your log collector.
- **If set badly:** The path must be absolute, without `..`, in a directory that exists, outside the application folder, not a link or folder, and writable by the web server. If it fails the check, **nothing is saved**, including the syslog switch, and a red message says why. If the file later becomes unwritable, entries stop being copied silently, because the copy never blocks the audited action. Not tested against a real syslog server.
- **See also:** [Audit log and Audit trail](../34-users-roles-security.md#audit-log-and-audit-trail).
