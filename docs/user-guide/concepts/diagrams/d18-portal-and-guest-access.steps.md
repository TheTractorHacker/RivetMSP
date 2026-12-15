Guest links and the portal are separate: a guest link needs no sign-in at all, and a portal sign-in does not unlock guest links.

1. **You:** Open an emailed link, or sign in to the client portal → go to step 2.
2. **Browser:** A guest link or the portal? → guest link: go to step 3; portal: go to step 9.
3. **Database:** Do the record id and the secret key in the link both match exactly? (security check) → no: go to step 8; yes: go to step 4.
4. **Database:** Shared item only: switched on, not expired, views left? (security check) → no: go to step 8; yes: go to step 5.
5. **RivetMSP:** Show that one record. No sign-in is needed and nothing is signed in → go to step 6.
6. **RivetMSP:** You press Accept, Pay, Sign, Rate or Approve: is the record in a state that allows it? (security check) → no: go to step 8; yes: go to step 7.
7. **RivetMSP:** Action recorded and visible to your provider
8. **RivetMSP:** Refused: an Oops page, a short error message, or a message that it can no longer be changed
9. **RivetMSP:** Portal switched on, and password or single sign-on identity right? (security check) → no: go to step 13; yes: go to step 10.
10. **RivetMSP:** Every request: contact and client active, password unchanged, under 8 hours idle and 24 hours in all? (security check) → no: go to step 13; yes: go to step 11.
11. **RivetMSP:** Do the contact's Primary, Billing and Technical ticks allow this page? (security check) → no: go to step 13; yes: go to step 12.
12. **RivetMSP:** Page shown, limited to this one client
13. **RivetMSP:** Signed out or sent to the sign-in page, or back to Home for a page the ticks do not allow
