1. **RivetMSP:** Something auditable happens: a sign-in, a setting change, a credential reveal (only while 'Record the audit trail' is on) → go to step 2.
2. **Database:** Write the entry to the audit trail (stored data) → go to step 3.
3. **RivetMSP:** Is the signed anchor file present and valid? (installs with a settings key; an install without one seals plain SHA-256 and is never blocked) (security check) → no: go to step 4; yes: go to step 5.
4. **RivetMSP:** The entry stays unsealed; the cron log says seal_blocked
5. **RivetMSP:** Seal under the chain lock: keyed hash of the entry and the previous entry's hash (security check) → go to step 6.
6. **Log shipper:** Optional copy to a JSON-lines file or syslog (outside service) → overnight: go to step 7.
7. **Cron:** First cron run of each UTC day: verify the chain → go to step 8.
8. **RivetMSP:** Is the settings key still the one that sealed the chain? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Key changed or Key missing: alert, chain cannot be verified
10. **RivetMSP:** Is the anchor file present with a valid signature? (security check) → no: go to step 15; yes: go to step 11.
11. **RivetMSP:** Walk every sealed entry: do links and hashes agree? (security check) → no: go to step 15; yes: go to step 12.
12. **RivetMSP:** Do the anchor head and the oldest-entry floor match the entries? (security check) → no: go to step 15; yes: go to step 13.
13. **RivetMSP:** Are there unsealed entries below the chain head? → yes: go to step 14; no: go to step 16.
14. **RivetMSP:** Badge reads 'Entries not covered' and an alert is raised; the chain is not marked BROKEN and the head is still moved
15. **RivetMSP:** BROKEN: an alert is raised and the page shows the reason
16. **RivetMSP:** Intact: move the anchor to the new head, file first, then database
