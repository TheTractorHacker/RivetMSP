# CRM: from lead to client

## In one minute

A lead in RivetMSP is not a separate record. It is a client row with a "lead" flag switched on, plus four sales fields: source, status, owner and score. Converting a lead switches the flag off and sets the status to **Converted**. Nothing is copied or moved, so the contacts, locations, opportunities and activity notes that were attached to the lead are still attached to the same record, now listed under **Clients**.

Conversion does not fill in anything a client needs for billing. You still enter the hourly rate, payment terms and tax ID yourself in Edit Client (the Billing tab appears only when the accounting module is on). It does not create a quote or an invoice, and winning an opportunity does not convert a lead either: the two are independent.

Follow-up reminders on logged activities are sent by the scheduled jobs. If the main cron job is not running, no reminder arrives.

## How it works

![A flow chart of a CRM lead: creating the lead, the permission check and stage change, what Convert does, and how a follow-up reminder is sent by cron](diagrams/d14-crm-lead-to-client.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2 | agent/post/client.php, handler add_client (client_lead and the lead fields are saved with the client) |
| 3, 4, 6, 7, 8 | agent/ajax.php, handler lead_set_status (board drag and drop: CSRF check, Client Modify, client access, only an unarchived row with client_lead = 1) |
| 8 (list action) | agent/post/client.php, handler convert_lead (Client Modify, client access, sets client_lead = 0 and client_lead_status = 'Converted', audit action Convert) |
| 9, 10 | same handlers: no other column is written |
| 11, 12 | agent/crm_ajax.php, handler log_activity (table crm_activities) |
| 13 to 16 | cron/crm_reminders.php (required from cron/cron.php); notifyUser and appNotify in functions.php |

</details>

### The same flow as text

1. **You:** Add a lead: New Lead with Is Lead ticked → go to step 2.
2. **Database:** One client row flagged as a lead, with source, stage, owner and score (stored data) → go to step 3.
3. **You:** Drag the card to a stage on the board (or use Convert to Client in the list menu) → go to step 4.
4. **RivetMSP:** Allowed? Client Modify, access to this client, valid page token (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Refused: nothing changes
6. **RivetMSP:** Is the new stage Converted? → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Stage saved. It is still a lead
8. **RivetMSP:** Switch the lead flag off, set status Converted, write an audit row. Same record, nothing copied → go to step 9.
9. **RivetMSP:** Listed under Clients. Contacts, locations and deals keep their client → go to step 10.
10. **You:** Fill in the hourly rate, payment terms and tax ID in Edit Client (the Billing tab appears only when the accounting module is on)
11. **You:** Log an activity on a contact with a Reminder time → go to step 12.
12. **Database:** Activity saved with its reminder time (stored data) → go to step 13.
13. **Cron:** Reminder time passed, not completed, not yet reminded? → no: go to step 14; yes: go to step 15.
14. **Cron:** Nothing yet. Checked again on the next main cron run
15. **RivetMSP:** Notify the owner; with no owner, notify all staff who can see the client → go to step 16.
16. **Database:** Mark as reminded, so it never fires twice

## Details

### What conversion changes, and what it does not

| Item | After conversion |
|---|---|
| Lead flag | Off. The record leaves the Leads list and the board and appears under **Clients** |
| Lead Status | **Converted**. Lead Source, Lead Owner and Lead Score keep their values |
| Contacts, locations, opportunities, activities, tickets | Unchanged. They belong to the same client record |
| Hourly rate, payment terms, tax ID, billing contact | Unchanged. Not set by conversion |
| Quotes, invoices, contracts | None are created |
| Audit log | One row, action **Convert** |

### Two ways to convert, with one difference

Dragging a card onto the **Convert to client** bar (board) and **Convert to Client** in the row menu (list) have the same result. They differ in one check. The board refuses a row that is not an unarchived lead ("Lead not found"). The list menu item is shown only for unarchived leads. The handler itself does not check, so a crafted request can convert any client the user may modify, including an archived one.

Only these two actions convert. Setting **Lead Status** to **Converted** in the Edit Client form changes the label only. It does not turn the lead flag off, writes an Edit audit row (not Convert), and the record stays a lead and shows in the **New** column of the board.

### Undo

There is no Undo. Editing the client and ticking **Is Lead** again turns the flag back on, but the status stays **Converted**, and a lead with that status is shown in the **New** column of the board.

### Who can do it

- Add, edit, move, convert, archive and restore a lead: **Client** Modify, and access to that client if your role is limited to some clients ([Permissions](02-permissions-who-can-do-what.md)).
- Delete a lead: the same rules as deleting a client, see [Data retention, archive, trash and delete](18-data-retention-archive-trash-delete.md#clients-and-the-ledger-rule).
- Opportunities: **Sales** Modify to add and edit, **Sales** Full to delete. Deleting an opportunity is permanent.

### Reminders

- Logging an activity needs **Client** Modify. A reminder is optional.
- The job finds activities whose reminder time has passed, that are not marked complete and that have not been reminded. It notifies the person who logged the activity (**CRM Follow-up** in the bell). With no owner it notifies every active staff user who may see that client (administrators, unrestricted users and users whose client list includes it), except those who muted the category. Then it stamps the row, so each reminder fires once.
- It runs inside the main cron job, which runs about every 5 minutes. The file header says "hourly"; the code has no hourly limit, so the real timing is the main job's schedule. It can also be run by hand with `php cron/crm_reminders.php`.
- It needs **Enable Cron Job** on ([reference chapter 02](../reference/02-mail-and-notifications.md#enable-cron-job)), because the main job exits without it. Run by hand it does not check that switch.
- Completing an activity (**Mark Complete**) before the time passes stops the reminder.
- Deleting a client does not delete its CRM activities or opportunities: there is no foreign key and the delete handler does not remove them. They stay as orphan rows, and the reminder job can still fire for them.

### Not verified

- Behaviour with a live mail or SMS service: the reminder is an in-app notification only, and nothing here sends email.

## Related guides

- [Leads, opportunities and the sales pipeline](../21-crm-leads-and-pipeline.md)
- [Clients, contacts and locations](../03-clients-contacts-locations.md)
- [Campaigns and segments](../22-campaigns-and-segments.md)
- [Data retention, archive, trash and delete](18-data-retention-archive-trash-delete.md)
- [Scheduled jobs and cron](19-scheduled-jobs-and-cron.md)
- [Reference: mail and notifications settings](../reference/02-mail-and-notifications.md#enable-cron-job)
