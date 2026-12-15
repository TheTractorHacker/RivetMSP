1. **AI app:** Calls /mcp with a bearer token to list or run a tool → go to step 2.
2. **RivetMSP:** Remote MCP switched on, built-in sign-in on, not forced off by the server? (security check) → no: go to step 15; yes: go to step 3.
3. **Redis:** More than 600 requests a minute from this address? (security check) → yes: go to step 15; no: go to step 4.
4. **Database:** Token valid: not expired (15 minutes), consent not revoked, app enabled and trusted, person still active staff? (security check) → no: go to step 15; yes: go to step 5.
5. **RivetMSP:** Under 60 calls a minute for this person (read and propose tools together)? (security check) → no: go to step 15; yes: go to step 6.
6. **RivetMSP:** Read tool or propose-a-change tool? → propose: go to step 10; read: go to step 7.
7. **RivetMSP:** Role allows the tool (Client, Support or Knowledge base, at Read)? (security check) → no: go to step 15; yes: go to step 8.
8. **Database:** Only rows in the person's own client scope and not opted out of AI (client records, contacts, tickets, assets and client KB articles; KB articles with no client are open to anyone with Knowledge base Read) (security check) → go to step 9.
9. **RivetMSP:** Read answered; the call is recorded as mcp.tool_call in the audit log (best effort)
10. **RivetMSP:** Write actions on, token holds mcp:write, Support at Modify, client in scope? (a call that passes the role check is audited too) (security check) → no: go to step 15; yes: go to step 11.
11. **Database:** Proposal queued, nothing changed. At most 25 waiting per person; an identical one is not queued twice (stored data) → go to step 12; no answer: go to step 16.
12. **You:** A technician reviews it under AI actions and approves or rejects → approve: go to step 13.
13. **RivetMSP:** Approver has Support at Modify and the client; is not the requester (unless allowed); requester and consent still valid? (security check) → no: go to step 15; yes: go to step 14.
14. **RivetMSP:** The change is made in one step and recorded in the audit log
15. **RivetMSP:** Refused, nothing changed: 404 (off), 429 with Retry-After (address limit), or a tool error such as PERMISSION_DENIED, RATE_LIMITED or NOT_FOUND
16. **Cron:** Not approved in time (24 hours by default): marked expired by a cron job
