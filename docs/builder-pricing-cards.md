# Pricing cards

In the Builder's **Add block** palette, choose **Pricing cards** to present up to six packages. Each package has a name and authored price, an optional price note/description, up to twelve features, an optional badge/highlight and a link. A price can be `$49`, `From €99`, or `Contact for a quote`; it is displayed as text without currency conversion or billing calculations. Optional links use the existing safe Builder URL rules.

Use package Move and Remove buttons or the existing block Undo/Redo controls. Add, duplicate, reorder, style and save the block like other version-2 blocks. Nothing saves automatically. Save the draft, open **Saved preview**, then review and explicitly select a checked release when ready. A name and price are required for a package to appear publicly; incomplete packages remain in the editable draft. Quality checks explain incomplete offers or links. Broken internal package links block checked publication through the existing link review.

The package editor uses the full content column, labeled native controls, a six-package bound, visible focus and existing large targets. Blank feature lines are ignored while typing. Price fields have no fabricated defaults or automatic “recommended” choice. An explicit highlight shows the owner's badge or “Featured” if its badge is blank. The palette has a small decorative three-card preview. Public cards support the existing light/tint/dark, spacing and stacked/split settings; split cards become a single column on narrow screens. There is no new animation or remote font/image request.

With **Stacked** and at least two complete packages, visitors can compare
the prices down one column on wide screens. The details and each price
stay in a single card on smaller screens. Use **Edit as a list** for
a batch of names and prices. Check the affected rows before applying.
Benefits, notes, links and highlights belong to their original positions.
Review them after changing a package name.

## Existing workflow boundaries

- Stack version remains 2; no migration or new permissions. Validated pricing fields are retained across failed submissions, metadata-only saves and source-content downloads. Native fallback preserves the saved stack and permits its existing metadata edits; enhanced block authoring requires JavaScript.
- The existing owned reusable-section library can capture and load a complete pricing block, including feature order and package links, without modifying the saved page. Current tenant/actor checks still apply. Linked pricing cards are refused on protected Builder pages by the existing public-content fence, just like other linked cards; plain text-only packages retain the existing protected-page rules.
- New pricing styles are emitted only for a page containing a pricing block. Old default preview and complete checked-artifact bytes stay unchanged. Typography remains controlled by the existing site setting.
- Explicit publication snapshots the reviewed HTML and its file hashes. Later price edits do not change selected delivery. Rollback restores exact earlier offer bytes and leaves the current draft intact. Presentation does not create a Store product, purchase, subscription, payment or entitlement.

## Isolated verification

All local fixtures use synthetic data, intercepted browser requests, temporary files and the existing disposable SQLite fixtures. No live site or service is activated.

```sh
php bin/test.php
node --test tests/Browser/BuilderProductAuthoringTest.mjs
node --test tests/Browser/ScreenshotInventoryTest.mjs tests/Browser/ScreenshotHeadRoutesTest.mjs
php tests/Browser/render-screenshot-fixtures.php /absolute/path/to/new-empty-fixture-directory
```

Browser prerequisites are the repository's existing `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS` (Bootstrap 5.3.3) setup. `BUILDER_PRODUCT_SCREENSHOTS` optionally records screenshots. Nine new pricing cases run through the existing authoring suite: 320px dark/1440px light workflows, enlarged text, actual saved preview, explicit checked publication, GET/HEAD delivery, later edits and exact rollback; nested reorder/remove/Undo/Redo; six-package/incomplete drafts; invalid-link recovery; native metadata fallback; signed-out, other-tenant and staff refusal without draft mutation. Existing authoring cases remain registered and their asset-version assertion tracks the new cache token.

`BuilderPricingCardsTest.php` covers exact normalization, bounds and malformed shapes, retained errors, quality/public-content fences, rendered escaping, metadata-only saves, selected-byte immutability, broken-link review and reusable-section capture/load. Existing structured-block tests also exercise protected-page refusal of package links. A separate legacy comparison checks the complete preview and checked artifact against the merged typography source.

The existing guarded `CheckedBuilderReleaseWorkflowTest.php` now includes pricing in its native MariaDB capture, later-draft, backup staging, contention/fault recovery and explicit rollback workflow. Run it only in the already configured disposable hosted CI fixture. Its existing opt-in loopback server guard is unchanged. Local checks do not establish native MariaDB behavior; fresh hosted proof is required before ready.

Human novice, screen-reader and physical-device acceptance remains separate. This increment does not complete the broader Foundation card or deploy a customer site.
