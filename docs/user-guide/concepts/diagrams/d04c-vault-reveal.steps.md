1. **You:** Select the eye or copy button on a credential → go to step 2.
2. **RivetMSP:** Is the request a POST with a valid CSRF token? (security check) → yes: go to step 3; no: go to step 16.
3. **RivetMSP:** Do you have Credential access (or Admin Access)? (security check) → yes: go to step 4; no: go to step 16.
4. **RivetMSP:** Is the client allowed for you? (admins always; no client list means all) (security check) → yes: go to step 5; no: go to step 16.
5. **RivetMSP:** Was your password typed within the step-up time? (local-password accounts only) (security check) → yes: go to step 7; no: go to step 6.
6. **You:** Type your password again; 5 wrong tries lock the step-up for 5 minutes (security check) → right: go to step 7.
7. **RivetMSP:** Are you under the reveal limit for the last 10 minutes? (security check) → yes: go to step 9; no: go to step 8.
8. **RivetMSP:** Blocked with 429. The first block in a 10-minute window is logged as 'Reveal Limit' and active administrators are notified; further blocked tries in that window are refused silently
9. **RivetMSP:** Does this session hold the vault key? → yes: go to step 11; no: go to step 10.
10. **RivetMSP:** Refused with 409: the vault is locked. Sign in again with your password
11. **RivetMSP:** Decrypt the one field with the vault key held in your session → go to step 12.
12. **RivetMSP:** Did the value decrypt? → yes: go to step 14; no: go to step 13.
13. **RivetMSP:** Refused with 409: the value cannot be decrypted
14. **Database:** Write a Reveal or Copy line in the activity log (always). When 'Record the audit trail' is on, it is also mirrored to the audit trail as credential.reveal or credential.copy (stored data) → go to step 15.
15. **RivetMSP:** Return the value to your browser
16. **RivetMSP:** Refused: 405 (not POST), 403 (bad CSRF, no Credential access, client not allowed), 400 (bad request), 404 (credential not found), 401 (password needed or wrong), 429 (step-up locked or reveal limit)
