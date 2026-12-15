1. **Cron:** Find invoices from a recurring invoice that are due today, Sent or Viewed, with AutoPay set → go to step 2.
2. **RivetMSP:** Is the saved card there and its Stripe provider active? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing is charged; at most a line in the activity log
4. **RivetMSP:** Is the invoice below the provider's card Threshold? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Autopay skipped: history row and notice, collect another way
6. **RivetMSP:** Claim once per invoice and day, then claim a charge attempt under the invoice lock (security check) → refused: go to step 7; claimed: go to step 8.
7. **RivetMSP:** Refused: another attempt is live, or needs review; no charge
8. **Stripe:** Charge the remaining balance off-session with one fixed idempotency key (outside service) → go to step 9.
9. **Stripe:** What did Stripe answer? → succeeded, amount matches: go to step 10; processing: go to step 11; failed or error: go to step 12; amount differs: go to step 13.
10. **RivetMSP:** Succeeded: payment recorded once, status Paid, receipt, fee expense
11. **RivetMSP:** Processing (bank debit): history Payment pending; the webhook settles it
12. **RivetMSP:** Declined or error: history Payment failed; not tried again on later days
13. **RivetMSP:** Succeeded but amount differs: not recorded; Needs Review notice
