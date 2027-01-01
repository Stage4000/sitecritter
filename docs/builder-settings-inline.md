# Inline website settings

Builder saves its public presentation settings to the existing scoped route.
JavaScript adds inline success, validation and conflict feedback using the shared
notice styles. Without JavaScript, fetch or the enhancement asset, the native form
and its leave-page warning remain available. Every field has a programmatic label;
Save and Review saved settings have 44px targets. Review opens a separate tab so
checking an uncertain save does not discard the current edits.

The form binds the user, customer, service and website identity and a revision of
its public values, including the reusable text styles. A save locks current website ownership, plan entitlement
and enrollment inside the settings transaction, refreshes the actor check there,
and compares that revision. A different saved state returns a public comparison
for a second explicit save.

In the enhanced form a conflict shows changes beside Save. When this tab
knows the original revision, it keeps newer saved values in unedited fields.
It preserves conflicting edits, including typing during the request. The
owner can choose a saved value or undo that choice before saving. There is
no automatic retry. Choosing a value or undoing a choice stays local until Save.
A native form cannot establish which fields the owner edited. It shows
differences against the submitted draft and keeps that draft for review.
The server checks the revision on every subsequent save.

If a save fails validation, each unchanged rejected field has its own error
message. Review buttons beside Save take the owner directly to those fields,
opening the text style controls when necessary. Retrying clears obsolete
messages while retaining the original help text.

An identical lost-response retry is a verified no-op.
The acknowledgement is captured inside the write transaction, so it cannot adopt
an unrelated later revision. Metadata, service event and value-free audit commit
or roll back together. MySQL settings transactions pin and verify the service,
plan, website, event and audit tables as InnoDB before the callback.

One request may run at a time while inputs remain editable. Acknowledged values
replace only fields unchanged since submission; newer typing stays dirty. Hidden
revisions do not advance on validation, malformed replies, access loss or uncertain
saves. Restored-page generations ignore older pending callbacks. Credential links
are redacted from validation responses and the unchanged submitted field. No raw
theme JSON, provider credentials or passwords are returned, and drafts are not
stored in sessions or browser storage. Public values are rendered as text.

This endpoint changes metadata only. It does not publish pages, create provider
jobs or activate hosting. Existing native service callers may omit the revision
for compatibility; HTTP forms require identity and revision. The assigned support
router and editor-actor policy remain in force.

Routed Chromium/SQLite fixtures exercise actual controllers and transactions;
MariaDB tests cover rollback and serialized competing writers. Native fallback and
workspace/form/publication regressions remain separate from enhanced-save cases.
Live customer or provider writes are not required for component validation.
