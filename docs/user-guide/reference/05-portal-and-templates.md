# Portal, onboarding and document templates: settings reference

This chapter lists every setting for the client portal's look, the Knowledge Base switch, the project number prefix, and the reusable templates under Administration → Templates: client workflows, onboarding, project, document, vendor and license templates, plus the structured documentation types. Workflows for these areas are in [Client portal](../32-client-portal.md), [Guest links](../33-guest-links.md), [Client workflows and compliance](../04-client-workflows-and-compliance-per-client.md), [Projects](../09-projects.md), [Files, structured documentation and sharing](../12b-files-structured-docs-and-sharing.md) and [Knowledge base](../13-knowledge-base.md).

**How to read this chapter.** Each page or pop-up has a table: one row per setting, with its default and a one-line use. Settings that can bite (wrong value is hard to notice, or affects clients) also have a detailed block below the table, linked from the row. Add and edit pop-ups of one record share a row. Everything here needs **Admin Access: Yes** on your role unless a page says more. Templates are not shown to clients; they only pre-fill work that your technicians then do.

---

## Client Portal Branding

**Where:** Administration → Settings → General → **Client Portal Branding**. **Permission:** Administrators only (Admin Access). **Turn on:** the tile appears only while **Enable Client Portal** is on (Settings → Modules).

![The Client Portal Branding settings page](../images/portal/32-admin-portal-branding.png)

*Figure 1: Client Portal Branding. One set of values for the whole portal; every client sees the same branding.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Portal logo** <!--f:settings_portal_branding.php#file--> | empty (company logo is used) | JPG or PNG shown in the portal navbar. Upload a light version if your company logo is dark. [Details](#portal-logo) |
| **Portal display name** <!--f:settings_portal_branding.php#config_portal_display_name--> | empty (company name is used) | Name in the portal navbar, browser tab (`Name \| Client Portal`) and footer, up to 200 characters. [Details](#portal-display-name) |
| **Portal accent color** <!--f:settings_portal_branding.php#config_portal_accent--> | empty (admin theme accent is used) | Six-digit hex such as `#0D9488` for buttons and links in the portal only. [Details](#portal-accent-color) |

The branding does not change the administration screens you use. The page offers **Remove Portal Logo** once a logo is uploaded.

