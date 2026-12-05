# Seven original library sections

This batch adds seven designs to the existing shared picker, bringing the verified inventory to 209. The remaining target is 791. Industry labels support discovery; all seven can be combined with other industries and ordinary blocks. Existing typed fields, typography, native controls and local media remain editable.

| Stable ID | Distinct reading hierarchy |
| --- | --- |
| `hero-invitation-broadside` | Modest identity and direct action precede a dominant invitation band; picture and preparation share the lower stage. |
| `hero-picture-caption-opening` | Only title and invitation form the opaque caption crossing the lower picture edge; body and action close outside it. |
| `section-cards-picture-edge-headlines` | Each oversized subject bridges its reference-picture edge; the complete brief and action occupy a separate lower stage. |
| `section-cards-invitation-first-briefs` | The real enquiry link is the primary large invitation; smaller subject, preparation and reference imagery explain it below. |
| `section-process-relocation-stage-chapters` | Each native ordered stage has a full-width running chapter heading above an inset passage. Narrow/enlarged and reduced-motion views retain complete linear stages. |
| `section-pricing-occasion-quote-headline` | A dominant full-width quotation-basis band precedes quieter purpose and inclusion measures. These are enquiry routes with scope agreed by the business. |
| `section-content-reference-spine-reading` | A shared central title and complete illustration sit between two outer reading measures. The one editable body preserves its paragraph sequence; no-image and narrow views are linear. |

All seven passed 342 actual saved-preview and checked-output renders at 320/768/1200 across three tones and the applicable blank, owned and approved-media states. Direct font/bounds assertions protect the new hero, card and shared-reference hierarchies. Five editor workflows cover every new ID through keyboard search/insertion/Undo, owned-media mixing, a real twelve-category mixed-industry saved iframe and checked page, and members-only preservation. PHPStan and the accepted-source/count guard pass.

Additional evidence includes 36 normal/single/long, media and 200% cases for the reference spine; 72 card cases with contrast, keyboard focus and selectable text; 144 process/pricing cases covering counts and enlarged text, plus actual running-header and reduced-motion checks; and 64 hero cases followed by 14 affected desktop checks after visual polish. These are validation cases, never additional designs.

Canonical card and quotation seed images now participate in the actual render matrix whenever present. All five image-seeded card designs passed 360 renders, including the three preceding designs. Section screenshots capture document bounds at the initial scroll position, preserving the natural starting positions of sticky headings.

Focused commands use the existing local Playwright, Bootstrap CSS and Chromium configuration:

```sh
BUILDER_HERO_IDS=hero-invitation-broadside,hero-picture-caption-opening node --test tests/Browser/BuilderHeroCatalogTest.mjs
BUILDER_AUTHORED_IDS=section-content-reference-spine-reading,section-cards-picture-edge-headlines,section-cards-invitation-first-briefs,section-process-relocation-stage-chapters,section-pricing-occasion-quote-headline node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
BUILDER_EDITOR_HERO_IDS=hero-invitation-broadside,hero-picture-caption-opening BUILDER_EDITOR_DESIGN_IDS=section-content-reference-spine-reading,section-cards-picture-edge-headlines,section-cards-invitation-first-briefs,section-process-relocation-stage-chapters,section-pricing-occasion-quote-headline node --test --test-name-pattern='authored heroes are|owned-image heroes mix|authored sections across|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

CI leaves focus variables unset and checks the complete library. Parent `3e1fb9da` passed all 17 hosted jobs. Local logs, actual PNGs and the exact tested patch are in `/home/ubuntu/sitecritter-evidence/p1-coverage-integration-20261205`. No merge or deployment is implied; the 1,000-design target remains incomplete.
