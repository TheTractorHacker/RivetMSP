# Tickets, SLA, catalog and request settings: settings reference

This chapter lists every setting that shapes the service desk in RivetMSP: the ticket defaults, ticket statuses, labor types, automation rules, SLA policies, business-hours calendars, holidays, ticket categories and tags, and the service-desk templates (ticket templates, service catalog, canned responses, worksheet templates). The task-by-task explanations are in [Ticketing setup and templates](../37-ticketing-setup-and-templates.md), [Service desk: tickets](../05-service-desk-tickets.md), [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md), [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md) and [Dispatch, scheduling and calendar](../08-dispatch-scheduling-calendar.md). This chapter does not repeat them.

**How to read this chapter.** Each page or pop-up has a table with one row per setting: the label as it appears on screen, the default, and what it does. A few settings have a longer block below the table (a heading, then *What it affects*, *Default*, *Example*, *If set badly*, *See also*) because a wrong value costs money, breaks an SLA clock, hides tickets or is hard to notice. A row that has a block ends with a **Details** link. Where an add pop-up and an edit pop-up share a field, one row covers both. Example values are made-up demo data.

**Who can use these pages.** Every page here sits in Administration, which only administrators can open. Billing, SLA clocks and the service catalog are part of RivetMSP. The settings pages are hidden when **Settings → Modules → Show Ticketing** is off.

## Ticket settings

**Where:** Administration → Settings → Ticketing. **Permission:** administrator (whole Administration area). **Turn on:** Settings → Modules → Show Ticketing. **Save:** one **Save** button at the bottom; the page checks the form again on the server.

![Ticket settings page](../images/reference/tickets/01-settings-ticketing.png)

*Figure 1: Settings → Ticketing. (1) Ticket Prefix. (2) Hours before resolved tickets close themselves. (3) CSAT switch.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Google review link** <!--f:settings_ticket.php#config_ticket_csat_google_review_url--> | empty | Optional HTTPS link. Clients who rate a ticket 4 or 5 stars see a "Leave us a Google review" button that opens it. [Details](#google-review-link) |
| **Ticket Prefix** <!--f:settings_ticket.php#config_ticket_prefix--> | `TCK-` on a new install (demo: `TCK-`) | Text put before the ticket number. The form accepts letters and hyphens only. Applies to tickets created from now on; old tickets keep their prefix. [Details](#ticket-prefix-and-next-number) |
| **Next Number** | last number plus one (demo: 359) | The number the next ticket gets. The box cannot go below the current value, so you can only skip ahead. No field marker: the scanner did not list it. |
| **Email-to-ticket parsing** <!--f:settings_ticket.php#config_ticket_email_parse--> | Off | Master switch for turning incoming mail into tickets. The cron job `cron_ticket_email_parser.php` must also be scheduled. Unknown-sender handling is per mailbox. [Details](#email-to-ticket-parsing) |
| **Default to Billable** <!--f:settings_ticket.php#config_ticket_default_billable--> | Off | Ticks the billable box on every new ticket. Shown only when the Accounting module is on. Categories marked **Non-billable** default to not billable (check the order of the two rules on a test ticket; not verified). |
| **Autostart Ticket Timer** <!--f:settings_ticket.php#config_ticket_timer_autostart--> | Off | On: the ticket timer starts by itself when a technician opens a ticket that has no timer running yet. Off: the timer waits until the technician presses start. |
| **Number of hours to auto close resolved tickets** <!--f:settings_ticket.php#config_ticket_autoclose_hours--> | 72 | Cron moves a Resolved ticket to Closed when it has had no update for this many hours, and emails the contact. [Details](#auto-close-resolved-tickets) |
| **Default Ticket Assignee** <!--f:settings_ticket.php#config_ticket_default_technician_id--> | Not Assigned | Active technician who gets every new ticket nobody else assigned (form field, recurring ticket, rule), provided that person may work the ticket (an administrator, or a role with Modify on ticketing, and not restricted to other clients; an internal ticket with no client goes only to someone with no client restriction). Otherwise the ticket stays unassigned. Leave blank for an unassigned queue. [Details](#default-assignee-category-and-status) |
| **Default Category** <!--f:settings_ticket.php#config_ticket_default_category_id--> | Not Categorized | Category given to a new ticket that has none (blank form, portal, API, email). If unset, a category named "Remote" is used when one exists. |
| **Default Status** <!--f:settings_ticket.php#config_ticket_default_status_id--> | Use New/Assigned logic | Forces one status on every new ticket. Unset keeps the normal rule: Assigned when a technician is set, otherwise New. |
| **Show Avg Resolution Time on the dashboard** <!--f:settings_ticket.php#config_dashboard_avg_resolution_enable--> | On | Shows or hides the average resolution time tile on the dashboard. |
| **Exclude project-linked tickets from Avg Resolution Time** <!--f:settings_ticket.php#config_avg_resolution_exclude_projects--> | On | Leaves project tickets out of that average, because long project work skews it. |
| **Enable CSAT ratings** <!--f:settings_ticket.php#config_ticket_csat_enable--> | On | Clients and guests can rate closed tickets with five faces, and rating links go into closing emails. [Details](#csat-ratings) |
| **Reminder email delay** <!--f:settings_ticket.php#config_ticket_csat_reminder_days--> | 3 days | Days after close before an unrated ticket gets one reminder. Minimum 1. |
| **Low-rating follow-up threshold** <!--f:settings_ticket.php#config_ticket_csat_low_rating_threshold--> | 2 (Unhappy or below) | A rating at or below this reopens the ticket for follow-up. Choices are 1 to 4. [Details](#csat-ratings) |
| **Email address to notify when new tickets are raised** <!--f:settings_ticket.php#config_ticket_new_ticket_notification_email--> | empty (demo: a dispatch address) | One address, ideally a shared mailbox, told about every new ticket. An invalid address is saved as empty without an error. |
| **Tickets Default View** <!--f:settings_ticket.php#config_ticket_default_view--> | List | What the Tickets page opens in: List, Compact or Kanban. |
| **Allow ticket ordering within its column** <!--f:settings_ticket.php#config_ticket_ordering--> | Off | Kanban: cards can be dragged into a chosen order within a column. Off: cards sort by priority, then id. |
| **Allow moving columns** <!--f:settings_ticket.php#config_ticket_moving_columns--> | On | Kanban: dragging a card to another column changes its status. Off: the board does not save status changes from dragging. |

