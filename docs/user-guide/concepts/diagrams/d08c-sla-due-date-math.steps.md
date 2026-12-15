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
