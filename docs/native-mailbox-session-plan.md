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
