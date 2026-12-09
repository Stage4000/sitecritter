# Public Forum reading

Website owners can explicitly publish selected private Forum opening messages to a platform reading address, then withdraw that public copy. The address is /community/{server-generated-key} with category and thread pages below it. This feature does not connect public reading to custom-domain hosting and does not enable member replies, registration or public moderation actions.

The owner workflow starts at /services/{id}/forum/publication. Searching or browsing the chooser keeps checked selections across pages without JavaScript. Up to 50 threads can be selected; off-page and unavailable selections can be removed explicitly. Chooser GETs and selection POSTs never write publication or source records.

Review is a separate POST. It can create a private publication key, shows the trusted configured visitor URL, and lists the exact selected opening messages and included category descriptions. A separate authenticated preview uses the same snapshot projection and retains the selection, source fingerprint and publication revision in bounded internal links. Preview GETs never prepare or publish records.

Publishing requires the reviewed fingerprint, expected publication revision and a separately checked confirmation. The service revalidates current ownership, role, hosting eligibility and selected source rows under its transaction locks before storing an approved snapshot. Anonymous index, category and thread pages read only that snapshot. Private edits remain private until another reviewed copy is explicitly published.

Snapshots include the website name and validated decorative accent, selected category names/descriptions and selected thread titles/opening messages. New snapshots also carry the site's selected Modern, Editorial or Humanist typography preset when it is not Template default. Preview and all public reading screens use the same local font stacks with no downloads. An earlier approved copy keeps its appearance until the owner reviews and publishes again; changing the preset after review requires a fresh review. Version 1 snapshots (including Template default) keep their existing reading styles. Version 2 contains only the allowlisted font preset identifier, never individual fonts, custom CSS or unrelated site settings. A rollback to a reader without version 2 support fails closed on opted-in snapshots. Replies, reports, moderation evidence, author identities, account data and other website content are excluded. Public pages use standalone HTML and internal links with no application layout, session navigation, scripts or external assets.

Held websites can still prepare and preview privately, with publishing disabled. An existing publication remains manageable after Builder de-enrollment so a current owner can withdraw it without reactivating hosting. Withdrawal requires its own confirmation and current publication revision. Stale and unconfirmed outcomes retain the chosen IDs, show saved-state truth separately, and pause publishing until the owner opens a fresh selection and reviews again.

The schema is introduced by migration 082_forum_public_reading.sql. It must be applied before these routes are enabled on a deployed release. Publication does not modify private Forum categories, threads, replies or reports.

Verification uses production application routes and services on disposable SQL fixtures. ForumPublicationOwnerTest.php covers chooser retention, body-only mutation fields, private preview GETs, stale and unconfirmed outcomes, and held/de-enrolled management. ForumPublicationTest.mjs exercises the native phone and desktop owner-to-visitor journey, snapshot replacement, withdrawal, privacy, and the selection bound. Independent backend, privacy and native transaction checks cover the publication service and anonymous delivery separately.

## Search published discussions

The visitor index and category pages offer a native search form. Searches
match literal text, case-insensitively, in the titles and opening messages
already present in the approved snapshot. Category searches do not cross
categories. Opening a result and returning through its breadcrumb keeps the
search, while Clear search and the community name offer unfiltered views.

Searches cannot access unpublished edits, replies, reports or other private
records. They do not create records, use a session or change the public copy.
Invalid search input gets a recoverable input error. Public search pages permit
only same-origin form navigation; the read-only opening message page has no form.
