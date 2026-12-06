# Eight sections across six categories

This batch adds eight original layouts to the same editable Add block picker. The verified inventory is 217 designs, with 783 remaining to reach 1,000. Industry labels support discovery and impose no combination restrictions.

| Stable ID | Reading structure and visual hierarchy |
| --- | --- |
| `section-faq-question-chapters` | Modest collection identifier, dominant native question headings and comfortable inset answer passages. Each disclosure remains independent. |
| `section-form-title-reading-margin` | Only the title occupies an orientation margin. Preparation, identity, optional phone, message, handling and action stay together in the writing column. |
| `section-form-handling-preface` | Preparation and unchanged native handling information open together, before a complete full-width identity/message stage. |
| `section-gallery-opening-title-plate` | The section heading is an opaque exhibition label crossing the first picture; later complete illustrations continue the collection. |
| `section-gallery-central-reference-table` | Each set has one larger central reference surrounded by smaller independent studies; additional sets support up to twelve images. |
| `section-facts-enquiry-reference-band` | Quiet terms share a continuous masthead over a dominant aligned explanation band, preserving real list items. |
| `section-facts-project-field-records` | Small inset term legends identify expansive independent explanation fields. The complete explanatory passage carries the emphasis. |
| `section-features-visit-position-statement` | One dominant full-width opening account leads into a compact supporting digest. |

All eight passed 180 actual saved-preview and checked-output renders at 320/768/1200 across three tones, including the forms' optional-phone variants. Local image bytes, exact alternatives, complete copy, contrast, focus, form states and tenant media boundaries remain covered. Three editor workflows verify every new ID through native keyboard search/insertion/Undo, a real twelve-category mixed-industry saved iframe and checked page, and members-only preservation. PHPStan and accepted-source/count guards pass for all 217 IDs.

Independent prototype checks pass 36 answer/contact cases and 158 keyboard checks, 108 gallery cases across one/three/twelve images and enlarged text, and 216 facts/features cases across supported counts, tones and enlarged text. Actual desktop outputs and phone/desktop prototypes were reviewed. These validation cases do not add designs to the count.

Focused commands use the existing local Playwright, Bootstrap CSS and Chromium configuration:

```sh
BUILDER_AUTHORED_IDS=section-faq-question-chapters,section-form-title-reading-margin,section-form-handling-preface,section-gallery-opening-title-plate,section-gallery-central-reference-table,section-facts-enquiry-reference-band,section-facts-project-field-records,section-features-visit-position-statement node --test tests/Browser/BuilderAuthoredCatalogTest.mjs
BUILDER_EDITOR_DESIGN_IDS=section-faq-question-chapters,section-form-title-reading-margin,section-form-handling-preface,section-gallery-opening-title-plate,section-gallery-central-reference-table,section-facts-enquiry-reference-band,section-facts-project-field-records,section-features-visit-position-statement node --test --test-name-pattern='authored sections across|real mixed-industry authored|authored public-resource' tests/Browser/BuilderSectionLibraryTest.mjs
```

CI leaves focus variables unset and checks the complete catalog. Parent `6d0e6f8c` passed all 17 hosted jobs. Logs, actual PNGs and the tested patch are in `/home/ubuntu/sitecritter-evidence/p1-balanced-coverage-integration-20261205`. The draft remains open; no merge or deployment is implied. The 1,000-design target is incomplete.
