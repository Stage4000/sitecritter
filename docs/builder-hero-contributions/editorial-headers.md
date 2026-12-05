# Editorial hero headers

Four hand-authored hero structures using the existing heading, lead, body, optional image and action fields. Industry tags supply discovery context. They do not gate availability or provide a uniqueness claim.

| ID | Visitor task | Distinct structure |
| --- | --- | --- |
| `hero-editorial-masthead` | Turn an early project idea into a useful conversation. | Oversized masthead above a lower reading band and separate enquiry rail. An optional image follows the entire text structure. |
| `hero-consultation-title-rail` | Explain everyday room use before a planning consultation. | Title occupies the left rail; lead, brief and action form the right reading column. An optional broad image sits below both rails. |
| `hero-compact-directory-header` | Understand how to compare workshop listings and ask for help. | Compact title/action top band, followed by orientation and a ruled comparison note. The small-screen sequence follows the natural text/action order. |
| `hero-document-cover` | Prepare an exhibition enquiry around a story, audience and space. | Cover heading and standfirst above a separate practical footer. An optional image belongs to the upper cover; the footer stays below it. Without an image, the cover spans the available width. |

The designs do not rely on recolors or mirrored photo placement. Their different heading/body/action relationships remain visible with the image fields empty. The masthead emphasizes the opening statement before a separate enquiry band; the consultation rail gives title and practical support equal vertical presence; the directory header reduces the opening footprint and brings help beside the title; the cover separates the introduction from the practical brief.

## Integration contract

The JSON uses `{version:1,designs:[...]}`. Each complete `content` object uses the existing `hero` block schema, a matching `style.layout`, an existing tone and spacing option, and a useful `/contact/` action. Empty image URL/alternative fields intentionally mean that no image is selected. No sample supplies an external asset, invented proof, testimonial or service promise.

`App\Services\BuilderHeroStyles\EditorialHeaders::css()` returns scoped CSS only. Every selector begins with `.hero[data-layout="<owned ID>"]`; media-query selectors retain that scope. The stylesheet reads the site's current font, ink, muted color and accent variables. It adds no font, CDN dependency, asset URL, generated text or motion.

The existing renderer currently emits a `.hero-image` wrapper containing an image. The CSS also accepts a direct child image. Root may decorate the shell with its local Bootstrap row/gutter attributes and the copy/image with 7/5 columns: these four layouts intentionally override those widths within their own scope to express their editorial structure. They do not affect default stacked/split heroes or any other block.

The cover uses `display:contents` on the neutral copy wrapper so the existing fields can occupy named grid areas without new markup. DOM order remains heading, lead, body, action, optional image. The image is not an interactive control or a prerequisite for the brief; small-screen visual placement puts it between the introduction and footer when present. No text or action is hidden or replaced. All layouts use flexible tracks, wrapping text and content-driven heights; actions retain at least a 44px target and the existing focus style.

## Validation

PHP syntax and static contract checks pass: four unique/matching IDs, complete practical text within the existing field limits, 64 scoped selector lines, and no assets, generated text or motion in the CSS.

A local Chromium fixture passed 72 cases: four layouts × widths 320/768/1200 × no image/wrapped image/direct image × h1/h2. It combines the existing public hero rules, block tone/spacing rules and local grid CSS with these styles and the proposed content. Checks cover document and field overflow, at least 44px action height, keyboard reachability, and layout-specific heading/brief/action/image rectangles. Final mobile screenshots and desktop screenshots with and without an image were inspected; a masthead rail-alignment issue found during review was fixed before the final run. The optional photo is a repository image used only by the temporary fixture; no image URL was added to the proposal.

Fixture evidence is in `/tmp/sc-editorial-headers-6mi8qmcr/`: `measurements.json`, `fixture.json` and screenshots named `<id>-<none|wrapped>-<320|1200>.png`. Integrated renderer/editor/picker acceptance remains with the coordinating agent; this fixture is not an integration claim.

Only this document, `config/builder-hero-contributions/editorial-headers.json` and `src/Services/BuilderHeroStyles/EditorialHeaders.php` belong to this contribution. Shared registration, validation, renderer hooks and editor code belong to root and Critter.
