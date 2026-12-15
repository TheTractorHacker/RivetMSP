# Permissions: who can do what

## In one minute

Every staff member has one **role**. A role sets a level for each module (Client, Support, Credential, Sales, Financial, Reporting and more): **None**, **Read**, **Modify** or **Full**. A role marked **Admin Access** skips these levels and can do everything, including the Administration area.

Separately, you can limit a technician to a list of clients. With no list they see every client. With a list they see only those clients.

Client contacts and guests are different: they have no role. A contact's three ticks (**Primary**, **Billing**, **Technical**) decide what they see in the portal, and a guest only has the private link they were given.

## How it works

![A flow chart of the permission check: an administrator role passes at Full level; otherwise the role's level for the module is compared with the level the action needs, and then the allowed-clients list is checked](diagrams/d02-permission-check.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | functions.php, function lookupUserPermission (returns 3 for an administrator); includes/load_user_session.php sets the admin flag from the role |
| 4 | functions.php, function lookupUserPermission (modules joined to user_role_permissions) |
| 5, 6 | functions.php, functions enforceUserPermission and denyAccess |
| 7 to 10 | includes/load_user_session.php (reads user_client_permissions); functions.php, functions enforceClientAccess and clientScopeSql |
| Note on two modules | agent/post/payment.php, delete_payment (module_sales 3 and module_financial 3) |
| Note on the API and MCP | src/Mcp/McpAccess.php; api/v1/includes/api_permissions.php, function api_client_scope_sql |

</details>

### The same flow as text

1. **You:** Select a button or open a page that needs a module → go to step 2.
2. **RivetMSP:** Does your role have Admin Access? (security check) → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Module level is Full (3) everywhere → go to step 11.
4. **Database:** Look up your role's level for the module: None, Read 1, Modify 2 or Full 3 (stored data) → go to step 5.
5. **RivetMSP:** Is your level at least the level this action needs? (security check) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Stop at once: not permitted to do that. The message names the internal module key and read, write or full
7. **Database:** Read your allowed-clients list (stored data) → go to step 8.
8. **RivetMSP:** Is the list empty? Then every client is allowed (security check) → yes: go to step 11; no: go to step 9.
9. **RivetMSP:** Is this client on your list? (security check) → yes: go to step 11; no: go to step 10.
10. **RivetMSP:** Back to the Clients list with "Access Denied - You do not have permission to access that client!". A client outside your list is written to the activity log
11. **RivetMSP:** The action runs

*Note: Some actions need two modules, for example deleting a payment needs Sales Full and Financial Full. Menus also need the company feature switch to be on.*
*Note: Administrators skip the allowed-clients list in the web app. Over the API and MCP they do not.*

## Details

### Module levels

| Level | Name on screen | Meaning |
|---|---|---|
| 0 | None | No access. Stored as no row for the module. The menu entry is hidden and a page opened by address is refused |
| 1 | Read | View only |
| 2 | Modify | Read, edit, archive (many delete actions inside a record also need only this level) |
| 3 | Full | Read, edit, archive, delete |

Each level includes the one below it. Full is needed to delete main records such as clients and payments. Deleting items inside a record often needs only Modify (for example invoice items, asset interfaces, ticket watchers, KB articles). Each page or button states its own level. The role editor offers exactly these four choices, so levels 0 to 3 are the whole scale in practice. The database column is a plain integer and the save handler stores any positive whole number, so a value above 3 would act as Full, but nothing in the screens produces one. The code comments call level 2 "write" and the denial message says "write access" and names the internal module key (for example "Tell your admin: write access to module_support is not permitted for your role."); on screen it is **Modify**. Page loads get a 403 page; modals, ajax and save handlers get a plain text message.

A page or button that needs a level says so in its code, and some need two modules. Examples: archiving a client needs **Client** Modify; deleting a client needs **Client**, **Sales** and **Financial** all at Full; deleting a payment needs **Sales** and **Financial** at Full. A client with invoices or payments is archived instead of deleted unless an administrator confirms the extra step.

The modules and what each unlocks are listed in [What each module unlocks](../34-users-roles-security.md#what-each-module-unlocks). Create and edit roles under [Create or edit a role](../34-users-roles-security.md#create-or-edit-a-role); the matching settings are in [reference chapter 04, Roles](../reference/04-users-roles-and-security.md#roles).

A role change applies on the person's next click, because the role is re-read on every request (see [Architecture](01-architecture-and-request-lifecycle.md)).

### Administrators

A role with **Admin Access: Yes** gets Full on every module and opens the Administration area. Its Permissions tab is not used. Creating an administrator role, or turning a role into one, asks for your own password. Payroll and all settings are for administrators only, whatever the other levels are.

### Limiting a technician to some clients

The list lives on the user's **Access** tab. See [Limit a person to some clients](../34-users-roles-security.md#limit-a-person-to-some-clients).

- No ticks: every client. One or more ticks: only those clients, in lists, search, reports and on a client's own pages.
- Empty does not mean "deny". Adding the first tick changes "all clients" into "only these". A client created later is not on an existing list.
- In the web app administrators ignore the list.
- Over the API the same list applies, and administrators are not exempt. Over remote MCP the list also applies to administrators, and a client that opted out of AI access is hidden from every caller. See [API and mobile](../31-api-and-mobile.md) and [AI and remote MCP](../30c-ai-and-remote-mcp.md).
- Over the API, a legacy API key acts as the lowest-id active staff user (in practice an administrator) and can still be limited to one client or made read-only.
- The levels and the list are independent: a person can hold Full on Client and still be refused a client that is not on their list.

### Who is who

| | Administrator | Technician | Billing clerk | Read-only viewer | Client portal user | Guest |
|---|---|---|---|---|---|---|
| Account | Staff account | Staff account | Staff account | Staff account | Portal account tied to one contact | None |
| What decides access | Role has Admin Access | Role levels | Role levels | Role levels | Contact ticks and one client | The private key in the link |
| Administration area | Yes | No | No | No | No | No |
| Client list applies | No (web) | If set | If set | If set | Always its own client only | One record |

- **Administrator**, **Technician** and **Accountant** are the three roles every install starts with. Technician and Accountant can be edited like any role; the Administrator role cannot.
- **Billing clerk** and **Read-only viewer** are custom roles from the demo data, not built in. Create them yourself under **Roles**. In the demo, Billing clerk has Full on Sales and Financial; Read-only viewer has Read on most modules and None on Credential.
- **Client portal user**: the portal checks that the portal is on, the client and contact are active, and the person is of the portal type. **Primary** sees everything the client has. **Billing** sees invoices and money pages. **Technical** sees assets, documents, contacts and the other technical pages. A person with no tick sees only their own tickets and the request menu. A contact who opens a page their ticks do not allow is sent to the portal home page with the message "You do not have access to that page." See [Who sees what](../32-client-portal.md#who-sees-what).
- **Guest**: a link opens one quote, invoice, ticket, document, task, change or form. A guest can act only on that record (approve, pay, sign), and only while the link works. See [Guest links](../33-guest-links.md).

### What can go wrong

- A technician cannot find a client: check the **Access** tab for ticks.
- A person sees a menu but is refused a page: the menu needs only Read, the action needs more. The message names the internal module key and read, write or full.
- An action fails for someone with Modify: some actions need Full, or two modules.

## Related guides

- [Architecture and the life of a request](01-architecture-and-request-lifecycle.md)
- [Users, roles and sign-in security](../34-users-roles-security.md)
- [Reference: users, roles and security](../reference/04-users-roles-and-security.md)
- [Client portal](../32-client-portal.md)
- [Guest links](../33-guest-links.md)
- [Credentials and the vault](../14-credentials-and-vault.md)
