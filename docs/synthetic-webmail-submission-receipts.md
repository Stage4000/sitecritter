# Interrupted webmail submission acceptance model (Card 12A)

This is an isolated, synthetic SQLite fixture, not a mail adapter, an
application migration, a mailbox mutation, or production acceptance. It is an
executable acceptance contract for the eventual authenticated submission path.

A single user action can yield three independent records: submission server
acceptance, one verified Sent copy, and separately observed recipient delivery.
A final SMTP 250 means the submission server accepted responsibility; it does
not establish recipient delivery. Losing the final DATA response can cause
duplicate mail if the sender automatically retries ([RFC 5321,
section 4.5.3.2.6](https://www.rfc-editor.org/rfc/rfc5321.html#section-4.5.3.2.6)).
Both server-owned and client-owned Sent filing are permitted ([RFC 6154,
section 2](https://www.rfc-editor.org/rfc/rfc6154.html#section-2)); a folder name
alone cannot establish the owner.

## Synthetic state contract

Each attempt binds an opaque draft/attempt ID, current mailbox binding token,
a digest of the approved message identity, and a single verified Sent-copy
owner. Real application code must separately establish authorization, mailbox
and service binding, recipient and sender rules, immutable approved content,
CSRF/revision checks and durable fencing. The fixture does not model the actual
mailbox credential or store message bodies, passwords or recipient addresses.

- Reserve the exact attempt once before SMTP DATA. Duplicate browser requests
  and competing workers cannot reserve it again. If any recipient is refused
  before DATA, the first supported policy should abort the entire attempt
  rather than silently deliver to a subset. A deliberate new attempt is allowed
  only after recorded definite pre-DATA refusal.
- Record final 250 as accepted, independently of Sent filing and delivery. On
  missing final acknowledgement or an interrupted fenced attempt, retain the
  draft and unknown outcome; do not resend automatically or create a new
  attempt for the same draft.
- A client-owned Sent copy may be reserved only once after accepted submission,
  a still-authorized exact mailbox and complete second-session readback
  confirming no copy. Server-owned filing never invokes client APPEND.
- A lost APPEND receipt or a quota/refusal after SMTP acceptance does not
  reopen submission or automatic APPEND. Confirm one exact copy through an
  independent authenticated session; verify identity and UIDVALIDITY.
  A changed folder UIDVALIDITY or an ambiguous/disappearing previously
  observed copy stays unknown and does not reopen append.
- Revocation before dispatch refuses it. Revocation after a confirmed SMTP
  outcome cannot undo delivery or make another send necessary. Preserve the
  observed result, refuse new mailbox access, and keep recovery separate.
- Recipient delivery evidence can coexist with unknown SMTP outcome; it does
  not itself mutate the submission or Sent-copy state.

The fixture covers normal acceptance, refusal, restart after the durable
fence, lost response, append failure, repeated and competing requests,
mailbox binding and UIDVALIDITY changes, both Sent filing owners, and the
independence of delivery. Its input booleans and counts are synthetic
observations, not actual proof of transport or IMAP authentication.

## Integration acceptance still required

Reuse the existing isolated native Postfix/Dovecot mailbox rehearsal
(#630) and the approved-draft APPEND/readback pattern rather than adding a
second mail integration. Extend the disposable guest to exercise actual
browser submission/reply/forward, RCPT refusal before DATA, lost final SMTP
reply after queueing, IMAP quota and lost APPEND receipt, a second authenticated
IMAP session and a second tenant. Record exact synthetic submission counts,
queue observations, Sent-copy counts and separate recipient observations.
Do not infer external delivery from SMTP acceptance or Sent.

The fixture below has no network connections, no actual mail, no production
database, and no provider or deployed-service changes.

```sh
python3 -B tests/Integration/WebmailSubmissionReceiptTest.py
```
