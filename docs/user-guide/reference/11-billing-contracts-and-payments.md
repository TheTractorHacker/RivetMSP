# Billing, quotes, contracts, payments, payroll and accounting: settings reference

This chapter lists every setting behind RivetMSP's money features: invoice and quote numbering, taxes, payment methods and Stripe, contract templates, payroll, the QuickBooks/Xero connection and Pax8. Billing, accounting, contracts and payroll exist only in **RivetMSP**, not in RivetIT. The how-to pages are [Products, quotes and invoices](../15-products-quotes-invoices.md), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md), [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md), [Expenses, revenues and accounts](../18-expenses-revenues-accounts.md), [Payroll](../19-payroll.md) and [Accounting and Pax8 sync](../20-accounting-pax8-sync.md); this chapter does not repeat them.

**How to read this chapter.** Each page of settings has a table with one row per setting: what it does, its default and when to change it. Settings that touch money, numbering, outside services or stored secrets also have a short **detailed block** below the table (what it affects, default, an example, what goes wrong if set badly). Rows link to their block. The demo company behind the screenshots has no taxes, payment providers, contract templates or accounting connection, so some pictures show empty lists. Stripe, QuickBooks Online, Xero and Pax8 cannot be reached from the demo: those settings are described from the product's code and marked **not verified live**. Any keys shown are examples, never real ones.

**Who can open these pages.** Every page here is in the Administration area and needs an administrator role. Invoice, quote, tax, payment, contract-template and accounting pages appear only when **Show Invoicing / Accounting** is on (Administration → Settings → General → Modules). Payroll pages need **Show Payroll** in the same place.

**Secrets.** Stripe keys, the accounting client secret and the Pax8 client secret are stored encrypted, and are never shown again after saving: leave the box blank to keep the stored value. If `config.php` has no settings encryption key, every Administration page shows a red "Settings encryption key missing" banner, stored secrets are not encrypted and new ones cannot be saved. Fix the key before entering any secret.

---

## Invoices

**Where:** Administration → Settings → Workflows → **Invoices**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting (Modules).

![The Invoice Settings page with the invoice, late fee and recurring invoice sections](../images/reference/billing/01-invoice-settings.png)

*Figure 1: Administration → Settings → Invoices. Demo values: late fees are on at 1.5 percent.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Invoice Prefix** <!--f:settings_invoice.php#config_invoice_prefix--> | `INV-` (set at install) | Text printed before every invoice number, for example `INV-1042`. Required. Copied onto each invoice when it is created, so changing it does not rename old invoices. |
| **Next Number** (invoice) <!--f:settings_invoice.php#config_invoice_next_number--> | `1` at install | The number the next new invoice gets; it goes up by one each time. Use it to start at a round number or to continue from your old system. [Details](#invoice-and-quote-numbering) |
| **Invoice Footer** <!--f:settings_invoice.php#config_invoice_footer--> | empty | Free text under every invoice on screen, in the PDF and on the client's invoice page. Put payment instructions and your late-fee policy here. |
| **Show Tax ID** <!--f:settings_invoice.php#config_invoice_show_tax_id--> | Off | Prints your company Tax ID (from Company details) on invoices. Nothing is printed if the Tax ID is empty. |
| **Enable Late Fee** <!--f:settings_invoice.php#config_invoice_late_fee_enable--> | Off | Lets the nightly job add a late-fee line to overdue invoices. [Details](#late-fees) |
| **Late Fee %** <!--f:settings_invoice.php#config_invoice_late_fee_percent--> | `0.00` | Percent of the unpaid balance added each time a late fee is applied. 0 to 100, two decimals. [Details](#late-fees) |
| **Email address to notify when invoices are paid online** <!--f:settings_invoice.php#config_invoice_paid_notification_email--> | empty | Gets a copy of the receipt when a client pays online. Leave blank for none. Use a shared mailbox. An address that is not valid is silently saved as blank. |
| **Recurring Prefix** <!--f:settings_invoice.php#config_recurring_invoice_prefix--> | `REC-` | Text before the number of each recurring invoice (the schedule, not the invoices it creates). Required. |
| **Next Number** (recurring) <!--f:settings_invoice.php#config_recurring_invoice_next_number--> | `1` | Number given to the next new recurring invoice. [Details](#invoice-and-quote-numbering) |

#### Invoice and quote numbering
- **What it affects:** the numbers of new invoices (Invoice Next Number), recurring invoices (Recurring Next Number) and quotes (Quote Next Number, see Quotes). Each has its own counter and its own prefix. An invoice made from a quote or from a recurring invoice takes the next **invoice** number.
- **Default:** prefixes `INV-`, `REC-`, `QUO-` and every counter at 1, set when the app was installed.
- **Example:** you move from another billing tool whose last invoice was 4871. Set Invoice Next Number to `4872`; the next invoice is `INV-4872`.
- **If set badly:** the counter only ever moves forward on its own. Setting it lower than numbers already used makes new invoices repeat old numbers. The app does not check this (not verified whether the database rejects duplicates), and your bookkeeper and client portal will show two invoices with one number.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

