# Honest public contact-form receipts

Historical increment note: the later disabled-by-default email-alert workflow and
expanded transaction profile are documented in [Forms email alerts](forms-email-alerts.md).

This source-only controller change replaces “Message sent” with “Message received”
and confirms only that a message was saved for the website owner. It does not
claim an email notification. The site's configured thank-you text remains escaped
under “A note from the website”; it is not treated as delivery evidence.

Known required-field, email, input-format and length errors receive a 422
correction response. A filled hidden bot field also receives a 422 before writes.
Other runtime/database failures get a generic 503 uncertainty
response with no raw error, submitted message, or operational details. In the original PR29 integrated receipt increment, FormService commits submission, service event and
audit together. Missing tables fail preflight before writes; ordinary event/audit
failures roll back all three writes. A lost commit acknowledgement or failed
rollback can still leave an uncertain outcome. The receipt therefore remains
conservative: it says the message may have been saved and asks the visitor to
check before sending it again. There is no automatic retry or unsupported claim
that every failed response means nothing was saved.

The back control is a keyboard-accessible button with a 44px minimum target and
visible focus. It enables only with previous browser history; plain instructions
remain if JavaScript is disabled or history is absent. No referrer-derived URL,
redirect, javascript: URL, external dependency or remote asset is added.

The receipt controller itself changes no storage or delivery policy. The original
PR29 receipt increment also included the separately reviewed published-form gate
and atomic submission/event/audit storage described in published-form-gate.md
and form-receipt-atomicity.md; that increment added no schema, roles, email sending
or provider integration. The current workflow adds disabled-by-default email-alert
schema, settings, outbox and worker as described in [Forms email alerts](forms-email-alerts.md).
The receipt still does not guarantee external delivery.

The public form reads submitted fields only from the POST body. A link's query
parameters never supply missing contact details or change the submitted message.
All receipt states request no caching, referrer forwarding or indexing,
including validation, throttling and uncertain responses.

New submissions save the visitor's name, email, optional phone and message, with
the site/page and time. The server ignores visitor-supplied IP fields and leaves
the IP and browser fields empty on new rows. The service timeline records
receipt and the audit record keeps the message reference and scope. Neither
duplicates the sender's name, address, phone or message text. Existing rows are
preserved. The form explains who receives the contact details and why. A visitor
chooses to send a message for a reply. The form has no marketing sign-up. The
website owner can hide the phone field, and submissions to that published version
discard any phone value that arrives.

In the page editor, choose a split or stacked form layout, then save the draft.
Both layouts stack at phone widths. The form inherits the site's accent and
selects a readable label color. Fields have visible labels, required field
checks, and character limits. The preview shows the saved draft with a
disabled send button and sample confirmation. It has no submitting form,
including when a previous version of the same page is live. The published page
uses its own version's form settings until a later publication.

The public endpoint applies a shared cap to requests for each published
website's enabled forms. The default is 60 attempts per clock minute. Set
`FORMS_REQUESTS_PER_SITE_PER_MINUTE` to adjust it, or set it to zero to turn
it off. The cap counts malformed requests for enabled forms as well as
successful submissions. A busy response includes a retry time and cannot
write a message or an email job.

One database row per website holds the minute and count. It rotates in place
and is removed with the website. The counter holds no visitor identifier
or message data. Apply migration 029 before enabling this version.

## Retention boundaries

The inbox is the working copy of each message. Form revisions contain layout
and copy only. The current schema removes inbox rows on website or page
deletion and removes their delivery intents with them. Pausing email, changing
the recipient, hiding a field, editing a page or unpublishing it never purges
message history. Existing backups, received email and exported copies follow
their own lifecycle.

For an automatic retention workflow, the site owner sets an age and sees
which site and how many records are affected before confirming a policy that
will remove older messages. The default preserves history. Apply the cutoff
to submission time in the selected site only. Skip sending or unresolved
delivery intents until the handoff is reconciled, and recheck that state
inside the deletion transaction. Audit the number of removals and the cutoff
without copying message data. Surface the next scheduled run and the latest
result to the owner. Historical rows with legacy network metadata and backup
expiry need an operator decision. Automatic expiry is awaiting implementation.

