1. **Cron:** System cron starts the main job, cron.php, every 5 minutes → go to step 2.
2. **Redis:** Is another copy holding the main-job lock (30 minutes)? No Redis: no lock → yes: go to step 5; no: go to step 4.
3. **RivetMSP:** Exit at once, nothing runs
4. **RivetMSP:** Is Enable Cron Job on? → no: go to step 3; yes: go to step 6.
5. **RivetMSP:** Exit: already running
6. **RivetMSP:** Clean up old rows and delete logs older than the retention days → go to step 7.
7. **RivetMSP:** Raise what is due: recurring tickets, invoices and expenses, reminders, late fees, auto-close, CSAT nudges → go to step 8.
8. **RivetMSP:** Update check (first run after 03:00), auto-backup if due, recovery watch → go to step 9.
9. **RivetMSP:** Seal new audit rows every run; verify the audit chain once a day (security check) → go to step 10.
10. **RivetMSP:** Webhooks and queued jobs, automation rules, RMM and UniFi sync → go to step 11.
11. **RivetMSP:** Included scripts: accounting, Pax8, Intune, metrics, scheduled reports, MCP expiry, CRM reminders, asset Trash → go to step 12.
12. **Database:** App log row: Cron executed successfully
13. **Cron:** Separate cron lines: mail queue and mail reader each minute, restore drill 03:45, agent build check every 5 minutes → go to step 14.
14. **RivetMSP:** Is that job's own switch on? (Enable Cron Job, Email-to-ticket parsing, Restore drill) → no: go to step 15; yes: go to step 16.
15. **RivetMSP:** Exit at once
16. **RivetMSP:** Do the work, then exit
