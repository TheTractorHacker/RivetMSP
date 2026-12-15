1. **You:** Open Compliance status → go to step 2.
2. **RivetMSP:** Run every automatic check, one after another → go to step 3.
3. **Database:** Read the newest successful run in the backup run log (stored data) → go to step 4.
4. **RivetMSP:** Is the log missing or unreadable? → yes: go to step 5; no: go to step 7.
5. **RivetMSP:** Show Needs attention: not available
6. **RivetMSP:** Can the web process read the newest run's file, and is it a plain zip, gzip or tar? (security check) → yes: go to step 9; no: go to step 10.
7. **RivetMSP:** Is there a successful backup on record? → no: go to step 8; yes: go to step 6.
8. **RivetMSP:** Show Fail: no successful backup
9. **RivetMSP:** Mark the backup as not encrypted → go to step 11.
10. **RivetMSP:** Keep the assumption that it is encrypted (also when the file is missing, unreadable or unrecognised) → go to step 11.
11. **RivetMSP:** Older than 14 days, or not encrypted? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Show Fail with the age and notes
13. **RivetMSP:** Older than 8 days, schedule off or no off-site copy? (security check) → yes: go to step 14; no: go to step 15.
14. **RivetMSP:** Show Needs attention with the notes
15. **RivetMSP:** Show Pass
