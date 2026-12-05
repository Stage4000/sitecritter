# Review existing image descriptions

Media → **Review descriptions for existing images (new tab)** opens a private same-site workbench. It preserves an existing editor or media picker in its original tab. Select up to 24 images across search and older pages, edit their captured defaults, review every before/after value, then explicitly confirm the entire batch. No JavaScript is required.

New descriptions follow the upload form's existing 255-byte UTF-8 limit. This is a byte budget, so 85 three-byte CJK characters fit. A longer existing description can remain unchanged. Blank is a valid decorative default; the literal `0` is preserved. There is no generated description or accessibility score.

## What changes

Only selected `website_assets.alt_text` values and their update timestamps change. One audit and one durable operation receipt commit in the same transaction. File bytes, file names, paths, page revisions, Blog/Store content and public release selections stay unchanged. Missing physical files can have their metadata corrected, but this does not repair their previews.

Library defaults can affect current private Builder/gallery previews and later legacy regeneration. Authored descriptions supplied separately for an individual use stay independent. Already-selected checked releases retain their frozen HTML. This is metadata correction, not a release operation or a repair tool.

## Conflicts and uncertain outcomes

Each captured row has a digest of its exact saved metadata, including NULL versus an empty string. A changed row refuses the complete batch; original entries and captured values remain visible without rebasing. This is current-value comparison, not an intervening-history counter: changing metadata away and back to the exact captured state can satisfy the comparison (ABA).

The original 64-hex operation key is retained through review and recovery. A matching retry checks its recorded result before checking source staleness and never reapplies that result over newer metadata. A changed payload cannot reuse the key. After an uncertain response, first open the original receipt in another tab and compare current defaults. Any retry requires deliberate confirmation; it is never automatic. Receipts describe the historical result separately from current saved metadata and remain subject to current account/site authorization.

## Boundaries and verification

The workbench retains Media's existing Builder entitlement/enrollment boundary. It accepts only a freshly checked direct active customer linked to that website; administrators, customer-support sessions and foreign images are refused. All mutation fields and CSRF come from the POST body. HTML responses are private/no-store, and no diagnostic provider content is rendered.

Migration 092 adds operation receipts only; it does not add required columns to existing image assets. The transaction helper owns its transaction and requires all participating native tables to be InnoDB. Metadata, audit, receipt, rollback and commit acknowledgement failures are checked.

`MediaDescriptionsTest.php` exercises real SQLite services and routed controllers. `MediaDescriptionWorkflowTest.mjs` uses actual isolated loopback HTTP, password/session authentication, native keyboard/no-JS forms, real frozen WebP delivery, mobile and dark enlarged-text layouts, stale batches, commit acknowledgement loss and historical replay. `MediaDescriptionTransactionTest.php` defines disposable MariaDB locking/race/storage cases for the existing isolated CI runner. Local work verifies its syntax and absent-DSN refusal only; it does not run a native database or claim native transaction results.
