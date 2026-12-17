# Webhooks and event rules

## In one minute

Whenever something happens in RivetMSP (a ticket is created, a sign-in fails, a credential is revealed), the system announces it as an event with a name such as `ticket.created`. Two things can listen. A **webhook** sends the event to another system over the internet. An **event rule** reacts inside RivetMSP: it opens a ticket, notifies your technicians or calls a web address.

Neither runs while you are waiting. Each match is put in a job queue and a background worker does it a moment later, so a slow or broken receiver never slows the screen that caused the event. A webhook that fails is attempted up to five times in total (the first try and four retries). An event rule that fails is attempted up to three times.

Both are protected: a webhook can only reach public internet addresses (plus internal networks you list on purpose), every webhook is signed so the receiver can prove it came from your install (a rule that sends a web address is signed only if you enter a secret), and no one can use them to probe your internal network. Other outbound features (integrations, AI providers, backup storage, the sign-in provider) have their own, different checks: see [Outbound requests: which ones are guarded](#outbound-requests-which-ones-are-guarded).

## How it works

![A flow chart of an event: it is queued for matching webhooks and rules, a worker runs the jobs, the address is checked again, the body is signed and sent, and failures are retried](diagrams/d19-webhooks-and-event-rules.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 1, 2, 18 | includes/event_bus.php, function rivetEmitEvent; src/Core/CoreBridge.php, auditListener and NO_FANOUT_PREFIXES |
| 3 | includes/event_bus.php (webhooks loop, JobQueue enqueue 'webhook.deliver', max attempts 5); src/Core/Adapter/Webhooks/WebhooksTableSubscriptions.php, function matches |
| 4 | includes/event_bus.php (AutomationRuleEvaluator, enqueue 'automation.action', max attempts 3); vendor RivetCore Automation AutomationRuleEvaluator, function conditionsMatch |
| 5, 6 | includes/event_bus.php, functions rivetProcessJobsAfterResponse, rivetRunJobWorker; cron/cron.php; cron/integration_worker.php |
| 7 | includes/event_bus.php, functions rivetWebhookDispatcher and rivetWebhookUrlPolicy; vendor RivetCore Webhooks UrlPolicy and WebhookDispatcher |
| 8 | vendor RivetCore Webhooks WebhookDispatcher, functions sendOne, signatureV2 and curlOptions |
| 10, 11 | vendor RivetCore Webhooks WebhookDispatcher (logAttempt into webhook_deliveries) |
| 12, 13 | vendor RivetCore Jobs JobQueue (BACKOFF_MINUTES, markFailed, dead_letter); includes/event_bus.php, rivetRegisterJobHandlers |
| 14 to 17, 19 | includes/event_bus.php, functions rivetAutomationActionHandlers (send_webhook checks the HTTP code) and rivetRunAutomationRule |

</details>

### The same flow as text

1. **RivetMSP:** Something happens: a ticket is created, a sign-in fails, an audit event is logged → go to step 2.
2. **RivetMSP:** Is the event name well formed (lower-case letters, digits, dot, underscore, 1 to 150 characters)? → yes: go to step 3; no: go to step 18.
3. **RivetMSP:** Queue one delivery job per switched-on webhook whose event list matches (up to 5 tries) → go to step 4.
4. **RivetMSP:** Queue one action job per switched-on rule whose event and conditions all match (up to 3 tries) → go to step 5.
5. **Database:** Job queue (stored data) → go to step 6.
6. **Cron:** A worker runs due jobs: right after the page responds, and from cron → webhook job: go to step 7; rule job: go to step 14.
7. **RivetMSP:** Webhook address checked again: https unless this destination allows http, public addresses plus your listed networks only (security check) → no: go to step 12; yes: go to step 8.
8. **RivetMSP:** Sign the body with the signing secret and send: 10 second timeout, no redirects, TLS verified → go to step 9.
9. **Receiver:** Your receiver checks the signature and answers (outside service) → go to step 10.
10. **RivetMSP:** Did it answer with a 2xx code? → yes: go to step 11; no: go to step 12.
11. **RivetMSP:** Delivered; the attempt is recorded under Deliveries
12. **RivetMSP:** Try again after 1, 5, 30 and 120 minutes → 5th try failed: go to step 13.
13. **RivetMSP:** After the last try the job is set aside as failed for good; retry it by hand
14. **RivetMSP:** Which action does the rule have: create a ticket, notify technicians or send a webhook? → send a webhook: go to step 15; ticket or notify: go to step 17; ticket or notify fails: go to step 19.
15. **RivetMSP:** Rule webhook address checked again: must resolve to a public address (or a listed network) (security check) → no: go to step 19; yes: go to step 16.
16. **RivetMSP:** Send the request: did the receiver answer 2xx (no timeout or error)? → yes: go to step 17; no: go to step 19.
17. **RivetMSP:** Action done; a rule-fired record (ok) is written to the audit log and never triggers rules
18. **RivetMSP:** Ignored: nothing is queued and the action carries on
19. **RivetMSP:** Rule action failed: a rule-fired record (failed) is written for each attempt; tried up to 3 times with the same waits, then set aside

## Details

### Webhooks

- **Event list.** A webhook stores the events it wants: exact names, patterns such as `ticket.*`, or `*` for all. Names may use lower-case letters, digits, dots and underscores, up to 150 characters.
- **Nearly every audit event is also an event.** Audit events (sign-in failures, credential reveals, settings changes) feed the same stream, so they can be subscribed to or used in a rule. The exceptions are the money-related prefixes `payroll.`, `account.`, `account_transfer.`, `stripe.`, `accounting.` and `payment_provider.`: they are recorded in the audit log but never sent to webhooks or event rules, even for a `*` subscription.
- **Body.** By default `{"event": "...", "timestamp": "...", "data": {...}}`, in UTC. Platform presets (Slack, Discord, ntfy and others) change the format and method (POST or PUT). The body stays byte-identical across retries so a receiver can discard duplicates.
- **Signing.** The body is signed with HMAC-SHA256 using the webhook's signing secret. Each request carries:

| Header | Value |
|---|---|
| `X-Rivet-Timestamp` | Unix time of this attempt |
| `X-Rivet-Signature-V2` | `t=<timestamp>,v1=<HMAC of "<timestamp>.<body>">`. Verify this one and reject old timestamps |
| `X-RivetMSP-Signature` and `X-ITFlow-Signature` | `sha256=<HMAC of the body>`. Older form, kept for existing receivers |
| `X-RivetMSP-Event` and `X-ITFlow-Event` | The event name |

- **Sending.** 10-second timeout (5 seconds to connect), no redirects followed, TLS certificates always verified, only http and https spoken. The connection is pinned to the addresses that were checked a moment earlier, so a DNS answer that changes in between cannot send it inward.
- **Address rules.** https only, unless that one destination has **Allow plain http://** ticked. The host must resolve only to public addresses. Loopback, link-local (including cloud metadata addresses) and other reserved ranges are never allowed. Private ranges you list under **Internal network access** are allowed (not loopback, link-local or metadata). The check runs again on every attempt, not only when the webhook was saved.
- **Retries.** A reply outside 2xx, a timeout or a refused address fails the attempt. A webhook delivery gets 5 attempts, waiting 1, 5, 30 and 120 minutes between them; then it is dead-lettered (**Failed for good** on **Job queue**) and stays until someone retries it. A webhook that was deleted or switched off after the event was queued is not retried: its job goes straight to **Failed for good** on **Job queue** with the error "The webhook endpoint no longer exists or is disabled", and no delivery row is written. Every attempt is recorded under **Deliveries** (HTTP code, duration, the start of the answer).
- **When jobs run.** After the page that caused the event has answered (not on the command line), and from cron: the main cron makes a bounded pass every five minutes, and a separate worker script (`integration_worker.php`) can run every minute. Without cron, only the first attempt is reliable; retries wait for cron.
- **Fallback.** If the job queue is unavailable, a webhook event is written to the older `webhook_queue` table. A matching event rule instead runs immediately inside the request, once, with no retries.

### Event rules

A rule reads **When** (an event), **If** (conditions) and **Then** (one action).

- **Conditions.** Each is an exact match of a field to a value as text. All conditions must match. A field the event does not carry never matches. There is no "any of" and no grouping.
- **Actions.** **Create a ticket**, **Notify technicians** (a message to the technicians who may see that client when the event names one) or **Send a webhook**.
- **Tries.** An action job gets 3 attempts, with the same waits as above. After the address check, a rule that sends a webhook sends the request; a non-2xx answer, a timeout or an exception fails the attempt. A failed create-ticket or notify action also fails the job. A rule that was deleted or switched off after queueing is skipped as done.
- **Matching.** Conditions use dotted field names such as `ticket.priority`; a bare name works only when exactly one nested field ends in that name. A rule matches the event name exactly (no `ticket.*` patterns, unlike webhooks). Rules need the `core.automation.enabled` module flag; if it is off they do nothing and show no error. Users can mute the **Automation** in-app category, so **Notify technicians** may create no visible notification for them.
- **Loop protection.** The record that a rule fired (`automation.rule_fired`, action `ok` or `failed`, one per attempt) is written straight to the audit table without going through the event stream, so a rule can never trigger rules. Events that did not match leave no trace.
- **Dry run.** **Test** evaluates the conditions and shows what would happen; it creates and sends nothing.
- **Sending from a rule is simpler than a webhook.** The rule's web address is checked against the same public-address policy when the rule is saved and again when it runs, the connection is pinned and the timeout is 10 seconds. But: it accepts `http://` addresses with no per-address opt-in; its body `data` is the flattened rule context, not the original event payload, so it differs from a webhook body; it sends only the older `X-RivetMSP-Signature` (and `X-ITFlow-Signature`) headers, only when a signing secret is set, and no `X-Rivet-Signature-V2` timestamp header; and its attempts are not listed under a webhook's **Deliveries** (the audit log shows a rule-fired record). Prefer a webhook when the receiver needs replay protection.
- **Secret storage.** This edition opens the rule store without the settings vault, so a rule's signing secret is saved as entered in the rule's settings. Webhook addresses and secrets, in contrast, are stored encrypted. Not verified by inspecting a live database; read from the code.

### Event catalog and the event picker

**In one minute.** The event catalog is the built-in list of event names RivetMSP knows about. Each entry has a name such as `ticket.created`, a short label, a one-line description, a severity and the list of data fields the event carries. You meet the catalog in the **event picker**, the search box where you choose the event for an event rule (one event) or for a webhook (several events). When you pick an event for a rule, the editor shows its fields, and each field can be used in a condition or inserted into a message.

**Details.**

- **Groups.** In this beta (DB 2.6.151) the catalog lists 162 events in 15 groups: Tickets (6), SLA & escalations (2), Approvals & service catalog (2), Workflows & lifecycle (16), Problems, changes & knowledge (7), Assets & network (3), Endpoint agent (RMM) (47), Clients & contacts (3), Billing & invoices (4), Security & sign-in (9), Audit & compliance (11), Backups & system (6), Automation & jobs (6), Integrations (3) and Training (37). The counts change between versions; the picker always shows the current list.
- **Search.** Type part of a name, label, tag or description (for example `ticket`, `login`, `backup`). Every word you type must match. Name matches rank above label matches, then tags, then descriptions.
- **Severity.** Each event is marked `info`, `warning` or `critical`. This is a hint for you; it does not change what the event does.
- **Planned events.** 17 events are marked **planned**: they are reserved in the catalog but this install does not emit them yet, so a rule on one will not fire until it does. The rule editor shows a warning when you pick one.
- **Other events seen on this server.** Event names that the server has recorded in its audit trail but the catalog does not list are added under a separate group of that name (the server considers the first 400 recorded event names, alphabetically; those already in the catalog are hidden in the browser, so fewer than 400 may show, and on a server with more than 400 distinct names the later ones never appear; the record that a rule fired is left out). They carry the generic audit fields `summary`, `action`, `entity_type` and `entity_id`.
- **Security alerts and document templates.** Four events were added to the catalog. In **Endpoint agent (RMM)**: `rmm.security.alert_opened` (a high or critical security finding, or a security provider connection that is down or degraded, raised an alert; once per condition; severity `warning`) with the fields `kind` (`finding` or `provider`), `provider` (the security provider id), `severity` (`warning` or `error`), `alert_id` (the alert id), `dedupe_key` (a stable key for the condition) and `title` (the finding title or provider message, never a secret); and `rmm.security.alert_resolved` (the finding was resolved or ignored, or the provider is healthy again; severity `info`) with `kind`, `provider`, `alert_id` and `dedupe_key`. In **Audit & compliance**: `document.template_published` (a version of a document template was published and the previous published version was archived) and `document.template_archived` (a document template, or one of its versions, was archived), both with the four audit fields. The security alert events are raised by RivetCore's security alerter, which runs with the **Provider connections and findings** (`security_providers`) switch under **Settings > Endpoint agent**. Not verified: whether this edition's scheduled jobs run that alerter and whether the document template events are emitted here; this edition's own code contains no call to either, and the catalog lists them without the **planned** mark.
- **Fields.** Ticket and SLA events carry the ticket fields (`ticket_id`, `ticket_number`, `ticket_subject`, `ticket_priority`, `ticket_status`, `client_id`, `client_name`, `contact_id`, `contact_name`, `assigned_to_user_id`, `assigned_to_user_name`). Endpoint agent events carry `device_id`, `asset_id`, `client_id`, `hostname` and `occurred_at`, plus fields of their own. Most other events carry the four audit fields.
- **Webhooks only: wildcards.** The webhook picker also accepts patterns such as `ticket.*` or `*` (all events, including ones added later). A rule matches one exact event name; it has no patterns.
- **Who can read it.** The catalog list itself is static information that any signed-in user's browser can fetch (the picker loads it once per page). Choosing events and saving rules needs an administrator.
- **Settings.** The picker is part of the **Event rules** editor ([Settings reference: Event rules](../reference/09-integrations-automation-ai.md#event-rules)) and of the **Webhooks** wizard ([Settings reference: Webhooks](../reference/09-integrations-automation-ai.md#webhooks)). Task page: [Create an event rule](../30b-webhooks-event-rules-and-jobs.md#create-an-event-rule) and [Choose an event with the event picker](../30b-webhooks-event-rules-and-jobs.md#choose-an-event-with-the-event-picker).

### The rule dry run

**In one minute.** A dry run answers "what would this rule do?" without doing it. You pick an event (made-up sample data, a recent ticket or a recently recorded event), and RivetMSP tells you whether each condition matches and describes the action in words. It never creates a ticket, sends a request or notifies anyone, so it is safe to use before you turn a rule on.

**How it works.**

![Flow chart of a rule dry run: permission check, choose a sample or recent event, compare the conditions, describe the action, check the webhook address, show the result](diagrams/rule-dry-run.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | admin/event_rules_tools.php, top of file (admin, POST and CSRF checks) |
| 4 | admin/event_rules_tools.php, closure formRule |
| 4, 7 | admin/event_rules_tools.php, formRule (422 event or action missing, 404 rule gone, 409 table missing) and action test (404 "That event is no longer available") |
| 5, 6 | admin/event_rules_tools.php, action recent (fills the drop-down); includes/event_rules_lib.php, functions eventRulesRecentEvents and eventRulesContext (re-reads the chosen ticket or audit row) |
| 8 | includes/event_rules_lib.php, function eventRulesContext |
| 9 | src/Automation/RuleDryRun.php, function evaluate |
| 10 | src/Automation/RuleDryRun.php, function render; js/event_rules.js, function renderTest (shown only on a match) |
| 11 | admin/event_rules_tools.php, action test (url_allowed) |
| 12 | js/event_rules.js, functions openTest (runs on open and on changing the source) and renderTest |

</details>

### The same flow as text

1. **You:** Press Test, Check against a recent event, or Save and test → go to step 2.
2. **RivetMSP:** Are you an administrator, is it a POST, is the CSRF token valid? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with an error message; nothing is evaluated
4. **RivetMSP:** Take the rule from the form (even unsaved) or from the saved rule → go to step 5; rule or event gone: go to step 7.
5. **You:** Which event do you check against? → sample: go to step 8; recent: go to step 6.
6. **Database:** Read the chosen ticket or recorded event (the drop-down lists the latest 8) (stored data) → go to step 8; record deleted: go to step 7.
7. **RivetMSP:** Event or rule no longer exists: error message, nothing evaluated
8. **RivetMSP:** Build the event data: sample values or the chosen real event → go to step 9.
9. **RivetMSP:** Compare each condition as text; a field the event lacks never matches → go to step 10.
10. **RivetMSP:** When the conditions match: fill the {placeholders} and describe what the action would do → go to step 11.
11. **RivetMSP:** When the conditions match, Send a webhook only: is the address allowed by the network rule? (security check) → yes or not a webhook: go to step 12; no: shown as blocked: go to step 12.
12. **You:** See matched or not; when matched, would run, the action text and the address verdict; the event data used

**Details.**

- **Failures.** A missing event or action gives an error (422), a rule or event that no longer exists gives "That rule no longer exists" or "That event is no longer available. Pick another one." (404), and a missing rules table gives "Run the database update first" (409). Nothing is evaluated.
- **Where.** **Test** on a rule in the list, **Check against a recent event** under **If** in the editor, and **Save and test**, which saves first and then tests.
- **Sources.** **Sample event**: fixed example values (for ticket and SLA events a sample ticket, for other events a sample audit record). **Recent tickets**: the 8 newest tickets that are not archived, shown as a ticket event (for ticket-shaped events). **Recent recorded events**: the 8 newest audit records with that event name (for other events).
- **Matching.** The same rule as a live run: all conditions must hold, a field the event lacks never matches, and values are compared as text. The placeholders in the action text are filled with the same function a live run uses.
- **What you see.** The rule in one sentence, the event used, each condition with expected and actual value, **Would run** or **Would not run**, and, when the conditions match, the filled-in ticket subject, message or web address host, and the event data used (the first 40 fields, each cut at 160 characters).
- **Webhook address.** For **Send a webhook**, when the conditions match, the result says whether the address passes the network rule. A blocked address means a real run would fail.
- **Switched-off rule.** If the rule is off, the result says so: it would not run for a real event until you turn it on.
- **Limits.** A dry run does not test the receiving system, signing, retries or the job queue. It only evaluates conditions and describes the action.
- **Related settings.** [Settings reference: Event rules](../reference/09-integrations-automation-ai.md#event-rules). Task page: [Test a rule with a dry run](../30b-webhooks-event-rules-and-jobs.md#test-a-rule-with-a-dry-run).

### Settings and limits

| Item | Value | Where |
|---|---|---|
| Delivery attempts per webhook event | 5 (1, 5, 30, 120 minutes apart) | Fixed |
| Attempts per rule action | 3 | Fixed |
| Request timeout | 10 seconds | Fixed |
| Rule webhook answer read | at most 64 KiB, then dropped | Fixed |
| Internal networks webhooks may reach | none | **Internal network access** on the Webhooks page ([reference](../reference/09-integrations-automation-ai.md#internal-network-access)) |
| Plain http for one destination | off | **Allow plain http://** ([reference](../reference/09-integrations-automation-ai.md#endpoint-url-and-plain-http)) |
| Signing secret | generated for you | [reference](../reference/09-integrations-automation-ai.md#signing-secret) |
| Rule webhook URL and secret | none | [reference](../reference/09-integrations-automation-ai.md#rule-webhook-url-and-secret) |
| `RIVETMSP_WEBHOOK_ALLOW_PRIVATE=1` | off | Server environment variable; for test rigs that receive on a local address. It lifts the address-range test for all webhooks and rule webhooks. It is not reachable from the screen. Do not set it on a production server |

Only administrators can use these screens (Administration → **Settings** → **Webhooks**, **Event rules** and **Job queue**). Step-by-step setup is on [Webhooks, event rules and the job queue](../30b-webhooks-event-rules-and-jobs.md).

Redis is not needed for webhooks or rules.

### What can go wrong

| Symptom | Likely cause |
|---|---|
| Deliveries stay pending | No cron or worker is running; retries wait for it |
| "endpoint URL not allowed" in a delivery | The address is not public, or its host name resolves to a private address you have not listed |
| "plain http endpoint not allowed" | The destination starts with `http://` and **Allow plain http://** is not ticked |
| The receiver rejects the signature | It verifies the wrong secret, or the body was changed by a proxy. Verify the exact bytes received |
| A job under **Failed for good** | All attempts failed. Fix the receiver, then click **Retry** |
| A rule never fires | The event name differs, or a condition compares a field the event does not carry |

## Outbound requests: which ones are guarded

RivetMSP makes many requests to other servers. This section says which of them go through the address guard and which do not. The guard is a set of checks that refuse a destination that is private, internal or dangerous, so that nobody can use RivetMSP to reach your internal network or a cloud provider's metadata service (SSRF, server-side request forgery).

### In one minute

An address you type into an integration form is an instruction to the RivetMSP server to connect there. If that were unchecked, a person with access to the form could point it at an internal service. So there are four kinds of outbound request. First, webhooks and event-rule webhooks: checked on every delivery, as described above. Second, addresses in the RMM, Comet, UniFi, AI provider, backup storage and sign-in provider (OpenID Connect) forms: checked when you save them (backup storage also when you test it), and they must be public unless you tick that integration's **Allow a private (LAN) address** switch. Only the sign-in provider is checked again, in full, when it is used; backup storage has its bucket-prefixed host checked again at every upload. Third, a few features that only ever contact addresses chosen by the code (Microsoft Intune and Graph, Microsoft mail sign-in, accounting and partner services, the agent update download). Fourth, the mail servers you configure: no address check was found for them in the code. This is a gap worth knowing about: a mail host is not vetted, so only administrators should be able to edit mail settings. Other helpers that connect later (for example Tactical RMM, Comet and AI clients) were not exhaustively checked either.

Cloud metadata, link-local, multicast and reserved addresses are refused in the second group with the LAN switch on or off.

### How it works

![A flow chart of an address typed into an integration form: unchanged addresses are kept, a new one is refused if it ends with a dot, is malformed or does not resolve, is not public (unless the LAN switch is on) or is a never-allowed address, and only the sign-in provider (and the bucket host of backup storage) is checked again when used](diagrams/d19b-outbound-address-guards.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2 | includes/net_guards.php, function rivetOutboundUrlProblem (stored value compared with rivetOutboundNormalizeUrl); admin/post/identity_provider.php passes no stored value, so it is never exempt |
| 3 | includes/net_guards.php, function rivetOutboundHostHasTrailingDot |
| 4 | includes/net_guards.php, functions rivetOutboundUrlProblem and rivetOutboundAllowPrivate; vendor RivetCore Webhooks UrlPolicy, method vet |
| 5 | includes/net_guards.php, functions rivetOutboundIpNeverAllowed and rivetOutboundIpCandidates |
| 6, 7 | admin/post/settings_rmm.php, settings_comet.php, settings_unifi.php, ai_provider.php, backup.php, identity_provider.php (callers); rivetOutboundSavePostedToggle |
| 9 | includes/oidc_portal.php (rivetOutboundFetchTarget, CURLOPT_RESOLVE pin, no redirects); includes/net_guards.php, rivetOutboundFetchTarget and rivetOutboundIsLoopback |
| 10 | includes/class_unifi.php, includes/class_level_rmm.php (redirects off), includes/comet.php, includes/class_tactical_rmm.php, includes/ai_functions.php (no call to the guard functions) |

</details>

### The same flow as text

1. **You:** Type or change an address (RMM, Comet, UniFi, AI, backup storage, sign-in provider) and save (backup storage: or test) → go to step 2.
2. **RivetMSP:** Same as the address already stored? → yes (not for the sign-in provider): go to step 6; no: go to step 3.
3. **RivetMSP:** Does the host name end with a dot? (security check) → yes: go to step 7; no: go to step 4.
4. **RivetMSP:** Is the address well formed (https only for RMM, UniFi, sign-in provider), does it resolve, and are all its addresses public (switch off) or anything except the never-allowed ranges (switch on)? (security check) → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Is any address link-local, cloud metadata, multicast or reserved (sign-in provider: also this server's loopback)? Never allowed, switch or not (security check) → yes: go to step 7; no: go to step 6.
6. **RivetMSP:** Address and switch are saved → go to step 8.
7. **RivetMSP:** Refused with a fixed message; nothing is saved (sign-in provider: only when the provider is switched on; when it is saved as off, the settings are saved with a warning)
8. **RivetMSP:** Later, a request to this address: is it the sign-in provider (or a backup upload)? → yes: go to step 9; no: go to step 10.
9. **RivetMSP:** Sign-in provider: check the address again, refuse this server's own loopback, connect only to the checked addresses. Backup upload: only the bucket-prefixed host is checked again, no pinning (security check) → go to step 11.
10. **RivetMSP:** Connect to the stored address as is; the save-time check is not repeated → go to step 11.
11. **Other server:** The integration's server answers (outside service)

### Details

**Webhooks and rule webhooks are the strictest.** They are checked on every attempt, the connection is pinned to the checked addresses, and the administrator's **Internal network access** list can allow chosen internal networks. The other guarded features have no such list: they use a per-integration LAN switch instead (see below). Details are in the Webhooks section above.

**Which outbound requests are guarded.**

| Feature | Address comes from | Guard | When |
|---|---|---|---|
| Webhooks, event-rule webhooks | Webhook and rule forms | Public addresses plus your listed networks; connection pinned | Save, and every delivery |
| RMM integrations (all kinds share one switch) | **API URL**; https only | Public unless the LAN switch is on | Save |
| Comet backup server | **Server URL**; a missing scheme is read as http (only the copy that is checked gets the scheme; the saved text stays as typed); plain http to a public host is accepted | Same, own switch | Save |
| UniFi local controller | **Controller Host / IP** and port; https only. The UniFi cloud connection uses a fixed host and is not checked | Same, own switch | Save |
| AI providers | **URL**; plain http to a public host is accepted | Same, one switch for all providers | Save |
| Backup storage (S3) | Endpoint URL (plain http to a public host is accepted); also the bucket name host (`<bucket>.<endpoint host>`) when virtual-hosted addressing is used | Same, own switch | Save and Test Connection; the bucket host again at every upload |
| Sign-in provider (OpenID Connect) | **Issuer**; https only | Same, own switch; this server's own loopback is never allowed; no stored value is exempt | Save (refused only when the provider is on; saved as off with a failing issuer, the settings are saved with a warning), and every sign-in fetch with the connection pinned |
| Remote MCP client metadata | Address supplied by the connecting app | Public addresses only, no admin list; https only; pinned; 5 second limit | Every fetch |
| RMM external metric store | Settings page | Same policy as webhooks (the code comment says https only, no redirects, pinned) | Save and use |
| Password breach check (only the first 5 characters of a hash leave the server) | Fixed host | Vetted and pinned; no redirects | Every call |
| Website certificate check on a client domain | The domain name | Must resolve only to public addresses; the connection goes to the checked address | Every check |
| Agent update download | Fixed list of GitHub hosts | Own list: https, port 443 only, no IP addresses, no credentials in the address; each redirect is checked again (up to 4) | Every request |
| Microsoft Intune and Graph | Fixed Microsoft addresses; the address cannot be changed from a screen (only test environment variables override it) | Not needed | Not applicable |
| Microsoft mail sign-in (OAuth) | Fixed Microsoft address; the directory (tenant) id you enter is placed, encoded, in the path | Not needed | Not applicable |
| Accounting, partner and push-message services (Xero, QuickBooks, Pax8, Sophos Central, push messages) | Fixed addresses in the code | Not needed | Not applicable |
| Mail servers (IMAP, SMTP) | Host typed in the mail settings | No call to the guard was found (not verified for every helper) | None |

Not in the table: the RMM **web URL** (the browser dashboard link) is only checked for shape, not by the outbound guard. The website certificate check connects to the checked address without verifying the certificate chain, so self-signed certificates can be read.

**The LAN switch.** Each integration has **Allow a private (LAN) address for this integration**, off by default ([reference](../reference/09-integrations-automation-ai.md#allow-a-private-lan-address), task page [Integrations](../29-integrations.md#allow-a-private-lan-address)). With it off, a host must resolve only to public addresses; if any one of its addresses is not public, it is refused. With it on, the public-address test is skipped, so any address passes except the never-allowed ranges: link-local (including `169.254.169.254`), this-network, multicast and reserved ranges, and the metadata endpoints of other clouds, are still refused. A host that does not resolve, has odd characters (percent-encoding, non-ASCII), is a bare number such as `2130706433`, or carries a user name or password in the address is refused either way (with the switch on, with the message "must be a valid http(s) address that resolves"). For the sign-in provider this server's own loopback is also refused at save time. The switch is saved only after the address passes. An address that differs from the stored one only by upper or lower case or a trailing slash counts as unchanged and is not checked again. IPv6 forms that carry an IPv4 address (mapped, NAT64, 6to4, Teredo and others) are judged by the IPv4 they carry. The switch is stored in the platform settings, one per integration (RMM, Comet, UniFi, AI providers, backup storage, sign-in provider). Backup storage and the sign-in provider forms have their own copy ([backup reference](../reference/10-operations-and-maintenance.md#backups-remote-storage-s3-compatible), [sign-in provider reference](../reference/04-users-roles-and-security.md#identity-provider)).

**Limits you should know.**
- For RMM, Comet, UniFi, AI providers and backup storage, the check runs when a value is saved (add or edit); for backup storage also on Test Connection. The Test buttons for RMM and UniFi run against the already stored address and are not re-checked. A stored value that is unchanged is not judged again, so a LAN address that worked before an upgrade keeps working. The code does not repeat the check or pin the connection when these features connect later; for those, only the stored address protects you. One exception: for backup storage the bucket-prefixed host (virtual-hosted addressing) is checked again at every upload, including cron uploads, and the upload is refused if it fails; the endpoint itself is not re-checked and no connection is pinned. Because of that, a hostile DNS answer that changes after the save is not caught for them. Not verified: whether the underlying HTTP libraries add their own limits.
- Redirects: the UniFi, Level and sign-in provider calls turn redirects off in the code, so a vetted host cannot forward the request and its API key elsewhere. Not verified for the other integrations.
- The sign-in provider is stricter: its stored address is never exempt, and it is checked again with the connection pinned every time sign-in fetches it. If the address no longer passes, the sign-in page reports "The identity provider address is not allowed."
- Messages shown after a failed test are fixed sentences, never the text the remote server or the HTTP library returned, so a crafted address cannot be used to read content from an internal service.
- `RIVETMSP_WEBHOOK_ALLOW_PRIVATE=1` also lifts the public-address test for the Remote MCP client metadata fetch (test rigs only). It does not change the LAN switches of the integrations above. Do not set it on a production server.

**Who can change it.** Only administrators see the integration, AI, backup and sign-in provider forms. Turning a LAN switch on widens what the server can be asked to reach: do it only for a tool that really lives on your network.

**What goes wrong.**

| Symptom | Likely cause |
|---|---|
| "That address is not allowed: it must be a public host. For a server on your own network, turn on "Allow a private (LAN) address" for this integration first." | The address is private and the integration's switch is off. Tick the switch and save again |
| "That address is not allowed: the host name must not end with a dot." | Remove the trailing dot from the host name |
| "link-local, multicast, reserved and cloud metadata addresses can never be used" | The address is in a never-allowed range. The switch cannot change this |
| "The bucket address (<bucket>.<endpoint host>) must resolve to a public host too" | Backup storage uses virtual-hosted addressing; turn on **Path style** or use a public endpoint |
| "That address cannot be checked right now." | The check could not be evaluated; it fails closed. The needed libraries were not loaded; this is a server fault to report to the operator |
| "The identity provider address is not allowed." on the sign-in page | The provider's address fails the check at sign-in time (for example a private address with the switch off) |

## Related guides

- [Webhooks, event rules and the job queue](../30b-webhooks-event-rules-and-jobs.md): the screens, step by step.
- [Settings reference: Webhooks](../reference/09-integrations-automation-ai.md#webhooks) and [Event rules](../reference/09-integrations-automation-ai.md#event-rules)
- [API sign-in and rate limits](07-api-authentication-and-rate-limits.md)
- [Remote MCP](08-remote-mcp.md)
- [Integrations](../29-integrations.md#allow-a-private-lan-address): the LAN switch on each integration form.
- [System settings and maintenance](../36-system-settings-maintenance.md): cron and Redis.
