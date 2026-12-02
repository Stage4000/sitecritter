# SiteCritter identity evidence and exploratory scene brief

Historical exploration: the concepts in this document were not selected. The original SiteCritter character is now in use; see the [current mascot specification and scene map](sitecritter-brand-spec.md). The evidence below records what was available at the time, not the current asset inventory.
Inspected 2026-11-16, current main 58e22ebac2c142e54287c2f0415027ce5077f5e0.

## Evidence inventory and provenance
| Item | Evidence | Decision |
|---|---|---|
| Mascot species, name, personality, proportions, expressions | Branding card https://trello.com/c/05PQWOWU explicitly leaves these open; no attachments, comments or checklists at inspection | No approved identity established in inspected sources |
| Artwork, source illustrations, raster/vector logo, font files, asset license | Recursive current main tree inspected; public/assets contains app.css and article-draft.js, forum-reply.js, store-draft.js only; no image/logo/mascot files | No artwork to reuse or license verified. Do not invent provenance |
| Application wordmark | views/layouts/app.php blob d74b144bd6a23399e14b473986736383d999b3a7 displays “Unified Hosting” as text | Existing implementation, not evidence of an approved SiteCritter logo |
| Color and typography | public/assets/app.css blob bf4d04e5e9ab4d66e097598e59b8deda1799d044: background #f5f7fb; hero #0d6efd/#0b5ed7; focus #124a83; semantic status pairs. Layout loads Bootstrap 5.3.3 | Existing implementation palette/system font conventions, not owner-approved mascot palette or final brand specification |
| Design decisions | Foundation https://trello.com/c/YH5ZIfpi and branding card | Owner direction: plain language, large targets, coherent per-site context, explicit saved/published states, calm recovery, optional dismissible guidance; mascot is a contextual guide, no chatbot implication |
| Repository instructions | Entire recursive current main tree: no AGENTS.md or .agents directory; root AGENTS.md request returned 404 | No repository skill instruction found in current source |
| Other owner assets/history | Personal Context unavailable; no branding attachments | Inventory is scoped to inspected sources; unseen local/Library/other branches are not claimed absent |

Repository provenance: https://github.com/Stage4000/sitecritter/tree/58e22ebac2c142e54287c2f0415027ce5077f5e0
Foundation acceptance and current migration/recovery/production holds remain unchanged.

## Owner selection brief — exploratory only
Choose a direction before drawing production assets. These are role/composition options, not species/name/appearance decisions:
1. **Quiet companion:** compact consistent character beside one short next step. Neutral attentive expression; one restrained pointing gesture. Best for everyday builder guidance.
2. **Task partner:** same character scale and silhouette across scenes; a single contextual prop (page card, envelope, chart). Best when illustration makes the task clearer at a glance.
3. **Occasional waypoint:** character only at welcome, empty state and recovery checkpoints; text guidance throughout editing. Best for dense workspaces.

Selection requested later: preferred role/composition; any existing approved artwork and its source/license; species/name/appearance if the owner already has them. Do not infer approval from this document. No imagery was generated.

## First scene storyboard — title → review
Private synthetic practice of a beginner page-title task, not a connected save or publish flow.
- Initial: optional 80×80 maximum reserved illustration area next to “Start with a clear title.” Text: “Use a few words that tell visitors what this page is about. Enter a title, then choose Review.”
- Empty review: important inline instruction remains next to the field. Calm attentive pose only if later approved. “Enter a title before reviewing. Nothing has been saved or published.”
- Reviewed: show entered title as text. “Practice preview updated. Nothing has been saved or published.” No confetti or success claim.
- Changed: “Title changed. Review it again.” No mascot pose implies saving.
- Narrow screen: text above editor, illustration omitted if space is tight; never overlay forms/navigation.
Light/dark variants must preserve character identity and task meaning; compare silhouette and contrast at 32/80/160px before approval. Use system typography and existing spacing rhythm provisionally; do not introduce a new font or lock palette. No essential meaning in expression, color or animation.

## Identity-neutral component contract
Optional in-flow aside: stable context id, plain title/copy, existing local action target, injected preference store. Required form instructions/status remain outside the aside. No remote chat, auto-action, overlay, focus trap, image or identity dependency. User-triggered dismissal stores a versioned context preference; restore is always available and returns keyboard focus. Storage failure falls back to current-page behavior without breaking editing. Production preference integration must use the existing authenticated account preference boundary and isolate users; demo localStorage must not be copied into a shared-account production integration.

Any future asset is optional, fixed-size, decorative alt="" unless it conveys separately described information. Static is the default; no continuous animation. Hide artwork without losing instructions. No injection into client-owned public sites.

## Verification and remaining gates
The isolated contract and six deterministic Node tests are in tests/Fixtures/ContextGuide. Run `node --test tests/Fixtures/ContextGuide/guide-unit-test.mjs`: locally 6 pass, 0 fail/skip; module syntax checks also pass. Coverage includes versioned context isolation, reload-equivalent dismissal, storage-denied/absent fallback, restore/dismiss state and focus calls, literal untrusted title/copy without innerHTML, invalid id/missing target and independent cleanup. These document doubles do not establish browser behavior.

## Existing CI browser path
tests/Browser/ContextGuideTest.mjs follows the repository's existing PLAYWRIGHT_MODULE / CHROMIUM_BIN conventions, installed playwright-core@1.57.0/Chrome and intercepted synthetic HTTP fixtures. No local web server, production connection or alternate executor is introduced. The existing lint.yml CI job runs the Node contract tests and seven browser checks:
- Four 320/1440px × light/dark reduced-motion journeys: native Tab/Enter flow, visible focus, meaningful input label/status semantics, empty review recovery, truthful practice preview, changed state, dismissal with edits retained, persisted reload dismissal, restoration, exit to editor, no overflow/overlay, 44px controls and static animation-free layout.
- Denied localStorage getter with working dismissal/restore and practice review.
- Hostile title/copy/editor payload rendered literally, no injected element/script, and separate context unaffected by prior dismissal.
- Essential editor instructions and label with JavaScript disabled.

Four PNGs are retained by the ordinary CI job as contextual-guide-renders-<head SHA>. Passing tests and artifact availability are not visual inspection: inspect each screenshot separately and record exact run/head evidence in the PR/Trello. Screenshots show synthetic practice only and are not final identity mockups.

The prior local Chromium attempt was a runtime failure, not an automatic approval rejection: `socket() failed: Operation not permitted (1)`. No local browser relaunch, new escalation, security change or alternate executor was attempted after that result. This branch uses only the repository's ordinary authorized CI path; existing broad CI/recovery checks also run normally.

The private practice demo never saves or publishes; its important instructions/status remain outside optional guidance. Do not copy demo localStorage into an authenticated shared-user production environment. Browser evidence, real-device/screen-reader/cross-browser/human novice acceptance, approved identity/scene kit and actual application integration are separate gates. The draft PR is reviewable exploratory work only and must not be merged as part of this task. Existing production/migration/recovery holds and broad branding incompleteness are preserved.
