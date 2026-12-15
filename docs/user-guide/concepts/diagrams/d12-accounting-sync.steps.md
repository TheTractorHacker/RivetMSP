1. **RivetMSP:** Invoice marked Sent or emailed, quote sent, or an agent records a payment → go to step 2.
2. **RivetMSP:** Is Accounting on, connected, enabled and Auto-push on? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing is queued
4. **Database:** Queue job as pending; asking again resets the same job (stored data) → go to step 5.
5. **Cron:** Take up to 50 due pending jobs, oldest first, and mark each processing → go to step 6.
6. **RivetMSP:** Can an access token be obtained from the provider? (security check) → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Run stops and logs the error; jobs stay pending
8. **RivetMSP:** Already pushed before? → yes: go to step 13; no: go to step 10.
9. **RivetMSP:** Find or create the customer and items, then build the document from its lines (a payment has no items) → go to step 11.
10. **RivetMSP:** A payment whose invoice is not pushed yet? → yes, queue the invoice and wait: go to step 14; no: go to step 9.
11. **QuickBooks or Xero:** Create invoice, estimate or payment with a fixed request key (outside service) → go to step 12.
12. **RivetMSP:** Did it succeed? → yes: go to step 13; no, attempts left: go to step 14; no, fifth attempt: go to step 15.
13. **RivetMSP:** Delivered; remote id saved; never created twice
14. **RivetMSP:** Retry later: 5 minutes, 30 minutes, 2 hours, 6 hours
15. **RivetMSP:** Failed on the fifth attempt; an administrator must press Retry
