# Centered decision sections

Seven retained layouts, each with its own task-specific sample kit. Each kit contains exactly the three to six complete pairs its design renders, in source order. No kit is shared by two designs, and the sample reading sequences are authored for their particular rows. Industry labels aid discovery and do not impose site styling.

The additive JSON keeps the existing `{version, kits, designs, notes}` contract. Kit indexes are local. Cards map pairs to `heading`/`body` in `items`; process maps pairs to `heading`/`body` in `steps`; facts maps pairs to `value`/`label` in `facts`. Later unused pairs are optional content for author edits, not additional rendered cells.

## Retained inventory

| ID | Kit / entries used | Visitor task and reading sequence |
| --- | --- | --- |
| `composition-3-6-3` | Garment service selector / 3 | Choose a small adjustment, repair assessment or larger alteration. The central assessment gets room to explain what can be preserved and what may change. This compact selector ends with the choices. |
| `composition-12_3-6-3` | Project scope agreement / 4 | Turn an outcome brief into a recorded professional scope. The full-width brief establishes intent; checking source material and recording the agreement flank the central scope decision. |
| `composition-3-6-3_6-6` | Volunteer role matching / 5 | Choose a remote, coordinator-assisted or local route, then check availability and access. The coordinator conversation is central because matching an uncertain interest needs explanation; both lower checks apply to every route. |
| `composition-3-6-3_6-3-3` | Access planning / 6 | Decide whether a stay supports the visitor's needs. Arrival checks center the decision to confirm a workable route. The second row gives movement around the property more room than the separate room and equipment conditions. |
| `composition-12_3-6-3_12` | Decoration finish approval / 5 | Establish the room brief, approve a finish and prepare for the agreed work. Sample viewing and the recorded selection flank the central approval. The final full-width stage turns the decision into access, furniture and protection arrangements. |
| `composition-3-6-3_12_6-6` | Maker project planning / 6 | Choose a sketch, first-project or unfinished-work route. All routes converge on a shared bench-ready plan, followed by equal materials/tools and access/setup checks. The uncertain first project receives central emphasis. |
| `composition-12_8-4_3-6-3` | Course decision guide / 6 | Set a learning goal, compare curriculum and format, then choose independent shortlisting, advice or an introduction. Advice takes the wide middle position only after the visitor has concrete options to discuss. |

The short professional-scope sequence and bookended decoration sequence have different samples and different endpoints: one ends at a recorded agreement; the other applies a finish decision to preparing a physical room. Volunteer matching uses a route choice followed by universal suitability checks. Maker planning instead makes several starting routes converge on one shared plan before splitting into practical checks. These differences explain the supporting rows as well as the centered motif.

## Structural review

The widened center is always a real item, never an empty offset. At desktop width `[3,6,3]` allocates a quarter, half and quarter of the row. Width provides the emphasis; no special color, icon, typography, CSS class or interaction is added. Existing `col-md-3`, `col-md-6`, `col-md-8` and `col-md-12` utilities cover all seven layouts. Below the existing medium breakpoint, normal source order remains the reading order, including the numbered process steps.

Reference inspected read-only: `/tmp/sc-p1-85-reference-kygqeaz3/repo`, tree `dc101be440623ad94b4aff6a2d5d588737564da8` (parent `8dcf060b`). Its 85 recipes contain no `[3,6,3]` row. Named layouts were reviewed in `BuilderCatalogLayouts.php` and `BuilderCatalogGrid.php`:

- Featured-deck promotes a full-width first card; these central choices promote a later item within a row.
- Service-matrix uses label/body rows; partner-spotlight uses a lead card on the left spanning rows. Neither supplies a centered choice between alternatives.
- Timeline is a continuous vertical process; training-circuit uses equal thirds; briefing-ribbon uses equal quarters. The process samples here widen a specific approval checkpoint without reordering steps.
- Property-stripe uses equal fact columns and ledger aligns labels and descriptions. The access sample instead changes emphasis from route confirmation to movement and two practical conditions.

The shorter access variant `composition-3-6-3_8-4` was excluded after review because it repeated the retained access task with a shorter lower band. No reversed row-order partner, reflected column variant, adjacent identical row or repeated centered row is retained. Samples supply complete qualitative prose without invented numerical proof, dates, service deadlines, testimonials or blank placeholders. A new industry or different copy does not count as another design.

## Data checks

Standalone validation against the pinned reference checks:

- Version 1 and the exact contribution fields; seven local kits, each with six nonempty pairs; exactly one kit per design.
- Seven unchanged retained IDs and row recipes, with IDs derived from their widths; every row totals 12 and each recipe contains `[3,6,3]`.
- Three to six rendered entries per design, using only existing supported row shapes and block types.
- No shared sample prefix, duplicate pair, reference-ID collision, adjacent repeated row, reversed row-order duplicate or reflected duplicate.
- Headings within 300 characters; card/process entries within 240/4000 characters; fact entries within 120/240 characters.
- Seven matching task, hierarchy and originality note records, with the actual emphasized entry and supporting rows described.

Merged parsing and rendering, viewports at 320/768/1200, mixed editor and checked output, and keyboard picker verification belong to the coordinating agent. This contribution changes only its JSON and this document; it changes no core catalog, PHP, CSS or editor behavior.
