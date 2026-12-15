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
