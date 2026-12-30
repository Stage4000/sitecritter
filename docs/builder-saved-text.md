# Updating wording across a Builder website

To change a price, opening time or address, open the website's Builder as the customer. **Edit now** opens the most recently updated readable, unrestricted page. **Site design** opens the visual controls for shared styles, header and navigation, footer or site icon. Check the page name before making a change.

## Find a detail and check the result

1. Enter the old wording in **Find text across pages**. Use **Match case** or **Whole words** on the results page to narrow a search. The search uses literal text. For a page title or path, use the Pages filter instead.
2. Open a result in its own tab. A site setting takes you to the shared field in Site tools. For a page, the visual editor selects the first match in that field. Use **Find & replace** on a result page to review occurrences on just that page. You can undo or redo before saving.
3. Save the edit in its own editor. If a bookmark points to an older page revision, return to search and run it again. Check **Continue search** for more results. A group with no matches can still have more pages to check.
4. Run the search again to check the saved changes. Review the affected pages and shared settings in a checked release before publishing. Searching and following the links never save or publish changes.

In an open visual editor, **Search saved pages** carries the search and matching options to a separate tab. Other unsaved edits stay in their original tab. Save those changes before expecting them in the results. Without JavaScript, use the Builder search form and the ordinary page and settings links. Visual selection and replacement need the visual editor.

## Coverage and access

Search covers the latest saved page blocks, including list items, gallery captions, pricing details and enabled form wording. It also checks the website name, business details, basic footer text and default search listing. Review custom navigation, designed footers, individual page metadata, link destinations and image descriptions separately. The search skips members-only pages, draft-only blocks, disabled forms and unreadable revisions. It never searches submissions or older releases.

Results show one excerpt per matching field. Each request checks at most 20 pages and returns up to 24 matching page fields. Site settings appear in the first group. A partially searched page must still have the same saved revision to continue.

Search requires a direct customer session for the active enrolled website. It is unavailable during support access, staff preview or impersonation. Requests use the existing session and CSRF token. Search terms travel in the POST body. Editor links carry a revision and field position, never the search phrase or a replacement.
