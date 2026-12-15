# Portal and guest access

## In one minute

People outside your team reach RivetMSP in two ways. The **client portal** is for contacts at your clients: they sign in and see only their own client's data. **Guest links** are private web addresses you send by email: whoever holds the link can see that one record and do one thing with it (pay, accept, sign, rate, approve), with no sign-in.

Because a guest link is the only key, treat it like a password. It is long, random and unique to the record, but anyone you forward it to can use it.

Neither can reach the technician screens, and a portal sign-in does not open guest links.

## How it works

![A flow chart with two tracks: a guest link is checked for a matching id and key, then shown and acted on; a portal sign-in is checked for method, active accounts, time limits and the contact's ticks](diagrams/d18-portal-and-guest-access.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 3 | guest/guest_view_invoice.php, guest_view_quote.php, guest_view_ticket.php, guest_view_change.php (key matched with BINARY); guest/guest_view_item.php (item_key) |
| 4 | guest/guest_view_item.php and guest/guest_download_file.php (item_expire_at, item_active, item_view_limit); includes/share_views.php, claimSharedItemView |
| 5 | guest/includes/inc_all_guest.php (own security headers, no login include; includes session_init.php, so a session cookie starts) |
| 6, 7, 8 | guest/guest_post.php; includes/billing_guards.php, quoteCanBeAnswered; guest/guest_ajax.php and guest_pay_invoice_stripe.php (invoice status) |
| 9 | login.php, client flow; client/login_microsoft.php; client/login_oidc.php; includes/security_policy.php, secPortalEntraBind |
| 10 | client/includes/check_login.php; includes/security_sessions.php, secPortalSessionAlive and secPortalSessionVersionOk |
| 11 | client/includes/check_login.php (contact flags); each client/*.php page header |

</details>

### The same flow as text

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

## Details

### Portal: how contacts sign in

| Method | How it works |
|---|---|
| Local password | Uses the shared sign-in page. No second step, no passkey. The password follows the same minimum length as staff (see [Minimum length](../reference/04-users-roles-and-security.md#minimum-length)). Stored with Argon2id when set through reset. |
| Microsoft Entra | Sign-in at Microsoft. RivetMSP matches the Microsoft sign-in name to the contact's email, then binds the account to one Microsoft identity (directory plus object id) at the first sign-in. Later sign-ins from any other directory or object are refused, even with the same sign-in name. |
| OpenID Connect | Any standards-compliant provider, with PKCE. The provider subject is matched to the contact. With email linking on, a contact with no subject yet is linked at the first sign-in by a verified email, once. Requiring a verified email is a setting that is on by default and can be turned off. Single sign-on contacts bypass the local-password throttles, which apply only to the password form. |

**Entra tenant pinning.** Under Administration, Settings, Access and communication, Identity provider, **Entra tenant (ID or domain) for the client portal sign-in** limits Microsoft sign-in to one tenant. With it blank, any work or school Microsoft tenant can reach the sign-in and only the sign-in name identifies a contact, and the settings page says to set a tenant. **Approved Entra directories** lists the directories allowed to make a first binding when no tenant is pinned. A directory that is not approved cannot claim a contact; this stops whichever tenant signs in first from taking a client's contacts. **Bound directories** shows how many contacts each directory holds, with a **Reset** that unbinds them. A change of the contact's email or sign-in method also clears the binding. See [Portal Entra tenant and approved directories](../reference/04-users-roles-and-security.md#portal-entra-tenant-and-approved-directories) and [Portal SSO: email linking](../reference/04-users-roles-and-security.md#portal-sso-email-linking).

**Turning the portal off** (Administration, Settings, General, Modules, **Enable Client Portal**) refuses every portal sign-in (each Microsoft and OpenID flow checks the setting again on the server) and ends open portal sessions on their next request. A contact who is archived, or whose client is archived, loses the session the same way.

### Portal: sessions

- Idle for 8 hours, or 24 hours since sign-in, ends the session. Neither is a setting. Background requests do not extend the idle time.
- A password change, a password reset, an administrator setting a new password, or a change of sign-in email or method signs out every open session of that contact. It also cancels any unused reset link.
- Portal sessions are not listed under Active sessions. That list is for staff.
- Password reset: the link works for 1 hour. At most 10 reset requests per IP address per hour (when Redis is on) and 3 reset emails per e-mail address per hour. Every answer reads the same whether or not the address exists. Only contacts with a local password can use it.

### Portal: what each contact sees

The contact's ticks decide the pages. **Primary** sees everything. **Billing** sees invoices (including the unpaid invoices page), quotes, recurring invoices and saved payment methods. **Technical** sees assets, contacts, contracts, documents, domains, certificates and all of the client's tickets. A contact with no ticks sees their own tickets, the request menu and the knowledge base. A page the contact may not open sends them back to the home page with a notice. There are no roles beyond these ticks. See [Client portal](../32-client-portal.md).

### Guest links: what each one is and can do

| Link | Created when | Expires | What the holder can do |
|---|---|---|---|
| Invoice | The invoice is made | Never | View and download the invoice. Pay online (when Stripe is set up) while the status is not Draft, Paid, Cancelled or Non-Billable. |
| Quote | The quote is made | The quote's own expiry date limits answering, not viewing | View and download. Accept or decline while Sent or Viewed, up to the end of the expiry date (the buttons disappear from the page at the start of that date). Upload files while the quote is open or accepted (at most 5 files per request, 20 per quote, 10 requests per 10 minutes per address). |
| Ticket | The ticket is made | Never | View public replies, reopen or close a ticket that is resolved and not yet closed, rate a closed ticket. |
| Customer satisfaction rating | No separate link: the star links use the ticket's own key | Never | Works only while Customer satisfaction (CSAT) is switched on. One click on a star rates a closed ticket; the first rating wins; a rating below the low-rating threshold reopens the ticket and alerts staff. |
| Task approval | A client approval is requested on a task | Until decided | Approve that task. |
| Change approval | A change that needs client approval | Until decided | Approve or reject while still pending. |
| Shared item | You share a document, file or credential | 1 hour (default), 1 day, 1 week or 1 month, as you choose | View it. The **Delete after view** switch limits the link to one view. |
| Device pickup form and worksheet signing | The form is created | Never; works once | Fill in and sign once. |

How keys work:

- The link carries the record number and a 32-character random key (about 192 bits). The 32-character key must match exactly, including upper and lower case.
- Device pickup and worksheet signing links use a 64-character random token and stop working once signed.
- Guest actions need no sign-in and no CSRF token: the key is the authorisation. Guest pages send their own security headers (no framing, a strict content policy).
- Credential shares are encrypted on the server with a one-off key. The key sits after the `#` in the link, which browsers do not send to the server, and the recipient's browser decrypts the password locally. Anyone you send the full link to also gets the key. If someone copies the link without it, the page says the key is missing.
- Used-up and expired shares are deleted by the daily job, after which the link says there is no item.
- Task approval links change state on a plain GET once someone has the approval address, so a link prefetcher could trigger them. Rating links are one-click and work from a plain link, so an email scanner that opens all five star links can record the first one it opens.
- Viewing a quote marks it Viewed and tells staff, at most once an hour per quote. Every view still writes a history row with address, system and browser. An item share view creates a notification on every page load, even after the view limit is used.
- Guest pages start a PHP session cookie (HttpOnly, SameSite Lax), but nobody is signed in by it.

### Calendar feed links: how a link is checked

![Calendar feed: how a link is checked](diagrams/calendar-feed-link-check.png)

#### The same flow as text

1. **Calendar app:** Asks for the feed address with its token → go to step 2.
2. **RivetMSP:** Is the token at least 32 letters and digits long? (security check) → yes: go to step 3; no: go to step 7.
3. **RivetMSP:** Does the token's fingerprint match an active, non-archived staff user? (security check) → yes: go to step 6; no: go to step 4.
4. **RivetMSP:** Is Legacy calendar feed links still accepted? (security check) → ended: go to step 7; accepted: go to step 5.
5. **RivetMSP:** Is this an old-style link of an active staff user whose window is still open? (security check) → yes: go to step 6; no: go to step 7.
6. **RivetMSP:** Send that user's appointments (read-only)
7. **RivetMSP:** Answer 401 Unauthorized


### What can go wrong

| Symptom | Likely cause |
|---|---|
| "Oops, something went wrong" | The link was cut off or changed (case matters), or the record was deleted. |
| "No item to view" or "cannot be viewed at this time" | The share expired, was deactivated, has used its views, or cannot be viewed (disabled, view limit, bad item type). Create a new share. |
| "This quote can no longer be changed" | The quote is not Sent or Viewed, or its expiry date has passed. |
| Pay button missing or refused | The invoice is Draft, Paid, Cancelled or Non-Billable, or Stripe is not set up. |
| "Invalid!!" or "This change can no longer be decided" | The key does not match, or the change or task was already decided. Other short messages: "Incorrect URL.", "Cannot find/approve that task". |
| A contact is bounced to Home | Their ticks do not allow that page. |
| Microsoft sign-in refused | The directory is not approved, or the account is bound to a different Microsoft identity. Reset the binding under Identity provider. |

To undo a share, click the red **Deactivate Link** icon in the Shared items list on the client's Overview. It deletes the share, so the link then says there is no item. A guest link for an invoice, quote or ticket has no switch: change the record's state, or archive or delete it.

## Related guides

- [Client portal](../32-client-portal.md) and [Guest links](../33-guest-links.md): the screens, step by step.
- [Sign-in and sessions](03-sign-in-and-sessions.md): staff sign-in, second step and sessions.
- [Settings reference, Identity provider](../reference/04-users-roles-and-security.md#identity-provider) and [Client Portal Branding](../reference/05-portal-and-templates.md#client-portal-branding).
- [Payments, AutoPay and Stripe](../17-payments-autopay-stripe.md): how online payment is recorded.
- [Security controls overview](21-security-controls-overview.md): why guest links, the API and MCP do not use the CSRF token.
