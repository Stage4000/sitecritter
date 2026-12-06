# Decision and journey expansion candidates

Five backend proposals are registered at `config/builder-section-contributions/decision-and-journey-expansion.json`: two cards and three processes. The shared picker and accepted count remain gated on the core-owner handoff. The native card rail is decorated as a named, keyboard-focusable region, including when every action is removed.

| Candidate ID | Visitor job | Structure being proposed |
| --- | --- | --- |
| `section-cards-participation-choice-rail` | Compare ways to contribute to a community activity. | Complete choices remain intact in a contained horizontal rail at wide widths. A labeled native region provides arrow-key access independently of the actions. Phones use a vertical list; removing actions does not disable native container access. |
| `section-cards-venue-address-panels` | Choose the event-planning conversation and prepare useful details. | The title, optional image and action form one address panel beside the longer brief. The action belongs with the subject rather than under the description. |
| `section-process-repair-case-envelope` | Keep repair decisions and changes connected to one record. | Opening and handover span one enclosing case; the ordered work is inset within the same case. The nesting relates the work to the record instead of making a middle item a featured approval gate. |
| `section-process-borrowing-running-guide` | Understand a short borrowing/return routine. | Numbered headings and brief explanations continue within one reading passage at wide sizes. Phones restore separate numbered rows. No columns or equal station cells are introduced. |
| `section-process-workshop-reading-steps` | Prepare a usable group-making session brief. | Prose begins beside each native step index and returns beneath it. The index occupies only the opening, unlike a permanent number gutter or a register column. Phones move it above the complete step. |

The requested ceiling was ten. Extra registers, first-card leads, centered cards, step circuits, approval boxes, paired exchanges, column-first folios and extra Bootstrap recipes were rejected as overlaps or weak variations. These five still require root's global and visual acceptance; a new ID alone is not evidence of originality.

## Existing structures reviewed

The review covered `VisitorDecisionCards`, `OrderedJourneys`, the named layouts, current curated compositions, the legacy grid vocabulary and the reading/action and hero families. The proposed address panel differs from service-matrix: the enquiry action stays below its title in the left panel, while service-matrix puts it below the body on the right. It also differs from the visit-enquiry register's title/action top band. It adds no first-card spotlight, width alternation or shared comparison bands.

The process case encloses a record and its work; it is not another two-preparation/full-gate/two-follow-up print sequence. The running guide eliminates station boxes and maintains one source-order passage; the existing briefing ribbon instead has separate equal-width cells. Reading steps let prose return beneath the index, rather than keeping the number beside the entire explanation as the register, circuit and timeline do. This text-flow mechanism is related to the content run-in opener, so it deserves explicit review as a process structure rather than automatic acceptance based on its larger number.

The card rail uses ordinary overflow scrolling, visible scrollbars and real links. It introduces no slideshow, scroll snapping, forced movement, hidden navigation or synthetic controls. Its `native_scroll:true` metadata uses the native-scroll decorator for cards with `tabindex="0"`, `role="region"` and `aria-label="Card choices"`. Native arrow-key access must remain available even when every action is removed. There is no claim that focusing a particular action automatically reveals its whole card. A gallery strip also uses native overflow, so root should judge the complete decision/action relationship, not count scrolling itself as another mechanism.

## Implementation and gates

`App\Services\BuilderSectionStyles\DecisionAndJourneyExpansion::css()` contains only exact owned `.builder-cards[data-layout="..."]` and `.builder-process[data-layout="..."]` scopes. It uses the real existing article/li, optional image, copy, h3, body, action and native process-counter markup. Fonts, colors, accent variables, tone and focus behavior are inherited. No asset URL, font, script, pseudo-text, animation or movement is added. Process source order and ordinal numbering remain unchanged.

`preview_rows` are aliases for existing picker diagrams; they do not define these reading relationships or qualify the IDs. Root must review and register a provider before moving any source into the active source tree. Card image fields are empty, so authors must use the existing media controls. Actions use `/contact/` and short labels. All sample copy is complete and qualitative, with no invented results, dates, guarantees or testimonials.

Local fixtures must check 320/768/1200, long copy and 200% text; card fixtures include no image, first image and all-image states. Keyboard checks must reach the named container with Tab and scroll it with native ArrowRight when it overflows, including with every action removed. Vertically stacked phone states must fit without horizontal scrolling. Actual service parsing, ownership/type fences, saved preview, checked output, real picker insertion and final acceptance remain root's gates. The current counted inventory does not change.

## Contribution evidence

PHP lint, field/length checks, exact selector scoping and ID-collision checks pass. All five content objects roundtrip through the real typed parser with the ordinary stacked layout substituted; at that isolated-check stage the candidate IDs were unregistered; root actual-service checks now validate their registered IDs. The candidate metadata contains 19 complete entries, not 19 layouts.

A renderer-shaped Chromium fixture passed a 324-case matrix: five layouts, 320/768/1200, light/tint/dark, ordinary/long/200%/long-plus-200% copy, and none/first/all card-image states. It checks field/document fit, action targets, native process source order, address-panel placement, enclosing-case indentation, inline process flow and text returning beneath step indexes. The rail fixture uses the proposed named native region and proves Tab/focus and ArrowRight when the container overflows, then removes every action and repeats native access. Phone cases fit without horizontal scrolling. It does not claim that focusing one action reveals its whole card.

Visual review led to two final refinements: address actions remain directly after their heading/thumbnail even with a much longer body, and the phone running-guide ordinals align. A focused 144-case rerun for those two layouts passed after the refinements, with explicit adjacency and ordinal-alignment assertions. Normal desktop/phone image states and enlarged long-copy viewport screenshots were inspected. The temporary photo is an existing repository illustration for geometry only; no preset media or ownership acceptance is implied.

Evidence: `/tmp/sc-decision-journey-0reum1y5/fixture.json`, `run.mjs`, `measurements.json`, `measurements-final-focused.json` and `<id>-<none|all>-<320|1200>.png` screenshots. Long-copy 200% images are viewport captures named `<id>-long-200-viewport-1200.png`, not complete-page exports. The native region hook in this fixture is proposed owner integration, not an active shared-source change.

Only this candidate JSON, this document and `src/Services/BuilderSectionStyles/DecisionAndJourneyExpansion.php` belong to this work. Earlier contribution/helper/test files and shared core/editor sources remain unchanged.
