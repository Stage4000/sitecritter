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

New submissions save the visitor's name, email, optional phone and message, with
the site/page and time. The server ignores visitor-supplied IP fields and leaves
the IP and browser fields empty on new rows. Existing rows are preserved. The
form explains who receives the contact details. The server applies the same
field limits to previously published forms, and the next render adds the browser
limits and a message-length hint. Automated history retention remains open.

The public endpoint applies a shared cap to requests for each published
website's enabled forms. The default is 60 attempts per clock minute. Set
`FORMS_REQUESTS_PER_SITE_PER_MINUTE` to adjust it, or set it to zero to turn
it off. The cap counts malformed requests for enabled forms as well as
successful submissions. A busy response includes a retry time and cannot
write a message or an email job.

One database row per website holds the minute and count. It rotates in place
and is removed with the website. The counter holds no visitor identifier
or message data. Apply migration 029 before enabling this version.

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

Human usability testing, live hosting and email delivery remain open.
