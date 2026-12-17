# General, appearance, modules and custom fields: settings reference

This chapter lists every setting on the pages where an administrator describes the company, picks the look of the app, chooses defaults, switches feature modules on or off, and adds custom links, custom fields and Outlook calendar sync. The task-by-task walk-through is in [System settings and maintenance](../36-system-settings-maintenance.md); this chapter is the lookup list behind it.

**How to read this chapter.** Each page has a table with one row per setting: the label as it appears on screen, the value a fresh install starts with, and one line on what it does. Settings that touch money, sign-in, delivery, data loss or an outside system, or whose wrong value is hard to notice, have a **detailed block** below the table (the row links to it). Defaults come from the database schema and the code, not from what a form shows when it is empty. Pictures use the demo company "Lakeshore Managed IT"; all names, addresses and IDs are example data.

All pages here are in the Administration area, which only roles with admin access can open (a technician who types the address sees "Your role does not have admin access"). Open them from the sidebar's **Settings** page unless the **Where** line says otherwise.

> **Product note.** RivetMSP and RivetIT share these pages. Two switches below, **Show Invoicing / Accounting** and **Show Payroll**, govern features that exist only in RivetMSP.

- [Company details](#company-details)
- [Language & region](#language--region)
- [Theme (older colour picker and favicon)](#theme-older-colour-picker-and-favicon)
- [Appearance](#appearance)
- [Defaults](#defaults)
- [Modules](#modules)
- [Custom fields](#custom-fields)
- [Custom links](#custom-links)
- [Calendar sync](#calendar-sync)
- [Telemetry and the Installation ID](#telemetry-and-the-installation-id)
- [Access Modules (permission list)](#access-modules-permission-list)

---

## Company details

**Where:** Administration → Settings → General → **Company details**. **Permission:** administrator role. **Turn on:** nothing, always available.

The company record is the "from" identity on invoices, quotes, statements and emails, and the name shown in the app header.

![Company details](../images/reference/general/01-company.png)

*Figure 1: Company details. (1) the logo upload, (2) the Tax ID box.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Upload company logo** <!--f:settings_company.php#file--> | none | JPG, JPEG or PNG image. Appears on invoices, quotes and the client portal. A new upload replaces the old file; **Remove Logo** (shown once a logo exists) deletes it at once without asking Save. |
| **Name** <!--f:settings_company.php#name--> | set in the setup wizard | Required. Your legal or trading name as clients should read it. |
| **Address** <!--f:settings_company.php#address--> | empty | Street line printed in the sender block of invoices and quotes. |
| **City** <!--f:settings_company.php#city--> | empty | City for the sender block. |
| **State / Province** <!--f:settings_company.php#state--> | empty | Free text, not a list. Use the form your clients expect (WI or Wisconsin). |
| **Postal Code** <!--f:settings_company.php#zip--> | empty | Free text, any country format. |
| **Country** <!--f:settings_company.php#country--> | empty | Pick from the country list. Stored as the country name. |
| **Phone** (country code and number) <!--f:settings_company.php#phone_country_code--> <!--f:settings_company.php#phone--> | empty | Two boxes: the code (up to 4 digits, without +) and the number. Everything but digits is dropped on save, so type `608 555 0100` or `6085550100`; the page reformats it for display. |
| **Email** <!--f:settings_company.php#email--> | empty | Public contact address for the sender block. This is not the address the app sends mail from; that is set under **Mail**. |
| **Website** <!--f:settings_company.php#website--> | empty | Printed as given. Include `https://`. |
| **Tax ID** <!--f:settings_company.php#tax_id--> | empty | Your VAT, EIN or similar number (up to 200 characters). [Details](#tax-id) |

#### Tax ID
- **What it affects:** Printed as "Tax ID: ..." on invoices, but only while the invoice setting that shows the company Tax ID is on (Settings → Invoices); the code checks both (`agent/invoice.php`).
- **Default:** empty.
- **Example:** `EIN 00-0000000` (example value) appears under your address on each invoice once the Invoices setting is on.
- **If set badly:** A wrong number goes onto every new and re-printed invoice, because invoices are drawn from the live company record, not a copy taken at issue time (not verified for PDFs already emailed; those are fixed files).
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md).

---

## Language & region

**Where:** Administration → Settings → General → **Language & region**. **Permission:** administrator role. **Turn on:** nothing.

See the existing picture: [Language & region](../images/operations/36-05-language-region.png) (Figure 5 of the [system settings guide](../36-system-settings-maintenance.md)).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Language** <!--f:settings_localization.php#locale--> | none until set (the setup wizard asks) | The locale (for example `en_US`) that formats numbers and money everywhere. Required. [Details](#language-locale) |
| **Currency** <!--f:settings_localization.php#currency_code--> | `USD` | The currency code used on invoices, quotes and payments. Required. [Details](#currency) |
| **Timezone** <!--f:settings_localization.php#timezone--> | `America/New_York` | The time zone for dates and times across the app and the database session. Required. [Details](#timezone) |

#### Language (locale)
- **What it affects:** How the app writes money (`$1,234.50` or `1.234,50 €`) through the PHP number formatter. It is read on every page, so the change shows at once. It does not translate the app's wording.
- **Default:** empty on a raw database; the setup wizard sets it.
- **Example:** Choosing a Dutch locale with currency EUR prints `€ 1.234,50`.
- **If set badly:** An empty or unsupported locale can break money formatting on invoices.
- **See also:** [System settings and maintenance](../36-system-settings-maintenance.md).

#### Currency
- **What it affects:** The code shown with amounts on invoices, quotes and payments. It changes the label, **not the numbers**: no existing amount is converted.
- **Default:** `USD`.
- **Example:** Switching USD to CAD makes the same 100.00 read as CAD.
- **If set badly:** Changing it after invoices exist makes old invoices read in the new currency. Treat it as a once-only choice; changing currency mid-year needs an accountant's plan.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md).

#### Timezone
- **What it affects:** Ticket and appointment times, invoice dates, scheduled mail and reports. The app sets both its PHP clock and the database session zone from it.
- **Default:** `America/New_York` (schema default). Pick the zone of the main office, not a UTC offset.
- **Example:** `America/Chicago` makes a ticket created at 09:00 local read 09:00, not 10:00.
- **If set badly:** Times look off by hours, SLA clocks and appointment reminders fire at the wrong local time. Some stored times are kept in UTC and shown converted; others are stored in the company zone (see `includes/rivet_time.php`), so an old record can shift after a change. Make the change outside business hours.
- **See also:** [Dispatch, scheduling and calendar](../08-dispatch-scheduling-calendar.md).

---

## Theme (older colour picker and favicon)

**Where:** Administration → Settings → General → **Theme**. **Permission:** administrator role. **Turn on:** nothing.

![Theme page](../images/reference/general/02-theme.png)

*Figure 2: the older Theme page. The colour list is long; the Favicon card sits below it.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Select a Theme** (colour radio buttons) | `blue` | Picks a named colour and **saves the moment you click one** (there is no Save button). It writes the same accent setting as the Appearance page. |
| **Favicon file** <!--f:settings_theme.php#file--> | the built-in icon | Upload an `.ico` file for the browser tab. **Upload Icon** saves it as `uploads/favicon.ico`; **Reset Favicon** (visible only once one is uploaded) deletes it and restores the default. |

**Note.** The page has two oddities. `yellow` appears twice in the list, and its colour names differ from the Appearance presets (for example `lightblue`, `olive`, `black` exist here but not there). A name not present in the Appearance presets gives no accent colour there. Use [Appearance](#appearance) for everyday changes. The favicon upload is the only feature found only on this page.

---

## Appearance

**Where:** Administration → Settings → General → **Appearance**. **Permission:** administrator role. **Turn on:** nothing.

Existing picture: [The Appearance page](../images/operations/36-06-appearance.png) (Figure 6 of the [system settings guide](../36-system-settings-maintenance.md)). The accent colour presets (Accent Color radio buttons, field `config_theme`) are covered by that guide: teal, blue, indigo, purple, green, red, orange, pink, cyan, yellow, lime, fuchsia, navy, maroon and gray; a blank save falls back to `teal`.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Custom Accent Color** <!--f:settings_appearance.php#config_theme_accent_custom--> | empty (the preset is used) | A six-digit hex colour such as `#0D9488`. Overrides the preset when valid; anything else is saved as empty. The picker and the text box stay in sync, and the X button clears it. [Details](#custom-accent-color) |
| **Card Corner Radius** <!--f:settings_appearance.php#config_theme_card_radius--> | empty (14 px) | Whole pixels, 0 to 40. Blank or 0 keeps the built-in rounding; above 40 is cut to 40. |
| **Dark Mode** (Default to dark mode company-wide) <!--f:settings_appearance.php#config_theme_dark_default--> | off | Makes dark mode the starting look for everyone, including the client portal. [Details](#dark-mode-company-default) |

#### Custom Accent Color
- **What it affects:** Buttons, links, badges and the sidebar in the app, the client portal accent (unless Client Portal Branding sets its own), and the accent bar in emails that use the email templates.
- **Default:** empty; the selected preset's colour is used.
- **Example:** `#0D9488` (teal). Typing `0D9488` without the `#` is rejected and saves as empty.
- **If set badly:** Pale colours (light yellow) give unreadable white button text. Check a button and a badge after saving.
- **See also:** [System settings and maintenance](../36-system-settings-maintenance.md).

#### Dark mode company default
- **What it affects:** The look at sign-in for every user and for portal contacts.
- **Default:** off (schema default 0).
- **Example:** Switch on for an operations team that works in a dark room; a user whose own Preferences already say dark stays dark.
- **If set badly:** In the code the rule is "user prefers dark, or the company default is dark" (`includes/header.php`). So once the company default is on, a user cannot opt back out to light from their own Preferences (not verified in the browser).
- **See also:** [Getting started](../01-getting-started.md).

The page also carries a **Company Logo** card with a **Manage Company Logo** button; it only leads to [Company details](#company-details).

---

## Defaults

**Where:** Administration → Settings → General → **Defaults**. **Permission:** administrator role. **Turn on:** the account and payment lists need Finance and Billing records; they are empty without them.

Existing picture: [The Defaults page](../images/operations/36-07-defaults.png) (Figure 7 of the [system settings guide](../36-system-settings-maintenance.md)). These values are only pre-selected suggestions in other forms; a user can always change them there.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Start Page** <!--f:settings_default.php#start_page--> | `clients.php` (Client Management) | The page opened after sign-in and by the back arrow in Administration. Choices: Dashboard, Client Management, Support Tickets, Invoices; a typed custom page name is also accepted. [Details](#start-page) |
| **Calendar** <!--f:settings_default.php#calendar--> | none | Calendar pre-selected when someone adds a calendar event. |
| **Transfer From Account** <!--f:settings_default.php#transfer_from_account--> | none | Account pre-selected as the source when recording a transfer between accounts. |
| **Transfer To Account** <!--f:settings_default.php#transfer_to_account--> | none | Account pre-selected as the destination for a transfer. (The Transfer form in the code reads only the From default; the To default is saved but its use was not found in the code.) |
| **Payment Account** <!--f:settings_default.php#payment_account--> | none | Account that money is paid into by default when recording a payment or revenue. |
| **Expense Account** <!--f:settings_default.php#expense_account--> | none | Account an expense or recurring expense is paid out of by default. |
| **Payment Method** <!--f:settings_default.php#payment_method--> | none | Payment method pre-selected on payments; the list is your **Payment Method** categories. |
| **Expense Payment Method** <!--f:settings_default.php#expense_payment_method--> | none | Payment method pre-selected on expenses; same list. |
| **Net Terms** <!--f:settings_default.php#net_terms--> | none stored; the list shows On Receipt first | Days until an invoice is due for a client that has no terms of its own. [Details](#net-terms) |
| **Client Hourly Rate** <!--f:settings_default.php#hourly_rate--> | `0.00` | Hourly rate copied into every new client. [Details](#client-hourly-rate) |

#### Start page
- **What it affects:** Where each user lands after sign-in (`index.php` redirects to `/agent/<page>`).
- **Default:** `clients.php` in the schema; the wizard may set another.
- **Example:** Choose **Support Tickets** for a help-desk-first team.
- **If set badly:** A hand-typed page that does not exist gives a not-found page at every sign-in. A person whose role cannot open the chosen page is turned away there.
- **See also:** [Dashboard](../02-dashboard.md), [Getting started](../01-getting-started.md).

#### Net terms
- **What it affects:** The due date of new invoices and quotes for clients without their own terms, and the terms a new client starts with. Choices: On Receipt (0), 7, 10, 15, 30, 45, 60 or 90 days.
- **Default:** the setting is empty in a fresh schema (stored as no value); saving the form stores the selected number (an unselected list saves On Receipt, 0).
- **Example:** 30 Days: an invoice dated 1 March is due 31 March.
- **If set badly:** Saving this page without looking sets On Receipt for all future clients, so invoices are due at once. Changing it does not alter existing clients or invoices.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md).

#### Client hourly rate
- **What it affects:** The rate a new client record starts with in the New Client form; ticket billing for that client multiplies hours by that client's own rate.
- **Default:** `0.00` (schema). Numbers with up to two decimals; stored as a decimal.
- **Example:** `125.00`. New clients start at 125.00 per hour; existing clients stay as they are.
- **If set badly:** A zero rate makes billable time worth nothing on invoices until each client's rate is set. The field is required and the page clips to numbers.
- **See also:** [Ticket billing and worksheets](../06-ticket-billing-and-worksheets.md).

---

## Modules

**Where:** Administration → Settings → General → **Modules**. **Permission:** administrator role. **Turn on:** this page is the switchboard. **Saving needs the green Save button**; the toggles do nothing until you save.

A switched-off module disappears from the menus and its hub tiles; its data stays in the database, and switching it back on restores everything.

![Modules page](../images/reference/general/03-modules.png)

*Figure 3: Modules. The demo has eight of the nine switches on; Show personal To-do list is off.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Show IT Documentation** <!--f:settings_module.php#config_module_enable_itdoc--> | on | Shows the documentation sections (assets, documents, credentials and the like) in the Administration sidebar and the client menus. Turn off for a pure ticketing shop. |
| **Show Ticketing** <!--f:settings_module.php#config_module_enable_ticketing--> | on | Shows tickets, projects and their settings tiles. [Details](#show-ticketing) |
| **Show Invoicing / Accounting** <!--f:settings_module.php#config_module_enable_accounting--> | on | Shows invoices, quotes, payments, products and the accounting settings. **RivetMSP only.** [Details](#show-invoicing--accounting) |
| **Show Ticket Charges (Billing)** <!--f:settings_module.php#config_module_enable_ticket_charges--> | on | Lets technicians add billable charges and labor to tickets without the full Invoicing module, for shops that invoice elsewhere (for example QuickBooks). |
| **Show Knowledge Base** <!--f:settings_module.php#config_module_enable_kb--> | off | Adds the Knowledge Base for agents and clients: per-client articles plus a company-wide Central library. Same switch as on Settings → Knowledge Base. |
| **Show Live Chat on Tickets** <!--f:settings_module.php#config_module_enable_live_chat--> | off | Adds a real-time chat panel on tickets for agents and clients, next to normal replies. When off, posting a chat message is refused. |
| **Show Payroll** <!--f:settings_module.php#config_module_enable_payroll--> | off | Shows gross-pay payroll runs for your own staff. No tax is calculated. **RivetMSP only.** [Details](#show-payroll) |
| **Show personal To-do list** <!--f:settings_module.php#config_core_todo_enabled--> | off | Adds a private to-do list for each technician as **My to-do** in the sidebar's Work menu. [Details](#show-personal-to-do-list) |
| **Enable Client Portal** <!--f:settings_module.php#config_client_portal_enable--> | on | Lets client contacts sign in to the portal. [Details](#enable-client-portal) |

#### Show Ticketing
- **What it affects:** The ticket, project and ticket-setup entries in the sidebar and the Settings hub (Ticketing, Projects).
- **Default:** on.
- **Example:** Off for a company that only documents IT.
- **If set badly:** Technicians lose the tickets menu and the ticket settings tiles at once. Nothing else changes: mail intake (gated by Email-to-ticket parsing) and the mail queue keep running, because no background job reads this switch.
- **See also:** [Service desk and tickets](../05-service-desk-tickets.md), [Ticketing setup and templates](../37-ticketing-setup-and-templates.md).

#### Show Invoicing / Accounting
- **What it affects:** Invoices, quotes, payments, accounting sync and the Billing menu; the Invoices, Quotes and Accounting tiles in Settings; the invoice-from-ticket shortcut in ticket lists. The nightly accounting sync job (`cron/accounting_sync.php`) runs only while it is on.
- **Default:** on.
- **Example:** Off if all billing happens in another system and you keep only **Show Ticket Charges** for time tracking.
- **If set badly:** Turning the module off stops only the accounting sync job, with no warning on the page. Recurring invoices, overdue reminders, late fees and AutoPay keep running, because the background job does not read this switch. The menus, tiles and invoice shortcuts are hidden.
- **See also:** [Products, quotes and invoices](../15-products-quotes-invoices.md), [Contracts and recurring invoices](../16-contracts-and-recurring-invoices.md).

#### Show Payroll
- **What it affects:** The Payroll menu and the Payroll settings tile.
- **Default:** off.
- **Example:** On for an MSP that wants hours times rate for its own technicians.
- **If set badly:** Gross pay only. It calculates no withholding, so never treat its totals as net pay.
- **See also:** [Payroll](../19-payroll.md).

#### Show personal To-do list
- **What it affects:** The **My to-do** entry in the Work menu (next to Projects and Calendar) and the page behind it, `agent/todo.php`. The entry and the page are offered only to users whose role has Tickets access (`module_support`); other roles get a 403 on the page even with the switch on. While any item is overdue the menu entry carries a red count. Each technician sees only their own items: the owner is always the signed-in user, and administrators cannot see another person's list.
- **Default:** off (schema default 0).
- **Example:** On for a team that wants a personal checklist beside tickets; each technician keeps their own list.
- **If set badly:** Switching it off hides the menu entry and the page shows that the module is off; the items stay in the database and return when the switch is turned on again. The switch does not depend on **Show Ticketing**, only on the user's Tickets permission.
- **See also:** [Dashboard](../02-dashboard.md).

#### Enable Client Portal
- **What it affects:** Whether clients can sign in, and whether the portal tiles (Client Portal Branding, Identity provider) are offered. The Knowledge Base is visible to clients only while both this and the Knowledge Base module are on.
- **Default:** on.
- **Example:** Off while you rebuild contacts, so clients cannot sign in.
- **If set badly:** Clients cannot sign in and mailed portal links stop working, with no change to their data.
- **See also:** [Client portal](../32-client-portal.md).

---

## Custom fields

**Where:** not shown as a tile on the Settings hub in this release; open it from the Settings search box (type "custom field") or go to `/admin/settings_custom_fields.php`. **Permission:** administrator role. **Turn on:** nothing.

The page lists field definitions for **Assets** (table `client_assets`) or **Clients**, chosen with the two buttons at the top right. **Create** opens a pop-up; clicking a label opens the edit pop-up; **Delete** (in the row's menu) removes the definition after a confirmation.

![Custom fields list](../images/reference/general/04-custom-fields.png)

*Figure 4: Custom fields for Assets. The demo has no definitions yet.*

![Create custom field](../images/reference/general/05-custom-field-create.png)

*Figure 5: the Create pop-up.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search** <!--f:settings_custom_fields.php#q--> | empty | Filters the list by label. Not a setting. |
| **Label** (create and edit) <!--f:modals/custom_field/custom_field_create.php#label--> <!--f:modals/custom_field/custom_field_edit.php#label--> | empty | Required, up to 255 characters. The name of the extra field, such as "Warranty end". |
| **Type** (create and edit) <!--f:modals/custom_field/custom_field_create.php#type--> <!--f:modals/custom_field/custom_field_edit.php#type--> | none (required) | The only choice is **Text**. |

**Note (found in the code, not verified in a browser).** Definitions are saved, but no page in the agent app, portal or API outside this settings page reads them: a search of the code found no place where a custom field's value is shown or typed in on an asset or client record. Treat the feature as preparation, and test with one field before you promise it to anyone. A second oddity: the create pop-up stores the type as `Text` and the edit pop-up compares it with `text`, so the edit form may not show Text pre-selected; saving it again stores `text`.

---

## Custom links

**Where:** Administration → **Tags & Categories** → **Custom links** (the breadcrumb reads "Tags & categories / Custom Link"). **Permission:** administrator role. **Turn on:** nothing.

A custom link is one extra menu entry that opens a URL, for example your wiki or a vendor portal.

![Custom links list](../images/reference/general/06-custom-links.png)

*Figure 6: Custom Links. The demo has one example link in the main sidebar.*

![New Custom Link pop-up](../images/reference/general/07-custom-link-new.png)

*Figure 7: the New Custom Link pop-up. (1) Order, (2) open-in-new-tab box, (3) Location.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search Links** <!--f:custom_link.php#q--> | empty | Filters the list by name. Not a setting. |
| **Name** (add and edit) <!--f:modals/custom_link/custom_link_add.php#name--> <!--f:modals/custom_link/custom_link_edit.php#name--> | empty | Required, up to 200 characters. The text on the menu entry. |
| **Order** (add and edit) <!--f:modals/custom_link/custom_link_add.php#order--> <!--f:modals/custom_link/custom_link_edit.php#order--> | blank (shown as "-") | A whole number; lower numbers come first. Blank saves 0, which sorts first and then by name. |
| **URI** (add and edit) <!--f:modals/custom_link/custom_link_add.php#uri--> <!--f:modals/custom_link/custom_link_edit.php#uri--> | empty | Required, up to 500 characters. A full address (`https://...`) or an app page. [Details](#uri-and-open-new-tab) |
| **Open New Tab** (check box beside URI) <!--f:modals/custom_link/custom_link_add.php#new_tab--> <!--f:modals/custom_link/custom_link_edit.php#new_tab--> | off when you add a link; the edit form shows the saved value | Open the link in a new browser tab. Use it for outside sites so people keep their place in the app. |
| **Icon** | `fa-link` | Chosen from the icon picker; saved as a Font Awesome 5 name. A missing icon falls back to the link icon. (Listed here for completeness; it is a custom picker, not a form field the checker counts.) |
| **Location** (add and edit) <!--f:modals/custom_link/custom_link_add.php#location--> <!--f:modals/custom_link/custom_link_edit.php#location--> | Main Side Nav | Where the entry appears. [Details](#location) |

#### URI and Open New Tab
- **What it affects:** What a click does. The address is cleaned when drawn into the menu.
- **Default:** empty; the check box is unticked in the Add pop-up.
- **Example:** `https://wiki.lakeshoremsp.example` (example value) with Open New Tab ticked.
- **If set badly:** A typo gives a dead link in everyone's menu. An internal-only address is a dead link for clients if you put it in the Client Portal location.
- **See also:** [Getting started](../01-getting-started.md).

#### Location
- **What it affects:** Which menu shows the link: **Main Side Nav** (the sidebar agents use), **Top Nav (Icon Required)** (the top bar), **Client Portal Nav** (the client portal menu), **Admin Nav** (the Administration sidebar) or **Reports Nav**.
- **Default:** Main Side Nav.
- **Example:** Choose Client Portal Nav to give clients a link to your status page.
- **If set badly:** A link in Client Portal Nav is visible to every portal contact, so never point it at an internal page. The list page names the Top Nav as "Top Nav". All five locations are drawn: Main Side Nav in the agent sidebar, Top Nav in the top bar, Client Portal Nav in the portal header, Admin Nav in the Administration sidebar. Reports Nav links appear in the Reports section's own sidebar, not the main sidebar.
- **See also:** [Client portal](../32-client-portal.md), [Tags, categories and links](../37-ticketing-setup-and-templates.md).

---

## Calendar sync

**Where:** Administration → Settings → Connections & data → **Calendar sync**. **Permission:** administrator role (the save actions also require the admin module at level 3). **Turn on:** nothing; the bulk-sync card appears only after all three Azure values are saved.

Lets each technician's scheduled ticket appointments appear in their own Outlook calendar. You register **one** app in Microsoft Azure; every technician then connects once from their own profile. The page has a numbered Setup Guide with the Azure steps. In the sandbox nothing can reach Microsoft, so this is documented from the code; the values shown in the picture are example data.

![Calendar sync page](../images/reference/general/08-calendar-sync.png)

*Figure 8: Calendar sync with example credentials saved. The Redirect URI at the bottom of the card is the address to paste into Azure.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Tenant ID (Directory ID)** <!--f:settings_calendar_sync.php#outlook_cal_tenant_id--> | empty | Your Microsoft Entra directory ID (a GUID). Find it on the app's Overview page in Azure. |
| **Application (Client) ID** <!--f:settings_calendar_sync.php#outlook_cal_client_id--> | empty | The app registration's client ID (a GUID). |
| **Client Secret** <!--f:settings_calendar_sync.php#outlook_cal_client_secret--> | empty | The secret value (not the secret ID). Stored encrypted and never shown again. [Details](#client-secret) |
| **Scope** (Sync All Appointments to Outlook) <!--f:settings_calendar_sync.php#sync_scope--> | Upcoming appointments only | **Sync Now** pushes appointments to each connected technician's Outlook. Choices: upcoming only, or all (past and future). [Details](#bulk-sync-scope) |

The **Redirect URI** box (read-only, with a Copy button) shows `https://<your address>/agent/outlook_calendar_callback.php`. It is not stored; paste it into the app registration in Azure. **Clear** (shown once saved) wipes all three values after a confirmation; technicians' own connections are not removed by it.

#### Client Secret
- **What it affects:** The secret the app uses to ask Microsoft for tokens.
- **Default:** empty. The box always shows a hint; leaving it blank on a later save keeps the stored secret, and pasting a new value replaces it.
- **Example:** Paste the Azure "Value" column; set a 24-month expiry in Azure and put the date in your calendar.
- **If set badly:** When the secret expires or the wrong column (the secret ID) was pasted, connections fail and appointments stop syncing quietly; the bulk-sync message only counts failures. If the Settings encryption key is missing from `config.php`, a red banner appears on every admin page and the secret cannot be saved safely.
- **See also:** [Dispatch, scheduling and calendar](../08-dispatch-scheduling-calendar.md), [Integrations](../29-integrations.md).

#### Bulk sync scope
- **What it affects:** Which appointments **Sync Now** pushes: upcoming only (start date today or later) or every non-archived appointment. It covers only technicians who have connected their calendar; appointments with no assigned tech are skipped. The run is limited to 120 seconds, and the result message counts synced, skipped and failed.
- **Default:** Upcoming appointments only.
- **Example:** Use "All" once after a technician reconnects a revoked token.
- **If set badly:** "All" on a big history can time out partway; run it again, since each appointment is created or updated, not duplicated.
- **See also:** [Dispatch, scheduling and calendar](../08-dispatch-scheduling-calendar.md).

---

## Telemetry and the Installation ID

**Where:** Administration → Settings → Connections & data → **Telemetry**. **Permission:** administrator role. **Turn on:** nothing, always available.

### In one minute

RivetMSP does not collect or send telemetry. The Telemetry page has no switch to turn it on. It shows one line of information, the **Installation ID**, and a notice that nothing about this installation is ever sent anywhere. The ID is a random code that tells this install apart from any other, for example a beta install and a production install on the same server. People ask about it because the word "telemetry" suggests the ID is reported somewhere. It is not.

### Details

| On screen | What it is |
|---|---|
| **Installation ID** | The value of `$installation_id` in `config.php`: 32 random characters, created once by the setup wizard (or by the command-line setup, or by a database update on an install old enough not to have one). Read-only on this page. |
| Notice "does not collect or send telemetry" | Fixed text. There is no setting behind it. |

- **What is sent:** nothing. The upstream ITFlow project had an optional telemetry service. RivetMSP's code does not contact it: the nightly job and the setup wizard contain only comments saying so. A database column named `config_telemetry` still exists and is always 0; it does nothing.
- **What the ID is used for, all locally:**
  - It is written into the backup manifest, so a restore can tell which install a backup came from.
  - It is part of the file name of the lock files that stop the mail, mail-intake and calendar-sync jobs from running twice at once.
  - Sign-in lockout counters and other short-lived Redis keys are tagged with a digest of it, so two installs sharing one Redis database do not share lockouts.
  - A one-way digest of it, not the ID itself, is added to each Stripe payment so one Stripe account shared by two installs does not mix up their invoices.
  - It is the key for older calendar feed links; those links keep working until their owner makes a new link or the legacy period set on the user ends.
- **Who can see it:** any administrator who opens the page, and anyone who can read `config.php` or a backup manifest.
- **What goes wrong:** changing `$installation_id` makes old calendar feed links stop working, changes the lock file names and the Redis tags (counters start again), and changes the Stripe marker. Keep it when you restore onto a new server: copy `config.php` (see [Backup and disaster recovery](../operators/05-backup-and-disaster-recovery.md)). A wizard note says the menu entry for the last setup step is also called "Telemetry"; see [First-time setup](../00-first-time-setup.md).
- **Not verified:** the page's tile on the Settings home still reads "Manage usage data sharing." That text is out of date; the page itself shows the notice above.

Related: [Config file and environment variables](../operators/08-config-and-env-reference.md), [System settings and maintenance](../36-system-settings-maintenance.md), [FAQ](../answers/faq.md#does-rivetmsp-send-telemetry).

---

## Access Modules (permission list)

**Where:** `/admin/modules.php`. The sidebar entry is hidden in the code (a comment dated 2025-12-05 says the page only shows modules), so the page is reachable only by address. **Permission:** administrator role.

This is the list of permission modules (such as `module_support`, `module_sales`, `module_kb`) that roles grant levels on. It is not the same thing as the feature switches on the Modules page above. Predefined modules show "N/A Predefined"; others have an actions menu.

![Access Modules page](../images/reference/general/09-access-modules.png)

*Figure 9: Access Modules. Predefined permission modules cannot be edited.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Search Modules** <!--f:modules.php#q--> | empty | Filters the list by name or description. Not a setting. |

**Note (found in the code).** **New Module** and the **Edit** menu entry point to pop-up files under `admin/modals/module/` and `admin/modals/modules/`; neither folder exists in the repository, and no handler for the menu's **Delete** (`post.php?delete_module`) was found. Do not rely on adding or removing permission modules from this page; roles are managed under **Roles** ([Users, roles and security](../34-users-roles-security.md)).
