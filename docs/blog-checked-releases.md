# Checked Blog releases

A checked Blog release keeps the exact article versions, rendered HTML and
image bytes selected for one website. The Blog index, article pages, topic
archives, and content-addressed media are under `/blog/`. The pages link to the
verified Builder home. A new release records the saved **Reading** or
**Photo feature** layout version and the **Show author and topic** setting. Photo feature uses two
columns for the index and for an article with a photo on wider screens.

A checked Builder release records the site name, site-wide accent, and footer
copy alongside its files. The Blog review shows those settings from the
selected Builder release. Confirming the Blog release applies them to the
index, articles, and topic archives. Page-specific Builder colors apply to
their own pages. Saved website edits enter the Blog only after the owner
selects the new Builder release and confirms a matching Blog release.
Earlier Builder releases without appearance data use the standard Blog
appearance. Earlier Blog releases still serve and restore their original bytes.

## After a website release changes

The website review checks for a Blog selection on the same customer and service.
This reads only the presence of a head. It does not verify the Blog, fetch article
bodies or change publication eligibility. Owners can open **Check Blog release**
in a new tab, or use **Check selected release** from their article library.

When the selected website changes, delivery of the previous Blog stays on hold.
The library offers two paths only after it verifies the Blog and identifies a
different website release at the same origin.

- **Review with approved articles** rebuilds the Blog pages using the selected
  website appearance, retaining the last selected article revisions, photos and
  Blog layout. Check the inventory, topics and website details, then explicitly
  confirm **Keep approved articles**. No draft or schedule is approved this way.
- **Review Blog release** on a draft prepares that saved revision and the saved
  Blog layout. Inspect any changes before confirming.

The first path requires an owner session, an active checked binding and a
verifiable layout and website appearance. A separate one-use review ties the
customer, service, actor, Blog generation and candidate digest to the confirmation.
The transaction rereads both selections and verifies the original article
snapshots and media again. The selection audit records the source Blog release.
No arbitrary historical release may be substituted. Check scheduled work again
after changing a selection. A successful check does not establish live hosting.

Withdrawal, a changed origin, a missing reservation or an unverifiable release
does not authorize this recovery. Resolve the website selection or binding first.
Legacy releases without the required settings need a full article review.

## Topic archives

When **Show author and topic** is on, visitors can browse topic archives from
the Blog index and article pages. An archive contains only the approved
versions assigned to its exact topic, even when another draft uses that topic.
The owner review lists the archive addresses and membership counts. Turning
the setting off removes the archive links and pages in the next confirmed
release. Rollback restores the earlier archive bytes and membership.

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

Saving in **Edit website → Blog layout** updates private previews. A new
release review shows the exact layout version and author and topic settings
included in that selection. Changing the saved layout after opening a review
requires a fresh confirmation. Restoring an earlier release restores its exact
appearance and article files. Older releases without layout metadata remain
restorable and show **Original saved appearance** in review.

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

### Schedule a checked release

Save a future publication plan for the current article version. On **Review
Blog release**, open **Schedule for the planned time** to see the local time,
timezone, and exact UTC instant. Confirm **Schedule release** to save approval
for those article files and that release. To stop the pending schedule, cancel
or replace its publication plan.

Migration 051 stores the approved release digest, article and plan versions,
owner, and the selected Blog generation. The existing five-minute scheduler
checks due approvals and can select a release on or after its reviewed time.
It uses the stored UTC instant through daylight-saving transitions and after
a delayed scheduler run. It rechecks the owner, site, plan, article, layout,
media, and selected Builder and Blog releases. Changes that would alter the
approved result require a fresh review, including selection of another Blog
release. Failed verification leaves the previous selection in place.

The selection, audit entry, and schedule result commit together. A later
scheduler pass skips an already completed approval. The release review
shows whether the schedule is waiting, cancelled, selected, or needs
another review. The scheduler uses the same trusted site reservations
as manual selection.

The owner release controls are dormant in the default composition. The
application has no persistent `/blog` enrollment or native consumer. The
fixture's managed registry does not grant
production directory ownership. PHP upload-path checks assume the controlled
application upload store and are not a native race-free filesystem boundary.
Host activation, installed scheduler operation, and production recovery
coverage remain open.

`python tests/Integration/BlogCheckedPublicationAcceptance.py` runs a disposable
loopback HTTP probe after the owner uses the application to select and restore
a release. It checks canonical pages, image digests, the selected Builder
appearance, topic archive membership, layout and article draft isolation,
stale review rejection, rollback, scheduled selection, and foreign or held
websites.
The local browser test `tests/Browser/BlogReleaseReviewTest.mjs` uses the same
application routes and fixtures to exercise layout editing, release selection,
published layout navigation, rollback, and scheduling by keyboard at 390px and
1440px with JavaScript disabled.

### More reading in the same topic

On new checked releases with **Show author and topic** enabled, an article
links to up to three other articles in the exact same visible topic. The
links are built from the same approved release contents, in stable article
order, and need no scripts or additional requests to assemble. No draft,
unselected article, or hidden topic is shown. Single-article topics omit the
section. Previously selected release bytes remain unchanged; restoring a
release restores its exact original links. Saving a layout or draft does not
change an already selected release.

In **Articles → Check selected release**, an owner can compare the visible
drafts with the versions recorded in the verified selected Blog release. The
check is opt-in and read-only. It distinguishes the current saved version,
a different selected version, and an article not in that release. If the
selection cannot be verified, it reports the state as unknown and leaves draft
editing available. The report is not a public HTTP availability check and
does not publish or select a release.
