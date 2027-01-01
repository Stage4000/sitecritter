# Private webmail

The customer mailbox directory only offers **Open webmail** for explicitly bound services. The IMAPS client is read-only by default. It is separate from the staff Support inbox, customer website inquiries, mailbox provisioning and outbound mail. Leave all webmail settings empty unless an operator has approved the specific service and verified its mail server. This change does not turn on any mail service.

## Before binding a service

- Verify the canonical HTTPS `APP_URL` origin, secure session handling and PHP subprocess support. Disable request and response body capture for this route in proxies, tracing and error reporting. Every read uses the native mailbox password over same-origin HTTPS. The script holds it in tab memory while unlocked. Never provide a password in configuration.
- Verify that the trusted hostname matches `mail.host`, presents a valid certificate to the system CA store on port 993 and supports IMAP over TLS 1.2 or newer, SASL PLAIN inside TLS, EXAMINE, UIDVALIDITY and UID FETCH with BODY.PEEK. The local helper needs `/usr/bin/python3` and its standard library. Keep outbound access limited to approved destinations.
- In an authorized isolated environment bind `WEBMAIL_SERVICE_ID` to one approved email service and `WEBMAIL_IMAPS_HOST` to that exact hostname. Test with an existing synthetic active mailbox and direct customer session. Check a second customer, staff impersonation, service hold, password rotation during a read, unavailable server and hostname mismatch. Confirm that flags and unread state do not change. Test recovery after removing both settings. Removing the binding rejects further requests. It cannot recall content already displayed or downloaded.

### Multiple approved purchases

Use exactly one service setting. The original `WEBMAIL_SERVICE_ID` accepts a single approved service. For several approved email services on the same verified server, leave that field empty and use `WEBMAIL_SERVICE_IDS` with comma-separated decimal service IDs. For example, the disposable fixture uses `11,813,814`. Whitespace, aliases, duplicates, zero, overflow, wildcard entries and simultaneous settings disable the entire reader. No binding enables a server or grants customer access.

Test each direct customer's dashboard, mailbox settings and inbox URL. Verify that switching tenants, holding one service, changing the parent website and removing one binding deny the affected inbox without interrupting unrelated eligible access. The dashboard shows up to three recently created addresses per visible email service. **Saved mailboxes** reaches the full directory for that purchase. Each address needs a separate mailbox sign-in. Staff, assisted browsing and mixed-role accounts have no reader shortcuts.

To roll back, remove the list setting and restore only the previously approved single service and host. Ensure every process uses the same settings and recheck direct links. Active browser tabs may retain previously displayed content. Mail delivery and session revocation require their own acceptance.

## Mailbox settings

**Mailbox settings** opens the exact address on its own email service even if you started on a later directory page. **Show all mailboxes** returns to the full directory. The link carries the service and mailbox numbers only.

Only direct customers can get a webmail shortcut. For an explicitly bound service the directory checks the visible page in a single read. The directory uses the same tenant, parent website, domain, provisioning and address checks as recipient lookup, plus the mailbox session generation. A missing or failed lookup leaves settings available and withholds the shortcut. Opening or reading mail always checks current authority separately. The directory never retrieves a password hash or a stored mailbox path.

## Reading folders

Choose **Browse folders** next to Refresh to request the signed-in mailbox’s selectable folders. **Filter folders** matches any part of a path in this tab. Press Enter for a single match, or Tab through the results. Check the whole path before moving mail, especially when two folders share a name. Switching folders starts at the newest page, clears searches and keeps unsent drafts in this tab. Unread, Starred, paging, sender search and reply references apply to the current folder. The folder named Drafts on the server is separate from private tab drafts. Choose Inbox to return, even if folder discovery is unavailable.

The client requests a directory only on demand. Every non-Inbox read repeats LIST on the authenticated connection, matches the selected identifier to the exact current wire name and uses read-only EXAMINE. A missing choice cannot fall back to a similarly numbered message in Inbox. Opening Inbox still requires no LIST. No folder name travels in a URL. Lock clears the folder list and selected name.

The picker supports up to 100 entries, with top-level choices first. Nested paths can have up to eight components using the server’s slash or dot delimiter. Each ancestor must appear in the same LIST response with the matching delimiter. A container may have children without being selectable itself. Missing or ambiguous paths are omitted. Above 512 directory rows the client requests just the top level. The picker warns about incomplete results. A partial listing or a nested draft role prevents automatic draft placement. Check LIST and EXAMINE on the approved server before wider use. Browsing does not change subscriptions, flags, messages or folder names.

## Organizing a message

When approved, a toolbar below the sender lets the customer **Mark read**, **Mark unread**, **Star**, **Unstar** or **Move** the open message. Reading alone still preserves its flags. Choose a destination and confirm a move to apply it across devices. Moving a message into a folder with a retention rule can affect how long the server keeps it. A draft in this tab stays separate from a moved message.

