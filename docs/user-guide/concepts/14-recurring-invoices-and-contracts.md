# Recurring invoices and contracts

## In one minute

A recurring invoice is a saved set of invoice lines that RivetMSP turns into a real invoice every month or every year, on a date you choose. A contract is a record of what you agreed to provide: its dates, response times and included hours. The two are separate. They meet in two places: a recurring invoice can be linked to a contract, and when that contract ends the linked recurring invoices are paused so you stop billing for a service that has finished.

Everything here runs from the scheduled job. If it is not running, no invoice is made. The job looks for recurring invoices whose next date is today, so a date left in the past never fires.

## How it works

![Flow chart: the scheduled job creates an invoice on the next date and moves the date on; separately, ending a contract pauses its recurring invoices](diagrams/d10-recurring-invoices-contracts.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | cron/cron.php, the check on the Enable Cron Job setting near the top |
| 2, 3 | cron/cron.php, query on recurring_invoice_next_date = CURDATE() and recurring_invoice_status = 1; the block that flags next dates in the past |
| 4, 5 | cron/cron.php, recurring invoices loop (atomic invoice number, invoice insert with status Sent, copy of recurring_invoice_items) |
| 6 | cron/cron.php, UPDATE of recurring_invoice_last_sent and recurring_invoice_next_date |
| 7, 8, 9 | cron/cron.php, the config_recurring_auto_send_invoice and recurring_invoice_email_notify test, addToMailQueue |
| 10 to 13 | agent/post/contract.php, handlers edit_contract, delete_contract and function pauseRecurringInvoicesForContract |

</details>

### The same flow as text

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

## Details

### What the scheduled job does on the next date

1. It selects recurring invoices that are Active (status 1) with **Next Date** equal to today. Only Inactive ones are skipped. The job does not check the archived flag, so an archived row that is still Active would fire. Set a recurring invoice Inactive to stop it.
2. It takes the next invoice number and creates an invoice dated today. The status is **Sent** straight away, not Draft. The due date is today plus the client's net terms. The lines and the saved total are copied. The invoice remembers which recurring invoice made it.
3. It writes the history line "Invoice Generated from Recurring!" and posts a **Recurring Sent** notification.
4. It sets **Last Sent** to today and **Next Date** to today plus one month or one year. The only frequencies are month and year. The new date is counted from the day the job ran, not from the old next date, so a late run moves every later date later.
5. If **Recurring Invoice Emails** is on and the recurring invoice's **Email Notify** is on, it queues an e-mail with the invoice link to the primary contact, and the same e-mail to the client's other billing contacts. The invoice already exists whether or not the e-mail succeeds. If queuing fails, the history says "Cron Failed to send Invoice!" and staff get a notice.
6. For every Active recurring invoice whose next date is already in the past, it raises a notice, every run.

The invoice total is the one stored on the recurring invoice (the line handlers keep it up to date). **Force Send** is not the same as the job. It creates an invoice now, even if the recurring invoice is Inactive. It recalculates each line's tax and the total from the current tax rates and rewrites the stored line totals. It moves **Last Sent** and **Next Date** as the job does. If **Recurring Invoice Emails** is on, it mails the primary contact only. It ignores **Email Notify**, sends no copies to other billing contacts and raises no **Recurring Sent** notice. The history line is "Force Emailed Invoice!".

AutoPay does not happen here. It is tried later, on the invoice's due date. With net terms of 0 the due date is today and the same job run reaches it. With 30-day terms it happens 30 days later. See [AutoPay and Stripe](15-autopay-and-stripe.md).

### Contracts and billing

- A contract has a status set by hand: Active, Pending, Expired or Cancelled. Nothing changes it when a date passes.
- Setting a contract to **Expired** or **Cancelled** (from any other status), or deleting it, sets every Active recurring invoice linked to it to Inactive and writes a history row saying why. Deleting archives the contract.
- Nothing is paused when a renewal date passes while the status is still Active.
- To restart, set the recurring invoice Active again and give it a future Next Date.
- Contract SLA times feed tickets: when an agent creates a ticket with a contract chosen, its response and resolution due times are set from the contract hours: low and medium use their own times, any other priority uses the high-priority times. Tickets that are recurring, e-mailed or created in the portal get no due times from a contract. Included support hours are used by the allowance report.

### Who may do what

| Action | Permission |
|---|---|
| Add a contract, upload or delete a contract document | **Support** at Modify |
| Edit a contract (including its status) | **Sales** at Modify |
| Delete a contract | **Sales** at Full |
| Create, edit or force-send a recurring invoice, set or remove AutoPay, change Email Notify | **Sales** at Modify |
| Delete a recurring invoice | **Sales** at Full. Invoices it already made are kept |

The code comments say a contract status change can pause billing, which is why editing needs Sales, not Support.

### Settings that change it

- **Enable Cron Job**: without it nothing is created. [Reference](../reference/02-mail-and-notifications.md#enable-cron-job).
- **Recurring Invoice Emails** and the per-invoice **Email Notify**: both must be on to send. [Notifications settings](../reference/02-mail-and-notifications.md).
- Recurring invoice prefix and next number, under invoice settings: [Billing settings reference](../reference/11-billing-contracts-and-payments.md).
- Pax8 automated billing creates and writes its own recurring invoice for a client ("Pax8 M365 Licensing (auto-managed)", monthly) and can add and archive lines on it. Its Next Date starts as the day it is created, so check it. See [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md).

Task page: [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

### What can go wrong

| Symptom | Cause |
|---|---|
| No invoice appeared | Cron is off or late, the recurring invoice is Inactive, or Next Date is not today (a past date never fires) |
| Invoice made but client got no e-mail | One of the two e-mail switches is off, or the primary contact has no address |
| Billing stopped by itself | A linked contract was set Expired or Cancelled, or deleted |
| Next date drifted | The job ran late; the next date is counted from the run day |

Not verified live: scheduled runs and e-mail were read from code only.

## Related guides

- [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md)
- [Quote, invoice and payment flow](13-quote-invoice-payment-flow.md)
- [AutoPay and Stripe](15-autopay-and-stripe.md)
- [Accounting, Pax8 and payroll](16-accounting-pax8-and-payroll.md)
- [Permissions: who can do what](02-permissions-who-can-do-what.md)
