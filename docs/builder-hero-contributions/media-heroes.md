# Media-led hero contribution

This family proposes four authored hero blocks. Each uses the existing heading, subheading, body, image and button controls, with its own complete sample content and stable layout ID. The designs have different reading structures, not different photo crops or mirrored versions of a common split. Industry labels help discovery and do not restrict use.

| ID | Visitor task | Structure with an image |
| --- | --- | --- |
| `hero-product-stage` | Understand a product and ask a practical fit question. | A complete centered product introduction and action sit above a separate, wide product stage. The photograph is contained rather than cropped, preserving the object's outline. |
| `hero-cover-note` | Picture a stay and ask about arrival or access. | A large photograph opens the section. A solid white copy card overlaps its lower edge; the heading, explanation and action always have a protected background. |
| `hero-project-brief` | Understand a project brief before discussing similar work. | A large image sits left of the heading and lead. A ruled brief crosses both columns below them, followed by the enquiry action. This lower reading stage distinguishes it from an ordinary photo/copy split. |
| `hero-workbench-intro` | Prepare a useful workshop conversation before booking. | The heading sits above the image in the left column. A ruled lead, preparation brief and action occupy the right side across the stage height. This is a working title with a support brief, rather than a vertically centered image split. |

## Existing markup and media ownership

`MediaHeroes::css()` returns only scoped CSS under `.hero[data-layout="…"]`. It accepts either the current `.hero-image > img` wrapper or a direct image in the decorated shell. The existing local Bootstrap row and column classes remain in the markup; these four IDs opt into CSS Grid and reset their direct children's inherited column widths and padding. Both first-hero `h1` and subsequent-hero `h2` elements receive the same layout treatment.

The two designs that distribute individual copy fields use `display:contents` on the existing copy wrapper. No text is generated through CSS, and all headings, paragraphs and links remain actual editable markup. At narrower widths, project order is heading, lead, image, brief and action; workbench order is heading, image, lead, brief and action.

All sample `image_url` and `image_alt` fields are intentionally empty. An image must come through the existing owned-upload flow; no external URL, packaged photograph or alternate admission path is supplied. The person selecting the photograph must supply its appropriate alternative text. Product-stage photography should show the complete object; the other three layouts crop a selected photograph with `object-fit:cover` and need a suitable focal composition.

## Useful fallback without an image

- Product stage retains its centered introduction, practical selection guidance and product-enquiry action. No empty stage is created.
- Cover note removes the overlap offset and becomes a complete, normally positioned card. Its white surface and local text variables keep the copy legible in every block tone.
- Project brief becomes one column with the heading, lead, ruled brief and action. The two-column grid is enabled only when actual media is present.
- Workbench becomes one column with the heading, ruled support lead, preparation brief and action. There is no empty image column or reserved image height.

Buttons retain the site's accent variables, inherit the existing focus treatment and have at least a 44-pixel target height. The CSS uses the site font, respects normal text wrapping, and adds no animation, pseudo-text, CDN or external asset dependency.

## Checks and integration boundary

JSON checks passed for four unique IDs, complete hero content, matching layout IDs, valid tone/spacing values, empty media fields and local `/contact/` enquiry actions. PHP syntax validation passed for `MediaHeroes.php`.

An isolated Chromium smoke check used the existing block styles and local grid CSS with these styles. It covered 108 cases: four designs at 320, 768 and 1200 pixels, in all three block tones, with no image, the existing wrapped image and a direct image. Complete text and actions fit in every case. Actions met the 44-pixel height bound. Geometry assertions checked the product stage below its action, the cover card crossing the image edge, the project brief below both opening columns, and the workbench image below its title beside the support brief.

The media in that smoke check was an in-memory synthetic geometry fixture, not authored photography or a published asset. These checks establish CSS behavior and the no-image fallback; they do not establish final visual acceptance with an owned photograph, actual Builder parsing, picker discovery, editor preview or checked release output. The root owner integrates the registry and tests, and Critter owns the editor hooks.

This contribution changes only its JSON, `MediaHeroes.php` and this document. It does not change shared code, JavaScript, views, the combined catalog, media admission, live data, a PR, a push or a deployment.
