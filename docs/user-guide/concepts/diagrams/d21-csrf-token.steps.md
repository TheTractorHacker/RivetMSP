1. **You:** Sign in (password, passkey, single sign-on or remember-me) → go to step 2.
2. **RivetMSP:** Make a new random token and keep it in your session (stored data) → go to step 3.
3. **RivetMSP:** Put the token in every form and in the page for scripts → go to step 4.
4. **Browser:** You click Save, Delete or another action; the token is sent back → go to step 5.
5. **RivetMSP:** Is a token sent, and does it match the session's token? (security check) → no: go to step 6; yes: go to step 7.
6. **RivetMSP:** Refused: warning shown, nothing changed, back to the start page
7. **RivetMSP:** Check module permission and client access (in most handlers this runs after the token check; a few upload endpoints check permission first) (security check) → allowed: go to step 8.
8. **RivetMSP:** Make the change and write the activity log entry where the action logs one (security, configuration and money actions also go to the audit trail when auditing is on)
