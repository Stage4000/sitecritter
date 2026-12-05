# Reading and action sections

Four proposals extend category coverage: one content section and three CTAs. Each has its own practical visitor task. The contribution stops below the requested ceiling because further image/title permutations, framed boxes, fixed title rails and typography variants overlap existing layouts or fail the structural bar.

| ID | Visitor task | Field relationship |
| --- | --- | --- |
| `section-content-run-in-story` | Understand the personal context that helps interpret an object before discussing a possible contribution. | The actual heading occupies the beginning of the passage. Prose starts beside it and returns beneath it; an optional image follows the complete reading stage. |
| `section-cta-product-question-bridge` | Ask a useful product question before choosing an item or option. | At wide widths the action sits between the question and a separate preparation zone. Phones preserve the natural question, preparation and action sequence. |
| `section-cta-group-enquiry-close` | Prepare a group-participation enquiry with a clear purpose and practical requirements. | Purpose and preparation form two parts of one brief; a full-width action band closes both parts. |
| `section-cta-reference-conversation` | Start a reference conversation with the research question and sources already checked. | The action continues the final reading line rather than occupying its own rail, ticket or signoff panel. It can wrap naturally while retaining a full target. |

## Distinctness review

These do not add row-width recipes or count their picker aliases as designs. Each changes the relationship between the existing fields:

- Run-in story differs from margin-notes, which keeps the entire body in a separate right column. The run-in body visibly returns below the heading. It does not split prose into editorial-columns. The optional image follows the reading stage rather than creating a copied hero split or cover arrangement.
- Product question bridge separates heading and preparation copy, with the action as the actual bridge between them. It does not wrap a copy column and side action in an action-ticket, and it has no repair-callout stripe. The hero three-zone launch uses a central image and keeps its action with the support copy; this CTA instead gives its sole action the central zone.
- Group enquiry close has a two-part brief and one shared action footer. It does not reproduce the hero consultation rail, whose action belongs to the right reading column, or the hero event billboard, whose action sits beside its practical brief.
- Reference conversation makes the action part of a continuous reading passage. The opening-letter hero instead gives its action a separate signoff line. This is a source-order text/action flow, not a font or border variant of that hero.

Source review covered the actual content and CTA renderers, the named editorial-columns/margin-notes/action-ticket/repair-callout rules, the twelve hero structures and the current section contributions. A new industry, copy, color, diagram or mirrored arrangement contributes zero to the count.

## Implementation

The JSON follows the existing section contribution contract. Content uses heading/body and empty image URL/alternative fields; CTAs use heading/body and a short `/contact/` action. Copy is complete and qualitative, with no invented proof, service guarantee, testimonial, date or preset media.

`App\Services\BuilderSectionStyles\ReadingAndAction::css()` scopes every selector to an owned `[data-builder-block][data-layout="..."]`; CTA selectors also require `.builder-cta`. Fonts, tone colors, accent and existing focus treatment are inherited. No asset, generated text, script or motion is introduced. Root may decorate shells as local Bootstrap rows and copy wrappers as half-width columns; scoped rules contain and reset those primitives where the reading structure needs a different layout.

The run-in heading floats only from 768px, inside a flow-root copy wrapper. It is a heading and not a floated extra quote. The CTA bridge moves to three zones only from 900px; narrower layouts retain source order. The other CTA structures use the original heading/body/action DOM order at all widths. Flexible tracks, natural text wrapping and content-driven heights are used throughout. CTAs retain at least 44px targets; the closing band uses 56px.

## Verification and acceptance

PHP syntax and static checks pass: four unique IDs, valid diagram rows, complete typed fields, headings within 120 characters, actions within 26 characters, matching type/layout identities and the existing tone/spacing choices. All 44 CSS selector lines retain the owned-layout scope. No asset, generated text or motion occurs in the stylesheet; no ID collides with other currently present section contributions.

A renderer-shaped Chromium fixture passed 45 cases across 320/768/1200 and light/tint/dark: the content design with and without an image, and all three CTA designs. Checks cover document and field overflow, action height of at least 44px, keyboard reachability, actual text ranges beside and below the floated heading, image placement after the passage, central-action placement, full-width closing action and the inline final invitation. Desktop and phone screenshots of every layout, including both image states for content, were inspected. The temporary photo is an existing repository illustration used for geometry only; it is absent from source data and is not an image-ownership test.

Evidence: `/tmp/sc-reading-action-v9xs8iw7/measurements.json`, `fixture.json` and `<id>-<none|image>-<320|1200>.png`. These fixtures are contribution evidence only. Root owns actual parsing, typed layout and media fences, editor insertion, preview/checked delivery, visual acceptance and the counted inventory. No proposal here is counted before those gates pass.

Only `config/builder-section-contributions/reading-and-action.json`, `src/Services/BuilderSectionStyles/ReadingAndAction.php` and this document are changed for this batch. The earlier three card designs remain unchanged. No shared catalog, editor, views, schema, branch, commit or live service is modified.