A successful change updates the row or removes it from the current filtered list. If the result cannot be confirmed, choose **Refresh messages**. Check the source and the intended destination before deciding whether another action is necessary. Losing the tab or locking the session cannot undo a server operation already sent. The browser never repeats a write automatically.

### Operator acceptance

1. Leave `WEBMAIL_ACTION_SERVICE_IDS` empty for the existing read-only experience. In an approved isolated rehearsal, set it to a comma-separated subset of the current reader service IDs. A duplicate, malformed or unbound ID disables actions across the list. Reopen webmail after any binding change. Adding a reader never grants permission to change mail by itself.
2. Use two separate synthetic customer accounts and a second IMAP client. Verify reading preserves flags and starring preserves unrelated flags. Check each change in the second client. Confirm that a customer cannot organize the other account’s mail, even with a matching message number. Recheck service holds, credential rotation and mailbox reassignment.
3. Verify the mail server supports authenticated writable SELECT, UIDVALIDITY and single-message UID STORE. Moves also require MOVE, UIDPLUS and a matching COPYUID receipt. Test missing and read-only folders, quota refusal and an interrupted response. No copy-and-delete fallback or expunge is used. Confirm that recovery checks the server before another write.
4. Remove the action setting on every application process to withdraw write access. Recheck an already open tab and a new session. Refreshing the page returns to the reader. Existing messages and completed moves remain on the server.

The separate same-origin POST requires the current CSRF token, the original mailbox context, an explicit action, a single UID and the source folder’s UIDVALIDITY. It repeats direct owner and password checks. The helper resolves folder keys from a fresh authenticated listing, rejects missing or deleted messages and verifies each change. Keep requests, mailbox names, credentials and message content out of logs.

These are private test requirements. External delivery, deployed mailbox storage, send and attachment acceptance require separate evidence.

## Downloading an attachment

Open a message and expand **Attachments**. Approved files have a download button with their type and rounded size. Only download files from someone you trust. The browser saves a numbered copy to your device. Locking the mailbox cannot recall that copy. No attachment is opened in the reader. Check the original in your email app if a file is unavailable.

Leave `WEBMAIL_DOWNLOAD_SERVICE_IDS` empty to keep the names-only experience. For an authorized rehearsal, use a comma-separated subset of approved reader services on the same server. Invalid entries disable all downloads. This permission is independent of flag changes, moving messages and saving drafts. Withdrawing it takes effect on the next request.

- The reader offers up to the first 20 attachment names from a message up to 1 MiB. The download path accepts direct, base64-encoded files in multipart/mixed mail. Plain UTF-8 or ASCII text, JPEG and PNG are limited to 256 KiB per file. Named files require an extension matching the declared type. No nested mail, inline parts, archives, HTML or SVG. Images require matching detected type and dimensions up to 8,192 per side and 16,777,216 pixels total. These checks do not provide malware scanning.
- On an explicit download, the normal private POST repeats the owner, password, CSRF and service checks. It uses a fresh read-only IMAP connection. The key binds the account, mailbox generation, folder, UIDVALIDITY, UID, original message bytes and part position. Reopen the message after a change. No filename, password, attachment or key belongs in logs, URLs or server storage.
- Before enabling for a customer, rehearse duplicate names, unavailable files, service suspension, password rotation, another account and a revoked binding. Use a second client to confirm the unread flag. Sending files, mailbox quota and external delivery require separate acceptance.

## Customer boundaries

The inbox fetches up to 25 headers per page. Typing filters downloaded senders and subjects on the current page without a network request. Text previews show up to 64,000 characters from messages at most 1 MiB. Remote images, executable markup and attachment content are never rendered. Drafts stay in the tab until discarded, locked or left. An explicitly downloaded unsent draft remains on the device. Use an email app for sending, unsupported attachments, unlisted folders and larger messages.

## Working with drafts

### Keeping a draft in your mailbox

With mailbox saves approved, **Save a copy** stores the To and Cc addresses, subject and plain text as a new draft. A recipient is optional. You can save before you finish writing. A saved reply is a separate message without the original text, attachments or threading headers. No message is sent. **Download draft** and **Minimize** still work locally without saving to the mailbox.

After signing in again, open **Browse folders**, choose the drafts folder named on the save receipt and open the message. **Edit a copy** restores the addresses and text. Review the recipients. Saving again adds a new version and leaves the original intact. Discarding work from the tab never removes a server copy. Only supported plain text SiteCritter drafts can be reopened this way. Use your mail app for other formats or to remove older versions.

An unconfirmed save may have reached the mailbox. Choose **Minimize and browse folders** to check without losing your work. When the mailbox identifies one clear drafts folder, the picker tells you its name. This identifies the folder only. Check that the message is there.

