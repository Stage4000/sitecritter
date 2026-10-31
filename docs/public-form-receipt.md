# Honest public contact-form receipts

This source-only controller change replaces “Message sent” with “Message received”
and confirms only that a message was saved for the website owner. It does not
claim an email notification. The site's configured thank-you text remains escaped
under “A note from the website”; it is not treated as delivery evidence.

Only the two exact existing required-field/email-validation errors receive a 422
correction response. Other runtime/database failures get a generic 503 uncertainty
response with no raw error, submitted message, or operational details. The current
FormService writes a submission before recording service events/audit, so an error
can follow a successful storage write. The page therefore says the message may
have been saved and asks the visitor to check before sending it again. There is
no automatic retry and no claim that a failed response means nothing was saved.

The back control is a keyboard-accessible button with a 44px minimum target and
visible focus. It enables only with previous browser history; plain instructions
remain if JavaScript is disabled or history is absent. No referrer-derived URL,
redirect, javascript: URL, external dependency or remote asset is added.

No FormService behavior, publication/form-enabled checks, security controls,
schema, emails, providers or delivery integration change here. This does not
implement transactional submission storage or guarantee external delivery.

Automated tests cover actual controller response paths, known validation,
escaped configured text, no error leakage, back-control HTML, and a real SQLite
fixture where the submission INSERT succeeds before the event INSERT fails.
Browser/human keyboard, mobile wrapping, back-history and no-JavaScript acceptance
remain unrun. No production deployment or client message was used.
