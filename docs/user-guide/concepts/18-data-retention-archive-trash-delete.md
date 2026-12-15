# Data retention: archive, trash, delete and automatic clean-up

## In one minute

RivetMSP removes data in four different ways, and the difference matters. **Archive** hides a record but keeps it, and most record types can be restored. **Trash** (only assets have one) is a 30-day waiting room before a permanent delete. **Delete** on most record types is permanent at once: there is no trash and no undo. And a set of background clean-ups remove old logs, queue rows and similar housekeeping data on a timer.

A client that has financial records (invoices, payments, revenues, recurring invoices, sent quotes or trips) cannot be deleted by an ordinary user. They must archive it. An administrator can still delete it after an extra confirmation, which permanently destroys the financial history. The counts and totals are written to the audit trail first.

Before you delete anything permanent, check that you have a recent backup. Restoring a deleted record means restoring a whole backup.

## How it works

![A flow chart of the two delete paths: a client with financial records needs an administrator and an extra confirmation, and an asset waits 30 days in the Trash before its agent device is revoked and it is deleted](diagrams/d21-retention-archive-trash.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 to 7 | agent/post/client.php, handler delete_client; includes/billing_guards.php, function clientFinancialFootprint |
| 8, 9 | agent/post/asset.php, handler delete_asset; includes/rmm_asset_lifecycle.php, function rivetAssetLcApply (action delete) |
| 10 to 12 | cron/asset_trash.php; includes/asset_trash.php, functions rivetAssetTrashDuePurge and rivetAssetTrashRun; constant ASSET_TRASH_DAYS in includes/rmm_asset_lifecycle.php |
| 13 to 15 | includes/asset_trash.php, functions rivetAssetTrashDueRetire and rivetAssetTrashRun |

</details>

### The same flow as text

1. **You:** Delete a client → go to step 2.
2. **RivetMSP:** Full on Client, Sales and Financial, and access to this client? (security check) → no: go to step 4; yes: go to step 3.
3. **RivetMSP:** Any invoices, payments, revenues, recurring invoices, sent quotes or trips? → no, nothing financial: go to step 7; yes: go to step 5.
4. **RivetMSP:** Refused. A financial-record refusal is logged. Archive the client instead
5. **RivetMSP:** Administrator who ticked the extra confirmation? (security check) → no: go to step 4; yes: go to step 6.
6. **Database:** Audit row with the counts and totals is written first; if that fails, stop (stored data) → go to step 7.
7. **RivetMSP:** Client, its records and its uploaded files are deleted for good
8. **You:** Move an asset to the Trash (Support Full) → go to step 9.
9. **Database:** Asset hidden everywhere, 30-day clock starts. Restore is possible (stored data) → go to step 10.
10. **Cron:** In the Trash for 30 days? → yes: go to step 11.
11. **RivetMSP:** Revoke the agent device first. If that is refused or remote management is off, delete nothing and retry next day (security check) → device revoked: go to step 12.
12. **Database:** Asset deleted for good, audit row written
13. **You:** Archive an asset (Support Modify). Its agent keeps working → go to step 14.
14. **Cron:** Still archived 30 days later, not in the Trash, agent still live? → yes: go to step 15.
15. **RivetMSP:** Agent device is retired. The asset stays archived

*Note: No: it stays in the Trash until someone restores it or 30 days pass*

## Details

Levels below are the role permission levels: Read, Modify and Full (see [Permissions](02-permissions-who-can-do-what.md)). "Client access" means a user limited to some clients can act only on those clients.

### Clients and the ledger rule

| Action | Who | What happens | Undo |
|---|---|---|---|
| Archive client (also bulk) | **Client** Modify, client access | Hides the client. The single action also switches off every active recurring invoice of the client and writes a history line "Recurring Invoice inactive as client archived". The bulk archive only hides the client; it does not touch recurring invoices | **Restore** (Client Modify) shows the client again. It does **not** switch the recurring invoices back on |
| Delete client with no financial record | **Client** Full, **Sales** Full and **Financial** Full, client access | Deletes the client and, in the same action, its contacts, assets, domains, certificates, documents, files, folders, locations, credentials, networks, draft quotes, draft invoices, recurring tickets, services, software, tickets with replies, vendors, trips, calendar events, shared links, API keys, notifications and uploaded files | None. Restore a backup |
| Delete client that has financial records | The same permissions, **and** an administrator, **and** the extra confirmation (second step in the delete dialog) | The audit trail first records the counts and totals (invoices, payments, revenues). If that cannot be written the delete is refused. Then everything above is deleted, including invoices, payments, revenues, recurring invoices, quotes and trips | None. Restore a backup |
| Same, without the confirmation or not an administrator | | Refused. The refusal is written to the audit log. The message says to archive the client instead | Nothing changed |

What counts as a financial record: non-draft invoices, any payment on the client's invoices, revenues, recurring invoices, non-draft quotes and trips. A client with only draft invoices and draft quotes counts as having none.

The client's **activity log is not deleted** with the client. Only retention ages it out.

### Other records

"Archive" hides the record. "Delete" is a permanent database delete unless the table says otherwise.

| Record | Archive and restore | Delete | Note |
|---|---|---|---|
| Contact | Client Modify. Archive also archives the contact's portal login and clears the Important, Billing and Technical flags. Restore brings back the contact and the login, but not the flags | Client Full. Also deletes the portal login. Permanent | |
| Location | Client Modify | Client Full. Permanent | |
| Asset | Support Modify. Archive hides the asset; the agent keeps working | Support Full: **Move to Trash**, then **Delete permanently** from the Trash. See [The asset Trash](#the-asset-trash) | Every asset delete goes through the Trash, except deleting its whole client |
| Domain, certificate, network, network drive, printer, rack | Support Modify | Support Full. Permanent | Bulk archive of domains needs Support Full |
| Software | Archive: Support Modify. Archiving also removes its device and user license links. No restore action was found in the code | Support Full. Permanent | |
| Document | Support Modify. Archive removes the document's links to assets, contacts, vendors, services, software and files; restore does not relink them | Support Full. Also deletes all versions and uploaded files | |
| File | Support Modify | Support Full | |
| Project | Support Modify | Support Full. Permanent | |
| Credential | Credential Modify | Credential Full. Permanent | |
| Vendor | Client Modify for a client's vendor, otherwise Financial Modify | Client Full or Financial Full. Permanent | |
| Product | Sales Modify | Sales Full. Permanent | |
| Account | Financial Modify. No restore action was found in the code | Financial Full. Permanent | |
| Ticket | none | Support Full. Only a ticket that is not closed is deleted, with its replies, chat, attachments and files. A closed ticket is left as it is and nothing is shown | Close a ticket instead of deleting it |
| Invoice | none | Sales Full. Refused when the invoice is Paid or has any payment. Stocked lines go back to stock. Permanent | Delete the payment first if it was a mistake |
| Payment | none | Sales Full and Financial Full. The invoice status is recalculated: Sent if no payment remains, Partial if part is still paid, Paid if the remaining payments still cover it. Amount, date and account are kept in the audit trail | |
| Quote, recurring invoice | none | Sales Full. Permanent | |
| Expense, revenue, transfer, trip | none | Financial Full. Permanent | A transfer delete removes its two linked entries |
| Recurring expense | none | Financial Modify. Permanent | Lower level than the other money deletes |
| Contract | none | "Delete" needs Sales Full. It only archives the contract and pauses its linked recurring invoices. No restore action was found in the code | |
| Knowledge base article or category, structured document | none | "Delete" needs KB Full (articles, categories) or Support Full (structured documents). It only archives. No restore action was found in the code | A KB article **version** can be restored |
| Opportunity, campaign, segment | none | Sales Full. Permanent | Use **Lost** for a deal you want to keep |
| Staff user | Administrator. Archive replaces the password with a random one, clears the stored personal encryption key, ends API tokens, remember-me cookies and sessions, and reassigns open tickets | none | Restore needs an administrator and a role; a new password is needed to sign in again. See [Encryption keys](05-encryption-keys-and-the-vault.md) |

### The asset Trash

- **Archive** an asset: it is hidden at once. Its agent device is not touched. If the asset is still archived and not in the Trash after **30 days** and the device is live, the daily part of the job retires the device. **Unarchive** cancels that.
- **Move to Trash** (Delete): the asset is hidden everywhere and the 30-day clock starts. Nothing happens to the agent yet. **Restore from Trash** (Support Full) puts the asset back, and does not bring back a retired or revoked device.
- **Delete permanently**, from the Trash: asks you to type the asset name, revokes a live agent device first, then deletes the asset.
- After **30 days** in the Trash, the job revokes the device (reason "asset in trash for 30 days") and deletes the asset. If remote management is off or the device service refuses, nothing is deleted. The reason shows on the Trash page as "waiting" and the job tries that asset again the next calendar day.
- 30 days is built in. It is not a setting. The job handles up to 100 assets per pass per step. Each action writes an audit row.

Deleting a **client** removes its assets with a direct delete. The Trash and the device revoke are not used on that path. What happens to the agent devices of those assets is not verified.

### Automatic clean-up

These run inside the main cron job ([Scheduled jobs and cron](19-scheduled-jobs-and-cron.md)). All of them stop if cron is off.

| What | How long | Setting |
|---|---|---|
| Activity, app and sign-in logs | **Log retention** days. 90 on a new install, 2555 on installs upgraded from older versions. 0 keeps everything | Security: [Log retention](../reference/04-users-roles-and-security.md#preset-and-retention) |
| Audit trail | **Audit trail retention** days. Default 365. Never below 90 for a value of 1 or more, and never below a compliance preset or the endpoint execution audit floor. Pruned oldest first and only while the chain verifies | Compliance: [Preset and retention](../reference/04-users-roles-and-security.md#preset-and-retention) |
| Webhook delivery log and finished jobs (RivetCore tables) | The activity-log horizon, with their own floors | same chapter |
| Dismissed notifications | 90 days after dismissal | none |
| Outgoing mail queue rows | 90 days after queuing | none |
| Mail intake: unfinished counters, alert de-duplication rows | 30 days and 90 days | none. Quarantined mail stays until an administrator dismisses it |
| Queued webhooks, delivered or failed | 30 days | none |
| Domain change history | Newest 25 entries per domain | none |
| Remember-me cookies | The remember-me lifetime | Security settings |
| Sign-in session list | Active rows quiet for over 30 days; revoked (ended) rows after 100 days | none |
| Used up or expired shared links, expired password reset links | At the next run | none |
| Ticket views (edit collision marker) | Emptied at every run | none |
| In-app backups on the server | After each successful backup, only the newest **Keep last N backups** zips (manual and automatic together) are kept (7 by default, 1 to 90). No backup, no pruning | [Backups](../reference/10-operations-and-maintenance.md#backups-scheduled-backups) |
| Endpoint agent check-ins, job history, logs and similar | Their own settings | [Endpoint agent reference](../reference/08-endpoints-and-rmm-a.md) |

A retention of 0 means keep everything. Lowering a number deletes older rows at the next run, and they cannot be recovered.

### Things that retire but never delete

The optional automatic retire of stale RMM assets (off by default) archives an asset whose RMM links have been silent for the chosen number of days and queues it for review. It deletes nothing, and a device that reports again is restored by the next run. It runs once a day.

### What can go wrong

- Archive a client by mistake, then restore it: the recurring invoices stay off. Switch them back on one by one.
- Delete a client that you meant to archive. With no financial record nothing stops it. Use a backup.
- Trash page shows "waiting": the agent device could not be revoked, usually because remote management is off. Turn it on, or restore the asset.

### Not verified

- No restore control for archived software, accounts, contracts, KB articles or structured documents was found in the code. A page may exist that this review did not find.
- Deleting a client leaves its CRM activities and opportunities behind as orphan rows (no foreign key, no delete in the handler).
- Whether deleting a client removes the endpoint agent devices of its assets.

## Related guides

- [Assets: archive, Trash, retire and revoke](../11-assets.md#the-trash)
- [Clients, contacts and locations](../03-clients-contacts-locations.md)
- [CRM: from lead to client](17-crm-lead-to-client.md)
- [Audit log and the chain](06-audit-log-and-chain.md)
- [Compliance and retention presets](../35-compliance-admin.md#choose-a-retention-preset)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md#preset-and-retention)
- [Reference: operations and maintenance](../reference/10-operations-and-maintenance.md)
