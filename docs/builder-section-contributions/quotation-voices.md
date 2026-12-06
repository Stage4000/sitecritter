# Quotation voices

Two proposed quotation layouts. A third centered epigraph concept was rejected because it mainly changed typography and spacing compared with existing testimonial cards. The accepted-layout count for these two candidates remains unverified.

| Stable ID | Reader task | Structural difference |
| --- | --- | --- |
| `section-testimonials-source-ledger` | Read a short quotation alongside its speaker and work context. | Each complete horizontal entry places the words beside a dedicated attribution track, separated by a rule. Every entry follows the same source-aware reading structure; none is a featured customer story. |
| `section-testimonials-credit-wall` | Compare short historical excerpts without losing the connection to their sources. | Quotations occupy a shared upper reading band, with corresponding captions aligned in a distinct credit band beneath. Independent figure heights do not determine the position of credits. |

## Primary-source verification

The source JSON reuses three brief historical excerpts across the two layouts. Their wording was checked on 5 December 2026 against these official museum/library publications:

- Benjamin Franklin's maxim is listed with its almanac source and historical publication year by [The Franklin Institute](https://fi.edu/en/science-and-education/benjamin-franklin/famous-quotes).
- Emily Dickinson's poem opening and Fr466 reference are identified by the [Emily Dickinson Museum](https://www.emilydickinsonmuseum.org/emily-dickinson/poetry/tips-for-reading/).
- The dramatic excerpt is spoken by Polonius in the [Folger Shakespeare Library text of Hamlet, act 2, scene 2](https://www.folger.edu/explore/shakespeares-works/hamlet/read/2/2/), FTLN 1161. Its lowercase wording is retained as an excerpt from the longer line; it is not presented as Shakespeare personally speaking.

Only the historical words are used, without modern commentary or editorial notes. The maxim contributes fourteen quoted words across the JSON, the poem opening eight, and the dramatic excerpt twelve. These notes do not repeat the excerpts verbatim. No source contributes more than 25 quoted words across code and documentation.

These are public-domain historical-text excerpts used for inspiration. Section headings and every typed role explicitly identify historical or literary quotation and inspiration. The sources are not customers, clients, users or endorsers. There are no invented testimonials, customer results, star ratings, portraits or personal customer data.

Citation URLs are stored only in the design metadata's `source_urls` array and these notes. Existing typed entries contain only `quote`, `name`, `role`, empty `image_url` and empty `image_alt`. No link or citation field was added to the renderer's typed schema. A site author can replace the content through native quotation controls; that does not convert a historical source into a customer endorsement.

## CSS and integration

All selectors are scoped to the exact `.builder-testimonials[data-layout="…"]` ID. Both the natural structured list and the parent's local Bootstrap decoration are supported. The source ledger keeps each figure together; the credit wall uses `display: contents` to align existing blockquotes and their own captions on shared tracks. It preserves the native figure descendants, text and DOM order, with no generated quotation marks or invented source text. Optional author-selected images remain normal native image fields; the presets select none.

Mobile is a complete single-column reading order. The new structures begin at 768px. The credit wall handles one, two and up to six authored figures. It deliberately avoids the existing quote-casebook's featured lead quotation followed by two smaller entries.

Typed-field, exact quotation/source-budget, native-renderer, scoped-CSS and responsive smoke checks are recorded in the handoff. The parent still owns registry and editor integration, real save/preview/public rendering, source-attribution review, focus and no-JavaScript checks, global originality review and checked release. Historical quotation sources and an isolated CSS test do not establish an accepted testimonial count.

The final isolated native-renderer smoke passed 48 quotation cases at 320/768/1200px, with native and Bootstrap-decorated lists and sample, one, two and six-entry long-fixture content. Complete text, DOM source order, attribution count, positive bounds and no document overflow were checked. Long wrapping fixtures were explicitly synthetic and were not written into the source catalog. Both desktop quotation compositions were visually inspected.
