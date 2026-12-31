# Private webmail reader

The customer mailbox directory only offers **Open webmail** for explicitly bound services. This is a read-only IMAPS client, separate from the staff Support inbox, customer website inquiries, mailbox provisioning and outbound mail. Leave both settings empty unless an operator has approved the specific service and verified its mail server. This change does not turn on any mail service.

## Before binding a service

- Verify the canonical HTTPS `APP_URL` origin, secure session handling and PHP subprocess support. Disable request and response body capture for this route in proxies, tracing and error reporting. Every read uses the native mailbox password over same-origin HTTPS. The script holds it in tab memory while unlocked. Never provide a password in configuration.
- Verify that the trusted hostname matches `mail.host`, presents a valid certificate to the system CA store on port 993 and supports IMAP over TLS 1.2 or newer, SASL PLAIN inside TLS, EXAMINE, UIDVALIDITY and UID FETCH with BODY.PEEK. The local helper needs `/usr/bin/python3` and its standard library. Keep outbound access limited to approved destinations.
- In an authorized isolated environment bind `WEBMAIL_SERVICE_ID` to one approved email service and `WEBMAIL_IMAPS_HOST` to that exact hostname. Test with an existing synthetic active mailbox and direct customer session. Check a second customer, staff impersonation, service hold, password rotation during a read, unavailable server and hostname mismatch. Confirm that flags and unread state do not change. Test recovery after removing both settings. Removing the binding rejects further requests. It cannot recall content already displayed or downloaded.

### Multiple approved purchases

Use exactly one service setting. The original `WEBMAIL_SERVICE_ID` accepts a single approved service. For several approved email services on the same verified server, leave that field empty and use `WEBMAIL_SERVICE_IDS` with comma-separated decimal service IDs. For example, the disposable fixture uses `11,813,814`. Whitespace, aliases, duplicates, zero, overflow, wildcard entries and simultaneous settings disable the entire reader. No binding enables a server or grants customer access.

Test each direct customer's dashboard, mailbox settings and inbox URL. Verify that switching tenants, holding one service, changing the parent website and removing one binding deny the affected inbox without interrupting unrelated eligible access. The dashboard shows up to three recently created addresses per visible email service. **Saved mailboxes** reaches the full directory for that purchase. Each address needs a separate mailbox sign-in. Staff, assisted browsing and mixed-role accounts have no reader shortcuts.

To roll back, remove the list setting and restore only the previously approved single service and host. Ensure every process uses the same settings and recheck direct links. Active browser tabs may retain previously displayed content. Mail delivery and session revocation require their own acceptance.

## Mailbox settings

Only direct customers can get a webmail shortcut. For an explicitly bound service the directory checks the visible page in a single read. The directory uses the same tenant, parent website, domain, provisioning and address checks as recipient lookup, plus the mailbox session generation. A missing or failed lookup leaves settings available and withholds the shortcut. Opening or reading mail always checks current authority separately. The directory never retrieves a password hash or a stored mailbox path.

## Reading folders

Choose **Browse folders** next to Refresh to request the signed-in mailbox’s selectable top-level folders. Switching folders starts at the newest page, clears searches and keeps unsent drafts in this tab. Unread, Starred, paging, sender search and reply references apply to the current folder. The folder named Drafts on the server is separate from private tab drafts. Choose Inbox to return, even if folder discovery is unavailable.

The client requests a directory only on demand. Every non-Inbox read repeats LIST on the authenticated connection, matches the selected identifier to the exact current wire name and uses read-only EXAMINE. A missing choice cannot fall back to a similarly numbered message in Inbox. Opening Inbox still requires no LIST. No folder name travels in a URL. Lock clears the folder list and selected name.

The picker supports up to 100 top-level entries. It omits nonselectable containers and warns when entries exceed the limit or cannot be represented safely. Check LIST and EXAMINE on the approved server before wider use. No subscriptions, flags, messages or folder names are changed.

## Customer boundaries

The inbox fetches up to 25 headers per page. Typing filters downloaded senders and subjects on the current page without a network request. Text previews show up to 64,000 characters from messages at most 1 MiB. Remote images, executable markup and attachment content are never rendered. Drafts stay in the tab until discarded, locked or left. An explicitly downloaded unsent draft remains on the device. Use an email app for sending, attachments, nested folders and larger messages.

## Working with drafts

**Write draft** starts a separate message. **Minimize** or Escape keeps your work in the unlocked tab. **Resume draft** opens a single draft. With several drafts, **Drafts** lets you choose by subject and recipient. Drafts with matching subjects and recipients have a number that stays with each draft in the tab. You can keep up to five at once. At the limit, open an existing draft, download a copy if you need it, and explicitly discard it to make room.

