# Screened reading and action expansion

The registered source `config/builder-section-contributions/reading-and-action-expansion.json` contains **one prose and two CTA proposals** after seven global-overlap exclusions. The backend provider is registered; shared-picker availability and accepted counting remain gated on the core-owner handoff.

| Retained ID | Visitor job | Field relationship |
| --- | --- | --- |
| `section-content-project-note` | Prepare a first workspace discussion by recording routines, constraints and open questions. | The heading attaches to the upper edge of a framed working note. Only the heading crosses that document edge; the body text stays clear beneath it. Optional media follows the complete note. |
| `section-cta-programme-signature` | Begin a suitability conversation with the programme team. | The invitation is the primary opening statement. A lower signature row identifies the responsible team beside the real contact action. The heading is a contact identity, not a competing headline. |
| `section-cta-workshop-start` | Begin a workshop enquiry and check what information will make it useful. | The actual contact link forms a wide ribbon between the invitation heading and the preparation note. It does not imitate a form, reserve a session or submit anything. |

## Rejected proposals

These IDs and their CSS were removed from the candidate source and provider. They must not be registered or included in a count.

| Rejected ID | Existing overlap |
| --- | --- |
| `section-cta-date-enquiry` | Equivalent to `hero-compact-directory-header` after removing the optional lead: heading and action share the upper row, with context below. |
| `section-cta-course-adviser` | Equivalent to `hero-consultation-title-rail` after optional fields are removed: a title rail beside a brief and its action. |
| `section-cta-repair-handover` | Repeats the masthead/billboard relationship: a shared headline above the explanatory and action tracks. |
| `section-content-essay-and-object` | Mirrors the lower image/brief arrangement of `hero-campaign-poster` after optional lead and action fields are removed. |
| `section-content-bound-notes` | A rotated, narrowed title rail does not establish a new structure beyond `margin-notes` and the consultation title rail. |
| `section-content-image-caption` | The optional image above a heading/body pair is too close to a vertical reversal of the actual `margin-notes` media state. A wider crop and a photo-first task do not justify another identity. |

The last exclusion followed a direct visual comparison with the actual saved `margin-notes-owned-1200.png` evidence, rather than metadata alone. Changing a block type, reducing optional fields, rotating a heading or moving an existing region is not sufficient to qualify another design.

## Global comparison against the twelve heroes

The review read all three hero providers and their metadata, including image-free states and the removal of optional lead/action fields.

| Hero mechanism reviewed | Difference in the retained candidates |
| --- | --- |
| `hero-editorial-masthead` | Its headline introduces a lower brief/action band. Programme signature begins with the invitation and puts the team identity after it; workshop start puts the action before the preparation passage. The overlapping working-note heading is not a masthead. |
| `hero-consultation-title-rail` | Its heading remains beside the complete brief and action. No retained candidate uses that rail; the course-adviser and bound-notes candidates were removed. |
| `hero-compact-directory-header` | Its heading/action top row was the direct reason for rejecting date-enquiry. The retained programme contact identity is below the invitation, and workshop start uses three vertical reading stages. |
| `hero-document-cover` | Its title and standfirst form an upper cover, with the brief/action in a separate footer. Project note attaches its heading across the body document edge; it does not split an upper cover from a lower enquiry footer. |
| `hero-product-stage` | Its complete centered introduction precedes the product photograph. The retained prose is a labeled document, not a centered introduction with a product stage. |
| `hero-cover-note` | Its whole copy card overlaps a photograph. Project note overlaps only the heading with the body's document border and works unchanged without media. The body text never overlays the photograph. |
| `hero-project-brief` | Its image/title opening precedes a broad lower brief. No retained design uses that image/title pair or lower project-brief stage. |
| `hero-workbench-intro` | Its title sits above a left image while the support brief occupies the right. The retained prose section does not divide its reading into that image/brief structure. |
| `hero-campaign-poster` | Its lower image and offset brief made essay-and-object a mirror candidate; that proposal was removed. None of the retained candidates places an image opposite an offset brief. |
| `hero-event-billboard` | Its title/lead precede a shared participation/action band. Workshop start gives the action its own middle ribbon and puts the preparation after it. Programme signature ends in an identity/action signature after the invitation. |
| `hero-launch-three-zone` | Its title, optional image and support brief form three simultaneous zones. The retained designs have neither that three-zone structure nor a version formed by deleting its media zone. |
| `hero-opening-letter` | Its small title introduces prose and a later signoff action. Programme signature keeps a team identity and action together below the invitation; the framed note labels its document edge. Neither uses the opening-letter structure. |