#### Late fees
- **What it affects:** how much your clients owe. The fee is added to the invoice total as a line named "Late Fee", so it also flows into payments, reports and the accounting sync.
- **Default:** off, 0.00 percent. The Late Fee % box is saved even while the switch is off, but nothing happens until the switch is on.
- **How it runs (from `cron/cron.php`):** the late fee is applied by the nightly scheduled job, inside the overdue-invoice reminder step. So it also needs **Send invoice reminders** on under Administration → Settings → Access & communication → Notifications, and the scheduled-jobs worker running. Invoices that are Draft, Paid, Cancelled or Non-Billable are skipped. The job checks 30, 60, 90 days and so on after the due date (the 1-day check sends a reminder only). At each check the fee is that percent of the **current unpaid balance**, and the balance already includes earlier late fees, so fees compound.
- **Example:** an invoice of 1,000.00 is unpaid 30 days after its due date with Late Fee % at 1.5: a 15.00 line is added (balance 1,015.00). At day 60 the fee is 15.23.
- **If set badly:** a high percent compounds every 30 days; many jurisdictions cap late charges. Turning it on does not back-date fees, but the next nightly run will charge every invoice that hits a 30-day mark that night. Mention the policy in the Invoice Footer so clients are not surprised. Clients cannot be exempted individually (not found in the code).
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md) (overdue invoices), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

---

## Quotes

**Where:** Administration → Settings → Workflows → **Quotes**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting.

![The Quote Settings page](../images/reference/billing/02-quote-settings.png)

*Figure 2: Administration → Settings → Quotes.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Quote Prefix** <!--f:settings_quote.php#config_quote_prefix--> | `QUO-` | Text before every quote number. Required. |
| **Next Number** <!--f:settings_quote.php#config_quote_next_number--> | `1` at install | Number given to the next new quote. Same warning as invoices: never set it below a number already used. [Details](#invoice-and-quote-numbering) |
| **Quote Footer** <!--f:settings_quote.php#config_quote_footer--> | empty | Free text under every quote: validity period, acceptance terms. |
| **Email address to notify when quotes are accepted/declined** <!--f:settings_quote.php#config_quote_notification_email--> | empty | Gets a mail when a client accepts or declines a quote online. Blank means no mail. An address that is not valid is saved as blank. |

---

## Taxes

**Where:** Administration → **Billing** → **Taxes** (left menu). **Permission:** administrator. **Turn on:** Show Invoicing / Accounting.

![The New Tax pop-up with Name and Percent](../images/reference/billing/03-tax-new.png)

*Figure 3: the New Tax pop-up. The edit pop-up has the same two boxes.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Tax name** / **Name** <!--f:modals/tax/tax_add.php#name--> <!--f:modals/tax/tax_edit.php#name--> | empty | Label shown in the tax drop-down on quote, invoice and recurring-invoice lines, for example "Sales tax". |
| **Percent** <!--f:modals/tax/tax_add.php#percent--> <!--f:modals/tax/tax_edit.php#percent--> | empty | Rate applied to a line's subtotal. [Details](#tax-rates) |

#### Tax rates
- **What it affects:** the tax amount on each line you tag with this tax. The tax is not applied to a line unless you choose it on that line.
- **Default:** none; the tax list starts empty.
- **Example:** a tax "State sales tax" at `6.25` on a line of 200.00 adds 12.50.
- **If set badly:** the percent is read as a plain number, so `0.0625` means six hundredths of a percent, not 6.25. Lines already on an invoice keep the tax amount worked out when the line was saved, so changing the percent later does not fix old invoices: edit the lines. **Archive** (menu on each row) hides a tax from new lines; there is also a permanent **Delete**.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md).

---

## Payment Methods

**Where:** Administration → **Billing** → **Payment Methods**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting.

![The Add Payment Method pop-up](../images/reference/billing/04-payment-method-new.png)

*Figure 4: the Add Payment Method pop-up (the edit pop-up is the same).*

These are the labels you pick when you record a payment by hand (Cash, Cheque, Bank transfer). They are separate from the online payment provider below.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Payment method name** / **Name** <!--f:modals/payment_method/payment_method_add.php#name--> <!--f:modals/payment_method/payment_method_edit.php#name--> | empty | The name in the Payment Method drop-down on **Add Payment**. Required. Renaming it renames it on the list only; old payments keep the name they were saved with (not verified). |
| **Enter a description...** <!--f:modals/payment_method/payment_method_add.php#description--> <!--f:modals/payment_method/payment_method_edit.php#description--> | empty | Optional note for your team, shown on the list. |

---

## Payment Providers (Stripe)

**Where:** Administration → **Billing** → **Payment Providers**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting. **Not verified live:** Stripe cannot be reached from the demo.

![The Add Payment Provider pop-up, Details tab](../images/reference/billing/05-provider-details.png)

*Figure 5: Add Payment Provider, **Details** tab.*

![The Add Payment Provider pop-up, Expense tab](../images/reference/billing/06-provider-expense.png)

*Figure 6: the **Expense** tab, where the processor's fee is booked as an expense.*

