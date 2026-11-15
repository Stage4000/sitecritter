# Published contact-form acceptance boundary

This source-only increment is explicitly stacked on PR24 (commit `0a7e210`),
which introduced the standalone Messages workspace. It changes FormService's
public submission read boundary, adds fixture tests, and leaves PR24 intact.

The public endpoint now accepts a submission only when the website is published,
the page is published, and the published revision belongs to that exact page.
The page must belong to the requested website and that website must reference an
existing service. The published revision must contain valid JSON with a list of
section objects and at least one enabled form. Enabled uses the renderer's
existing nonempty semantics. Malformed sections, disabled/no forms, absent or
foreign revisions, and unpublished pages/sites fail before submission/event/audit
writes. No current draft revision is used as fallback.

A newer disabled draft does not disable a still-published enabled form until the
published revision is changed. Success copy also comes only from the published
revision. This public endpoint does not require visitor ownership, builder
enrollment, or a new billing/service-status rule. No schema, role, delivery,
provider, transaction, or security-control expansion is included.

This increment does not make writes transactional: event/audit failures can still
follow a stored submission. PR25 provides truthful uncertainty receipts for that
case. A separate local combined fixture tests PR24 + this gate + PR25, with PR25's
partial-write fixture explicitly published before exercising the event failure.
No PR25 runtime source is bundled in this gate branch.

Automated fixtures cover valid receipt, publication/revision ownership, malformed
content, enabled semantics, unchanged draft-versus-published behavior and zero
writes for rejected submissions. Browser, production and real-email acceptance
remain unrun; no live data or infrastructure is changed.
