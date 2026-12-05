# Qualitative facts and native answers

This contribution proposes two facts sections and two FAQ sections. The facts contain seven qualitative pairs; the FAQs contain seven complete answers. Four candidates are the deliberate limit: extra value grids, renamed policy sidebars and differently sized FAQ cards would not justify more designs.

| Proposed ID | Visitor task | Distinct field relationship |
| --- | --- | --- |
| `section-facts-arrival-brief` | Find the arrival point, then check route and access support. | A compact first value introduces a larger primary explanation. Three supporting facts form a separate index beside it. The arrival instruction receives the reading priority, rather than a large decorative value. |
| `section-facts-captioned-preparation` | Bring useful material to an initial workshop conversation. | The practical explanation leads each note. The short value becomes a quiet caption at its foot. These are qualitative preparation notes, not statistics or testimonials. |
| `section-faq-answer-desk` | Check the practical questions involved in moving a project. | Each opened native disclosure places its question in a left-hand lane and its complete answer alongside it. Every question keeps its own answer row; opening more than one does not replace or cover another answer. |
| `section-faq-reading-columns` | Understand the preparation and coordination for a group workshop. | Each full-width question opens an answer that flows through reading columns. The columns belong to one continuous explanation, not separate answer cards. Each answer has its own natural height. |

## Existing typed fields and markup

Facts use the existing `<ul class="builder-fact-list" role="list">` with one `<li><strong>value</strong><span>label</span></li>` per pair. Every sample value has one to three words and fits 120 bytes; labels fit 240 bytes. The first fact layout changes the visual priority between the existing fields. The second changes their visual order within each item while preserving their native value-then-explanation source association for assistive reading. No extra informational text is generated in CSS.

FAQs retain the actual `<details><summary>question</summary><div class="content-copy">answer</div></details>` markup. No disclosure is forced open by CSS, no panel is positioned over another, and there is no artificial single-open accordion state. Native Enter and Space behavior remains available. Focus receives a visible three-pixel outline; summaries retain their native disclosure marker and a minimum 44-pixel target height.

The root decorator adds the local Bootstrap row/gutter classes and half-width item classes. These four exact type/layout combinations opt into their own field alignment and reset those inherited widths. All selectors are scoped under the relevant `.builder-facts[data-layout="…"]` or `.builder-faq[data-layout="…"]`; site fonts, ink and muted-color variables continue to apply. No CDN, image, pseudo-text or forced motion is introduced.

## Reading structure and fallback

Arrival brief uses two functional regions at desktop: the primary arrival explanation and the three-item support index. Its one-row preview diagram represents those regions, not an invented two-fact count. When there are fewer than four facts, the layout returns to a continuous list. Phones show the primary explanation before the supporting facts.

Captioned preparation uses three notes at desktop and a single-column sequence on phones. A note's explanation remains visibly attached to its value caption. The layout does not depend on equal copy lengths or hard-coded heights.

Answer desk puts a question above its answer on phones. At wider widths, only an opened disclosure becomes a question/answer grid; a closed question remains a full-width native summary. The four preview rows depict the four independent question/answer relationships.

Reading columns shows one representative full-width question and its two-column answer in the preview diagram. The actual sample contains three independent disclosures. The answer has a preferred minimum column measure of 20rem: enlarged text can fall back to one column instead of creating narrow newspaper strips. The normal phone layout is always one column. Every answer remains fully visible when all three disclosures are opened together.

## Deduplication review

The review covered ledger, property-stripe, outcome-ledger, policy-sidebar, the existing FAQ compositions and the retained centered facts.

- Arrival brief is not a value-left/explanation-right ledger row, a repeated property stripe, a final outcome row or a dominant central fact. One actual fact supplies the main explanation, while supporting facts retain a secondary reading role. Its general primary/aside arrangement is not sufficient by itself to establish originality; the root should review the complete field priorities and visitor task.
- Captioned preparation does use three equal notes, so a new grid footprint is not the claim. Its explanations lead and its short values become captions, reversing the established large-value/small-description treatment. The copy is written for that relationship and makes no numerical proof claims.
- Answer desk changes the relationship inside every native disclosure. Policy-sidebar moves the section heading beside a question list; the existing FAQ compositions move whole disclosures into different widths. Neither produces independent question-and-answer lanes within each opened disclosure.
- Reading columns changes the flow inside a single answer. It does not split one question into multiple answers or create another grid of disclosures. The older editorial-columns content layout is a prose mechanism; this candidate applies readable continuous flow inside independently operable native FAQs with complete long-form answers. Root review must assess whether that interactive reading job warrants a separate accepted design.

These are proposed authored designs, not an automatic count from CSS differences or fresh IDs. Reject any candidate whose rendered usefulness does not clear the shared editorial bar.

## Validation evidence

JSON checks passed for four unique IDs, complete metadata and copy, existing block types, matching layout IDs, valid tones and spacing, preview rows summing to 12, short qualitative fact values, and the existing fact/question/answer bounds. `FactsAndAnswers.php` passes PHP syntax validation.

An isolated Chromium check invoked the actual private fact and FAQ renderers, then applied the intended Bootstrap decoration and these scoped styles. It passed 108 cases: four designs, 320/768/1200 pixels, all three tones, and authored copy, extended copy at 200% root text, or one remaining entry. Checks covered full text fit, retained sample text, the primary/support arrangement, explanation-before-caption positions, side-by-side answer lanes, actual reading columns, and unclipped open answers.

Every tested FAQ was opened with native Enter or Space. All answers remained visible simultaneously and the focused summary retained its visible outline. Final desktop and phone smoke screenshots were inspected at `/tmp/sc-facts-answers-3lpcZy`. That temporary session path is evidence, not a repository or runtime dependency.

This smoke check does not establish catalog admission, the real parser path, shared-picker editing, saved preview or checked-release acceptance. Root owns generic registry and actual service tests, and Critter owns editor hooks. These four proposals remain uncounted until that integration and strict review pass.

## Scope

Only `config/builder-section-contributions/facts-and-answers.json`, `src/Services/BuilderSectionStyles/FactsAndAnswers.php` and this document belong to this contribution. No existing process files, shared files, core code, editor assets, live data, PR, push or deployment changed.
