1. **You:** The check shows BROKEN after a restore or a move to a new host → go to step 2.
2. **You:** Is the cause one you expect, such as a restore or a lost anchor file? → no: go to step 3; yes: go to step 4.
3. **You:** Do not re-anchor: find out what changed first
4. **RivetMSP:** Is the password you typed correct? (counted: 5 tries per 5 minutes) (security check) → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Is the settings key the one that sealed the chain? (security check) → no: go to step 7; yes: go to step 6.
6. **RivetMSP:** Does every entry verify as it is now? Edited, reordered, inserted or middle-removed entries fail; entries removed from the very start or end pass and become the new baseline (security check) → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Refused with the reason; nothing is accepted
8. **RivetMSP:** Write the signed anchor file first; if it is not writable, stop with nothing changed → go to step 9.
9. **Database:** Update the database copy, seal the backlog, verify, clear the alerts (stored data) → go to step 10.
10. **RivetMSP:** Intact. Logged with your name and the previous head
