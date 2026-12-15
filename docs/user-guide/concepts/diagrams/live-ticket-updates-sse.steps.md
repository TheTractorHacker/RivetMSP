1. **Browser:** Ticket page opens a live stream for that ticket → go to step 2.
2. **RivetMSP:** Signed in, allowed to use Support, and is this your ticket? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** No stream: not signed in goes to sign-in, no Support gets the permission message, ticket missing or not yours gets 404
4. **Redis:** Is Redis reachable? → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Send 'Live updates unavailable' and close; page still works
6. **Redis:** Does this person already hold the maximum open streams? (security check) → yes: go to step 7; no: go to step 8.
7. **RivetMSP:** Answer 429, ask to retry after 60 seconds
8. **RivetMSP:** Subscribe to this ticket's channel and wait; send a heartbeat whenever 15 seconds pass with no event → go to step 11.
9. **Someone (technician, portal contact, API, MCP, sync):** Someone replies, changes status or chats; the save succeeds first → go to step 10.
10. **Redis:** Event is published to the ticket's channel (outside service) → go to step 8.
11. **RivetMSP:** Portal stream only: is it a reply that is not Public or Client (such as an internal note)? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Drop the event; the customer never sees it
13. **Browser:** Event arrives: status badge, chat line or new-reply notice updates → go to step 14.
14. **RivetMSP:** After about 45 seconds (up to about 60 if an event arrives late) the stream ends and the browser reconnects
