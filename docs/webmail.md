# Private webmail reader

The customer mailbox directory only offers **Open webmail** for the explicitly bound service. This is a read-only IMAPS client, separate from the staff Support inbox, customer website inquiries, mailbox provisioning and outbound mail. Leave both settings empty unless an operator has approved the specific service and verified its mail server. This change does not turn on any mail service.

## Before binding a service

- Verify the canonical HTTPS `APP_URL` origin, secure session handling and PHP subprocess support. Disable request and response body capture for this route in proxies, tracing and error reporting. Every read uses the native mailbox password over same-origin HTTPS. The script holds it in tab memory while unlocked. Never provide a password in configuration.
- Verify that the trusted hostname matches `mail.host`, presents a valid certificate to the system CA store on port 993 and supports IMAP over TLS 1.2 or newer, SASL PLAIN inside TLS, EXAMINE, UIDVALIDITY and UID FETCH with BODY.PEEK. The local helper needs `/usr/bin/python3` and its standard library. Keep outbound access limited to approved destinations.
- In an authorized isolated environment bind `WEBMAIL_SERVICE_ID` to one approved email service and `WEBMAIL_IMAPS_HOST` to that exact hostname. Test with an existing synthetic active mailbox and direct customer session. Check a second customer, staff impersonation, service hold, password rotation during a read, unavailable server and hostname mismatch. Confirm that flags and unread state do not change. Test recovery after removing both settings. Removing the binding rejects further requests. It cannot recall content already displayed or downloaded.

## Mailbox settings

Only direct customers can get a webmail shortcut. For an explicitly bound service the directory checks the visible page in a single read. The directory uses the same tenant, parent website, domain, provisioning and address checks as recipient lookup, plus the mailbox session generation. A missing or failed lookup leaves settings available and withholds the shortcut. Opening or reading mail always checks current authority separately. The directory never retrieves a password hash or a stored mailbox path.

## Customer boundaries

The inbox fetches up to 25 headers per page. Typing filters downloaded senders and subjects on the current page without a network request. Text previews show up to 64,000 characters from messages at most 1 MiB. Remote images, executable markup and attachment content are never rendered. Drafts stay in the tab until discarded, locked or left. An explicitly downloaded unsent draft remains on the device. Use an email app for sending, attachments, other folders and larger messages.

## Working with drafts

**Write draft** starts a separate message. **Minimize** or Escape keeps your work in the unlocked tab. **Resume draft** opens a single draft. With several drafts, **Drafts** lets you choose by subject and recipient. Drafts with matching subjects and recipients have a number that stays with each draft in the tab. You can keep up to five at once. At the limit, open an existing draft, download a copy if you need it, and explicitly discard it to make room.

**Draft reply** returns to the reply for that message. Two messages with the same sender and subject keep separate replies. Changing the recipient removes the conversation headers from the download. Minimizing with a changed recipient keeps the text as a separate message.

Download prepares an unsent message on your device. It does not send it or save it to a mail server. Locking, leaving the page or losing mailbox access clears every in-tab draft. A temporary service interruption leaves drafts in the unlocked tab. Access refusals and rate limits lock the tab even if the server returns an error page. A downloaded file remains on your device.

## Search older mail

Press **/** to focus search. Type a name, sender address or part of a subject. Choose **Sender**, **Subject** or **Both**. Typing and switching fields filter the downloaded page locally. Down Arrow moves to results. Arrow keys, Home and End move focus without opening mail. Enter opens the focused message.

To go beyond this page, press **Enter** in search or choose **Search all pages**. Search applies to the selected Inbox, Unread or Starred view. The result label stays visible while paging and switching views. A new submitted search replaces the previous one. **Clear page filter** or Escape inside the search box removes local text while keeping the last confirmed mailbox search. Press Escape again in the empty box or choose **Clear mailbox search** to return to the unfiltered view. Locking or leaving clears both the local filter and the mailbox search.

While reading, **Search sender** searches the Inbox for the displayed From address when it fits in search. A mail server can match any part of a sender header, including the display name. A match does not establish sender identity. Reply-To can be different.

Only explicit mailbox searches and navigation within those results send the term. The term goes in the same protected POST as a read. It never goes in a URL, saved history or browser storage. The operator must verify that IMAP server logs also protect search data. Confirm UTF-8 literal support for both FROM and SUBJECT searches before enabling an operator-approved binding. If the server refuses either criterion, the reader preserves the previous view instead of reporting a partial match or a false empty inbox. Searching message bodies and attachments is outside this reader’s scope.

The offline browser tests exercise synthetic account scope, the MIME reader, a private TLS socket pair and browser behavior. They do not certify a deployed IMAP service, sender delivery or operational readiness.
