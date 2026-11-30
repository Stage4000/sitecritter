# Bookshop and pet-care starter pages

This bounded source increment adds two three-page starters to the existing eight.
It is isolated on current main and does not depend on the unmerged screenshot
harness or other draft changes.

| Starter | Pages | Distinct workflow |
| --- | --- | --- |
| Independent Bookshop and Reading Room | Home, Shelves, Visit | Editorial reading recommendations and practical shop access; title inquiries without stock, checkout, order or reservation claims. |
| Pet Sitting and Home Visits | Home, Care, Meet and greet | Care routines, suitability and visit boundaries before an introduction; no automatic booking, payment or veterinary claim. |

The starters use existing hero/content/features/form components and self-contained
renderer styles. Deep rust and teal accents retain at least 4.5:1 contrast against
white button text. The renderer supplies wrapping navigation, fluid headings,
responsive contact columns and explicitly labelled inputs. Source/HTML checks do
not establish actual mobile layout or visual accessibility acceptance.

All text is sample copy for owner review: no invented address, hours, prices,
inventory, availability, credentials, testimonials, insurance or customer outcomes.
Calls to action resolve to their own page set or the enabled inquiry form. There
are no remote images, fonts, scripts, paid dependencies or third-party products.
Inquiry copy explicitly excludes sensitive access/payment information and does
not promise a confirmed order or visit.

Forms reuse the existing custom platform endpoint; this increment does not
submit one, send a message, reserve anything or enable a payment integration.
Applying a starter creates drafts. Preview rendering alone leaves submissions
empty and the synthetic published directory untouched. Owners must configure
their actual privacy/contact details and review terms before any later publication.

`seedDefaults()` still acts only on an empty catalog. New empty fixture catalogs
contain 10 templates / 30 pages; existing populated/edited catalogs are unchanged.
No deployed database is seeded or migrated. Original eight definitions are
preserved byte-for-byte before these two appended definitions.

Three new connected PHP cases check routes/components/safe assets, actual
apply/preview draft and form semantics, responsive/heading/label markup and
contrast. Existing non-destructive seeding tests remain. The separate screenshot
harness is not included; its catalog expectations must be updated when this
increment and that harness are combined. Ten templates mean 30 template pages;
these are inventory counts, not browser captures.

No new browser capture, visual review, native hosting acceptance, real registrar
call, deployment or paid dispatch is claimed. Existing populated catalogs remain
unchanged; adding starters there requires a separately authorized import.
