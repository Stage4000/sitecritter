# SiteCritter mascot and scene use

SiteCritter uses its established white, horned critter holding a globe. Reuse that character; the November exploration was not selected. This specification describes the artwork and conventions already in use. It does not approve new artwork or close the broader [brand acceptance card](https://trello.com/c/05PQWOWU).

## Artwork and treatment

| Attribute | Keep | Do not assume |
| --- | --- | --- |
| Silhouette and proportions | Use the original square composition, white body, horns, and globe together. Keep the 1:1 aspect ratio, outline, proportions, and spacing intact. | No approved alternate crop, silhouette, recolor, expression, or pose is recorded here. |
| Expression and tone | The existing printed expression is decorative and unchanged. Write calm, specific help in the text and let the illustration stay neutral about outcomes. | No mascot name, species, personality sheet, animation, or success/failure expressions are approved by this spec. |
| Color and type | Keep the artwork's embedded colors intact. Use the screen's existing SiteCritter type, spacing, and semantic theme tokens for surrounding copy, fields, and status. | Existing UI colors are not a standalone mascot palette; no master palette, font license, layered/vector source, or general-use artwork license has been verified here. |
| Light, dark, mobile | Use the same file in both themes. Give text a matching foreground/surface pair and preserve focus visibility. Use the tested 48 × 48 guide size; allow the artwork and text to stack on narrow screens. | No dark-only recolor, engraved contrast effect, or enlargement above the source size without separate review. |

**Canonical in-app export:** [`public/assets/sitecritter-guide-mascot.webp`](../public/assets/sitecritter-guide-mascot.webp), 138 × 138 WebP, 5,460 bytes. [Provenance and the verified SHA-256](brand-guide-mascot-provenance.md). Keep this file the single source for the surfaces below; don't create a second copy to use the same character in a new scene.

## Scene and asset map

A scene is a specific placement and task, not necessarily a new illustration. All shipped uses below point to the canonical export.

| Scene | Where | Treatment and boundary |
| --- | --- | --- |
| Shipped: public welcome | [SiteCritter homepage](../views/home.php), in the hosting hero | Decorative welcome, 112px in the narrow layout and 136px in the wider layout. This is SiteCritter's own marketing surface, not a customer site. Plan details and signup do not depend on the image. |
| Shipped: DNS help | [Website Launch checklist](../views/customer/partials/site-health.php), “Help: read your DNS check” | Collapsed native help; 48px decorative image. The recorded check status and next action stay available outside the help. Compare the recorded result and current registrar settings; do not imply a live check. |
| Shipped: mail-app help | [Email service connection guide](../views/customer/partials/mail-connection-guide.php), “Help: choose settings in your mail app” | Collapsed native help; 48px decorative image. The saved server settings remain visible when closed. Use the correct mailbox username and explain the security-warning stop condition. |
| Candidate: first website or Builder task | Customer workspace or editor, if a beginner walkthrough shows a concrete gap | Use a single optional in-flow cue only if it clarifies a real next step. Existing custom sites must not be directed into Builder merely to manage hosting. No additional scene artwork is approved. |
| Candidate: Statistics or recoverable help | A verified missing-data or connection state with an actionable next step | Default to text. Add an optional scene only after checking that it explains the task rather than repeating it. Do not let art represent error, payment, or delivery status. |
| Not scoped | Customer-owned public pages, embedded visitor widgets, or white-label customer surfaces | Do not place SiteCritter branding here without a separate decision. The runtime scope above is the SiteCritter homepage and signed-in panel. |

## Checklist for the next use

- Put essential status, timestamps, settings, error text, and actions outside optional help. Closing the help must not hide any of them or change application state.
- Follow the existing in-flow pattern: native `details`/`summary`, a specific task label, comfortable keyboard target, and a text link to the same site's action when one exists. Do not add overlays, automatic opening, repeated prompts, artificial status, remote chat, or automatic actions.
- Use `alt=""` when the illustration conveys nothing beyond the visible help text. Keep classroom and production claims separate: these scenes support the workflow; they do not verify delivery, DNS, or a real mailbox.
- Keep actual browser evidence separate from source checks. Test a phone-sized and desktop viewport in light and dark, opening and closing with keyboard alone; check focus, text contrast, readable reflow, stable image dimensions, and availability of the essential instructions with the illustration absent. Prefer static images; no motion is needed.
- Record a novice walkthrough separately. The existing [DNS help provenance](brand-guide-mascot-provenance.md) and [mail help PR](https://github.com/Stage4000/sitecritter/pull/269) do not establish human acceptance or approval for additional drawings.
