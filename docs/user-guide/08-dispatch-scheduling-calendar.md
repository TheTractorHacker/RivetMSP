# Dispatch, Scheduling and Calendar

This page is about getting the right technician to the right place at the right time. You book appointments on tickets, see them next to meetings and maintenance windows on the shared calendar, subscribe to your own visits in another calendar app, and let the app hand new tickets to the technician who has the matching skill.

| | |
|---|---|
| **Where to find it** | Sidebar → **Work** → **Calendar**. Appointments are booked on a ticket (the **Appointments** card). Inside a client, **Calendar** in the client's own sidebar shows only that client's entries. Skills and automation rules are in Administration. |
| **Who can use it** | Permission module **Access to ticketing, assets and documentation**: **Read** to see the calendar and appointments; **Modify** to book and change appointments, add and edit calendars and events; **Full** to delete a calendar (the **Delete** item in a calendar's menu is shown to administrators only). Skills, Outlook credentials and automation rules are administrator pages. |
| **Turn it on** | The calendar and appointments are always available. The email option on events needs a mail server. Outlook sync needs an administrator to enter Microsoft credentials. Automatic dispatch needs an automation rule (see [Send new tickets to the right technician](#send-new-tickets-to-the-right-technician)). |

## What it's for

- Book a remote session or an on-site visit for one technician or several, with notes for the visit.
- See everybody's visits at a glance, coloured by technician, together with team meetings and maintenance windows.
- Put your own visits in Outlook, Apple Calendar or Google Calendar.
- Spread new tickets across technicians by skill and workload instead of assigning each by hand.

## A quick tour

![The calendar in month view with call-outs](images/field-work/08-01-calendar-month.png)

*Figure 1 — The calendar in month view. Example data from the Lakeshore Managed IT demo; the clutter is real: every ticket, invoice and quote also appears on its creation day.*

1. **Calendars**: your own calendars, each with a colour. **+** adds one; the three-dot menu renames it or, for an administrator, deletes it.
2. **Built-in**: the colour key for entries the app draws by itself (see [What appears on the calendar](#what-appears-on-the-calendar)).
3. Previous, next and **today**.
4. **month**, **week**, **day** and **list** views.
5. **New Event**.

Below the two cards on the left sits **Calendar Sync**, where you create your personal feed link (see [Subscribe in another calendar app](#subscribe-in-another-calendar-app)).

Click any ticket entry to open the ticket, and any event to edit it. Click a day number or a weekday name to jump to that day or week.

![The calendar in week view with scheduled visits in technician colours](images/field-work/08-02-calendar-week.png)

*Figure 2 — **week** view. Each visit sits in its time slot, coloured by technician: blue for Devon Park and green for Sam Ortiz. When many entries share a slot the calendar shows a **+** count; click it to see the rest.*

![The calendar in list view, entries grouped by day](images/field-work/08-03-calendar-list.png)

*Figure 3 — **list** view is the easiest way to read a busy month.*

## Common tasks

### Book an appointment on a ticket

An appointment is one visit or call for one technician. A ticket can have as many as you like.

1. Open the ticket and unfold the **Appointments** card. Click **+** (or **Add appointment** when the card is empty). You need **Modify**, and the ticket must be open.
2. Choose **Remote** or **Onsite** under **Appointment Type**.
3. Pick the **Start**, and a **Duration**.
4. Tick one or more **Technicians**. If the ticket is already assigned, that technician is ticked for you.
5. Add **Notes** for the visit (internal: door codes, parts to bring) and click **Save**.

![The Add Schedule pop-up with type, start, duration, technicians and notes](images/field-work/08-08-add-appointment.png)

*Figure 4 — **Add Schedule**. (1) **Appointment Type**. (2) **Start** and **Duration**. (3) **Technicians**. (4) **Notes**. A blue line at the bottom previews the booking, for example "Thu, Dec 17, 2:00 PM – 3:00 PM (1 hr) · Remote".*

If you tick two technicians the app saves **one appointment for each**, with the same time and notes, so each of them sees it on their own calendar. With no technician ticked the appointment is saved unassigned and shows no technician name.

![The Appointments card with two technicians booked for the same slot](images/field-work/08-07-ticket-appointments.png)

*Figure 5 — The **Appointments** card. (1) **+** adds an appointment. (2) The technician. (3) The **Onsite** or **Remote** badge. (4) The pencil edits one entry.*

Adding an appointment is refused with "That technician is restricted to other clients; nothing was changed." if a chosen technician cannot work this client. The "ticket must be open" rule is applied only by hiding **+** and the pencil on closed tickets; a resolved (not closed) ticket can still be booked.

The booking does not notify the customer and does not change the ticket's status or assignee. Tell the customer in a normal reply.

### Change or remove an appointment

1. In the **Appointments** card click the pencil beside the entry.
2. Change the type, start, duration, **Technician** (one person for this entry) or **Notes**, and click **Save**.
3. To remove it, click the red **Remove** button at the bottom left and confirm.

![The edit appointment pop-up with a Delete link](images/field-work/08-09-edit-appointment.png)

*Figure 6 — Editing one appointment. (1) **Remove**.*

The pencil disappears once the ticket is closed. Removing an appointment takes it off the calendar (and out of the technician's Outlook calendar, if they have connected one), but the booking is archived rather than erased.

> **Note.** An older style of single appointment, stored on the ticket itself, still shows on the calendar and the list for tickets that have one. Use the ticket's **Appointments** card for new bookings. The calendar feed reads both kinds (see [Subscribe in another calendar app](#subscribe-in-another-calendar-app)).

### What appears on the calendar

The calendar draws several kinds of entry. Some belong to you, some are automatic.

| Entry | Colour | Notes |
|---|---|---|
| Your calendars' events | The calendar's colour | Meetings, windows, reviews you add. |
| **Tickets (Scheduled)** | The technician's own colour | A booked appointment, titled "TCK-61 scheduled - subject [Technician]{Status}". Without a personal colour it is red once past and grey while upcoming. |
| **Tickets (Created)** | Red (New), blue (Open), grey (On Hold), black (Resolved or Closed) | One entry on the day each ticket was created. |
| **Recurring Tickets** | Shown as "R Ticket (frequency)" | The next date a recurring ticket will run. |
| **Invoices** / **Quotes** | Blue / purple | Shown on the invoice or quote date, and only to people who have the sales module. |
| **Vendors** / **Clients** | Brown | On the date they were added. Client entries appear only on the main calendar. |

Inside a client's own calendar only that client's entries are shown. Ticket, invoice and quote entries are also limited to the clients you are allowed to see. Technician names in calendar titles are cut to 9 characters followed by "...".

### Add a calendar and an event

Use separate calendars to keep kinds of entry apart, for example **Team meetings**, **Maintenance windows** and **Client reviews**.

1. Click **+** in **Calendars**, give the calendar a **Name** and pick its **Color**, then **Create**. The three-dot menu next to a calendar renames it and changes its colour (**Rename**); only an administrator sees **Delete**, which also deletes all its events.
2. Click **New Event**.
3. On the **Event** tab choose the **Calendar**, type a **Title**, and set **Start / End**. Entering a start fills the end one hour later.
4. On **Details** add a **Location** and a description. On **Attendees** choose a **Client** if the event concerns one. Click **Create**.

![The New Event pop-up with its Event, Details and Attendees tabs](images/field-work/08-05-new-event.png)

*Figure 7 — **New Event**. (1) The three tabs. (2) **Calendar**. (3) **Start / End**. (4) **Repeat**.*

![The Attendees tab with a client list](images/field-work/08-18-new-event-attendees.png)

*Figure 8 — The **Attendees** tab: a **Client** list. **Email Event** appears below it only when a mail server is configured in Administration → Settings → Mail.*

![The New Calendar pop-up with name and colour](images/field-work/08-06-new-calendar.png)

*Figure 9 — **New Calendar**.*

**Email Event** sends the client's primary contact a short "New Calendar Event" message with the title and start time. Editing the event sends a second message, "Calendar Event Rescheduled". It was not verified on a live mail server.

> **Note.** The **Repeat** list is greyed out in this release, so an event cannot repeat. Add each date as its own event.

To change an event, click it on the calendar, edit and click **Save**. **Delete** is in the same pop-up. A client's name set on an event also puts it on that client's own calendar.

### Choose your calendar colour

Each technician has a personal colour that tints their appointments on the calendar so a dispatcher can tell them apart.

1. Open the account menu (your name, top right) → **Account** → **Integrations**.
2. Under **My Calendar Color** pick a colour and click **Save Color**.

![The Integrations page with My Calendar Color and Outlook Calendar Sync](images/field-work/08-10-my-calendar-color.png)

*Figure 10 — **Integrations** on your account page.*

### Subscribe in another calendar app

Every signed-in user can have a private feed address. It lists your own scheduled tickets and appointments from the last 30 days onward and refreshes when your calendar app asks again. For safety the address is **created by you and shown only once**: the app keeps only a fingerprint of it, so it cannot show the address again later.

1. In the **Calendar Sync** card click **Generate my link**. (If you already have a personal link, or your older link still works, the button says **Generate a new link**.)
2. The page reloads with a yellow note, **Copy your link now. For security it is shown only once.**, and the addresses. Copy what you need before you leave the page.
3. For Outlook (Classic) use **Copy** under **Outlook (Classic)** and paste it into Outlook: **Calendar → Open Calendar → From Internet**.
4. For Apple Calendar or the new Outlook click **Subscribe Now**.
5. For Google Calendar copy the second address and use **Settings → Add calendar → From URL**.

![The Calendar Sync card before a link exists](images/field-work/08-19-calendar-sync-no-link.png)

*Figure 11 — **Calendar Sync** before you have a link: **You do not have a feed link yet.** and **Generate my link**. Once a link exists the card says **You have a personal feed link. It cannot be shown again; generate a new one to replace it.***

![The Calendar Sync card right after a link was generated](images/field-work/08-04-calendar-sync.png)

*Figure 12 — Right after **Generate my link**. (1) The one-time warning. (2) The `webcal://` address. (3) **Subscribe Now**. (4) The `https://` address.*

**Generate a new link** replaces the old one at once: a calendar app still using the previous address stops receiving visits, so you must paste the new address into it. Do it if you think someone else has seen the address. A link made by an older release keeps working until the date the card shows ("Your existing link keeps working until ..."); generate a new personal link before then. An administrator can end those older links early with **End legacy links now** in the **Legacy calendar feed links** card of Administration → Settings → **Security**. The link stops working if your account is archived or switched off.

The feed lists (a) appointments from the **Appointments** card where **you** are the technician and (b) old-style single appointments on tickets assigned to you. Appointments on archived tickets are left out, and an unassigned card appointment is in nobody's feed. The address is 256 random bits and carries the token in the web address, so it can appear in web server and proxy logs. A personal link has no expiry: it stays valid until you replace it or your account is disabled or archived, and it ignores the 7-day window of older links. Treat the address as a password: anyone who has it can read your visits. The feed is read-only. Generating a link was tried in the demo; the feed was not tried with real calendar apps in this guide.

### Legacy calendar feed links

#### In one minute

Older releases made calendar feed addresses from your user number and the installation id, not from a random secret. Those old addresses were allowed to keep working for a short time after the upgrade so calendar apps did not stop overnight. The **Legacy calendar feed links** setting (`calendar_legacy_links`) is the switch for that grace period. It is on by default. An administrator can switch it off for good with **End legacy links now**. After that only links made with **Generate my link** work, and a calendar app still using an old address gets "Unauthorized" and shows no appointments until its owner pastes in a new address.

#### How it works

![Flow chart: a calendar app asks for the feed; a personal token of 32 or more characters is accepted; an old-style link is accepted only while the legacy setting is on and the user's window is open; everything else gets 401](concepts/diagrams/calendar-feed-link-check.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | agent/calendar_feed.php (401 when the token, after non-letters and non-digits are removed, is shorter than 32 characters); includes/calendar_feed_token.php, function calendarFeedTokenResolve (same check) |
| 3 | includes/calendar_feed_token.php, function calendarFeedTokenResolve (sha256 of the token compared with the stored fingerprint; active, not archived, staff users only) |
| 4 | includes/calendar_feed_token.php, function calendarFeedTokenResolve (reads the setting through secSetting); includes/security_policy.php, default `calendar_legacy_links` = 1 |
| 5 | includes/calendar_feed_token.php, function calendarFeedTokenResolve (old-style link and `user_calendar_legacy_until` in the future; the user must also be active, not archived and staff) |
| 6, 7 | agent/calendar_feed.php (401 "Unauthorized" when no user is resolved) |
| End button | admin/post/settings_security.php, handler `end_calendar_legacy_links`; admin/settings_security.php, card "Legacy calendar feed links" |

</details>

##### The same flow as text

1. **Calendar app:** Asks for the feed address with its token → go to step 2.
2. **RivetMSP:** Is the token at least 32 letters and digits long? (security check) → yes: go to step 3; no: go to step 7.
3. **RivetMSP:** Does the token's fingerprint match an active, non-archived staff user? (security check) → yes: go to step 6; no: go to step 4.
4. **RivetMSP:** Is Legacy calendar feed links still accepted? (security check) → ended: go to step 7; accepted: go to step 5.
5. **RivetMSP:** Is this an old-style link of an active staff user whose window is still open? (security check) → yes: go to step 6; no: go to step 7.
6. **RivetMSP:** Send that user's appointments (read-only)
7. **RivetMSP:** Answer 401 Unauthorized

#### Details

- **Default and values:** on (`1`). Any stored value other than 1 is saved as 0 (off).
- **Where to change it:** Administration → Settings → **Security**, card **Legacy calendar feed links**. Administrators only. While the setting is on the card shows **Accepted**, how many staff accounts are "still on a legacy link inside the window", and the **End legacy links now** button (it asks you to confirm). Once off it shows **Ended** and "Only per-user tokens are accepted." The card has no button to switch the setting back on; the page's other save buttons do not change it. Not verified: whether any other route (such as a database edit) is supported for turning it back on.
- **What the button does:** it turns the setting off and clears the end date of every user's grace period, in one step. It is written to the activity log and the audit log, with the number of users who still had a legacy end date stored (this includes windows that had already run out). The message shown afterwards is "Legacy calendar feed links ended. Staff who had not generated a new link must do so on the Calendar page."
- **The window per user:** an old-style link works only for a user who has not made a new link and whose end date is still in the future. Upgrading to the release that introduced personal tokens gave every staff account a window of 7 days. Making a new link with **Generate my link** or **Generate a new link** clears the window at once. The user's own **Calendar Sync** card shows the date ("Your existing link keeps working until ...").
- **What switching it off breaks:** only calendar apps still subscribed with an old-style address. Personal links made with **Generate my link** are not affected. Those users must open **Calendar**, generate a new link, and re-subscribe. The change is one-way for them: their old address cannot be used again.
- **Why it matters:** an old-style address never changes unless its owner makes a new link, and the same installation id is used for everyone's address. Ending the grace period removes that older kind of link. This is a protection of calendar data, not a fix for a link that is already known to someone: for that, the owner generates a new link.
- **What goes wrong:** a technician reports "my calendar is empty" or the app reports an authorization error. Check that they have generated a personal link since the upgrade, that their account is active and not archived, and that they pasted the new address (the old address is not shown again).
- **Not covered:** the feed itself was not tried against real calendar apps in this guide.

See also: [Subscribe in another calendar app](#subscribe-in-another-calendar-app) above and the [Security settings reference](reference/04-users-roles-and-security.md#legacy-calendar-feed-links-card).

### Sync with Outlook

Instead of the feed, the app can push appointments to a technician's Outlook calendar. An administrator first enters the Azure app details under Administration → **Settings** → **Calendar sync** (**Tenant ID**, **Application (Client) ID**, **Client Secret**; the **Redirect URI** to copy into Azure is shown on the page). Each technician then clicks **Connect Outlook Calendar** under **Integrations**. After that, appointments assigned to them create, update and remove events in their Outlook calendar. The **Sync All Appointments to Outlook** card on the admin page has a **Scope** (**Upcoming appointments only** or all) and **Sync Now**, to re-send appointments after a reconnect; only appointments whose technician has connected Outlook are sent, and appointments with no technician are skipped. The sync is two-way: a scheduled job (`cron/outlook_schedule_sync.php`) pulls an event that the technician moved or deleted in Outlook back into the appointment, so that job must run. A **Setup Guide** card on the page walks through the Azure registration.

![The administrator's Outlook Calendar Sync page](images/field-work/08-11-outlook-sync-admin.png)

*Figure 13 — Azure app credentials, filled in with placeholder values. Example data, not a live connection; not verified against Microsoft services.*

### Send new tickets to the right technician

Automatic dispatch picks a technician for a ticket with this rule:

1. Only people who can work the ticket are considered: active users whose role is an administrator role or has **Modify** (or more) on the ticketing module, and who are not restricted to other clients (a user limited to a list of clients counts only for tickets of those clients).
2. If the ticket's category has a **Required Skill**, look at those people who hold that skill. If the category has none, or nobody holds it, look at all of them.
3. From that group choose the one with the **fewest open tickets** (not resolved, not archived). A tie goes to the person with the lowest user number.

The chosen technician becomes the ticket's assignee, replacing any assignee the ticket already had, and gets a notification in the app. Nothing is booked on the calendar. If nobody qualifies the ticket is left as it was, with no message. The action runs only when a rule's trigger (for example **Ticket created** or an update) and conditions match.

Set it up in four steps:

1. **Create skills.** Administration → **Tags & categories** → **Tags**, choose the **Technician** filter and add tags such as *Networking* or *Hardware and printers*.
2. **Give skills to people.** Administration → **Users**, click **Skills** next to a user, pick skills and **Save Skills**.
3. **Ask for a skill.** Administration → **Tags & categories** → **Categories** (Ticket), edit a category and choose a **Required Skill**.
4. **Switch dispatch on** with a ticket automation rule (below).

![The Users page with the Skills button highlighted](images/field-work/08-12-users-skills-button.png)

*Figure 14 — (1) **Skills** on a user's row.*

![The Skills pop-up for a technician with two skill tags chosen](images/field-work/08-13-technician-skills.png)

*Figure 15 — **Skills**.*

![Technician tags listed in Administration](images/field-work/08-14-skill-tags.png)

*Figure 16 — Skill tags are ordinary tags of the **Technician** type.*

![The ticket category edit pop-up with a Required Skill list](images/field-work/08-15-category-required-skill.png)

*Figure 17 — **Required Skill** on a ticket category; the first choice is **None (workload balance only)**. The same pop-up has the **SLA exempt** and **Non-billable** switches.*

Administrators count as technicians for dispatch, and so does anyone whose role can change tickets; billing-only roles and read-only roles do not. Give each person only the skills they really hold and leave the rest to the rule's fallback.

### Automate with ticket rules

Administration → **Ticketing** → **Tickets** → **Ticket automation** lists rules that run when a ticket is created, when it is updated, on a schedule, or when a monitoring alert arrives. A rule has a trigger, conditions and one or more actions. Rules with the trigger **Ticket created** run at the moment the ticket is saved; scheduled checks run when the cron job runs. The two actions that matter for field work:

| Action | What it does |
|---|---|
| **Auto-dispatch (skill + workload match)** | Assigns the ticket as described above. |
| **Add worksheet from template** | Adds the chosen worksheet template once to the ticket. The worksheet is ordinary, not **Is Required**. |

![The ticket automation rules list with two field-work rules](images/field-work/08-16-automation-rules.png)

*Figure 18 — Two rules: one auto-dispatches **On-Site** tickets and one adds the visit sign-off worksheet to them.*

![The new automation rule pop-up](images/field-work/08-17-new-automation-rule.png)

*Figure 19 — **New Automation Rule**. Pick a trigger, add conditions (for example **Ticket category** equals **On-Site**) and choose the actions.*

The full list of triggers, conditions and actions is in [Ticketing Setup and Templates](37-ticketing-setup-and-templates.md).

### Keep track of mileage

Trips (miles driven to a client) are logged under Finance → **Trips**, and per client in the client's sidebar. See [Expenses, Revenues, Accounts and Trips](18-expenses-revenues-accounts.md).

## Reference

### Appointment durations

| Choice | Length |
|---|---|
| 30 min, 1 hr, 1.5 hr, 2 hr, 3 hr, 4 hr | As named. |
| 8 hr (All day) | Eight hours from the start time. |
| Custom end time | You choose the end date and time. |

### Appointment type

| Type | Meaning |
|---|---|
| **Remote** | Work done by connecting from the office. |
| **Onsite** | A visit at the customer's location. |

The same two words are used on time entries (see [Ticket Billing and Worksheets](06-ticket-billing-and-worksheets.md)).

## Tips and good practice

- Add the visit as soon as you promise it, and put the access details in **Notes**.
- Use **Onsite** only for real visits so reports on on-site time stay honest.
- Ask each technician to set a personal colour once; the week view is then readable at a glance.
- Keep skill tags few and meaningful. Too many skills spread tickets thinly.
- Review the dispatch rule when someone leaves; an inactive user is skipped automatically.

## Related guides

- [Service Desk: Tickets](05-service-desk-tickets.md) — the ticket page and its cards.
- [Ticket Billing and Worksheets](06-ticket-billing-and-worksheets.md) — logging time on site and getting a signature.
- [Projects](09-projects.md) — larger jobs with milestones.
- [Ticketing Setup and Templates](37-ticketing-setup-and-templates.md) — automation, categories and statuses.
- [Integrations](29-integrations.md) — the Outlook calendar connection with the other Microsoft links.
