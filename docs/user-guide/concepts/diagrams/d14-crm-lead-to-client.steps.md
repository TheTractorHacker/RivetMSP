1. **You:** Add a lead: New Lead with Is Lead ticked → go to step 2.
2. **Database:** One client row flagged as a lead, with source, stage, owner and score (stored data) → go to step 3.
3. **You:** Drag the card to a stage on the board (or use Convert to Client in the list menu) → go to step 4.
4. **RivetMSP:** Allowed? Client Modify, access to this client, valid page token (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Refused: nothing changes
6. **RivetMSP:** Is the new stage Converted? → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Stage saved. It is still a lead
8. **RivetMSP:** Switch the lead flag off, set status Converted, write an audit row. Same record, nothing copied → go to step 9.
9. **RivetMSP:** Listed under Clients. Contacts, locations and deals keep their client → go to step 10.
10. **You:** Fill in the hourly rate, payment terms and tax ID in Edit Client (the Billing tab appears only when the accounting module is on)
11. **You:** Log an activity on a contact with a Reminder time → go to step 12.
12. **Database:** Activity saved with its reminder time (stored data) → go to step 13.
13. **Cron:** Reminder time passed, not completed, not yet reminded? → no: go to step 14; yes: go to step 15.
14. **Cron:** Nothing yet. Checked again on the next main cron run
15. **RivetMSP:** Notify the owner; with no owner, notify all staff who can see the client → go to step 16.
16. **Database:** Mark as reminded, so it never fires twice
