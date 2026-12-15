1. **Calendar app:** Asks for the feed address with its token → go to step 2.
2. **RivetMSP:** Is the token at least 32 letters and digits long? (security check) → yes: go to step 3; no: go to step 7.
3. **RivetMSP:** Does the token's fingerprint match an active, non-archived staff user? (security check) → yes: go to step 6; no: go to step 4.
4. **RivetMSP:** Is Legacy calendar feed links still accepted? (security check) → ended: go to step 7; accepted: go to step 5.
5. **RivetMSP:** Is this an old-style link of an active staff user whose window is still open? (security check) → yes: go to step 6; no: go to step 7.
6. **RivetMSP:** Send that user's appointments (read-only)
7. **RivetMSP:** Answer 401 Unauthorized
