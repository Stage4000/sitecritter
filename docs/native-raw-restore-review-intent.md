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
