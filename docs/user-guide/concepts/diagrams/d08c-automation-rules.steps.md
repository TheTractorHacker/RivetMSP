1. **RivetMSP:** Ticket created or updated: runs at once → go to step 3.
2. **Cron:** Next pass of the main cron job: new RMM alert, asset offline or online (once per event), and the scheduled check of every open ticket → go to step 3.
3. **Database:** Is the rule enabled and its trigger the one that fired? → no: go to step 5; yes: go to step 4.
4. **RivetMSP:** Do all conditions match? (none set: ticket created and updated rules match all) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Nothing happens and nothing is logged
6. **RivetMSP:** Run the actions top to bottom, lowest rule order first → go to step 7.
7. **RivetMSP:** Assign, escalate, close and resolve actions keep the checks: eligible technician, signed forms (security check) → a result was produced (scheduled rules log only then): go to step 8.
8. **Database:** A row in the Automation Run Log: time, rule, trigger, client, ticket or asset, result (stored data)
