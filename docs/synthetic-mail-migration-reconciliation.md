# Synthetic mailbox migration reconciliation

This is an offline, read-only fixture for roadmap card 12B. It does not connect
to IMAP, change mail routing, access customer data, transfer messages, or provide
production migration authority. Run from the reviewed checkout:

```sh
PYTHONDONTWRITEBYTECODE=1 python3 tests/Integration/MailMigrationReceiptTest.py
```

The fixture tracks one mailbox at a time. A message identity belongs to a
specific folder, UIDVALIDITY and UID. A durable copy receipt must bind a specific
source and destination message. Confirm complete message digest, recorded
internal date and persistent flags, ignoring only the transient Recent flag.
Never assume matching Message-ID or matching bytes identify the same delivery.

The fixture returns a review-only plan of uncopied source records and unmatched
destination records. It retains legitimate independent identical messages. If
an unmatched destination message shares a pending source message's bytes, the
result is uncertain, such as a connection lost after an append. Hold instead of
automatically copying again. Changed or missing receipt bindings also hold. A
reverse plan retains destination-only late mail and identifies origin-only late
mail; it does not delete either. Review must be assigned before any retry.

Actual migration still requires independently observed folder epochs including
empty folders, consistent snapshots, source and destination mailbox ownership,
durable receipt storage, native IMAP copying and quota checks. The rehearsal must
verify actual folders, dates, flags, attachments, source and destination content,
late delivery on both systems and rollback using disposable mail systems. An
authenticated provider cutover needs separate approval. These synthetic cases
are not a live mailbox migration, a DNS or mail delivery result, or a recovery SLA.
