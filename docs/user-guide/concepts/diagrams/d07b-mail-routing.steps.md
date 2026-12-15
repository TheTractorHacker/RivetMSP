1. **RivetMSP:** A message that passed the checks needs a home → go to step 2.
2. **Database:** In-Reply-To or References match a Message-ID we stored? → yes: go to step 13; no: go to step 3.
3. **RivetMSP:** Subject carries [your prefix + number] of an existing ticket? → yes: go to step 13; no, or no such ticket: go to step 4.
4. **Database:** Known contact or client domain, same client, open ticket, last 7 days, subject 95 percent alike? → yes: go to step 13; no: go to step 5.
5. **Database:** Sender is a registered contact of one client? → yes: go to step 10; no: go to step 6.
6. **Database:** Sender's domain listed by exactly one client with Route inbound mail on? → yes: a contact is created: go to step 10; no: go to step 7.
7. **RivetMSP:** Mailbox queues unknown senders, and the address has none of daemon, postmaster, bounce, mta? → yes: go to step 8; no: go to step 9.
8. **RivetMSP:** Held under Requests as Unknown sender, for an admin to convert or dismiss
9. **RivetMSP:** No match: logged as ignored and left flagged. An address with those words is handled as a bounce: admins told, nothing held
10. **RivetMSP:** New ticket: Low priority, source Email, email notifications always on
11. **RivetMSP:** Sender is the ticket's contact or another contact of that client? (security check) → no: go to step 12; yes: go to step 15.
12. **RivetMSP:** Held under Requests as Not the ticket contact. Never added to the ticket
13. **RivetMSP:** Ticket already closed? → yes: go to step 14; no: go to step 11.
14. **Email server:** The sender, whoever they are, is emailed to open a new ticket; nothing is held and the reply is not added
15. **RivetMSP:** Quoted history stripped; reply added; ticket status set to Open; assigned technician told
