# Security headers and the content security policy

## In one minute

Every page RivetMSP sends carries a few instructions for the browser that limit what the page may do. The main one is the **content security policy** (CSP): a list of where a page may load scripts, images and connections from. If an attacker manages to put a script into a page, the browser refuses to run it, because it does not carry the secret one-time code (the **nonce**) that RivetMSP creates fresh for each page view.

Other headers stop another site from showing RivetMSP inside a frame (**frame denial**), stop the browser from guessing what a file is (**nosniff**), and limit how much of the address is passed on when you click a link (**referrer policy**).

Different parts of RivetMSP send slightly different policies: the staff screens, the sign-in page, guest links, the client portal, file viewers and the uploads folder. This page lists which is which. You can change very little: extra image sources and an analytics switch in `config.php`.

## How it works

![A flow chart: uploads get a download-only policy from the web server; staff, guest, portal and viewer pages each get their own headers from RivetMSP; the browser blocks anything the policy does not allow](diagrams/d22-security-headers-and-csp.png)

<details><summary>Where this comes from in the code</summary>

| Step | Code |
|---|---|
| 2, 3 | uploads/.htaccess (Apache); deploy/templates/itflow-locations.conf, location `^~ /uploads/` (nginx); docker/nginx.conf, same location |
| 4 | the page-level files below |
| 5 | includes/header.php (staff and admin pages, through agent/includes/inc_all.php and admin/includes/inc_all_admin.php); login.php |
| 6 | guest/includes/inc_all_guest.php; guest/guest_download_file.php; guest/guest_pay_invoice_stripe.php; includes/csp_policies.php, function sendGuestSigningHeaders (guest/worksheet_sign.php, guest/outtake_sign.php) |
| 7 | client/includes/header.php; includes/csp_policies.php, function portalFallbackCsp; the `header("Content-Security-Policy: default-src 'self'")` line at the top of most client/*.php pages |
| 8 | agent/includes/kb_media_serve.php; agent/includes/kb_embed_serve.php; agent/pdf_view.php; agent/client_compliance_report.php; admin/compliance_report.php; api/v1/docs.php; agent/post/rmm_remote_tools.php |
| 9 | includes/csp_policies.php, functions cspImgSrc, cspConfiguredImgSources, cspCloudflareScript, cspCloudflareConnect |

</details>

### The same flow as text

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

## Details

### The headers, and what each protects

| Header | What it does |
|---|---|
| Content security policy | Lists the places a page may load content from. A directive not listed falls back to `default-src`. |
| Script nonce | A random 16-byte code made for every page view and added to the policy as `'nonce-...'`. Inline scripts run only if they carry it. This is why the policy needs no `'unsafe-inline'` for scripts. |
| `X-Frame-Options: DENY` | No other page may show this page in a frame. Protects against click-jacking. |
| `X-Content-Type-Options: nosniff` | The browser must trust the declared file type, so an upload cannot pass as a script. |
| `Referrer-Policy: strict-origin-when-cross-origin` | Links to other sites get only the site name, not the full address (which can contain a record id or key). |

### Which pages send which policy

| Area | Headers sent by the application |
|---|---|
| Staff and admin screens | Frame denial, nosniff, the referrer policy above, and a CSP: everything from the site itself (`default-src 'self'`); scripts from the site or with the nonce; styles from the site or inline (`style-src 'unsafe-inline'`, so inline styles stay allowed); images from the site, `data:` and `blob:`; fonts from the site or `data:`; connections to the site only. |
| Sign-in page | The same headers and CSP, without a separate font rule (fonts follow `default-src`, the site itself). |
| Guest links (view, accept, pay, approve, shared files) | The same as the sign-in page. The rate link sends no page of its own: it records the rating and redirects to the ticket page, which sends these headers. The pay-by-card page replaces the policy with one that also allows Stripe's script (js.stripe.com), a frame from js.stripe.com only and a connection to Stripe's API; it has no separate image rule, so images there come from the site only. |
| Public signing pages (worksheet and outtake signing) | The same headers and CSP as other guest pages, plus `frame-ancestors 'none'` in the policy. |
| Client portal | Frame denial, nosniff and the referrer policy. Most portal pages first name a plain `default-src 'self'` policy (a few add `img-src 'self' data:`); the portal header then re-sends it with a script nonce added. A page that queues no policy gets a built-in one (every such page, not only the saved-card page): site-only defaults; scripts from the site or with the nonce, plus js.stripe.com; inline styles; images from the site, `data:`, `blob:` and any `https:` address; fonts from the site or `data:`; connections to the site and api.stripe.com; frames from js.stripe.com and hooks.stripe.com; `object-src 'none'`, `base-uri 'self'`, `form-action 'self'` and `frame-ancestors 'none'`. The nonce is added to a queued policy only when it has no `script-src`; one that already has `script-src` is sent unchanged. |
| Uploaded files (`/uploads/`) | Sent by the web server, not by PHP: `Content-Disposition: attachment` (a download, never shown in the browser), nosniff and the policy `default-src 'none'; sandbox`. Images used inside pages still show. Frame denial, the referrer policy and `Permissions-Policy` on uploads come only from the Docker nginx file; Apache's `uploads/.htaccess` and the bare-metal nginx snippet send only the download header, nosniff and the policy. |
| Knowledge-base and ticket media | Own policy: nothing is allowed (`default-src 'none'`, no scripts, no frames, no forms); a video shown inline adds `media-src 'self'`. Also `Referrer-Policy: no-referrer` and no caching. |
| Embedded knowledge-base pages | Sandboxed with scripts allowed only inside the sandbox, no network connections, images, fonts and media from `data:` only, and may be framed only by the same site (`frame-ancestors 'self'`). |
| PDF viewer | nosniff, `Referrer-Policy: no-referrer`, `Cache-Control: private, no-store` and `X-Frame-Options: SAMEORIGIN` (so the same site may frame it). It sends no Content-Security-Policy. |
| Compliance reports, API documentation page | `default-src 'none'; style-src 'unsafe-inline'; frame-ancestors 'none'` and frame denial. |
| Remote-tools file download | `default-src 'none'; sandbox`, nosniff, attachment. |

Background calls (the `ajax.php` and similar post files) send `nosniff` only where the code sets it; they carry no page policy of their own because they return data, not pages. Not verified for every such file.

### What the web server adds

The application does not send `Strict-Transport-Security` or `Permissions-Policy`. These come from the web server files shipped with RivetMSP:

- The nginx site template sends HSTS (`max-age=63072000; includeSubDomains`) only for installs that end HTTPS themselves (the block marked direct TLS). Behind a front proxy, set HSTS on the proxy. The Docker nginx file sends no HSTS at all.
- The shared rules file and the Docker nginx file send `Permissions-Policy: geolocation=(), microphone=(), camera=()`, nosniff, frame denial and the referrer policy for the API description file; Docker sends them for the whole site.

### Settings that change it

Both are keys in `config.php`, read when each page is built. See [Config file and environment variables](../operators/08-config-and-env-reference.md).

| Key | Effect |
|---|---|
| `$config_csp_img_src` | Adds image sources to the staff, sign-in, guest and public signing page policies. Only plain `https://` origins are accepted, with optional `*.` and port; anything else is silently dropped. The default is the site, `data:` and `blob:`. It does not change the client portal, the Stripe card page or the file viewers. |
| `$config_csp_cloudflare_insights` | When true, adds Cloudflare's analytics script address and connection address to the staff, sign-in, guest and public signing policies, and also to the guest Stripe pay page. Off by default. |

Nothing on a settings screen changes these headers. Reference chapters have no entry for them because they are not screen settings.

### What goes wrong

| Symptom | Cause and fix |
|---|---|
| A logo or picture from another site does not show | Its origin is not in `$config_csp_img_src`, or is not `https://`. Add it and reload; check the browser console for a policy message. |
| Every file under `/uploads/` answers 500 on Apache | `mod_headers` is off, on purpose. See [Apache](../operators/03-hardening-and-web-routes.md#apache). |
| An uploaded SVG or HTML file downloads instead of opening | By design. |
| Your own page cannot embed RivetMSP in a frame | Frame denial. Only the embedded knowledge-base viewer and the PDF viewer allow framing, and only by the same site. |
| An analytics tag is blocked | Not allowed unless it is the Cloudflare beacon switched on above. |

### Who can change it

Whoever can edit `config.php` on the server, or the web server files. No role in the application can.

## Related guides

- [Hardening and web routes](../operators/03-hardening-and-web-routes.md)
- [Config file and environment variables](../operators/08-config-and-env-reference.md)
- [Portal and guest access](04-portal-and-guest-access.md)
- [Sign-in and sessions](03-sign-in-and-sessions.md)
- [Architecture and the request lifecycle](01-architecture-and-request-lifecycle.md)
