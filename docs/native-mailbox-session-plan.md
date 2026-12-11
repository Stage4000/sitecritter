# Private native mailbox session plan

The opt-in `bin/mailbox-auth-plan.php CUSTOMER_ID SERVICE_ID --session` preview
takes an address and synthetic password in one bounded JSON object on stdin.
The expected IDs are operator-supplied, not inferred from the email address.
The option does not change the boolean-only response when it is omitted.

An approved response has `authenticated: true` and a `session` object with
`recipient` (canonical lower-case email), `relativeMaildir` (a derived
relative path, not the saved filesystem path), and `quotaMb` (the currently
saved positive limit). It returns no path or quota on a rejected attempt.
The session fields and password decision read the same current primary row.
Inactive accounts and recorded email or parent website holds block new direct
routes, alias routes, and authentication even if the service is still labeled
active. Readers require customer ID/status and the service suspension field.
This is a point-in-time decision, not a grant for future requests or a way to
invalidate already connected sessions.

Use separate narrowly granted local database readers for routing and
authentication. The recipient lookup does not select password hashes; the
authentication reader requires access to that column. Do not grant it to a
routing-only process. Authority failure exits 75 without a success or denial
response; a future adapter must not turn that into a permanent denial or
fall back to cached success.

This preview opens no mailbox, changes no quota and does not integrate with
Postfix or Dovecot. A disposable daemon pilot still needs to prove actual
login, delivery, quota enforcement and the effect of holds and rotation.

## Initial mailbox provisioning retries

The initial setup worker admits only queued or failed inboxes with no recorded
provisioning. Once a mailbox has been provisioned, a repeated setup delivery
cannot activate it, rewrite its metadata, or clear a later storage failure.
The MariaDB worker preserves the saved service hold and only the first
successful attempt records a ready event, notification, and audit.

An unsuccessful initial attempt remains retryable. The SQL completion and
success records roll back together on a late database failure. Local folders
may already exist and are reused on a retry; this is not a mailbox restore or
proof of live mail delivery.

## Offline Dovecot authentication rehearsal

The disposable Ubuntu 26.04 exercise uses distribution Dovecot 2.4.2,
`dovecot-auth-lua`, LuaSocket and local MariaDB. This is a daemon **auth
socket** check, not an IMAP login or a send/receive test. The launcher must
create a new no-NIC VM named `sc-native-dovecot-auth-proof`, with no shared
mounts or native acceptance file, install the verified offline packages, and
stop the stock Dovecot and all TCP listeners first. MariaDB must be available
on its local Unix socket, with networking disabled and no prior fixture
database or reader.

From the reviewed checkout inside that VM:

```sh
SITECRITTER_NATIVE_DOVECOT_AUTH_REHEARSAL=1 \
  python3.14 -B -u tests/Integration/NativeMailboxDovecotAuthRehearsal.py
```

The fixture accepts only the configured Dovecot auth-worker Unix identity,
calls the existing scoped PHP mailbox check over stdin, and does not expose
the password hash to Dovecot. It verifies current owner, wrong password,
held mailbox, rotated password, and a temporarily unavailable database
reader against the actual auth daemon. No login decision may be reused
after a saved change. Require the success marker
`SC_REAL_DOVECOT_FRESH_OWNED_MAILBOX_AUTH_VERIFIED` **and** zero exit after
cleanup. No existing session is revoked by this test. Public IMAP, SMTP,
quota, mail delivery and production daemon wiring remain separate.

The same disposable test can also enable
`SITECRITTER_NATIVE_DOVECOT_IMAPS_REHEARSAL=1`. Only in this mode it opens
one TLS-only loopback listener and uses a temporary dedicated non-login
filesystem identity for one seeded synthetic inbox. The client verifies
the temporary certificate against the exact hostname, reads the known
message, and then tests that held and foreign mailboxes cannot establish
new sessions. After releasing the synthetic hold the original mailbox can
sign in again. Require both named success markers, including
`SC_REAL_DOVECOT_PRIVATE_CERTIFICATE_CHECKED_INBOX_READ_VERIFIED`, and exit
zero after the listener, fixture user and mail storage are cleaned up.
This still does not send or receive mail via an MTA, verify a public
certificate, enforce live quota, or evict an already-connected session.

With IMAPS enabled, `SITECRITTER_NATIVE_DOVECOT_LMTP_REHEARSAL=1` also enables
one fixture-owned Unix-domain delivery socket. Install the distribution
`dovecot-lmtpd` package in the disposable image first. The recipient lookup
uses the existing scoped PHP plan and a distinct local database user that
cannot read credential hashes. Only the exact native recipient is mapped to
the synthetic mailbox. The fixture verifies one locally delivered message
by reading it over certificate-checked IMAPS, refuses a foreign or held
recipient, and returns a temporary failure when recipient authority is
unavailable. Require the additional marker
`SC_REAL_DOVECOT_PRIVATE_LMTP_DELIVERY_AND_IMAPS_READ_VERIFIED` and zero exit
after cleanup. No public SMTP service, MX cutover, relaying, or production
adapter is configured.
