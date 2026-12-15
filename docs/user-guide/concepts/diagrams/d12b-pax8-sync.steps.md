1. **Cron:** Scheduled job runs and reaches the Pax8 step → go to step 2.
2. **RivetMSP:** Is Pax8 enabled with credentials, and not synced in the last 24 hours? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing happens, including the billing step
4. **Pax8:** Pull every company; keep mappings already made (outside service) → go to step 5.
5. **RivetMSP:** For each mapped company replace its stored subscriptions and costs → go to step 6.
6. **RivetMSP:** Is Automated Billing on globally and for this client? → no: go to step 12; yes: go to step 7.
7. **RivetMSP:** Is the subscription Active and its product's billing rule enabled? → no: go to step 11; yes: go to step 8.
8. **RivetMSP:** Add or update a line on the client's Pax8 recurring invoice at a fixed price or cost plus markup → go to step 9.
9. **RivetMSP:** Cancelled subscriptions have their line archived, not deleted; total recalculated → go to step 10.
10. **RivetMSP:** The recurring invoice is made with Next Date set to the day it is created; set a future Next Date or it only raises a notice
11. **RivetMSP:** Subscription left unbilled and counted as skipped
12. **RivetMSP:** Costs are stored; no billing lines are written