Only Stripe is offered, and only one provider of each name can be added ("already exists" otherwise). Before adding it, create an account called Stripe (Expenses, revenues and accounts) and a company-level vendor called Stripe; the pop-up pre-selects them when they exist, as well as an expense category named "Processing Fee".

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Provider** <!--f:modals/payment_provider/payment_provider_add.php#provider--> | Stripe | The payment gateway. Stripe is the only choice. |
| **Publishable key** <!--f:modals/payment_provider/payment_provider_add.php#public_key--> <!--f:modals/payment_provider/payment_provider_edit.php#public_key--> | empty | The `pk_...` key from the Stripe dashboard, used by the card form in the browser. Not secret. |
| **Secret key** <!--f:modals/payment_provider/payment_provider_add.php#private_key--> <!--f:modals/payment_provider/payment_provider_edit.php#private_key--> | empty | The `sk_...` key the server uses to charge cards. Stored encrypted. On edit, blank keeps the stored key. [Details](#stripe-keys-and-webhook) |
| **Webhook signing secret** <!--f:modals/payment_provider/payment_provider_edit.php#webhook_secret--> | empty | The `whsec_...` value from Stripe's webhook page. Edit pop-up only. [Details](#stripe-keys-and-webhook) |
| **Income / Expense Account** <!--f:modals/payment_provider/payment_provider_add.php#account--> <!--f:modals/payment_provider/payment_provider_edit.php#account--> | account named "Stripe" if present | The account that receives online payments and pays the fee expense. Required. An account chosen here cannot be archived: the Archive entry in its row menu on the Accounts page is hidden while any payment provider points at it (it was checked against a removed Stripe setting before the UI audit branch's database step, which raised a warning on every zero-balance account). |
| **Threshold** <!--f:modals/payment_provider/payment_provider_add.php#threshold--> <!--f:modals/payment_provider/payment_provider_edit.php#threshold--> | empty (0 = no limit) | Largest invoice amount for which the **Pay** button is offered. Above it, the client does not see card payment. [Details](#threshold) |
| **Enable Expense** <!--f:modals/payment_provider/payment_provider_add.php#enable_expense--> | On | Shown on the Add pop-up only. The save step does not read this switch; whether fees are booked is decided by the vendor box below. |
| **Payment Provider Vendor** <!--f:modals/payment_provider/payment_provider_add.php#expense_vendor--> <!--f:modals/payment_provider/payment_provider_edit.php#expense_vendor--> | Vendor named "Stripe" if present | Vendor the fee expense is booked against. "Expense Disabled" (0) turns fee booking off. Only company-level vendors are listed on Add. |
| **Expense Category** <!--f:modals/payment_provider/payment_provider_add.php#expense_category--> <!--f:modals/payment_provider/payment_provider_edit.php#expense_category--> | Category "Processing Fee" if present | Category of the fee expense. A **+** button creates one. |
| **Percentage Fee to expense** <!--f:modals/payment_provider/payment_provider_add.php#percentage_fee--> <!--f:modals/payment_provider/payment_provider_edit.php#percentage_fee--> | empty (0) | Stripe's percent fee, typed as a percent (`2.9`). [Details](#processing-fee-expense) |
| **Flat Fee to expense** <!--f:modals/payment_provider/payment_provider_add.php#flat_fee--> <!--f:modals/payment_provider/payment_provider_edit.php#flat_fee--> | empty (0) | Fixed fee per payment in your currency (`0.30`). [Details](#processing-fee-expense) |

#### Stripe keys and webhook
- **What it affects:** every online card payment, AutoPay charge and saved card. Anyone holding the secret key can charge and refund on your Stripe account.
- **Default:** nothing is set. The Add pop-up checks nothing: it will save blank keys. On Add the secret key box is plain text, on Edit it is a password box.
- **How to set it:** paste the keys from Stripe → Developers → API keys. On the Edit pop-up copy the shown **Webhook URL** (`https://<your-address>/guest/payment_webhook.php`) into Stripe → Developers → Webhooks, listen for `payment_intent.succeeded`, then paste Stripe's signing secret into **Webhook signing secret**.
- **Example (not real keys):** publishable `pk_test_EXAMPLE`, secret `sk_test_EXAMPLE`, webhook `whsec_EXAMPLE`. Use Stripe test keys first.
- **If set badly:** a wrong secret key makes every payment attempt fail at the checkout. A missing or wrong webhook secret makes the webhook answer "Signature verification failed", so a client who pays but closes the browser before the redirect may leave the invoice unpaid in RivetMSP although Stripe took the money. The webhook records each payment once even if the redirect and the webhook both arrive. If the settings encryption key is missing the secret cannot be saved at all.
- **See also:** [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md).

#### Threshold
- **What it affects:** whether the card payment option appears on the invoice page and in the client portal.
- **Default:** 0 or blank means no limit.
- **Example:** `1000.00` hides the Pay button on a 4,500.00 invoice (a client must use bank transfer) but shows it on a 900.00 one.
- **If set badly:** a threshold below your typical invoice quietly removes online payment from most invoices, and clients see no Pay button.

#### Processing fee expense
- **What it affects:** your expenses ledger. After each online payment RivetMSP books one expense of `payment x percent + flat fee`, rounded to cents, against the chosen vendor, category and account.
- **Default:** none. Nothing is booked unless both a vendor and a category are set.
- **Example:** percent `2.9` and flat `0.30` on a 500.00 payment books 14.80 (14.50 + 0.30).
- **If set badly:** the percent box divides by 100 on save, so type `2.9`, not `0.029`. Fees are an estimate from your numbers, not read from Stripe, so reconcile with your Stripe payout reports. Fee expenses are booked on the online payment pages and the webhook; they are not created for payments you record by hand.
- **See also:** [Expenses, revenues and accounts](../18-expenses-revenues-accounts.md).

#### Deleting a provider and AutoPay
- **What it affects:** the row menu has **Delete Provider and** related recurring payments, saved cards and client-provider links. Deleting removes every client's saved card and AutoPay setup for that provider.
- **Default:** not applicable.
- **If set badly:** AutoPay stops for every client and clients must re-enter cards; invoices set to AutoPay fall back to manual payment. There is no undo.
- **See also:** [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md).

