1. **You:** Delete a client → go to step 2.
2. **RivetMSP:** Full on Client, Sales and Financial, and access to this client? (security check) → no: go to step 4; yes: go to step 3.
3. **RivetMSP:** Any invoices, payments, revenues, recurring invoices, sent quotes or trips? → no, nothing financial: go to step 7; yes: go to step 5.
4. **RivetMSP:** Refused. A financial-record refusal is logged. Archive the client instead
5. **RivetMSP:** Administrator who ticked the extra confirmation? (security check) → no: go to step 4; yes: go to step 6.
6. **Database:** Audit row with the counts and totals is written first; if that fails, stop (stored data) → go to step 7.
7. **RivetMSP:** Client, its records and its uploaded files are deleted for good
8. **You:** Move an asset to the Trash (Support Full) → go to step 9.
9. **Database:** Asset hidden everywhere, 30-day clock starts. Restore is possible (stored data) → go to step 10.
10. **Cron:** In the Trash for 30 days? → yes: go to step 11.
11. **RivetMSP:** Revoke the agent device first. If that is refused or remote management is off, delete nothing and retry next day (security check) → device revoked: go to step 12.
12. **Database:** Asset deleted for good, audit row written
13. **You:** Archive an asset (Support Modify). Its agent keeps working → go to step 14.
14. **Cron:** Still archived 30 days later, not in the Trash, agent still live? → yes: go to step 15.
15. **RivetMSP:** Agent device is retired. The asset stays archived

*Note: No: it stays in the Trash until someone restores it or 30 days pass*
