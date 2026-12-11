# Service context on an open renewal invoice

The customer invoice details page can link an unpaid or overdue renewal to its
service without creating a Checkout session. It requires an exact owned invoice
and one owned order item/service, a pending order with no saved payment, and
the service's current subscription. It suppresses the link when a different open
invoice also covers the service or the subscription records a newer invoice.

New renewal invoices generally do not update the subscription’s last invoice
field until payment, so the invoice details can link a real open renewal while retaining
the older settled record. Paid invoice links still require the exact last invoice.
A suspended or closed service gets explicit review guidance rather than a
promise that payment will restore access. The link never changes amounts, status,
service availability, or collection behavior.
