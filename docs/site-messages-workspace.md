# Website messages: first daily-operations workspace

Historical increment note: the later disabled-by-default email-alert workflow and
expanded transaction profile are documented in [Forms email alerts](forms-email-alerts.md).

The original PR24 source-only slice adds a customer's Messages inbox at `/services/{id}/forms`
and a readable message detail at `/services/{id}/forms/{submissionId}`. No builder
enrollment is required to read an existing site's stored messages. Edit website
appears only when the existing BuilderEnrollmentPolicy allows it.

Every message query binds current customer, service and website, and joins the
message's page to that same website. Foreign or absent services have
a generic unavailable page rather than leaked identifiers/errors. Existing
recent-message queries also enforce page/website binding. Owned suspended sites retain read access to saved messages, matching the existing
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

## Novice workflow acceptance checklist

Automated fixture/HTML coverage is not browser or human acceptance. The following
browser/human checks remain **unrun** because browser execution is unavailable:

- Start at website Overview; find the clearly labelled Messages button.
- Identify the website name and understand that saved messages and email-alert outcomes are separate.
- Open a message; comfortably read sender, received time, page, email, optional phone
  and multiline message on a narrow phone screen and enlarged desktop text.
- Copy the sender's email into the usual email app without accidentally sending.
- Use Back to messages; keep the same page. Browse Older messages and return to Newest.
- With no messages, understand what will appear here and find Website overview.
- With a stale/foreign link, find Back to my websites without technical errors.
- On a custom site without builder enrollment, read messages without an Edit website
  option; on an enrolled site, navigate to the existing editor.
- Keyboard through links; verify visible focus, readable contrast, 44px targets,
  long-word wrapping, and no horizontal overflow at 200% text zoom.

No deployment, real client messages, email tests, browser screenshots or live
acceptance are claimed by this draft.
