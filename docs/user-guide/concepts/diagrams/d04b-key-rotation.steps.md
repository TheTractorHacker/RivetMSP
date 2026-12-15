1. **You:** Dump the database and take an offline copy of the key file → go to step 2.
2. **You:** keys_cli add-key: a new key is added and made active → go to step 3.
3. **RivetMSP:** New values are sealed with the new key; old values still open → go to step 4.
4. **You:** rewrap_cli --dry-run: see what would move → go to step 5.
5. **RivetMSP:** rewrap_cli moves values to the new key in batches, with one audit entry per column → go to step 6.
6. **You:** Did it finish clean and does status --inventory show every value on the new key? → no: run again: go to step 5; yes: go to step 7.
7. **You:** Take a fresh offline copy; keep the old key for one backup cycle → go to step 8.
8. **RivetMSP:** retire: does any stored value still use this key? (security check) → yes: go to step 9; no: go to step 10.
9. **RivetMSP:** Refused. With --force those values become unreadable
10. **RivetMSP:** The old key is removed from the key file → go to step 11.
11. **You:** Take another offline copy; delete the keys.json.bak files
