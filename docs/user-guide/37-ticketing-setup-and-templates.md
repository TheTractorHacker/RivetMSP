# Ticketing Setup and Templates

The service desk works the way you configure it. This guide covers the administrator pages behind it: ticket statuses, service-level (SLA) policies with business hours and holidays, automation rules, ticket categories and tags, ticket templates, canned responses, and the ticket defaults. Day-to-day ticket work is in [Service Desk: Tickets](05-service-desk-tickets.md).

| | |
|---|---|
| **Where to find it** | Account menu → **Administration**, then **Ticketing** (statuses, labor types, automation, SLA), **Templates**, **Tags & Categories**, and **Settings → Ticketing**. |
| **Who can use it** | Administrators only. |
| **Turn it on** | **Settings → Modules → Show Ticketing** (see [System settings and maintenance](36-system-settings-maintenance.md#turn-modules-on-or-off)). **Ticketing** and **Settings → Ticketing** disappear when it is off. **Templates** (ticket templates, canned responses and the others) also needs **Settings → Modules → Show IT Documentation**. |

## What it's for

- Add the statuses your team needs, and decide which ones pause the SLA clock.
- Set response and resolution targets by priority, counted in business hours with holidays left out.
- Let rules tag, assign, escalate or close tickets automatically.
- Organise tickets into boards (top-level categories) and tag them.
- Start tickets from templates with a ready checklist, and reply faster with canned responses.

## A quick tour

![The Ticketing setup directory with numbered call-outs](images/operations/37-01-ticketing-setup.png)

*Figure 1 — The **Ticketing** directory. (1) **Ticketing** in the Administration sidebar. (2) **Ticket statuses**. (3) **Ticket automation**. (4) **SLA policies**. A row of jump links (**Tickets**, **Email intake**, **Service levels**) sits above the groups. The tiles are **Ticket statuses**, **Labor types**, **Ticket automation** (group **Tickets**), **Mailboxes** and **Mail requests** (**Email intake**), and **SLA policies**, **Business hours** and **Holidays** (**Service levels**).*

Mailboxes and mail requests are covered with mail intake in [Mail intake and sending](30-mail-intake-and-sending.md), [Webhooks, event rules and jobs](30b-webhooks-event-rules-and-jobs.md) and [AI and the MCP server](30c-ai-and-remote-mcp.md) and [Recurring tickets, catalog, CSAT and requests](07-recurring-tickets-catalog-csat-requests.md). Labor types (the named rates used when logging time) are in [Ticket billing and worksheets](06-ticket-billing-and-worksheets.md#set-up-labor-types).

## Common tasks

### Add or change a ticket status

Go to **Ticketing → Ticket statuses**. The list shows **Name**, **Color**, **SLA clock** (**Runs** or **Paused**), **Status** (**Active** or **Inactive**) and an action menu.

![Ticket statuses](images/operations/37-02-ticket-statuses.png)

*Figure 2 — Ticket statuses. (1) **New Ticket Status**. (2) **SLA clock**. (3) An **Inactive** status. (4) The action menu with **Edit**. The demo adds **Waiting on Customer** (active, pauses the clock) and **Waiting on Parts** (inactive) to the five built-in statuses.*

1. Click **New Ticket Status**.
2. Type a **Name** and choose a **Color**. Tick **Pauses the SLA clock** for statuses where the ticket waits on someone else.
3. Click **Create**.

![The New Ticket Status pop-up](images/operations/37-03-new-status.png)

*Figure 3 — New Ticket Status. (1) **Name**. (2) **Color**. (3) **Pauses the SLA clock**.*

To change a status, open its **...** menu and choose **Edit**. Editing also offers **Order** and **Status** (**Active** or **Inactive**); saving updates the pause for open tickets already in that status. Only an **Inactive** status offers **Delete**, and the five built-in statuses (**New**, **Open**, **On Hold**, **Resolved**, **Closed**) cannot be deleted. The status names **Resolved** and **Closed** close the ticket; see [Service Desk: Tickets](05-service-desk-tickets.md#statuses).

### Set response and resolution targets (SLA policies)

Go to **Ticketing → SLA policies**.

![SLA policies](images/operations/37-04-sla-policies.png)

*Figure 4 — SLA policies. (1) **New Policy**. (2) **Targets (min: resp / resol)** for Low, Medium and High. (3) **Pause Statuses**. (4) The **Default** policy. The demo's policy targets are Low 480/4320, Medium 240/1440 and High 60/480 minutes of business time. That is Low 8 hours response and 72 business hours resolution, Medium 4 hours and 24 business hours, and High 1 hour and 8 business hours.*

Targets are minutes of business time. Read the **Targets** column as `L 480/4320 · M 240/1440 · H 60/480`: low response 480 minutes, low resolution 4320 minutes, and so on.

1. Click **New Policy**.
2. Enter a **Name**.
3. Pick a **Business Hours Calendar**, or **24/7 (no business-hours calendar)**.
4. Leave **Client** on **Company-wide** for a policy that is not tied to one client, or pick one client. A company-wide policy is applied to tickets that have no client policy only if it is also the default policy. Do not tick **Set as default** on a client-specific policy: the default lookup ignores the client, so it becomes the default for every client. Archiving the default policy clears its default flag, so no company default is left until you set another.
5. Pick **Pause Statuses**: the SLA clock stops while a ticket sits in them.
6. Fill the **Response (min)** and **Resolution (min)** targets for **Low**, **Medium** and **High**. A blank target falls back to the contract's SLA hours for that priority.
7. Tick **Set as default policy** if it should be the company default, then **Create**.

![The New SLA Policy pop-up](images/operations/37-05-new-sla-policy.png)

*Figure 5 — New SLA Policy. (1) **Name**. (2) **Pause Statuses**. (3) The targets table.*

How a ticket's policy is chosen: the policy pinned on the ticket (if it still exists and is not archived), then an active policy for the ticket's client, then the company default policy. A contract does not select a policy: its SLA hours are used only for a priority where the policy target is blank, or when no policy applies. Among a client's policies, the default flag wins, then the lowest id. Priorities **High** and **Critical** both use the **High** targets. A status that is flagged **Pauses the SLA clock** pauses it on every policy, in addition to any statuses listed on the policy. Time spent paused is added back to the due date. Categories flagged **SLA exempt** get no SLA at all, and the ticket switch **Count toward SLA** is explained in [Service Desk: Tickets](05-service-desk-tickets.md#the-two-switches-count-toward-sla-and-email-notifications). The policy's **...** menu offers **Edit**, **Set as Default** and **Archive**; **Show Archived** lists archived policies.

### Business hours and holidays

Go to **Ticketing → Business hours** (**SLA Business Hours Calendars**). Each calendar has a **Name**, **Timezone**, open days, a **Default** flag and a holiday count.

![Business hours calendars](images/operations/37-06-business-hours.png)

*Figure 6 — Business hours. The stock calendar is **Default (Mon-Fri 9-5)**, set to **UTC**.*

1. Click **New Calendar**, enter a **Name** and **Timezone**, optionally **Set as default calendar**, and **Create**. A new calendar starts as Monday to Friday, 09:00 to 17:00.
2. Open the calendar (click its name, or **...** then **Edit**). Tick the open days and set **Open** and **Close** for each. Unticked days count as closed.
3. In the **Holidays** section of the same pop-up, add dates from the holiday catalog. A calendar with no holidays is treated as open on all business days.

![Editing a business hours calendar](images/operations/37-07-edit-business-hours.png)

*Figure 7 — Editing a calendar: name, **Timezone**, **Default calendar**, the daily windows and, below them, the holidays added to this calendar.*

**Note.** The calendar's **Timezone** field is saved but the due-time calculation does not read it. Open and close times are read in the time zone set in the company settings, so set that one correctly ([Timezone](reference/01-general-and-appearance.md#timezone)). The calendar marked **Default** is only pre-selected on new policies, and it cannot be deleted until another calendar is set as default. How the hours, holidays and pauses are counted: [How due times are counted](concepts/11-ticket-lifecycle-sla-and-billing.md#how-due-times-are-counted). Saving a policy or calendar does not rewrite open tickets by itself. A ticket picks up the changed policy or calendar the next time its due dates are recalculated (for example when it is edited, its priority changes, it leaves a pausing status, or its category or **Count toward SLA** switch changes).

**Ticketing → Holidays** is the catalog those pickers draw from.

![The Holidays catalog](images/operations/37-08-holidays.png)

*Figure 8 — Holidays. (1) **Load Holidays** generates holidays for the United States, United Kingdom, Canada or Australia for a range of years (the range may span up to 10 years after the start year, 11 calendar years inclusive; the screen says 10 years or fewer; entries whose country and date already exist are skipped). (2) Country and year filters. The **Source** column shows the country's own term for built-in entries (**Federal Holidays** for the US, **Bank Holidays** for the UK, **Statutory Holidays** for Canada, **Public Holidays** for Australia) or **Custom** for entries added by hand; the drop-down next to **Load Holidays** adds a **Custom Holiday**.*

Only countries with a built-in rule set can be loaded; add anything else as a custom holiday. The company **Country** from [Company details](36-system-settings-maintenance.md#update-company-details) is used to list its holidays first.

### Automate ticket handling

Go to **Ticketing → Ticket automation**. A rule says: when this happens, if all of these conditions are true, do these actions.

![Ticket automation rules](images/operations/37-09-automation-rules.png)

*Figure 9 — Rules. (1) **Run Log**. (2) **New Rule**. (3) The **Trigger**. (4) **Conditions**. (5) **Actions**. Each row also has an edit button, **Disable** or **Enable**, and a delete button. These are the two On-Site rules used in [Dispatch, scheduling and calendar](08-dispatch-scheduling-calendar.md).*

1. Click **New Rule** and enter a **Rule Name**.
2. Choose the **Trigger**.
3. Add **Conditions**. All must match. Leave them empty only on **Ticket created** or **Ticket updated**, where an empty list matches every new or edited ticket. Every other trigger needs at least one condition with a value. Condition rows with a blank value are ignored.
4. Add **Actions**; they run in order.
5. Set **Order** (lower runs first) and click **Save Rule**.

![The New Automation Rule pop-up](images/operations/37-10-new-rule.png)

*Figure 10 — New Automation Rule, filled in as an example and not saved. (1) **Trigger**. (2) A condition. (3) An action.*

The **Run Log** (**Automation Run Log**) lists rule runs that produced a result (a scheduled-check match is logged only when an action produced a result), with **Time**, **Rule**, **Trigger**, **Client**, **Ticket / Asset** and **Result**. It is empty on the demo because no rule has fired.

![The Automation Run Log](images/operations/37-11-automation-run-log.png)

*Figure 11 — The run log before any rule has run.*

When rules run depends on the trigger. **Ticket created** and **Ticket updated** are evaluated when the ticket is created or saved from the agent form; **Scheduled check** is evaluated against every open ticket on each cron run, so it needs the scheduler (see [System settings and maintenance](36-system-settings-maintenance.md#keep-scheduled-jobs-running)). The page itself says to schedule cron every 15 to 60 minutes.

### Boards, categories and tags

Go to **Tags & Categories**. It has two groups: **Labels** (**Tags** and **Categories**) and **Links & AI** (**Custom links** and **AI providers**).

![The Tags and Categories directory](images/operations/37-12-tags-and-categories.png)

*Figure 12 — Tags & Categories.*

**Ticket categories.** Open **Categories** and choose the **Ticket** type. A category with no group is a **board**: the top row of the Tickets list. Give a category a **Group** to make it a sub-category of a board.

![Ticket categories](images/operations/37-14-ticket-categories.png)

*Figure 13 — Ticket categories. The demo boards are Remote, On-Site, Project, Maintenance and Service Requests; New User Setup, Hardware Request and Software Install sit under Service Requests.*

![The New Ticket Category pop-up](images/operations/37-15-new-category.png)

*Figure 14 — New Category. **Required Skill** is used by auto-dispatch to match a technician. **SLA exempt** gives tickets in the category no SLA policy, due dates or breaches. **Non-billable** makes them default to not billable.*

Fields: **Type**, **Group** (optional), **Required Skill** (optional), **SLA exempt**, **Non-billable**, **Name**, **Color** and **Description**. The two switches only affect new tickets and tickets later moved into or out of the category. To retrofit tickets that are already open, save the category, edit it again and use **Apply to N existing open tickets** (it appears once a switch is saved on and the category has open tickets; it asks for confirmation and cannot be undone automatically).

**Ticket tags.** Open **Tags**, choose the **Ticket Tag** type and click **New Ticket Tag**: give it a **Name**, **Color** and **Icon**. Tags exist for clients, locations, contacts, credentials, assets, tickets and technicians (technician tags are the skills that auto-dispatch and a category's **Required Skill** match on).

![Ticket tags](images/operations/37-13-ticket-tags.png)

*Figure 15 — Ticket tags: VIP, After hours, Security, Waiting on parts and Compliance.*

### Ticket templates

Go to **Templates → Ticket templates**. A template pre-fills a new ticket and adds a checklist of tasks.

![Ticket templates](images/operations/37-17-ticket-templates.png)

*Figure 16 — Ticket templates with their task counts.*

1. Click **New Ticket Template** and enter a **Template Name**, a **Subject** and a **Description**. Optionally add it to a project template (**Add it to a Project Template?**).
2. Click **Create Template**, then open the template.
3. On the **Tasks** card, type a task and press the tick button. Drag the handle to reorder tasks; each task's menu has **Edit** and **Delete**.

![A ticket template with its tasks](images/operations/37-18-ticket-template-tasks.png)

*Figure 17 — A template and its tasks. Choosing the template on **New Ticket** fills the subject and details and adds these tasks.*

### Canned responses

Go to **Templates → Canned responses** and click **New Canned Response**: a **Name** and a **Message**. Technicians insert them when replying. The list shows **Name** and **Message**, with **Edit** and **Delete**.

![Canned responses](images/operations/37-19-canned-responses.png)

*Figure 18 — Canned responses.*

### Other templates

**Templates** is a directory with one more group of tiles; eleven of the twelve tiles have a **New** button on the tile. The **Service catalog** has its own page with its own add button.

![The Templates directory](images/operations/37-16-templates-directory.png)

*Figure 19 — Templates. **Service desk**: Ticket templates, Service catalog, Canned responses, Worksheet templates. **Documents & projects**: Contract templates, Project templates, Document templates, Structured documentation types. **People & assets**: Onboarding templates, Client workflows, Vendor templates, License templates.*

The service catalog is explained in [Recurring tickets, catalog, CSAT and requests](07-recurring-tickets-catalog-csat-requests.md#manage-the-catalog), worksheet templates in [Ticket billing and worksheets](06-ticket-billing-and-worksheets.md#build-a-worksheet-template), and client workflows in [Client workflows and compliance](04-client-workflows-and-compliance-per-client.md). The **Templates** entry needs **Show IT Documentation** to be on.

### Ticket settings

**Settings → Ticketing** holds the defaults that apply to every ticket.

![Ticket settings](images/operations/37-20-settings-ticketing.png)

*Figure 20 — Ticket settings.*

| Setting | What it does |
|---|---|
| **Ticket Prefix**, **Next Number** | The label and counter of new ticket numbers (the demo uses `TCK-`). |
| **Email-to-ticket parsing** | Turns on mailbox reading. `cron_ticket_email_parser.php` must also be added to cron and run every few minutes. Unknown-sender handling is set per mailbox. |
| **Default to Billable** | Pre-ticks the Mark Billable box on the agent New Ticket form and sets billable for tickets that arrive by email or the portal. Not used for API or MCP tickets or recurring tickets (they have their own value), and a Non-billable category always forces No. |
| **Autostart Ticket Timer** | Starts the timer automatically. |
| **Number of hours to auto close resolved tickets** | Closes tickets that are in the **Resolved** status (in practice those resolved through the API, because the agent screens close a ticket straight away) once their last update is older than this many hours (minimum 24; 72 in the demo). Needs cron. |
| **Default Ticket Assignee** | Assigns otherwise unassigned new tickets to this technician, but only when that person may work the ticket: an administrator or a role with **Modify** on ticketing, and not restricted to other clients. Otherwise the ticket stays unassigned. |
| **Default Category** | Used when a new ticket has no category. When unset, a ticket category named "Remote" is used if it exists. |
| **Default Status** | Overrides the usual New/Assigned logic for every new ticket. |
| **Show Avg Resolution Time on the dashboard**, **Exclude project-linked tickets** | Reporting options. |
| **Enable CSAT ratings**, **Reminder email delay**, **Low-rating follow-up threshold**, **Google review link** | Customer satisfaction; see [Recurring tickets, catalog, CSAT and requests](07-recurring-tickets-catalog-csat-requests.md). |
| **Email address to notify when new tickets are raised** | The same field as **New Ticket Alert Email** under Notifications. |
| **Tickets Default View** | **List**, **Compact** or **Kanban**. |
| **Allow ticket ordering within its column**, **Allow moving columns** | Kanban options. |

## Where templates live

### In one minute

A template is a saved starting point: a ticket with a checklist, a reply you use often, a contract, a project plan. You build it once and reuse it. All of them are managed from one page, **Administration → Templates**. The one template family that is not on that page is the email text RivetMSP sends for you (ticket emails and portal password emails), which is under **Settings → Email templates**. Only administrators can open these pages. Staff who are not administrators use the templates, for example by picking one when they add a ticket, but they cannot change them.

### Details

**Where to find it:** Account menu → **Administration → Templates** (the page the sidebar calls **Templates**). It lists twelve tiles in three groups. Each tile opens a list, and most have a **New** button on the tile itself.

**Before you start:** the **Templates** entry only shows while **Settings → Modules → Show IT Documentation** is on (setting reference: [General and appearance](reference/01-general-and-appearance.md)). Your role must have administrator access; other roles get "Your role does not have admin access."

| Template type | Tile (group) | Where it is used | Setting reference and task page |
|---|---|---|---|
| Ticket | **Ticket templates** (Service desk) | Picked on **New Ticket**; it fills the subject and details and adds its checklist tasks. Also attached to project and onboarding templates. | [Ticket templates](reference/03-tickets-and-service-desk.md#ticket-templates), [this page](#ticket-templates) |
| Canned response | **Canned responses** (Service desk) | A drop-down on the ticket reply box. Archived responses are not offered. | [Canned responses](reference/03-tickets-and-service-desk.md#canned-responses), [this page](#canned-responses) |
| Worksheet | **Worksheet templates** (Service desk) | Picked when you add a worksheet to a ticket. | [Worksheet templates](reference/03-tickets-and-service-desk.md#worksheet-templates), [Ticket billing and worksheets](06-ticket-billing-and-worksheets.md#build-a-worksheet-template) |
| Service request type | **Service catalog** (Service desk) | The request types clients can choose. | [Service catalog](reference/03-tickets-and-service-desk.md#service-catalog), [Recurring tickets, catalog, CSAT and requests](07-recurring-tickets-catalog-csat-requests.md#manage-the-catalog) |
| Contract | **Contract templates** (Documents & projects) | Applied to a client to create a contract, and chosen when a project is started from a template that names it. | [Contracts and recurring invoices](16-contracts-and-recurring-invoices.md#use-contract-templates) |
| Project | **Project templates** (Documents & projects) | The **New Project** pop-up lists them; a template can bring its ticket templates along. | [Project templates](reference/05-portal-and-templates.md#project-templates), [Projects](09-projects.md#start-from-a-template) |
| Document | **Document templates** (Documents & projects) | A document is created from a template with **Add from template**. | [Document templates](reference/05-portal-and-templates.md#document-templates), [Documentation records](12-documentation-records.md) |
| Structured document type | **Structured documentation types** (Documents & projects) | The field layout (Firewall, ISP Circuit and so on) every structured document of that type uses. | [Structured documentation types](reference/05-portal-and-templates.md#structured-documentation-types), [Files, structured docs and sharing](12b-files-structured-docs-and-sharing.md#define-a-structured-document-type-administrator) |
| Onboarding | **Onboarding templates** (People & assets) | Listed in the new-project choices as onboarding plans. They are project templates flagged as onboarding, with their own list. | [Onboarding templates](reference/05-portal-and-templates.md#onboarding-templates) |
| Client workflow | **Client workflows** (People & assets) | Started from a client as an onboarding or offboarding run. | [Client workflow templates](reference/05-portal-and-templates.md#client-workflow-templates), [Client workflows and compliance](04-client-workflows-and-compliance-per-client.md) |
| Vendor | **Vendor templates** (People & assets) | A vendor record is created from a template with **Add from template**. | [Vendor templates](reference/05-portal-and-templates.md#vendor-templates), [Documentation records](12-documentation-records.md#add-a-vendor) |
| Software license | **License templates** (People & assets) | A license record is created from a template with **Add from template**. | [License templates](reference/05-portal-and-templates.md#license-templates), [Documentation records](12-documentation-records.md#add-a-license) |
| Email (not on the Templates page) | **Settings → Email templates** | The wording of the ticket and client portal emails RivetMSP sends. | [Email templates](reference/02-mail-and-notifications.md#email-templates), [Mail intake and sending](30-mail-intake-and-sending.md) |

Things to know:

- **Client workflows** has one extra switch. The page needs **Client** permission at Modify level, and the workflow module (`core.workflow.enabled`) must be on, otherwise the page shows "Workflows is turned off".
- **Onboarding templates** and **Project templates** use the same stored list. The Project templates list shows every project template; the Onboarding templates list shows only those flagged as onboarding.
- **Delete** is permanent for ticket templates, canned responses, project, document, vendor and license templates (ticket template tasks and project links are removed with it). Worksheet, contract and client workflow templates are archived instead, and archived ones no longer appear in lists or pickers.
- **Not verified:** the exact wording of every **Add from template** button, and whether non-administrator roles need a per-module permission to use each template; this section lists only what the pages and pickers load.

## Reference

### Automation triggers and conditions

| Trigger | Runs | Condition fields |
|---|---|---|
| **Scheduled check** | Every cron pass, against open tickets | Ticket age (hours), Hours since last reply, Priority, Status ID, Assigned to (user ID), Ticket category, SLA response breached (1/0), SLA resolution breached (1/0), SLA response % consumed, SLA resolution % consumed |
| **Ticket created** | Once, as each ticket opens (agent, email, API or RMM alert) | Priority, Ticket category, Client ID, Ticket subject (contains), Ticket body (contains) |
| **Ticket updated** | Each time the agent edit form saves a ticket | Priority, Ticket category, Status ID, Assigned to, Client ID, subject, body |
| **New RMM alert received** | Once per new alert | Alert severity, Alert message (contains), Asset ID, Client ID, RMM integration ID, Asset hostname |
| **Asset goes offline** / **Asset comes back online** | When the RMM status changes | Asset ID, Client ID, RMM integration ID, Asset hostname |

Operators are **equals**, **not equals**, **greater than**, **less than** and **contains**. Status, user, client and asset conditions are entered as ID numbers.

### Automation actions

| Action | Value |
|---|---|
| **Set ticket priority** | low, medium, high or critical |
| **Assign ticket to user ID** | A user ID. Skipped (and logged) when that user is inactive, cannot change tickets, or is restricted away from the ticket's client |
| **Auto-dispatch** | None; matches technician skill and workload among people who may work the ticket (see [Dispatch, scheduling and calendar](08-dispatch-scheduling-calendar.md#send-new-tickets-to-the-right-technician)) |
| **Escalate ticket** | `userID:priority`. The priority is always applied; the reassignment is skipped (and logged) when that user cannot work the ticket, as for assign |
| **Set ticket status ID** | A status ID. Choosing the **Resolved** id closes the ticket (status 5). Resolve or close is skipped and logged when an outtake form is unsigned or an outtake worksheet is not finalized |
| **Set ticket category** | A category |
| **Add tag to ticket** | A ticket tag |
| **Add automation note to ticket** | Note text |
| **AI triage**, **AI sentiment** | Post a suggestion note (needs an AI provider; not verified here) |
| **Notify assigned technician** | None |
| **Close ticket** | None. Same outtake check; it only acts on tickets that have not already been resolved |
| **Add worksheet from template** | A worksheet template |
| **Run RMM script on asset** | An enabled script that is linked to Tactical RMM, run on the asset's Tactical agent. It passes the same execution gate as other script runs: it is not run while an execution suspension is active or the approval chain is enforced (an automation acts as no user, so it can never be approved); the refusal is logged. Not verified on a live Tactical RMM here |
| **Create ticket from RMM alert**, **Acknowledge RMM alert** | None |

### Ticket status columns

| Column | Meaning |
|---|---|
| **SLA clock** | **Runs**, or **Paused** while a ticket sits in the status. |
| **Status** | **Active** statuses can be chosen on tickets; **Inactive** ones cannot. |

## Tips and good practice

- Keep statuses few. Add one for each real "waiting on" state, flag it **Pauses the SLA clock**, and nothing else.
- Set the company time zone first; every SLA due time depends on it (the calendar's own Timezone field is not used).
- Test a new rule on **Ticket created** with a narrow condition before widening it, and watch the **Run Log**.
- Mark routine categories such as maintenance **SLA exempt** and **Non-billable** so they do not distort reports.
- Write ticket templates for repeat jobs (new hire, equipment swap); the task list is what saves time.

## Related guides

- [Service Desk: Tickets](05-service-desk-tickets.md)
- [Ticket billing and worksheets](06-ticket-billing-and-worksheets.md)
- [Recurring tickets, catalog, CSAT and requests](07-recurring-tickets-catalog-csat-requests.md)
- [Dispatch, scheduling and calendar](08-dispatch-scheduling-calendar.md)
- [System settings and maintenance](36-system-settings-maintenance.md)
