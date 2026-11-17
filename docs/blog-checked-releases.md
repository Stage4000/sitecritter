# Checked Blog releases

A checked Blog release keeps the exact article versions, rendered HTML and
image bytes selected for one website. It covers the Blog index, article pages
and content-addressed media under `/blog/`. It uses a simple fixed appearance
and links to the verified Builder home. The private layout and site theme drafts
are not read as publication authority.

`BlogCheckedPublication::prepare()` compares the current saved article revision
and builds a content-addressed candidate. `select()` repeats the build and must
match its digest and the supplied Blog selection generation. The active actor
and site are rechecked under lock. A selection adds only the confirmed article
revision. Other articles come from the previous verified selection, including
their original image bytes. Missing, changed or foreign inputs refuse selection.
A checked envelope, its selection and the audit event commit together. Rollback
selects a previously verified envelope, leaving article drafts unchanged.
Delivery and rollback verify the stored manifest, snapshot and file digests.
They serve the approved HTML bytes even if the current renderer has changed.

Each envelope pins the website, customer, service, canonical origin and exact
checked Builder release. Delivery requires a caller with trusted site identity
from request admission, current checked Builder selection and a trusted `/blog`
reservation. The module refuses current page and selected Builder artifact
conflicts. It does not infer customer or service identity from request headers.

A different Builder release holds Blog delivery until an explicit new selection.
On the same origin, preparing again carries the earlier approved Blog snapshots
forward and confirms the new Builder binding. A rollback to the original Builder
release can make its matching Blog selection usable again after all current
checks pass. An origin change requires a separate reconciliation policy.

Sites with both the trusted `/blog` reservation and a checked Builder selection
can open **Review Blog release** from a saved draft preview. Owners can read
the exact article version and see the addresses and photo paths included in
the release. **Recent checked releases** links to earlier releases for rollback
review. Confirmation is private, scoped to the current owner and website, and
valid for 15 minutes. An expired or stale approval needs a fresh review.

The owner release controls are dormant in the default composition. The
application has no persistent `/blog` enrollment, native consumer or scheduling
worker. The fixture's managed registry does not grant
production directory ownership. PHP upload-path checks assume the controlled
application upload store and are not a native race-free filesystem boundary.
Host activation, confirmation of its outcome, production recovery coverage, and
automatic scheduling remain separate work. The Builder release and backups are
unchanged by this service.

`python tests/Integration/BlogCheckedPublicationAcceptance.py` runs a disposable
loopback HTTP probe after the owner uses the application to select and restore
a release. It checks canonical pages, image digests, draft isolation, rollback,
foreign or held websites, and rejected confirmation attempts. The local browser
test `tests/Browser/BlogReleaseReviewTest.mjs` uses the same application routes
and fixtures to exercise the review, confirmation and rollback by keyboard at
390px and 1440px with JavaScript disabled.
