1. **Cron:** Scheduled job runs (only while Enable Cron Job is on) → go to step 2.
2. **RivetMSP:** Is a recurring invoice Active with Next Date equal to today? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing is created; a Next Date in the past never fires, staff get a notice
4. **Database:** Take the next invoice number (stored data) → go to step 5.
5. **RivetMSP:** Create invoice dated today, status Sent, due date set by client net terms; copy lines and saved total → go to step 6.
6. **RivetMSP:** Last Sent becomes today; Next Date becomes today plus one month or one year → go to step 7.
7. **RivetMSP:** Are Recurring Invoice Emails and Email Notify both on? → yes: go to step 8; no: go to step 9.
8. **Email server:** Email link to primary contact and other billing contacts → go to step 9.
9. **RivetMSP:** Invoice exists; AutoPay is tried only on its due date
10. **You:** Set a linked contract to Expired or Cancelled, or delete it → go to step 11.
11. **RivetMSP:** Is the person allowed? Sales Modify to edit, Sales Full to delete (security check) → yes: go to step 12.
12. **RivetMSP:** Every Active recurring invoice linked to the contract becomes Inactive, with a history row → go to step 13.
13. **RivetMSP:** Billing stops until someone sets it Active and gives it a future Next Date
