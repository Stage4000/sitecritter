# Header and image-led collection designs

Nine new editable designs add two hero relationships, four image-led card structures, one action-led invitation and two image collections. They use the existing typed fields, shared Add block picker, local Bootstrap/approved media, site typography/accent and native links. Near-duplicate proposals were not registered or counted; mirrors, crop/recolor changes, repeated items and fixture variants add no designs.

| Stable ID | Type | Design |
| --- | --- | --- |
| `hero-practical-scene-note` | hero | Practical scene note |
| `hero-persistent-enquiry-margin` | hero | Persistent enquiry margin |
| `section-cards-picture-spine-briefs` | cards | Picture spine briefs |
| `section-cards-image-essay-columns` | cards | Image essay columns |
| `section-cards-subject-caption-spreads` | cards | Subject caption spreads |
| `section-cards-image-bookmark-openings` | cards | Image bookmark openings |
| `section-cta-action-masthead` | cta | The action masthead |
| `section-gallery-reference-canopy` | gallery | The reference canopy |
| `section-gallery-persistent-comparator` | gallery | The persistent visual comparator |

The practical scene-note hero keeps its identifying heading/invitation outside the scene; only the practical body occupies the opaque image note, with a separate native enquiry tab across the lower edge. The persistent-enquiry hero puts a sticky native action margin beside the complete image-to-reading sequence, rather than beside the opening identification. These change the protected reading and action relationships rather than repeating the earlier scene/title/caption heroes.

Card picture spines sit between subject and preparation; image essays flow down natural reading columns; subject captions belong to the image while preparation/action share an adjoining reading; and image bookmarks attach the enquiry only to the opening picture above the full subject/brief. Media, card counts and actions remain editable and optional.

The action masthead gives the real native link the dominant opening above a subordinate identifying/preparation colophon. The reference canopy gives a broad setting a shared supporting-image apron without hiding image content. The persistent comparator keeps the first complete image beside later source-ordered comparisons during native page scrolling. Empty/single/maximum collections keep complete, deliberate fallbacks.

## Integrated evidence

On parent `2385d644`, passed:

- 108 actual hero saved-preview/immutable checked-output renders at 320/768/1200 across three tones and blank/approved/owned media, plus 48 seed/edited-long-copy, optional-media and normal/doubled-text cases. The sticky enquiry's visibility is asserted after scrolling through long reading.
- 828 actual saved/checked section renders across 138 media/tone/type/count/action cases, each with a doubled-root-text whole-word/viewport check. Card counts 1/6, missing actions, partial actions, missing imagery, gallery counts 0/1/12 and edited CTA copy are included. A native-scroll assertion keeps the complete first reference image beside a later comparison image for default and maximum collections.
- Five editor workflows: native search/insertion/Undo for both heroes and all seven sections; owned-image hero mixing; a real seventeen-design/twelve-category mixed-industry page containing all nine new designs in saved editor iframe and immutable checked output; and members-only preservation. All required widths passed.
- PHPStan and stable-ID/source/count guards. Independent desktop/mobile visual reviews across all families. Further edited/full-200% hero and card matrices and isolated gallery image-ratio/occlusion/sticky checks remain in the independent evidence directories.

Before integration, the complete unchanged parent authored catalog passed 6,984 saved/checked renders over 211 canonical non-hero runtime entries, 1,476 enlarged reflows and 360 quotation stress cases. This runtime inventory includes useful compatibility entries and is separate from accepted design accounting; those entries do not inflate the accepted total. Parent hosted CI passed all seventeen jobs.

Use the existing local `PLAYWRIGHT_MODULE`, `CHROMIUM_BIN` and `FORMS_BOOTSTRAP_CSS` paths:

```sh
BUILDER_HERO_IDS=hero-practical-scene-note,hero-persistent-enquiry-margin node --test tests/Browser/BuilderHeroCatalogTest.mjs
BUILDER_AUTHORED_IDS=section-cards-picture-spine-briefs,section-cards-image-essay-columns,section-cards-subject-caption-spreads,section-cards-image-bookmark-openings,section-cta-action-masthead,section-gallery-reference-canopy,section-gallery-persistent-comparator node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
BUILDER_EDITOR_HERO_IDS=hero-practical-scene-note,hero-persistent-enquiry-margin BUILDER_EDITOR_DESIGN_IDS=section-cards-picture-spine-briefs,section-cards-image-essay-columns,section-cards-subject-caption-spreads,section-cards-image-bookmark-openings,section-cta-action-masthead,section-gallery-reference-canopy,section-gallery-persistent-comparator node --test --test-name-pattern='authored heroes are|owned-image heroes mix|authored sections across|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

Integrated evidence: `/home/ubuntu/sitecritter-evidence/p1-header-collections-20261205`. Independent evidence: `/home/ubuntu/sitecritter-evidence/hero-enquiry-perspectives-20261205`, `/home/ubuntu/sitecritter-evidence/p1-picture-route-folios-20261205` and `/tmp/sitecritter-invitation-gallery-evidence`.

Technical inventory: 256 (39 compositions, 35 heroes, 164 other typed sections, 18 qualified existing IDs); numeric remainder 744. Only the explicit two-hero list records user confirmation. This batch was independently reviewed against that benchmark; the wider visual audit and 1,000 high-quality block target remain incomplete. Existing editor/core and Critter work are preserved. Keep #505 in draft; no merge or deployment.
