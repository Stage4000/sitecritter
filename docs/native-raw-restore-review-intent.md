# Checking a private reviewed raw restore intent

The private intent record binds the original closed capture attempt and
receipt, a distinct same-customer destination and admission epoch, the
installation owner's short-lived review, and an exact claimed restore job
and attempt. A newer queue attempt cannot reuse that review. The input to the
reader is just the job and attempt IDs; captured job payloads and review state
are re-read together from the primary application database. The same read
requires the exact capture receipt committed for the original job, attempt,
customer and site. The reader also recomputes the private review tool's
canonical digest from those saved source and destination bindings. A
valid-looking digest for different recovery material does not count as this
review. The current destination epoch and claimed attempt still have their own
database checks. An absent, mismatched or unusable receipt is not evidence
that a backup is available.

This preflight cannot authenticate the ciphertext, prove that a destination
is still unpublished/empty at the operating-system or MariaDB layer, grant a
restore, or publish a site. A future commissioned broker must verify the
stored bytes against the receipt, check the independent held-target evidence, and take
an exclusive effect fence. This change registers no queue handler, request
route, or permission to dispatch work.

## Read the exact current attempt

The operator-only `php bin/raw-site-current-restore-intent.php JOB_ID ATTEMPT_ID`
command is disabled unless `SITECRITTER_PRIVATE_RAW_RESTORE_INTENT_READ=1`.
Provide a dedicated SELECT-only account through the private
`SITECRITTER_RAW_RESTORE_READ_DSN`, `SITECRITTER_RAW_RESTORE_READ_USER` and
`SITECRITTER_RAW_RESTORE_READ_PASSWORD` environment. The DSN must use a local
Unix socket or loopback and name the exact database with `charset=utf8mb4`.
Grant read access only to the intent and authority tables used by the reader.

Success reports the exact request/job/attempt and `restore_authorized:false`.
A stale or unconfirmed attempt yields no receipt. The command does not claim,
move, retry or run a job; it does not authorize restoring data.
