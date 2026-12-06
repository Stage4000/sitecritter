# Campaign hero contribution

Four proposed heroes, each with complete editable sample copy. Only `config/builder-hero-contributions/campaign-heroes.json`, `src/Services/BuilderHeroStyles/CampaignHeroes.php` and this note belong to this contribution. Registry, parsing, editor hooks and actual Builder rendering remain the parent integration work. Names and industry labels support discovery; every design is available to every industry.

| Stable ID | Visitor task | Distinct structure |
| --- | --- | --- |
| `hero-campaign-poster` | Ask about a particular item in a reuse campaign. | A large, tightly set campaign statement occupies the opening row. Smaller supporting copy and the action are inset to the lower right. Optional artwork sits opposite that brief, below the headline. The intentional empty area remains useful negative space without artwork. |
| `hero-event-billboard` | Decide whether to enquire about a making session. | A centered headline and invitation form the top of the composition. A separate ruled participation band pairs practical copy with a broad action area. Optional panoramic media follows the whole invitation instead of competing with the title. |
| `hero-launch-three-zone` | Plan an informed first visit to a learning space. | At wide sizes, title, optional central image, and supporting brief/action occupy three separate zones. Without media, the title and brief form two complete zones. The title stays beside the whole orientation sequence rather than preceding a full-width action band. |
| `hero-opening-letter` | Begin a project conversation without a finished brief. | A modest title introduces a narrow, uninterrupted reading column. The action is a signoff-style text link below the prose. An optional small portrait sits beside the opening, with no large media panel or promotional title scale. |

## Field and rendering contract

The JSON uses the requested `version: 1` / `designs` contract. Every content block has `type: hero`, a nonempty heading, subheading, body, action label, `/contact/` action URL and a matching fixed `style.layout`. Empty image URL and alternative text are deliberate: no image is loaded or placeholder displayed by the preset. The existing editor can supply an admitted owned-upload image and its alternative text later.

`CampaignHeroes::css()` returns scoped CSS only. Every selector begins with `.hero[data-layout="…"]`; no global editor, body, grid or theme selector is changed. The class accepts the existing `.shell.row.g-3` decoration, copy `col-md-7` and `.hero-image` wrapper `col-md-5`. It also handles a direct shell image for compatibility, but does not require the renderer to remove the wrapper. Headings use `:is(h1,h2)` so first-page and later heroes receive the same composition.

The first three recipes use `display: contents` on the existing copy wrapper to place authored fields in a shared shell grid. This keeps the actual heading, paragraph, prose and action nodes intact and in their source reading order. The letter keeps its prose wrapper together. Optional image placement changes no interactive reading order. The CSS does not generate words, add fields, hide required copy, require motion or load assets.

Typography inherits the website font family; color and action contrast use the existing theme variables and button behavior. The signoff action inherits the current text color and has a visible underline border. Section tone and vertical spacing remain the authored block options. Border and typography choices support each hierarchy but do not constitute additional layouts.

## Responsive and missing-media behavior

All designs start as one reading column. Poster offset placement and the billboard participation band begin at 768px. The three-zone launch remains a readable column through tablet sizes and uses its multi-zone layout at 1024px. The letter adds a small portrait column from 768px only when media exists. No recipe reserves an image box when no image is supplied.

Actions keep a minimum 44px height and wrap naturally; content tracks use `minmax(0,1fr)` and authored text can wrap. Poster artwork is contained; billboard media is panoramic; launch media is upright; the optional letter portrait is small and circular. All image decisions apply only when the user has selected an image.

## Originality limits and integration checks

These are four structure candidates, not color variants or reversed copies. The poster prioritizes display type and an offset brief; the billboard separates the invitation from a participation/action band; the launch presents parallel orientation zones; the letter supports continuous personal reading and a closing invitation. They deliberately avoid the other agents’ editorial masthead, title rail, compact directory, document cover, product stage, photo-overlap, project-case and workbench concepts. A family resemblance to ordinary typography or a two-column fallback is not proof of another unique layout count.

The parent must register the four IDs and CSS provider, integrate the JSON, and run actual parse/save/public/preview checks with both `h1` and `h2` headings. Visual acceptance must include 320/768/1200 widths, no image and an admitted owned image, long edited headings/actions, theme colors, focus, and existing checked-release behavior. Until that integration and visual review, all four remain proposed layouts.

Local checks passed PHP syntax, the exact four-record JSON schema, unique matching IDs/styles, complete copy and actions, and the absence of CSS-generated text or asset URLs. An isolated in-memory Chromium check passed 96 combinations: four designs, 320/768/1200 widths, `h1`/`h2`, with/without synthetic test media, and normal/long edited headings and actions. Checks covered horizontal overflow, visible node and section bounds, 44px action height, intended desktop placement and the letter's bounded reading width. The probe used the documented markup contract and local grid CSS, not actual Builder parsing or owned-image admission, and created no evidence files. It does not replace the parent's integrated visual and release checks.
