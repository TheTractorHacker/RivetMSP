1. **You:** Open Administration, Maintenance, Update → go to step 2.
2. **RivetMSP:** Is PHP exec() available? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Check exec fails; no other check runs → go to step 14.
4. **RivetMSP:** Does git run as the web user? (security check) → no: go to step 5; yes: go to step 6.
5. **RivetMSP:** Check git fails; no other check runs → go to step 14.
6. **RivetMSP:** Is there a .git folder? (security check) → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** Check repo fails; no other check runs → go to step 14.
8. **RivetMSP:** Can git read the repository as the web user? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Check repo fails. Dubious ownership: Fix adds a system safe.directory. Any other read error: Fix says to check the web user can read .git. The next checks still run → go to step 10.
10. **RivetMSP:** Can the web user write to .git, objects, refs (heads, remotes), index, HEAD and FETCH_HEAD, where they exist? (security check) → no: go to step 11; yes: go to step 12.
11. **RivetMSP:** Check gitwrite fails; Fix says to set up the shared group. The next check still runs → go to step 12.
12. **RivetMSP:** Can the web user write to the app folder, includes, admin, vendor/composer and the two database-version files? (security check) → no: go to step 13; yes: go to step 14.
13. **RivetMSP:** Check treewrite fails; Fix says to give the shared group write access → go to step 14.
14. **RivetMSP:** Every failing check is shown together, each with its own Fix. Update App is refused if any of exec, git, repo, gitwrite or treewrite failed
