# Builder starter catalog additions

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
PHP is absent in the authoring executor: execution/lint/PHPStan remain pending
parent validation. No screenshots of these new templates exist yet.

## Screenshot integration and current capture blocker

The separately reviewed screenshot harness inventories the actual seeder and will
render all eight templates after these changes are combined. Its explicit
`ScreenshotInventoryTest.mjs` registry expectation must be reviewed from6 to8;
that file belongs to the separate unpublished screenshot increment and is not
overwritten here. The combined fixture should enumerate24 template pages and
46 total HTML screens, yielding92 desktop/mobile screenshots in the full suite.
These counts are expected, not measured capture results.

The six previously seeded templates are also self-contained. Their PHP-rendered
fixtures could be captured without Bootstrap, but the permitted Library transfer
of `libfile_25960b8824388191880e4f0cd6ad7039` failed technically twice, with the
second attempt explicitly authorized by the parent after confirming absence.
No file was installed and no images were captured. No further retry was made.
The separate npm Bootstrap5.3.3 download was denied403; it was stopped, not
retried or replaced with5.0.1. The full app capture suite remains blocked and its
strict asset guard stays intact. Template-only captures, if later possible, must
be labelled partial coverage and cannot be called a full-suite pass.
