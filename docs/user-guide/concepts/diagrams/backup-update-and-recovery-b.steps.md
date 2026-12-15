This is the root update path (deploy/update.sh, also used by the page when the update helper is installed). Neither path can undo a database step; the pre-update backup is the way back.

1. **Cron:** Once a day after 03:00 (app time zone), fetch the update source and notify technicians if behind → go to step 2.
2. **You:** Press Update App on Administration > Update, or run update.sh as root → go to step 3.
3. **RivetMSP:** Was exactly one of a backup passphrase file or an explicit no-backup choice given? → neither or both: go to step 4; exactly one: go to step 5.
4. **RivetMSP:** Neither or both given: refused, nothing is touched
5. **RivetMSP:** Is the tooling root-owned and closed to other users' writes? (security check) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Refused with the reason; the program files and database are not touched
7. **RivetMSP:** With a passphrase file, run backup.sh first (it also makes the off-site copy when one is configured; if backup.sh exits non-zero, even only for the off-site copy, the update stops here). With the no-backup choice, no backup is taken → backup ok: go to step 8.
8. **RivetMSP:** Is the git folder free of other users' writes? (update.sh checks after the backup; the Update page helper, web-update.sh, checks before starting update.sh and update.sh checks again) (security check) → yes: go to step 10; no: go to step 9.
9. **RivetMSP:** Refused with the reason; the program files and database are not touched (a fresh backup is left behind only if a passphrase file was given)
10. **RivetMSP:** Move to the release channel branch (forward only) and git pull as the file owner → failed: go to step 11; ok: go to step 12.
11. **RivetMSP:** git pull failed (unreachable remote, missing fork remote, refused branch change, or git could not merge): stop, database untouched
12. **RivetMSP:** Refresh PHP libraries with composer install (skipped with a warning if composer.json or the composer command is missing; the update continues) → ok: go to step 14; failed: go to step 13.
13. **RivetMSP:** composer install failed: code is new, database not updated; fix and re-run. (A failed RMM PostgreSQL script restore after composer only warns)
14. **RivetMSP:** Add the settings key to config.php if the file has none → go to step 15.
15. **Database:** Apply every pending database step in order up to the latest version → failed: go to step 16; ok: go to step 17.
16. **RivetMSP:** A step failed or refused: code is new, database may be behind; investigate
17. **RivetMSP:** Reload PHP-FPM so old code is not served from cache → ok: go to step 19; failed: go to step 18.
18. **RivetMSP:** No PHP-FPM unit found or reload failed: code and database are updated but old bytecode may be served; reload by hand
19. **RivetMSP:** Update complete; check the Update page, then keep the pre-update backup
