# Knowledge Base

The Knowledge Base holds written how-to articles. A **Central** article is company-wide: your internal procedures, such as how to reset a password or onboard a client. A **client** article belongs to one client: that client's own quirks and instructions. Either kind can be shown to the client in the client portal.

| | |
|---|---|
| **Where to find it** | **Knowledge Base** in the main sidebar (all articles, Central and client), or **Support** → **Knowledge Base** inside a client (that client's articles plus every Central article). |
| **Who can use it** | Permission module **Knowledge Base** (`module_kb`). **Read** to view articles, versions and attachments. **Modify** to create and edit articles, upload attachments, add and delete embeds, import Word or PDF files, set the review schedule, restore versions, and add and edit categories. **Full** to delete articles and categories. |
| **Turn it on** | **Administration** → **Settings** → **Modules** → **Show Knowledge Base**. It is **off** by default. Give roles the Knowledge Base permission under **Administration** → **Roles**. |

## What it's for

Write a procedure once, find it from any ticket. Central articles keep your team consistent; client articles keep a client's special rules (never reboot the imaging server in the daytime) where the next technician will see them. Articles that help clients help themselves can be published to the portal.

## A quick tour

![The Knowledge Base list](images/documentation/13-01-kb-list.png)

*Figure 1 — The Knowledge Base, grouped by category.*

1. **Search.** Searches titles and the full text of articles.
2. **Category group.** Articles are grouped under their category with a count. Articles without a category show under **Uncategorized**, always last.
3. **Categories.** Opens the category manager.
4. **New.** **Article**, and under **Import**: **Word Doc** and **PDF**.
5. **Needs Review Only.** Shows only articles whose review date has passed.

Beside the search box are two filters: a category filter (**All Categories**, **Uncategorized** or one category) and a scope filter (**All Articles**, **Central (Company-wide)** or one client).

Each card shows the title, a preview, the scope badge (**Central** or the client name), an eye icon (a check means **Visible in client portal**, a crossed eye means **Hidden from client portal**) and the last-updated date. The three-dots menu has **View**, **Edit** and **Delete**. A yellow **Needs Review** badge marks overdue articles.

![Articles that need review](images/documentation/13-02-kb-needs-review.png)

*Figure 2 — **Needs Review Only** lists overdue articles.*

![Knowledge Base inside a client](images/documentation/13-03-kb-client-scope.png)

*Figure 3 — Inside a client, the list shows that client's articles plus all Central articles.*

### Reading an article

![An article page](images/documentation/13-04-kb-article.png)

*Figure 4 — An article page.*

1. **The article.** The reader shows the text, the scope badge and the update date.
2. **Details.** **Scope**, **Client Portal** (**Visible** or **Hidden**), **Last Updated**, and **Review Due** with the reviewer.
3. **Version History.**
4. **Review Schedule.**
5. **Upload Attachment.** Attachments are listed above it with **View**, **Download** and **Delete**.

The sidebar also has **Edit**, **Delete** and an **Embeds** card. Links to assets and other records are in the **Relationships** button of the article's **Edit** pop-up ([Relationships](12b-files-structured-docs-and-sharing.md#link-records-with-relationships)).

## Common tasks

### Write an article

1. Click **New** → **Article**.
2. Enter the **Title**. Choose the **Client** (leave as **Central (Company-wide)** for everyone), the **Category**, and **Visible to Client Portal** (**Yes** or **No**).
3. Write the **Content** in the editor.
4. Click **Create Article**.

![New article window](images/documentation/13-10-kb-new.png)

*Figure 5 — New Knowledge Base Article.*

Inside a client's Knowledge Base the **Client** is preset to that client.

### Edit an article

Open the article and click **Edit**. Every save keeps the previous text as a numbered version.

![Edit article window](images/documentation/13-05-kb-edit.png)

*Figure 6 — Editing an article.*

### Point to a credential safely

Type `[[credential:ID]]` in the text, where ID is the credential's number. The reader shows a **Reveal linked credential** button instead. The button opens the normal credential window, which checks the reader's Credentials permission and client access again, so a secret is never printed in the article. The link works for people who have access to that credential; others see the usual denial.

### Review dates

1. Open the article and click **Review Schedule**.
2. Set **Review Due Date** and a **Reviewer** (a technician).
3. Click **Save**.

![Review schedule window](images/documentation/13-06-kb-review.png)

*Figure 7 — Review Schedule.*

When the date passes, the article gets a **Needs Review** badge in lists and on its page.

### Version history

1. Open the article and click **Version History**.
2. Each row shows the version number, the editor and when it was saved, with **View** and **Restore**.
3. **Restore** brings that text back. It first saves the current text as a new version, so a restore can be undone. The editor shown on a row is the person who saved the next edit (the one who replaced that text), not the author of that stored text.

![Version history](images/documentation/13-07-kb-versions.png)

*Figure 8 — Version history of Password Reset Procedure.*

### Categories

Click **Categories** on the list. You can add a category with a **Name**, an optional **Parent Category** and a **Client**, edit it, or delete it. A sub-category appears under its parent with an arrow.

![Manage categories](images/documentation/13-08-kb-categories.png)

*Figure 9 — Manage Knowledge Base Categories.*

### Import from Word or PDF

1. Click **New** → **Import** → **Word Doc** (or **PDF**).
2. Choose the file; Word and PDF files up to 32 MB, or the server's PHP upload limit if that is lower. Optionally set a **Title**, **Client**, **Category** and **Visible to Client Portal**.
3. Click **Import Document**.

![Import Word document](images/documentation/13-09-kb-import-docx.png)

*Figure 10 — Import Word Document. The window warns that headings, lists, tables, links and images carry over but fonts, colors, sizes, columns, text boxes, footnotes and page headers do not.*

### Attachments and embeds

Use **Upload Attachment** for PDFs, images and other files (the allowed types are images, PDF, text, office files, zip, audio and video among others). **Add Embed** takes a small self-contained HTML tool (a calculator, a sizing sheet) with a **Name**, the **HTML** and a **Height**. Embeds run in a sandboxed frame with no access to the site's cookies or data.

![An article with an embed](images/documentation/13-11-kb-embed-article.png)

*Figure 11 — The Embeds card (1) on an article; the embed opens in its own sandboxed page.*

### How attachments, images and embeds are served

**In one minute.** Files and pictures in articles are not opened straight from the upload folder, which has no sign-in. They go through small endpoints that check who you are and which article the file belongs to on every request. A file you may not read looks like a missing file (a 404 or 403), not a locked one.

**Details.**

| Endpoint | What it serves | Who may open it |
|---|---|---|
| agent/kb_media.php | An attachment (`att`), an article's inline image (`a` and `f`) or an editor-pool image (`f`) | A signed-in technician. Attachments and article images need Knowledge Base (`module_kb`) Read and the article's client in their client list (an administrator, or a person with no client restriction, sees all). Editor-pool images need only a signed-in technician, because they are also used in ticket replies and have no article. |
| client/kb_media.php | The same three kinds, in the portal | A portal contact, only when the article is **Visible to Client Portal**, belongs to the contact's client or is company-wide, and is not archived. A pool image is served only if such an article uses it. |
| agent/kb_embed.php and client/kb_embed.php | An article's **Add Embed** HTML, in the frame on the article page | Same article rules as above, re-checked for the embed's own article. Any failure is a 404 so you cannot tell "no such embed" from "not yours". |

- All of them need **Show Knowledge Base** on ([settings reference](reference/05-portal-and-templates.md#knowledge-base-settings); the switch is also in [General settings](reference/01-general-and-appearance.md)); otherwise 404.
- Pictures (JPG, PNG, GIF, WebP, BMP, AVIF), PDFs and MP4, WebM, Ogg and QuickTime video open in the browser; every other type, and always HTML, XHTML, XML and SVG, downloads instead. The type is read from the file's contents, not its name. Adding `download=1` forces a download. Responses are not cached and carry a locked-down content policy.
- An embed runs in a sandbox: scripts are allowed, but it has no access to your cookies or the site's data, cannot load outside images, fonts or media (only data: ones), and cannot send data anywhere. A height outside 120 to 4000 pixels is replaced by 480 when you save the embed, and the viewer also clamps it to that range. An embed over 50 MB is refused.
- These endpoints do not use Redis.

<details><summary>Where this comes from in the code</summary>

| Item | Code |
|---|---|
| Access rules, agent | agent/kb_media.php; agent/kb_embed.php; agent/includes/kb_media_auth.php, function kbMediaClientAccessOk |
| Access rules, portal | client/kb_media.php (portal_article_scope); client/kb_embed.php |
| Open or download, file types | agent/includes/kb_media_serve.php, function kbMediaServe |
| Embed sandbox, height, size | agent/includes/kb_embed_serve.php, constants KB_EMBED_MIN_HEIGHT, KB_EMBED_MAX_HEIGHT, KB_EMBED_MAX_BYTES, function kbEmbedServe |

</details>

### Show an article to clients

Set **Visible to Client Portal** to **Yes**. Clients see **Knowledge Base** in the portal navigation (when the Knowledge Base module and the client portal are both on; portal sessions end when the portal is switched off) and can read the article. Articles set to **No** stay internal. The portal itself is covered in the portal guide.

## Reference

| Item | Notes |
|---|---|
| Scope | **Central** (company-wide) or one client |
| Portal visibility | **Visible** or **Hidden** per article |
| Review | Review Due Date and Reviewer; overdue articles are flagged **Needs Review** |
| Versions | The previous text is stored as a numbered version each time an article is edited |
| Word and PDF import | Up to 32 MB, or the server's PHP upload limit if that is lower |
| Credential token | `[[credential:ID]]` |

## Tips and good practice

- Keep Central articles short and procedural; put client-specific exceptions in client articles.
- Give every article a reviewer and a review date, then check **Needs Review Only** monthly.
- Never paste a password into an article. Use the credential token.
- Give **Modify** only to roles that should write, and **Full** only to roles that may delete articles or categories.
- The word "Central" appears on the badge and in the filter; "Company-wide" appears in the scope picker.

## Related guides

- [Architecture: live ticket updates and the Redis side channel](concepts/01-architecture-and-request-lifecycle.md)
- [Credentials and the vault](14-credentials-and-vault.md)
- [Assets](11-assets.md)
- Client portal guide
