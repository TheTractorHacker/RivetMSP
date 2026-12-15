1. **You:** Send a request to /api/v1 (script, integration or the mobile app) → go to step 2.
2. **RivetMSP:** Is it the sign-in call (POST /auth)? → yes: go to step 3; no: go to step 8.
3. **Redis:** More than 30 sign-in calls a minute from this address, or Redis not running? (security check) → yes: go to step 16; no: go to step 4.
4. **Redis:** Too many wrong passwords: 5 per address and account in 5 minutes, 40 per account in 10? (security check) → yes: go to step 15; no: go to step 5.
5. **Database:** Password right, and the authenticator code right if two-factor is set up and a code was sent, two-factor rule met? (security check) → no: go to step 15; yes, code accepted or not needed: go to step 7; no code sent: go to step 6.
6. **RivetMSP:** Right password, two-factor set up, no code sent: answer 200 with requires_2fa true and no token. Send the same request again with totp_code (6-digit code or recovery code)
7. **RivetMSP:** A token is returned; only its hash is stored
8. **RivetMSP:** Which credential came with the request? → Bearer token: go to step 9; X-Api-Key: go to step 10; none: go to step 15.
9. **Database:** Token known, owner an active staff user, token used in the last 90 days? (security check) → yes: go to step 12; no: go to step 15.
10. **Database:** Key known and not expired? (wrong values are counted: 20 per 5 minutes per address) (security check) → yes: go to step 11; no: go to step 15.
11. **RivetMSP:** Read-only key trying to change something? (security check) → yes: go to step 15; no: go to step 12.
12. **Redis:** Over the per-key limit (default 120 a minute) or per-address limit (three times that)? (security check) → yes: go to step 16; no: go to step 13.
13. **Database:** Does the person's role and client access allow this resource? (security check) → no: go to step 15; yes: go to step 14.
14. **RivetMSP:** The request is answered with JSON
15. **RivetMSP:** Refused: 401, 403 or 429 with a short error message (also for a read-only key on any POST, public ones included)
16. **RivetMSP:** Refused: 429 with a Retry-After header (seconds to wait)

*Note: Public pages (docs, openapi, branding, csat, crash reports) need no credential and have their own per-address limits. Agent and RivetPanel device calls use device credentials.*
