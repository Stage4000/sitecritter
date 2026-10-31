# Connected source candidate — not a deployable release

This candidate composes the reviewed managed-content path policy with the existing
Forms delivery, Blog drafts/version restore, pure Blog renderer and atomic manual
backup request chain. It adds no production enrollment or activation capability.

## Exact source inputs

- Base: `cc2fa06871c0fcd0d54f3ed624b8a64f91aa093f`, the green manual-backup
  request branch. Its ancestry includes renderer `4e3e9715ed06de7400ff1619dcb0a7beb12f3cc1`
  and Blog version restore `cc57966f092a219a45540a3696a94e2895fb4d94`.
- Applied delta only: managed policy `0c45fd9175f009cc291e45b2fccf5cbbf3d351bf`
  relative to `4787282ab213b29ee22d50d5b71490a8770b9155`. No older whole-file
  replacement: the BackupService restore guard and newer request transaction coexist.
- Separate installer/runtime branches are not silently included. This is not a
  consolidated release of every outstanding branch.

## Composition acceptance

Existing regression suites run together. Additional real SQLite/disposable-directory
tests use one Application composition to exercise:

1. Blog draft creation, editing, immutable version restore and pure artifact
   rendering while the managed-path policy rejects a colliding builder page.
   A foreign customer is denied; website publication state and output stay unchanged.
2. An atomic manual backup request, duplicate refusal, a metadata-restore collision
   refusal and a late queue fault. Refusal cannot damage the prior queued request,
   and the late fault leaves no partial new request.

The test registry and render snapshots are explicitly fixture-only. They do not
establish persisted path ownership, published-snapshot provenance or media-byte
verification. The production registry remains `NoManagedPathEnrollment`.

## Remaining release gates

Actual Blog publication still requires authoritative snapshot loading, durable
enrollment and collision/ownership coordination, protected native activation and
unknown-outcome reconciliation. The pure renderer is not a customer Publish action.
Integration review found and corrected an incoming-only policy gap: replacement
preflight now checks existing page rows as well as incoming pages; draft edits
check the old path too. This prevents sequential deletion/rename of colliding
metadata, without claiming concurrency-safe enrollment or filesystem ownership.
Manual backup requests still cover the existing builder-metadata workflow, not
custom-site files/databases/mailboxes. Real worker/provider, host installation,
recovery and browser/novice acceptance remain separate. Source tests do not close
these gates; this candidate performs no deployment or live operation.