#### Ticket Prefix and Next Number
- **What it affects:** the label on every new ticket, in the list, emails, the portal and invoices. The prefix is copied onto each ticket when it is created.
- **Default:** blank in the database schema; the installer or your set-up sets it. The demo uses `TCK-`.
- **Example:** prefix `HD-`, next number 1000: the next ticket is HD-1000.
- **If set badly:** two numbers cannot be made to repeat, but lowering Next Number is blocked in the form, so a typo such as 100000 cannot be undone from the screen. A prefix with digits or spaces is refused by the browser; the server does not check it again.
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md).

#### Email-to-ticket parsing
- **What it affects:** whether mailboxes create tickets. Turning it off stops all ticket creation from mail, for every mailbox.
- **Default:** Off.
- **Example:** on, with a connected support mailbox and cron running every 5 minutes: a mail from a known contact opens a ticket within minutes.
- **If set badly:** On without the cron job, nothing happens and no error shows. The old global "unknown senders" switch is gone; it is now **Parse unknown senders** on each mailbox.
- **See also:** [Mail intake and sending](../30-mail-intake-and-sending.md).

#### Auto-close resolved tickets
- **What it affects:** status changes from Resolved to Closed, the closing email and its rating links, and reports on closed tickets. Only tickets whose status is Resolved are touched.
- **Default:** 72 hours (database default).
- **Example:** 96: a ticket resolved on Monday morning closes on Friday morning if nobody touched it.
- **If set badly:** the form asks for at least 24, but the server stores any whole number. 0 closes a resolved ticket on the next cron pass. Very large numbers mean tickets never close. Needs the scheduler running.
- **See also:** [Service desk: tickets](../05-service-desk-tickets.md#statuses).

#### Default assignee, category and status
- **What it affects:** every ticket that arrives without those values, including tickets from the portal, email, API, recurring tickets and automation.
- **Default:** none of them set. A fresh ticket is New, or Assigned when a technician is on it.
- **Example:** Default Category "Remote" and Default Status unset: portal tickets land in Remote as New.
- **If set badly:** Default Status overrides New/Assigned for everyone, so a ticket created with a technician can still show as New (or as a closed-type status if you pick one). Default Assignee can bury work on one person who is on leave. A default assignee who is restricted to certain clients, or whose role cannot change tickets, is silently skipped for tickets they may not work, so a queue can look unassigned for some clients only.
- **See also:** [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md).

#### CSAT ratings
- **What it affects:** the rating links in closing emails, the rating box on the portal and guest ticket pages, and the reminder email. A low rating reopens the ticket.
- **Default:** enabled, reminder after 3 days, threshold 2.
- **Example:** threshold 3 ("Okay or below"): a 3-star rating reopens the ticket and appears under needs follow-up.
- **If set badly:** the reminder is sent only when CSAT is on, outgoing mail is configured and client ticket notifications are on. A threshold of 4 reopens tickets that clients were fairly happy with.
- **See also:** [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md).

#### Google review link
- **What it affects:** the button shown after a 4 or 5 star rating, on the client portal and the guest page.
- **Default:** empty, so no button.
- **Example:** `https://g.page/r/EXAMPLE/review` (example only).
- **If set badly:** a link that is not `https://` is not saved; the page keeps the old value and shows a warning, while the rest of the form still saves. A wrong but valid link sends happy clients to the wrong place.
- **See also:** [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md).

## Ticket statuses

**Where:** Administration → Ticketing → Ticket statuses. **Permission:** administrator. **Turn on:** Show Ticketing.

The list page is shown in [Figure 2 of the setup guide](../images/operations/37-02-ticket-statuses.png). The five built-in statuses (New, Open, On Hold, Resolved, Closed) cannot be deleted, and cannot be made inactive.

![Edit ticket status pop-up](../images/reference/tickets/02-edit-status.png)

*Figure 2: Editing a status. Add shows Name, Color and the SLA switch only.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Ticket Status name** / **Name** <!--f:modals/ticket_status/ticket_status_add.php#name--><!--f:modals/ticket_status/ticket_status_edit.php#name--> | empty | The label technicians and clients see. Do not rename Resolved or Closed: the system treats those two by meaning. |
| **Color** <!--f:modals/ticket_status/ticket_status_add.php#color--><!--f:modals/ticket_status/ticket_status_edit.php#color--> | none | Badge colour in lists and on the board. |
| **Pauses the SLA clock** <!--f:modals/ticket_status/ticket_status_add.php#pauses_sla--><!--f:modals/ticket_status/ticket_status_edit.php#pauses_sla--> | Off | Use for "waiting on customer/parts" states. The clock stops while a ticket sits here. [Details](#pauses-the-sla-clock) |
| **Order** (edit only) <!--f:modals/ticket_status/ticket_status_edit.php#order--> | 0 | Position in status pickers and the Kanban columns; lower first. Blank saves 0. |
| **Status** (edit only) <!--f:modals/ticket_status/ticket_status_edit.php#status--> | Active | Active statuses can be chosen on tickets; Inactive ones are hidden from pickers. Only an inactive custom status can be deleted. |

#### Pauses the SLA clock
- **What it affects:** SLA due dates and breach flags for open tickets in this status, on every policy.
- **Default:** Off for new statuses.
- **Example:** "Waiting on Customer" with the switch on: a ticket that waits two days does not use up its resolution time.
- **If set badly:** a pause on a normal working status hides slow work from SLA reports. Editing the switch on an existing status immediately re-calculates the pause for open tickets already in it.
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md).

