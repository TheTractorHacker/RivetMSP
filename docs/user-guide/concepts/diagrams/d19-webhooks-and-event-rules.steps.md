1. **RivetMSP:** Something happens: a ticket is created, a sign-in fails, an audit event is logged → go to step 2.
2. **RivetMSP:** Is the event name well formed (lower-case letters, digits, dot, underscore, 1 to 150 characters)? → yes: go to step 3; no: go to step 18.
3. **RivetMSP:** Queue one delivery job per switched-on webhook whose event list matches (up to 5 tries) → go to step 4.
4. **RivetMSP:** Queue one action job per switched-on rule whose event and conditions all match (up to 3 tries) → go to step 5.
5. **Database:** Job queue (stored data) → go to step 6.
6. **Cron:** A worker runs due jobs: right after the page responds, and from cron → webhook job: go to step 7; rule job: go to step 14.
7. **RivetMSP:** Webhook address checked again: https unless this destination allows http, public addresses plus your listed networks only (security check) → no: go to step 12; yes: go to step 8.
8. **RivetMSP:** Sign the body with the signing secret and send: 10 second timeout, no redirects, TLS verified → go to step 9.
9. **Receiver:** Your receiver checks the signature and answers (outside service) → go to step 10.
10. **RivetMSP:** Did it answer with a 2xx code? → yes: go to step 11; no: go to step 12.
11. **RivetMSP:** Delivered; the attempt is recorded under Deliveries
12. **RivetMSP:** Try again after 1, 5, 30 and 120 minutes → 5th try failed: go to step 13.
13. **RivetMSP:** After the last try the job is set aside as failed for good; retry it by hand
14. **RivetMSP:** Which action does the rule have: create a ticket, notify technicians or send a webhook? → send a webhook: go to step 15; ticket or notify: go to step 17; ticket or notify fails: go to step 19.
15. **RivetMSP:** Rule webhook address checked again: must resolve to a public address (or a listed network) (security check) → no: go to step 19; yes: go to step 16.
16. **RivetMSP:** Send the request: did the receiver answer 2xx (no timeout or error)? → yes: go to step 17; no: go to step 19.
17. **RivetMSP:** Action done; a rule-fired record (ok) is written to the audit log and never triggers rules
18. **RivetMSP:** Ignored: nothing is queued and the action carries on
19. **RivetMSP:** Rule action failed: a rule-fired record (failed) is written for each attempt; tried up to 3 times with the same waits, then set aside
