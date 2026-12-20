# Quick read for website messages

Open **Messages** for a website and choose **Quick read** beside a visitor inquiry. The reader stays on the current page of results. Use the previous and next buttons to move through those results. On a phone, **List** opens the same set of senders. On a keyboard, move focus within the sender list with the arrow keys, Home or End. Press Enter to read the focused message.

Reading leaves review status, folder and email alerts unchanged. **Open full message** goes to the existing detail screen, including its original return link. **Reply by email** opens the device’s email app with the visitor’s address. SiteCritter sends no email from the reader.

## Organize a selection

1. Check **Select** while reading. In **Organize** mode the reader and the list share the same selection. Selections last on this page only.
2. Choose **View selection** and check the names and receipt times. **Remove** drops an item from the proposed change.
3. Choose one action to mark the selection reviewed, mark it as needing review, or move it between Inbox and Archive. Escape backs out of the selection or mobile list, then closes the reader and restores focus to the original button.

A message moved or changed elsewhere can require a refresh. If a selected revision changes before the final submission, the existing batch action refuses the entire update. Recheck the list before trying again.

## Access and data handling

- Only a direct website customer session gets the reader. Administrators, customer support sessions and customer previews do not get this representation. No Builder enrollment is required.
- The list keeps its short excerpts. Opening a row requests a single receipt from the existing detail URL using `Accept: application/vnd.sitecritter.inbox-reader+json` and `X-SiteCritter-Revision`. The controller refreshes authentication and checks website access. The same database filters and page cursor used for the list establish membership. A stale revision or an item outside the page returns 409 without receipt contents.
- The response contains visitor contact details and a display label for email status. It excludes alert recipients, settings and retry controls. The reader uses plain text, discards prior details on navigation and does not persist private messages. The standard receipt link remains available without scripting.
- Final changes use the existing CSRF-protected inbox batch endpoint and its per-message revisions. The reader has no write endpoint of its own.

## Focused check

With the repository’s local Chromium, Playwright and Bootstrap browser fixtures configured, run

```sh
node --test --test-name-pattern='^Inbox reader' tests/Browser/FormsReceiptWorkflowTest.mjs
```

The suite uses synthetic submissions and checks the full route, contact privacy, keyboard flow, phone and desktop layouts, late and failed requests, conflicts between tabs, and the no-script path.
