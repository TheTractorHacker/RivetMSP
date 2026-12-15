1. **You:** Save a secret, for example a mail password or an API key → go to step 2.
2. **RivetMSP:** Is the v3 stage on? (the config.php flag if set, otherwise a key file is present) → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Does the key file hold a usable active key? (security check) → no: go to step 5; yes: go to step 6.
4. **RivetMSP:** Is the config.php key present? (security check) → no: go to step 5; yes: go to step 7.
5. **RivetMSP:** Refuse to save: a secret is never stored in cleartext
6. **RivetMSP:** Seal as v3:<key id>: with AES-256-GCM under the active key; the authenticated context is the purpose plus a name (security check) → go to step 8.
7. **RivetMSP:** Seal in the older ENC2 form under the config.php key → go to step 8.
8. **Database:** Store the sealed value (stored data) → go to step 9.
9. **RivetMSP:** Later, a page or job needs the secret → go to step 10.
10. **RivetMSP:** Is the key id in the key file, and does the seal verify? (security check) → no: go to step 11; yes: go to step 12.
11. **RivetMSP:** The value reads as empty; one error per kind of failure is logged per request
12. **RivetMSP:** Use the secret. Where the caller supports it, an old-format value is saved back as v3
