# Editing search listings in Builder

Open **Search listings** from the Builder overview. A public saved page offers two paths.

* **Quick edit** changes the search title and description. Each field can use its default independently. The preview shows the effective page text. Search engines may display something different.
* **Edit listing** opens the full editor and works without JavaScript. Use it to change a page address, request that search engines skip a page or set up a link preview.

The overview omits restricted pages. Pages marked **Skip requested** keep their full-editor link. Skipping indexing does not make a page private.

## Review a group of pages

Filter by name, path, title or description. **To review** finds repeated titles and missing descriptions. The list checks repeated titles against all public, included listings, even when a search hides a match.

**Save draft** returns to the list. **Save and next** moves forward through the matching pages, skipping any that no longer need review. For example, changing a duplicated title can clear a warning on a second page. The listing counts and snippets update after a confirmed save. Use **Refresh page checks** when finished to reload the rest of the Builder overview. Refreshing clears the temporary filter.

If the draft changed elsewhere, compare the saved text and your edits. A field that both writers changed needs an explicit choice before another save. After an unconfirmed response, save again to check the draft. A matching retry requires no additional revision. Copy any unsaved text before leaving the page or signing in again.

## Compare with a checked release

On a published page with a checked release binding, choose **Compare with published**. This reads the selected release at the time of the request. It does not contact an outside search engine or report what a crawler indexed. Use a published field to copy its text into the editor. Undo that copy before editing the same field again or closing the comparison. Copying a default from the release makes the copied text an explicit page value. Use **Use default** to follow future site changes.

No comparison is available when the current public page, selected page revision, site destination or release integrity cannot be verified. There is no fallback to old release files or another page at the same address.

## Save and publication boundaries

The direct customer owner can use these operations. Staff sessions and account switches do not gain access. Reads and writes use the authenticated, CSRF-checked Builder route. Search terms and unsaved edits stay on the page.

Changed listings append a draft revision with the existing content document, change only search metadata and the current revision pointer, and record the service event and audit entry in one transaction. A stale full editor must reconcile before saving. Saving a listing never selects a release. Use the ordinary checked release review to publish when the site is eligible.

The updated **Neighborhood Auto Repair** and **Advisory Studio** samples are for new template installations. The installer preserves current pages and previously installed templates. Both original designs retain their local sample previews when the entire saved template matches the earlier edition. Edited or mixed editions use fictional sample text. Before publishing a sample, review the hours, scope of work, service options, contact questions and confirmation text. An inquiry records a message. Scheduling and approval remain separate.
