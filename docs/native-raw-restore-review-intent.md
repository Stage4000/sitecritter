# Checking a private reviewed raw restore intent

The private intent record binds the original closed capture attempt and
receipt, a distinct same-customer destination and admission epoch, the
installation owner's short-lived review, and an exact claimed restore job
and attempt. A newer queue attempt cannot reuse that review. The input to the
reader is just the job and attempt IDs; captured job payloads and review state
are re-read together from the primary application database.

This preflight cannot authenticate the ciphertext, prove that a destination
is still unpublished/empty at the operating-system or MariaDB layer, grant a
restore, or publish a site. A future commissioned broker must reconcile the
exact stored receipt, check the independent held-target evidence, and take
an exclusive effect fence. This change registers no queue handler, request
route, or permission to dispatch work.