The existing run-in story, `editorial-columns`, `margin-notes`, action-ticket, repair-callout and the three current authored CTAs were also reviewed. The retained prose does not float a title into an essay or split prose into newspaper columns. The retained CTAs do not repeat a side ticket, a left-border callout, a center action bridge, a shared bottom action bar or an inline sentence-ending link.

These distinctions support retaining three proposals for integration review. They are not an automatic acceptance claim: the root owner must still compare the complete rendered catalog and reject any remaining overlap.

## Typed fields, optional media and accessibility

The prose sample uses the existing `content` heading, body, optional image and image-alternative fields. Both CTA samples use the existing heading, body and button object. All source image fields are empty; media must come through the ordinary owned-image flow. The single `/contact/` link in each CTA is an actual editable anchor, not a substitute control.

`ReadingAndActionExpansion::css()` scopes every rule to the three exact layout IDs. The existing site font, accent, ink and muted-color variables remain in use. The framed note's heading receives the same solid surface as its selected light, tint or dark block tone so it can cross the border without placing text over another text field. No generated informational content, pseudo-element, forced motion, external asset, form field or script is added.

The DOM keeps its existing heading/body/action order. CSS changes the visual emphasis without removing the heading, duplicating an action or inventing a new reading label. Actions retain native link behavior, a minimum 44-pixel target and a visible three-pixel focus outline. At phone widths, the programme signature becomes a readable vertical close; the workshop action remains between the heading and preparation text. Without an image, both prose designs remain complete and retain their primary hierarchy.

## Final validation and evidence

The candidate JSON and PHP syntax checks pass. Each complete sample also passed the existing typed parser using its ordinary `stacked` style, preserving every supplied field. That validates the content schema without admitting the held candidate IDs.

The actual private content/CTA renderer was invoked in the disposable service fixture, then the intended local Bootstrap/authored shell decoration and candidate CSS were applied. The earlier isolated check passed **108 cases**, including the subsequently excluded shared-approach: four designs at 320/768/1200, all three tones, ordinary or extended copy at 200% root text, and owned/no-image variants for the two prose designs. Checks covered complete copy, document/text fit, solid-surface contrast, native link target/focus and the four retained field relationships. The working-note test also checks that the attached title does not cover the first body line.

The owned image is the existing studio illustration copied into the disposable fixture only, with an accurate illustration alternative. It establishes media layout behavior, not subject-matched editorial photography or a new image asset. The candidate JSON does not contain its path.

Earlier provisional four-design evidence:

- Report: `/tmp/sc-reading-action-retained-9c9P2J/smoke-report.json`.
- Twelve normal-copy screenshots: `/tmp/sc-reading-action-retained-9c9P2J/<id>-<base|owned>-<320|1200>.png`.
- For each prose ID, both `base` and `owned` states exist at both screenshot widths. Each CTA has `base` at both widths.

All retained layouts were visually inspected at desktop and phone sizes, including the owned-media states and intrinsic CTA link widths. These temporary paths are session evidence, not runtime or repository dependencies. Earlier smoke folders contain rejected proposals and are not the final handoff inventory.

This is isolated CSS evidence, not real catalog admission, saved preview, immutable checked delivery or owner keyboard-picker acceptance. Root owns those integrations and the provider registration. Three designs are now registered in backend configuration; they remain uncounted until actual core-owner integration and acceptance.

## Scope

Only the held candidate JSON, `src/Services/BuilderSectionStyles/ReadingAndActionExpansion.php` and this document changed. No shared registry, configuration source, previous contribution, editor hook, test, Git state, PR, push or deployment was changed for this expansion.

## Root integration review

`section-content-shared-approach` was additionally rejected as a near-duplicate of programme-signature without its optional action. It is absent from the registered source and provider. Three designs remain; none increases the accepted count before integration gates. Earlier four-design smoke evidence is superseded by the root actual-service checks.
