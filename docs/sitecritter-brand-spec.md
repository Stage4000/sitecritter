# SiteCritter mascot and scene use

SiteCritter uses its established white, horned critter as a friendly guide throughout its own product. The globe is one optional prop, not part of the required character identity. The December 5 direction uses red as the primary color, clean light and dark surfaces, geometric accents, and different task-specific scenes. The broader [brand acceptance card](https://trello.com/c/05PQWOWU) remains open.

## Artwork and treatment

| Attribute | Keep | Do not assume |
| --- | --- | --- |
| Silhouette and proportions | Preserve the recognizable white body, horns, navy eyes/outlines and flower. Props can change with the task: pencil, compass, map or tools. Keep each asset's intrinsic aspect ratio. | Do not require the globe in every scene, crop horns/paws, substitute another character, or stretch the art. |
| Expression and tone | The original guide is unchanged. New task scenes remain decorative. Write calm, specific help in text and keep illustrations neutral about outcomes. | Do not invent a mascot name, species, animation or personality sheet, or make artwork communicate success/failure. |
| Color and type | Keep the artwork's embedded colors intact. Use the screen's existing SiteCritter type, spacing, and semantic theme tokens for surrounding copy, fields, and status. | Existing UI colors are not a standalone mascot palette; no master palette, font license, layered/vector source, or general-use artwork license has been verified here. |
| Light, dark, mobile | Use the same transparent file in both themes. Preserve focus visibility and readable text. New red scenes have 1536 × 1024 PNG masters and 512/1024/1536px WebP delivery variants, explicit dimensions and responsive source selection. Earlier 640px scenes and the original small guide remain available. | Do not upscale the 138px guide for a hero, claim a 2K/4K source, or stretch the art. |

**Canonical character reference:** [`public/assets/sitecritter-guide-mascot.webp`](../public/assets/sitecritter-guide-mascot.webp), 138 × 138 WebP, 5,460 bytes. [Original provenance and verified SHA-256](brand-guide-mascot-provenance.md). The file is unchanged. New generated scenes and their exact prompts, reference, dimensions and digests are recorded in [scene provenance](sitecritter-scene-provenance.json); originals remain in Codex's generated-image directory. The built-in image generator was used, followed by proportional WebP delivery encoding with alpha preserved. These assets do not make new ownership or licensing claims about the referenced mascot; retain the existing @xAstridx attribution.

The three red scenes and their exact prompts, master paths and delivery digests are recorded in [red scene provenance](sitecritter-red-scene-provenance.json). The separate [homepage breakthrough scene](brand/home-hero-breakthrough.md) uses the same character in a new visual story and records its own prompt and digests. Full-resolution masters are included in `docs/brand/masters/`; keep them separate from the responsive delivery files. Encoding only resizes proportionally and preserves alpha; it does not manufacture resolution from the small reference.

## Product theme

The public message is confident and specific: “Hosting without the handcuffs.” Explain bringing an existing site, optional Builder access, and connected hosting/email/billing without unsupported claims about competitors or live activation.

| Token | Light | Dark |
| --- | --- | --- |
| Canvas / surface | `#f7f7f8` / `#ffffff` | `#18171a` / `#242227` |
| Main text / muted text | `#242126` / `#635d66` | `#f6f3f5` / `#c6bec8` |
| Primary action / action text | `#b42332` / `#ffffff` | `#ff9ba8` / `#32151d` |
| Border / subtle surface | `#d8d3da` / `#f0edf1` | `#655c68` / `#302b33` |

Use semantic tokens rather than treating every red shape as an error. Success, warning and danger remain distinct. Geometric corners, frames and circles stay behind content, ignore pointer events and require no motion. These product tokens do not recolor customer-owned published websites.

## Scene and asset map

A scene is a specific placement and task. The original guide and the new landscape assets have separate placements.

| Scene | Where | Treatment and boundary |
| --- | --- | --- |
| Public welcome | [SiteCritter homepage](../views/home.php), in the hosting hero | Responsive red breakthrough scene: the Critter moves from rigid page tiles into flexible geometry. This is SiteCritter's own marketing surface, not a customer site. Plan details and signup do not depend on the image. |
| Account entry | [Sign in](../views/auth/login.php) and [Create account](../views/auth/register.php) | A decorative doorway scene sits beside the form at desktop width. The form, plan review terms and error recovery remain text-first and fully usable without the image. [Master and delivery provenance](brand/account-doorway.md). |
| First workspace | [Customer dashboard](../views/customer/dashboard.php), new workspace next step | Map-and-compass guide beside the existing next step. The direct action and text remain available if the illustration fails. |
| DNS and backup help | [Website Launch checklist](../views/customer/partials/site-health.php) and [backup help](../views/customer/partials/service-backups.php) | Toolbox scene in collapsed native help. Recorded status, scope and next actions remain outside help. Do not imply a live check or successful recovery. |
| Mail-app help | [Email service connection guide](../views/customer/partials/mail-connection-guide.php) | Toolbox scene in collapsed native help. Saved server settings remain visible when closed. Explain the security-warning stop condition. |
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
