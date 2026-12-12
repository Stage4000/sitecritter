# Saved Statistics: public-page pilot breakdown

Statistics can show an optional ranking from already finalized daily view counts for the one configured pilot service. No collection or production integration is enabled by this change. Custom-hosted sites without a published Builder website retain their site totals without a ranking. Page rankings are available only to the direct website owner.

The aggregate input is a bounded array of tuples, not an event log. The shape is `[1, serviceID, customerID, builderWebsiteID, reportingZone, days]`. Each day is `[localDate, unattributedViews, pageRows]`, and each page row is `[publicPageID, publishedRevisionID, views]`. Do not include URLs, query strings, titles, visitor identifiers, IP addresses, or raw request data. Page rows plus unattributed views must exactly equal the saved, finalized site view count for every supplied day. Preview and apply the same bytes; accepted days are immutable and an exact replay adds nothing.

After applying migration 109, the private CLI reads a batch on standard input. Use `php bin/statistics-page-import.php --preview < batch.json` and separately `php bin/statistics-page-import.php --apply --reviewed-sha256=<digest> < batch.json`. Both require the explicit importer opt-in and exact Statistics pilot configuration, using the authorized local database account. See the CLI's environment checks. Do not pass live events to this tool.
Preview can use a dedicated SELECT-only pilot account with native prepared statements. Use a separately authorized write-capable account only to apply the exact reviewed digest.

A period ranks up to ten page IDs only when every selected day has both finalized totals and a matching breakdown, and every contributing revision is still published and public for that owner. If a page is withdrawn, replaced, or restricted, or any day is missing, site totals remain visible without the page ranking.

For a fully verified selected period, the private report shows exact counts shown
in the ranking, on other approved public pages below the ten displayed
positions, and not assigned to a verified public page. They reconcile to the
saved site total, including true zero counts. An unassigned count is not
evidence about any particular page. Incomplete or invalid breakdowns and
inactive, unpublished, or ambiguously bound sites show no attribution totals.