### Saved Payment Methods

**Where:** Administration → Billing → Payment Providers, then the saved-cards counter on a provider row (page title "Saved Payment Methods"). **Permission:** administrator.

![The Saved Payment Methods page, empty in the demo](../images/reference/billing/20-saved-payment-methods.png)

*Figure 7: Saved Payment Methods. It lists the cards clients saved for AutoPay.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search Saved Payment Methods** <!--f:saved_payment_method.php#q--> | empty | Filters the list by client or provider. Cards are saved by clients, not here; each row has a delete button. |

---

## Contract Templates

**Where:** Administration → **Templates** → **Contract templates**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting.

![The Contract Templates list with its New Template button](../images/billing/35-contract-templates.png)

*Figure 8: Contract Templates (from the main guide). The demo holds three: Break/Fix, Fully Managed and Partially Managed.*

The list shows, per template: name (click it to open Edit) with its description underneath, **Type**, **Update Frequency**, **SLA response, minutes (L/M/H)**, **SLA resolution, minutes (L/M/H)**, **Hourly Rate**, **After Hours Rate**, **Support Hours**, **Net Terms**, **Created**, **Updated** and a row menu with Edit, Apply to Clients and Delete. The two SLA columns print the low, medium and high values as `8 / 4 / 1`; a priority left blank prints as nothing (`/ /` for a template with no SLA). Type and the two SLA columns stay on one line each. The rate columns read the template's Standard Hourly Rate and After Hours Hourly Rate. Before the UI audit branch's database step the SLA and rate columns read the wrong column names and always showed blank (and logged PHP warnings); the list now shows the stored values.

**Unit mismatch:** the two column headings say "minutes", but the New and Edit pop-up labels the boxes "(hrs)" and the ticket screen turns the stored number into a due time in hours (`+N hours`). Treat the numbers as hours, as the pop-up and the ticket code do; the heading is wrong. Not verified beyond the code: no live ticket was created for this check.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search templates** <!--f:contract_template.php#q--> | empty | Filters the list by template name or type. |

### New and Edit Template pop-up

![New Contract Template, General Info tab](../images/reference/billing/08-template-general.png)

