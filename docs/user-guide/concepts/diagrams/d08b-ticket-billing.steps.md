1. **You:** Log time on a reply, with a labor type chosen → go to step 2.
2. **RivetMSP:** Labor type chosen, Charge now ticked and time logged above zero? (Show Ticket Charges only hides the box) → yes: go to step 3; no: go to step 4.
3. **Database:** Charge line saved: hours rounded up to the next half hour (minimum 0.5) times the labor type rate (stored data) → go to step 4.
4. **You:** Optionally add or edit charges by hand (the card hides the buttons once the ticket is resolved) → go to step 5.
5. **RivetMSP:** Changing Billable needs Modify on tickets and on quotes and invoices (security check) → allowed: go to step 6.
6. **Database:** Billable saved and marked as set by a person, so a later category change keeps it (stored data) → go to step 7.
7. **You:** Close the ticket once outtake forms are signed and required worksheets finalized → go to step 8.
8. **RivetMSP:** Closed, billable, not archived and not linked to an invoice (dashboard tile test)? → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Not counted as Ready to bill
10. **RivetMSP:** Ready to bill: dashboard estimate is logged time times client hourly rate → go to step 11.
11. **RivetMSP:** Invoice button needs Modify on both modules; a paid invoice cannot be added to (security check) → allowed: go to step 12.
12. **Database:** One invoice line: time rounded to the nearest 15 minutes times the client's hourly rate (stored data) → go to step 13.
13. **RivetMSP:** Ticket linked to the invoice and leaves Ready to bill

*Note: Lines on the Charges card are not copied to the invoice.*