#### Portal logo
- **What it affects:** the small logo (28 pixels high) in the portal navbar. Separate from the logo on Company details.
- **Default:** none. The portal falls back to your company logo (`client/includes/header.php`).
- **Example:** upload `portal-white.png`; the next portal page load shows it.
- **If set badly:** only `.jpg`, `.jpeg` and `.png` are accepted; anything else is skipped silently and the old logo stays. A new upload deletes the previous portal logo file.
- **See also:** [Brand the portal](../32-client-portal.md#brand-the-portal).

#### Portal display name
- **What it affects:** the navbar text, the tab title and the footer line "... Client Portal".
- **Default:** blank. Blank saves as empty and the company name is used.
- **Example:** "Lakeshore IT Support" while the legal company name is "Lakeshore Managed Services LLC".
- **If set badly:** a name that is not your clients' brand confuses people about who is hosting the portal.
- **See also:** [Client portal](../32-client-portal.md).

#### Portal accent color
- **What it affects:** the primary colour (buttons, links, highlights) across the portal, in light and dark mode.
- **Default:** blank, so the portal uses the colour from Settings → Theme/Appearance.
- **Example:** `#1E6FD9`. The colour picker and the text box stay in step; the **x** button clears it.
- **If set badly:** the server accepts only exactly `#` plus six hex digits. Anything else, for example `#FFF` or `blue`, is saved as blank without an error message, so the portal quietly goes back to the admin accent. Pick a colour with enough contrast against white text.
- **See also:** [Brand the portal](../32-client-portal.md#brand-the-portal).

---

## Knowledge Base settings

**Where:** Administration → Settings → Workflows → **Knowledge Base**. **Permission:** Administrators only; the tile also needs Knowledge Base (`module_kb`) Read. **Turn on:** this page holds the switch itself.

![The Knowledge Base settings page](../images/reference/portal-templates/01-knowledge-base-settings.png)

*Figure 2: Knowledge Base settings, with the "Where the Knowledge Base appears" summary and live counts.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable the Knowledge Base** <!--f:settings_kb.php#config_module_enable_kb--> | Off in a fresh database (the demo has it on) | Shows or hides the Knowledge Base for agents, the portal and global search. Same switch as on the Modules page. [Details](#enable-the-knowledge-base) |

#### Enable the Knowledge Base
- **What it affects:** the agent sidebar entry, the portal "Knowledge Base" menu and global search results. Articles stay in the database.
- **Default:** 0 (off) in the schema; the demo turns it on.
- **Example:** switch off for a quiet month while you rewrite articles; switch on again and nothing is lost.
- **If set badly:** clients lose the portal Knowledge Base at once. The portal also needs **Enable Client Portal** on; the page shows "Portal off" or "Module off" badges so you can see which is missing.
- **See also:** [Knowledge base](../13-knowledge-base.md). There is no global "portal can see articles" switch: each article carries its own **Visible to Client Portal** flag (new articles default to Yes).

---

## Project Settings

**Where:** Administration → Settings → Workflows → **Projects**. **Permission:** Administrators only. **Turn on:** the tile is shown while the Ticketing module is on.

![Project Settings with the prefix and next number](../images/field-work/09-16-project-settings.png)

*Figure 3: Project Settings.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Project Prefix** <!--f:settings_project.php#config_project_prefix--> | `PRJ-` | Text put before the project number, for example `PRJ-12`. Required. [Details](#project-prefix) |
| **Next Project Number** <!--f:settings_project.php#config_project_next_number--> | 1 | The number the next new project gets. Whole number, 0 or more. [Details](#next-project-number) |

#### Project Prefix
- **What it affects:** the number shown for projects created from now on. Each project stores its own prefix when it is created, so old projects keep theirs.
- **Default:** `PRJ-` (schema default).
- **Example:** change to `P-` and the next project is `P-14`; `PRJ-13` stays `PRJ-13`.
- **If set badly:** an empty value is refused by the form. Special characters are cleaned. Reports that group by prefix will show two series after a change.
- **See also:** [Number prefix](../09-projects.md#number-prefix).

#### Next Project Number
- **What it affects:** the counter. When a project is saved the app hands out the stored value and adds 1, in one database step so two people cannot get the same number.
- **Default:** 1.
- **Example:** you migrate from another tool and want to continue at 1001; set 1001 before the next project is created.
- **If set badly:** setting it below numbers already used gives duplicate numbers; the code shows no uniqueness check on project numbers (`agent/post/project.php`, `db.sql` projects table). Set it forward only.
- **See also:** [Projects](../09-projects.md).

---

## Client workflow templates

**Where:** Administration → Templates → People & assets → **Client workflows** (New Template button). **Permission:** Client (`module_client`) Modify, plus Admin Access. **Turn on:** the Templates entry needs Show IT Documentation on (Settings → Modules).

![The Client Workflow Templates list](../images/clients/35-workflow-templates.png)

*Figure 4: The list of client workflow templates. Open one to edit its tasks.*

### New and edit template pop-up

![The New Client Workflow Template pop-up](../images/clients/37-new-workflow-template.png)

*Figure 5: Name and Type.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template name** <!--f:modals/workflow_template/workflow_template_add.php#name--> <!--f:modals/workflow_template/workflow_template_edit.php#name--> | empty | Name people pick when they start a workflow for a client; up to 200 characters. |
| **Type** <!--f:modals/workflow_template/workflow_template_add.php#type--> <!--f:modals/workflow_template/workflow_template_edit.php#type--> | Onboarding | Onboarding or Offboarding. Any other value is saved as Onboarding. [Details](#workflow-type) |
| **Description** <!--f:modals/workflow_template/workflow_template_add.php#description--> <!--f:modals/workflow_template/workflow_template_edit.php#description--> | empty | What the template is for and when to use it; shown to your team only. |

#### Workflow type
- **What it affects:** the template's Onboarding or Offboarding label (`workflow_templates.type`). How the label is used when a run starts was not verified in code.
- **Default:** Onboarding.
- **Example:** a "Client leaving" checklist is an Offboarding template.
- **If set badly:** the type is saved with the template; editing a template later does not rewrite runs already started.
- **See also:** [Templates (Administration)](../04-client-workflows-and-compliance-per-client.md#templates-administration).

### Template page: add a task

![A template's page listing its tasks](../images/clients/36-workflow-template-details.png)

*Figure 6: Tasks of a template, with move arrows and the Add Task row.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Title** <!--f:workflow_template_details.php#title--> | empty | Task name, required, up to 255 characters. |
| **Category** <!--f:workflow_template_details.php#category--> | empty | Free-text grouping such as Identity or Hardware, up to 100 characters. |
| **Owner** <!--f:workflow_template_details.php#default_owner--> | empty | A role or team name, not a user account, up to 100 characters. |
| **Instructions** <!--f:workflow_template_details.php#instructions--> | empty | Short how-to shown on the run, up to 500 characters. |
| **Required** <!--f:workflow_template_details.php#required--> | Ticked | Untick for an optional task. [Details](#required-workflow-task) |

#### Required (workflow task)
- **What it affects:** whether the task is marked "optional" on a started run (`agent/workflow_run.php`).
- **Default:** ticked, so every task is required.
- **Example:** untick "Send welcome gift" so the run shows an optional badge.
- **If set badly:** not verified: no code path was found that stops a run from finishing while a required task is open. Skipping any task needs a reason either way.
- **See also:** [Work through a run](../04-client-workflows-and-compliance-per-client.md#work-through-a-run).

---

## Onboarding templates

**Where:** Administration → Templates → People & assets → **Onboarding templates**. **Permission:** Administrators only. **Turn on:** Show IT Documentation. These are project templates flagged as onboarding, each with one checklist. They are separate from [Client workflows](#client-workflow-templates).

![The New Onboarding Template pop-up](../images/reference/portal-templates/03-new-onboarding-template.png)

*Figure 7: New Onboarding Template. (1) Name. (2) Default Contract Template.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template Name** <!--f:modals/onboarding_template/onboarding_template_add.php#name--> <!--f:modals/onboarding_template/onboarding_template_edit.php#name--> | empty | Required, up to 255 characters. Creating it also creates a checklist named "Name Checklist". [Details](#onboarding-template-name) |
| **Description** <!--f:modals/onboarding_template/onboarding_template_add.php#description--> <!--f:modals/onboarding_template/onboarding_template_edit.php#description--> | empty | Short note for your team; also copied to the checklist. |
| **Default Contract Template** <!--f:modals/onboarding_template/onboarding_template_add.php#default_contract_template_id--> <!--f:modals/onboarding_template/onboarding_template_edit.php#default_contract_template_id--> | None | Contract pre-selected when a project is made from this template. [Details](#default-contract-template) |
| **Search** <!--f:onboarding_templates.php#q--> | empty | Filters the list by name or description. |
| **Add a checklist item** <!--f:onboarding_template_details.php#task_name--> | empty | One line, up to 200 characters; press the tick to add it to the checklist. |

#### Onboarding template name
- **What it affects:** the template title and the name of its checklist ("Name Checklist").
- **Default:** empty; required.
- **Example:** "New client onboarding" creates the checklist "New client onboarding Checklist".
- **If set badly:** renaming the template later does not rename the checklist. Deleting the template deletes its checklist and tasks; that cannot be undone.
- **See also:** [Start from a template](../09-projects.md#start-from-a-template).

#### Default Contract Template
- **What it affects:** the **Apply Contract** choice in New Project. The same field exists on project templates.
- **Default:** none. Only non-archived contract templates are listed.
- **Example:** pick "Managed Services Agreement"; the project pop-up pre-selects it when this template is chosen.
- **If set badly:** it only pre-selects; the person creating the project can still change it. Nothing is applied to a client without a project being created.
- **See also:** [Projects](../09-projects.md).

---

## Project templates

**Where:** Administration → Templates → Documents & projects → **Project templates**. **Permission:** Administrators only. **Turn on:** Show IT Documentation.

![The Project Templates list in Administration](../images/field-work/09-14-project-templates.png)

*Figure 8: Project templates.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Project Template Name** <!--f:modals/project_template/project_template_add.php#name--> <!--f:modals/project_template/project_template_edit.php#name--> | empty | Required, up to 255 characters; appears in the New Project Template list. |
| **Description** <!--f:modals/project_template/project_template_add.php#description--> <!--f:modals/project_template/project_template_edit.php#description--> | empty | Short note shown under the name. |
| **Default Contract Template** <!--f:modals/project_template/project_template_add.php#default_contract_template_id--> <!--f:modals/project_template/project_template_edit.php#default_contract_template_id--> | None | Same as for onboarding templates: pre-selects a contract in New Project. See [Default Contract Template](#default-contract-template). |
| **Search** <!--f:project_template.php#q--> | empty | Filters the list. |

A project template supplies ticket templates and their tasks only; see the [template page](../09-projects.md#start-from-a-template).

---

## Document templates

**Where:** Administration → Templates → Documents & projects → **Document templates**. **Permission:** Administrators only. **Turn on:** Show IT Documentation. Technicians pick a template when they start a document from a template.

![The New Document Template pop-up with the editor](../images/reference/portal-templates/04-new-document-template.png)

*Figure 9: Creating a document template. The AI prompt line sits above the editor.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template name** <!--f:modals/document_template/document_template_add.php#name--> <!--f:modals/document_template/document_template_edit.php#name--> | empty | Name in the pick list, up to 200 characters. |
| **Content** (editor) <!--f:modals/document_template/document_template_add.php#content--> <!--f:modals/document_template/document_template_edit.php#content--> | empty | The starting text of every document made from it. [Details](#document-template-content) |
| **Short summary** <!--f:modals/document_template/document_template_add.php#description--> <!--f:modals/document_template/document_template_edit.php#description--> | empty | One line shown under the name in the list. |
| **Search templates** <!--f:document_template.php#q--> | empty | Filters by name. |

The prompt box and **Generate with AI** fill the editor from a request such as "A network troubleshooting guide"; it uses the AI feature (Settings → AI); read the generated text before saving.

#### Document template content
- **What it affects:** the body copied into each new document. Pasted images are saved under the template; images you remove from the text are cleaned up on save.
- **Default:** empty.
- **Example:** a "New server build" checklist with headings and tables.
- **If set badly:** editing a template later does not change documents already made from it. Deleting a template removes its stored images.
- **See also:** [Files, structured documentation and sharing](../12b-files-structured-docs-and-sharing.md).

---

## Vendor templates

**Where:** Administration → Templates → People & assets → **Vendor templates**. **Permission:** Administrators only. **Turn on:** Show IT Documentation. A template is copied into a client's vendor list with "add from template".

![The New Vendor Template pop-up](../images/reference/portal-templates/06-new-vendor-template.png)

*Figure 10: New Vendor Template, with Details, Support and Notes tabs.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Vendor Name** <!--f:modals/vendor_template/vendor_template_add.php#name--> <!--f:modals/vendor_template/vendor_template_edit.php#name--> | empty | Required, up to 200 characters. |
| **Description** <!--f:modals/vendor_template/vendor_template_add.php#description--> <!--f:modals/vendor_template/vendor_template_edit.php#description--> | empty | What the vendor supplies. |
| **Account number** <!--f:modals/vendor_template/vendor_template_add.php#account_number--> <!--f:modals/vendor_template/vendor_template_edit.php#account_number--> | empty | Your account at the vendor; keep client-specific numbers on the client's own vendor record instead. |
| **Account manager** <!--f:modals/vendor_template/vendor_template_add.php#contact_name--> <!--f:modals/vendor_template/vendor_template_edit.php#contact_name--> | empty | Contact name. |
| **Phone country code** <!--f:modals/vendor_template/vendor_template_add.php#phone_country_code--> <!--f:modals/vendor_template/vendor_template_edit.php#phone_country_code--> | empty | Digits only. [Details](#phone-country-code-on-new-vendor-templates) |
| **Phone Number** <!--f:modals/vendor_template/vendor_template_add.php#phone--> <!--f:modals/vendor_template/vendor_template_edit.php#phone--> | empty | Digits only; other characters are removed. |
| **Extension** <!--f:modals/vendor_template/vendor_template_add.php#extension--> <!--f:modals/vendor_template/vendor_template_edit.php#extension--> | empty | Digits only. |
| **Support Hours** <!--f:modals/vendor_template/vendor_template_add.php#hours--> <!--f:modals/vendor_template/vendor_template_edit.php#hours--> | empty | Free text such as "24x7". |
| **Support Email** <!--f:modals/vendor_template/vendor_template_add.php#email--> <!--f:modals/vendor_template/vendor_template_edit.php#email--> | empty | Support address. |
| **Website** <!--f:modals/vendor_template/vendor_template_add.php#website--> <!--f:modals/vendor_template/vendor_template_edit.php#website--> | empty | Enter without `http(s)://`; a leading scheme is removed on save. |
| **Access Code or Pin** <!--f:modals/vendor_template/vendor_template_add.php#code--> <!--f:modals/vendor_template/vendor_template_edit.php#code--> | empty | Support PIN; stored as plain text, so use the vault for real secrets. |
| **SLA Response Time** <!--f:modals/vendor_template/vendor_template_add.php#sla--> <!--f:modals/vendor_template/vendor_template_edit.php#sla--> | empty | Free text such as "4 hours". |
| **Notes** <!--f:modals/vendor_template/vendor_template_add.php#notes--> <!--f:modals/vendor_template/vendor_template_edit.php#notes--> | empty | Free notes. |
| **Search** <!--f:vendor_template.php#q--> | empty | Filters the list. |
| **Update vendors globally** checkboxes, one per field: name, description, account number, contact, phone, hours, email, website, SLA, code, notes <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_name--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_description--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_account_number--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_contact_name--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_phone--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_hours--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_email--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_website--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_sla--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_code--> <!--f:modals/vendor_template/vendor_template_edit.php#global_update_vendor_notes--> | All unticked | Edit only. Push the ticked fields to every client vendor made from this template. [Details](#update-vendors-globally) |

#### Update vendors globally
- **What it affects:** client vendor records that were created from this template. When the master "update vendors" switch is on, each ticked field overwrites the same field on all of them. Phone covers country code, number and extension together.
- **Default:** nothing ticked, so a normal save changes only the template.
- **Example:** the vendor changed its support email. Edit the template, tick the master switch and **Support Email**, save; every client's copy gets the new address.
- **If set badly:** the overwrite replaces anything a technician typed on a client's own record, with no undo. Ticking the master switch with no field ticked builds an empty update; not verified what the page shows then, so tick at least one field.
- **See also:** [Files, structured documentation and sharing](../12b-files-structured-docs-and-sharing.md).

#### Phone country code on new vendor templates
- **What it affects:** the country code is read on the New form but the create handler does not store it (`admin/post/vendor_template.php`, the INSERT omits `vendor_template_phone_country_code`).
- **Default:** empty.
- **Example:** typing `44` on New and saving leaves the code blank; open Edit and save once to store it.
- **If set badly:** numbers show without the country code until you edit and save the template.
- **Note:** this looks like an app bug (create ignores the field, edit saves it). Cross-check with a test before relying on it.
- **See also:** [Files, structured documentation and sharing](../12b-files-structured-docs-and-sharing.md).

---

## License templates

**Where:** Administration → Templates → People & assets → **License templates**. **Permission:** Administrators only. **Turn on:** Show IT Documentation. A template is copied into a client's licenses with "add from template".

![The New License Template pop-up](../images/reference/portal-templates/08-new-license-template.png)

*Figure 11: New License Template.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Template Name** <!--f:modals/software_template/software_template_add.php#name--> <!--f:modals/software_template/software_template_edit.php#name--> | empty | Software name, required. |
| **Version** <!--f:modals/software_template/software_template_add.php#version--> <!--f:modals/software_template/software_template_edit.php#version--> | empty | Free text such as "2024". |
| **Description** <!--f:modals/software_template/software_template_add.php#description--> <!--f:modals/software_template/software_template_edit.php#description--> | empty | Short description. |
| **Type** <!--f:modals/software_template/software_template_add.php#type--> <!--f:modals/software_template/software_template_edit.php#type--> | none (must choose) | Required; list comes from your software categories. [Details](#license-type-and-type) |
| **License Type** <!--f:modals/software_template/software_template_add.php#license_type--> <!--f:modals/software_template/software_template_edit.php#license_type--> | none | One of Device, User, Site, Concurrent, Trial, Perpetual, Usage-based. |
| **Notes** <!--f:modals/software_template/software_template_add.php#notes--> <!--f:modals/software_template/software_template_edit.php#notes--> | empty | Free notes. |
| **Search** <!--f:software_template.php#q--> | empty | Filters the list. |

#### License Type and Type
- **What it affects:** the two choices copied onto each client license made from the template. **Type** lists active categories of kind "software type" from Administration → Tags & categories; **License Type** is a fixed list in the code.
- **Default:** none for both.
- **Example:** Type "Productivity", License Type "User".
- **If set badly:** if no software categories exist, the Type list is empty and the form cannot be saved. Add categories first.
- **See also:** [Files, structured documentation and sharing](../12b-files-structured-docs-and-sharing.md).

---

## Structured documentation types

**Where:** Administration → Templates → Documents & projects → **Structured documentation types**. **Permission:** Administrators only. **Turn on:** Show IT Documentation. A type is a field layout (Firewall, ISP Circuit) reused by every document of that type.

![Structured document types](../images/documentation/12-16-structured-doc-types.png)

*Figure 12: Types, with the number of fields and documents for each.*

### New type pop-up

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:modals/structured_doc_type/structured_doc_type_add.php#type_name--> | empty | Required, up to 100 characters. |
| **Icon** <!--f:modals/structured_doc_type/structured_doc_type_add.php#type_icon--> | `fa-file-alt` | A Font Awesome class such as `fa-shield-alt`. [Details](#icon) |

#### Icon
- **What it affects:** the icon next to the type in menus and lists.
- **Default:** `fa-file-alt`.
- **Example:** `fa-network-wired` for a network type.
- **If set badly:** the value must start with `fa-` followed by lowercase letters, digits or hyphens (up to 37 more characters). Anything else is replaced by `fa-file-alt`, with no error. A class that does not exist shows an empty space.
- **See also:** [Define a structured document type](../12b-files-structured-docs-and-sharing.md#define-a-structured-document-type-administrator).

### Field pop-up (New field and Edit field)

![The New Field pop-up of the Firewall type](../images/reference/portal-templates/09-new-structured-field.png)

*Figure 13: New Field. (1) Field Type. (2) Dropdown options.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Label** <!--f:modals/structured_doc_type/structured_doc_field_add.php#field_label--> <!--f:modals/structured_doc_type/structured_doc_field_edit.php#field_label--> | empty | Required, up to 150 characters. Changing it later is safe: values are stored under a separate key made from the first label. |
| **Field Type** <!--f:modals/structured_doc_type/structured_doc_field_add.php#field_kind--> | Text (single line) | Text, multi-line text, number, date, checkbox, dropdown, URL or password. Cannot be changed after creation. [Details](#field-type) |
| **Dropdown options** <!--f:modals/structured_doc_type/structured_doc_field_add.php#field_options--> <!--f:modals/structured_doc_type/structured_doc_field_edit.php#field_options--> | empty | Only for Dropdown fields: one per line, or comma-separated. [Details](#dropdown-options) |
| **Required** <!--f:modals/structured_doc_type/structured_doc_field_add.php#field_required--> <!--f:modals/structured_doc_type/structured_doc_field_edit.php#field_required--> | Unticked | Marks the field with a red star and makes the browser form insist on a value. [Details](#required-structured-field) |
| **Order** <!--f:modals/structured_doc_type/structured_doc_field_add.php#field_order--> <!--f:modals/structured_doc_type/structured_doc_field_edit.php#field_order--> | Next free number | Whole number; lower numbers appear first in the document form. |

#### Field Type
- **What it affects:** how the value is entered and stored. **Password (encrypted at rest)** is stored encrypted and each reveal is logged; it is lighter than the credential vault.
- **Default:** Text (single line).
- **Example:** "Admin password" as Password, "WAN IP" as Text, "Warranty ends" as Date.
- **If set badly:** the type cannot be edited once created, because existing documents already hold values in that shape. Archive the field and add a new one; archived fields are hidden but not deleted.
- **See also:** [Define a structured document type](../12b-files-structured-docs-and-sharing.md#define-a-structured-document-type-administrator).

#### Dropdown options
- **What it affects:** the choices shown in documents of this type.
- **Default:** none. The box matters only for Dropdown fields; on other types it is ignored.
- **Example:** `Active, Standby, Retired` gives three choices.
- **If set badly:** removing an option does not change documents that already hold it. Blank entries are dropped.
- **See also:** [Write a structured document](../12b-files-structured-docs-and-sharing.md#write-a-structured-document).

#### Required (structured field)
- **What it affects:** the form for new and edited documents of this type.
- **Default:** unticked (not required).
- **Example:** tick Required on "Firewall model" so the form will not submit without it.
- **If set badly:** the check is made by the browser form; no server-side check was found in `agent/post/structured_doc.php`, so imports or API calls may leave it empty. Password fields are blank-means-keep.
- **See also:** [Write a structured document](../12b-files-structured-docs-and-sharing.md#write-a-structured-document).
