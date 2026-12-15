# Quote, invoice and payment flow

## In one minute

A quote is an offer, an invoice is the bill and a payment is the money that settles it. Each one has a status, and the status tells you what can happen next. A quote moves from Draft to Sent, then Accepted, then Invoiced. An invoice moves from Draft to Sent, then Partial or Paid. Some statuses lock the record: you cannot edit a Paid invoice, and you cannot change a quote the client has answered.

RivetMSP checks the status before every money action, so a payment cannot land on a cancelled invoice and a quote cannot be turned into two invoices. Deleting a payment reopens the invoice but never sends money back to a card. If a client paid by card through Stripe, you refund it in Stripe yourself.

## How it works

![Flow chart of a quote becoming an invoice and being paid, with the status after each step and the checks that refuse a change](diagrams/d09-quote-invoice-payment.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2 | agent/post/quote.php, handlers add_quote, mark_quote_sent, email_quote (only a Draft becomes Sent) |
| 3 | guest/guest_view_quote.php (Sent becomes Viewed on first open) |
| 4, 5, 6 | includes/billing_guards.php, function quoteCanBeAnswered; guest/guest_post.php, accept_quote and decline_quote |
| 7, 8 | includes/billing_guards.php, function quoteCanBeInvoiced; agent/post/quote.php, add_quote_to_invoice |
| 9 | agent/post/invoice.php, handlers mark_invoice_sent and email_invoice; includes/accounting_functions.php, function enqueueAccountingSync |
| 10, 11 | agent/post/payment.php, add_payment; includes/billing_guards.php, functions invoiceStatusAcceptsPayment, parsePositiveMoney, paymentFitsBalance, invoiceStatusAfterPayment |
| 12 | includes/billing_guards.php, function invoiceStatusAfterPayment (compared in cents) |
| 13 | cron/cron.php, the overdue-invoice block (reminder days and late fee) |
| 14 | includes/billing_guards.php, function invoiceStatusIsLocked |
| 15 | agent/post/payment.php, delete_payment |

</details>

### The same flow as text

Status names are the ones shown on screen. A paid invoice is locked until a payment is deleted.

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

## Details

### Quote statuses

| Status | How it is reached | What is then allowed |
|---|---|---|
| Draft | A new quote or a copy | Edit lines, dates and discount |
| Sent | **Mark Sent**, or e-mailing a Draft | Edit; client or agent may answer |
| Viewed | The client opens the link while the quote is Sent | Same as Sent |
| Accepted | The client accepts, or an agent chooses accept | Lines are locked; can be turned into an invoice |
| Declined | The client or an agent declines | Lines are locked |
| Invoiced | A Draft invoice was made from it (or an agent marked it invoiced) | Lines are locked; cannot be invoiced again |

- A client can answer only while the quote is Sent or Viewed and the expiry date has not passed. The date counts to the end of that day. An agent who accepts or declines for the client is not checked against the expiry date.
- Accept, decline and view of a quote or invoice use only the unguessable link key in the e-mailed link, with no login. The link is the credential: anyone holding it can accept or decline an open quote, so send it only to the client contact.
- E-mailing a quote or invoice queues the e-mail first and then changes a Draft to Sent. E-mailing is allowed in any status, so a quote or invoice can be re-sent.
- Only a Draft quote can be marked sent. Only an Accepted quote can be invoiced. Both rules stop a quote being billed twice.
- Making an invoice from a quote creates a Draft invoice. The due date is today plus the client's net terms, not the invoice date you pick. You then send it like any other invoice.
- Deleting a quote needs **Sales** at Full and removes its lines and history. The code does not stop you deleting an Invoiced quote.

### Invoice statuses

| Status | How it is reached |
|---|---|
| Draft | Created by an agent, or from a quote |
| Sent | **Mark Sent** (Draft only), e-mailing it, or created by the scheduled job from a recurring invoice |
| Viewed | The client opens the guest link while the invoice is Sent |
| Partial | A payment was recorded and something is still owed |
| Paid | Payments cover the total. Compared in whole cents, so a rounding crumb never keeps an invoice open |
| Cancelled, Non-Billable | Chosen by an agent; refused if the invoice has any payment |

There is no stored **Overdue** status. Payment checks accept the word, but nothing in the code sets it. An invoice counts as overdue when it is Sent, Viewed or Partial and its due date has passed.

Rules the code enforces:

- A payment can be added only to an invoice that is Sent, Viewed, Partial or Overdue. Not Draft, Paid, Cancelled or Non-Billable.
- The amount must be above zero, at most 99,999,999,999.99, and no more than the balance. The payment date must be a real date, not before the year 2000 and not more than 7 days ahead by default. The account must exist and not be archived.
- A Paid invoice is a closed record: no line edits, status changes, cancel or delete.
- Cancel, Non-Billable and delete are refused while any payment exists. Remove or reconcile the payments first.
- An invoice total cannot be lowered below what has already been paid, whether by a line change or by the discount.
- Payments, invoice edits and Stripe payments take the same row lock on the invoice, so two people acting at once cannot both pass a balance check.

### Who may do what

| Action | Permission |
|---|---|
| Create, edit, send, cancel or mark non-billable a quote or invoice; accept or decline a quote for a client; make an invoice from a quote | **Sales** at Modify |
| Delete a quote or an invoice | **Sales** at Full |
| Add a payment, a batch payment, or charge a saved card | **Sales** at Modify and **Financial** at Modify |
| Edit or delete a payment | **Sales** at Full and **Financial** at Full |
| Clear a stuck charge attempt | **Sales** at Modify and an administrator |

A user limited to certain clients can act only on those clients. See [Permissions](02-permissions-who-can-do-what.md).

### What deleting a payment really does

1. It needs **Sales** and **Financial** both at Full.
2. Under the invoice lock it recalculates the status: Paid if nothing is still owed, Partial if other payments remain, Sent if it was the only payment.
3. It writes the history line "Payment deleted" and an audit entry with the amount, date and account.
4. It deletes the payment row. That is all. No call is made to Stripe, so a card payment is not refunded.
5. The warning "Stripe payments must be manually refunded in Stripe" is only shown when an old Stripe setting is on. That setting was removed from the database in an earlier upgrade, so in this release you should not expect the warning. Refund in your Stripe dashboard before or after you delete the payment.
6. If the payment was already pushed to QuickBooks or Xero, nothing is reversed there. See [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md).

Editing a payment (also Sales Full and Financial Full) recalculates the status the same way and is also not sent to the accounting system.

### Refunds and chargebacks reported by Stripe

When Stripe tells RivetMSP about a refund or a dispute, it records it and notifies billing. It does not change the payment or the invoice. A person decides what to do. See [AutoPay and Stripe](15-autopay-and-stripe.md#refunds-and-chargebacks-reported-by-stripe).

### Overdue reminders and late fees

These run in the scheduled job, and only when **Enable Cron Job** is on.

- **Client Overdue Reminders** must be on. It gates both the reminder e-mail and the late fee.
- The job looks for unpaid invoices (not Draft, Paid, Cancelled or Non-Billable) that are exactly 1, 30, 60, 90, 120 and so on days past the due date. The list in the code runs every 30 days up to 740 days, with one irregular step (570, 590, 620).
- It matches the day exactly. If the scheduler is down on a reminder day, that reminder and its late fee are skipped and are not made up later.
- Each reminder day is handled once, however many times the job runs that day.
- If **Enable Late Fee** is on and the day is 30 or later, it adds a line named **Late Fee** worth **Late Fee %** of the balance still owed, then notifies staff.
- Fees compound. The balance used includes earlier fees, so day 60's fee is calculated on the total with day 30's fee in it.
- If the invoice has been paid in the meantime, or is no longer payable, no fee is added.
- The reminder e-mail goes to the client's primary contact. The **Internal Overdue Alerts** switch is stored but this job does not read it.

Settings: [Late fees](../reference/11-billing-contracts-and-payments.md#late-fees) and [Client Overdue Reminders](../reference/02-mail-and-notifications.md#client-overdue-reminders). Task pages: [Products, quotes and invoices](../15-products-quotes-invoices.md#follow-up-on-overdue-invoices) and [Payments](../17-payments-autopay-stripe.md#edit-or-delete-a-payment).

### What can go wrong

| Symptom | Cause |
|---|---|
| "Only an accepted quote can be invoiced" | The quote is Draft, Sent, Viewed or Declined, or already Invoiced |
| "This quote can no longer be changed" for a client | The quote expired, or was already answered |
| "Payments can not be added to an invoice with status ..." | The invoice is Draft, Paid, Cancelled or Non-Billable |
| "Payment can not be more than the balance" | The amount, compared in cents, is above what is still owed |
| "This invoice has payments recorded" on cancel or delete | Delete or reconcile the payments first |
| No reminders or late fees at all | **Enable Cron Job** or **Client Overdue Reminders** is off |

Payments made through paths other than the agent screens (AutoPay, webhook, portal) are not queued for accounting; see [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md).

Not verified live: e-mail delivery of quotes, invoices and reminders, and the accounting push, were read from code only.

## Related guides

- [Products, quotes and invoices](../15-products-quotes-invoices.md)
- [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md)
- [Recurring invoices and contracts](14-recurring-invoices-and-contracts.md)
- [AutoPay and Stripe](15-autopay-and-stripe.md)
- [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md)
- [Permissions: who can do what](02-permissions-who-can-do-what.md)
- [Billing settings reference](../reference/11-billing-contracts-and-payments.md)
