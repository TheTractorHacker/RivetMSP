Status names are the ones shown on screen. A paid invoice is locked until a payment is deleted.

1. **You:** Create a quote: status Draft → go to step 2.
2. **You:** Email it or choose Mark Sent: status Sent → go to step 3; go to step 4.
3. **Browser:** Client opens the quote link: status Viewed → go to step 4.
4. **RivetMSP:** Is the quote Sent or Viewed and not past its expiry date? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Answer refused: the quote can no longer be changed
6. **RivetMSP:** Client accepts or declines: Accepted or Declined → go to step 7.
7. **RivetMSP:** Is the quote Accepted and not yet invoiced? (security check) → yes: go to step 8; no: go to step 16.
8. **RivetMSP:** Create a Draft invoice from the quote; quote becomes Invoiced → go to step 9.
9. **You:** Email the invoice or choose Mark Sent (Draft only): status Sent; queued for accounting → go to step 10.
10. **RivetMSP:** Add payment: invoice open, amount above zero and not over the balance? (security check) → yes: go to step 11.
11. **RivetMSP:** Payment saved under an invoice lock; status Partial or Paid → go to step 12.
12. **RivetMSP:** Is anything still owed? → yes: go to step 13; no: go to step 14.
13. **Cron:** Reminder emails after the due date; late fee if both switches are on → go to step 10.
14. **RivetMSP:** Paid: a closed record, no edits, cancel or delete → go to step 15.
15. **You:** Delete a payment (Sales Full and Financial Full): invoice reopens; Stripe money is not refunded (security check) → go to step 10.
16. **RivetMSP:** Refused: only an accepted quote can be invoiced, and an invoiced quote cannot be invoiced again
