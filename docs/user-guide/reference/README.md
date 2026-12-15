# RivetMSP settings reference

Every setting in the RivetMSP administration area, one line each, with a longer entry for the settings that matter or can cause trouble. The task guides explain how to do things; this reference answers "what does this setting do, and should I change it?".

## How to read an entry

- **Brief row:** every setting has one: its name as shown on screen, its default, and what it does and when to change it.
- **Detailed block:** settings that affect security, data, mail, money, SLA clocks, updates or integrations also get a block with what it affects, the default, an example and what goes wrong if it is set badly.
- **Notes** flag behaviour that is surprising, and **not verified** marks things that need an outside service the demo does not have.
- Screenshots show the settings page once; the task guides show the workflows.

## Chapters

| Chapter | Settings | Detailed blocks | What it covers |
|---|---|---|---|
| [General, appearance, modules and custom fields: settings reference](01-general-and-appearance.md) | 58 | 17 | This chapter lists every setting on the pages where an administrator describes the company, picks the look of the app, chooses defaults, switches feature modules on or off, and adds custom links, cust |
| [Mail, notifications and templates: settings reference](02-mail-and-notifications.md) | 76 | 13 | This chapter lists every setting that controls how RivetMSP **sends** mail (SMTP and the From addresses), **reads** mail (mailboxes and the mail-intake limits), what the **ticket e-mails say** (templa |
| [Tickets, SLA, catalog and request settings: settings reference](03-tickets-and-service-desk.md) | 158 | 13 | This chapter lists every setting that shapes the service desk in RivetMSP: the ticket defaults, ticket statuses, labor types, automation rules, SLA policies, business-hours calendars, holidays, ticket |
| [Users, roles, sign-in security, compliance and audit: settings reference](04-users-roles-and-security.md) | 83 | 20 | This chapter lists every setting on the pages where administrators manage people and protection in RivetMSP: **Users**, **Roles**, **Security**, **Compliance**, **Compliance status**, **Identity provi |
| [Portal, onboarding and document templates: settings reference](05-portal-and-templates.md) | 101 | 18 | This chapter lists every setting for the client portal's look, the Knowledge Base switch, the project number prefix, and the reusable templates under Administration → Templates: client workflows, onbo |
| [Endpoints, RMM and device integrations: settings reference](08-endpoints-and-rmm-a.md) | 43 | 13 | This chapter lists every setting on **Administration → Settings → Connections & data → Endpoint agent** (the built-in RMM module and its agent) and on the **Remote access (MeshCentral) setup** wizard. |
| [Endpoints, RMM and device integrations: settings reference (part 2)](08-endpoints-and-rmm-b.md) | 50 | 12 | Part 2 of the Endpoint agent settings reference: the **Inventory and logs**, **Patching**, **Software deployment**, **Hypervisors** and **Security and policy** tabs of Administration → Settings → Conn |
| [Integrations, automation, webhooks, AI and Remote MCP: settings reference](09-integrations-automation-ai.md) | 71 | 21 | This chapter lists every setting on the pages where RivetMSP talks to other systems and to AI: the **Integrations** hub (RMM, Comet backups, Sophos Central firewalls, UniFi), **Webhooks**, **Event rul |
| [Backups, updates, jobs and server maintenance: settings reference](10-operations-and-maintenance.md) | 47 | 11 | This chapter lists every setting on the Maintenance pages that keep RivetMSP safe and running: **Backups** (schedule, passphrase, remote storage, recovery alerts, restore drill, sync watcher), **Sched |
| [Billing, quotes, contracts, payments, payroll and accounting: settings reference](11-billing-contracts-and-payments.md) | 116 | 20 | This chapter lists every setting behind RivetMSP's money features: invoice and quote numbering, taxes, payment methods and Stripe, contract templates, payroll, the QuickBooks/Xero connection and Pax8. |

## Worked example: staged agent updates

The release **Rollout %** is a fixed per-device bucket, so a pilot ring at 10% leaves most test devices outside the rollout. See [Agent updates and rings](08-endpoints-and-rmm-a.md#agent-updates-and-rings-ring-eligibility-and-rollout) in the endpoints chapter.

## Keeping the reference complete

`python3 docs/user-guide/tools/check-reference.py` lists every settings field found in `admin/` that is not documented here. Settings that need no entry are listed with a reason in [coverage-exclusions.txt](coverage-exclusions.txt).
