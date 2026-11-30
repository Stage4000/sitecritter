# Builder starter catalog additions

The later [bookshop and pet-care proposal](builder-retail-pet-starters.md) appends
two distinct starters and updates source inventory to 10 templates / 30 pages. The
eight-template counts below describe this earlier increment; they are historical.

Source baseline: private draft PR18 commit
`8ff31e8430cb2c58b5b4d0a1b9f3bc243e4441aa`.
This three-file increment is separate from the unpublished NameSilo/screenshot
patch. It changes no registrar, hosting, billing, role or production wiring.

Two source-seeded starters reuse the existing builder schema and renderer:

| Starter | Pages | Useful workflow |
| --- | --- | --- |
| Community Event and Workshop | Home, Schedule, Attend | Event details, sample running order, accessibility/practical guidance and an attendance inquiry. No ticket sale or reservation promise. |
| Product Launch and Early Access | Home, Product, Early access | Current capabilities, limits, pricing guidance and an interest inquiry. No account, subscription, payment or access entitlement is created. |

Both use existing hero, content, features and enabled-form sections. All calls to
action resolve within their own page set or an enabled `#contact` form. There are
no remote images, scripts, fonts or stylesheets; the actual renderer emits its own
inline CSS. Copy clearly identifies starter/sample information that needs owner
review before publication. No testimonials, dates, prices or product availability
are fabricated. Form success copy describes recorded interest, not confirmed
attendance/access or a delivered email.

`TemplateService::seedDefaults()` remains an initial-empty-catalog seeder. New
empty catalogs get eight templates and24 pages; existing catalogs are deliberately
not overwritten or automatically expanded. No deployed database is touched by
this source change. Adding the two templates to an existing populated catalog is
a separate explicit administrator/import action; this increment does not claim
that it has occurred.

Four connected PHP unit cases use the existing owned SQLite builder fixture to
seed the actual catalog, validate page/link/form inventories, apply each new
starter and preview all six new pages, and prove repeated seeding preserves
owner-edited rows. No publication, external request or form submission occurs.
The original increment was subsequently validated and merged. No screenshots
of the later bookshop/pet-care starters exist yet.

## Screenshot integration

Actual screenshot capture remains a separate acceptance gate. The unmerged
screenshot harness must be reconciled with the current ten-template catalog
when integrated; this template-only increment does not change that harness or
claim visual/browser acceptance. Source preview tests are not screenshots.
