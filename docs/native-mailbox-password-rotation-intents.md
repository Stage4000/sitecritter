# Record prior native session generation on password change

The password mutation can preserve the exact previous session generation in
the same transaction as the new password, history and audit.
`MAIL_NATIVE_SESSION_ROTATION_SERVICE_ID` defaults to zero. Selecting an exact,
provisioned native pilot email service enables the database handoff for that
service only. Do not enable it if the native auth adapter does not yet label
that service's live connections with the persisted mailbox generation. Initial passwords for inboxes that have
never provisioned do not create an intent or advance a generation.

The record contains the exact mailbox, previous generation, customer, email
service, attached domain and time. It contains no password, password hash,
recipient address, auth token, filesystem path or daemon command. Failed
transactions do not create an intent. Concurrent successful rotations advance
the exact mailbox while preserving each previous generation independently.

This change does not start a consumer, open Dovecot, disconnect a real session
or enable public mail. Runtime activation and consumption still require exact
old-generation checks, bounded retention and reconciliation, and a verified
rollout. Service holds and password changes are separate operations.

In the private auth preview, select `--session-generation` for the same exactly
configured service. This returns a non-secret session label only after the
password and precise owning identity pass the same primary query. Existing
boolean and `--session` shapes are unchanged. Legacy auth readers do not need
the generation column unless the new option is requested.
