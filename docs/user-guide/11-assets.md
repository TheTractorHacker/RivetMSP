# Assets

Assets are the devices you look after for a client: PCs, laptops, servers, switches, firewalls, printers, phones and more. Each asset records who has it, where it is, what state it is in, how it is wired to the network, and which licenses, credentials, documents, files and services belong to it. The asset page is the first place to look when something breaks.

| | |
|---|---|
| **Where to find it** | Inside one client: **Clients** → pick the client → **Documentation** → **Assets**. Across every client: **Client Overview** → **Documentation** → **Assets**, or, when remote management or a vendor RMM is on, **Endpoints** → **Devices** → **Assets** (the same list; see [The company-wide list](#the-company-wide-list)). |
| **Who can use it** | Permission module **Support** (`module_support`): **Read** to view, **Modify** to add, edit, copy, link and use the bulk actions, and to **Archive** or **Restore** from the list, its row menu or the asset page; **Full** to move an asset to the Trash, restore it from the Trash or delete it for good (see [Permissions](#permissions)). |
| **Turn it on** | **Administration** → **Settings** → **Modules** → **Show IT Documentation**. It is on in a standard install. |

## What it's for

Use assets to answer four questions fast: what does this client own, who has it, is it healthy and supported, and what depends on it. Because an asset links to licenses, credentials, documents, services and tickets, the asset page doubles as a map of everything that touches a device.

Assets always belong to one client. The per-client list shows only that client; the company-wide list (Client Overview) shows every client together and adds a **Client** column.

> The screens in this guide use the fictional client Northshore Dental Group and the example company Lakeshore Managed IT. All hosts, serial numbers and addresses are made up.

## A quick tour

![The Assets list for one client with numbered call-outs](images/documentation/11-01-assets-list.png)

*Figure 1 — The Assets list for Northshore Dental Group, with the **All Sources** filter (3).*

1. **Type tabs.** **All Assets**, **Workstations** (laptops and desktops), **Servers**, **Virtual** (virtual machines), **Network** (switches and access points) and **Other** (everything else, including printers, phones, tablets, displays and cameras). A tab appears only when it has at least one asset, and each shows a count.
2. **Search.** Matches name, description, type, IP, MAC, make, model, serial, operating system, assigned contact, location, client and tag.
3. **All Sources.** Filters by how the computer is managed (see [Filter by source](#filter-by-source)).
4. **All Locations.** Filters by one of the client's locations (per-client list only).
5. **Select Tags.** Filters by one or more asset tags.
6. **Show Additional Columns.** Adds **MAC Address**, **Purchase Date**, **Install Date** and **Warranty Expire** columns.
7. **New Asset.** Opens the New Asset window. The arrow beside it holds **Import** (per-client list only) and **Export**.
8. **Archived.** Switches between live and archived assets.
9. **Trash.** Opens the [Asset Trash](#the-trash). Shown only to people with **Full** on Support. On the company-wide list the Trash is a tab instead (see below).

**Firewall/Router assets do not appear in any tab.** The list code leaves them out of every tab and count; see [Tips](#tips-and-good-practice).

Each row shows the name with a yellow star for a favorite, the description and any tags as colored labels; the **Type** (with a small link icon when the asset has a web address) and operating system; **Model** and serial; the primary interface's **IP**; **Assigned To**; **Location** with the physical spot underneath; and a colored **Status**. When the RMM module sees the device, an **Online** or **Offline** badge appears beside the name.

![The row menu and the Type cell](images/documentation/11-02-assets-row-menu.png)

*Figure 2 — The row menu (1) and the Type cell with its web-address link (2).*

1. **Row menu (the three dots).** **Edit**, **Copy** (duplicates the asset into a new one) and, with Support **Modify**, **Archive**. On the **Archived** view the menu offers **Restore** (Support **Modify**) and **Move to Trash** (Support **Full**) instead. Edit and Copy are drawn for everyone; the lifecycle items follow the same permission levels as the **Manage** menu on the asset page and the bulk menu (see [Manage an asset](#manage-an-asset-archive-trash-retire-revoke)).
2. **Type cell.** The small arrow icon opens the asset's **URI**, **URI 2** or **Client URI**.

![The company-wide Assets list](images/documentation/11-03-assets-all-clients.png)

*Figure 3 — The company-wide list. The **Active** and **Trash** tabs (1), the **Source** filter (2), the **Client** filter (3), the **Vendor RMM view** button (4) and the **Client** column (5).*

### The company-wide list

The company-wide list shows every client's assets together. A **Client** filter (3) and a **Client** column (5) take the place of the location filter and **Import** is not offered. It is one entry, **Assets**, under **Endpoints** → **Devices** (it replaces the separate vendor-RMM asset list and Asset Trash entries) and also under **Client Overview** → **Documentation**.

- **Active and Trash tabs (1).** Drawn when remote management or a vendor RMM is on and you have access to the RMM area. **Active** is the list. **Trash** opens the [Asset Trash](#the-trash) and is offered only to people with **Full** on Support; with less, there is a single **Active** tab and no tab strip.
- **Vendor RMM view (4).** Shown while the vendor RMM integration is on and you have access to it. It opens the vendor-RMM device list (`rmm_assets.php`), which stays at its own address.
- **Per-client list.** Unchanged apart from the Source filter: it keeps its location filter, **Import** and **Trash** button.

### Filter by source

The **Source** filter (2 in Figure 3, 3 in Figure 1) is on both lists and applies to the tab counts and the list. Its values are a fixed list; a value that does not apply to your install is not offered:

| Source | Shows | Offered |
|---|---|---|
| **Agent-managed** | Assets with a live RivetMSP computer agent (not retired, not revoked). | Always |
| **Vendor RMM** | Assets linked to a vendor RMM device. | Only while the vendor RMM integration is on |
| **Intune** | Assets linked to an Intune device. | Only when at least one asset has an Intune link |
| **Hypervisor hosts** | Assets whose agent device is a hypervisor host. | Only while the hypervisor visibility switch is on |
| **Unmanaged** | Assets with no live agent, no vendor RMM link and no Intune link. | Always |

The demo shows Agent-managed, Vendor RMM, Intune and Unmanaged; its hypervisor switch is off, so Hypervisor hosts is not offered. A mobile-device (MDM) source is not offered in RivetMSP.

## Common tasks

### Add an asset

1. Open the client's **Assets** list and click **New Asset** (the button says **New Server**, **New Workstation** and so on when a tab is selected).
2. On **Details**, choose the **Type** and enter the **Name**; both are required. Optional: the star beside the name marks a favorite, plus **Asset Tag**, **Make**, **Model**, **Serial Number**, **Operating System** and **Description**.

![New Asset, Details tab](images/documentation/11-05-new-asset-details.png)

*Figure 4 — Details tab. Type (2) and Name (3) are required.*

3. On **Assignment**, set **Location**, **Physical Location** (free text such as "Server closet"), **Assign To** (a contact of that client) and **Status**.

![New Asset, Assignment tab](images/documentation/11-06-new-asset-assignment.png)

*Figure 5 — Assignment tab.*

4. On **Network**, pick the **Network**, enter an **IPv4 Address** (or tick the box beside it for DHCP), **MAC Address**, **IPv6 Address** and **NAT Address**, plus **URI**, **URI 2**, **Client URI** (shown to the client in the portal) and an **AnyDesk ID**. The subnet mask, default gateway and DNS servers are entered per interface, see [Add or change a network interface](#add-or-change-a-network-interface).

![New Asset, Network tab](images/documentation/11-07-new-asset-network.png)

*Figure 6 — Network tab.*

5. On **Purchase**, pick the **Vendor** and enter **Purchase Reference**, **Purchase Date**, **Install Date** and **Warranty Expire**.

![New Asset, Purchase tab](images/documentation/11-08-new-asset-purchase.png)

*Figure 7 — Purchase tab.*

6. **Login** stores a username and password as a credential linked to the asset (see [Credentials and the vault](14-credentials-and-vault.md)). **Notes** holds free text, a photo upload and the tags.
7. Click **Create**.

![New Asset, Login tab](images/documentation/11-09-new-asset-login.png)

*Figure 8 — Login tab.*

Creating an asset also creates its first network interface (named `01`, marked primary) and a history entry. The **Type** list is fixed: Laptop, Desktop, Server, Phone, Mobile Phone, Tablet, Firewall/Router, Switch, Access Point, Printer, Display, Camera, Virtual Machine and Other.

### Work on several assets at once

1. Tick the boxes at the start of the rows.
2. Click **Bulk Action** (it appears once something is ticked).
3. Choose an action.

![The Bulk Action menu](images/documentation/11-10-assets-bulk.png)

*Figure 9 — Bulk actions with two assets ticked.*

| Action | What it does |
|---|---|
| **Favorite** / **Unfavorite** | Adds or removes the yellow star. |
| **Assign Contact**, **Assign Location** | Per-client list only. |
| **Assign Tags** | Adds tags to every selected asset. |
| **Set Physical Location** | Sets the free-text spot. |
| **Set Status** | Changes the status. |
| **Create Tickets** | Creates one ticket per selected asset. |
| **Transfer to Client** | Moves the assets to another client. |
| **Archive** | Archives the selection (Support **Modify**). On the archived view: **Restore** (Modify) and **Move to Trash** (Support **Full**). |

### Show extra columns

Choose columns in **Show Additional Columns**. Warranty dates are the quickest way to plan a refresh.

![Extra columns on the Servers tab](images/documentation/11-04-assets-columns.png)

*Figure 10 — MAC Address (1), Purchase Date (2) and Warranty Expire (3).*

### Import and export

1. Open the arrow beside **New Asset** and choose **Import** (per-client list).
2. Download the **sample csv template** and fill it in. The headings are Name, Description, Type, Make, Model, Serial, OS, Purchase Date, Assigned To, Location, Physical Location and Notes.
3. Choose the file and click **Import**.

**Export** in the same menu downloads the current list.

### Archive, restore and the Trash

Three different things happen to an asset you no longer use, from mildest to final:

| | What it does | Who | Undo |
|---|---|---|---|
| **Archive** | Hides the asset from the tabs and counts and keeps it, with its history, under **Archived**. | Support **Modify** | **Restore** (list) or **Unarchive asset** (asset page) |
| **Move to Trash** | Hides the asset everywhere (it also disappears from the **Archived** view) and starts a 30-day countdown. | Support **Full** | **Restore** in the Trash |
| **Delete permanently** | Deletes the asset now, with its interfaces, links, notes and history. Tickets that mention it stay. | Support **Full** | None |

On the list, the row menu has **Archive** (Support **Modify**) and, on the **Archived** view, **Restore** (Modify) and **Move to Trash** (Full); an item you lack the level for is not drawn. The same actions are in the **Manage** menu on the asset page, which follows the permission levels instead, and in the bulk menu (see above). Click **Archived** to see archived assets.

![An archived asset](images/documentation/11-11-assets-archived.png)

*Figure 11 — The Archived view for Birchwood Law Partners shows a retired laptop kept for the audit trail.*

**The computer agent.** If the asset has a RivetMSP computer agent (the Endpoints area), archiving does **not** stop it: the agent keeps working. If the asset is **still archived 30 days later**, a daily job retires the agent through RivetCore. Unarchiving before then cancels that. To cut an agent at once, use **Retire device** or **Revoke device** (below). Restoring an asset never brings a retired or revoked agent back: the computer has to be enrolled again.

### The Trash

**Trash** (the button on a client's Assets list or the **Trash** tab on the company-wide list, for people with **Full** on Support) lists every client's deleted assets. It is a safety net, not a second archive.

![The Asset Trash](images/documentation/11-18-asset-trash.png)

*Figure 12 — The Asset Trash. The bulk bar (1), **Days left** (2), a **waiting** status (3), the row buttons (4) and the **Client** column (5).*

1. **Bulk bar.** Tick rows (or the box in the header), then **Restore selected**, or type `DELETE` in the box to enable **Delete selected permanently**.
2. **Days left.** An asset stays **30 days** after you moved it to the Trash. The 30 days is built in, not a setting.
3. **Agent** and **Status.** **Agent** shows whether a computer agent is live, retired or revoked. A yellow **waiting: reason** means the daily job could not finish this asset (RivetCore refused, or remote management is off); nothing is deleted, and it is tried again the next day. A blank status means nothing is wrong.
4. **Restore** puts the asset back as an ordinary active asset. **Delete** asks you to type the asset name and deletes it now. If the asset has a live agent, the agent is **revoked first**; if it cannot be revoked, the asset is not deleted.
5. **Client.** The client the asset belongs to.

After 30 days the daily job revokes the agent (reason "asset in trash for 30 days") and then deletes the asset for good. An asset with no agent is deleted without that step. Restore never brings a revoked agent back. With the Remote management module off, assets that still have a live agent cannot be deleted until it is turned on, because the agent has to be revoked first (the page says so). Everything that deletes an asset goes through the Trash: the list, the bulk menu, the contact page and the REST API.

The same Trash is the **Trash** tab of **Endpoints** → **Devices** → **Assets** when remote management or a vendor RMM is on (see [The company-wide list](#the-company-wide-list) and the [Endpoints](25-endpoints-rmm-overview.md) chapter). Opening the old `asset_trash.php` address shows the same page with the same tabs.

### Read an asset page

Click an asset name to open its page.

![An asset page with numbered call-outs](images/documentation/11-12-asset-page.png)

*Figure 13 — The page for the imaging server NSD-SRV-01.*

1. **Edit** (pencil). Opens the same tabs as New Asset (without **Login**) plus **History**. The **Relationships** button at the left of its footer opens the asset's links (see [Link records](#link-records-with-relationships)).
2. **+ Tag.** Opens the **Notes** tab where tags are managed.
3. **New.** Creates a ticket, recurring ticket, credential, document or uploaded file already linked to this asset.
4. **Link.** Links an existing license, credential, service, document or file.
5. **Interfaces.** One row per port with type, network, IP, MAC and **Connected To** (the port on the other end of the cable).
6. **Assignment.** Location, assigned contact and their phone and email.
7. **Manage.** Archive, Unarchive, Move to Trash, Retire device and Revoke device. See [Manage an asset](#manage-an-asset-archive-trash-retire-revoke).
8. **Network.** The address the device reaches the internet from, and its LAN address (below).

The **Network** card shows two things when it has them. **Public (WAN) IP** is the address the device reports to the internet, with a copy button, who reported it (**the RMM** for devices synced from Tactical RMM, **the RivetMSP agent** for agent devices, which counts by the address its last check-in came from) and, when the asset's location has a **WAN IP** entered, whether it **Matches the location's WAN IP** or is **Not the location's WAN IP**. Private and reserved addresses are ignored. **LAN IP** is the asset's own IP address. The card does not appear for an asset with neither. The WAN IP of a location is entered on the location (see [Clients, contacts and locations](03-clients-contacts-locations.md)).

The left column also shows a **Links** card for the asset's web addresses, a **Remote Access** card (**Connect via AnyDesk** when an AnyDesk ID is set) and **Additional Notes**, a text box that saves what you type.

![The New and Link menus](images/documentation/11-14-asset-new-menu.png)

*Figure 14 — The **New** menu: New Ticket, New Recurring Ticket, New Credential, New Document, Upload file(s).*

![The Link menu](images/documentation/11-15-asset-link-menu.png)

*Figure 15 — The **Link** menu: License, Credential, Service, Document, File.*

Below the interfaces, cards appear when they have content: **Credentials**, **Licenses**, **Documents**, **Files** (list or grid view), **Recurring Tickets**, **Tickets** and **Linked Services**. Each has its own link button and an unlink button on every row. There is no Relationships card on the asset page any more: the links of an asset are in the **Relationships** button of its Edit pop-up (below).

![The whole asset page](images/documentation/11-13-asset-page-full.png)

*Figure 16 — The complete page: interfaces, credentials, licenses, documents, files and services.*

### Manage an asset (Archive, Trash, Retire, Revoke)

The **Manage** button in the asset page header (beside **New** and **Link**) holds the lifecycle actions. It shows to people with Support **Modify** or better, and each item appears only when your level allows it.

![The Manage menu](images/documentation/11-19-asset-manage-menu.png)

*Figure 17 — The Manage menu of an asset that has a computer agent. The danger items (Revoke device, Move to Trash) are in red below the line.*

| Item | What it does | Needs |
|---|---|---|
| **Archive asset** / **Unarchive asset** | Hides or restores the asset (see above). The computer agent is not touched. | Support **Modify** |
| **Retire device** | For a decommissioned computer whose record you keep. Its credential is revoked, queued jobs are cancelled and monitoring stops; the asset stays. | The right to manage devices for that client |
| **Revoke device** | For a lost or compromised computer: it can no longer check in or fetch jobs. Asks for a **Reason**. | The right to manage devices for that client |
| **Move to Trash** | Moves the asset to the [Trash](#the-trash). Asks you to type the asset name. | Support **Full** |
| **Restore from Trash**, **Delete permanently** | Shown instead when the asset is in the Trash. Delete permanently asks for the name and revokes a live agent first. | Support **Full** |

![Move asset to the Trash](images/documentation/11-20-asset-move-to-trash.png)

*Figure 18 — Moving an asset to the Trash: what will happen (1) and the asset name you type to confirm (2).*

**Retire device** and **Revoke device** appear only for an asset with a RivetMSP computer agent. Assets managed by a vendor RMM only (or by none) get only the ordinary asset actions. A header badge shows **Archived** or **In the Trash**. If RivetCore refuses an action (no device right, remote management turned off), the asset is left as it was and the reason is shown. Unarchiving or restoring never brings a retired or revoked agent back: the computer has to be enrolled again.

> The row menu on the Assets list, the **Manage** menu and the bulk menu all follow the levels in the table: **Archive** and **Restore** at Support **Modify**, **Move to Trash** at Support **Full**.

### Add or change a network interface

1. On the asset page click **New Interface** in the Interfaces card.
2. On **Details**, enter the **Interface Name or Port** (the box beside it marks the primary interface), **Interface Type** and **Description**.
3. On **Network**, choose the **Network** and enter the **IPv4 Address** (or DHCP), **MAC Address**, **IPv6 Address**, **Subnet Mask**, **Default Gateway**, **DNS Servers** and **NAT Address**, and **Connected to** (another asset's interface).
4. Click **Create**. Connecting two interfaces shows the link on both assets.

The **Subnet Mask** takes a dotted mask or a prefix such as `/24`, the **Default Gateway** an address, and **DNS Servers** one or more addresses separated by commas. They are for your records (nothing is pushed to the device). On the asset page the interface row shows them under the IP as `Mask ... · GW ... · DNS ...`.

![The New Interface window](images/documentation/11-16-interface-add.png)

*Figure 19 — New Interface, Network tab: **Subnet Mask** (1), **Default Gateway** (2) and **DNS Servers** (3).*

The Interfaces card also has bulk actions to change the network or type of several interfaces, and import and export.

### Link records with Relationships

Open **Edit** and click **Relationships** (bottom left of the pop-up) to see and change what the asset depends on, runs on, is supported by, is documented by or is related to, and to see what refers to it and what depends on it.

![The Edit pop-up with its Relationships button](images/documentation/11-21-asset-edit-relationships.png)

*Figure 20 — The Relationships button in the Edit pop-up.*

The window, its **Link item** form and the relationship types are described in [Files, structured documentation, relationships and sharing](12b-files-structured-docs-and-sharing.md#link-records-with-relationships).

### See an asset's history

Open **Edit** and choose **History**. Every creation, status change and archive is listed with the person and date.

![The History tab](images/documentation/11-17-asset-edit-history.png)

*Figure 21 — History.*

### Remote management panel

When the RMM module is on and a device is linked to the asset, a banner above the cards shows online state, operating system, last-seen time and health, with remote-connect and run-command actions where your role allows. A pencil (for people who may change RMM devices) gives the device a friendlier **custom name**; it is a display name only, the computer is not renamed, and clearing it falls back to the hostname. That panel comes from the Endpoints area. For a RivetMSP computer agent the pencil sits beside the device name at the top of the panel; for a device synced from a vendor RMM it is the **Custom name** row. The panel appears on the demo's agent devices (for example DT-NSD-33); the live actions behind it were not verified against a real agent here.

Two parts of the panel changed recently:

- **Check history loads after the page.** The **Checks** card no longer reads every check's 24-hour history while the page is built. Each trend cell says **Loading history** and fills in once the card is on screen, so the asset page opens faster. Details are in [RMM devices, jobs and policies](26-rmm-devices-jobs-policies.md).
- **Security tab.** A read-only **Security** tab lists the security tools that report for the computer and its open findings, with a link to the client's findings. It is drawn only while the Security switch is on and you may see the computer. Details are in [The Security tab](26-rmm-devices-jobs-policies.md#the-security-tab).

## Reference

### Statuses

Asset statuses are a category list (**Administration** → **Tags & Categories** → **Asset Status**). A standard install has **Ready to Deploy**, **Deployed**, **Out for Repair**, **Lost**, **Stolen** and **Retired**. You can add your own.

### Permissions

| Action | Needs |
|---|---|
| View assets and asset pages | Support: **Read** |
| Add, edit, copy, link, bulk actions | Support: **Modify** |
| Archive and Unarchive (asset page, row menu, bulk); **Restore** from the Archived view (row menu, bulk) | Support: **Modify** |
| Move to Trash, Restore from Trash, Delete permanently, open the Trash page | Support: **Full** |
| Retire device, Revoke device | The right to manage devices for the client (Endpoints area) |
| Archive and Restore in the Assets **row** menu | Support: **Modify** |
| Move to Trash in the Assets **row** menu (Archived view) | Support: **Full** |
| Source filter, Vendor RMM view button, Active / Trash tabs | Source filter: everyone who can see the list (values depend on what is on). Button and tabs: access to the RMM area, with the Trash tab also needing Support **Full** |
| See remote panel | RMM module and its permission |

## Tips and good practice

- **Name by role and place**, for example `NSD-SRV-01`, so a search finds it from a ticket subject.
- **Fill in warranty and purchase dates when you create the device.** Warranty dates feed the warranty widgets on the dashboard.
- **Record cabling.** Using **Connected to** on interfaces means the switch page shows every device on every port.
- **Use the Note.** The page's **Additional Notes** box is the quickest place to put "never reboot during business hours".
- **Firewall/Router assets** are excluded from the Assets list and counts. To reach one, open it from a link on a credential, document or service, or from the Endpoints area's network pages. This is how the app behaves today, and it is listed as an oddity in the author notes.

## Related guides

- [Documentation records](12-documentation-records.md) for licenses, domains, certificates, networks and vendors
- [Credentials and the vault](14-credentials-and-vault.md)
- Clients and contacts guide for locations and the people you assign devices to
- Endpoints guide for linked devices
