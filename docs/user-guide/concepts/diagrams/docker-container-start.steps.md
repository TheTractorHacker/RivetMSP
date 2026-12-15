1. **Docker:** Starts the app container; the start script runs as root → go to step 2.
2. **RivetMSP:** Change the web user's numbers to DOCKER_UID and DOCKER_GID → go to step 3.
3. **RivetMSP:** Database port answers within about 60 seconds? → yes: go to step 4.
4. **RivetMSP:** Create the uploads sub-folders (each with an empty index.php if missing) and backups/; give uploads/ and backups/ to the web user → go to step 5.
5. **RivetMSP:** vendor folder missing? → yes: go to step 6; no: go to step 7.
6. **RivetMSP:** Run composer install without dev packages → go to step 7.
7. **RivetMSP:** No config.php, and both RESTORE_FROM and RESTORE_PASSPHRASE_FILE set? → yes: go to step 8; no: go to step 10.
8. **RivetMSP:** Write a placeholder config.php with random admin password, passed in the environment not the command line (security check) → go to step 9.
9. **RivetMSP:** Run restore script with the passphrase file → go to step 10.
10. **RivetMSP:** Hand over to the process supervisor → go to step 11.
11. **RivetMSP:** Redis, PHP-FPM, nginx and three cron loops run; the setup wizard shows if no config.php

*Note: If not, a warning is logged and start continues*
*Note: If setup_cli.php does not finish cleanly, an incomplete config.php is removed and start continues*
*Note: If restore.sh fails, config.php stays with setup still enabled, so /setup can retry; start continues*