**Resume draft** brings back your work and the last save result. Undoing changes to that version restores the result and prevents another identical save. This comparison uses only the latest submitted addresses, subject and text in the unlocked tab. Discarding the tab draft, locking or leaving clears that comparison.

The client never resubmits automatically. If the mailbox is full, download the draft or free space in your email app before trying again. All unsaved changes clear when you leave or lock the mailbox.

### Verifying draft storage privately

Leave `WEBMAIL_DRAFT_SERVICE_IDS` empty by default. An approved private test can use a subset of the action service IDs. An invalid entry, duplicate or out-of-scope ID disables saves for the entire subset. Removing a service disables further saves without deleting stored mail. Reopen the inbox after changing permissions.

- Require UIDPLUS and a complete directory with a single selectable top-level `\Drafts` folder. A folder named “Drafts” alone is insufficient. Validate server-side quota enforcement and APPEND permissions before approval.
- Confirm the application and proxy exclude the draft POST and IMAP literals from logs, caches and tracing. Allow the existing composer limits of 60,000 UTF-16 units of body text, 320 for the subject, one To and five Cc addresses. Unsupported input or a lossy MIME conversion fails before APPEND. The fixed helper receives at most 256 KiB on stdin in draft mode. Ordinary commands keep the 4 KiB limit.
- Verify the returned APPENDUID by opening the same folder read-only and checking UIDVALIDITY, the new UID, draft flag, recipients, subject and complete message bytes including the new Message-ID. Interrupt the reply after APPEND and confirm the UI tells the owner to check the mailbox. A server refusal for quota exhaustion must keep the writing in the tab.
- Repeat in a second client and with a different customer. Exercise a service hold and session rotation before another save. No local fixture proves live quota, device revocation, external delivery, SMTP submission or mailbox restore.

### Working in the current tab

**Write draft** starts a separate message. **Minimize** or Escape keeps your work in the unlocked tab. **Resume draft** opens a single draft. With several drafts, **Drafts** lets you choose by subject and recipient. Drafts with matching subjects and recipients have a number that stays with each draft in the tab. You can keep up to five at once. At the limit, open an existing draft, download a copy if you need it, and explicitly discard it to make room.

**Add Cc** adds one visible copy at a time. Type one address in To and up to five in Cc. Everyone can see the whole list, including every copy. Review the full addresses above Download draft. Edit recipients returns to the first address. Remove any unused copy with the button beside its label. Downloads require plain ASCII addresses of up to 254 characters and reject duplicates ignoring case. This check cannot verify who owns an address.

**Draft reply** never copies the original To or Cc list. Adding Cc closes the original message preview and leaves conversation headers out of the file. Removing all copies before minimizing restores the normal reply if To is unchanged. Minimizing with a copy makes this a separate draft, even if you remove that copy later.

**Draft reply** returns to the reply for that message. Two messages with the same sender and subject keep separate replies. Changing the recipient removes the conversation headers from the download. Minimizing with a changed recipient keeps the text as a separate message.

### Review a group or forward the text

**Reply all** opens an address review first. Check each To and Cc address. Cancel or press Escape to leave your drafts untouched. **Create group draft** fills in the sender and the other visible recipients. It excludes the signed-in mailbox and repeated addresses. A private reply stays separate. The group starts with no message text, files or conversation headers.

This action needs a single sender whose reply address matches, complete visible To and Cc lists, the mailbox itself on one of those lists and between one and five other recipients. If those checks fail, use your email app to check the original addresses. An alias does not establish that the mailbox was visibly addressed. No Bcc or private delivery address is used.

**Forward text** starts a separate draft only after confirmation. It copies the subject and the displayed plain text, without recipient fields, attachments or thread headers. You enter the recipient. Review any quoted addresses or private information inside the text itself. Partial and oversized messages cannot be forwarded here.

Both actions prepare drafts. Neither sends mail or creates a Sent copy.

### Leaving and locking

If you have a draft open or minimized, the tab warns you in the last minute before the ten-minute idle lock. Use the keyboard or tap the reminder to continue. The reminder does not extend the deadline. A sleeping or background tab may go straight to the lock screen when you return.

Download prepares an unsent message on your device. It does not send it or save it to a mail server. Locking, leaving the page or losing mailbox access clears every in-tab draft. A temporary service interruption leaves drafts in the unlocked tab. Access refusals and rate limits lock the tab even if the server returns an error page. A downloaded file remains on your device.

Following **Mailbox settings** in this tab with minimized drafts offers a chance to review them first. If you have writing to keep, **Download draft text** saves just the subjects and message bodies of your drafts in one local text file. This works before you have entered a recipient. It omits recipient fields, reply metadata and the original message. The file may contain private text you typed. Only keep it on a trusted device. Escape stays in webmail. **Clear drafts and leave** locks the mailbox and returns to settings. Closing or reloading the tab, using the browser’s Back button or selecting **Lock** still clears drafts immediately.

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
