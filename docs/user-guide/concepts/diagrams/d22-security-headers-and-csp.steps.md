1. **Browser:** Asks for a page or file → go to step 2.
2. **Web server:** Is the address under /uploads/? → yes: go to step 3; no: go to step 4.
3. **Web server:** Send as a download with nosniff and a policy that allows nothing and sandboxes (security check) → go to step 10.
4. **RivetMSP:** Which area is the page in? → staff / admin / sign-in: go to step 5; guest: go to step 6; portal: go to step 7; viewer / report: go to step 8.
5. **RivetMSP:** Staff, admin and sign-in pages: frame denial, nosniff, referrer policy, nonce policy (security check) → go to step 10.
6. **RivetMSP:** Guest pages: same headers and nonce policy; Stripe page adds Stripe sources (security check) → go to step 10.
7. **RivetMSP:** Client portal: same headers; any queued policy gets a nonce added, else a fallback (security check) → go to step 10.
8. **RivetMSP:** File viewers and reports: each sends its own headers (most with a strict policy; the PDF viewer sends only nosniff, no-referrer and same-site framing, with no policy) (security check) → go to step 10.
9. **config.php:** Optional extra image sources and analytics switch (stored data) → go to step 5; go to step 6.
10. **Browser:** Blocks anything the policy does not allow
