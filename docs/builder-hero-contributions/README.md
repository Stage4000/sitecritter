# Handcrafted header and hero designs

Twelve original designs extend the existing typed `hero` block. Four editorial headers, four media introductions and four campaign openings use different reading structures and visual priorities. Each has complete copy and an action, supports an optional author-selected image, and remains useful without an image. They are individual editable sections, not page templates, industry packs or new block types.

The implementation preserves the existing heading/subheading/body/image/alternative-text/action/style fields. Registered layout IDs are admitted only for hero blocks. Unknown and cross-type layouts fall back to the existing default. Source definitions cannot preselect another customer's upload or introduce an image URL. Authors use the existing media controls after insertion. The checked-render test copies an existing repository illustration into a disposable fixture's owned media; that illustration is verification media, not bespoke photography for these samples.

All CSS is scoped to registered layout IDs, inherits site fonts and accent colors, and uses local Bootstrap primitives. Styles load only on pages that contain one of these designs. Images retain the existing ownership and authored-alternative-text behavior. The first hero keeps the meaningful h1; subsequent heroes use h2. Industry metadata is for discovery only.

## Current acceptance gate

**These 12 are not yet added to the accepted count on this branch.** Their data, rendering and visual review are complete. The core editor remains Critter's ownership: active editor JavaScript and views were deliberately left unchanged. [core-editor-handoff.patch](core-editor-handoff.patch) contains the small shared-picker hook, inert JSON payload, asset-cache update and focused test registration for Critter to integrate. It applies cleanly to the current source and has been tested in a disposable checkout, including native keyboard insertion of all 12 and a mixed-industry editor/checked page. The active branch still needs that owner integration and exact-head checks before these 12 count.

The strict cumulative verified floor therefore remains 39, with 961 to verify toward 1,000. After the owner integrates and verifies this patch, these 12 can increase that floor to 51. Image modes, light/tint/dark choices, preview diagrams and fixtures add zero to the count. The separate legacy 85 audit remains unchanged.

## Designs

- `hero-editorial-masthead`: oversized statement above a separate reading/action rail.
- `hero-consultation-title-rail`: title beside the supporting brief, optional image below.
- `hero-compact-directory-header`: compact title/action band above practical guidance.
- `hero-document-cover`: upper introduction and optional image above a distinct footer brief.
- `hero-product-stage`: centered introduction above a contained product-image stage.
- `hero-cover-note`: wide photograph with a protected solid note crossing its lower edge.
- `hero-project-brief`: image/title opening above a full-width project brief.
- `hero-workbench-intro`: title-over-image column beside an independent supporting brief.
- `hero-campaign-poster`: large statement with an offset brief and optional artwork.
- `hero-event-billboard`: centered invitation and a separate participation/action band.
- `hero-launch-three-zone`: title, central media and supporting/action zones.
- `hero-opening-letter`: narrow reading column, signoff action and optional portrait.

The source-family documents explain actual content and layout roles. [catalog-audit.json](catalog-audit.json) records IDs, status, rationale, source hashes and the remaining integration gate. None is a mirrored or recolored copy counted again.

## Reproduce

Use the repository's existing PHP, Node, Playwright and Chromium setup. Browser tests use intercepted requests and disposable SQLite fixtures; no listener, provider or live backend is enabled.

```sh
node --test tests/Browser/BuilderCompositionCatalogTest.mjs tests/Browser/BuilderHeroCatalogTest.mjs
```

Set `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS` as in the existing browser workflow. Optional `BUILDER_HERO_EVIDENCE` writes actual-service screenshots and a JSON render report.

For the core owner, use a separate clean checkout with this design commit, then apply the reviewed handoff:

```sh
git apply --check docs/builder-hero-contributions/core-editor-handoff.patch
git apply docs/builder-hero-contributions/core-editor-handoff.patch
node --test --test-name-pattern='authored heroes|owned-image heroes' tests/Browser/BuilderSectionLibraryTest.mjs
node --test tests/Browser/BuilderProductAuthoringTest.mjs
```

Render acceptance covers every design at 320/768/1200, light/tint/dark backgrounds, image-free and owned-image states, saved previews and verified checked output. It checks complete typed copy, actual image loading, alternative-text privacy, unknown/cross-type rejection, unowned-image refusal, ordinary-block preservation, overflow, contrast, action targets and focus. New render suites are now explicitly included in both existing CI browser profiles. The owner patch registers the picker tests in that same existing library suite; it does not introduce a second picker or synthetic data injection.

No merge or deployment. Keep #505 draft while the core hook, exact-head CI and the broader 1,000-design acceptance target remain incomplete.
