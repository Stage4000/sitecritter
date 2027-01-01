# Service context on an open renewal invoice

The customer invoice details page can link an unpaid or overdue renewal to its
service without creating a Checkout session. It requires an exact owned invoice
and one owned order item/service, an open renewal order with no saved payment,
and the service's current subscription. A pending order qualifies before
collection. After collection both the order and invoice must be overdue.
An order marked paid or carrying a payment date on an open invoice prompts a
support review on both the dashboard and the invoice. Checkout locks the
invoice and then its owned order, and rechecks both sources of payment
evidence before reserving a new attempt or reusing an earlier session. It suppresses the link when a different open
invoice also covers the service or the subscription records a newer invoice.

New renewal invoices generally do not update the subscription’s last invoice
field until payment, so the invoice details can link a real open renewal while retaining
the older settled record. Paid invoice links still require the exact last invoice.
A suspended or closed service gets explicit review guidance rather than a
promise that payment will restore access. The link never changes amounts, status,
service availability, or collection behavior.

For an eligible raw-hosting renewal, the unpaid invoice can also show the exact
frozen proposed period. This requires the owned invoice, single service, open
renewal order, line totals, current subscription edge and frozen period to
agree. The section is hidden if a second open invoice or any payment record is
present, the dates do not parse, or the optional ledger is unavailable. It
does not indicate paid coverage, current availability or a new charge.

## Access dates

For an active website or email renewal, the customer can compare the saved
due date with the earliest suspension date under the current grace setting.
A runtime-ready hosting service is also eligible for billing review. The
calculation follows calendar days in the saved database time, without a
browser time zone conversion. It does not predict when a worker will run.
Recorded holds, uncertain checkout, conflicting payments and ambiguous
service links suppress these dates. An overdue renewal can still reach its
service when a suspension is in progress.

The migrated BillingSuspensionAdmissionTest opens the customer route before
and after a collections sweep with one second of grace left. It verifies
the exact boundary across a leap day, repeated sweeps, a second customer's
invoice and a staff preview. It leaves the isolated queue undrained. No
payment, notification delivery or runtime operation is needed.
