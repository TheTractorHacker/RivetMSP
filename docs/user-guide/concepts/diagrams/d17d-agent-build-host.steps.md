1. **You:** Administrator asks for a build: version, source ref, and whether to publish automatically → go to step 2.
2. **RivetMSP:** Version higher than every hosted and GitHub version, ref allowed, no other open build of it, fewer than 3 open builds? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with the reason in words; nothing is queued
4. **Database:** Build job queued (stored data) → go to step 5.
5. **Build host:** Poll with the build host token; only this server is called, never the other way round (security check) → token accepted: go to step 6.
6. **Build host:** Claim the job (15 minute lease), build in Docker, send progress → go to step 7.
7. **Build host:** Upload the files in 1 MiB chunks, then call complete → go to step 8.
8. **RivetMSP:** Files re-assembled and re-hashed; hashes match the list; executable type, CPU and embedded version right? (security check) → no: go to step 12; yes: go to step 9.
9. **RivetMSP:** Publish automatically? → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Published, to the chosen ring and rollout, as the requesting administrator (automatic) or the administrator who presses Publish (manual)
11. **You:** Build waits as built for 7 days; press Publish → go to step 10.
12. **RivetMSP:** Job failed; files in the quarantine folder are removed
