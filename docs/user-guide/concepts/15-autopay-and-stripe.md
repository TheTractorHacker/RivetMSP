# AutoPay and Stripe

## In one minute

AutoPay charges a client's saved card automatically when an invoice made from a recurring invoice reaches its due date. Stripe is the service that holds the card and moves the money. RivetMSP never stores card numbers.

Charging money by machine has to be safe against double charges, so every card charge goes through the same gate. The gate claims the invoice, works out what is still owed, and allows only one live attempt at a time. If something goes wrong halfway, the invoice is marked for review instead of being charged again. A separate door, the Stripe webhook, lets Stripe report results back, such as a bank debit that clears days later.

Stripe cannot be run here, so everything on this page was read from code and is not verified against a live Stripe account.

## How it works

### The due-date charge

![Flow chart of the AutoPay charge on the due date: checks, the charge claim, the Stripe answer and the four outcomes](diagrams/d11-autopay-charge.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | cron/cron.php, "Start Recurring Payments" query (invoice_due = CURDATE(), status Sent or Viewed, joined to recurring_payments) |
| 2, 3 | cron/cron.php, lookup of client_saved_payment_methods and payment_providers (active only) |
| 4, 5 | includes/billing_guards.php, function cardPaymentAllowedForInvoice; cron/cron.php, invoiceHistoryOnce "Autopay skipped" |
| 6, 7 | includes/charge_attempts.php, functions autopayClaimToday and chargeAttemptClaim |
| 8 | cron/cron.php, chargeAttemptSend and includes/class_stripe_payment_provider.php, chargeSavedMethod; includes/billing_guards.php, stripeAmountToMinor |
| 9 to 13 | cron/cron.php, the branches after the charge; includes/charge_attempts.php, chargeAttemptStoreResult, chargeAttemptStoreException, chargeAttemptFinish; includes/billing_guards.php, insertStripePaymentOnce |

</details>

### The same flow as text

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

### The Stripe webhook

![Flow chart of the Stripe webhook: signature check, duplicate check, event type and how a successful payment is recorded once](diagrams/d11b-stripe-webhook.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 to 3 | guest/payment_webhook.php (provider lookup, verifyWebhook); includes/class_stripe_payment_provider.php, function verifyWebhook |
| 4, 5 | guest/payment_webhook.php, INSERT IGNORE into payment_webhook_events and the duplicate branch |
| 6, 7 | guest/payment_webhook.php, the charge.refunded and charge.dispute.* branch; includes/charge_attempts.php, function stripeRecordReversal |
| 8 | guest/payment_webhook.php, the payment_intent.processing / payment_failed / canceled / requires_action branch; includes/charge_attempts.php, chargeAttemptSettleIntent |
| 9, 10 | guest/payment_webhook.php, stripeIntentMatchesInvoice and the payable-invoice query; includes/billing_guards.php, stripeUnrecordedIntentIsOurs |
| 11, 12 | includes/billing_guards.php, insertStripePaymentOnce and stripePaymentFinalStatus; guest/payment_webhook.php, fee expense, notice, receipt |

</details>

### The same flow as text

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

## Details

### AutoPay states

| State | Meaning |
|---|---|
| Off | The recurring invoice has no AutoPay record |
| On | A saved card is chosen. An agent (Sales Modify) or a client's primary or billing contact in the portal can switch it on or off |
| Removed automatically | The client deletes the saved card in the portal, or the payment provider is deleted. |

AutoPay applies to invoices created from that recurring invoice. On the invoice's due date, in the scheduled job, the invoice must be **Sent** or **Viewed**. A Partial invoice is not charged by AutoPay.

Things that follow from the code:

- **Only the due date is tried.** The query matches invoices whose due date is today. If the scheduled job is down that day, or a charge is declined, AutoPay does not try again on later days. Collect it by hand, or charge the saved card from the invoice.
- **At most one claim per invoice per day.** A decline is not retried on the next 5-minute run. The one exception: if the gate says another attempt is live ("in progress"), today's claim is released and a later run the same day may try again.
- **The amount is the balance still owed,** not the invoice total, rounded to whole cents and converted to the currency's smallest unit (zero- and three-decimal currencies are handled).
- **The Threshold** of the provider is enforced against the invoice total, not the balance being charged: an invoice at or above it is skipped with a history row "Autopay skipped" and a notice, once per day.
- **The currency** is the one stored on the recurring payment (copied from the recurring invoice when AutoPay was set), not the invoice's own currency.
- **The gateway fee expense** differs by path. The scheduled job books invoice total times the percentage plus the flat fee, so a partial-balance charge books a larger fee than the percentage of what was charged. The webhook, portal and agent paths use the amount actually paid.
- **No saved card, or the provider is inactive:** only an activity-log line is written. If the Stripe keys, customer or method id are missing, nothing is written.
- **Older AutoPay records with no saved card** take a different path: the job records a payment for the full invoice amount with the reference "Paid via AutoPay" and sets the invoice Paid, with no charge at all. It does not look at earlier partial payments, so it can overpay an invoice. The screens in this release always save a card, so this reads as a leftover for old data. Not verified live.

### Outcomes of a charge

| Stripe answer | What RivetMSP does | History line |
|---|---|---|
| Succeeded, amount equals balance | Records the payment once (method Stripe, reference "Stripe - " and the PaymentIntent id), sets Paid or Partial, adds the gateway fee as an expense if configured, queues a receipt, notifies | "Online Payment added (autopay)" |
| Processing (bank debit) | Attempt becomes pending; nothing is charged again; the webhook records the payment when it clears | "Payment pending" |
| Declined, error, cancelled | Attempt is failed; invoice stays open | "Payment failed" |
| Succeeded but amount differs | Not recorded; attempt closed; staff notified | "Payment failed" plus a notice "Invoice Payment Needs Review" |
| Timeout or server error | Attempt stays claimed with its key, because Stripe may have charged | "Payment failed" (error text in the log) |
| Taken at Stripe but the invoice was locked | Webhook records it later; staff notified | none |

A succeeded charge on an invoice that stopped being payable meanwhile is recorded but gets no receipt and no "Invoice Paid" notice; instead history says "Payment needs review".

### Charge-attempt states

Every card charge from any path (AutoPay, an agent's **Pay with Saved Card**, the client portal, the guest pay page) first claims an attempt row.

| State | Meaning | How long it blocks other charges |
|---|---|---|
| processing | Claimed; the Stripe call is in flight or its answer was not stored | 900 seconds. A guest-page intent stays live 3,600 seconds |
| pending | Stripe accepted a bank debit that has not cleared | 10 days |
| succeeded | The payment was recorded | not live |
| failed | Declined, cancelled, abandoned or cleared by an administrator | not live; a new attempt is allowed |

How the gate decides, in order:

1. Lock the invoice row. Refuse if it is Draft, Paid, Cancelled or Non-Billable ("not payable") or nothing is owed.
2. If another attempt is live, refuse: "in progress" or, for a bank debit, "pending".
3. An old attempt that is no longer live is not dropped. If it is for the same balance and card, its idempotency key is reused, so if Stripe did take the charge, Stripe returns the original payment instead of making a second one.
4. Otherwise Stripe is asked about the old payment. An old attempt is closed only when Stripe says canceled, requires_payment_method or missing, or when a search by attempt key finds nothing. If Stripe cannot be asked, the gate refuses as "in progress" (no history row) and a later run retries. After 23 hours, or when Stripe reports another live status (for example succeeded or processing), or an idempotency conflict was already hit, it refuses as "needs review" and writes "Payment needs review" in the invoice history.
5. A guest-page payment left unfinished is cancelled at Stripe by the scheduled job after an hour, up to 50 per run, so it cannot block AutoPay.

An administrator can clear a stuck attempt from the invoice page with a reason. RivetMSP asks Stripe first, cancels the payment there, and refuses if Stripe says it succeeded or is processing. See [A card payment that gets stuck](../17-payments-autopay-stripe.md#a-card-payment-that-gets-stuck).

The idempotency key is built from the install, invoice, balance in cents, card and a sequence number. It carries no clock, so two paths racing for the same balance cannot both reach Stripe. The older minute-bucket key function still exists in the code but the charge paths use the attempt key.

### What the webhook handles

The webhook address is on the provider pop-up (Administration, Billing, Payment Providers). It must be reachable over HTTPS. In Stripe, subscribe it to these events:

| Event | Effect |
|---|---|
| payment_intent.succeeded | Records the payment once, if not already recorded |
| payment_intent.processing, payment_intent.requires_action (bank verification only) | Attempt becomes pending |
| payment_intent.payment_failed | Attempt becomes failed; an unfinished guest-page intent stays open |
| payment_intent.canceled | Attempt becomes failed, guest-page attempts included |
| charge.refunded, charge.dispute.created, .funds_withdrawn, .funds_reinstated, .closed | Recorded as a reversal; see below |

Any other event is stored and marked ignored. The task page for connecting Stripe lists only payment_intent.succeeded. With only that event, pending bank debits, refunds and disputes never reach RivetMSP. Subscribe to all of the above to get the behaviour described here.

How it protects you:

- The signature is checked with the signing secret saved on the provider. A missing secret, a bad signature or an empty body gets HTTP 400. No active Stripe provider gets 503.
- Each Stripe event id is stored once. A repeat is answered 200 and ignored. If the first copy is still being handled, the repeat gets 503 so Stripe retries; a copy stuck in "received" for more than 15 minutes is taken over.
- Event states in the table: received, processed, ignored, error.
- A payment is recorded only if the PaymentIntent carries this install's marker, the same client and the same currency as the invoice. This keeps two installs sharing one Stripe account from recording each other's money.
- Only one payment is ever recorded per PaymentIntent, whichever of the webhook, the return page, the agent or AutoPay gets there first.
- If the invoice is no longer payable (Draft, Paid, Cancelled, Non-Billable), the money is not recorded. History says "Payment unrecorded" and staff get "Invoice Payment Needs Review": refund or credit it in Stripe.
- If the amount differs from the balance, the payment is still recorded and flagged ("Payment amount differs"; an overpayment also gets "Payment overpaid").
- If the invoice is locked by another request, the webhook answers 503 and forgets the event, so Stripe's retry is processed.

### Refunds and chargebacks reported by Stripe

For a payment this install recorded, a refund or dispute creates or updates a reversal row (one per refund total or per dispute), writes the history line "Payment refunded" or "Payment disputed", notifies staff and writes an audit entry. The payment and the invoice status are not changed. The code has a Stripe refund function but no screen or job calls it, so refunds are made in the Stripe dashboard.

### Settings and permissions

- Provider keys, webhook secret, account, **Threshold** and fee expense: [Payment Providers (Stripe)](../reference/11-billing-contracts-and-payments.md#payment-providers-stripe), [Stripe keys and webhook](../reference/11-billing-contracts-and-payments.md#stripe-keys-and-webhook), [Threshold](../reference/11-billing-contracts-and-payments.md#threshold), [Deleting a provider and AutoPay](../reference/11-billing-contracts-and-payments.md#deleting-a-provider-and-autopay).
- **Enable Cron Job** is required for AutoPay. [Reference](../reference/02-mail-and-notifications.md#enable-cron-job).
- Charge a saved card: **Sales** and **Financial** at Modify, and the invoice must be Sent or Viewed. Clear a stuck attempt: an administrator.
- Task page: [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md).

### What can go wrong

| Symptom | Cause |
|---|---|
| Declined AutoPay is never retried | By design; collect by hand |
| Nothing charged on the due date | Cron was down that day, invoice not Sent or Viewed, card or provider missing, or invoice at or above the Threshold |
| "A bank payment ... is still processing" | A pending attempt (up to 10 days). Wait for the webhook |
| "Billing must check Stripe before it is charged again" | An old attempt could not be resolved. Check Stripe, then clear the attempt |
| Bank debit never turns into a payment | The webhook is not subscribed to payment_intent.succeeded, or the signing secret is wrong |
| Money taken, nothing recorded | Invoice was cancelled or not payable; look for "Payment unrecorded" and refund in Stripe |

Not verified live: all Stripe behaviour, including declines, bank debits, signature handling and webhook retries.

## Related guides

- [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md)
- [Quote, invoice and payment flow](13-quote-invoice-payment-flow.md)
- [Recurring invoices and contracts](14-recurring-invoices-and-contracts.md)
- [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md)
- [Billing settings reference](../reference/11-billing-contracts-and-payments.md)
