# Protect an existing support conversation

A visitor can prepare a recovery code while their current browser still has access
to the ticket. They download the private code, confirm they have saved it separately,
then explicitly activate it. They can later use that code in another browser to
recover the same conversation and continue with the same support team. Typed email
addresses never grant access to history.

Recovery must already be enabled by the workspace manager. It remains off by
default. The first code expires at the ticket's creation time plus the currently
configured lifetime. Preparing it later does not restart that lifetime. Replacing
an existing code requires confirmation and keeps its original absolute expiry;
the old code then stops working. Browser access is neither rotated nor extended
by preparation or activation. Existing expired or revoked recovery records cannot
be renewed through this action.

## Request and storage contract

The existing `/support-api.php` adapter accepts body-only JSON POST actions
`visitor-recovery-status` and `visitor-recovery-save`. The configured exact Origin,
current browser capability and exact site/workspace/conversation are required.
Status reads provide an opaque state token and expiration times, without proof
hashes, messages, internal notes or account details. Status is limited to 30 reads
per minute and activation to six requests per hour for the bound visitor; the
existing shared request limit also applies. Responses remain private and no-store.

Activation rechecks current authority, manager settings and reviewed recovery state
inside a checked transaction. A concurrent replacement, recovery or revocation
cannot be overwritten by a stale review. The key change, structural support event
and durable operation receipt commit together. Matching retries return the same
result while its authority and resulting state remain current; changed payloads
or superseded results are refused. There are no messages, ticket-status changes,
assignment changes, notifications, remote calls or automatic retries.

Only the proof's SHA-256 hash reaches the server. The enrollment receipt retains
the original creation proof separately from the mutable current code, preserving
the original first-message retry after late enrollment or replacement. Existing
saved-code recovery still rotates its browser and recovery credentials together.

## Interrupted activation

The browser generates the 256-bit proof in memory and offers its download before
activation. Plaintext proofs are not stored in localStorage, operation receipts,
events or URLs. Before dispatch it saves only the operation identity, proof hash
and reviewed-state binding with the current conversation. Failure to save that
metadata prevents dispatch.

An unconfirmed response does not claim that a code is active or restore the old
one. The visitor keeps the downloaded code and explicitly retries the same
operation. After reloading, they must paste that saved code so the browser can
verify its hash before retrying. No new code or request identity is generated for
that retry. Normal polling never activates, replaces or retries recovery setup.

Finish saving and acknowledging a replacement from the existing recovery flow
before preparing another code. An earlier unconfirmed recovery must be retried
with its saved code or explicitly discarded first. This keeps an obsolete code
panel from remaining beside a newly activated replacement. Discarding local retry
metadata does not undo or revoke an operation that the server already saved.

## Installation and acceptance

The additive `support_recovery_enrollments` receipt table is installed explicitly
by `php bin/support-install.php --install-schema`, after a database backup. There
is no web-request DDL or workspace/site activation. Missing or nontransactional
write participants fail closed. The numbered application migration ledger is unchanged.

Use disposable fixtures to verify requester-to-agent continuity across two browsers,
old-code invalidation, preserved absolute expiry and first-message replay binding,
lost acknowledgments and reloads, concurrent changes, rollback, private-note
exclusion and denied foreign/expired/revoked access. Real visitor enablement,
production privacy/session/retention policy and human/device acceptance remain
separate from source and development verification.
