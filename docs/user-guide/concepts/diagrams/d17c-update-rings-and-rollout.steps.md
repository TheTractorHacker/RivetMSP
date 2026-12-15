1. **Agent:** Check in and report the running agent version → go to step 2.
2. **RivetMSP:** Pick the ring: the ring a policy sets, else the device's own ring → go to step 3.
3. **RivetMSP:** Active release in an allowed ring, for this operating system and CPU? (pilot device: pilot and stable; stable device: stable only) → no: go to step 7; yes: go to step 4.
4. **RivetMSP:** Newer than the running version, and the running version at least the release's Min version? → no: go to step 7; yes: go to step 5.
5. **RivetMSP:** Version not on this device's list of failed updates? → no: go to step 7; yes: go to step 6.
6. **RivetMSP:** Fixed bucket 0 to 99 for this device and version is below the release's Rollout %? → no: go to step 7; yes: go to step 8.
7. **RivetMSP:** No update in the answer; the agent keeps its version
8. **RivetMSP:** Take the highest version that passed; a hosted file needs an https service URL → go to step 9.
9. **RivetMSP:** Offer carries the package SHA-256 signed with the instance key (and the release signature, if stored) (security check) → go to step 10.
10. **Agent:** Ask agent_update for the file, with its device token → go to step 11.
11. **RivetMSP:** Is this the release offered to this device, file size and SHA-256 intact, right executable type, under 10 downloads an hour (needs Redis)? (security check) → no: go to step 12; yes: go to step 13.
12. **RivetMSP:** 404 when this is not the release offered; 429 over 10 downloads an hour; 503 when the stored file is missing, damaged or the wrong platform (a wrong-platform file is also switched off)
13. **Agent:** Check the signature, install, and report ok, failed or rolled back at the next check-in → go to step 14.
14. **Database:** A failed or rolled-back version is skipped for this device until the release is published again (not for a wrong-platform failure) (stored data)
