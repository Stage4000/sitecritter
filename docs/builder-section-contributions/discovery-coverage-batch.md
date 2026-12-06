# Nine designs for gallery, enquiry and principle discovery

Nine new editable blocks expand four categories in the shared Add block picker. All use the existing typed schema, local Bootstrap and approved local imagery. Industry labels support discovery only. No variations, images, fixture cases or repeated entries add to the design count.

| Stable ID | Type | Design |
| --- | --- | --- |
| `section-gallery-expanding-scene-sequence` | gallery | From detail to scene |
| `section-gallery-equal-proof-sheet` | gallery | Equal image proof sheet |
| `section-gallery-chapter-break-essay` | gallery | Chapter-break image essay |
| `section-testimonials-principle-headwords` | testimonials | The principle index |
| `section-testimonials-principle-image-folios` | testimonials | Working image folios |
| `section-testimonials-principle-cut-in-spreads` | testimonials | The cut-in principle spread |
| `section-form-field-chapters` | form | Field chapters |
| `section-form-parallel-reply-lanes` | form | Parallel reply lanes |
| `section-cta-conversation-seal` | cta | Conversation seal |

The gallery structures change visual hierarchy: a detail-to-setting sequence expands image measures along one baseline; a continuous matted proof sheet gives images equal priority; and an image essay places a real heading band between an opening diptych and a smaller continuation. Source order and complete images remain available on phones and with enlarged text. They differ from the existing leading-image storyboard, central-reference table, overlapping insets, sticky reader, scrollable workboard and opening title plate.

Native field chapters give each actual label/control a full-width sequential writing stage. Parallel reply lanes put native fields in simultaneous desktop lanes and restore ordinary reading on phones. The conversation seal attaches one real circular enquiry action to the closing edge of a framed letter. Forms retain native fields/order, optional phone, required states, unchanged handling text, disabled preview actions and checked submission. No extra fields, artificial step controls or transaction claims are introduced.

Quotation headwords give the source identity the dominant typographic role. Illustrated folios lead with a complete image beside source-before-quote reading. Cut-in spreads attach a source tab to an image stage while placing the complete statement on a separate opaque panel crossing its lower edge. These differ from earlier quote-led posters, source ledgers, credit walls, reference plates and lead-quotation casebooks. Sample copy is original and explicitly framed as studio working principles, never customer endorsements.

## Integrated evidence

On parent `dc98846d`, all nine passed 450 actual saved-preview/immutable checked-output renders across 75 media/tone/type cases at 320/768/1200. Every render also passed doubled-root-text whole-word and viewport checks. Gallery cases cover empty, single and maximum 12-image states; empty galleries intentionally render a heading without blank tiles or a grid decoration marker. Three quotation designs additionally passed 216 one/three/six-entry, long edited copy, optional-image, normal/doubled-text cases with full text and attribution preserved.

Native keyboard search/insertion/Undo passed for all nine IDs without POST. A real twenty-design/twelve-category mixed-industry page passed saved editor iframe and immutable checked output at all three widths, including local image capture and native form states. That page includes eight new designs and one new form; the other form is verified separately in the typed saved/checked matrix because each page allows one contact form. Members-only preservation, PHPStan and stable-ID/source/count guards passed. Desktop/mobile visuals from all three independently developed families were reviewed before integration.

Both focused reflow helpers now explicitly skip when their selected subset is empty. This fixes focused gallery/form/older-hero commands while retaining unknown-ID rejection in the canonical suites. Focused non-principle gallery and non-directed hero regressions passed. Existing CI profiles already invoke all expanded browser checks.

Reproduce using the local `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS` paths:

```sh
BUILDER_AUTHORED_IDS=section-gallery-expanding-scene-sequence,section-gallery-equal-proof-sheet,section-gallery-chapter-break-essay,section-testimonials-principle-headwords,section-testimonials-principle-image-folios,section-testimonials-principle-cut-in-spreads,section-form-field-chapters,section-form-parallel-reply-lanes,section-cta-conversation-seal node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
BUILDER_EDITOR_DESIGN_IDS=section-gallery-expanding-scene-sequence,section-gallery-equal-proof-sheet,section-gallery-chapter-break-essay,section-testimonials-principle-headwords,section-testimonials-principle-image-folios,section-testimonials-principle-cut-in-spreads,section-form-field-chapters,section-form-parallel-reply-lanes,section-cta-conversation-seal node --test --test-name-pattern='authored sections across|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

Evidence: `/home/ubuntu/sitecritter-evidence/p1-discovery-coverage-20261205`. Independent galleries, writing invitations and quotation evidence remain at `gallery-visitor-studies-20261205`, `p1-writing-invitations-20261205` under that evidence root and `/tmp/sitecritter-quotation-discovery-evidence` respectively.

The technical inventory is 235: 39 compositions, 33 heroes, 145 other typed sections and 18 qualified existing IDs. Numeric remainder: 765. This batch was independently reviewed against the user-confirmed hero benchmark; only the explicit two-hero list records user confirmation. The wider visual audit and 1,000 high-quality block target remain open. Existing editor/core, hero art direction and Critter's FAQ/museum work are preserved. Keep #505 in draft; no merge or deployment.
