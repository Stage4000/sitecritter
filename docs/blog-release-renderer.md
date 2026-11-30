# Pure Blog release artifact foundation

The separately scoped [checked Blog release service](blog-checked-releases.md)
supplies authoritative article snapshots for an explicitly reserved fixture site.

This source-only layer renders deterministic article and index HTML plus a content-addressed manifest. It does not load database records, mark articles published, write website files, activate a release or expose a customer Publish control.

The caller supplies an explicit website/service identity, selected article revision, the already-published article revision snapshots, and published theme/navigation snapshot revision identifiers. The selected article replaces only its own prior entry; unrelated articles come only from the explicit published collection. Deterministic numeric article ordering and sorted file paths make identical inputs yield identical bytes and release IDs.

**Provenance is not established here.** Integer revision identifiers, same-site media bindings and hash syntax are validated, but callers could supply draft content. A future authoritative publication-intent loader must retrieve and lock the correct published records and verify media bytes. Media SHA-256 values are supplied attestations, not byte verification by this pure renderer. Never treat this API or a caller's label as evidence that content was published or authorized.

Artifact paths are only index.html and lowercase-slug/index.html within a future managed Blog subtree. Duplicate identities, colliding paths, foreign-site snapshots, unsafe media/navigation paths, raw HTML execution and invalid theme colors are rejected/escaped. Limits:100articles,101files,512KiB per rendered file,6MiB aggregate HTML. The canonical manifest includes exact selected/article/theme/navigation revision bindings and file hashes/sizes; its SHA-256 is the release ID. HTML has no timestamps or random output.

The staged writer under tests/Support is strictly a disposable-fixture utility. It is not a production filesystem capability. PHP pathname checks cannot defend against an adversarial process replacing parent directories or symlinks. Production activation requires the separate managed-path reservation and protected native activation contract, an authoritative loader, output-success reconciliation and host acceptance. Two ordinary directory renames are not an atomic exchange.

No hosting, provider, mail, payment or credential action occurs. Actual novice/browser acceptance of final published Blog layouts remains unrun; generated HTML and fixture tests are not such acceptance.
