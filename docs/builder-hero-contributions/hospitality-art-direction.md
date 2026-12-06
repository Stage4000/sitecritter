# Hospitality hero art direction

This pass upgrades two existing source identities from the technical catalog. It adds **zero** designs to the inventory: the technical count remains 219. The user-confirmed studio/workshop pair remains the only explicitly user-approved pair. These hospitality designs have been independently reviewed against that benchmark; no additional user approval is claimed.

`hero-product-stage` (Gather round the table) introduces a restaurant with a deliberately oversized centred headline, a compact ruled eyebrow, concise editable copy and one enquiry action. The panoramic dining scene follows the complete invitation. Its checked geometric edge gives the image stage an identity without introducing fake controls, stats or additional content fields. At phone widths the scene becomes taller and the introduction stays complete above it.

`hero-cover-note` (The slow weekend) opens with a forest retreat scene. A solid paper invitation crosses its lower edge; a large editorial headline and a separate practical enquiry lane share the desktop card. Mobile returns to one intentional reading column. Removing the image removes the overlap and reserved scene space. All copy remains on an opaque surface in each tone.

Both use existing typed hero fields, ordinary editable approved/owned media, the same Add block picker, inherited site typography and accent, local Bootstrap and native links. The sample scenes are existing integrity-pinned local assets. No assets, dependencies, locks, page templates, schema fields or core editor behavior were added.

Focused reproduction uses the existing browser environment variables (`PLAYWRIGHT_MODULE`, `FORMS_BOOTSTRAP_CSS`, `CHROMIUM_BIN`):

```sh
BUILDER_HERO_IDS=hero-product-stage,hero-cover-note node --test tests/Browser/BuilderHeroCatalogTest.mjs
BUILDER_EDITOR_HERO_IDS=hero-product-stage,hero-cover-note BUILDER_EDITOR_DESIGN_IDS=section-faq-question-chapters node --test --test-name-pattern='authored heroes are|owned-image heroes mix|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

The hero suite now includes a real-rendered-copy reflow regression for all four art-directed heroes. It checks complete text, whole-word wrapping, viewport fit and native keyboard reachability at 320/768/1200, normal/doubled root text, base/edited long copy and blank/local imagery. The ordinary saved/checked render test also protects the desktop type/image compositions against CSS cascade regressions. Both existing CI profiles already invoke this suite.

Local evidence: `/home/ubuntu/sitecritter-evidence/p1-hospitality-hero-polish-20261205`. The focused matrix covers 108 actual saved/checked renders and 48 reflow cases for these two heroes; editor evidence covers native search/insertion/Undo, owned-image mixing, fifteen mixed-industry designs across all twelve categories in saved editor preview and immutable checked output, and members-only preservation. The full 33-hero regression passed 1,566 saved/checked renders and 96 enlarged-copy cases across all four art-directed heroes. Focused desktop-composition assertions, catalog source/count guards and PHPStan also passed.

This work sits on top of Critter's independent FAQ/museum-guide art direction at `43caa54e`; its two files are preserved unchanged. Keep #505 in draft. The earlier plain-layout batch remains held. The 1,000 high-quality block target and wider visual audit remain incomplete. No merge or deployment.
