# Importing pages without losing later edits

Open **Website Builder → Site tools → Site import**. On an unpublished site with saved drafts, review the current pages and download anything you want to keep first. A saved content download is a private reference copy. Uploading it as JSON, even in a JSON ZIP, stops the import. For editable SiteCritter packages, use the separate project check on a fresh site.

* A compatible text-based JSON export or a single HTML file can replace all the draft pages, including earlier revisions. Use the confirmation checkbox only if you intend to replace them. Empty sites have no replacement prompt.
* An HTML ZIP needs an empty, unpublished Builder site. Third-party backup archives and editable SiteCritter projects use different formats.
* Previously published pages stay in place. Checked-release sites and sites awaiting publishing review keep their existing restrictions.

**Check file** is optional. It sends a temporary upload to the server without queuing it or changing the website. It lists up to five titles and paths from text-based JSON or single HTML files. ZIP checks only inspect the directory and show any HTML routes. They cannot verify the contents of a compressed file. With JavaScript disabled, use **Back to site import** and select the file again.

**Queue import** saves the source for processing. Open **Import history** in the Builder overview, then **Refresh status** before editing. This shows the ten most recent uploads. The label beside the shortcut describes the latest upload. If your plans change while the upload is still queued, use **Cancel queued import**. If someone saves a change or publishes before a replacement runs, the proposed replacement stops. Review the current pages before deciding whether to upload again.

When an upload finishes, **Import history** offers direct editor links for up to three unchanged drafts from the latest successful upload. Check the text, images and links, then save each draft. Saved changes retire its shortcut. **Review current pages** also works for older receipts and edited pages.

## Worker behavior

The server compares the owner's review with the current saved site and ordered page revisions while holding the site and page locks. Until completion, the pending import summary stores a comparison value bound to that site state and customer. It contains no page text. The worker locks the job, checks the current enrollment and target again and refuses changed or published targets before deleting any pages.

The queue message remains the original job identifier so cancellation and claim checks continue to work. A completed receipt replaces the pending comparison with the original parser summary. The report records the page and revision identifiers used for editor shortcuts. Replaying a completed, partial or cancelled job cannot replace later edits. Unfinished older jobs without a bound review stop even on an empty site because the owner at upload time cannot be verified. Check pending uploads before upgrading. A directly signed-in customer must upload the file again if they still want to import it.

No migrations or background rewriting of stored pages are required. Existing deleted revisions cannot be reconstructed from an import receipt.
