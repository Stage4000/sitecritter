# SiteCritter mascot and scene use

SiteCritter uses its established white, horned critter holding a globe. The December 4 product request explicitly calls for this existing mascot in different scenes. The Builder pass adds three task illustrations while preserving the original character and export. The November exploration was not selected. The broader [brand acceptance card](https://trello.com/c/05PQWOWU) remains open.

## Artwork and treatment

| Attribute | Keep | Do not assume |
| --- | --- | --- |
| Silhouette and proportions | Preserve the original export's square composition. For the new landscape scenes, retain the recognizable white body, horns, navy eyes/outlines, and globe. Keep each asset's intrinsic aspect ratio. | Do not crop horns/paws, substitute another character, or stretch the art. |
| Expression and tone | The original guide is unchanged. New task scenes remain decorative. Write calm, specific help in text and keep illustrations neutral about outcomes. | Do not invent a mascot name, species, animation or personality sheet, or make artwork communicate success/failure. |
| Color and type | Keep the artwork's embedded colors intact. Use the screen's existing SiteCritter type, spacing, and semantic theme tokens for surrounding copy, fields, and status. | Existing UI colors are not a standalone mascot palette; no master palette, font license, layered/vector source, or general-use artwork license has been verified here. |
| Light, dark, mobile | Use the same transparent file in both themes. Preserve focus visibility and readable text. The original guide remains 48 × 48; new scenes are 640 × 427, displayed at no more than 180px wide with explicit dimensions. | No dark-only recolor, engraved contrast effect, or enlargement above the source size. |

**Canonical character reference:** [`public/assets/sitecritter-guide-mascot.webp`](../public/assets/sitecritter-guide-mascot.webp), 138 × 138 WebP, 5,460 bytes. [Original provenance and verified SHA-256](brand-guide-mascot-provenance.md). The file is unchanged. New generated scenes and their exact prompts, reference, dimensions and digests are recorded in [scene provenance](sitecritter-scene-provenance.json); originals remain in Codex's generated-image directory. The built-in image generator was used, followed by proportional WebP delivery encoding with alpha preserved. These assets do not make new ownership or licensing claims about the referenced mascot; retain the existing @xAstridx attribution.

## Scene and asset map

A scene is a specific placement and task. The original guide and the new landscape assets have separate placements.

| Scene | Where | Treatment and boundary |
| --- | --- | --- |
| Shipped: public welcome | [SiteCritter homepage](../views/home.php), in the hosting hero | Decorative welcome, 112px in the narrow layout and 136px in the wider layout. This is SiteCritter's own marketing surface, not a customer site. Plan details and signup do not depend on the image. |
| Shipped: DNS help | [Website Launch checklist](../views/customer/partials/site-health.php), “Help: read your DNS check” | Collapsed native help; 48px decorative image. The recorded check status and next action stay available outside the help. Compare the recorded result and current registrar settings; do not imply a live check. |
| Shipped: mail-app help | [Email service connection guide](../views/customer/partials/mail-connection-guide.php), “Help: choose settings in your mail app” | Collapsed native help; 48px decorative image. The saved server settings remain visible when closed. Use the correct mailbox username and explain the security-warning stop condition. |
| New: first Builder page | [Builder overview](../views/customer/builder-index.php), empty page list | Decorative design-desk scene beside the homepage starting step. Create page stays usable when art fails. Custom-site hosting stays independent of Builder. |
| New: first media upload | [Media library](../views/customer/media-index.php), empty unfiltered library | Decorative photo-organizing scene in the task header. Upload, public-file notice, chooser instructions and retained errors remain text; errors do not receive welcome art. |
| New: release review | [Builder releases](../views/customer/builder-publication.php), review overview | Decorative design-review scene. Destination, saved revisions, warnings and deliberate selection stay in text. The illustration never means the site is published. |
| Candidate: Statistics or recoverable help | A verified missing-data or connection state with an actionable next step | Default to text. Add an optional scene only after checking that it explains the task rather than repeating it. Do not let art represent error, payment, or delivery status. |
| Not scoped | Customer-owned public pages, embedded visitor widgets, or white-label customer surfaces | Do not place SiteCritter branding here without a separate decision. The runtime scope above is the SiteCritter homepage and signed-in panel. |

## Checklist for the next use

- Put essential status, timestamps, settings, error text, and actions outside optional help. Closing the help must not hide any of them or change application state.
- Follow the existing in-flow pattern: native `details`/`summary`, a specific task label, comfortable keyboard target, and a text link to the same site's action when one exists. Do not add overlays, automatic opening, repeated prompts, artificial status, remote chat, or automatic actions.
- Use `alt=""` when the illustration conveys nothing beyond the visible help text. Keep classroom and production claims separate: these scenes support the workflow; they do not verify delivery, DNS, or a real mailbox.
- Keep actual browser evidence separate from source checks. Test a phone-sized and desktop viewport in light and dark, opening and closing with keyboard alone; check focus, text contrast, readable reflow, stable image dimensions, and availability of the essential instructions with the illustration absent. Prefer static images; no motion is needed.
- Record a novice walkthrough separately. The existing [DNS help provenance](brand-guide-mascot-provenance.md) and [mail help PR](https://github.com/Stage4000/sitecritter/pull/269) do not establish human acceptance or approval for additional drawings.
