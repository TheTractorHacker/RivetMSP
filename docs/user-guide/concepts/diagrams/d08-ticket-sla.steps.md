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
