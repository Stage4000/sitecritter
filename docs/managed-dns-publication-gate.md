# Managed DNS publication before new TLS

A recursive NS match records delegation evidence, but it cannot establish
that SiteCritter's managed BIND zone was actually loaded. When managed BIND
is configured, a matching observation leaves the website pending until the
exact managed records have a successful local reload receipt. An acknowledged
publication can queue a fresh check after an earlier matching observation.

The local receipt binds the normalized zone, configured rendering policy,
expected record set, and the exact file written. A local publication-directory lock
prevents readers from claiming success while that zone is being published.
A failed or omitted reload, changed record set, unexpected file, missing
receipt, or unreadable evidence keeps new certificate requests and workers
from starting issuance. The receipt contains no provider credentials, record
values, or detached commands. Existing zones without receipts can receive one
on their next managed publication; ordinary certificate renewals are not
changed by this gate.

This is a statement about the local managed reload. It never claims every
public nameserver agrees or the website is currently reachable over HTTPS.
External or simulated DNS keeps its existing behavior.
