# Inline Builder draft saves

An existing page's **Save draft** action keeps its editor open when the enhancement
is available. Creating a page still uses the native form. Missing JavaScript,
fetch, browser features or the enhancement asset leaves the native save and leave
warning available. Both draft-save buttons and Refresh preview have 44px targets.

The same scoped POST route retains authorization, CSRF, submitted-data limits,
enrollment and mandatory saved-revision checks. The service returns a receipt
captured while the transaction holds the page lock; the transaction commits
before returning it. The receipt identifies the service, page, previous revision
and committed revision as decimal strings. A request nonce binds the response to
that browser operation. Canonical title, address and SEO metadata come from the
same write and replace only fields unchanged since submission. Receipts never
include authored body content, credentials or a subsequently fetched revision.
JSON responses are private/no-store.

One save may run at a time while inputs remain editable. The acknowledgement
advances only the matching revision and establishes the submitted form as the
saved baseline. Newer typing, block changes, section order and media selections
remain untouched and unsaved until another explicit save. A stale save returns
409 without a replacement revision. Validation retains fields and associated
help. Unconfirmed responses, access loss, timeouts or history restoration pause
saving and offer a separate fresh saved copy for comparison. There is no automatic
retry, stored browser draft or silent adoption of another writer's version.

Saving does not publish or regenerate public files. The existing preview,
quality report and revision list describe the editor's loaded snapshot. The
enhancement hides an outdated quality score and explains how to refresh preview
or open a fresh saved copy. This avoids presenting a loaded report as validation
of a newer inline save.

Routed SQLite/browser tests exercise the real controller, transaction, views and
assets using a disposable published site and synthetic authentication. Published
file hashes and publication pointers are compared after requests. Tests cover
typing during a save, validation correction, stale writes, uncertain receipts,
late rollback and commit failure, access loss, separate-tab comparison, history,
native fallback and page-leave protection. MariaDB tests exercise committed
receipt fields and competing saves. These component tests do not establish real
host authentication, native hosting or human/device/screen-reader acceptance.

## Review and recover edits

On an existing page, choose **Review changes** to check what changed since the editor finished loading or the last draft save confirmed in this tab. Adding or removing a block leaves later unchanged blocks out of the list. A reordered block can show its earlier position. The comparison uses content and sequence. Identical copies are interchangeable because the page does not store an editing history for each individual block.

**Review text** opens a read-only comparison of changed writing. It includes headings, body text and structured entries such as highlights, answers and prices. **Before** refers to the earlier state in this tab. **In this tab** shows the latest edit. Links, image paths, access settings and formatting have no copy controls. Use **Go to edit** on a current block to return to its settings. Removed content has no edit destination.

If another save wins or confirmation fails, keep the editor open. Use the fresh copy link, check the website and page, and bring across the wording you want to keep. **Copy text** writes only the chosen words after a click. When the clipboard is unavailable, select the text and use your device’s copy command. Closing the comparison keeps your changes. It cannot adopt another revision or send a save. A paused editor stays paused. Native forms keep their existing recovery links when scripts are unavailable.

### Keep several edits together

In **Review changes**, open **Keep my writing** to check the latest wording from the passages you changed. It appears for two or more passages, or one when saving is paused. Each entry identifies its page field or block and passage. Use **Copy all** or **Download .txt** to take the words with you. If clipboard access is unavailable, select the words and use your device’s Copy command.

Check for private details first. The note can contain unpublished writing, including descriptions, draft blocks and any addresses you typed into prose. It omits link destinations, the page address, photos, settings, cleared fields and earlier wording. Use **Review text** on an individual change to retrieve removed words. The comparison starts when the editor finishes loading or a save is confirmed, so earlier unsaved work already on the page may be missing.

Keep the tab open. Check the signed-in account and saved page in the other tab before pasting the parts you want. The text file cannot restore a design. Opening the note creates no server request or persistent browser draft. The editor never resubmits a paused save.

### Fix writing that is too long to save

A short passage can need more space in some languages. For a length rejection, the server names the block and field and reports the actual UTF-8 size. Use **Go to block** in the page editor when available. It opens the matching entry, including a particular question or package feature. For a single field, check the size while you shorten it. Photo settings can open at the block. The guide never cuts text, changes a limit or retries your save. After editing, choose **Save draft** again.

### Bring selected writing into a newer draft

When another save gets there first, keep the paused tab open. From the visual editor choose **Review in page editor**, then **Recover writing in a new tab** when available. Check the page name. Each row shows the saved wording and the words in the paused tab. Select only the passages you want. **Use selected writing** makes one undoable block edit in the fresh tab. Closing or pressing Escape leaves the page alone.

Review the rest of the original tab before leaving. Titles, addresses, settings, photos, button labels, formatted paragraphs, draft-only sections and removed text need separate review. Repeated or moved wording may be unavailable. If both tabs changed a passage, the saved wording stays protected. Use **Review changes** in the original to copy individual parts. Always check the block and field before selecting a passage. There are no permanent IDs for repeated entries.

Save explicitly in the fresh tab, then review the saved preview. Another intervening save can still cause a conflict. Publication is a separate decision.

This comparison requires an eligible direct customer on an unrestricted saved block page, two tabs in the same browser session and browser support for local tab messaging. An acknowledged conflict can offer it. Expired sessions, uncertain receipts, native forms and legacy layouts retain manual comparison. A short-lived, one-use channel is scoped to the editor, customer, site and session. Only an opaque random rendezvous ID travels in the fragment. Only changed typed passages, their earlier wording and matching context are compared in memory. There is no clipboard read, persistent storage, new server endpoint, background retry or automatic save.
