Client portal and API requests follow their own checks (steps 5 and 6) and then the same module and client rules where they apply. Save handlers run their own CSRF, module and client checks; the order and presence differ per handler.

1. **You:** Open a RivetMSP address in your browser or app → go to step 2.
2. **RivetMSP:** Which part of the site is it? → guest/: go to step 3; client/: go to step 5; api/v1, MCP: go to step 6; agent/, admin/: go to step 7.
3. **RivetMSP:** Guest link: do the record and the private key in the address match one record (and, for shared items, has the link not expired)? (security check) → yes: go to step 4; no: go to step 18.
4. **RivetMSP:** Show only that record. No sign-in, no account
5. **RivetMSP:** Client portal: is the portal session valid (8 hours idle, 24 hours total), the portal on, and the client and contact active? (security check) → no: go to step 18.
6. **RivetMSP:** API and MCP: is the token valid (bearer token, legacy API key or MCP access token) and its owner an active technician? (security check) → no: go to step 18.
7. **RivetMSP:** Technician pages: is the session valid and within its time limits? If not, try the remember-me cookie, else sign-in page (security check) → yes: go to step 8; no: go to step 18.
8. **Database:** Reload the user every request: technician type, active, not archived. Re-read role and client list (security check) → not active or not type 1: go to step 18; active, type 1: go to step 9.
9. **Database:** Load company settings and feature switches (stored data) → go to step 10.
10. **RivetMSP:** Two-factor required but not set up (and past any grace period)? Then only account pages are open (security check) → no, or an account page: go to step 11; yes: sent to 2FA set-up: go to step 18.
11. **RivetMSP:** Administration pages only: does the role have Admin Access? (security check) → no: go to step 18; yes, or not an admin page: go to step 12.
12. **RivetMSP:** Show the page, or hand the form to its save handler → a save: go to step 13.
13. **RivetMSP:** Save: does the form's CSRF token match your session? (each save handler checks this itself) (security check) → yes: go to step 14; no: go to step 18.
14. **RivetMSP:** Does your role reach the needed level on the module? (checked by the save handler) (security check) → yes: go to step 15; no: go to step 18.
15. **RivetMSP:** If the action touches one client: is it inside your allowed clients (if you have a list)? (most handlers check this) (security check) → yes: go to step 16; no: go to step 18.
16. **RivetMSP:** Make the change → go to step 17.
17. **Database:** Write the activity log entry (where the action logs one); for security, configuration and money actions also the audit trail, when auditing is on (stored data)
18. **RivetMSP:** Refused: sign-in page, 401 for API and MCP, access denied, or an error answer

*Note: Redis (live updates, rate limits) is a side channel. If it is down the page still works, live pushes are skipped.*
