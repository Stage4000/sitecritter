# Review and update several Support tickets

In the agent inbox, open **Update several tickets**. Select up to 20 tickets in
the current support workspace, choose a status and/or assignment change, then
**Review selected changes**. The review lists every selected ticket, its saved
status/assignment and the proposed values. **Apply reviewed changes** is a separate
explicit action. The form is hidden during review; Back restores the selection.
Each reviewed row can be removed, including selections on other queue pages;
removal returns to selection and requires a fresh review. Clear all selections
discards only this transient selection. Contextual guidance is optional.

Selecting tickets does not open their conversations or acknowledge them as read.
Selections survive queue paging, filters and literal subject search, up to the
same 20-ticket bound. An off-page count and the full review expose retained
selections. Selected subjects and versions are frozen when selected; polling
never silently adopts a changed version. A workspace/account change or lost
authority clears batch subjects, choices and review data. Nothing is stored in
local/session storage or a service-worker cache.

The batch uses one database transaction with stable ascending conversation-lock
order. Every ticket must still belong to the authorized workspace and match its
exact selected version. Current membership/account/workspace authority is checked
inside the transaction. A newly chosen assignee must be an active member of that
workspace. **Keep each assignment** preserves existing recorded assignments;
**Unassigned** explicitly clears them. Keep status/assignment are independent;
choosing both Keep values is refused.

If any selection is stale, inaccessible or invalid, nothing in the batch changes.
Event/storage failures roll back all selected changes and their event records.
Already-matching rows keep their versions and generate no event. Each actual
change advances the existing ticket version once and appends its existing ticket
event. Messages, private notes and read cursors remain separate. Replaying old
versions after a changed batch is refused; no automatic retry is performed.

The browser accepts only a receipt with the exact selected IDs, workspace,
subjects, target states/assignments, versions and changed/unchanged counts. Lost,
malformed or mismatched acknowledgements pause mutation and keep the review.
After 20 seconds without a verifiable acknowledgement, the result is also treated
as uncertain; the server may still finish the original operation. Late responses
cannot confirm that abandoned review or clear a different workspace's new reply.
**Clear selection and reload queue** is an explicit read-only recovery step;
review the current state before another change. A failed refresh never implies
that the previous batch failed. Existing uncertain-reply handling blocks a batch
while that reply is unresolved. Ordinary unsent reply text stays open.

The same controls work in the standalone agent app and the embedded staff inbox.
Staff requests retain the existing direct staff/owner policy and workspace
membership checks; they gain no access to customer-site support conversations.
There is no implicit platform-admin or cross-workspace bypass. The agent inbox
still requires JavaScript; the existing no-script guidance is retained.

## HTTP contract

POST `/support-api.php`, action `batch-update`, uses the existing Origin, CSRF,
current-user and remembered-device scope fences. It accepts `workspace`, a list
of 1–20 unique `{id, version}` positive integer pairs, `status` (`keep`, `open`,
`pending`, `resolved`) and `assignment` (`keep`, `unassigned`, or a member ID).
The bounded action has its own existing-API rate bucket. Successful responses
contain `updated`, `unchanged` and the current authorized ticket summaries. A
stale selection returns 409; access/validation/storage errors keep their existing
classified outcomes. The response never includes requester capabilities or
message/internal-note bodies. No new schema, permission, notification transport,
external message, attachment, provider or deployment is introduced.

## Evidence and remaining gates

Focused SQLite tests cover the 20/21 boundary, malformed/duplicate IDs, replay,
no-op/keep/clear behavior, late stale selections, invalid assignees, late event
failure, transactional rollback and visitor/tenant/staff/revoked-member denial.
Registered loopback HTTPS Chromium journeys cover review/cancel/apply, retained
unsent replies, stale and uncertain results, exact receipts, no-op recovery,
pagination/removal and current-account/CSRF/tenant gates at phone/desktop sizes.
Embedded staff tests verify in-house results and clearing private batch evidence
after actual staff authority loss; existing pending-reply cases remain required.

The existing hosted MariaDB support fixture additionally exercises a 20-ticket
batch, two independent batch writers, no-op rows, late event rollback and revoked
membership. Native MariaDB is not started locally; hosted results must be read
from the published head. Synthetic browser rendering is separate from human
novice, screen-reader, physical-device/PWA and live-host acceptance.
