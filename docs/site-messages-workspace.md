# Website messages: first daily-operations workspace

Historical increment note: the later disabled-by-default email-alert workflow and
expanded transaction profile are documented in [Forms email alerts](forms-email-alerts.md).

The original PR24 source-only slice adds a customer's Messages inbox at `/services/{id}/forms`
and a readable message detail at `/services/{id}/forms/{submissionId}`. No builder
enrollment is required to read an existing site's stored messages. Edit website
appears only when the existing BuilderEnrollmentPolicy allows it.

Message queries bind the current customer, service and website. A message linked
to a page must match that same website. When page replacement removes the link,
a message remains available if it has a recorded source page ID and title.
Foreign or absent services return a generic unavailable page. Owned suspended sites retain read access to saved messages, matching the existing
service overview; this grants no publishing or dispatch authority. Timestamps
are labelled as website time without assuming UTC or performing a conversion.
That original increment introduced no new schema, roles, security policy, provider
integration, or delivery operation. The current workflow adds email-alert settings
and historical status UI; see [Forms email alerts](forms-email-alerts.md).

Newest-first cursor pages contain at most 25 messages, plus an Older messages
link when needed. Detail links preserve the page cursor for Back to messages;
Newest messages returns to the first page. The original PR24 slice had no read/unread state,
archive, reply composer, deletion, email notification, or email sending. Contact
addresses are escaped plain text, not executable links. IP addresses and user
agents are excluded from the workspace projection. Existing stored-message data
and website publication remain untouched.

## Inbox and archive

Use **Archive message** on a message after you have handled it. The **Archive**
folder retains the message and its email-alert history. **Restore to inbox**
moves it back to the inbox. Folder links and pagination return you to the same
folder when you finish reading. Archive and restore check your current account,
website and the message version. A stale tab prompts you to review the current
status. These actions save state and a minimal audit record together. The
receipt, submitted contact details and email-alert workflow retain their own
lifecycles.

Replacing Builder pages preserves existing inbox and archived messages and
their email-alert history. The original page ID and title stay with each new
message so it can still show where it came from. Older messages use the page
title available during the upgrade, when the saved page and message belong to
the same website.

## Novice workflow acceptance checklist

Website Overview has an **Open message inbox** link, including for custom sites.
Overview and the Builder show recent Inbox messages. Each preview opens the
message detail, where the owner can read the submitted text and contact details.
Archiving removes the preview from both pages and keeps it in Archive.

Automated Chromium checks use synthetic contacts and the application routes.

- Open Inbox from Overview on a phone with JavaScript off. Follow **Website overview** from the empty Inbox.
- Open an older message by keyboard, read multiline content and contact details, and return to the same cursor before choosing **Newest messages**.
- Find the archived message only in Archive. Verify that a site without Builder enrollment still has the Inbox link.
- Locate the recovery link for an unavailable message. On a desktop with 200% text scaling, verify that long content wraps, keyboard focus is visible, and the return link is at least 44px tall.

The assisted novice session remains open. Ask a site owner to find Inbox, open a
new and an older message, explain the delivery status, copy the sender address,
and demonstrate Archive and Restore without guidance. Record where the owner
hesitates and whether they can recover from an unavailable link.

## Review saved messages

Review is an explicit team-visible status on a saved website receipt. Opening
a message, reading an email, or browsing the list never changes it. Customers
can mark a receipt reviewed or return it to Needs review; the selected folder,
email delivery status, and saved customer message stay the same. The review
filter combines with the existing date, source page, search and email alert
filters before pagination. Folder totals remain unfiltered. A stale open tab
can never silently overwrite an intervening review or folder change: both use
the same inbox revision, and the change and its audit record commit together.

## Work through a review queue

An empty inbox links to Builder when the website has it, and to email alert
settings for the owner. A previously used inbox with everything archived
links to the archive instead.

In either folder, choose **Start review** to open the first visible message
that needs review. This keeps the current search, source page, dates, email
alert filter and page cursor. The shortcut is available to owners viewing
their own account, including on websites without Builder.

* **Mark as reviewed** keeps the current message open.
* **Mark reviewed & open next** saves the current review and opens the next
  older match. If another tab already reviewed it, the server finds the next
  remaining match. With no older match, the owner returns to the results.
* **Read next message** skips ahead without saving. **Back to messages**
  returns keyboard focus to the row while it still matches the filters.

The server checks the current receipt and looks up the next matching ID in
the review transaction. A stale revision, a receipt outside the selected
results or a failed audit leaves the owner on the original message. Reviewing
never replies to a visitor, retries email delivery or changes folders.
