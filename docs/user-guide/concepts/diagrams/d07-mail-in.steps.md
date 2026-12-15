Applies to every mailbox type. The sender verdict is worked out first and used at the Hold step.

1. **Cron:** The mail reader runs for each active mailbox → go to step 2.
2. **Email server:** Fetch each unread message: Microsoft 365 over Graph, others over IMAP (outside service) → go to step 3.
3. **RivetMSP:** Set aside earlier after repeated failures? → yes: go to step 4; no: go to step 5.
4. **RivetMSP:** Skipped and marked read
5. **RivetMSP:** Apply attachment size limits; virus scan if switched on (security check) → go to step 6; processing throws an error: go to step 16.
6. **RivetMSP:** Read the provider's sender verdict: top Authentication-Results header from a trusted server (security check) → go to step 7.
7. **Database:** Message-ID already imported? → yes: go to step 8; no: go to step 9.
8. **RivetMSP:** Logged as duplicate; message moved out of the inbox
9. **RivetMSP:** Auto-reply, out of office, bounce or our own mail looping back? (security check) → yes: go to step 10; no: go to step 11.
10. **RivetMSP:** Logged as suppressed. No ticket, no reply. A bounce also tells admins
11. **RivetMSP:** Sender over the hourly cap (default 20)? (security check) → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Held under Requests as Rate limited (up to 50 per sender per hour, no attachments); further mail is only logged. One alert per sender per alert window (default 6 h)
13. **RivetMSP:** Sender verification set to Hold, and sender not verified or not checked? (security check) → yes: go to step 14; no: go to step 15.
14. **RivetMSP:** Mail that would be filed by itself is held under Requests as Unverified sender
15. **RivetMSP:** Go on to routing: reply, new ticket or Request
16. **RivetMSP:** An error while processing is counted per message; at the failure limit (default 3) it is set aside: moved to ITFlow-Quarantine (an unplaceable message is flagged and marked read in place) and admins are alerted

*Note: Warn (the default) files mail as usual and drops Cc watchers unless the sender is Verified. A note is left for Not verified mail; for Not checked mail only when Cc watchers were dropped (replies: at most once a day per sender). Off skips the verdict.*
