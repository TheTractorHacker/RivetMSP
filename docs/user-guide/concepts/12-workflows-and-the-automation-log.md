# Workflows and the automation log

## In one minute

RivetMSP has two different things that people call automation, and this page keeps them apart.

**Client workflows** are checklists for onboarding or offboarding a client or one of its people. Someone starts a run from a template and ticks the tasks. Ticking a task never creates an account, removes access or changes anything else by itself.

**Ticket automation rules** act on tickets and monitoring events without a person pressing a button: set a priority, assign, add a note, close a ticket, create a ticket from an alert. Each time a rule matches, a row is written to the **Automation Run Log**, so you can see what ran and what it did.

## How it works

### Ticket automation rules

![A flow chart of a ticket automation rule: a trigger or the scheduled check, the enabled and trigger test, the conditions, the actions with their safety checks, and the run log row](diagrams/d08c-automation-rules.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | includes/ticket_automation_dispatch.php, functions runTicketCreatedAutomation and runTicketUpdatedAutomation (immediate) |
| 2 | cron/cron.php (rmm_alert, asset_offline, asset_online loops with automation_processed_at; schedule trigger, open tickets that are not resolved or archived) |
| 3 | cron/cron.php and includes/ticket_automation_dispatch.php (rule_enabled = 1, rule_trigger, order by rule_order, rule_id) |
| 4 | includes/automation_functions.php, functions automationGetConditions and automationConditionsMatch |
| 6 | includes/automation_functions.php, function automationExecuteAction |
| 7 | includes/automation_functions.php (ticketAssigneeEligible, ticketCloseBlockReason in set_status and close_ticket) |
| 8 | includes/automation_functions.php, function automationLogRun; admin/ticket_automation_log.php |

</details>

### The same flow as text

1. **RivetMSP:** Ticket created or updated: runs at once → go to step 3.
2. **Cron:** Next pass of the main cron job: new RMM alert, asset offline or online (once per event), and the scheduled check of every open ticket → go to step 3.
3. **Database:** Is the rule enabled and its trigger the one that fired? → no: go to step 5; yes: go to step 4.
4. **RivetMSP:** Do all conditions match? (none set: ticket created and updated rules match all) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Nothing happens and nothing is logged
6. **RivetMSP:** Run the actions top to bottom, lowest rule order first → go to step 7.
7. **RivetMSP:** Assign, escalate, close and resolve actions keep the checks: eligible technician, signed forms (security check) → a result was produced (scheduled rules log only then): go to step 8.
8. **Database:** A row in the Automation Run Log: time, rule, trigger, client, ticket or asset, result (stored data)

### Client workflows

1. Someone with **Modify** on the Client module opens Organization → Onboarding & Offboarding and chooses **Start Workflow**: a template, a client, and optionally one person of that client.
2. RivetMSP copies the template's tasks onto the run. Editing the template later does not change runs already started.
3. People tick or skip tasks. A skip needs a reason (up to 500 characters). A tick or a skip recalculates the run's status.
4. The run ends as **Completed** (every required task done), **Completed With Exceptions** (every required task dealt with, at least one task skipped) or **Cancelled**. Reopening a task puts a finished run back to **In Progress**.

Code: agent/post/workflow_run.php (start, complete, skip, reopen, cancel); vendor/rivet/rivet-core/src/Workflow/WorkflowService.php (startRun, refreshRunStatus); agent/workflow_runs.php and agent/workflow_run.php.

## Details

### Triggers, conditions and actions

| Trigger | When it runs |
|---|---|
| Ticket created | Immediately after a ticket is created from the agent add-ticket form, by an email or a held Request converted to a ticket, by the API, by a monitoring (RMM) alert, or by the remote assistant (MCP). All other creation paths do not fire it: client portal, recurring templates, bulk-created tickets (client and asset bulk add), project-generated tickets, backup (Comet) tickets, event-rule and endpoint-panel tickets |
| Ticket updated | Immediately after an agent saves the ticket edit form |
| Scheduled check | On every pass of the main cron job, for every open ticket |
| New RMM alert | Picked up by the next pass of the main cron job (every 5 minutes in the installer), once per alert |
| Asset offline, Asset online | Picked up by the next pass of the main cron job, once per status change |

- **Conditions** are all required (AND). Comparisons are equals, not equals, greater than, less than and contains. Text is compared without regard to case. A **Ticket created** or **Ticket updated** rule with no conditions matches every ticket. For the other triggers a rule without a condition cannot be saved.
- **Actions** run top to bottom. The list and what each needs is in [Ticketing setup and templates](../37-ticketing-setup-and-templates.md) and [reference chapter 03](../reference/03-tickets-and-service-desk.md#automation-rules).
- **First rule replays history.** RMM alert and asset rules stamp each alert or status change as processed only while such a rule is enabled. The first time a matching rule exists, it runs for every old unprocessed alert or status change, so creating it can create tickets or run scripts for past events.
- **Notify assignee** sends an app notification by client access, not specifically to the assignee. **Escalate** drops the assignee when that user is ineligible but still changes the priority.
- A rule applies to every client. The Run Log shows the client of the ticket or asset it touched.
- A scheduled rule re-checks every open ticket each pass. The actions Add note, AI triage, AI sentiment, Notify assignee, Escalate and Auto-dispatch run at most once per rule and ticket, because the code skips them when the rule has already logged a run for that ticket. Set priority, Set status, Assign and the others run again, harmlessly, each pass.
- The safety checks: Assign, Escalate and Auto-dispatch never give a ticket to someone who is inactive, lacks ticketing Modify, or is restricted away from the client. Set status to Resolved or Closed, and Close ticket, are skipped when the ticket has an unsigned outtake form or an unfinalized required worksheet. The skip is written to the activity log.

### The Automation Run Log

Administration → Ticketing → Ticket automation → **Run Log**. It shows the 200 newest runs with **Time**, **Rule**, **Trigger**, **Client**, **Ticket / Asset** and **Result**. There is no search or filter, and the code has no clean-up of old rows. The Result column is the text the actions returned, for example "set priority=high on ticket #12". For the event triggers a match is logged even when no action did anything, with the text "Matched - no action produced a result (check error log)", so a rule that matches but fails (for example a missing AI provider) leaves a trace. A scheduled rule logs only when at least one action produced a result. A rule whose conditions do not match leaves no row at all.

The trigger column shows the stored name for a **Ticket updated** run (`ticket_updated`) instead of a friendly label, because the log page's label list does not include it.

### Things that surprise people

- **Close ticket** (the action) sets the ticket's status to Closed and its closed time, but not its resolved time. **Set status** to Closed sets both the resolved and closed times, but sets no closed-by user and adds no "Ticket closed." note. Neither action clears an SLA pause. A ticket closed by Close ticket still counts as open for scheduled rules and for the SLA "resolution" display.
- Rules can close real tickets on the next cron pass. Test a new rule on the **Ticket created** trigger with a narrow condition and watch the Run Log.
- Event rules and webhooks are a separate feature; see [Webhooks, event rules and jobs](../30b-webhooks-event-rules-and-jobs.md).

### Workflow run statuses, limits and settings

| Item | Fact |
|---|---|
| Module switch | Workflows follow the core module switch `core.workflow.enabled`. It is on by default after the database update. When it is off the pages say so and the sidebar entry is hidden |
| Template tasks | Title (required, up to 255 characters), category, owner (a name, not a user), instructions and a required flag. Optional tasks never hold a run open |
| Template status | Only active, non-archived templates can be started |
| A run with no tasks | Stays In Progress, because status is only recalculated when a task is ticked or skipped. Cancel it |
| Cancelled run | Frozen: tasks cannot be changed and it cannot be reopened |
| Records | Start, completion and cancellation are written to the audit log; each task action to the client's activity log. Ticking a task also sends the event `workflow.task_completed` |

Settings for templates: [reference chapter 05](../reference/05-portal-and-templates.md#client-workflow-templates). The page for people using runs is [Client workflows and client compliance](../04-client-workflows-and-compliance-per-client.md).

### What can go wrong

| Symptom | Cause | What to do |
|---|---|---|
| A rule never fires | Disabled, wrong trigger, conditions do not match, or the ticket came from a creation path that does not fire Ticket created (see the trigger table) | Check the rule's trigger and the Run Log |
| A rule fires but nothing changes | The action was skipped: an ineligible assignee, a blocked close, a missing AI provider | Read the Result text and the activity log |
| The workflow list says Workflows are off | `core.workflow.enabled` is off | An administrator turns the core module on |

**Who can change it.** Rules, the Run Log and templates are administrator pages (rules need the administrator user type). Starting and working a run needs **Modify** on the Client module; **Read** shows runs. Run pages respect each person's client restrictions ([Permissions](02-permissions-who-can-do-what.md)).

**Not verified.** The AI actions (AI triage, AI sentiment) need an AI provider and were not run. The behaviour of each action is taken from the code.

## Related guides

- [Client workflows and client compliance](../04-client-workflows-and-compliance-per-client.md)
- [Ticketing setup and templates](../37-ticketing-setup-and-templates.md)
- [Reference: tickets, SLA, catalog and request settings](../reference/03-tickets-and-service-desk.md#automation-rules)
- [Ticket lifecycle, SLA and billing](11-ticket-lifecycle-sla-and-billing.md)
- [Webhooks, event rules and jobs](../30b-webhooks-event-rules-and-jobs.md)
