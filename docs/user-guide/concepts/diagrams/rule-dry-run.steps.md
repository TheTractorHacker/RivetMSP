1. **You:** Press Test, Check against a recent event, or Save and test → go to step 2.
2. **RivetMSP:** Are you an administrator, is it a POST, is the CSRF token valid? (security check) → no: go to step 3; yes: go to step 4.
3. **RivetMSP:** Refused with an error message; nothing is evaluated
4. **RivetMSP:** Take the rule from the form (even unsaved) or from the saved rule → go to step 5; rule or event gone: go to step 7.
5. **You:** Which event do you check against? → sample: go to step 8; recent: go to step 6.
6. **Database:** Read the chosen ticket or recorded event (the drop-down lists the latest 8) (stored data) → go to step 8; record deleted: go to step 7.
7. **RivetMSP:** Event or rule no longer exists: error message, nothing evaluated
8. **RivetMSP:** Build the event data: sample values or the chosen real event → go to step 9.
9. **RivetMSP:** Compare each condition as text; a field the event lacks never matches → go to step 10.
10. **RivetMSP:** When the conditions match: fill the {placeholders} and describe what the action would do → go to step 11.
11. **RivetMSP:** When the conditions match, Send a webhook only: is the address allowed by the network rule? (security check) → yes or not a webhook: go to step 12; no: shown as blocked: go to step 12.
12. **You:** See matched or not; when matched, would run, the action text and the address verdict; the event data used
