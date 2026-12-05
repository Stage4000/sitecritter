# Visitor decision cards

Three proposed card structures use the existing article/image/copy/heading/body/action renderer. Each has a separate visitor task and its own complete sample. The contribution deliberately stops at three: ticket variants, repeated featured decks, label/body tables and extra grid permutations were rejected as too close to existing mechanisms.

| ID | Visitor task | Structural relationship |
| --- | --- | --- |
| `section-cards-comparison-bench` | Compare class, project and independent learning formats. | Peer options share title, explanation and action tracks. Body and action alignment survives unequal title lengths; optional thumbnails stay inside the title band. |
| `section-cards-library-route-hub` | Identify the library service that fits the reason for a visit. | The actual section heading becomes the center of a four-route board at wide widths. Every surrounding card is a peer; none is a lead card. At narrower widths the question moves back above the options. |
| `section-cards-visit-enquiry-register` | Find a visit-enquiry route, then prepare the details for that conversation. | Each subject shares a top band with its action. The practical preparation note spans below that band; an optional thumbnail sits beside the note. On small screens, the source-order explanation precedes the action. |

## Existing structures considered

The 85 legacy recipes and 39 newer compositions supply row-width recipes; changing their widths, reversing them, changing colors or adding more items does not qualify here. These three proposals instead change field relationships or the relationship between the section heading and its entries. Picker `preview_rows` are simple aliases for the existing diagram system, not the source of layout identity or another count.

Named card mechanisms were checked in `BuilderCatalogLayouts.php` and `BuilderCatalogGrid.php`. Featured-deck makes the first card a full-width lead; none of these does. Service-matrix puts each heading beside its description; the register puts a heading beside its action and its description below. Portfolio-mosaic alternates larger projects; these proposals do not alternate project widths. Partner-spotlight spans its first card down the left side; the hub uses the actual section heading in the middle, with four equal routes around it. The centered decision compositions widen an item in a 3/6/3 row; the hub's center is not an item and is not a fifth choice.

The comparison bench is not an equal-grid count claim: shared subgrid tracks establish common title/body/action bands across options. The register is not counted because it repeats three rows; its routing band changes the relationship between each title, action and preparation note. The hub is not counted as a reversal or another column permutation; it places the question itself among the alternatives without adding content or an empty spacer.

## Implementation contract

The JSON contains `{version:1,designs:[...]}`. Every content object is an ordinary typed `cards` section with at most six items. Each item has complete heading/body copy and a short practical `/contact/` action. Empty image URL/alternative fields intentionally mean no media is selected; authors can use existing owned-image controls after insertion. No proof numbers, dates, testimonials, external media or unavailable services are invented.

`App\Services\BuilderSectionStyles\VisitorDecisionCards::css()` returns only rules scoped to `.builder-cards[data-layout="<owned ID>"]`. It inherits fonts, tones, ink and accent colors; it adds no asset, generated text or motion. Neutral wrappers may use `display:contents` to place the existing fields; semantics and source order stay intact. Bootstrap row/gutter markers and entry half-width classes can be added by root; scoped styles override those widths as required.

The hub becomes a four-route board only from 1100px, where the center and both reading columns have room. It uses two option columns from 768px and a single column on phones. The comparison bench uses three shared tracks from 768px, retaining a simple grid fallback where subgrid is unavailable. The register preserves normal subject/explanation/action order on phones and pairs subject/action only when enough width is available. Actions remain real links with a minimum 44px target and the existing focus treatment.

## Verification and acceptance

PHP syntax and static checks pass: three unique IDs, ten complete cards, section/item headings within 120 characters, actions within 26 characters, valid diagram rows, matching type/style IDs, empty preset image fields and the existing tone/spacing values. All 59 CSS selector lines retain the owned-layout scope. No asset, generated text or motion occurs in the stylesheet. No ID collides with the combined 124 compositions or other currently present section contributions.

A renderer-shaped Chromium fixture passed 81 cases: three designs × widths 320/768/1200 × light/tint/dark × no images/first item image/all item images. It uses the actual article/image/copy markup and existing public block/grid styles. Checks cover document and field overflow, action height of at least 44px, keyboard reachability, shared comparison-body/action alignment, heading-hub placement and register subject/action/preparation relationships. Phone and desktop screenshots with no images and all images were inspected. The photo is an existing repository illustration used only by this temporary fixture; it is not selected in the source data and does not establish an ownership test.

Evidence: `/tmp/sc-visitor-cards-zyuy7mrd/measurements.json`, `fixture.json` and `<id>-<none|all>-<320|1200>.png` screenshots. Fixture and source evidence do not count these as accepted designs. Root still owns actual parse/render/editor/checked-output verification, cross-type and image-ownership fences, global visual review and the final count.

Only the assigned JSON, CSS class and this document are changed. No shared catalog, renderer, schema, JavaScript, views, branch, commit or live service is modified.
