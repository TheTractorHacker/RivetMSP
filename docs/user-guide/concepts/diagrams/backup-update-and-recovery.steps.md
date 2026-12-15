The timer, the drill and the alerts are separate steps. Each can fail on its own, so each one reports on its own.

1. **Cron:** The backup timer fires from 02:30 (up to 10 minutes of random delay) and runs backup.sh as root → go to step 2.
2. **RivetMSP:** Is the script copy owned by root and closed to other users? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with a syslog entry and a failed exit; the app is told the run failed when the web user can be resolved (best effort)
4. **Database:** Dump the database in one consistent snapshot, add uploads and a manifest → go to step 5.
5. **RivetMSP:** Encrypt with the passphrase file; archive readable by root only (security check) → go to step 6.
6. **Server:** Archive, its .sha256 checksum and a separate .settings-key file (stored data) → go to step 7.
7. **RivetMSP:** Is a usable off-site config present? (skipped with --no-offsite) → yes, usable: go to step 8; no config (warning logged) or --no-offsite: go to step 10; config unusable: go to step 9.
8. **Off-site storage:** Copy archive and checksum, check the size, prune old copies (outside service) → copied: go to step 10; failed: go to step 9.
9. **RivetMSP:** Copy failed or off-site config unusable (missing, insecure or unknown method): local archive kept, exit 3 → run still recorded: go to step 10.
10. **Database:** The run is recorded in the backup_runs table with the off-site result; the app raises backup.failed from that record (stored data) → go to step 11.
11. **Cron:** The drill timer fires from 03:30 (up to 5 minutes of delay), checks the checksum and decrypts to a private folder → go to step 12.
12. **RivetMSP:** Restore into a scratch drill_ database with an account limited to such databases (security check) → go to step 13.
13. **RivetMSP:** Compare schema, tables, row counts, one secret and uploads; drop the scratch copy → go to step 14.
14. **RivetMSP:** Did the drill pass? → yes: go to step 15; no: go to step 16.
15. **RivetMSP:** Result and measured restore time shown on Admin > Backup
16. **RivetMSP:** Drill failed: restore_drill.failed alert to the alert email or administrators, repeated at most every 24 hours
17. **Cron:** Separately, every 5 minutes cron.php runs the recovery watch (needs Enable Cron Job on), whether or not a drill ran → too old or no run: go to step 18.
18. **RivetMSP:** Newest good backup older than 26 hours: backup.stale alert; an enabled drill with no finished run for 48 hours: restore_drill.stale alert
