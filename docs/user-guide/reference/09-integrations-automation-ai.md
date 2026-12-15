# Integrations, automation, webhooks, AI and Remote MCP: settings reference

This chapter lists every setting on the pages where RivetMSP talks to other systems and to AI: the **Integrations** hub (RMM, Comet backups, Sophos Central firewalls, UniFi), **Webhooks**, **Event rules**, **AI** (with its providers and models) and **Remote MCP**. Each page is a table of settings with the default and a one-line explanation. A few settings that can cost you data, money, security or a quiet outage have a detailed block under the table. There are no separate "chat settings": chat tools such as Slack, Teams, Discord and Telegram are webhook platforms, covered under [Webhooks](#webhooks).

**How to read this chapter.** A table row is the short answer. Where a row says **Details**, a block below the table gives what it affects, the default, an example and what goes wrong if it is set badly. Defaults come from the database schema and the code, not from what a blank form looks like. Rows marked "(extra)", or showing a field name in backticks without a marker, are settings the form builds with script, so they have no entry in the automatic field scan; they are still documented. All example values are made up; the demo cannot reach Comet, Sophos, UniFi, an AI service, a webhook receiver or an MCP client, so those behaviours are described from the code and marked **not verified live**.

**Permission for every page here:** administrators only (a role without admin access sees "Your role does not have admin access"). The task guides are [Integrations](../29-integrations.md), [Webhooks, event rules and the job queue](../30b-webhooks-event-rules-and-jobs.md), [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md) and [The API and the mobile app](../31-api-and-mobile.md).

---

## Integrations hub: RMM tab

**Where:** Administration → Settings → Connections & data → Integrations → **RMM**. **Permission:** administrator. **Turn on:** the **Enable RMM module** switch on this page (off in a new install).

![The Integrations hub, RMM tab, with the tab, the module switch and the stale-assets card marked](../images/reference/integrations/01-hub-rmm.png)

*Figure 1: Settings → Integrations → RMM. Example data. 1 = the tab row (RMM, Backups, Firewalls, UniFi, then links to Accounting and Pax8), 2 = the module switch, 3 = stale assets.*

The **Accounting** and **Pax8** tabs are links to their own pages and are covered in the billing chapter, not here. The cards below the module switch only appear once the module is on.

### Module and preferences

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable RMM module** <!--f:settings_integrations.php#config_module_enable_rmm--> | Off | Shows RMM features on asset and client pages and unlocks the cards below. Saved with **Save Module Settings**. [Details](#enable-rmm-module) |
| **Prefer Tactical RMM for Connect/Remote** <!--f:settings_integrations.php#config_rmm_prefer_tactical--> | On | When one device is tracked by both Tactical RMM and Level.io, the Connect button and status use Tactical. Turn off to show whichever integration synced most recently. |
| **Automatic Ticket Creation: Critical, Error, Warning, Info** (extra) | None ticked | A new RMM alert with a ticked severity opens a ticket by itself. Field `auto_ticket_severities[]`. [Details](#automatic-ticket-creation-severities) |

#### Enable RMM module
- **What it affects:** the RMM columns, the Connect button and every other card on this tab. Turning it off hides them; it does not delete integrations or linked assets.
- **Default:** Off (schema `config_module_enable_rmm` = 0).
- **Example:** you add a Tactical RMM server, tick the switch and Save. Assets that the sync matches then show a Connect button.
- **If set badly:** on with no integration added, the pages show RMM features with nothing behind them.
- **See also:** [Integrations](../29-integrations.md), [Endpoint agent chapter](08-endpoints-and-rmm-a.md).

#### Automatic ticket creation severities
- **What it affects:** how many tickets your technicians get from RMM alerts. Each ticked severity (Critical, Error, Warning, Info) turns a newly arrived alert of that severity into a ticket.
- **Default:** none ticked, so no ticket is made unless a technician presses **Create ticket** on an alert.
- **Example:** tick **Critical** and **Error**. A Critical disk alert opens a ticket; a Warning only appears as an alert.
- **If set badly:** ticking **Info** on a busy RMM floods the service desk. Start with Critical only.
- **See also:** the **Alert tickets** card below, [Integrations](../29-integrations.md).

### Alert tickets (extra settings, no field-scan entries)

These sit under **Automatic Ticket Creation** and decide what a ticket made from an RMM alert looks like.

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Category for tickets from alerts** (`default_category`) | No category | The ticket category given to tickets made from alerts. **Use the "Maintenance" category for alert tickets** creates that category if it is missing and picks it. |
| **Special cases** (`route_type[]`, `route_value[]`, `route_category[]`, `route_priority[]`) | None | Per-check, per-source or per-severity rules: **When** this alert matches, **Use category** and optional **Priority**. The most specific rule wins (check family, then source, then severity, then the default category). Each choice can be used once. Saving replaces the whole list. |
| **RMM tickets count toward SLA** (`config_rmm_alert_ticket_sla`) | Off | Whether new alert tickets start an SLA clock. Off: alert tickets are treated as maintenance work. |
| **Send email for RMM tickets** (`config_rmm_alert_ticket_email`) | Off | Whether a new alert ticket emails the client. Off by default so a noisy alert never mails a customer. A technician can change either switch on a single ticket. |
| **Preview (dry run)** / **Apply to existing tickets** | Not applied | Labels existing tickets that came from alerts as RMM tickets and turns their email off; SLA is untouched. Safe to repeat. Press **Preview** first: it shows how many tickets would change. |

### Add RMM integration (pop-up)

Opened with **Add Integration** (and the pencil icon to edit). **Test** and **Sync Now** buttons on each row check the connection and pull assets and alerts; a sync is limited to one per integration per minute.

![The Add RMM Integration pop-up](../images/integrations/04-rmm-add-dialog.png)

*Figure 2: Add RMM Integration (existing guide picture).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Provider Type** <!--f:settings_integrations.php#integration_type--> | Tactical RMM | **Tactical RMM**, **Level.io** or **Action1**. The labels of the next fields change with the type. A type cannot be mixed with another provider's keys. |
| **Integration Name** <!--f:settings_integrations.php#integration_name--> | Empty (required) | A label for lists and logs, for example "Primary Tactical RMM". |
| **API URL** <!--f:settings_integrations.php#integration_api_url--> | Empty (required) | Base address of the RMM API. Must be a valid **https** URL (the save is refused otherwise). A trailing slash is removed. [Details](#api-url-https-only) |
| **Allow a private (LAN) address for this integration** <!--f:settings_integrations.php#outbound_allow_private--> | Off | Under **API URL**. Off: a new or changed address must resolve to public hosts only. On: LAN and loopback addresses are accepted (an on-premises Tactical RMM), but never link-local or cloud-metadata ranges. One switch for the whole RMM kind, shared by all RMM integrations. The same switch appears under the Comet **Server URL** and the UniFi **Controller Host / IP** (one setting each). [Details](#allow-a-private-lan-address) |
| **Dashboard / Web URL** <!--f:settings_integrations.php#integration_web_url--> | Empty | The browser address used by the Connect button (Level.io: an optional organization slug). |
| **API Key** <!--f:settings_integrations.php#integration_api_key--> | Empty (required when new) | The key from the RMM (Action1: the **Client ID**). Stored encrypted; blank on edit keeps the saved key. |
| **Client Secret** <!--f:settings_integrations.php#integration_client_secret--> | Empty | Only shown for Action1 (and Sophos). Required for a new connection of those types; blank on edit keeps the saved secret. |
| **Enabled** <!--f:settings_integrations.php#integration_enabled--> | On | Off keeps the integration saved but stops syncing it. |

The first integration you add also becomes the default RMM integration.

#### API URL (https only)
- **What it affects:** every sync, test and Connect link for this integration.
- **Default:** none. The form accepts only `https://` addresses and strips a trailing `/`.
- **Example:** Tactical RMM v0.18 and newer: `https://api.example.com/api/v3` (older installs: `https://api.example.com`). Level.io: `https://api.level.io` (the `/v2` part is added for you).
- **If set badly:** a plain `http://` address is refused with "API URL must be a valid HTTPS URL". A wrong path saves fine but the **Test** button fails.
- **Note:** the demo's RMM row points at an `http://127.0.0.1` address because it was seeded directly. Typing that address into the form would be refused.

#### Allow a private (LAN) address
- **What it affects:** which hosts an administrator can point the server at: RMM integrations, the Comet server and UniFi controllers on this page, and (each with its own switch) AI providers, the backup S3 endpoint and the identity provider issuer.
- **Default:** Off. With it off the host of a new or changed address must resolve only to public addresses. Cloud-metadata, link-local (`169.254.0.0/16`, `fe80::/10`), this-network, multicast and reserved ranges, and IPv6 forms carrying them (NAT64, 6to4, Teredo, SIIT), are refused with the switch on or off.
- **Example:** your Tactical RMM is at `https://rmm.lan.example` on `10.0.0.5`. Tick the switch in the Add dialog and save; the address is accepted. Without it the save is refused with a message naming the address.
- **If set badly:** on without need widens what the server can be asked to reach; off blocks on-premises tools. The check runs when a value is **saved or tested**; a stored, unchanged address is not judged again, so existing LAN connections keep working after an update. It is stored when you save the form.
- **See also:** [Integrations](../29-integrations.md#allow-a-private-lan-address).

### Stale assets

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Retire assets whose RMM agent has been silent for** (switch) <!--f:settings_integrations.php#stale_asset_retire_enabled--> | Off | When on, an asset whose RMM links have all been silent for the number of days below is archived (status "Retired") and listed for review. Nothing is deleted. [Details](#retire-silent-assets) |
| **days** <!--f:settings_integrations.php#stale_asset_retire_days--> | 90 | Whole days of silence, from 7 to 3650 (values outside are clamped on save). |

#### Retire silent assets
- **What it affects:** the asset list, client asset counts and reports. A retired asset is archived, not deleted, and appears in a review queue on this card with **Restore** and **Confirm**.
- **Default:** Off, 90 days. A device that reports in again is restored automatically.
- **Example:** 60 days. A laptop that left the company two months ago is archived; you press **Confirm**. A laptop on holiday reports in on return and is restored.
- **If set badly:** a very short period (7 days) retires machines that are switched off over a holiday. The queue then needs cleaning. It runs from the scheduled jobs, so it does nothing while cron is off.
- **See also:** [Integrations](../29-integrations.md).

### Client mapping and sync log (no settings)

**Client mapping** lists RMM client names that match no RivetMSP client. Each row has a client picker with **Map**, **Ignore** and (for ignored names) **Ask again**. A name that matches a client exactly is used without asking. **Recent Sync Log** is read-only.

---

## Integrations hub: Backups tab (Comet)

**Where:** Administration → Settings → Connections & data → Integrations → **Backups**. **Permission:** administrator. **Turn on:** **Enable Comet Backup integration** in the **Comet Backup Module** card (off by default). That card has its own **Save Module Settings** button; the credentials form below it is dimmed until the integration is on.

![The Backups tab with the Comet form and the client mapping card](../images/reference/integrations/02-hub-backups.png)

*Figure 3: Settings → Integrations → Backups. Example data. The red "Cannot reach server" badge is expected: the demo has no Comet server.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable Comet Backup integration** <!--f:settings_integrations.php#config_comet_enabled--> | Off | In its own **Comet Backup Module** card with **Save Module Settings**. Turns on the Backups page, backup alerts, the cron poll and the webhook receiver; off switches all of these off and keeps the saved credentials and mappings. A badge shows **Connected** or **Cannot reach server** (with the error) after each page load. |
| **Server URL** <!--f:settings_integrations.php#config_comet_server_url--> | `http://10.1.0.35:8060` (a placeholder in the schema; replace it) | Address of your Comet Server. A new or changed address is judged when saved: a LAN address such as this placeholder needs **Allow a private (LAN) address for this integration** (the switch under the field, see [Details](#allow-a-private-lan-address)). |
| **Verify SSL certificate (https only)** <!--f:settings_integrations.php#config_comet_verify_ssl--> | On | Checks the Comet server's certificate when the address is https. [Details](#verify-ssl-comet) |
| **Admin Username** <!--f:settings_integrations.php#config_comet_admin_user--> | Empty | A Comet admin account RivetMSP signs in with. Use a dedicated account. |
| **Admin Password** <!--f:settings_integrations.php#config_comet_admin_pass--> | Empty | Stored encrypted. Blank on save keeps the saved password. |
| **TOTP Secret** <!--f:settings_integrations.php#config_comet_totp_secret--> | Empty | Base32 secret of the admin account's authenticator, so RivetMSP can generate the 2FA code. Stored encrypted; blank keeps the saved one. |
| **Webhook Secret** <!--f:settings_integrations.php#config_comet_webhook_secret--> | Empty | Shared secret Comet sends in the `X-Comet-Secret` header. Shown as plain text so you can copy it. [Details](#comet-webhook-secret) |
| **Auto-create tickets on backup failure** <!--f:settings_integrations.php#config_comet_auto_ticket--> | Off | One ticket per device when a backup job fails; it resolves by itself when the next job succeeds. |

**Save & Test Connection** saves everything, clears the cached Comet session and tests the login. The page also shows the webhook address to enter in Comet Server (Admin → Server Settings → Webhooks, event **Job Completed (4201)**, custom header **X-Comet-Secret**). **Not verified live.**

**Client to Comet user mapping** (extra, `comet_map[client_id]`): one picker per client listing the Comet usernames; **Not mapped** is the default. **Save Mappings** deletes all mappings and re-inserts the chosen ones. It only shows when Comet is enabled and reachable.

#### Verify SSL (Comet)
- **What it affects:** whether RivetMSP trusts the certificate of an `https://` Comet server. Has no effect for `http://`.
- **Default:** On.
- **Example:** a self-signed certificate on an internal Comet server fails with "Cannot reach server" until you install a proper certificate or turn this off.
- **If set badly:** off means a person on the network path could impersonate the backup server and see the admin password. Prefer a real certificate.

#### Comet webhook secret
- **What it affects:** whether anyone who finds the webhook address can post fake backup results.
- **Default:** empty, which **skips verification**.
- **Example:** set `long-random-string` here and the same value in Comet's custom header; only requests with the matching header are accepted.
- **If set badly:** blank means every request to `/comet_webhook.php` is trusted. Saving this form with the field blank also clears an existing secret (unlike the password and TOTP, it is not kept when blank).
- **See also:** [Integrations](../29-integrations.md).

---

## Integrations hub: Firewalls tab (Sophos Central)

**Where:** Administration → Settings → Connections & data → Integrations → **Firewalls**. **Permission:** administrator. **Turn on:** add a connection; there is no module switch.

![The Firewalls tab with the connection list and the firewall-to-client mapping](../images/reference/integrations/03-hub-firewalls.png)

*Figure 4: Settings → Integrations → Firewalls. Example data.*

**Add Connection** opens a pop-up that uses the same save handler as the RMM pop-up, so the same field names apply.

![The Add Sophos Central Connection pop-up](../images/reference/integrations/04-sophos-dialog.png)

*Figure 5: Add Sophos Central Connection.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Connection Name** (`integration_name`, see the RMM pop-up) | Empty (required) | A label such as "Sophos Central Firewalls". |
| **API Entry Point** (`integration_api_url`) | `https://api.central.sophos.com` | The fixed Sophos Central endpoint. Leave it. Must be https. |
| **Client ID** (`integration_api_key`) | Empty (required when new) | From Sophos Central → Global Settings → API Credentials. Single-tenant credentials only. Stored encrypted. |
| **Client Secret** (`integration_client_secret`) | Empty (required when new) | Stored encrypted. Blank on edit keeps the saved one. |
| **Default Client** <!--f:settings_integrations.php#integration_default_client_id--> | None | Newly synced firewalls are assigned to this client automatically. Override per device in the mapping table. |
| **Enabled** (`integration_enabled`) | On | Off stops syncing this connection. |

**Firewall to client mapping** (extra, `fw_client_map[asset_id]`): one client picker per firewall asset. **Not assigned** clears the client. **Save Mappings** writes them. Only active (non-archived) clients are accepted. **Not verified live** (no Sophos Central in the sandbox).

---

## Integrations hub: UniFi tab

**Where:** Administration → Settings → Connections & data → Integrations → **UniFi**. **Permission:** administrator. **Turn on:** **Enable UniFi module** on this page (off by default).

![The UniFi tab: module switch, controllers, sync log and site-to-client mappings](../images/reference/integrations/05-hub-unifi.png)

*Figure 6: Settings → Integrations → UniFi. Example data.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enable UniFi module** <!--f:settings_integrations.php#config_module_enable_unifi--> | Off | Syncs UniFi access points and switches to Assets, Wi-Fi SSIDs to Credentials and networks to Networks. Sites are matched to clients by name (ignoring case). |

**Add Controller** opens the connection pop-up:

![The Add UniFi Connection pop-up](../images/reference/integrations/06-unifi-dialog.png)

*Figure 7: Add UniFi Connection. Choose Local Controller or Cloud Site Manager first.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Connection Type** (`integration_type`, hidden) | Local Controller | **Local** (a UDM, Cloud Key or other UniFi OS device) or **Cloud Site Manager** (`api.ui.com`, all sites in your account). Cloud fixes host `api.ui.com`, port 443 and certificate checking on. |
| **Name** (shared `integration_name`) | Empty (required) | Label such as "Main Office UniFi". |
| **Controller Host / IP** <!--f:settings_integrations.php#integration_host--> | Empty (required for Local) | Host name or IP of the UniFi OS device. A controller on your LAN needs **Allow a private (LAN) address for this integration** (shown under the field for Local Controller; see [Details](#allow-a-private-lan-address)); a new or changed host is judged when saved. |
| **Port** <!--f:settings_integrations.php#integration_port--> | 443 | 1 to 65535 (clamped). |
| **Verify SSL certificate** <!--f:settings_integrations.php#integration_verify_ssl--> | Off in the form | Check the controller's certificate. [Details](#verify-ssl-unifi) |
| **API Key** (shared `integration_api_key`) | Empty (required when new) | Created in UniFi OS → Settings → Control Plane → Integrations → API Key. Stored encrypted; blank on edit keeps it. |
| **Enabled** (shared `integration_enabled`) | On | Off stops syncing. |

**Site to client mappings** (extra, `site_map[id]`): for each UniFi site, **Auto (match by name)** (default), a chosen client, or **Skip (don't sync)**. **Refresh** re-reads the site list; **Save All Mappings** saves every row. Not verified live.

#### Verify SSL (UniFi)
- **What it affects:** whether the sync accepts the controller's certificate.
- **Default:** the new-connection form leaves it **off** (UniFi OS devices ship with a self-signed certificate). The stored column default is on, so an edited row shows whatever was saved.
- **Example:** a UDM with the factory certificate needs this off. With a certificate from your own CA, turn it on.
- **If set badly:** off on a controller reached over the internet allows interception of the API key. Keep it on for anything that is not on your local network.

---

## Webhooks

**Where:** Administration → Settings → Connections & data → **Webhooks** (list), **Add Webhook** (four-step wizard), a webhook's name (edit page with tabs **Connection**, **Events**, **Payload & advanced**, **Deliveries**). **Permission:** administrator. **Turn on:** nothing; a webhook does nothing until you add one.

![The Webhooks list](../images/integrations/21-webhooks-list.png)

*Figure 8: Settings → Webhooks (existing guide picture, example data).*

Webhooks are built by a shared wizard, so most fields are not in the automatic field scan. Only the **Enabled** switch and the **Internal network access** list are. The rest are listed here from the code (`admin/includes/webhook_form_lib.php`).

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Enabled** (new webhook) <!--f:webhook_new.php#webhook_enabled--> | On | "Start sending as soon as it is created." Untick on the review step to create it paused. |
| **Enabled** (edit page header) <!--f:webhook_edit.php#webhook_enabled--> | As saved | The switch at the top of the edit page, same as the **On** switch in the list. Off stops delivery without deleting. A **Duplicate** is always created Off. |
| **Platform** (`webhook_destination`) | Chosen in step 1 | One of 24 presets: n8n, Node-RED, Activepieces, Windmill, Huginn, Zapier, Pipedream, IFTTT, Home Assistant, Apprise, ntfy, Gotify, Discord, Mattermost, Rocket.Chat, Slack, Microsoft Teams, Matrix (hookshot and client API), Telegram, Generic JSON, Generic form, Custom template. It fixes the body format and method. |
| **Name** (`webhook_name`) | Empty (required) | Up to 200 characters, shown in lists and the audit log. Control characters are removed. |
| **Endpoint URL** (`webhook_url`) | Empty (required) | Where events are sent. Stored encrypted and never shown again; blank on edit keeps the saved one. https only unless you tick the box below. [Details](#endpoint-url-and-plain-http) |
| **Allow plain http:// for this destination** (`webhook_allow_http`) | Off | Lets this one webhook use `http://`. Audit-logged on every change. Not offered for chat platforms. |
| **Platform fields** (`extra[...]`) | Platform specific | Huginn: user id, agent id, agent secret. Apprise: configuration key, optional tag. ntfy: topic, priority 1 to 5, tags. Telegram: bot token, chat id. Matrix client API: room id. Slack-style chat: optional display name. Each is one line of at most 300 characters. |
| **Authentication** (`webhook_auth_mode`) | Platform default (mostly "None, rely on our signature") | What the receiver expects: **None**, **Bearer token** (`auth_token`), **Basic** (`auth_username`, `auth_password`) or **Custom header** (`auth_header_name`, `auth_header_value`). Only the modes the platform allows are offered. Host, Content-Length, Content-Type, Connection and our own `X-Rivet-*` and `*-Signature` headers cannot be used as a custom header. |
| **Signing secret** (`webhook_secret`) | Generated for you | HMAC-SHA256 key for the signature headers. Required when the receiver verifies our signature. Stored encrypted; **Generate new** replaces it on save, so update the receiver too. [Details](#signing-secret) |
| **HTTP method** (`webhook_method`) | Preset (POST; PUT for Matrix client) | Only **Custom template** offers a choice. |
| **Body template** and **encoding** (`webhook_template`, `webhook_template_encoding`) | Empty; JSON | Custom template only. Up to 8 KB with `{{placeholders}}` and filters (`default`, `upper`, `lower`, `trim`, `truncate`, `json`). Encodings: **JSON body**, **Plain text body**, **Form-encoded body**. No loops or conditions. |
| **Events** (`webhook_events[]`) | None chosen (at least one required) | Single events (`ticket.created`), groups saved as patterns (`ticket.*`), or **All events** (`*`). Quick picks: Recommended, All events, Tickets, Critical only, SLA problems, Security & sign-in, Approvals, Workflows & lifecycle, Backups & system. Up to 2000 characters stored, so pick whole groups for a long list. |

![A webhook's Payload and advanced tab](../images/reference/integrations/08-webhook-edit-advanced.png)

*Figure 9: Edit webhook, **Payload & advanced** tab. The signing secret shows "Saved. Leave blank to keep it."; the payload preview uses sample data and sends nothing.*

### Internal network access

![The Internal network access card](../images/reference/integrations/09-webhook-networks.png)

*Figure 10: Allowed internal networks, below the webhook list.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Allowed internal networks (one per line, CIDR)** <!--f:settings_webhooks.php#webhook_allowed_networks--> | Empty (public addresses only) | Private ranges that webhooks and event-rule webhooks may call. Only 10/8, 172.16/12, 192.168/16, 100.64/10 and fc00::/7 can be listed; loopback, link-local and cloud-metadata addresses never can. Up to 500 characters in total. [Details](#allowed-internal-networks) |

#### Endpoint URL and plain http
- **What it affects:** whether event data and its signature travel encrypted.
- **Default:** https required. Redirects are never followed and certificates are always verified.
- **Example:** a Node-RED box on your LAN at `http://192.168.1.20:1880/rivet` needs both the plain-http box and `192.168.1.0/24` in the allowed networks.
- **If set badly:** the host must also resolve to an allowed address: a made-up name shows "This host name could not be resolved". A kept stored address is not checked again, but un-ticking the http box on a stored `http://` address is refused.
- **See also:** [Webhooks](../30b-webhooks-event-rules-and-jobs.md).

#### Signing secret
- **What it affects:** the receiver's ability to prove a message came from RivetMSP: `X-Rivet-Signature-V2` is `t=<time>,v1=<HMAC-SHA256 of "<time>.<body>">`. The older `X-RivetMSP-Signature` and `X-ITFlow-Signature` carry a body-only HMAC.
- **Default:** a new secret is generated in the wizard; copy it into the receiver straight away (it is not shown again).
- **Example:** n8n checks the header with the Code-node snippet on the **Guides** page.
- **If set badly:** replacing the secret without updating the receiver makes every later delivery fail verification there. If the receiver verifies our signature, saving with no secret is refused.

#### Allowed internal networks
- **What it affects:** which internal addresses webhooks and event-rule "Send a webhook" actions may reach (a guard against server-side request forgery).
- **Default:** empty: only public addresses.
- **Example:** `192.168.1.0/24` lets a LAN automation server receive events. **Use this server's network** fills in the range the server is on.
- **If set badly:** a range that is too wide (a whole /8 you do not own) exposes internal services to anything an admin can aim a webhook at. Too-wide or invalid entries are rejected with the reason; fix and save again.
- **See also:** [Webhooks](../30b-webhooks-event-rules-and-jobs.md).

---

## Event rules

**Where:** Administration → Settings → Access & communication → **Event rules** (list, **Recipes**, **New rule**). **Permission:** administrator. **Turn on:** nothing; rules run in the background through the job queue, so scheduled jobs must run.

![The rule editor opened from a recipe](../images/integrations/29-event-rule-editor.png)

*Figure 11: The event rule editor (existing guide picture). Nothing is saved until Save rule.*

![A new rule with Send a webhook chosen](../images/reference/integrations/10-event-rule-new.png)

*Figure 12: A new rule, with the **Then** step set to **Send a webhook**.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Name** <!--f:event_rules.php#rule_name--> | Empty (required) | Up to 200 characters. Shown in the list, history and audit trail. |
| **When** (`trigger_event`, extra) | None (required) | The event that starts the rule: a catalog event or any audit event this server has recorded. |
| **If** conditions (`cond_field[]`, `cond_value[]`, extra) | None (runs for every event) | Exact "is" comparisons; all must match; a field can be used once; field up to 100 characters, value up to 200. |
| **Then: action** <!--f:event_rules.php#action_type--> | None (required) | **Create a ticket** (`create_ticket`), **Send a webhook** (`send_webhook`) or **Notify technicians** (`notify_user`). |
| **Ticket subject** <!--f:event_rules.php#cfg_subject--> | Empty (required) | Up to 500 characters. `{placeholders}` from the event are filled in, unknown ones become blank. |
| **Ticket details** <!--f:event_rules.php#cfg_details--> | Empty | Optional, up to 5000 characters, same placeholders. |
| **Priority** <!--f:event_rules.php#cfg_priority--> | Low | **Low**, **Medium** or **High**. Fixed in the rule; event data cannot change it. [Details](#rule-ticket-priority-and-client) |
| **Client (optional)** <!--f:event_rules.php#cfg_client_id--> | No client | Client for the new ticket. Fixed in the rule. |
| **Webhook URL** <!--f:event_rules.php#cfg_url--> | Empty (required) | Address that receives the whole event as signed JSON. http or https, up to 500 characters, vetted by the same address policy as webhooks. [Details](#rule-webhook-url-and-secret) |
| **Signing secret (optional)** <!--f:event_rules.php#cfg_secret--> | Empty | Up to 200 characters. When set, each request carries an HMAC-SHA256 signature. |
| **Notification message** <!--f:event_rules.php#cfg_message--> | Empty (required) | Up to 1000 characters, shown in the notifications of every active technician. It cannot target one person. |
| **Rule is on** <!--f:event_rules.php#is_enabled--> | On | A rule that is off keeps its settings but never runs. |

#### Rule ticket priority and client
- **What it affects:** every ticket this rule opens.
- **Default:** Low, no client. A value outside Low, Medium, High is saved as Low.
- **Example:** "Ticket when onboarding starts": priority Medium, client left empty; the ticket is assigned by the normal ticket rules.
- **If set badly:** the recipes that watch sign-in failures open one ticket per failure, because rules cannot count repeats. Use **Test** (a dry run that creates nothing) before turning such a rule on.

#### Rule webhook URL and secret
- **What it affects:** where the event leaves RivetMSP.
- **Default:** none. The URL is never filled in from event data.
- **Example:** `https://hooks.example.com/rivet` with a secret; the receiver verifies the signature.
- **If set badly:** an address outside the policy is refused with "This address is not allowed (allowed: public addresses only ...)". Add internal ranges under Webhooks. Unlike the webhook wizard, the rule's secret is typed in a password box and saved as typed; **not verified** whether it is encrypted at rest (it is stored in the rule's configuration).
- **See also:** [Webhooks, event rules and the job queue](../30b-webhooks-event-rules-and-jobs.md).

---

## AI

**Where:** Administration → Settings → Connections & data → **AI**. Providers and models: Administration → **Tags & Categories** → **AI providers** (the **AI Model** list opens from there). **Permission:** administrator. **Turn on:** **AI Features** on the AI page, plus one provider and one General model.

![The AI settings page](../images/integrations/41-ai-settings.png)

*Figure 13: Settings → AI (existing guide picture).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **AI Features** <!--f:settings_ai.php#config_ai_enable--> | Enabled | Company-wide switch for the ticket summary, drafted replies, the reword tool, document-template help and the two ticket-automation notes. Disabled hides the buttons. With no provider and model nothing happens even when Enabled. [Details](#ai-features) |
| **Max Input Characters** <!--f:settings_ai.php#config_ai_max_input_chars--> | 12000 | Each message sent to the provider is cut to this many characters. Range 1000 to 100000 (clamped on save), step 500. [Details](#max-input-characters) |
| **Request Timeout (seconds)** <!--f:settings_ai.php#config_ai_timeout_seconds--> | 25 | How long to wait for the provider. Range 5 to 300 (clamped). The connection phase gives up after at most 10 seconds. Raise it for a slow self-hosted model. |

#### AI Features
- **What it affects:** whether ticket and document text can leave RivetMSP for the AI provider.
- **Default:** Enabled in the schema (`config_ai_enable` = 1). It does nothing until a provider and a General model exist.
- **Example:** your contracts forbid sending client text to a third party: set **Disabled**.
- **If set badly:** left Enabled with a provider you are not allowed to use, ticket text is sent to it. The database also has a per-client AI opt-out flag that the AI functions honour, but no screen sets it in this release.
- **See also:** [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md).

#### Max input characters
- **What it affects:** how much of a long ticket is summarised, and the cost per call.
- **Default:** 12000. The value is a character cap per message, not per request.
- **Example:** a 40,000-character ticket thread is cut to 12,000 characters before sending, so the summary covers only the start of the text.
- **If set badly:** too low gives summaries of half a ticket; very high raises provider cost and may exceed the model's context window.

### AI providers (add and edit pop-ups)

![The Add Provider pop-up](../images/integrations/43-ai-provider-add.png)

*Figure 14: Add Provider (existing guide picture).*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Provider Name** (edit) / name (add) <!--f:modals/ai/ai_provider_add.php#provider--> <!--f:modals/ai/ai_provider_edit.php#provider--> | Empty (required) | A label, for example "OpenAI". |
| **URL** <!--f:modals/ai/ai_provider_add.php#url--> <!--f:modals/ai/ai_provider_edit.php#url--> | Empty (required) | Base address of an OpenAI-compatible service, for example `https://api.openai.com/v1`. RivetMSP appends `/chat/completions`. Self-hosted services work. [Details](#provider-url-and-api-key) |
| **Allow a private (LAN) address for this integration** <!--f:modals/ai/ai_provider_add.php#outbound_allow_private--> <!--f:modals/ai/ai_provider_edit.php#outbound_allow_private--> | Off | Under **URL**. Off: a new or changed URL must resolve to public hosts only. On: a model server on your LAN is accepted; link-local and cloud-metadata addresses never are. One switch for all AI providers. Checked when the URL is saved; an unchanged stored URL is not judged again. [Details](#allow-a-private-lan-address) |
| **API Key** <!--f:modals/ai/ai_provider_add.php#api_key--> <!--f:modals/ai/ai_provider_edit.php#api_key--> | Empty | Sent as a bearer token. Stored encrypted. On edit, blank keeps the saved key; the key is never shown again. The add form shows it as plain text while you type. |

Deleting a provider from the list is a one-click link with a confirmation; check its models first.

#### Provider URL and API key
- **What it affects:** every AI call and where the text goes.
- **Default:** none.
- **Example:** `https://llm.example.com/v1` (example host). Do not include `/chat/completions`.
- **Private servers:** a self-hosted model server on `10.x.x.x` or another LAN address is refused on a new or changed URL until **Allow a private (LAN) address for this integration** is ticked.
- **If set badly:** a wrong address makes the technician see "AI request failed". An API key that is wrong gives the provider's own error text. Treat the key like a password and rotate it if someone leaves. Provider calls were **not verified live**.

### AI models (add and edit pop-ups)

![The Add AI Model pop-up](../images/reference/integrations/07-ai-model-dialog.png)

*Figure 15: Add AI Model.*

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Provider** <!--f:modals/ai/ai_model_add.php#provider--> <!--f:modals/ai/ai_model_edit.php#provider--> | None (required) | Which provider serves this model. |
| **Model Name** <!--f:modals/ai/ai_model_add.php#model--> <!--f:modals/ai/ai_model_edit.php#model--> | Empty (required) | The model name your service expects, for example `gpt-4o-mini`. |
| **Use Case** <!--f:modals/ai/ai_model_add.php#use_case--> <!--f:modals/ai/ai_model_edit.php#use_case--> | General | **General**, **Tickets**, **Documentation** or **Reply Draft**. Only one model per use case is allowed. [Details](#use-case-and-prompt) |
| **Model prompt** <!--f:modals/ai/ai_model_add.php#prompt--> <!--f:modals/ai/ai_model_edit.php#prompt--> | Empty | A system prompt. In this release only the **Reword Text** tool reads it, from the General model. |

#### Use case and prompt
- **What it affects:** which model answers which feature. A feature asks for its use case and falls back to **General**.
- **Default:** General. Today features ask for **Reply Draft** (drafted replies) or **General** (everything else); **Tickets** and **Documentation** are accepted but nothing asks for them yet.
- **Example:** one General model is enough. Add a Reply Draft model only if you want a different model for drafted replies.
- **If set badly:** no General model gives "No AI model configured for use case". Saving a second model for the same use case is refused, naming the model that holds it. An empty General prompt gives the reword tool no instructions.
- **See also:** [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md).

---

## Remote MCP

**Where:** Administration → Settings → Connections & data → **Remote MCP** (experimental). **Permission:** administrator; approving what an AI proposes is a technician task under Service Desk → AI actions. **Turn on:** **Turn on Remote MCP** plus a sign-in method.

![The Remote MCP settings page](../images/integrations/45-mcp-settings.png)

*Figure 16: Settings → Remote MCP (existing guide picture; the address is the demo's).*

The page shows the cards in this order: the on switch and **Address to give your MCP client**, **Built-in sign-in**, **Write actions**, **Active connections**, **Client ID Metadata Documents**, **Registered apps**, **Health checks**, **People who tried to connect**, **Linked agents**, **Recent activity** and **Setup help**. It needs the database update to have been run, or it says so.

### Connection and sign-in

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Turn on Remote MCP** <!--f:settings_mcp.php#mcp_enabled--> | Off | The master switch. With built-in sign-in off it also needs an issuer and audience. **Save and run checks** saves and runs the health checks. [Details](#turn-on-remote-mcp) |
| **Issuer URL** <!--f:settings_mcp.php#mcp_issuer--> | Empty | For your own identity provider only: an `https://` address copied exactly, including any trailing slash. Read-only when set by the server environment (`RIVETMSP_MCP_ISSUER`). Not used while built-in sign-in is on, and in this release the MCP server accepts only its built-in sign-in. |
| **Audience** <!--f:settings_mcp.php#mcp_audience--> | Empty | For your own identity provider only: the audience or client ID it puts in tokens. No spaces, up to 255 characters. Same note as the issuer (`RIVETMSP_MCP_AUDIENCE`). |
| **Use built-in sign-in** <!--f:settings_mcp.php#mcp_oauth_builtin--> | Off | RivetMSP acts as its own OAuth server: the person signs in as usual and approves a connection. Needs **Turn on Remote MCP** too. |
| **Let MCP apps register themselves** <!--f:settings_mcp.php#mcp_oauth_registration--> | **On until you save it off** | Lets any app create its own entry. Turning it off stops only new registrations; existing apps keep working. [Details](#self-registration-of-apps) |

#### Turn on Remote MCP
- **What it affects:** whether `/mcp` answers at all. When on, an AI tool can read tickets, assets, contacts and knowledge-base articles with the connected person's own permissions. Nothing touches credentials, invoices, billing or users, and nothing is deleted.
- **Default:** Off (`config_module_enable_mcp` = 0). The badge shows **Off**, **Needs setup**, **On (built-in sign-in)** or **Update needed**.
- **Example:** tick **Turn on Remote MCP** and **Save**; tick **Use built-in sign-in** and **Save** in its own card. The two cards save separately.
- **If set badly:** without a web-server rule that sends `/mcp` and `/.well-known/oauth-authorization-server` to the MCP script nothing answers (see **Setup help**). Not verified with a real MCP client.
- **See also:** [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md).

#### Self-registration of apps
- **What it affects:** who can create an app entry that a person can later approve.
- **Default:** the stored default is **on**. The page text calls Off "recommended"; if nobody ever saved the card the box shows ticked.
- **Example:** switch it off, then add Claude with **Trust Claude (claude.ai)** or add the app yourself.
- **If set badly:** left on, any website can register an app (limits: 10 successful registrations per address per hour). A person still has to approve a connection, but consent screens can then name an app you did not add.

### Write actions (approval required)

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Let MCP apps propose changes** <!--f:settings_mcp.php#mcp_write_enabled--> | Off | Lets an app queue a reply, internal note, status, priority or assignee change, or a new ticket. Nothing changes until a technician approves it under **Service Desk → AI actions**. An app also needs the `mcp:write` scope. [Details](#write-actions-and-self-approval) |
| **Allow the person who queued a proposal to approve it themselves** <!--f:settings_mcp.php#mcp_write_self_approve--> | Off | With it off, a second technician must approve. |
| **Proposals expire after (hours)** <!--f:settings_mcp.php#mcp_write_expiry_hours--> | 24 | Whole hours, 1 to 168 (anything else is refused with a message). A person can have at most 25 proposals waiting. |

#### Write actions and self-approval
- **What it affects:** whether an AI assistant can cause any change in the service desk.
- **Default:** both Off, 24 hours.
- **Example:** write actions On, self-approval Off: Claude drafts a public reply; a technician other than the requester reads it and clicks **Approve and apply**. The change is made with the approver's permissions and logged.
- **If set badly:** self-approval On lets one person (or their AI) queue and approve in one step, removing the second pair of eyes. A short expiry makes proposals lapse overnight.
- **See also:** [Service desk and tickets](../05-service-desk-tickets.md).

### Client ID metadata documents and apps

| Setting | Default | What it does, and when to change it |
|---|---|---|
| **Client ID Metadata Documents mode** <!--f:settings_mcp.php#cimd_mode--> | Off | How an app can identify itself by a web address: **Off** (apps register or you add them), **Only the hosts listed below**, or **Any https website**. **Trust Claude (claude.ai)** sets the mode to hosts and adds `claude.ai`. [Details](#metadata-document-mode) |
| **Host to trust** <!--f:settings_mcp.php#cimd_host--> | Empty | A host name such as `example.com` (no `https://`, no path, up to 100 characters; a port is allowed). **Add host** adds it, the cross removes it. The list is limited to about 250 characters in total. |
| **Name** <!--f:settings_mcp.php#client_name--> | Empty (required) | Name of an app you add by hand (up to 100 characters, plain text). |
| **Return addresses (one per line)** <!--f:settings_mcp.php#redirect_uris--> | Empty (required) | 1 to 5 addresses the app uses to come back: `https`, or `http` only for localhost, 127.0.0.1 or [::1], with no `#` part. Must match exactly. |
| **Client ID (optional)** (`client_id`, extra) | Generated (`rvtc_...`) | 8 to 64 letters, digits, dots, dashes or underscores. Must be unused. |
| **End N active connection(s)** (checkbox before Delete) <!--f:settings_mcp.php#confirm_active_connections--> | Unticked | Needed to delete an app that still has live connections; they all stop at once. **Disable** keeps the app but blocks it. |
| **Agent to link** <!--f:settings_mcp.php#user_id--> | None (required) | In **People who tried to connect**: pick the technician to tie a signed-in person to, then **Link**. **Dismiss** removes the row; **Unlink** (in Linked agents) stops that person's MCP access. |

#### Metadata document mode
- **What it affects:** who can appear as an app without you adding them.
- **Default:** Off.
- **Example:** **Trust Claude (claude.ai)**: hosts mode with one host.
- **If set badly:** **Any https website** lets anyone on the internet create an app entry here; prefer the listed hosts.
- **See also:** [AI features and the remote MCP server](../30c-ai-and-remote-mcp.md).

Fixed limits (not settings): an access token lives 15 minutes and is renewed by a 30-day refresh token; a consent lasts at most 180 days; **Revoke** on Active connections ends one at once.

---

## What is not on these pages

- The **Accounting** and **Pax8** tabs of the hub open their own pages (billing chapter).
- The built-in **Endpoint agent** and MeshCentral settings are in the endpoints chapter.
- API keys and the mobile app are in [The API and the mobile app](../31-api-and-mobile.md).

## Notes for the maintainers (found while writing)

- **Note:** the AI model **Use Case** list offers four values, but the code only asks for **Reply Draft** and **General**.
- **Note:** **Let MCP apps register themselves** is on by default in the code, while the page recommends Off.
- **Note:** the UniFi pop-up starts with **Verify SSL certificate** off, but the table default is on.
- **Note:** an RMM **API URL** that is not https is refused on save, so the seeded demo row could not be re-saved as it stands.
