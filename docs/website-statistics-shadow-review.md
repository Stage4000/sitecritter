# Compare candidate statistics without enabling collection

The private StatisticsShadowDay component compares two independent
completed-day aggregates with a known synthetic route-count control.
Both reads must use the exact pre-pinned source descriptor, service,
owner, website binding and half-open UTC window for the local date.
It compares route IDs and counts, not paths or totals alone. A known
zero is explicit. Missing rows, sampled counts, partial results,
truncation, repeated read times, or an unrelated scope cannot pass.

Stable wrong counts and later revisions produce different outcomes.
A matching result proves only that the supplied control agreed with
both normalized fixture reads. It does not attest the source, select
a vendor, approve filtering, grant import, or write a daily row. The
source descriptor, measurement quality and counting policy must come
from a separately reviewed operator test, not the user-facing website.

Before any real source is proposed, confirm the exact test hostname
and route membership, cache coverage, nonpage exclusions, bot controls,
sampling, available retention, and completed-day stability. An edge
HTTP request count is not automatically a page view, and a provider's
entry visits must not be represented as visitor-days. No vendor or
provider is contacted by this component.
