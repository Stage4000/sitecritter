# Features and facts expansion candidates

Provider family: `features-and-facts-expansion`.
CSS provider: `App\Services\BuilderSectionStyles\FeaturesAndFactsExpansion`.
The source is registered at `config/builder-section-contributions/features-and-facts-expansion.json`. Active core editor sources remain unchanged; picker availability and accepted counting require the owner handoff. The root integration moved the responsibility-tree connector trunk to the parent list so no child cell acquires positive horizontal overflow.

This handoff contains **five candidates: three feature lists and two qualitative fact layouts**. It does not claim five per category or an accepted catalog count. The review compared the existing named layouts, authored families and generic compositions before implementation, then rejected additional weak proposals after viewing their actual rendered output.

| Stable ID | Visitor task | Hierarchy and originality rationale |
| --- | --- | --- |
| `section-features-clause-flow` | Scan the ingredients of a useful workshop enquiry. | Complete, content-sized clauses wrap freely. There are no equal assigned columns or fixed card widths; the sample deliberately varies statement lengths to show the flowing reading measure. |
| `section-features-brief-branches` | Understand how content, design and delivery stay connected to a shared brief. | A common opening branches into three peer responsibilities and rejoins at a shared review. Connecting rules express the relationship; the opening and closing are shared statements rather than independent full-width cards. |
| `section-features-bookend-lanes` | Keep a project discussion grounded in its purpose and closing decision. | Persistent opening and closing lanes frame three practical notes in a central stack. Both bookends span the complete middle stack; this is not a single featured item followed by supporting cards. |
| `section-facts-run-in-glossary` | Understand report terminology before comparing its records. | Each term begins its own complete definition paragraph. The explanation runs immediately after the term and uses the full reading measure, rather than a separate value block or fixed label column. All facts are qualitative definitions. |
| `section-facts-responsibility-tree` | Connect a scope to the people, materials and corresponding records involved. | A shared root spans two branches. Approvals remain connected to people and records to materials in a second depth level. The root/branch/leaf relationship differs from a large lead fact with an unrelated supporting stack. |

## Editorial and structural review

Each candidate has its own practical sample, complete source fields and exact style layout token. There are no preset images, invented metrics, fake endorsements, billing controls, blank fields or instructions to fill out the template. Industry labels support discovery and impose no category restriction. Existing feature and fact editor controls remain the source of every visible word.

The circular review proposal was removed because the rendered center looked empty and its relationship was unclear. The interpretation chain was removed because its result was too close to a three-column fact row with decorative arrows. Vertical reference spines were withheld because changing the label's writing axis did not sufficiently distinguish them from the existing fact ledger. Ordinary equal-column lists, caption reversals and another featured-first treatment were also rejected. No removed ID remains in the data or provider CSS.

## Responsive behavior

All rules are scoped to an exact candidate layout. The provider uses the native feature/fact list markup and tolerates local Bootstrap `row g-3` / `col-md-6` decoration. It preserves source order, complete editable text and normal list semantics. Connector pseudo-elements contain only empty decoration, have no pointer behavior and introduce no generated labels or controls.

Branch/rejoin activates at a container width of `44em`; bookends and the responsibility tree activate at `50em`. Container-query relative units use the query container's computed values, so enlarged text raises the space needed for those diagrams. See [CSS Conditional Rules Level 5](https://www.w3.org/TR/css-conditional-5/#container-lengths). Narrow views and 200% text return to a complete linear list. The content-sized clause flow and inline glossary retain natural wrapping.

The three relationship layouts activate only when the list has exactly five entries. Changing the entry count through the native editor returns to the complete linear presentation; it cannot leave an edited extra item in an implicit diagram position. Browsers without container-query support receive that same complete fallback.

## Isolated verification

- `php -l src/Services/BuilderSectionStyles/FeaturesAndFactsExpansion.php` passed.
- JSON validation passed: five unique IDs with no existing config ID collision; complete discovery/task/hierarchy metadata; headings and typed fields within limits; positive preview rows summing to 12.
- All five samples survived `BuilderBlockStack::parse()` with every content field preserved. Only the unregistered layout token was substituted with the supported `stacked` style for this schema check. This is not a registry acceptance test.
- The isolated probe used the actual private feature/fact renderers, existing block CSS, local Bootstrap grid CSS and this provider. It passed **240 cases**: five designs × sample/long/single/maximum entry counts × 320/768/1200 widths × 100%/200% text × native/Bootstrap-decorated lists.
- Assertions covered complete source-order text, positive contained text bounds, no document overflow, no overlapping list entries and the intended desktop spatial relationships. Long fixtures exercised the 500-character feature limit and 120/240-character fact limits. Synthetic test copy was not stored in the candidates.
- A CSSOM audit passed all 39 parsed selector rules: each is scoped to one of the five exact layout IDs. Generated content is empty decoration only; there are no URLs, imports, motion rules or fake control affordances.
- Final desktop screenshots were reviewed for hierarchy and legibility; narrow and doubled-text captures were also inspected. Final 240-case probe evidence is `/tmp/sc-features-facts-mAsPWq`; its temporary executable is `/tmp/sc-features-facts-probe.mjs`. A separate 30-case sample capture is `/tmp/sc-features-facts-YhQ7nJ`.

Reproduction in this checkout:

```sh
PLAYWRIGHT_MODULE=/tmp/sc-free-browser.4YWPx1/node_modules/playwright-core/index.mjs node /tmp/sc-features-facts-probe.mjs
```

The integration owner must still register the provider, move the candidate data, and run the real catalog/parser, picker, preview and checked-release gates. These candidates remain uncounted until those gates and the broader originality review pass.
