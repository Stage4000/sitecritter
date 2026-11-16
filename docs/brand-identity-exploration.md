# SiteCritter identity evidence and exploratory scene brief

Status: identity UNAPPROVED; bounded research deliverable, not broad branding completion.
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
Local isolated guide.mjs, demo.html, guide-test.mjs were written under sitecritter-brand-guide-20261116 in the cloud scratch workspace. Node syntax checks passed for both modules. The test exercises four Chromium combinations (320/1440px × light/dark with reduced motion), keyboard action/dismiss/restore, empty and truthful review states, reload preference, no overflow/overlay, and JS-off essential instruction. **Browser checks did not execute**: available Chromium terminated during launch with socket() failed: Operation not permitted (1), including an escalated invocation. No screenshots were produced or inspected. No human novice, screen reader, real-device, visual or application integration acceptance is claimed.

The browser demo and browser test remain local and unverified; no code PR is opened. The branch now also preserves the identity-neutral contract and six deterministic Node tests under tests/Fixtures/ContextGuide; this does not establish rendering acceptance. Next bounded step: render/test the isolated contract in a supported cloud browser, inspect actual phone/desktop light/dark screenshots, add storage-denied and cross-context preference checks, then submit a draft implementation PR. Identity selection, approved scene kit and real application beginner workflow remain open.


## Follow-up validation and ordinary CI path
Deterministic command: `node --test tests/Fixtures/ContextGuide/guide-unit-test.mjs`.
Result: 6 tests, 6 pass, 0 fail, 0 skip. Additional `node --check` passed for contract and test.
Tests cover isolated versioned context keys/reloaded dismissal, dismiss/restore state and focus calls, denied/absent storage, literal hostile title/copy without innerHTML, missing target/invalid id, and independent cleanup. These use a minimal document double and do not emulate layout, keyboard navigation or assistive technology. Contract now uses host.ownerDocument for element creation.

Prior browser attempt was a runtime failure, not an automatic approval rejection: `socket() failed: Operation not permitted (1)`. No denial response was returned. No browser relaunch, new escalation, security change or alternate executor was attempted during this follow-up.

Read-only current .github/workflows/lint.yml (blob 71425715786ee9aa9444d260c6559cb1d6d951f8) has a normal push CI job on ubuntu-24.04. It already installs playwright-core@1.57.0 and Bootstrap 5.3.3, sets PLAYWRIGHT_MODULE and CHROMIUM_BIN, and runs native browser tests. Existing BuilderEditorFormsTest.mjs uses intercepted synthetic requests, the provided module path and installed browser; no provider/production access. A guide browser test naturally fits that existing test step after adapting the scratch test to these conventions. It is not yet wired into CI. No workflow was changed or manually dispatched for this work. Normal branch pushes may trigger existing CI, which must not be mistaken for running the unwired guide tests.

Next safe dependency: have the existing authorized CI browser test path review/adopt the guide fixture and four viewport/theme keyboard journeys, then collect and inspect actual screenshots. Do not substitute these deterministic tests for that gate. Browser/visual/human acceptance, full scene kit, identity selection and production integration remain open; no draft PR until the originally required browser evidence is verified.
