# Managed agents (Wazuh)

**Managed agents** is a tab of the **Security** menu. It asks one client's Wazuh manager, live, which Wazuh agents it has and which groups exist, and shows next to each agent the RivetMSP computer it belongs to. Two things can be changed from it: **Link agents to computers** matches agents to computers by host name, and an administrator can create a Wazuh group and add a computer's agent to one. It was written against RivetMSP beta 26.10.53 (database 2.6.151) and RivetCore 1.0.0-rc.87.

| | |
|---|---|
| **Where to find it** | Sidebar → **Security** → tab **Managed agents** (`/agent/security_agents.php`). |
| **Who can use it** | **Looking:** a technician whose role has the permission module **RMM** (`module_rmm`) at **Read** or higher and who may view devices. **Link agents to computers:** RMM at **Write** or higher, or an administrator. **Create group** and **Add to group:** administrators only. RivetCore checks every action again, per client. |
| **Turn it on** | An administrator switches on the RMM module, then on the **Security module** tab the switches **Security**, **Provider connections and findings** and **Wazuh**, and connects the client to its manager under [Security connections](28d-wazuh-and-security-connections.md). With a switch off the page shows a notice that names it. See the [Endpoints and RMM settings reference](reference/08-endpoints-and-rmm-b.md#security-module-tab). |

All screens show example data for a fictional company, Lakeshore Managed IT. The demo has no Wazuh manager behind its connection, so the list of agents, **Link agents to computers** and the group actions were read from the code and not tried against a live manager. See [Limits in this release](#limits-in-this-release).

## What it's for

- See which of a client's computers have a Wazuh agent, whether the agent is active, and which Wazuh groups it is in.
- Tie each Wazuh agent to the computer RivetMSP already knows, so Wazuh findings can be shown against that computer.
- Spot agents with no computer, and computers whose host name matches more than one agent or computer.
- Create Wazuh groups and put an agent into one without opening the Wazuh dashboard.

## At a glance

| | |
|---|---|
| **Live, one client** | The page calls the client's Wazuh manager when it opens, for one client at a time. Nothing is cached, so a manager that is down shows an error at once. Every other Security tab reads stored rows. |
| **Two cards** | **Agents (n)**, a table of up to 500 agents, and **Groups**. |
| **Agent columns** | **Agent** (name, Wazuh id and operating system), **Address**, **Status**, **Version**, **Groups**, **Computer**. Administrators get one more column for **Add to group**. |
| **Status** | **Active**, **Disconnected**, **Pending** or **Never connected**, with the time of the last keep-alive under it. Any other value the manager sends is shown as it is. |
| **Computer** | The linked computer's name, linking to its asset page, or **Not linked**. |
| **Never creates anything** | Linking only connects an agent to a computer that already exists. It never creates a computer and never guesses. |

## Open the page and choose a client

1. Click **Security** in the sidebar, then the tab **Managed agents**.
2. Choose a client in the **Client** list. The page reloads at once. With only one client visible, the list is replaced by the client's name. The page opens on the first client, by name, that has an enabled connection.
3. Read the cards **Agents** and **Groups**.

![The Managed agents tab for a client whose manager does not answer](images/endpoints/28e-01-managed-agents-unreachable.png)

*Figure 1: The tab for a connected client whose manager cannot be reached, which is all the demo can show. (1) The **Client** list, (2) the neighbouring **Wazuh** tab, (3) the notice that replaces the cards. With a reachable manager the cards **Agents** and **Groups** appear instead. Example data, not a live connection.*

A client without a connection shows **No Wazuh connection for this client** and the button **Open Wazuh**, which goes to the Wazuh tab of that client.

![Managed agents for a client with no Wazuh connection](images/endpoints/28e-02-managed-agents-no-connection.png)

*Figure 2: A client with no connection. (1) The notice **No Wazuh connection for this client**, (2) **Open Wazuh**. Example data.*

If the manager does not answer, the page shows the manager's reason in a red notice, for example that the address is not allowed or that the API user may not read. Fix it on the connection (see [Wazuh tab and Security connections](28d-wazuh-and-security-connections.md)); the agents and groups come back on the next load.

## Read the Agents card

The heading shows how many agents the manager reported. Wazuh's own manager entry (id `000`) is left out. If the manager has more than 500 agents the table shows the first 500 and says so under the table.

- **Agent**: the name the agent registered with, its Wazuh id and, when known, its operating system.
- **Address**: the address the manager sees for it.
- **Status**: **Active** (green), **Disconnected** (red), **Pending** (amber) or **Never connected** (grey), with the time of its last keep-alive.
- **Version**: the Wazuh agent version, without the leading "Wazuh".
- **Groups**: the Wazuh groups the agent is in, separated by commas.
- **Computer**: the RivetMSP computer the agent is linked to, or **Not linked**.

## Link agents to computers

An agent is not linked automatically in the first minutes after it appears in Wazuh. Link it by hand, or wait for the regular work: RivetCore's scheduled Security pass runs the same matching for every client with an enabled Wazuh connection, about every 15 minutes while the Security module is on.

1. Open the tab for the client.
2. Click **Link agents to computers** in the **Agents** card header. The button is shown to people who may manage security data for that client.
3. Read the answer at the top of the page: "Linked *n*, already linked *n*. Needs a look: *n* with more than one possible computer, *n* with no computer of that name."

The rule is deliberately strict:

| Case | What happens |
|---|---|
| **Exactly one** of the client's computers has the agent's host name | Linked. The comparison ignores capital letters and a trailing dot. |
| The name matches one computer, but the agent's address belongs to a different computer | Not linked. It is counted under "more than one possible computer". |
| Two or more computers have that host name | Not linked. Counted under "more than one possible computer". |
| Only the address matches, not the name | Not linked. Counted under "more than one possible computer". |
| The computer is already linked to another agent | Not linked. Counted under "more than one possible computer". |
| No computer has that name or address | Not linked. Counted under "no computer of that name". |
| The agent is already linked | Left alone ("already linked"). |

Only the client's own enrolled computers are considered. A computer that is revoked, retired or a RivetPanel device is not. No computer is created, and an agent that stays unlinked shows **Not linked**. To fix one, rename the computer or the agent so exactly one computer matches, then click the button again. A link is never removed by this button.

## Groups

The **Groups** card lists each Wazuh group with the number of agents in it. **No groups reported.** means the manager has none. Everyone who can see the page sees the list; the forms below it are for administrators.

### Create a group

1. Type the name into **New group**. A name uses letters, digits, dot, dash and underscore, 64 characters at most, for example `servers`.
2. Click **Create in Wazuh**. The page answers "Group created in Wazuh."

The group is created on the client's Wazuh manager itself, which is why the form is limited to administrators.

### Add an agent to a group

1. Find the agent in the table. The **Add to group** control appears only when the agent is linked to a computer and the manager has at least one group.
2. Choose the group in the list in the last column and click **Add to group**. The page answers "Added to the group in Wazuh."

The agent is chosen through its computer, so an agent that is not linked cannot be added. Link it first. The **Groups** column shows the result after the page reloads.

A technician sees the table and the group list but no **Add to group**, **New group** or **Create in Wazuh**. A refusal from RivetCore (for example the client is outside the technician's scope) is shown as a red message.

## Limits in this release

- Nothing here was run against a real Wazuh manager. The demo's connection is not reachable, so Figure 1 shows the failure state and the agent table, the link results and the group forms were read from the code.
- Groups can be created and an agent can be added to a group. An agent cannot be removed from a group, and a group cannot be renamed or deleted, from RivetMSP.
- The page lists at most 500 agents and does not filter, sort or page them.
- An agent is linked to a computer only by host name (and address as a cross-check). There is no screen to link or unlink one by hand.
- Group changes act on the Wazuh manager at once and are not queued or approved.

## Tips and good practice

- Name the Wazuh agent after the computer's host name when you install it; matching is by exact host name.
- Click **Link agents to computers** after a batch of new installs and read the "needs a look" counts before you leave the page.
- Try one pilot client first, as the **Wazuh** switch card says.
- Keep the group names short and the same across clients: they are created on each client's own manager, one at a time.

## Troubleshooting

| Problem | What it means and what to do |
|---|---|
| "No Wazuh connection for this client" | The client has no connection record. An administrator creates one under **Security connections**. |
| "The Wazuh address is not allowed" | The address must be `https://` and resolve to a permitted address. A manager on an internal network needs the network listed under **Internal networks**. |
| "The Wazuh manager did not answer." | The manager is down or unreachable. Test the connection under **Administration**. |
| An agent shows **Not linked** | Zero or several computers have its host name, or the address points elsewhere. Rename so exactly one matches, then click **Link agents to computers**. |
| No **Link agents to computers** button | Your role has RMM at Read only. It needs Write, or an administrator. |
| No **New group** form and no **Add to group** | Group changes are administrators only. |
| **Add to group** is missing on one agent | The agent is not linked to a computer, or the manager has no group yet. |

## Related guides

- [Security overview](28c-security-overview.md)
- [Wazuh tab and Security connections](28d-wazuh-and-security-connections.md)
- [The Security module](38-security-module.md)
- [How the Security module works](concepts/22-security-module-how-it-works.md)
- [Endpoints and RMM settings reference: Security module tab](reference/08-endpoints-and-rmm-b.md#security-module-tab)
- [Users, roles and security](34-users-roles-security.md)
