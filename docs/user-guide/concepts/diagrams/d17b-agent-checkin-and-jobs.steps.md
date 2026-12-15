1. **Agent:** Check in every 300 seconds by default, with a sequence number, readings and check results → go to step 2.
2. **RivetMSP:** Device token valid, device not revoked or retired, under 40 check-ins a minute (needs Redis)? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with an error code (401, 403, 413, 422, 426, 429 or 503). Readings are not stored; a rejected timestamp is noted on the device
4. **Database:** Same sequence number seen before? → no: go to step 6; yes: go to step 5.
5. **Database:** Only last-seen is updated; readings are not stored twice → go to step 6.
6. **RivetMSP:** Store readings and inventory; open or close alerts; answer with next check-in time, jobs waiting and any update offer → go to step 7.
7. **RivetMSP:** Device linked, no suspension in force, and the agent announced the run context? (security check) → yes: go to step 8; no: go to step 12.
8. **Agent:** Fetch the signed job, check the signature, run it in the chosen context, report the result → go to step 9.
9. **RivetMSP:** Did the job run in the context that was asked for? (security check) → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Result stored; job shows its true final state
11. **RivetMSP:** Job stored as failed (context mismatch); the output is kept as evidence
12. **RivetMSP:** No job sent. Not linked: nothing offered. Execution suspended: script jobs cancelled. Context not announced: job fails as context_unsupported
