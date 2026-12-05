# Authored ordered journeys

This contribution proposes four process sections with 21 complete steps. Four is the deliberate limit for this pass: additional rails, floating card grids, alternating timelines and repeated ribbons would reproduce mechanisms already present in the catalog. Each proposed section has a different step relationship and its own practical visitor workflow. No industry, wording or tone variation adds another design.

| Proposed ID | Steps | Visitor job | Authored structure |
| --- | ---: | --- | --- |
| `section-process-enquiry-register` | 4 | Prepare a useful library or archive research enquiry. | A ruled register aligns the real step number, action heading and supporting information in three lanes. A phone keeps the number beside a heading and full explanation, rather than squeezing all three lanes into the viewport. |
| `section-process-print-approval-gate` | 5 | Understand when a print proof must be approved before production. | Two open preparation steps lead into a larger, bounded approval gate, followed by collection and order-review steps. The gate contains the actual permission to proceed and receives a larger number and heading. |
| `section-process-brief-exchange` | 6 | Understand the client and studio contributions during a project. | Three joined exchanges each contain a client contribution followed by a studio response. The shared enclosure, dashed handoff and inset response distinguish the pairs from six independent cards. |
| `section-process-museum-visit-folio` | 6 | Connect group-visit preparation, time in the museum and later reflection. | Preparation reads down the first column; the visit and reflection continue down the second. The ordered source stays 1–6. A phone reads the same sequence in one column. |

## Actual renderer and editor boundary

The existing renderer produces a real `<ol class="builder-structured-list" role="list">`, ordered `<li class="builder-entry">` items and a `.builder-entry-copy` containing an `h3` and `.content-copy`. The existing process counter supplies the visible number. `OrderedJourneys::css()` keeps that markup and counter; it generates no labels, status, branching controls or extra workflow steps.

The root integration decorates the list with the local Bootstrap row/gutter classes and each entry with `col-md-6`. Every override is scoped to `.builder-process[data-layout="…"]`; these four layouts opt into their own grid and internal alignment. The register uses `display:contents` only on the existing copy wrapper, leaving its heading and body as ordinary content elements. No content is moved in the DOM.

The folio deliberately differs from a row-major card grid: its desktop visual order is 1, 2, 3 down the left column, then 4, 5, 6 down the right. Numbers and the preparation/visit headings establish that reading direction. The two-column folio activates only with all six steps; removing entries returns it to one continuous list. An unmatched final contribution in the exchange still receives a closing border. At phone widths, padded gate and exchange entries place the counter above the copy to preserve a useful text measure.

`preview_rows` depicts the actual step surfaces, not additional entries. The register preview has four full-width rows; its internal number/action/detail lanes do not create extra steps. The exchange and folio share a six-surface diagram but have different reading relationships and counter positions. The diagram is not evidence of uniqueness by itself.

## Deduplication review

The source review covered timeline, training-circuit, fulfillment-runbook and briefing-ribbon, the 85 legacy compositions, and the retained 39 additions including centered process steps.

- The register is an aligned action-and-information record with a dedicated number lane. It does not use a connected timeline rail, a uniform circuit or a compact four-up ribbon. Its internal three-lane rows are also distinct from a generic full-width numbered card. The older service-matrix mechanism has two textual lanes; this process makes order an explicit third lane and retains the actual ordered-list semantics.
- The approval design does share broad row proportions with a legacy mixed grid. Those proportions are not the originality claim. Its complete print workflow has a real approval boundary, and the central step has a different internal scale and bounded treatment while preparation and follow-through remain open. Root review must judge that relationship and rendered hierarchy, rather than count another width signature.
- The exchange does share a two-column footprint with existing grids. It groups adjacent contributions into one visible transfer unit, gives the response an inset treatment and writes each step for its actual client/studio role. Six independently bordered cards would not reproduce that relationship. It is neither a recolored circuit nor a reversal of an older layout.
- The folio changes the reading structure as well as the content: a complete preparation column precedes the visit column. It is not a row-major two-column grid, an alternating timeline or a mirrored partner spotlight. Its first and fourth steps explicitly introduce the two parts.

No proposal is counted solely because it has a new ID, industry, counter decoration or number of columns. These remain candidates for the root's strict visual and editorial review; the older catalog is not recreated or recounted here.

## Checks performed

JSON validation passed for unique stable IDs, complete metadata, four existing `process` blocks, 21 complete heading/body pairs, no more than six steps, headings within 120 characters, matching layouts and valid tone/spacing values. Every preview row sums to 12. The PHP style provider passes syntax validation.

An isolated Chromium smoke check invoked the actual private structured-block renderer, then applied the intended local grid decoration and these styles. It passed 108 cases: four designs at 320, 768 and 1200 pixels, all three tones, with normal sample copy, extended copy at 200% root text, and a single remaining step. Checks covered text fit, visible copy, retained source headings and counters, the central gate, joined exchanges and folio column order. The phone exchange retained more than 210 pixels of body width at the normal text size.

Desktop and phone screenshots were visually inspected. The final phone refinement moves the gate and exchange numbers above their text so their padding does not create narrow copy columns. Local smoke screenshots are in `/tmp/sc-ordered-journeys-BKalTI`; that disposable path is evidence for this session, not a repository or runtime dependency.

This smoke check does not register the IDs in the real catalog and does not establish parser, shared picker, saved-preview or checked-release acceptance. Root owns the generic registry and actual service tests; Critter owns the editor hook. No new tests or shared files are included here, and none of these four proposals is counted as completed inventory until that integration and review pass.

## Scope

Only `config/builder-section-contributions/ordered-journeys.json`, `src/Services/BuilderSectionStyles/OrderedJourneys.php` and this document belong to this contribution. It adds no external assets, CDN, forced motion, fake proof, medical or legal guidance, interactive controls, JavaScript, views, PR, push or deployment.
