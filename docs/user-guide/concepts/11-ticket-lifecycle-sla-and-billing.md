# Ticket lifecycle, SLA and billing

## In one minute

A ticket records a piece of work for a client. This page follows it from creation to an invoice. Two clocks and one flag matter. The **SLA clock** counts business time toward a response due date and a resolution due date, and it can be paused. The **Billable** flag says whether the work is chargeable. A ticket is **Ready to bill** when it is closed, billable and not yet on an invoice.

Some rules are set once and then followed everywhere. A category can switch the SLA off or default tickets to non-billable. A status can pause the clock. A required worksheet or an outtake form (a hand-over form the customer signs) stops a ticket from closing until it is done.

A due date is not a fixed number of hours after creation. It is a number of minutes of business time, so nights, weekends and holidays do not count when a calendar is set, and time spent in a waiting status is added back. The due dates are saved on the ticket and change only when the ticket is recalculated, not when you edit a policy.

The invoice is built from the logged time, not from the lines on the **Charges** card. Read the Details before you rely on charges for billing.

## How it works

### From creation to close

![A flow chart of a ticket from creation to close: category rules, SLA exempt check, policy choice, due dates, pausing and the close checks](diagrams/d08-ticket-sla.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | agent/post/ticket.php (create handler); includes/ticket_category_rules.php, function ticketCategoryBillableForNewTicket; includes/load_global_settings.php (config_ticket_default_billable) |
| 3, 4 | includes/ticket_category_rules.php, function ticketCategoryApplyOnCreate; includes/ticket_flags.php; includes/sla_functions.php, function recalculateTicketSla (ticket_counts_sla = 0) |
| 5 | agent/post/ticket.php (create handler), src/Mcp/McpWriteActions.php and includes/rmm_functions.php (when the RMM setting is on) call recalculateTicketSla; functions.php addTicket, api/v1/tickets.php, client/post.php and cron/cron.php (recurring tickets) do not |
| 6 | agent/post/ticket.php, handlers edit_ticket, edit_ticket_priority, bulk_edit_ticket_priority (quick_priority_ticket does not recalculate); includes/sla_functions.php, slaResumeFromPause |
| 7 | includes/sla_functions.php, function slaGetPolicyForTicket |
| 8 | includes/sla_functions.php, functions recalculateTicketSla, slaPolicyTargetsForPriority, slaAddBusinessSeconds, slaLoadCalendar |
| 9 | agent/post/ticket.php (reply handler, Public only; resolve, merge and bulk handlers stamp it regardless of type) |
| 10, 11 | includes/sla_functions.php, functions slaFlaggedPauseStatusIds, slaPauseStatusIds, slaAccruePause, slaResumeFromPause, slaSyncPause, slaReconcilePauses; cron/cron.php |
| 12, 13 | functions.php, function ticketCloseBlockReason (open tasks only with $with_tasks = true: Resolve, Close, bulk resolve); agent/post/ticket.php (reply and resolve handlers) |
| 14 | agent/post/ticket.php (a reply with status Resolved, remapped to 5, sets ticket_resolved_at and ticket_closed_at; system reply "Ticket closed." with 00:01:00) |

</details>

### The same flow as text

Monitoring (RMM) tickets start with Count toward SLA off unless the RMM setting turns it on, and then get due dates at creation.

Monitoring (RMM) tickets start with Count toward SLA off unless the RMM setting turns it on, and then get due dates at creation.

1. **You:** A ticket is created: agent, portal, email, API, recurring or monitoring → go to step 2.
2. **RivetMSP:** Billable starts from the form or Default to Billable; a Non-billable category forces No → go to step 3.
3. **RivetMSP:** Category flagged SLA exempt, or ticket created with Count toward SLA off? → yes: go to step 4; no: go to step 5.
4. **RivetMSP:** No SLA: no due dates, never at risk or breached
5. **RivetMSP:** Created by an agent in the app, by the remote assistant (MCP), or by monitoring with RMM tickets count toward SLA on? → yes: go to step 7; no: go to step 6.
6. **RivetMSP:** No due dates yet: set on the first edit, priority change (not the quick list control), pause resume, Count toward SLA switch-on or category change → when recalculated: go to step 7.
7. **RivetMSP:** Pick the policy: the one kept on the ticket, the client's own, else the company default → go to step 8.
8. **Database:** Response due and Resolution due = start + target minutes of business time + time paused (stored data) → go to step 9.
9. **You:** Work the ticket: replies, notes, time, charges. First public reply records the first response (resolve, merge or bulk reply also stamp it) → go to step 10.
10. **RivetMSP:** Status flagged Pauses the SLA clock? → yes: go to step 11; no, ready to close: go to step 12.
11. **RivetMSP:** Clock frozen. When the status changes, the paused business time is added back to the due dates → work goes on: go to step 9.
12. **RivetMSP:** Unsigned outtake form, unfinalized required worksheet, or (Resolve and Close buttons, bulk resolve) open tasks? (security check) → yes: go to step 13; no: go to step 14.
13. **RivetMSP:** Resolve refused until the customer signs, the worksheet is finalized and tasks are done
14. **RivetMSP:** Closed (Resolve button or a reply with status Resolved): resolved and closed times set; a one-minute system note is logged when an agent closes it

### How due times are counted

![A flow chart of how a due date is counted: policy choice, target minutes, business calendar walk, saving, and the pause loop](diagrams/d08c-sla-due-date-math.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | includes/sla_functions.php, function recalculateTicketSla; callers listed under the flow above |
| 2, 3 | includes/sla_functions.php, recalculateTicketSla (ticket_counts_sla = 0 branch) |
| 4 | includes/sla_functions.php, functions slaGetPolicyForTicket, slaLoadPolicyRow |
| 5, 6 | includes/sla_functions.php, functions slaPolicyTargetsForPriority, recalculateTicketSla (contract fallback) |
| 7 | includes/sla_functions.php, recalculateTicketSla (created_ts, ticket_sla_paused_seconds) |
| 8, 9, 10 | includes/sla_functions.php, functions slaLoadCalendar, slaAddBusinessSeconds |
| 11 | includes/sla_functions.php, recalculateTicketSla (UPDATE tickets) |
| 12, 13 | includes/sla_functions.php, functions slaAccruePause, slaSyncPause, slaReconcilePauses, slaPauseStatusIds |
| 15 | includes/sla_functions.php, functions slaResumeFromPause, slaBusinessSecondsBetween |

</details>

### The same flow as text

1. **RivetMSP:** Due dates are recalculated: edit, priority change (ticket page, edit form or bulk; not the quick list control), pause ends, switch-on, category change → go to step 2.
2. **RivetMSP:** Count toward SLA off for this ticket? → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Due dates and policy cleared: no SLA
4. **RivetMSP:** Pick the policy: stored on the ticket, the client's own, else the default (archived ones skipped) → go to step 5.
5. **RivetMSP:** Policy target above 0 minutes for this priority? (checked for response and resolution separately) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Use the contract's hours as plain clock hours, plus time paused; empty if none → go to step 11.
7. **RivetMSP:** Total = target minutes as seconds + business seconds already spent paused, counted from the SLA start (creation, or the chosen start-from-now time) → go to step 8.
8. **RivetMSP:** Policy has a calendar with at least one open window? → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Count every second: due = start + total → go to step 11.
10. **RivetMSP:** Walk forward day by day: skip holidays and closed days, spend the total only inside open windows → go to step 11.
11. **Database:** Response due, Resolution due and the policy are saved on the ticket (stored data) → go to step 12.
12. **RivetMSP:** Ticket in a status that pauses the clock? (checked on a status change, ticket page view or cron) → yes: go to step 13; no: go to step 14.
13. **RivetMSP:** Pause start is stamped; the saved due dates stay as they are while paused → go to step 15.
14. **RivetMSP:** Nothing changes
15. **RivetMSP:** On leaving that status: business seconds between pause start and now are added to the paused total → recalculate: go to step 1.

Worked example. A calendar is open Monday to Friday, 09:00 to 17:00, with Monday 21 December 2026 as a holiday. A policy gives a 240-minute response target. A ticket created on Friday 18 December at 16:00 gets 1 hour on Friday, nothing on the weekend or the holiday, and the last 3 hours on Tuesday, so the response is due Tuesday 22 December at 12:00. If the ticket then waits in a pausing status from Monday 14 December 10:00 to Tuesday 15 December 10:00 (a different ticket), the paused time counts as 7 hours on the first day plus 1 hour on the second, 8 hours, and its due date moves out by 8 business hours. These figures were checked by running the calculation functions on those dates.

### From closed ticket to invoice

![A flow chart of billing: time and charge lines, who may change Billable, the Ready to bill test, and the Invoice button](diagrams/d08b-ticket-billing.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | agent/post/ticket.php (reply handler: labor type chosen, Charge now posted, time above zero, ceil to 0.5, ticket_charges insert; Show Ticket Charges is not tested) |
| 4 | agent/post/ticket.php, handlers add_ticket_charge, edit_ticket_charge, delete_ticket_charge (archived, not removed) |
| 5, 6 | agent/post/ticket.php, handler edit_ticket_billable_status (module_support 2 and module_sales 2); includes/ticket_category_rules.php, ticketBillableSetExplicit |
| 7 | functions.php, ticketCloseBlockReason |
| 8, 9, 10 | agent/includes/dashboard_today.php (ticket_closed_at, ticket_billable = 1, ticket_invoice_id = 0) |
| 11, 12, 13 | agent/post/ticket.php, handler add_invoice_from_ticket; agent/modals/ticket/ticket_invoice_add.php; functions.php, roundToNearest15; includes/billing_guards.php, invoiceChangeBlockReason |

</details>

### The same flow as text

1. **You:** Log time on a reply, with a labor type chosen → go to step 2.
2. **RivetMSP:** Labor type chosen, Charge now ticked and time logged above zero? (Show Ticket Charges only hides the box) → yes: go to step 3; no: go to step 4.
3. **Database:** Charge line saved: hours rounded up to the next half hour (minimum 0.5) times the labor type rate (stored data) → go to step 4.
4. **You:** Optionally add or edit charges by hand (the card hides the buttons once the ticket is resolved) → go to step 5.
5. **RivetMSP:** Changing Billable needs Modify on tickets and on quotes and invoices (security check) → allowed: go to step 6.
6. **Database:** Billable saved and marked as set by a person, so a later category change keeps it (stored data) → go to step 7.
7. **You:** Close the ticket once outtake forms are signed and required worksheets finalized → go to step 8.
8. **RivetMSP:** Closed, billable, not archived and not linked to an invoice (dashboard tile test)? → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Not counted as Ready to bill
10. **RivetMSP:** Ready to bill: dashboard estimate is logged time times client hourly rate → go to step 11.
11. **RivetMSP:** Invoice button needs Modify on both modules; a paid invoice cannot be added to (security check) → allowed: go to step 12.
12. **Database:** One invoice line: time rounded to the nearest 15 minutes times the client's hourly rate (stored data) → go to step 13.
13. **RivetMSP:** Ticket linked to the invoice and leaves Ready to bill

*Note: Lines on the Charges card are not copied to the invoice.*

*Note: Lines on the Charges card are not copied to the invoice.*

## Details

### Billable

- A new ticket starts as billable when the form's **Mark Billable** box is ticked, or, for tickets that arrive by email or the portal, from the setting **Default to Billable** ([reference chapter 03](../reference/03-tickets-and-service-desk.md#ticket-settings)). A category flagged **Non-billable** forces **No** for new tickets in it ([reference chapter 03](../reference/03-tickets-and-service-desk.md#sla-exempt-and-non-billable)).
- When a person sets Billable by hand (the **Billable** pop-up, the edit form when the value actually changes), the ticket is marked as set by a person. A later category change then leaves it alone. This needs **Modify** on both the ticketing module and the quotes and invoices module.
- The line is hidden unless **Show Invoicing / Accounting** is on ([reference chapter 01](../reference/01-general-and-appearance.md#modules)). **Show Ticket Charges (Billing)** controls the Charges card and the **Charge now** box. It only hides them: the server does not check it, and creates a charge whenever a labor type is chosen, Charge now is posted and time is logged above zero.

### Time and charges

- Time logged on a reply is stored on that reply. With a labor type chosen and **Charge now** ticked, a charge line is created: the logged time rounded **up** to the next half hour (minimum 0.5) times the labor type's rate ([reference chapter 03](../reference/03-tickets-and-service-desk.md#labor-type-rate)). Fifty minutes becomes 1.0.
- One-minute system notes are added when an agent closes or resolves, assigns, merges, bulk-changes priority, creates an invoice or quote, or schedules; a single priority change does not add one. That minute counts in the ticket's total. Notes added by mail handling, the remote assistant (MCP) and automation log none.
- The Charges card hides Add, Edit and Delete once the ticket is resolved; the server does not enforce this. Delete hides the line (it is archived).
- **Charges and invoices are separate.** The **Invoice** button builds one invoice line from the ticket's total time (rounded to the nearest 15 minutes) and the client's hourly rate ([reference chapter 01](../reference/01-general-and-appearance.md#client-hourly-rate)). Nothing copies the Charges card onto the invoice, and no code in this release sets a charge's invoiced date, so the **Ticket Charges** report keeps showing every charge as uninvoiced. Choose one method per ticket. Details of the pop-ups: [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md).
- The screen text under the quantity box says "rounded up". The code rounds to the nearest quarter hour: 7 minutes 30 seconds or less rounds down.

### Invoice from a ticket

The Invoice button does not itself check that the ticket is closed, billable or not already invoiced. Quantity and price are editable fields, prefilled from the logged time and the client's rate. The invoice picker lists only Draft invoices (the server refuses only a Paid one). Time on archived replies is left out of the total.

**Created by API or MCP.** Tickets created through the API or the remote assistant (MCP) are always non-billable; **Default to Billable** is ignored for them.

### Ready to bill

A ticket is Ready to bill when it is closed, billable, not archived, and has no invoice. The dashboard tile is shown only to people with the money permission. The dashboard figure multiplies logged time by the client's hourly rate, so it is an estimate. It ignores the Charges card. The dashboard tile tests closed, billable, not archived, no invoice. The **Billable, not yet invoiced** list ignores status, so open tickets appear. The **Unbilled Tickets** report ([Reports](../23-reports.md)) groups by creation year and does not exclude archived tickets. Deleting an invoice clears the link on its tickets, which puts them back on the list.

Included hours on a contract are tracked and shown (a flat 0.5 h per Remote ticket and 1 h per Onsite ticket per month) but never change what is billed ([Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md)), so time worked inside a managed plan stays billable unless someone marks the ticket **No** or uses a Non-billable category.

### Worksheets, outtake forms and signing

- A **worksheet** is a checklist filled in on the ticket. When it is marked **Is Required** it acts as an outtake worksheet: the ticket cannot be resolved or closed until it is finalized.
- An **outtake form** is a hand-over document. The customer signs it on a private page that needs no sign-in, or in person on the technician's device. The ticket cannot be resolved while any outtake form is unsigned.
- The checks run on every way of closing: the Resolve button, a reply with status Resolved or Closed, bulk resolve, merge, and the automation actions Close ticket and Set status. The Resolve button, the Close button and bulk resolve also refuse a ticket with open tasks; the other paths check only outtake forms and required worksheets. Only a reply with status Resolved resolves and closes the ticket (times set, one-minute note); the code was not confirmed to set the times for a reply that selects Closed. A blocked automation action is skipped and recorded in the activity log.
- A signed worksheet can no longer be edited or deleted. The customer's signing link is private to that form; see [Guest links](../33-guest-links.md).

### SLA: how the due dates are worked out

1. **No SLA at all** when the ticket's **Count toward SLA** switch is off, or its category is flagged **SLA exempt**. Such a ticket has no due dates and no policy, and this beats every other rule, including pausing. Tickets made from monitoring alerts start with the switch off unless **RMM tickets count toward SLA** is on ([reference chapter 09](../reference/09-integrations-automation-ai.md#alert-tickets-extra-settings-no-field-scan-entries)). Turning the switch on lets the agent start the clock from now or from creation ([Service Desk: Tickets](../05-service-desk-tickets.md#the-two-switches-count-toward-sla-and-email-notifications)).
2. **Which policy.** The policy already stored on the ticket, if it still exists and is not archived. Otherwise the policy for the ticket's client, otherwise the company default policy, otherwise none. The guide and screens also mention a contract's own policy; the code looks for one but the database has no such field, so that step never applies in this release.
3. **Targets.** Each policy has a response and a resolution target in minutes for Low, Medium and High. Critical and any other priority use the High targets. A blank target falls back, field by field, to the contract's hours for that priority, counted as plain clock hours from the start plus the time already spent paused. With no contract hours either, that due date stays empty.
4. **Business time.** With a calendar, only open windows on non-holiday days count. A policy with no calendar, or a calendar with no open windows, counts every minute. The due date is the start plus the target plus the business time already spent paused, walked forward through the open windows. The start is the ticket's creation time, or the chosen "start from now" time.
5. **Pausing.** A status flagged **Pauses the SLA clock** ([reference chapter 03](../reference/03-tickets-and-service-desk.md#pauses-the-sla-clock)), or listed on the policy, freezes the clock. When the ticket leaves that status, the business time spent paused is added to the ticket and the due dates are recalculated. A paused ticket counts as breached only if it was already past due when it was paused. Closed tickets are never paused.
6. **First response.** The first Public reply stamps the first response. Resolving, merging or sending a bulk reply on a ticket with no first response also stamps it.
7. **Keeping the pause correct.** Status changes by agents, the API and automation sync the pause at once. A status change made by an email reply is repaired the next time someone opens the ticket or the cron job runs. The cron job also checks open tickets and repairs at most 2000 mismatched tickets per run. SLA events are recorded in the ticket's SLA history. A policy target of 0 is treated as blank.

### Business time, holidays and policy changes

- **What counts.** Only the open windows of the policy's calendar, on days that are not holidays. A holiday closes the whole day. A day with no window is closed. A calendar can hold more than one window per day in the database, but the edit screen saves one window per day.
- **No calendar means every minute counts.** That is the case for a policy set to 24/7, for a policy whose calendar was deleted (deleting a calendar sets its policies to 24/7; the default calendar cannot be deleted until another is set as default), and for a calendar that has no open windows. The calendar marked **Default** is only the one pre-selected when you create a policy; the calculation does not use it on its own ([reference chapter 03](../reference/03-tickets-and-service-desk.md#business-hours-calendars)).
- **Times are in the application time zone.** The calendar's **Timezone** field is saved and shown but not used by the calculation: open and close times are read in the time zone set under company settings ([reference chapter 01](../reference/01-general-and-appearance.md#timezone)). See [Ticketing setup and templates](../37-ticketing-setup-and-templates.md#business-hours-and-holidays).
- **Holidays** added to a calendar are copies of the catalog entry, so later edits to the catalog do not change that calendar. Adding or removing a holiday does not move due dates already saved.
- **Pause time is measured in business time too.** When the ticket leaves a pausing status, the business seconds between the pause start and now (using the policy's calendar) are added to the ticket and the due dates are recalculated. While a ticket is paused its saved due dates are not moved; the screens freeze the countdown at the pause moment.
- **What a policy change does to open tickets.** Saving, archiving or setting a policy as the default does not recalculate any ticket. Each ticket keeps the due dates it has until something recalculates it (an edit, a priority change made on the ticket page, the edit form or the bulk action, a pause ending, the Count toward SLA switch or a category change). A priority change made with the quick priority control on the list or board does not recalculate, so open and save the ticket afterwards. When it is recalculated, a ticket that already holds a policy uses that policy, with its current targets and calendar, so changing the default policy does not move tickets that already have one. If the stored policy has been archived, the ticket falls back to the client's policy or the default. Changing the **Pauses the SLA clock** flag on a status does bring open tickets in that status into line at once.
- **Targets and priorities.** A target of 0 or blank is ignored for that field and the contract's hours are used if there are any. Critical and any other priority use the High targets.
- **Very long targets.** The calculation looks ahead at most 4000 days; if a target runs beyond that, the rest is added as plain clock time.
- **The "Outside hours" label.** On the ticket page a running timer whose calendar is closed right now shows **Outside hours**. The server's current time is used.

Targets are set under Administration → Ticketing → SLA policies, calendars and holidays ([reference chapter 03](../reference/03-tickets-and-service-desk.md#sla-targets-and-calendars); step by step in [Ticketing setup and templates](../37-ticketing-setup-and-templates.md#set-response-and-resolution-targets-sla-policies)).

### What goes wrong

| Symptom | Cause | What to do |
|---|---|---|
| An email, portal, API or recurring ticket shows no due dates | Tickets created by an agent in the app, by the remote assistant (MCP), or by monitoring when RMM tickets count toward SLA is on get due dates at creation. Others get them on the first edit, priority change (ticket page, edit form or bulk; not the quick list control), pause resume, Count toward SLA switch-on, or category change (not verified on a live install) | Open the ticket, save it, and check; if you depend on this, create the ticket from the app |
| Calendar hours look wrong by some hours | The calendar's **Timezone** value is saved and shown, but the calculation uses the application's own time zone (Settings, Timezone) | Set the application time zone to the one your hours are in ([reference chapter 01](../reference/01-general-and-appearance.md#timezone)) |
| A closed ticket is not in Ready to bill | Not billable, already linked to an invoice, or archived | Check the Billable line and the invoice link |
| Resolve is refused | An unsigned outtake form or an unfinalized required worksheet | Get the signature or finalize the worksheet |
| A ticket closed by the automation action Close ticket has no resolved time | That action sets the closed time and status only | See the note on the automation page |

**Who can change it.** Ticket work needs the ticketing module at **Modify**. Billable, quote and invoice buttons also need **Modify** on quotes and invoices. SLA policies, calendars, statuses, categories and labor types are administrator pages. Permissions are explained in [Permissions](02-permissions-who-can-do-what.md).

**Not verified.** None of this was run against live data for this page. The statements come from reading the code.

## Related guides

- [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md)
- [Service Desk: Tickets](../05-service-desk-tickets.md)
- [Ticketing setup and templates](../37-ticketing-setup-and-templates.md)
- [Reference: tickets, SLA, catalog and request settings](../reference/03-tickets-and-service-desk.md)
- [Mail in and out](10-mail-in-and-out.md)
- [Workflows and the automation log](12-workflows-and-the-automation-log.md)
- [Products, quotes and invoices](../15-products-quotes-invoices.md)
