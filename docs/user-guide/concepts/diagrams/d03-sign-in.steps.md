This is the path of the sign-in page (login.php) for a password sign-in.

1. **You:** Type your email and password on the sign-in page → go to step 2.
2. **RivetMSP:** 15 failed sign-ins from this address in 10 minutes? (checked on every request to the page, posts or not) (security check) → yes: go to step 5; no: go to step 3.
3. **RivetMSP:** Did the browser label the form as from another site? (security check) → yes: go to step 5; no: go to step 4.
4. **Redis:** Too many attempts from this address (any device), or from this network or this account (unless the device is trusted)? (security check) → yes: go to step 5; no: go to step 6.
5. **RivetMSP:** Refused: nothing is signed in. Wrong credentials and account or network throttles all show the same message; the lockout, cross-site and address-limit refusals show their own
6. **Database:** Login key right (staff only) and password right? (security check) → no: go to step 5; yes: go to step 7.
7. **RivetMSP:** Staff login or client portal login? (a dual email chooses within 2 minutes) → staff: go to step 8; client: go to step 14.
8. **RivetMSP:** Authenticator set up: code or recovery code right, or valid remember-me cookie (after the right password)? (security check) → no: go to step 9; yes, or no authenticator: go to step 10.
9. **RivetMSP:** Wrong code: try again. 5 attempts in a row less than 5 minutes apart lock the code check for 5 minutes. An unreadable authenticator seed is refused (403)
10. **Database:** New session id, CSRF token and Active sessions row; idle and maximum-length clocks start (stored data) → go to step 11.
11. **RivetMSP:** Two-factor required, not set up and grace period over? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Only your Account pages open; you are sent to two-factor set-up
13. **RivetMSP:** You land on your start page
14. **RivetMSP:** Portal switched on and this contact signs in with a local password? (security check) → no: go to step 5; yes: go to step 15.
15. **RivetMSP:** Portal session: 8 hours idle, 24 hours in all, no second step

*Note: Passkeys (staff only) and single sign-on (portal only) skip this form and use their own pages.*
