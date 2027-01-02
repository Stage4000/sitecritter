# Recorded trial inventory

Direct Super Admins can open **Review recorded customer trials** from the existing
trial-offer page (`/admin/trial-offers?view=enrollments`). Owners and currently
granted delegates can inspect accepted contracts even while public trial signup
is disabled. Ordinary admins, customer/support/preview sessions and revoked grants
cannot use the view. Authority is refreshed before and after its data query.

Customer name/email search is bounded and treats `%`, `_` and `!` literally.
Record-state, ended-period and missing/failed-record filters run in SQL before
the 25-record limit. Accepted UTC timestamp plus customer ID provides stable
descending keyset paging when many acceptances share a timestamp. Native forms
and earlier/first-page links preserve the selected mode and filters without JS.

Plan labels and prices come from revalidated immutable acceptance, not today's
catalog. Invalid or oversized acceptance cannot display a guessed price. Current
service/subscription and conversion-invoice joins retain the original customer
binding; a missing or reassigned record is shown as unavailable. Deleted invoice
references do not imply that conversion can be repeated. The attention filter
covers missing bound records, failed setup, and inconsistent trial billing state.
The customer and staff pages check the recorded invoice against the original
website, the single renewal line at the accepted monthly rate and the conversion
audit saved by the billing transaction. They use the original order line so a
later credit on the invoice does not change the agreed rate. A subsequent
renewal of the same website can share that rate and still have a different ID.

Missing or conflicting conversion evidence puts the record in **Needs attention**.
Staff can inspect a saved reference owned by this customer without receiving a
direct link to an unverified invoice. Customers retain the link to their own
billing history. Review the original conversion before collecting payment.
Keep the conversion consumed even when a receipt was lost. Other acceptance
corruption remains visible for review in the ordinary list.

This is an observation workflow. It never edits a grant, queues setup or retry,
converts a trial, collects a payment, activates a website or repairs missing data.
An active record, processed setup or paid invoice is not independent evidence of
native/frontend acceptance. Customer details remain the existing navigation path.
All responses use private/no-store headers; record views also set no-referrer and
noindex. Raw consent payloads and worker/operator errors are not rendered.

Four focused filter/cursor cases plus the existing trial unit regressions,
disposable MariaDB authority/paging/search/consent/ownership/read-only scenarios
and phone/no-JS plus desktop browser journeys cover the mode. Integration-rendered
HTML includes original-price preservation, corrupt terms, deleted/foreign records,
exact UTC end, missing storage and revocation after the data query. Dedicated
fixtures cover the new mode without changing the shared route/screenshot registry.
