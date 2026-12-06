# Seven art-directed editable blocks

This batch adds seven distinct structured designs across quotation, pricing, CTA, cards and content. They use the existing typed schema and one shared Add block picker. Industry tags are discovery metadata; each block works alongside any other industry. Bootstrap, previews and approved imagery remain local.

The stable IDs originated in an unpublished held batch. None were in the published inventory. These are their first counted additions; the earlier held total is not reused. The two hero IDs from that batch were already replaced and counted separately. The technical inventory becomes **226** (39 compositions, 33 heroes, 136 other typed sections and 18 qualified existing IDs); 774 remain against the numeric target. Technical counts do not establish visual acceptance. The wider visual audit is still open; the user-confirmed hero pair retains its explicit approval record, and no further user approval is claimed.

| Stable ID | Type | Design |
| --- | --- | --- |
| `section-testimonials-open-principle-posters` | testimonials | Studio principle posters |
| `section-testimonials-principle-reference-plates` | testimonials | The working reference |
| `section-cards-enquiry-decision-bands` | cards | Enquiry decision bands |
| `section-content-setting-note-reading` | content | Setting note reading |
| `section-cta-invitation-anchor` | cta | Bookshop invitation |
| `section-pricing-offer-title-address` | pricing | Garden consultation folios |
| `section-pricing-handover-premise` | pricing | Retail handover dossiers |

The quotation posters give every original principle equal headline priority with a compact signature register and a separate section margin. The reference plates put their source captions beside substantial images underneath the statements. These differ from the existing source ledger, credit wall, continuous reading columns and lead-quotation casebook. Samples explicitly identify original studio working principles and make no customer endorsement claims.

The illustrated cards place a full-width native enquiry band between the subject/image stage and preparation. The setting note uses existing `media_before_body`/`body_reading_spread` hooks: only the opening paragraph group crosses the picture edge; a substantial continuation stays outside it. It differs from the lodge hero's complete invitation inside one overlapping card. Optional media and single-paragraph fallback remain ordinary typed content.

The bookshop CTA makes the real native enquiry action the dominant typographic cover, with preparation beside it. Garden consultation folios give offer identity its own broad margin and keep scope/actions adjoining. Handover dossiers promote the first real inclusion as the primary statement while keeping the offer, quote basis and action complete. The design remains one layout when repeated, recolored or mirrored within the section; those variations add no counts. Pricing fields use the existing site text-role family/size variables and native enquiry paths.

## Validation

Passed in the integrated checkout based on `aa177873`:

- 270 actual saved-preview/immutable checked-output renders: seven designs, 45 typed/media/tone cases, widths 320/768/1200. Ownership, alternative text, captured media bytes, complete copy, contrast, focus, type boundaries and ordinary block preservation remain checked.
- Every one of those 270 cases also checks whole-word wrapping inside the viewport with doubled root text. These checks are permanent in the existing authored browser suite, already invoked in both CI profiles.
- 144 additional real-rendered quotation cases exercise one/three/six entries, seed/long edited copy, blank/local media, normal/doubled text and all three widths. Wide layout assertions protect the distinct poster margin and reference-plate/source relationships.
- Three editor workflows: all seven IDs through native keyboard search/insertion/Undo with no POST; a seventeen-design/twelve-category mixed-industry page in saved editor iframe and checked output at all three widths; members-only draft preservation.
- PHPStan and stable-ID/source/count guards. Desktop/mobile screenshots from all three independent families were visually reviewed before publication. The existing 219-entry parent passed all 17 hosted CI jobs.

Reproduce with local `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS` environment paths:

```sh
BUILDER_AUTHORED_IDS=section-testimonials-open-principle-posters,section-testimonials-principle-reference-plates,section-cards-enquiry-decision-bands,section-content-setting-note-reading,section-cta-invitation-anchor,section-pricing-offer-title-address,section-pricing-handover-premise node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
BUILDER_EDITOR_DESIGN_IDS=section-testimonials-open-principle-posters,section-testimonials-principle-reference-plates,section-cards-enquiry-decision-bands,section-content-setting-note-reading,section-cta-invitation-anchor,section-pricing-offer-title-address,section-pricing-handover-premise node --test --test-name-pattern='authored sections across|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

Evidence: `/home/ubuntu/sitecritter-evidence/p1-seven-block-art-direction-20261205`. Independent development evidence remains in `p1-principle-art-direction-20261205`, `setting-conversations-polish-20261205` and `p1-offer-polish-20261205` under the same evidence root. Existing editor/core and Critter's FAQ/museum design changes are preserved. Keep #505 in draft. No merge or deployment.
