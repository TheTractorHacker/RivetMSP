1. **RivetMSP:** Something sends an email: a reply, a notice, an invoice → go to step 2.
2. **RivetMSP:** Names a ticket whose Email notifications switch is off? → yes: go to step 3; no: go to step 4.
3. **RivetMSP:** Dropped before it is queued (unless the agent chose Email this reply anyway)
4. **Database:** Queue row saved with its own Message-ID and the ticket id (stored data) → go to step 5.
5. **Cron:** Enable Cron Job on and an SMTP provider chosen? → no: go to step 6; yes: go to step 7.
6. **Cron:** The job exits; mail waits in the queue
7. **Cron:** Rows stuck in sending for over 10 minutes go back to queued → go to step 8.
8. **RivetMSP:** Sender and recipient addresses valid, recipient domain has an MX record? (security check) → no: go to step 9; yes: go to step 10.
9. **RivetMSP:** Marked failed for good: no retries, app notification
10. **RivetMSP:** Send over SMTP with Auto-Submitted, X-Auto-Response-Suppress and X-RivetMSP-Auto headers; at most 120 a minute → go to step 11.
11. **Email server:** Server accepts the message? → yes: go to step 12; no: go to step 13.
12. **RivetMSP:** Marked sent
13. **RivetMSP:** Was that the 5th failed attempt? → yes: go to step 15; no: go to step 14.
14. **RivetMSP:** Wait 5, 15, 60 or 240 minutes after failure 1, 2, 3 or 4, then try again (address checks run again; the first failure raises an app notification) → go to step 8.
15. **RivetMSP:** Gave up: one alert, Outbound email gave up. The send button on the failed row resets it to queued