Direct customer accounts can open **Tools → Preview older messages** in Website
messages. The saved-calendar cutoff excludes the selected date and counts eligible
receipt records from Inbox and Archive together. The page reports counts only.
Missing, misbound, unrecognized, queued or uncertain alert records remain in
review. It does not delete records, change retention, send or retry delivery, or
inventory copies in backups, exports or email.

Automated tests cover actual controller response paths, known validation,
escaped configured text, no error leakage, back-control HTML, and a real SQLite
fixture where a missing event table is rejected before any write. Separate atomicity
fixtures use event/audit rejecting triggers to prove actual rollback after the
first write, while PDO fault doubles cover lost commit acknowledgement and
rollback failure. Real MariaDB acceptance is reported separately from SQLite
fixtures and fault doubles.

## Browser fixture acceptance

Run `node --test tests/Browser/FormsReceiptWorkflowTest.mjs` with
`FORMS_BOOTSTRAP_CSS` set to the local Bootstrap 5.3.3 stylesheet. Set
`PLAYWRIGHT_MODULE` and `CHROMIUM_BIN` when using nondefault locations.
Chromium requests reach the PHP application through a disposable SQLite
fixture with email delivery disabled.

- At desktop width, the browser exercises keyboard submission and return,
  rejected validation, a saved receipt and full rollback after an audit error.
- The website owner opens the empty inbox from the builder and returns from
  the website overview to read a saved message. A different customer receives a
  404 for the message. A visitor and a platform administrator are redirected to
  their respective sign-in and admin areas.
- At phone width with JavaScript disabled, submission and browser Back
  instructions work. The inbox fits a long message and shows that its email
  alert was paused. No email jobs are queued in the two scenarios.
- The builder saves the layout and phone field choices with JavaScript off.
  The 320 px preview uses those choices and the accent with a readable button
  label. Pressing Enter in a preview field does not create a message, and the
  live page still shows the previous published form.

Human usability testing, live hosting and email delivery remain open.

## When a visitor reaches the message limit

On published forms with the message counter and retry script, the final 250
characters count down as the visitor types. The message limit stays native to
the browser. It measures text in UTF-16 units, so some symbols use two spaces.

A paste that would not fit leaves the message and its current selection intact.
Paste a shorter passage or select more text to replace. Only the plain text
from the paste event is measured, with line endings counted as the textarea
will store them. Nothing is copied to storage or sent for this check.

When the browser does not supply paste data, reaching the limit still shows
a reminder to check the end. With scripting off, the original length label
and native control remain. The website still validates every submission.

## Correcting a message

The published email field catches common mistakes such as a missing domain
suffix, consecutive dots or a local part longer than 64 characters. It works
with native browser validation even when JavaScript is unavailable. The
server still decides whether to accept an address.

When required details are missing, the correction page names the missing
fields without repeating the visitor's input. Back may restore the form.
With the visitor script, if the browser restores this attempt and leaves a
required name or message filled with spaces, the field gets focus and a
short explanation. The visitor chooses when to submit the correction.

In Builder, **Try form** uses the same address rules with sample data.
If the preview cannot receive edits, choose **Preview result** in the
dialog to follow the sample through to the confirmation. This rehearsal
does not save a message, change the draft or test email delivery.

## Checking email alerts

While editing a form, a direct owner can open email alerts in a separate
tab without leaving the draft. The inbox shows that website's saved alert
preference and whether sending is paused. A request for email is never proof
of delivery. Check the message details for the outcome of a specific alert.

A hosting hold or a missing sender can pause email even after the preference
is saved. A local recorder cannot send email either. It can still record new
fixture alerts, but it cannot consume the customer's retry of a held message.
Changing alert preferences never sends an automatic reply to the visitor.
