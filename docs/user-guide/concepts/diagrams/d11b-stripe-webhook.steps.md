1. **Stripe:** Sends a signed event to the guest/payment_webhook.php address (outside service) → go to step 2.
2. **RivetMSP:** Is there an active Stripe provider and a valid signature? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused: 400 for a bad signature or empty body, 503 when no active provider
4. **Database:** Has this event id been stored before? (security check) → yes: go to step 5; no: go to step 6.
5. **RivetMSP:** Acknowledged as duplicate; 503 if the first copy is still running
6. **RivetMSP:** Which type of event is it? → refund or dispute: go to step 7; processing, failed, canceled: go to step 8; succeeded: go to step 9.
7. **RivetMSP:** Refund or dispute: save a reversal row, history and notice; payment and invoice stay as they are
8. **RivetMSP:** Processing, failed, canceled or bank verification: update the charge attempt
9. **RivetMSP:** Succeeded: does it belong to this install, client and currency, and is it new? (security check) → no: go to step 10; yes: go to step 11.
10. **RivetMSP:** Ignored; or invoice no longer payable: history Payment unrecorded and a notice
11. **Database:** Record one payment per PaymentIntent under the invoice lock; set Paid or Partial (stored data) → go to step 12.
12. **RivetMSP:** Fee expense, notice, receipt email; event marked processed
