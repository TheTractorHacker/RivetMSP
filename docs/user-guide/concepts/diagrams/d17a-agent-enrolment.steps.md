1. **You:** Run the installer; it carries the server address and a one-time enrollment token → go to step 2.
2. **RivetMSP:** Is the call over HTTPS and the module switched on? (security check) → no: go to step 5; yes: go to step 3.
3. **Database:** 10 or more failed, or 60 or more total, enrollment attempts from this address in the last 10 minutes? (security check) → yes: go to step 5; no: go to step 4.
4. **Database:** Token secret right, not revoked, not expired, uses left? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Refused with a specific code (426, 503, 429, 401 or 403). Failed token and device checks are recorded and audited; TLS, module-off and rate-limit refusals are not recorded
6. **RivetMSP:** Exactly one unowned asset of this client matches by serial or MAC? (hostname alone never links) (security check) → yes: go to step 10; no: go to step 7.
7. **RivetMSP:** Matches no asset at all, and the setting creates an asset automatically? (security check) → no: go to step 9; yes: go to step 8.
8. **RivetMSP:** Asset created and device linked at once → go to step 10.
9. **RivetMSP:** Device waits for approval (several matches, hostname only, other client, asset already owned): it checks in but is given no jobs → go to step 10.
10. **Database:** Device row saved; device token shown once, only its hash is kept, valid 365 days (stored data) → go to step 11.
11. **Agent:** Device token stored by the agent; it starts checking in