**Add Cc** adds one visible copy at a time. Type one address in To and up to five in Cc. Everyone can see the whole list, including every copy. Review the full addresses above Download draft. Edit recipients returns to the first address. Remove any unused copy with the button beside its label. Downloads require plain ASCII addresses of up to 254 characters and reject duplicates ignoring case. This check cannot verify who owns an address.

Recipients are never copied from the original To or Cc list. Adding Cc closes the original message preview and leaves conversation headers out of the file. Removing all copies before minimizing restores the normal reply if To is unchanged. Minimizing with a copy makes this a separate draft, even if you remove that copy later.

**Draft reply** returns to the reply for that message. Two messages with the same sender and subject keep separate replies. Changing the recipient removes the conversation headers from the download. Minimizing with a changed recipient keeps the text as a separate message.

If you have a draft open or minimized, the tab warns you in the last minute before the ten-minute idle lock. Use the keyboard or tap the reminder to continue. The reminder does not extend the deadline. A sleeping or background tab may go straight to the lock screen when you return.

Download prepares an unsent message on your device. It does not send it or save it to a mail server. Locking, leaving the page or losing mailbox access clears every in-tab draft. A temporary service interruption leaves drafts in the unlocked tab. Access refusals and rate limits lock the tab even if the server returns an error page. A downloaded file remains on your device.

## Continue reading

**Message details** shows header addresses for the open message. Webmail displays up to eight addresses each for To and Cc. An incomplete or invalid list is labeled. These headers do not verify the sender or identify the delivery account. The reader omits Bcc and delivery headers. Opening details does not contact a server, change reply recipients or create a group reply.

**Find in message** searches only the text you can read in the open message. Type a word or phrase and use Enter or Shift and Enter to move between matches. Escape closes the search. Your phrase stays in this tab and clears when you close search, leave the message or lock the mailbox. It does not search attachments or omitted text.

Use **Next message** or **Previous message** in the reader. The counter shows the position on this page. At an edge, the highlighted arrow requests the adjacent page and opens its nearest message. A typed page filter stays local and stops at the last matching row. Use **Search all pages** to move through mailbox results. Nothing is prefetched.

If a read fails temporarily, **Try again** requests that message again. When the inbox has changed, refresh the list to review the available messages. If the last message on a previous page has moved, webmail keeps your current place to avoid skipping messages.

**Search sender** keeps one return point in this unlocked tab. Choose **Return to message** in the results to recheck the previous page, restore its filters and open that exact message. If the message has moved off the page or the mailbox identity has changed, webmail does not substitute a different message. A new sender search replaces that return point. Clearing or replacing the search, changing views, locking or leaving clears it.

When drafting a reply, choose **Review original** to read the open message alongside your words. The reference is available only while that same message is open and the recipient matches. Minimize or change the recipient to close it. Your download includes only the text you write.

## Search older mail

Press **/** to focus search. Type a name, sender address or part of a subject. Choose **Sender**, **Subject** or **Both**. Typing and switching fields filter the downloaded page locally. Down Arrow moves to results. Arrow keys, Home and End move focus without opening mail. Enter opens the focused message.

To go beyond this page, press **Enter** in search or choose **Search all pages**. Search applies to the selected Inbox, Unread or Starred view. The result label stays visible while paging and switching views. A new submitted search replaces the previous one. **Clear page filter** or Escape inside the search box removes local text while keeping the last confirmed mailbox search. Press Escape again in the empty box or choose **Clear mailbox search** to return to the unfiltered view. Locking or leaving clears both the local filter and the mailbox search.

While reading, **Search sender** searches the Inbox for the displayed From address when it fits in search. A mail server can match any part of a sender header, including the display name. A match does not establish sender identity. Reply-To can be different.

Only explicit mailbox searches and navigation within those results send the term. The term goes in the same protected POST as a read. It never goes in a URL, saved history or browser storage. The operator must verify that IMAP server logs also protect search data. Confirm UTF-8 literal support for both FROM and SUBJECT searches before enabling an operator-approved binding. If the server refuses either criterion, the reader preserves the previous view instead of reporting a partial match or a false empty inbox. Searching message bodies and attachments is outside this reader’s scope.

The offline browser tests exercise synthetic account scope, the MIME reader, a private TLS socket pair and browser behavior. They do not certify a deployed IMAP service, sender delivery or operational readiness.