*Figure 9: General Info tab. The pop-up also has SLA, Rates and Support and Details tabs.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Contract Template Name** <!--f:modals/contract_template/contract_template_add.php#name--> <!--f:modals/contract_template/contract_template_edit.php#name--> | empty | Name shown on the list and copied as the contract's name. Required. |
| **Contract Template Description** <!--f:modals/contract_template/contract_template_add.php#description--> <!--f:modals/contract_template/contract_template_edit.php#description--> | empty | One-line summary for your team. Marked required on screen. |
| **Contract Type** <!--f:modals/contract_template/contract_template_add.php#type--> <!--f:modals/contract_template/contract_template_edit.php#type--> | none (required) | One of Fully Managed, Partially Managed or Break/Fix. Before the UI audit branch's database step the option was spelled "Partialy Managed"; **Administration → Updates → Update Database** renames stored templates to the new spelling. |
| **Renewal Frequency** <!--f:modals/contract_template/contract_template_add.php#renewal_frequency--> <!--f:modals/contract_template/contract_template_edit.php#renewal_frequency--> | none | Manual, Annually, 2 Year, 3 Year, 5 Year or 7 Year. Copied to the contract; shown as "Update Frequency" in the list. |
| **Low Priority Response (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_low_response_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_low_response_time--> | blank (0) | Hours to first response for low-priority tickets. Whole hours. [Details](#contract-sla-hours) |
| **Low Priority Resolution (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_low_resolution_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_low_resolution_time--> | blank (0) | Hours to resolve low-priority tickets. [Details](#contract-sla-hours) |
| **Medium Priority Response (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_medium_response_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_medium_response_time--> | blank (0) | Hours to first response, medium priority. |
| **Medium Priority Resolution (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_medium_resolution_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_medium_resolution_time--> | blank (0) | Hours to resolve, medium priority. |
| **High Priority Response (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_high_response_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_high_response_time--> | blank (0) | Hours to first response, high priority. |
| **High Priority Resolution (hrs)** <!--f:modals/contract_template/contract_template_add.php#sla_high_resolution_time--> <!--f:modals/contract_template/contract_template_edit.php#sla_high_resolution_time--> | blank (0) | Hours to resolve, high priority. |
| **Standard Hourly Rate** <!--f:modals/contract_template/contract_template_add.php#rate_standard--> <!--f:modals/contract_template/contract_template_edit.php#rate_standard--> | blank (none) | Your hourly rate under this agreement. Blank saves "no rate", not 0. |
| **After Hours Hourly Rate** <!--f:modals/contract_template/contract_template_add.php#rate_after_hours--> <!--f:modals/contract_template/contract_template_edit.php#rate_after_hours--> | blank (none) | Rate for work outside support hours. Blank saves "no rate". |
| **Support Hours** <!--f:modals/contract_template/contract_template_add.php#support_hours--> <!--f:modals/contract_template/contract_template_edit.php#support_hours--> | empty | Free text, for example "Mon-Fri 9am-5pm". Informational only. |
| **Net Terms** <!--f:modals/contract_template/contract_template_add.php#net_terms--> <!--f:modals/contract_template/contract_template_edit.php#net_terms--> | empty | Free text payment terms, for example "Net 30". Text, not a number: it does not set invoice due dates (the default due-date days are under Settings → Defaults). |
| **Enter Contract Details** <!--f:modals/contract_template/contract_template_add.php#details--> <!--f:modals/contract_template/contract_template_edit.php#details--> | empty | The agreement text: scope, exclusions, terms. Copied to each contract. |

![New Contract Template, SLA tab](../images/reference/billing/09-template-sla.png)

*Figure 10: SLA tab. Six boxes labelled "(hrs)"; the list headings call the same numbers minutes (see the note under Figure 8).*

![New Contract Template, Rates and Support tab](../images/reference/billing/10-template-rates.png)

*Figure 11: Rates & Support tab.*

#### Contract SLA hours
- **What it affects:** the response and resolution targets copied onto each contract made from the template, which the ticket screens can compare against.
- **Default:** a blank box is saved as `0`, meaning "no target". On a new ticket linked to a contract, a value of 0 sets no due time; a value above 0 sets the due time that many hours ahead (`agent/post/ticket.php`).
- **Example:** High response `1`, High resolution `4`, Medium `12` / `24`, Low `24` / `48` (the grey examples on screen).
- **If set badly:** a template is a **copy source**. Editing a template later does not change contracts already made from it; fix those one by one.
- **See also:** [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

### Apply to Clients pop-up

Open it from the row menu → **Apply to Clients**. See [Figure: apply pop-up](../images/billing/36-contract-template-apply.png) in the contracts guide.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Contract Status** <!--f:modals/contract_template/contract_template_apply.php#contract_status--> | Active | Status of the new contracts: Active or Pending. Use Pending when the client has not signed yet. |
| **Start Date** <!--f:modals/contract_template/contract_template_apply.php#contract_start_date--> | empty | Start date for every new contract. Blank leaves it empty. |
| **Select All Clients** and the client tick boxes <!--f:modals/contract_template/contract_template_apply.php#client_ids[]--> | none ticked | Clients that each get a new contract. [Details](#applying-a-template) |

#### Applying a template
- **What it affects:** creates one new contract per ticked client, copying type, renewal, rates, net terms, support hours, details and SLA hours.
- **Default:** nothing ticked ("No clients selected" is shown and nothing happens).
- **Example:** tick 12 clients, status Active, start 1 Jan: 12 contracts appear.
- **If set badly:** the code does not check for an existing contract, so applying twice gives a client two contracts, and "Select All" ticks every client. Rates and terms land on live contracts at once when status is Active.
- **See also:** [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

---

## Payroll settings

**Where:** Administration → Settings → Workflows → **Payroll** (also **Payroll** → **Settings** in the left menu). **Permission:** administrator. **Turn on:** Show Payroll (Modules).

![The Payroll Settings page](../images/reference/billing/12-payroll-settings.png)

*Figure 12: Payroll Settings. The banner is important: RivetMSP computes gross pay only.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Overtime threshold (hours per workweek)** <!--f:payroll_settings.php#overtime_threshold_hours--> | `40.00` | Hours in one week beyond this are paid at the overtime multiplier. Zero or less resets to 40. [Details](#overtime) |
| **Overtime multiplier** <!--f:payroll_settings.php#overtime_multiplier--> | `1.50` | Factor applied to the rate for overtime hours. Zero or less resets to 1.50. [Details](#overtime) |
| **Default pay frequency** <!--f:payroll_settings.php#default_pay_frequency--> | Biweekly | Weekly, Biweekly, Semimonthly or Monthly. Only pre-fills the end date when you create a pay period. |
| **Workweek** <!--f:payroll_settings.php#workweek_start--> | Restart at every pay period start (legacy) | Which seven days make up one week for overtime: the legacy per-period restart, or a fixed company workweek starting on Sunday, Monday ... Saturday. [Details](#workweek) |

#### Overtime
- **What it affects:** the gross pay of every hourly employee in every new payroll run. Overtime is judged one workweek at a time (see Workweek below): hours over the threshold in that week are paid at rate x multiplier. Salaried employees are not affected.
- **Default:** 40 hours, 1.5 times. A finalized run keeps the values it used, so later changes do not alter past runs.
- **Example:** rate 30.00, 46 hours in one week, threshold 40, multiplier 1.5: 40 x 30.00 + 6 x 30.00 x 1.5 = 1,470.00.
- **If set badly:** the value is not checked against labour law (the page says to check your state's rules). Hours logged against a specific ticket at a job rate are never counted toward the threshold. No tax withholding is calculated anywhere: handle it with your accountant or payroll service.
- **See also:** [Payroll](../19-payroll.md).

#### Workweek
- **What it affects:** how a pay period is cut into weeks, and so which hours are compared with the overtime threshold. Saved as `restart at every period start` (stored value `period`) or as a weekday (`sun` to `sat`).
- **Default:** Restart at every pay period start (legacy): seven-day weeks that begin on the period's first day; the last week may be shorter and each piece gets a full threshold.
- **Fixed company workweek:** whole calendar weeks starting on the chosen day. A week belongs to the one period that contains its start day, so a week that crosses two periods is paid whole in the period it starts in, with overtime counted once on the full week. The days of a period before its first week-start belong to the week begun in the previous period.
- **Example:** semimonthly periods 1st to 15th and 16th to 30th; the real week Sunday 13th to Saturday 19th holds 50 hours. Legacy: the 13th to 15th and the 16th to 19th land in different periods, each piece is compared with its own 40-hour threshold, so 25 + 25 hours give no overtime. Fixed (Sunday start): the whole week starts on the 13th, is paid in the first period and counts 10 overtime hours.
- **If set badly:** hours you typed are keyed by week start date, so switching the setting in the middle of a period leaves entries on dates the new weeks do not use. Change it between periods. Runs already calculated keep their figures.
- **See also:** [Payroll](../19-payroll.md#how-the-workweek-works).

### Archive a duplicate period or run

**Where:** a pay period page or a payroll run page, in the yellow **Duplicate** box at the bottom (administrator only; shown only when the page really is the extra copy, which in practice means data from before database update 2.6.139: newer databases cannot hold duplicates). These are action forms, not saved settings.

![A payroll run with the yellow Duplicate run box](../images/money/19-16-duplicate-run-archive.png)

*The Duplicate run box on a finalized run (picture from the main guide).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Reason (required)** <!--f:payroll_period.php#archive_reason--> <!--f:payroll_run.php#archive_reason--> | empty | Why you are archiving, 5 to 500 characters, required. Written to the audit log and the audit trail. |
| **Your password** <!--f:payroll_period.php#admin_current_password--> <!--f:payroll_run.php#admin_current_password--> | empty | Your own current password. The box appears, and is required, only when the period or run being archived is finalized. A wrong password stops the archive. [Details](#archiving-duplicates) |

#### Archiving duplicates
- **What it affects:** hides one extra copy of a pay period or payroll run from the **Periods** and **Runs** lists. Nothing is deleted. Three buttons exist: **Archive this duplicate period** (empty period whose dates match another live period), **Archive this period and its run(s)** (two same-dates periods that each hold a run) and **Archive this duplicate** (a run, when another live run exists in the same period).
- **Default:** nothing is archived; the boxes show only when archiving is allowed. The database update 2.6.139 itself refuses to run (and says why) while a finalized duplicate exists, and archives draft or empty duplicates on its own.
- **Refusals:** the only run (or only finalized run) of a period cannot be archived, and a period with a finalized run can go only while another same-dates period still holds a finalized run. A reason under 5 characters is refused.
- **Example:** two periods 15 to 28 December, each with a run, one of them finalized: open the unfinalized copy, type "Created twice by mistake", click **Archive this period and its run**.
- **If set badly:** archiving the wrong copy leaves the right one hidden; the archived rows are kept in the database, but the app has no button to bring them back (none found in the code).
- **See also:** [Payroll](../19-payroll.md#archive-a-duplicate-period-or-run).

### Employee pay rate

**Where:** Administration → Payroll → **Employees** → open an employee.

![An employee's Pay Rate page with the standing deductions list](../images/reference/billing/13-payroll-employee.png)

*Figure 13: an employee's pay rate and standing deductions.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Pay Type** <!--f:payroll_employee.php#pay_type--> | Hourly | Hourly (hours x rate) or Salary (flat amount per pay period). |
| **Hourly rate** / **Amount per pay period** <!--f:payroll_employee.php#pay_amount--> | `0.00` | The rate or the flat amount; the label follows Pay Type. [Details](#pay-rate) |

#### Pay rate
- **What it affects:** the employee's gross pay in each run. Saving it also enrols the employee in payroll; **Remove from payroll** archives the rate.
- **Default:** hourly at 0.00, so an employee with no rate set earns nothing.
- **Example:** Salary `2,400.00` per pay period pays 2,400.00 every period, however many hours are logged. A salary is not prorated for a part period.
- **If set badly:** switching to Salary after hours were logged makes those hours irrelevant. Past finalized runs keep the type and rate they used.
- **See also:** [Payroll](../19-payroll.md).

### Standing deductions

**Where:** Administration → **Payroll** → **Deductions** for categories; the employee page for amounts.

![Add Deduction pop-up with Category and Amount](../images/money/19-05-add-standing-deduction.png)

*Figure 14: the Add Deduction pop-up on an employee (from the main guide).*

![New Deduction Category pop-up](../images/reference/billing/15-deduction-category-new.png)

*Figure 15: New Deduction Category.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **e.g. Health Insurance** (category name) / **Name** <!--f:modals/payroll_deduction/payroll_deduction_add.php#name--> <!--f:modals/payroll_deduction/payroll_deduction_edit.php#name--> | empty | Name of a deduction category such as Health insurance or Pension. Required. |
| **Optional note** / **Description** <!--f:modals/payroll_deduction/payroll_deduction_add.php#description--> <!--f:modals/payroll_deduction/payroll_deduction_edit.php#description--> | empty | Note for your team. |
| **Order** <!--f:modals/payroll_deduction/payroll_deduction_edit.php#order--> | next free number | Sort position in lists. Edit only; new categories go to the end. |
| **Category** <!--f:modals/payroll_employee_deduction/payroll_employee_deduction_add.php#category_id--> | none (required) | Which category this employee's deduction belongs to. |
| **Amount (per pay period)** <!--f:modals/payroll_employee_deduction/payroll_employee_deduction_add.php#amount--> | `0.00` | Fixed amount taken from gross pay in every run until removed. [Details](#standing-deduction-amounts) |

#### Standing deduction amounts
- **What it affects:** the employee's net pay in every new run: net = gross - all standing deductions.
- **Default:** none. The amount is a fixed money value per period, not a percentage.
- **Example:** Health insurance 75.00 and Pension 120.00 on gross 2,400.00 give net 2,205.00.
- **If set badly:** **deleting a category also removes every employee's standing deduction under it** (they are archived at once). Deductions are only taken from a new run; a run already created is not recalculated.
- **See also:** [Payroll](../19-payroll.md).

### Pay periods and job hours

**Where:** Administration → Payroll → **Periods**.

![New Pay Period pop-up](../images/reference/billing/16-pay-period-new.png)

*Figure 16: New Pay Period. The dates are pre-filled from Default pay frequency (in the demo the last period ends 8 November 2026, so it suggests 9 to 22 November).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Start Date** <!--f:modals/payroll_period/payroll_period_add.php#start_date--> | suggested | First day of the period. Required. |
| **End Date** <!--f:modals/payroll_period/payroll_period_add.php#end_date--> | start plus the default frequency | Last day of the period. Required. The weeks inside the period are where you type each employee's hours. |
| **Employee** <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#user_id--> | none | Employee the job hours are for. Required. |
| **- Select a Ticket -** <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#ticket_id--> | none | Ticket the job was worked on. The save step rejects an entry without a valid ticket. |
| **Hours Worked** (hours) <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#hours_h--> | `0` | Whole hours. |
| **Hours Worked** (minutes) <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#hours_m--> | `0` | Minutes, 0 to 59 (a larger number is cut to 59). |
| **Rate** <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#rate--> | `0.00` | One-off hourly rate for this job only. Required; negative is refused. The pay is hours x this rate, added on top of regular and overtime pay. [Details](#job-hours-and-locked-periods) |
| **Optional - e.g. reason for the different rate** <!--f:modals/payroll_job_hours/payroll_job_hours_add.php#note--> | empty | Note shown with the entry. |

#### Job hours and locked periods
- **What it affects:** extra pay for specific tickets at a special rate, for any employee (salaried too). These hours do not count toward the weekly overtime threshold.
- **Default:** none.
- **Example:** 2 h 30 min on a ticket at 60.00 adds 150.00 to that employee's gross.
- **If set badly:** once **Run payroll** has been pressed the period is **locked**: hours, job hours and entries can no longer be added or removed, so check them first. Entries are shown and edited only from the period page; see [Figure 9 and Figure 10 of the Payroll guide](../19-payroll.md#enter-hours).
- **See also:** [Payroll](../19-payroll.md).

---

## Accounting (QuickBooks Online and Xero)

**Where:** Administration → Settings → Workflows → **Accounting**, tab **Connection**. **Permission:** administrator. **Turn on:** Show Invoicing / Accounting. **Not verified live:** QuickBooks and Xero cannot be reached from the demo; the product itself says Xero has only been tested against a stand-in server.

![The Accounting page, Connection tab, not connected](../images/reference/billing/17-accounting-connection.png)

*Figure 17: the Connection tab with the credentials form.*

The other tabs (Client Mapping, Item Mapping, Sync Status) have buttons rather than settings; see [Accounting and Pax8 sync](../20-accounting-pax8-sync.md).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Accounting Provider** <!--f:settings_accounting.php#accounting_provider--> | QuickBooks Online | QuickBooks Online or Xero. Locked while connected (disconnect first). Changing it clears the saved connection. [Details](#accounting-connection) |
| **Client ID** <!--f:settings_accounting.php#accounting_client_id--> | empty | App Client ID from your Intuit or Xero developer app. |
| **Client Secret** <!--f:settings_accounting.php#accounting_client_secret--> | empty | App secret, stored encrypted; blank keeps the stored one. [Details](#accounting-connection) |
| **Environment** <!--f:settings_accounting.php#accounting_environment--> | Production | Production or Sandbox. Shown for QuickBooks only. Use Sandbox with a test company. |
| **Default Income Account ID** / **Default Bank Account Code** <!--f:settings_accounting.php#accounting_default_income_account_id--> | empty | QuickBooks: income account Id for new items (blank = first active Income account). Xero: bank account code for recorded payments (blank = first active Bank account). [Details](#accounting-mapping-defaults) |
| **Auto-push finalized invoices & payments** <!--f:settings_accounting.php#accounting_auto_push--> | On | Queues invoices, payments, customers and items for the provider as they change. Off means you push by hand. [Details](#auto-push-and-sync-enabled) |
| **Sync enabled** <!--f:settings_accounting.php#accounting_enabled--> | Off until connected | Master pause switch. Off stops all pushing without disconnecting. [Details](#auto-push-and-sync-enabled) |

#### Accounting connection
- **What it affects:** which bookkeeping system receives your customers, items, invoices, quotes and payments (one way, RivetMSP to the provider).
- **Default:** QuickBooks Online, Production, not connected. **Connect** is greyed out until a Client ID and Secret are saved; then it opens the provider's sign-in page.
- **Example (invented):** Client ID `EXAMPLE-CLIENT-ID`, secret `EXAMPLE-SECRET`, Environment Sandbox, then **Connect to QuickBooks Online**.
- **If set badly:** saving with a different provider while not connected wipes the realm/tenant, tokens and sets Sync enabled to off. A Production app pointed at a Sandbox company (or the reverse) fails at sign-in. Everything pushed lands in the live books, so trial with a test company.
- **See also:** [Accounting and Pax8 sync](../20-accounting-pax8-sync.md).

#### Accounting mapping defaults
- **What it affects:** where new items and recorded payments land in the provider.
- **Default:** blank, so the first active Income (QuickBooks) or Bank (Xero) account is used.
- **Example:** an income account Id of `79` from QuickBooks books new items under "Managed services income" instead of "Sales".
- **If set badly:** the Id must exist in the connected company. A wrong Id makes item or payment pushes fail; the failure appears under Sync Status where **Retry** is offered.

#### Auto-push and Sync enabled
- **What it affects:** whether anything is sent automatically. A job is queued only when the integration is connected, Sync enabled is on and Auto-push is on.
- **Default:** Auto-push on, Sync enabled off.
- **Example:** during a bookkeeping clean-up turn Sync enabled off for a week: nothing is sent and nothing is lost (it is not queued either, so push the gap afterwards from Sync Status).
- **If set badly:** Auto-push off with Sync enabled on looks connected but pushes nothing. Edits made while paused are not queued; use **Re-sync all unmapped** after resuming (not verified live).

---

## Pax8

**Where:** Administration → Settings → Connections & data → **Integrations** → **Pax8** tab (tabs Connection, Client Mapping, Reconciliation, Billing Rules). **Permission:** administrator. **Turn on:** save credentials and switch **Enabled** on. **Not verified live:** Pax8 cannot be reached from the demo; the page itself says it has only been checked against a local test server.

![The Pax8 Connection tab](../images/reference/billing/18-pax8-connection.png)

*Figure 18: Pax8 Connection tab.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Pax8 API Client ID** <!--f:settings_pax8.php#pax8_client_id--> | empty | Partner API Client ID from Pax8. |
| **Pax8 API Client Secret** <!--f:settings_pax8.php#pax8_client_secret--> | empty | Partner API secret, stored encrypted; blank keeps it. [Details](#pax8-connection) |
| **Enabled** <!--f:settings_pax8.php#pax8_enabled--> | Off | Turns the Pax8 cost sync on. Disconnect also turns it off. |
| **Automated Billing** <!--f:settings_pax8.php#pax8_billing_sync_enabled--> | Off | Global switch: let RivetMSP update client recurring invoices from Pax8 seat counts. [Details](#pax8-automated-billing) |
| **Automated billing for this client** (Client Mapping tab) <!--f:settings_pax8.php#billing_sync_enabled--> | Off | Per-client switch next to each mapped Pax8 company. Unmapping a company forces it off. |

![The Pax8 Billing Rules tab](../images/reference/billing/19-pax8-billing-rules.png)

*Figure 19: Billing Rules tab. Rows appear after the first sync has seen Pax8 products; the demo has none.*

Each Pax8 product row on **Billing Rules** has its own small form:

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Mode** (Markup over Pax8 cost / Fixed price) <!--f:settings_pax8.php#pricing_mode--> | Markup | Markup prices off Pax8's cost; Fixed charges one price per seat. |
| **Fixed $** <!--f:settings_pax8.php#sell_price--> | `0.00` | Per-seat price in Fixed mode. |
| **Markup %** <!--f:settings_pax8.php#markup_percent--> | `0.00` | Percent added to Pax8's unit cost in Markup mode. |
| **Enabled** (rule switch) <!--f:settings_pax8.php#rule_enabled--> | Off | A product with no enabled rule is never billed back. |

#### Pax8 connection
- **What it affects:** the cost data in the Reconciliation tab (what Pax8 charges you against what you bill, per client). This direction only reads from Pax8.
- **Default:** not enabled, not connected. **Test connection** and **Sync now** buttons appear once credentials are saved.
- **Example (invented):** Client ID `EXAMPLE-PAX8-ID`, secret `EXAMPLE-PAX8-SECRET`, Enabled on, Save, Test connection.
- **If set badly:** wrong credentials fail with a message at test time. Switching Enabled off keeps the stored credentials.
- **See also:** [Accounting and Pax8 sync](../20-accounting-pax8-sync.md).

#### Pax8 automated billing
- **What it affects:** the line items of a mapped client's **recurring invoice**, so the next invoices bill the right seat counts.
- **Default:** everything off. Three gates must all be open: the global switch, the per-client switch, and an enabled Billing Rule for the product. Otherwise a client's invoice is never touched.
- **How prices are computed:** Markup: Pax8 unit cost x (1 + markup %). Fixed: your price. Lines carry no tax. It runs with the daily job and on **Sync Billing Now**.
- **Example:** Pax8 cost 18.00 per seat, markup 25, 40 seats: 22.50 x 40 = 900.00 line on the recurring invoice.
- **If set badly:** a wrong markup or a fixed price below Pax8's cost creates a loss-making line on live invoices. Seat changes you make by hand on a synced line are overwritten at the next sync. A product with no rule is skipped, not guessed at; the sync summary reports how many were skipped.
- **See also:** [Accounting and Pax8 sync](../20-accounting-pax8-sync.md), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

---

## Notes from checking the code

- **Note:** the Add Payment Provider pop-up has an **Enable Expense** switch that the save step ignores; only the vendor box (0 = "Expense Disabled") controls fee booking.
- **Note:** the contract template list headings say "minutes" for the SLA columns, while the pop-up labels and the ticket code use hours (see Figure 8).
- **Note:** Pay period job hours need a ticket; the box looks optional but the save step refuses entries without one.
- **Related guide pages that could link here:** 15 (numbering, footer, late fees), 16 (templates), 17 (providers), 18 (taxes, fee expenses), 19 (payroll settings), 20 (accounting, Pax8).
