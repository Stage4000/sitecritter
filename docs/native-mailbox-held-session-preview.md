# Read-only held-session identity review

The optional local `bin/mailbox-hold-session-plan.php CUSTOMER SERVICE MAILBOX`
reads one exact canonical recipient on standard input. Enable this preview
explicitly for one service with `SITECRITTER_PRIVATE_MAIL_HOLD_PREVIEW=1` and
`SITECRITTER_PRIVATE_MAIL_HOLD_SERVICE`. Use a dedicated local database reader
for only the required mailbox, service and domain identity/status columns. It
does not need mailbox credential, storage path or message access.

The query identifies the requested mailbox only while its exact current domain,
hosting and email service still belong to the supplied customer and the
provisioned inbox remains suspended with a service hold. It must not be used to
decide whether a new session is allowed or as reusable authorization after
release or reassignment. No sockets are opened, no sessions are listed or
disconnected, and no database or mail files are changed. There is no HTTP,
scheduler or automatic production hook.