## Labor types

**Where:** Administration → Ticketing → Labor types. **Permission:** administrator. **Turn on:** Show Ticketing. Guide: [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md#set-up-labor-types) (picture there: Figure on labor types).

![New labor type pop-up](../images/reference/tickets/05-new-labor-type.png)

*Figure 3: New Labor Type.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:modals/labor_type/labor_type_add.php#name--><!--f:modals/labor_type/labor_type_edit.php#name--> | empty | Shown when a technician logs time, e.g. Remote Support, On-site, After hours. Up to 100 characters. |
| **Default Rate (per hour)** <!--f:modals/labor_type/labor_type_add.php#rate--><!--f:modals/labor_type/labor_type_edit.php#rate--> | 0.00 | Pre-fills the unit price on a charge using this type. Rounded to cents. [Details](#labor-type-rate) |
| **Color** <!--f:modals/labor_type/labor_type_add.php#color--><!--f:modals/labor_type/labor_type_edit.php#color--> | grey `#6c757d` | Badge colour for the type. |
| **Order** (edit only) <!--f:modals/labor_type/labor_type_edit.php#order--> | next free number | Sort position; new types go to the end. |

#### Labor type rate
- **What it affects:** the price proposed on time charges, and so what lands on invoices when the ticket is billed.
- **Default:** 0.00. Only a suggestion; the charge can be edited.
- **Example:** Remote Support at 125.00: a 30-minute charge proposes 62.50.
- **If set badly:** a 0.00 rate makes billable time show as free until someone notices. Changing the rate does not change charges already added. Deleting a type archives it; it is not removed from past charges.
- **See also:** [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md).

## Ticket automation rules

**Where:** Administration → Ticketing → Ticket automation → New Rule (or edit a rule). **Permission:** administrator. Picture: [Figure 10 of the setup guide](../images/operations/37-10-new-rule.png). The trigger, condition and action lists are in the setup guide's Reference section.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Rule Name** <!--f:modals/ticket_automation/add_rule.php#rule_name--><!--f:modals/ticket_automation/edit_rule.php#rule_name--> | empty | Name shown in the rule list and the run log. Up to 100 characters. |
| **Trigger — When to evaluate this rule** <!--f:modals/ticket_automation/add_rule.php#rule_trigger--><!--f:modals/ticket_automation/edit_rule.php#rule_trigger--> | Scheduled check | Six choices: Scheduled check, Ticket created, Ticket updated, New RMM alert, Asset goes offline, Asset comes back online. It decides which condition fields exist. [Details](#automation-rules) |
| **Conditions: field** <!--f:modals/ticket_automation/add_rule.php#cond_field[]--><!--f:modals/ticket_automation/edit_rule.php#cond_field[]--> | none | What to test, e.g. Priority or Hours since last reply. The list changes with the trigger. |
| **Conditions: operator** <!--f:modals/ticket_automation/add_rule.php#cond_op[]--><!--f:modals/ticket_automation/edit_rule.php#cond_op[]--> | equals | equals, not equals, greater than, less than, contains. |
| **Conditions: Value** <!--f:modals/ticket_automation/add_rule.php#cond_value[]--><!--f:modals/ticket_automation/edit_rule.php#cond_value[]--> | empty | What to compare with. Status, user, client and asset are entered as ID numbers; Ticket category offers a list. A condition with an empty value is dropped. |
| **Actions: action** <!--f:modals/ticket_automation/add_rule.php#action_name[]--><!--f:modals/ticket_automation/edit_rule.php#action_name[]--> | none | What to do. 16 actions; they run top to bottom. |
| **Actions: value** <!--f:modals/ticket_automation/add_rule.php#action_value[]--><!--f:modals/ticket_automation/edit_rule.php#action_value[]--> | empty | Priority word, user ID, `userID:priority`, status ID, tag ID, note text, worksheet template or script. Actions that need a value are dropped when it is blank; Notify assignee, Close ticket, Auto-dispatch, AI triage, AI sentiment, Create ticket from alert and Acknowledge alert need none. |
| **Order (lower runs first)** <!--f:modals/ticket_automation/add_rule.php#rule_order--><!--f:modals/ticket_automation/edit_rule.php#rule_order--> | 0 | Rules run lowest first. Equal numbers run in no promised order. |

#### Automation rules
- **What it affects:** tickets and RMM assets, automatically, with no person pressing a button. Actions can close tickets, reassign them, run scripts on devices and post notes.
- **Default:** a new rule is enabled when saved.
- **Example:** Trigger *Scheduled check*; condition *Hours since last reply* greater than 48; action *Add automation note* "Ticket is stale - please follow up".
- **If set badly:** the save is refused (red message) unless there is a name, at least one action and, for the schedule, RMM and asset triggers, at least one condition. A *Scheduled check* with *Close ticket* and a loose condition closes real tickets on the next cron pass. Test on *Ticket created* with a narrow condition and watch the run log. AI actions need an AI provider; not verified here. *Assign*, *Escalate* and *Auto-dispatch* never hand a ticket to someone who cannot work it (inactive, no Modify on ticketing, or restricted away from the ticket's client): the assignment is skipped (Assign and Escalate also write an Automation "Skipped" row to the activity log). *Run RMM script* goes through Tactical RMM and is refused while an execution suspension is active or the approval chain is enforced (not verified on a live Tactical RMM).
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md), [Dispatch, scheduling and calendar](../08-dispatch-scheduling-calendar.md).

## SLA policies

**Where:** Administration → Ticketing → SLA policies → New Policy (or **Edit**). **Permission:** administrator. Picture: [Figure 5 of the setup guide](../images/operations/37-05-new-sla-policy.png). Targets count business minutes. The add pop-up's target boxes have the placeholder "&mdash;" and no label of their own.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:modals/sla/policy_add.php#policy_name--><!--f:modals/sla/policy_edit.php#policy_name--> | empty | Policy name, up to 150 characters. |
| **Business Hours Calendar** <!--f:modals/sla/policy_add.php#policy_calendar_id--><!--f:modals/sla/policy_edit.php#policy_calendar_id--> | the default calendar | When the clock runs. **24/7** counts every minute. Deleting a calendar silently turns its policies into 24/7. [Details](#sla-targets-and-calendars) |
| **Client** <!--f:modals/sla/policy_add.php#policy_client_id--><!--f:modals/sla/policy_edit.php#policy_client_id--> | Company-wide | One client, or Company-wide: used for every client that has no policy of its own. |
| **Pause Statuses** <!--f:modals/sla/policy_add.php#policy_pause_status_ids[]--><!--f:modals/sla/policy_edit.php#policy_pause_status_ids[]--> | On Hold pre-selected on add | Extra statuses that stop the clock on this policy only. Statuses flagged **Pauses the SLA clock** pause every policy. |
| **Low: Response (min)** <!--f:modals/sla/policy_add.php#policy_low_response--><!--f:modals/sla/policy_edit.php#policy_low_response--> | blank | Minutes of business time to first response for Low priority. Blank uses the contract's SLA hours. |
| **Low: Resolution (min)** <!--f:modals/sla/policy_add.php#policy_low_resolution--><!--f:modals/sla/policy_edit.php#policy_low_resolution--> | blank | Minutes to resolve a Low ticket. |
| **Medium: Response (min)** <!--f:modals/sla/policy_add.php#policy_medium_response--><!--f:modals/sla/policy_edit.php#policy_medium_response--> | blank | Same, for Medium. |
| **Medium: Resolution (min)** <!--f:modals/sla/policy_add.php#policy_medium_resolution--><!--f:modals/sla/policy_edit.php#policy_medium_resolution--> | blank | Same, for Medium. |
| **High: Response (min)** <!--f:modals/sla/policy_add.php#policy_high_response--><!--f:modals/sla/policy_edit.php#policy_high_response--> | blank | Same, for High. Critical tickets use the High targets. |
| **High: Resolution (min)** <!--f:modals/sla/policy_add.php#policy_high_resolution--><!--f:modals/sla/policy_edit.php#policy_high_resolution--> | blank | Same, for High and Critical. |
| **Set as default policy** / **Default policy** <!--f:modals/sla/policy_add.php#policy_is_default--><!--f:modals/sla/policy_edit.php#policy_is_default--> | Off | Makes this the company fallback. Only one policy is default; ticking it clears the flag on the others. |

#### SLA targets and calendars
- **What it affects:** every due date, "breached" badge, SLA report and any automation condition using SLA percent.
- **Default:** blank targets (fall back to the contract's hours). Values are whole minutes, 0 or more; text is stored as blank, negatives as 0.
- **Example:** High response 60, resolution 480: a High ticket opened at 16:30 on a 9 to 17 calendar uses 30 open minutes that day and is due for a response at 09:30 on the next working day.
- **If set badly:** 0 makes the target due immediately. A policy with a UTC calendar and a company elsewhere makes every due time wrong. Which policy applies: the one pinned on the ticket, then the contract's, then the client's, then the company default. Categories flagged **SLA exempt** get none.
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md), [Service desk: tickets](../05-service-desk-tickets.md#the-two-switches-count-toward-sla-and-email-notifications).

## Business-hours calendars

**Where:** Administration → Ticketing → Business hours. **Permission:** administrator. Picture: [Figure 7 of the setup guide](../images/operations/37-07-edit-business-hours.png).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:modals/sla/calendar_add.php#calendar_name--><!--f:modals/sla/calendar_edit.php#calendar_name--> | empty | Calendar name, e.g. Standard Support Hours. |
| **Timezone** <!--f:modals/sla/calendar_add.php#calendar_timezone--><!--f:modals/sla/calendar_edit.php#calendar_timezone--> | UTC (stock calendar) | Time zone the open hours are read in. An unknown zone is saved as UTC. **Set this first.** [Details](#calendar-time-zone) |
| **Set as default calendar** / **Default calendar** <!--f:modals/sla/calendar_add.php#calendar_is_default--><!--f:modals/sla/calendar_edit.php#calendar_is_default--> | Off | Pre-selected in new policies. A default calendar cannot be deleted; make another default first. |
| **Daily windows: day tick, Open, Close** | Mon to Fri, 09:00 to 17:00 on a new calendar | Edit pop-up only. Unticked days are closed. A window whose close is not after its open is skipped. Not scanned as fields (array inputs). |
| **Holiday** (picker) <!--f:modals/sla/calendar_edit.php#catalog_holiday_id--> | none | Adds a date from the holiday catalog. The date and name are copied, so later catalog edits do not change this calendar. |
| **Date** (custom holiday) <!--f:modals/sla/calendar_edit.php#holiday_date--> | empty | Closed day for this calendar only. Format YYYY-MM-DD; an invalid date is refused. |
| **Name** (custom holiday) <!--f:modals/sla/calendar_edit.php#holiday_name--> | empty | Label shown beside the date. |

#### Calendar time zone
- **What it affects:** the start and end of each working day for every policy using the calendar.
- **Default:** the stock calendar "Default (Mon-Fri 9-5)" is set to UTC, whatever your company's zone is.
- **Example:** a Chicago MSP changes it to America/Chicago so 09:00 means 09:00 local.
- **If set badly:** due times are off by hours and tickets look breached or safe by mistake. Saving the edit form replaces all daily windows with what is ticked, so an accidental empty grid makes the calendar always closed.
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md).

## Holidays

**Where:** Administration → Ticketing → Holidays. **Permission:** administrator. Picture: [Figure 8 of the setup guide](../images/operations/37-08-holidays.png).

![Load Holidays pop-up](../images/reference/tickets/03-load-holidays.png)

*Figure 4: Load Holidays.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Country** (list filter) <!--f:holidays.php#country--> | all | Shows one country's holidays. |
| **Year** (list filter) <!--f:holidays.php#year--> | all | Shows one year. |
| **Select rows** (checkbox) <!--f:holidays.php#holiday_ids[]--> | unticked | Tick rows, then use the bulk delete. Deletion is permanent. |
| **Country** (Load Holidays) <!--f:modals/holiday/holiday_load.php#holiday_country--> | company country | Only countries with built-in rules are listed. Others need custom holidays. |
| **From Year** <!--f:modals/holiday/holiday_load.php#holiday_year_from--> | current year | First year to generate; 1970 or later. |
| **To Year** <!--f:modals/holiday/holiday_load.php#holiday_year_to--> | next year | Last year; at most 10 years after From. Running again adds only missing dates. |
| **Holiday name** / **Name** <!--f:modals/holiday/holiday_add.php#holiday_name--><!--f:modals/holiday/holiday_edit.php#holiday_name--> | empty | A custom holiday such as Company Shutdown Day. Up to 150 characters. |
| **Date** <!--f:modals/holiday/holiday_add.php#holiday_date--><!--f:modals/holiday/holiday_edit.php#holiday_date--> | empty | The day. An invalid date is refused. |
| **Country** (add and edit) <!--f:modals/holiday/holiday_add.php#holiday_country--><!--f:modals/holiday/holiday_edit.php#holiday_country--> | company country | Which country's list it belongs to. Custom entries are flagged as custom. |

**Note.** The catalog alone changes nothing for SLA. A holiday only counts once it has been added to a business-hours calendar.

## Ticket categories (the Ticket type)

**Where:** Administration → Tags & Categories → Categories, type **Ticket**. **Permission:** administrator. Picture: [Figure 14 of the setup guide](../images/operations/37-15-new-category.png). The same pop-up serves Expense, Income and Referral categories; the two rule switches and the skill picker only apply to Ticket categories.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Type** (add only) <!--f:modals/category/category_add.php#type--> | none | Ticket, Expense, Income, Referral and others. Pick Ticket for the service desk. |
| **Group** <!--f:modals/category/category_add.php#category_parent--><!--f:modals/category/category_edit.php#category_parent--> | New group | Blank means this category is itself a board (a top-level group). Pick a board to make it a sub-category. |
| **Required Skill** <!--f:modals/category/category_add.php#required_skill_tag_id--><!--f:modals/category/category_edit.php#required_skill_tag_id--> | None | Auto-dispatch gives tickets in this category to a technician holding this skill tag. Only skill tags (tag type 7) can be chosen. |
| **SLA exempt** <!--f:modals/category/category_add.php#category_sla_exempt--><!--f:modals/category/category_edit.php#category_sla_exempt--> | Off | Tickets get no SLA policy, due dates or breaches. [Details](#sla-exempt-and-non-billable) |
| **Non-billable** <!--f:modals/category/category_add.php#category_non_billable--><!--f:modals/category/category_edit.php#category_non_billable--> | Off | New tickets default to not billable. [Details](#sla-exempt-and-non-billable) |
| **Category name** / **Name** <!--f:modals/category/category_add.php#name--><!--f:modals/category/category_edit.php#name--> | empty | Up to 200 characters. |
| **Color** <!--f:modals/category/category_add.php#color--><!--f:modals/category/category_edit.php#color--> | none | Colour of the category badge. |
| **Description** <!--f:modals/category/category_add.php#description--><!--f:modals/category/category_edit.php#description--> | empty | Short note for admins, up to 200 characters. |

#### SLA exempt and Non-billable
- **What it affects:** new tickets in the category. They do not rewrite old tickets by themselves.
- **Default:** both Off.
- **Example:** a "Maintenance" category with both on: patch-window tickets never breach and never show as unbilled work.
- **If set badly:** an exempt category hides slow work from SLA reports; a non-billable one loses revenue. The edit pop-up has an **Apply to N existing open tickets** button (with a confirmation) that pushes the saved flags onto every still-open ticket in the category (admin only, logged); nothing else does that. Changes are written to the audit log.
- **See also:** [Ticketing setup and templates](../37-ticketing-setup-and-templates.md), [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md).

## Ticket tags

**Where:** Administration → Tags & Categories → Tags, type **Ticket Tag**. **Permission:** administrator. Picture: [Figure 15 of the setup guide](../images/operations/37-13-ticket-tags.png).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Tag name** / **Name** <!--f:modals/tag/tag_add.php#name--><!--f:modals/tag/tag_edit.php#name--> | empty | Up to 200 characters. Also usable by automation's Add tag action (by tag ID). |
| **Type** (add only) <!--f:modals/tag/tag_add.php#type--> | none | Client, Location, Contact, Credential, Asset or Ticket Tag. The type cannot be changed later. |

**Note.** The pop-up also asks for a colour and an icon; those are not part of the field list. The **Required Skill** picker above uses tag type 7 (skill tags), which this pop-up does not offer. Where skill tags are created is not verified here; the code that reads them is `admin/post/users.php`.

## Ticket templates

**Where:** Administration → Templates → Ticket templates; click a template for its task list. **Permission:** administrator. Pictures: [Figure 16](../images/operations/37-17-ticket-templates.png) and [Figure 17](../images/operations/37-18-ticket-template-tasks.png) of the setup guide.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template name** / **Template Name** <!--f:modals/ticket_template/ticket_template_add.php#name--><!--f:modals/ticket_template/ticket_template_edit.php#name--> | empty | How the template is listed when starting a ticket. |
| **Subject** <!--f:modals/ticket_template/ticket_template_add.php#subject--><!--f:modals/ticket_template/ticket_template_edit.php#subject--> | empty | Pre-filled ticket subject. |
| **Details** (body) <!--f:modals/ticket_template/ticket_template_add.php#details--><!--f:modals/ticket_template/ticket_template_edit.php#details--> | empty | Pre-filled ticket description; rich text. |
| **Short description** / **Description** <!--f:modals/ticket_template/ticket_template_add.php#description--><!--f:modals/ticket_template/ticket_template_edit.php#description--> | empty | Note for admins about when to use the template. |
| **Add it to a Project Template?** (add only) <!--f:modals/ticket_template/ticket_template_add.php#project_template--> | none | Also attaches the new template to a project template. |
| **Create a task** (task box on the template page) <!--f:ticket_template_details.php#task_name--> | empty | Adds one checklist task. Tasks are copied onto tickets that use the template. |
| **Name the task** <!--f:modals/ticket_template/ticket_template_task_edit.php#name--> | task name | Rename a task. |
| **Estimated time to complete task in mins** <!--f:modals/ticket_template/ticket_template_task_edit.php#completion_estimate--> | 0 | Minutes the task should take. It is copied onto the task when a ticket is created from the template. |
| **Ticket Template** (project template pop-up) <!--f:modals/project_template/project_template_ticket_template_add.php#ticket_template_id--> | none | Adds this ticket template to a project template. Templates already in it are not listed. |
| **Order** (project template pop-up) <!--f:modals/project_template/project_template_ticket_template_add.php#order--> | 1 | Position among the project template's tickets. |

**Note.** Deleting a ticket template removes its tasks and its place in project templates, without a second confirmation. Also, the flash message after deleting one task names it wrongly (it looks the name up in the tags table); the task is deleted correctly.

## Service catalog

**Where:** Administration → Templates → Service catalog → New Catalog Item. **Permission:** administrator. Guide: [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md#manage-the-catalog). Pictures: [catalog list](../images/service-desk/37-catalog-admin.png) and [edit pop-up](../images/service-desk/38-catalog-item-edit.png). Items appear on the client portal's **Request Something** page.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:modals/service_catalog/service_catalog_item_add.php#name--><!--f:modals/service_catalog/service_catalog_item_edit.php#name--> | empty | Tile title, up to 200 characters, e.g. New Laptop Request. |
| **Description** <!--f:modals/service_catalog/service_catalog_item_add.php#description--><!--f:modals/service_catalog/service_catalog_item_edit.php#description--> | empty | Text on the tile, up to 500 characters. |
| **Sort Order** <!--f:modals/service_catalog/service_catalog_item_add.php#sort_order--><!--f:modals/service_catalog/service_catalog_item_edit.php#sort_order--> | 0 | Lower numbers show first. |
| **Ticket Subject** <!--f:modals/service_catalog/service_catalog_item_add.php#ticket_subject_template--><!--f:modals/service_catalog/service_catalog_item_edit.php#ticket_subject_template--> | empty | Used as written for the new ticket; no merge fields. Up to 500 characters. |
| **Ticket Category** <!--f:modals/service_catalog/service_catalog_item_add.php#ticket_category_id--><!--f:modals/service_catalog/service_catalog_item_edit.php#ticket_category_id--> | none | Category given to tickets this item creates. |
| **Default Priority** <!--f:modals/service_catalog/service_catalog_item_add.php#default_priority--><!--f:modals/service_catalog/service_catalog_item_edit.php#default_priority--> | none | Low, Medium or High; anything else is stored as none. |
| **Price** <!--f:modals/service_catalog/service_catalog_item_add.php#price--><!--f:modals/service_catalog/service_catalog_item_edit.php#price--> | blank | Information shown to the client. Not tied to invoicing: nothing is billed from it. Blank or negative is stored as none. |
| **Active** <!--f:modals/service_catalog/service_catalog_item_add.php#is_active--><!--f:modals/service_catalog/service_catalog_item_edit.php#is_active--> | On | Off hides the item from Request Something. |
| **Requires approval** <!--f:modals/service_catalog/service_catalog_item_add.php#requires_approval--><!--f:modals/service_catalog/service_catalog_item_edit.php#requires_approval--> | Off | The ticket is created on hold; a technician releases it by changing its status. [Details](#requires-approval) |

An icon picker also exists in the pop-up; it is stored as a Font Awesome class and is not part of the scanned fields.

#### Requires approval
- **What it affects:** whether a catalog request starts work on its own. With approval, the ticket sits On Hold until a technician moves its status.
- **Default:** Off (the add pop-up leaves the box unticked; **Active** is ticked).
- **Example:** "New Laptop Request" with approval: the manager's request waits for sign-off. "Reset password" without: work starts at once.
- **If set badly:** An approval ticket that nobody releases waits on hold and can sit unseen; check how your SLA policy treats On Hold. Off sends costly requests straight to work. Deleting an item unlinks it from past tickets; it does not delete them.
- **See also:** [Recurring tickets, catalog, CSAT and requests](../07-recurring-tickets-catalog-csat-requests.md#manage-the-catalog).

## Canned responses

**Where:** Administration → Templates → Canned responses. **Permission:** administrator. Picture: [Figure 18 of the setup guide](../images/operations/37-19-canned-responses.png).

![New canned response pop-up](../images/reference/tickets/06-new-canned-response.png)

*Figure 5: New Canned Response.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Canned response name** / **Name** <!--f:modals/canned_response/canned_response_add.php#name--><!--f:modals/canned_response/canned_response_edit.php#name--> | empty | The name technicians pick from when replying. Up to 255 characters. |
| **Message** <!--f:modals/canned_response/canned_response_add.php#message--><!--f:modals/canned_response/canned_response_edit.php#message--> | empty | The text inserted into the reply; rich text. Deleting a response is permanent. |

## Worksheet templates

**Where:** Administration → Templates → Worksheet templates; open one for its fields. **Permission:** administrator (creating and editing needs the administrator level 2, deleting level 3). Guide: [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md#build-a-worksheet-template).

![Add worksheet field pop-up](../images/reference/tickets/04-worksheet-field.png)

*Figure 6: Add Field. The Options box appears when the type is Dropdown.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template name** (new) <!--f:modals/worksheet_template/worksheet_template_add.php#worksheet_template_name--> | empty | Name of the form, e.g. Laptop Intake Form. Up to 200 characters. |
| **Description** (new) <!--f:modals/worksheet_template/worksheet_template_add.php#worksheet_template_description--> | empty | Optional, up to 200 characters. Saving opens the template page. |
| **Template Name** (edit) <!--f:worksheet_template_details.php#worksheet_template_name--> | saved name | Rename the template. |
| **Description** (edit) <!--f:worksheet_template_details.php#worksheet_template_description--> | saved text | Change the description. |
| **Field Name** <!--f:modals/worksheet_template/worksheet_field_add.php#field_name--><!--f:modals/worksheet_template/worksheet_field_edit.php#field_name--> | empty | The label a technician sees, e.g. Customer Signature. |
| **Field Type** <!--f:modals/worksheet_template/worksheet_field_add.php#field_type--><!--f:modals/worksheet_template/worksheet_field_edit.php#field_type--> | Text | Text, Text Area, Checkbox, Dropdown, Signature, Section Heading. |
| **Options** <!--f:modals/worksheet_template/worksheet_field_add.php#field_options--><!--f:modals/worksheet_template/worksheet_field_edit.php#field_options--> | empty | One choice per line. Only used by Dropdown fields. |
| **Required field** <!--f:modals/worksheet_template/worksheet_field_add.php#field_required--><!--f:modals/worksheet_template/worksheet_field_edit.php#field_required--> | Off | Marks the field as required on the worksheet. How strictly it blocks completion is not verified here. |

New fields go to the end; drag to reorder. Deleting a template archives it rather than removing it.

## Search boxes

The list pages (statuses, SLA policies, calendars, holidays, categories, tags, ticket templates, service catalog, canned responses, worksheet templates) each have a search box, listed in `coverage-exclusions.txt`.
