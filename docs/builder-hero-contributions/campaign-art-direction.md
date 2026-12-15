# Campaign hero visual refinement

This pass improves the existing editable `hero-campaign-poster` and `hero-event-billboard` blocks. Their stable IDs, fields, picker availability and catalog count stay the same. The layouts use the site's typography and accent variables, and load no external asset or font.

The poster is a typographic campaign spread. Its overline, large left statement, ruled brief and action sit beside an owned image in an arched editorial frame. Without an image, a quiet geometric ring fills the right side without reserving an empty media box. The event billboard has a dark stage, an asymmetric headline and practical invitation, then an optional wide photograph beneath a rule. Its no-image version keeps the invitation and action together.

Both retain source reading order and editable text. A media frame appears only when the user supplies an owned image. Their distinct structures are not additional block designs and are not recorded as owner-approved visual designs.

## Reproduce the local checks

With local Chromium, Playwright Core and Bootstrap fixtures available, run:

```sh
BUILDER_HERO_IDS=hero-campaign-poster,hero-event-billboard \
BUILDER_HERO_EVIDENCE=/tmp/sitecritter-campaign-heroes \
PLAYWRIGHT_MODULE=/path/to/playwright-core/index.mjs \
CHROMIUM_BIN=/path/to/chrome \
FORMS_BOOTSTRAP_CSS=/path/to/bootstrap.min.css \
node --test tests/Browser/BuilderHeroCatalogTest.mjs

BUILDER_EDITOR_HERO_IDS=hero-campaign-poster,hero-event-billboard \
PLAYWRIGHT_MODULE=/path/to/playwright-core/index.mjs \
CHROMIUM_BIN=/path/to/chrome \
FORMS_BOOTSTRAP_CSS=/path/to/bootstrap.min.css \
node --test --test-name-pattern='authored heroes are keyboard searchable|owned-image heroes mix with other industries|real mixed-industry authored page' tests/Browser/BuilderSectionLibraryTest.mjs
```

The first command saves the 320, 768 and 1200 pixel preview and checked-release renders with and without owned media. Inspect those screenshots for visual quality as well as checking that the automated assertions pass. The second exercises keyboard search, insertion, edit and Undo in the shared picker plus the mixed-industry saved preview and checked public release. Final visual acceptance remains with the product owner.
