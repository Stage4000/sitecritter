# Isolated registrar order evidence review (Card 11B)

This fixture is intentionally read-only. It does not implement NameSilo
transport, use a credential, charge money, contact a provider, or change a
registrar hold. It defines the acceptance boundary for a future reconciliation
implementation. All fixture account, order, domain and payment identifiers are
synthetic.

For the documented NameSilo interface, `listOrders` gives a bounded discovery
list of order headers; `orderDetails` gives individual line items. A header
total is not proof of an individual registration or renewal. See the
[order-list reference](https://www.namesilo.com/api-reference/pages?uid=account%2Flist-orders)
and [order-details reference](https://www.namesilo.com/api-reference/pages?uid=account%2Forder-details).

## Evidence contract

The fixture consumes normalized data, not the provider's raw format. The
normalizer/transport is a separate implementation and must establish the
environment and account identity with provider-issued access, the documented
meaning and completeness of history, and whether every header in the bounded
window has complete detail. The seven-day, 500-order and 100-lines-per-order
bounds here are fixture policy limits, not claims about provider quotas. A
timeout, truncation, missing detail, unsupported status, ambiguous date, or
provider/account mismatch remains unknown. Duplicate identities are refused.

A candidate line must match the normalized domain, operation and term. The
currency and price must also be within the recorded authorized cost ceiling.
Other lines in a mixed order do not count toward the domain's cost. Two
plausible lines or independently observed competing activity are ambiguous,
even if one line has an unexpected price or status. A matching processed line
is never proof of attribution.

A separate payment evidence reference can match the operation and immutable
context digest. A separate pair of domain snapshots can match the same provider
account, environment, domain and original expiry. These flags are comparisons
of already-normalized evidence, not proof of a real payment, genuine API
response, or successful purchase. An updated expiry alone does not identify
an order.

Provider fallback completion (for example, documented registration responses
301/302) needs independent confirmation of the specific operation and separate
review of delegation/contact correction. The fixture's `fallback` label is
a normalized synthetic input; it does not assert that raw response codes can
be mapped without provider-specific validation.

| Fixture output | Meaning |
| --- | --- |
| `unknown` | Incomplete, malformed, non-matching, unreviewed or not processed |
| `ambiguous` | Multiple plausible lines or competing activity |
| `candidate_for_review` | One plausible processed detail, not attribution |
| `candidate_with_correction` | Candidate plus observed fallback or correction |

All outcomes retain the hold and refuse dispatch. There is deliberately no
method to mutate the ledger, release its domain slot, mark an invoice paid,
automatically retry an operation, or declare success. Genuine sandbox
operation coverage, account provenance, explicit consent, reconciliation
authorization and operational acceptance remain separate.

## Run locally or in a disposable runner

```sh
python3 tests/Integration/RegistrarOrderEvidenceTest.py
```

The fixture uses only the Python standard library and does not need DNS, a
database, a registrar endpoint, credentials, or provider traffic.
