# Wazuh tab and Security connections

Each client brings its own Wazuh manager, and RivetMSP needs to know where it is and how to sign in to it. Two pages deal with that: the **Wazuh** tab in the **Security** menu shows the state of a client's connection, read-only; **Security connections** in Administration is where an administrator creates, tests, changes and removes it. It was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find them** | **Wazuh tab:** sidebar → **Security** → tab **Wazuh** (`/agent/security_wazuh.php`). **Security connections:** **Administration** → **Settings** → **Endpoint agent** → tab **Security module** → button **Security connections (Wazuh)** (`/admin/settings_security_connections.php`). |
| **Who can use them** | The **Wazuh** tab: a technician whose role has the permission module **RMM** (`module_rmm`) at **Read** or higher and who may view devices; each client needs the Security ability `security.view`. **Security connections:** administrators only. A technician who opens it directly is refused. |
| **Turn them on** | An administrator switches on the RMM module, then on the **Security module** tab the switches **Security**, **Provider connections and findings** and **Wazuh**. With one of them off, both pages show a notice that names the switch. See the [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no Wazuh manager behind its connection, so **Test connection** and the live data were read from the code and not tried. See [Limits in this release](#limits-in-this-release).

## What it's for

- Connect one client at a time to that client's own Wazuh manager, starting with a pilot client.
- Keep the passwords out of sight: they are stored sealed and cannot be read back.
- Let technicians see, without administrator rights, whether a client is connected and to which manager.

## At a glance

| | |
|---|---|
| **One connection per client** | Each client has at most one Wazuh connection. A **Client** list at the top of both pages chooses whose connection you look at. |
| **What a connection holds** | The Manager API address and account, optionally the Indexer, an optional dashboard address for links, an optional pinned CA certificate, and the internal networks the manager may live in. |
| **Secrets** | The Manager API password and the Indexer password are write-only. The form shows **Set. Leave empty to keep it.** instead of the value. |
| **Who changes what** | Administrators change a connection. Only a **super administrator** can change **Internal networks**. |
| **The Wazuh tab changes nothing** | It shows the manager address, the API user and whether the connection is enabled. |

## See the connection (Wazuh tab)

1. Click **Security** in the sidebar, then the tab **Wazuh**.
2. Choose a client in the **Client** list. The page reloads at once. With only one client visible the list is replaced by the client's name. The page opens on the first client, by name, that has an enabled connection; if there is none, on the first client.
3. Read the card **Connection for** the client.

![The Wazuh tab for a connected client: client list, manager address and API user, and the button Edit in Administration](images/endpoints/28d-02-wazuh-tab.png)

*Figure 1: The Wazuh tab for a connected client. (1) The **Client** list, (2) the **Manager** address and the **API user**, (3) **Edit in Administration**, shown to administrators only. Example data, not a live connection.*

The card header shows **Enabled** or **Disabled**. A disabled connection is saved but not read. The card never shows a password, the indexer, the certificate or the networks.

An administrator sees the button **Edit in Administration**, which opens the connection form for the same client. A technician sees the sentence "Changing or testing the connection is done by an administrator under Administration > Endpoint agent > Security module." instead.

A client with no connection shows **Not connected**. An administrator gets the button **Set up in Administration**. A technician reads that an administrator sets connections up.

![The Wazuh tab for a client that is not connected](images/endpoints/28d-03-wazuh-not-connected.png)

*Figure 2: A client with no connection. (1) The notice **Not connected**, (2) **Set up in Administration**. Example data.*

If the install has no encryption key file, the tab shows "Connections are stored sealed, and this install has no encryption key file yet, so Wazuh cannot be connected." and no connection. An administrator creates the key under **Administration** → **Security** → **Encryption keys** first.

## Connect a client (Security connections)

1. Go to **Administration** → **Settings** → **Endpoint agent** → tab **Security module** and click **Security connections (Wazuh)**. The button is greyed out until **Security**, **Provider connections and findings** and **Wazuh** are all on. You can also click **Set up in Administration** or **Edit in Administration** on the Wazuh tab.
2. Choose the client in the **Client** list. The form submits when you pick one.
3. Fill in **Manager API URL**, **Manager API user** and **Manager API password**. All three are required for a new connection.
4. If the manager has a private or self-signed certificate, paste the certificate of the CA that signed it into **Pinned CA certificate**. If it lives on an internal network, a super administrator lists that network under **Internal networks**.
5. Leave **Connection enabled** on and click **Connect**. The page answers "Connected. Use Test connection to check it."
6. Click **Test connection** to check it, as described below.

![The Security connections form for one client](images/endpoints/28d-01-security-connections.png)

*Figure 3: The connection form of a connected client. (1) **Manager API URL**, (2) **Manager API password**, which says "Set. Leave empty to keep it.", (3) **Pinned CA certificate**, (4) **Internal networks**, (5) **Test connection**, (6) **Remove connection**. Example data.*

### The fields

| Field | What to enter |
|---|---|
| **Manager API URL** | Required. An `https://` address, normally on port 55000, without a user name or password in it. At most 2,048 characters. |
| **Manager API user** | Required. The Wazuh API account that RivetMSP signs in with. |
| **Manager API password** | Required for a new connection. Sealed and never shown again. At most 1,024 characters. |
| **Indexer URL** / **Indexer user** / **Indexer password** | Optional. The Wazuh Indexer, normally port 9200. When you give an Indexer URL, the user and password are required as well. |
| **Dashboard URL** | Optional `https://` address of the Wazuh dashboard, used to link from a finding or agent to it. |
| **Dashboard link template** | Optional `https://` address pattern in which `{agent_id}` and `{kind}` are replaced when a link is built. |
| **Pinned CA certificate (PEM)** | Optional. Empty means the server's system certificate store. Otherwise a valid certificate beginning `-----BEGIN CERTIFICATE-----`. |
| **Internal networks the manager may live in (CIDR)** | One address or CIDR per line, up to 50, for example `10.0.0.0/24`. A manager on an internal network needs it listed. |
| **Connection enabled** | On for a new connection. Off keeps the settings and stops reading from the manager. |

Every field is described, with its limits, in the [settings reference](reference/08-endpoints-and-rmm-b.md#security-connections-wazuh).

### Secrets are write-only

Once a password is stored, its box shows **Set. Leave empty to keep it.** and a tick box **Remove the stored value** appears under it. To change a password, type the new one; to keep it, leave the box empty; to delete it, tick the box and save. Nobody can read a stored password back, so a wrong one is replaced, not corrected. A form saved without a password box filled in never clears a stored one.

### Internal networks, and who may change them

A manager on a private address is refused unless its network is listed under **Internal networks**. Loopback, link-local and cloud-metadata addresses are never allowed, whatever you list. Only a **super administrator** (the approval role of that name) can change the list. For any other administrator the box is read-only, says "Only a super administrator can change this." and the stored list is kept when the form is saved. A manager outside the listed networks is refused when you save or test.

### Pinned CA certificate

Paste the certificate of the CA that signed the manager's certificate when it is private or self-signed. With the box empty the system certificate store decides. A wrong CA makes every call fail the certificate check.

### Test connection

**Test connection** appears once a connection exists. It asks the manager for its health now. The answer is "The manager answered and looks healthy." or "The manager reports:" followed by the status and a reason. A manager that answers but is not healthy is shown as information, not as a failed request. The same health check also runs about every five minutes in the background, and the [Security overview](28c-security-overview.md) shows its result.

### Change a connection

Open the form for the client, change the fields and click **Save**. The page answers "Connection saved." A refused value comes back as "The settings are not valid:" followed by up to five reasons, and nothing from the form is saved.

### Remove a connection

Click **Remove connection** and confirm. The stored passwords and the connection are deleted. Agents and findings that RivetMSP already linked stay. To stop reading from a manager without deleting anything, turn **Connection enabled** off instead.

## Limits in this release

- The Wazuh tab shows only the manager address, the API user and the enabled state. Health, agents and findings are on the **Overview**, **Managed agents** and **Findings** tabs.
- There is one Wazuh connection per client. ClamAV has no connection record.
- Which Wazuh role the API user needs was not verified. A 403 from the manager is reported as "the API user is not allowed".
- The demo has no Wazuh manager. **Test connection**, **Connect**, **Save** and **Remove connection** were not pressed, so the messages above come from the code.

## Tips and good practice

- Connect one pilot client first and run **Test connection** before doing the others.
- Give RivetMSP its own Wazuh API account rather than a personal one, so a password change by a person does not break the connection. Which role it needs was not verified.
- Paste the CA certificate into the form when the manager's certificate is private, rather than relying on the system store.
- Keep the Dashboard URL set: it is what turns a finding into a link to the Wazuh console.

## Related guides

- [Security overview](28c-security-overview.md)
- [Endpoints and RMM: overview](25-endpoints-rmm-overview.md)
- [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab) (the five Security switches and every field of the connection form)
- [Security controls overview](concepts/21-security-controls-overview.md#the-security-module-and-its-trust-model)
- [Users, roles and security](34-users-roles-security.md)
