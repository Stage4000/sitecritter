# Offers and voices expansion candidates

Provider family: `offers-and-voices-expansion`.
CSS provider: `App\Services\BuilderSectionStyles\OffersAndVoicesExpansion`.
The source and provider are registered at `config/builder-section-contributions/offers-and-voices-expansion.json`. Shared core editor and media sources remain unchanged; picker availability and accepted counting require the owner handoff.

This handoff proposes **one pricing hierarchy and one quotation hierarchy**. It deliberately stops below the requested upper bounds. Neither candidate is an accepted catalog count.

| Stable ID | Visitor task | Hierarchy and originality |
| --- | --- | --- |
| `section-pricing-inclusion-docket` | Understand the boundaries of a collection-scoping commission before requesting a proposal. | A persistent commercial rail holds the offer identity, quote basis, introductory brief and enquiry action. A longer inclusion record occupies the adjoining full-height reading area. The inclusions lead the document rather than becoming a footer beneath a commercial header or sharing the brief's column. |
| `section-testimonials-commonplace-flow` | Read concise historical excerpts alongside their source context. | On a comfortable reading width, quotations and their credits share a continuous inline measure. The next quotation continues the same flow after a small decorative rule. Each credit stays attached to its excerpt; there are no independent cards, attribution columns or shared caption rows. Narrow and enlarged-text views use separate complete quotation/credit paragraphs. |

## Inventory and rejected overlap

The pricing review covered native stacked/split pricing and all five existing service-pricing hierarchies: scope comparison, consultation menu, bundle/support, engagement ledger and quotation scope sheet. The quotation review covered native stacked/split entries, the named casebook, source ledger and credit wall. The active generic composition file contains FAQ, feature, card, process and fact kits, and no pricing or quotation kits. The broader authored families were also reviewed for repeated structural mechanisms.

The docket differs from the existing consultation menu because the commercial brief stays together in its narrow rail while the inclusion record occupies the primary reading area. It differs from the quotation scope sheet because the inclusions span beside the entire commercial rail, rather than underneath a split header. The sample deliberately supplies seven substantial, individually editable scope notes to make that relationship useful.

A commissioned-work menu in two CSS newspaper columns was implemented and inspected, then withheld: its rendered appearance remained too close to a two-column package deck. Stepped offer cards, simple price/action reordering, mirrored ledgers, attribution flips and another large-lead quotation were rejected before handoff. They are absent from the final candidate and provider. No quota was filled with those variants.

## Practical copy and historical sources

The pricing record contains one complete planning commission with a qualitative proposal basis, unit, body, descriptive badge, seven inclusions and an editable `/contact/` action. It explains planning boundaries and outstanding decisions without promising delivery, outcomes, response times, specialist handling advice or a commercial amount. The action label is within 26 characters and all headings are within 120 characters. No billing controls or backend billing behavior are introduced.

The quotation record has two new public-domain excerpts, from a nineteenth-century speech and an eighteenth-century author's nineteenth-century letter. The visible section heading and each role explicitly frame them as historical inspiration. Both image fields are empty. These excerpts are not customer endorsements, and no historical portrait or customer record is supplied.

| Attribution | Verified primary institutional source | Excerpt length stored once in candidate data | Context |
| --- | --- | --- | --- |
| Frederick Douglass | [National Park Service: Thoughts for All Time](https://home.nps.gov/frdo/learn/historyculture/thoughts-for-all-time.htm) | 9 words | Opening sentence of the excerpt identified by the historic site as the West India Emancipation speech. Its context is the struggle for freedom, not a promise of commercial progress. |
| Thomas Jefferson | [Monticello: letter to John Adams, 1 August 1816](https://tjrs.monticello.org/letter/1388) | 14 words | Opening sentence of the archive's letter extract, concerning age and imagining the future. |

The verified wording and attribution were checked on 5 December 2026. Source URLs are also attached as discovery metadata, outside the typed content. Quoted wording is not repeated in this document. Neither source exceeds the 25-word quotation budget, and none of the earlier Franklin, Dickinson or Shakespeare excerpts is reused.

## Native schema and responsive behavior

The provider uses only the native `BuilderPricingBlock` offer markup and `BuilderService::renderStructuredBlock()` quotation markup. It preserves the native action links, semantic articles/figures, blockquotes, captions, feature lists and DOM order. Every CSS selector begins with one exact `.builder-pricing[data-layout="…"]` or `.builder-testimonials[data-layout="…"]` scope. Typography and colors inherit from the site; existing action contrast and focus styling remain in force.

Both layouts tolerate the integration owner's local Bootstrap `row g-3` and `col-md-6` decoration. They use text-relative `44em` container thresholds, returning to linear reading when narrow or when text is enlarged. Browsers without container queries receive that complete fallback. The docket supports added or removed plans without reserving an empty panel. It never hides or truncates inclusions. The quotation flow supports one through six entries, long credit fields and the native optional portrait node. The only generated content is an empty decorative rule between excerpts on wide views.

Portrait verification used a temporary geometric SVG and explicitly synthetic author/context fixture text. Those images and fixture identities are not saved in the candidate or shipped as assets. The source sample remains complete with no image. Real owned-upload admission and immutable media handling stay with the existing editor and release pipeline.

## Verification and remaining gates

- PHP lint passed for `OffersAndVoicesExpansion.php`.
- Candidate JSON passed unique-ID/no-active-config-collision checks, complete metadata, typed field limits, valid style tokens and positive preview rows summing to 12.
- Both samples survived `BuilderBlockStack::parse()` with every typed content field preserved. Only the unregistered layout ID was replaced with supported `stacked` during that schema check.
- Final isolated native-renderer CSS smoke passed **144 cases**: pricing and quotation samples; sample/long/single/maximum entries; 320/768/1200 widths; 100%/200% text; native/Bootstrap-decorated markup; and absent/present optional portraits for quotations. Long fields exercised the native 4,000-character description/quotation limits, 400-character inclusions and 160/240-character credit limits.
- Assertions covered complete field text, inclusion/quotation source order, contained positive text bounds, no document overflow, editable action destinations, action heights of at least 44 pixels and portrait decoding. The final run decoded 132 synthetic portrait instances. A six-case portrait capture added desktop/tablet/mobile visual evidence.
- A CSSOM audit passed all **34 parsed selector rules**, exact layout scoping and empty-only generated decoration; there are no asset URLs, imports, motion rules or fake controls in the CSS.
- Desktop, narrow, enlarged-text and optional-image screenshots were inspected. The continuous quotation credit text was enlarged during review, and narrow/enlarged-text views were changed to separate excerpt/credit paragraphs for clearer reading.

Final probe evidence: `/tmp/sc-offers-voices-S3riWc`. Optional-portrait captures: `/tmp/sc-offers-voices-ik7CMO`.

```sh
php -l src/Services/BuilderSectionStyles/OffersAndVoicesExpansion.php
PLAYWRIGHT_MODULE=/tmp/sc-free-browser.4YWPx1/node_modules/playwright-core/index.mjs node /tmp/sc-offers-voices-probe.mjs
PLAYWRIGHT_MODULE=/tmp/sc-free-browser.4YWPx1/node_modules/playwright-core/index.mjs node /tmp/sc-offers-voices-scope.mjs
```

The integration owner still owns provider registration, actual new-ID parse/save/picker/preview/checked-release tests, native owned-portrait controls and broader visual/originality acceptance. No count or publication claim follows from the isolated results.
