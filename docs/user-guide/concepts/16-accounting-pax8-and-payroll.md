# Accounting, Pax8 and payroll

## In one minute

Three money features sit beside invoicing. **Accounting sync** copies your finalized invoices, quotes and payments to QuickBooks Online or Xero so your books match. It only pushes from RivetMSP outward. **Pax8 sync** reads what you pay Pax8 for each client's subscriptions, shows your margin, and can optionally write those licences onto a client's recurring invoice. **Payroll** works out what you owe your own staff from their hours.

All three are for administrators and all three keep a record you can check. None of them calculates tax. Payroll is gross pay minus the fixed deductions you enter, nothing more. QuickBooks, Xero and Pax8 cannot be run here, so what is said about them comes from reading the code and is not verified against the live services.

## How it works

### Accounting sync

![Flow chart of accounting sync: the queue, the worker, the dependency and mapping steps, and the retry schedule up to the fifth failure](diagrams/d12-accounting-sync.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2, 3, 4 | includes/accounting_functions.php, function enqueueAccountingSync; hooks in agent/post/invoice.php, quote.php and payment.php |
| 5 | cron/cron.php, the Accounting Sync block (runs cron/accounting_sync.php when the module is on); cron/accounting_sync.php, query for 50 due pending jobs |
| 6, 7 | cron/accounting_sync.php, getAccessToken and the catch that logs "auth failed" |
| 8 | includes/accounting_functions.php, function accountingSyncProcessJob (mapping check) |
| 10 | includes/accounting_functions.php, accountingSyncProcessJob, case 'payment' (deferred until the invoice is mapped) |
| 9 | includes/accounting_functions.php, accountingMakeEnsureCustomer, accountingMakeEnsureItem |
| 11 | includes/accounting_functions.php, accountingRequestKey; includes/class_qbo_client.php and class_xero_client.php |
| 12 to 15 | includes/accounting_functions.php, constants ACCOUNTING_BACKOFFS and ACCOUNTING_MAX_ATTEMPTS and the catch block |

</details>

### The same flow as text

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

### Pax8

![Flow chart of the Pax8 job: the 24-hour throttle, the cost pull, and the optional billing back to a recurring invoice](diagrams/d12b-pax8-sync.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2, 3 | cron/cron.php, the Pax8 block; cron/pax8_sync.php (enabled check and the 24-hour return) |
| 4, 5 | includes/pax8_functions.php, functions pax8SyncCompanies, pax8SyncSubscriptionsForCompany, pax8SyncAll |
| 6 to 12 | includes/pax8_functions.php, functions pax8BillingSyncAll, pax8BillingSyncForClient, pax8ComputeSellPrice |

</details>

### The same flow as text

1. **Cron:** Scheduled job runs and reaches the Pax8 step → go to step 2.
2. **RivetMSP:** Is Pax8 enabled with credentials, and not synced in the last 24 hours? → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Nothing happens, including the billing step
4. **Pax8:** Pull every company; keep mappings already made (outside service) → go to step 5.
5. **RivetMSP:** For each mapped company replace its stored subscriptions and costs → go to step 6.
6. **RivetMSP:** Is Automated Billing on globally and for this client? → no: go to step 12; yes: go to step 7.
7. **RivetMSP:** Is the subscription Active and its product's billing rule enabled? → no: go to step 11; yes: go to step 8.
8. **RivetMSP:** Add or update a line on the client's Pax8 recurring invoice at a fixed price or cost plus markup → go to step 9.
9. **RivetMSP:** Cancelled subscriptions have their line archived, not deleted; total recalculated → go to step 10.
10. **RivetMSP:** The recurring invoice is made with Next Date set to the day it is created; set a future Next Date or it only raises a notice
11. **RivetMSP:** Subscription left unbilled and counted as skipped
12. **RivetMSP:** Costs are stored; no billing lines are written

### Payroll

![Flow chart of payroll: setup, period, hours, a draft run, recalculation and finalizing](diagrams/d13-payroll.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1 | admin/post/payroll_settings.php, payroll_employee.php; admin/includes/inc_all_admin.php (administrators only) |
| 2 | admin/post/payroll_periods.php, add_payroll_period |
| 3, 4, 5 | admin/post/payroll_period.php, save_payroll_hours and add_payroll_job_hours (locked check); includes/payroll_functions.php, function payrollUpsertHoursEntry |
| 6 | admin/post/payroll_period.php, run_payroll; includes/payroll_functions.php, function payrollCreateRun |
| 7, 8, 9 | includes/payroll_functions.php, functions payrollGetWeekBuckets, payrollComputeEmployeeLineItem, payrollComputeRunLineItems |
| 10, 11 | admin/post/payroll_run.php, edit_payroll_run_hours and recalculate_payroll_run |
| 12 | includes/payroll_functions.php, function payrollFinalizeRun; admin/post/payroll_run.php, finalize_payroll_run |

</details>

### The same flow as text

1. **You:** As an administrator: turn on Show Payroll, set overtime and workweek, enrol staff with a pay rate and deductions → go to step 2.
2. **You:** Create a pay period; one that overlaps another live period is refused → go to step 3.
3. **RivetMSP:** Is the period locked? (security check) → yes: go to step 4; no: go to step 5.
4. **RivetMSP:** Hours and job hours cannot be changed on a locked period
5. **You:** Enter hours per workweek for hourly staff, and any job hours with a rate → go to step 6.
6. **You:** Choose Run Payroll: one live draft run per period → go to step 7.
7. **RivetMSP:** Per employee: hours up to the threshold at the rate, extra hours with the multiplier, or a flat salary → go to step 8.
8. **RivetMSP:** Add job pay, subtract standing deductions; no tax is worked out → go to step 9.
9. **Database:** Save a snapshot of every line, plus run totals (stored data) → go to step 10.
10. **You:** Are the numbers right? → no: go to step 11; yes: go to step 12.
11. **You:** Correct hours on the run, then Recalculate (draft only) → go to step 7.
12. **RivetMSP:** Finalize: run and period are locked for good

## Details

### Accounting sync: what is pushed and when

| Local event | Queued job | Notes |
|---|---|---|
| Invoice marked Sent (Draft only), or e-mailed in any status | invoice | Every e-mailing queues it, including a re-send; a document already mapped is skipped as already synced |
| Quote marked Sent (Draft only), or e-mailed in any status | quote | Arrives as an estimate; same rule |
| Agent records a payment, a batch payment, or charges a saved card | payment | The invoice is pushed first |
| Administrator presses **Sync now**, **Re-sync all unmapped invoices** or **Retry** | invoice, quote or payment | Needs Auto-push on, or the queue refuses |

What is not pushed, from the code:

- **Payments made by AutoPay, by the Stripe webhook, or by a client in the portal or on the guest pay page** are not queued. Only the agent paths above call the queue. Queue those payments with **Sync now** on the Recent Payments list. The existing task page says AutoPay payments are queued; the code does not do that.
- An invoice is pushed once. Editing it later, cancelling it, adding a late fee line, editing or deleting a payment: none of these are sent. A document that is already mapped is skipped ("already synced").
- The pushed document carries lines only: quantity times price. Tax and an invoice-level discount are not sent, so the total in QuickBooks or Xero can differ from RivetMSP. The sync log adds a warning when the totals differ by more than one cent.
- If QuickBooks does not have custom transaction numbers enabled, it assigns its own number. The log says so.

Queue states: **pending** (waiting), **processing** (claimed by a worker), **delivered**, **failed**. The queue row is unique per item, so asking again resets the same job instead of creating a second one. Delivered and failed rows older than 30 days are removed.

### Accounting sync: when it fails

- Each run takes at most 50 due jobs, oldest first. The same worker runs in the main scheduled job when the Accounting module is on, and as a separate script (cron/accounting_sync_standalone.php, listed in the Cron Manager catalog; not verified that your install schedules it). A claim step stops two runs pushing the same job. The separate script and the main job take a Redis lock to avoid overlapping; without Redis that lock does nothing and only the claim step protects the queue. The overdue-reminder claim, AutoPay claim and Pax8 billing sync use database named locks and work without Redis.
- If the access token cannot be refreshed, the whole run stops, logs "Auth failed" and leaves the jobs pending.
- A job that errors is retried after 5 minutes, then 30 minutes, 2 hours and 6 hours. The fifth failed attempt marks it **failed** and writes an error to the application log. A payment whose invoice is not yet in the books counts as an attempt too and fails with "Dependency never became available" if it never resolves.
- A **failed** job stays failed until an administrator presses **Retry**, which sets it pending with zero attempts.
- The code never returns a job stuck in **processing** (for example after a crash mid-push) to pending. Retry is offered on failed rows, so a stuck row needs help from whoever runs the server. Reading from code only.
- Duplicate protection: every create carries a request key built from the connection, the type and the local id, and clients and items are looked up by name and e-mail before they are created. Switching to a different QuickBooks company or Xero organisation clears the saved id mappings, so ids from the old company are never reused.
- Pushing is one-way. Optional **Import** buttons on the Sync Status tab bring QuickBooks invoices, estimates and payments in once, by hand. Xero has no import.

Settings: [Accounting (QuickBooks Online and Xero)](../reference/11-billing-contracts-and-payments.md#accounting-quickbooks-online-and-xero), [Auto-push and Sync enabled](../reference/11-billing-contracts-and-payments.md#auto-push-and-sync-enabled). Task page: [Accounting and Pax8 sync](../20-accounting-pax8-sync.md). Only administrators can open the accounting settings.

### Pax8

- **Pull.** The job runs at most once per 24 hours (it records when it last succeeded). It lists every Pax8 company and keeps any mapping you have already made. Subscriptions and costs are stored only for companies mapped to a client, and each company's stored subscriptions are replaced at each sync, so a cancelled subscription disappears.
- **Failure.** An error is written to the application log. The last-synced time is only updated on success, so the next scheduled job tries again. If another job holds the billing lock for 30 seconds, that company's refresh is skipped and the old rows stay.
- **Margin view.** The Reconciliation tab compares each mapped client's Active subscription cost with the total of that client's non-archived recurring invoices. It is a client-level comparison, not per product.
- **Billing back (optional).** Two switches must both be on: **Automated Billing** globally and the switch on the client's mapping. Then, per Active subscription whose product has an enabled billing rule, the job adds or updates a line on a dedicated recurring invoice for that client at a fixed price per seat, or the Pax8 cost plus a markup percent. A subscription with no enabled rule is never billed and is counted as skipped. A subscription no longer Active has its line archived, not deleted. The recurring invoice total is recalculated. The job creates the monthly recurring invoice "Pax8 M365 Licensing (auto-managed)" with **Next Date** set to the day it is created. The normal recurring-invoice job runs earlier in the same pass and a past date never fires, so if it is created inside the scheduled job, set a future Next Date yourself or it only raises a "next run date is in the past" notice. It bills on the day only if **Sync Billing Now** created it earlier that day.
- The billing step runs in the same file after the cost pull, so the 24-hour throttle covers both. The two steps have separate error handling: if the cost pull fails, the last-synced time is not updated and the billing step still runs from the old stored subscriptions on every main-job pass (about every 5 minutes) until a pull succeeds. The **Sync Now** and **Sync Billing Now** buttons run them on demand.
- Pax8 is read-only from RivetMSP's side: it never changes anything at Pax8. The code comments call the cost part "pull-only"; the billing part writes to your own recurring invoices.

Settings: [Pax8](../reference/11-billing-contracts-and-payments.md#pax8), [Pax8 automated billing](../reference/11-billing-contracts-and-payments.md#pax8-automated-billing).

### Payroll: from hours to a finalized run

**What it is.** A calculator and permanent record of gross pay for your own staff. It does not work out or withhold any tax. Net pay is gross pay minus the standing deductions you typed in.

**Who.** Administrators only; no permission level can be granted. The Payroll group needs **Show Payroll** on. See [Show Payroll](../reference/01-general-and-appearance.md#show-payroll).

Steps and what each one does:

1. **Settings.** Overtime threshold (hours per workweek, default 40), overtime multiplier (default 1.5), default pay frequency and **Workweek**. A zero or negative threshold or multiplier is replaced by the default. [Payroll settings](../reference/11-billing-contracts-and-payments.md#payroll-settings).
2. **Employees.** Active technicians with an unarchived pay rate, hourly or salary. Standing deductions are fixed amounts per category.
3. **Pay period.** A start and end date. A period that overlaps another live period is refused, so two periods never read the same hours.
4. **Hours.** For hourly staff you type hours and minutes per workweek. They are stored by employee and the week's start date. Salaried staff need no hours. Job hours are entered per period against a ticket with their own rate.
5. **Run Payroll.** Creates one draft run for the period. A second click or a second person gets the existing run.
6. **Calculation, per employee.** Hourly: hours up to the threshold in each workweek are regular pay. Hours above it are paid at rate times the multiplier. Hours are never averaged across weeks. Salary: the flat amount for the period, with no proration for a partial period. Then job pay (hours times the job's own rate) is added, even for salaried staff. Then deductions are subtracted to give net pay.
7. **Snapshot.** Each line stores a snapshot of the rate, pay type, threshold, multiplier and name when it is computed. A finalized run never changes. A draft run is recomputed from the current rates, settings, names and deductions each time you press Recalculate, so a rate change made before Recalculate does alter a draft run.
8. **Recalculate.** On a draft run only. After you correct hours on the run you press Recalculate, which deletes and rebuilds every line.
9. **Finalize.** Changes the run to finalized and locks its period. After that, hours cannot be edited, the run cannot be recalculated and hours and job hours on the period are refused.

**The workweek setting.** It decides how a period is cut into weeks for overtime.

| Setting | Behaviour |
|---|---|
| Restart at every pay period start (the default, "legacy") | Weeks are 7-day blocks counted from the period's first day. The last block can be shorter. Every block gets its own full overtime threshold, so a 50-hour week that crosses a period boundary can show little or no overtime |
| A fixed day (Sunday to Saturday) | Weeks are real calendar weeks. A week belongs to the one period that contains its start day, so periods never double count or skip a week, and overtime is judged on the whole week |

Hours entries are saved against the week's start date. If you change the Workweek setting after entering hours, the week start dates change, and hours saved under the old dates are no longer read by the new calculation. This follows from how the entries are keyed; it was not tried live. Choose the setting before you enter hours for a period.

**Duplicates.** If two runs or periods for the same dates exist, an administrator can archive the duplicate (never delete) with a reason of at least 5 characters, written to the log and the audit chain. Archiving a finalized run, or a period holding one, also asks for the administrator's own password and is refused if it would hide the only finalized record.

**Undo.** A draft run can be recalculated as often as needed. A finalized run cannot be undone from the screens.

### What can go wrong

| Symptom | Cause |
|---|---|
| Payment never reached QuickBooks or Xero | It was made by AutoPay, the webhook or the portal and was never queued; or the job failed after five tries |
| Accounting total differs from RivetMSP | Tax and discount are not pushed |
| Accounting job stays failed | Press **Retry** after fixing the cause (token, mapping, no income account) |
| Pax8 licences not on the invoice | Automated Billing off globally or for the client, no enabled rule for the product, or the 24-hour throttle |
| "This pay period is locked" | Its run was finalized |
| Overtime looks wrong | The workweek setting; see the table |
| Employee missing from a run | No unarchived pay rate, or the user is archived or not a technician |

Not verified live: QuickBooks, Xero and Pax8 calls and the OAuth connect flows. Payroll calculations were read from code and are not checked against a payroll service.

## Related guides

- [Accounting and Pax8 sync](../20-accounting-pax8-sync.md)
- [Payroll](../19-payroll.md)
- [Quote, invoice and payment flow](13-quote-invoice-payment-flow.md)
- [Recurring invoices and contracts](14-recurring-invoices-and-contracts.md)
- [AutoPay and Stripe](15-autopay-and-stripe.md)
- [Billing settings reference](../reference/11-billing-contracts-and-payments.md)
