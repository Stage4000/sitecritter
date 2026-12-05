# Service pricing decisions

Five proposed pricing layouts, with 14 complete editable plans. The smaller set is intentional: further concepts based only on equal card grids, reversed columns, colors, or repeated package decks were not added. These five remain uncounted until the parent integrates and visually accepts them.

Only `config/builder-section-contributions/service-pricing-decisions.json`, `src/Services/BuilderSectionStyles/ServicePricingDecisions.php` and this note belong to this contribution. No editor, parser, renderer, combined catalog, repository branch or publishing state is changed by the contribution.

## Designs and visitor decisions

| Stable ID | Visitor task | Distinct hierarchy and originality rationale |
| --- | --- | --- |
| `section-pricing-scope-comparison` | Compare exploratory, defined-project and continuing work before requesting a proposal. | At desktop sizes, plan headings, quote basis, descriptions, inclusion areas and actions share aligned row bands across columns. The sample inclusion labels deliberately match: scope, working mode, output and next decision. Ruled inclusion cells support comparison. This is an alignment-based comparison, rather than independent equal-height pricing cards. |
| `section-pricing-consultation-menu` | Choose a first conversation, second opinion or next-phase design brief. | Each full-width menu entry keeps its service description and preparation list together on the left, with the quote basis and action grouped on the right. The practical reason to commission a conversation leads the row. It is neither a compact four-column ledger nor a row of standalone plan cards. |
| `section-pricing-bundle-and-support` | Choose a complete website project or commission focused discovery or review. | The full project panel spans beside two compact supporting offers. Its inclusion list describes the full project; each supporting offer explicitly limits its scope. This uses a persistent primary panel beside stacked alternatives, not the earlier featured-deck pattern of one full-width lead above equal cards. |
| `section-pricing-engagement-ledger` | Understand whether a photography estimate should cover a session, product set, assignment or recurring brief. | Each record has a category line above shared service / estimate basis / briefing details / action tracks. Multiple records use the same column positions. Unlike the consultation menu, the estimate basis and inclusion brief have separate aligned tracks, and the service heading aligns with their first content row. |
| `section-pricing-quotation-sheet` | Define what a website-copy review covers before requesting a written proposal. | A single scope sheet puts the review brief beside a proposal-basis area, then opens into a full-width itemized inclusion area and action footer. It is a structured quotation brief rather than another plan-grid option, document-cover hero or single ordinary stacked pricing card. |

The task and hierarchy are also stored with every JSON record. Industry labels are discovery metadata only and never restrict use with another business.

## Copy and commercial meaning

All displayed prices are qualitative quote bases such as “Session quote,” “Written proposal” or “By agreement.” No commercial amounts, discounts, popularity statistics, response promises, guarantees or checkout/subscription behavior are asserted. Each plan has its own heading, price basis, unit, body, inclusion list, descriptive badge and enquiry action. The one featured plan is labelled “Combined scope,” not a claim that it is popular or recommended by others.

The sample copy explains a visitor decision directly. It does not tell the site owner to fill in a placeholder or write an explanation. Every CTA is at most 26 characters and points to the editable `/contact/` site path. Section and plan headings are within the requested 120-character limit. No images, remote assets, invented testimonials or billing toggles are included.

## DOM, CSS and responsiveness

The renderer contract reviewed was `BuilderPricingBlock`: one `.builder-pricing-list` containing editable `.builder-price-card` articles with their existing badge, heading, price, unit, body, feature list and action. Typed pricing parsing accepts at most six plans and twelve features per plan; this contribution stays within both bounds.

Every CSS selector is scoped to one exact `.builder-pricing[data-layout="…"]`. `ServicePricingDecisions::css()` supports both the natural pricing list and the parent’s `.row.g-3` / plan `col-md-6` decoration. It resets the decorated list and item sizing only within these five layouts, inherits typography and theme colors, and keeps the existing action contrast and focus behavior.

All layouts begin as complete single-column pricing entries. The matrix, menu, bundle and quotation sheet gain their specific desktop composition at 768px. The ledger waits until 1024px before opening its four-track comparison, keeping tablet reading widths comfortable. One- and two-plan matrix variants remain usable; bundle variants with one or two plans do not reserve an empty supporting panel. Added fourth through sixth plans remain complete and visible.

The matrix and ledger use `display: contents` on existing articles to align their authored fields on shared grid tracks. They keep all heading, list and action nodes and the original DOM order. Feature text is never generated, sorted, hidden, truncated or relabelled. The quotation sheet uses normal CSS columns for the feature list, reading down one column and then the next. Feature lists remain ordinary lists in the source. No JavaScript or additional interactive controls are required.

The preview rows describe the broad hierarchy; they are not evidence for uniqueness and do not constrain which industry can reuse a layout. The matrix aligns whole inclusion bands rather than promising that arbitrarily edited lists with different lengths will always match feature by feature.

## Verification and remaining integration

Local checks passed JSON schema/metadata, five unique matching IDs, 14 complete plans, plan/feature bounds, preview-row sums, all field and CTA limits, PHP syntax, and qualitative price checks. The existing typed parser preserved every sample plan, feature and action using its supported `stacked` layout during the field test; the parent must register the new layout IDs for the actual round trip. Direct `BuilderPricingBlock` rendering preserved all authored feature text and actions.

An isolated Chromium CSS probe exercised 150 combinations: five designs; 320/768/1200px; native and Bootstrap-decorated lists; and sample, single-plan, two-plan, six-plan long-copy and featured-plan cases. It checked horizontal containment, positive visible bounds, complete feature text in source order, 44px actions, the visible featured state and distinct desktop field relationships. All 119 CSS selectors were checked for exact layout scoping. Desktop CSS screenshots were reviewed and used to polish bundle density and ledger alignment. These are presentation smoke checks, not an integrated Builder or release count.

The parent still owns registry/editor integration, actual new-ID parse/save/preview/public checks, admitted-media and style behavior where relevant, keyboard/focus and no-JavaScript checks, cross-catalog originality review, responsive visual acceptance and the checked-release workflow. No claims about a live fee or an accepted catalog count follow from this fragment.
