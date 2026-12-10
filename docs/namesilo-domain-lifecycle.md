# Custom domain lifecycle and bounded NameSilo reads

Source baseline: private draft PR18 commit
`ac1d758cae5841d920ab17abef5e5544c30cc019`. This narrow increment preserves
the eight-template catalog and excludes the separate screenshot candidate.

NameSilo is the required live registrar integration. SiteCritter owns its domain
UI, database state, queues, billing decisions, DNS orchestration and audit/events;
no third-party hosting, billing or control-panel product is introduced. Existing
simulated modes remain offline development fixtures, not registrar acceptance.

## This source increment

Existing `RegistrarService` is extended rather than introducing a second adapter.
NameSilo availability and domain-info reads use one HTTPS GET attempt to the fixed
`https://www.namesilo.com/api` origin/path. Endpoint substitution, redirects,
non-200 responses, oversized bodies (>64KiB), DTD/entities, malformed/duplicate
XML envelopes, missing/non-success codes and mismatched operation echoes refuse.
Both built-in transport paths are bounded, do not follow redirects, and send
no-store/no-cache headers. Injected fixture transport is subjected to the same
response checks. Errors contain no raw URL/query, provider detail, XML, cURL error
or chained exception; the API key is necessarily in the server-side query and
must never be logged by a future external HTTP wrapper/proxy.

Availability must name exactly the requested domain in one category. Foreign,
missing, duplicate or conflicting observations fail. Premium classification and
registration price must be explicit; missing renewal price stays unknown rather
than being fabricated from registration price. Availability is a temporary
snapshot, not a reservation or purchase quote. Customer messaging reflects that.
Domain sync refuses missing/mismatched identity, expiry/status/renewal flag,
unsupported status or invalid/rolled-over date. It never manufactures a year of
expiry. Its stable `namesilo-sync-*` reference is local, not a registrar order ID.
A managed domain cannot be synchronized by a different configured provider,
including accidental simulated-provider substitution. The currently supported
legacy domain-info field spelling is fixture tested; live schema acceptance
remains pending rather than treating guessed fields as registrar observations.

## Paid-operation hold and uncertainty

Previously purchase/renewal called a paid GET and let the generic job retry after
transport failure or a local write crash, inventing expiry/order references from
local time. That cannot distinguish an executed charge from an unexecuted call.
The NameSilo purchase/renewal paths now **refuse before transport** until durable
operation reconciliation is implemented; repeated queue attempts send zero paid
requests. There is no new enable/bypass flag. Simulated behavior is unchanged.
This is a conservative source gate, not a completed paid-domain workflow.

The source-only [operation-hold foundation](registrar-operation-holds.md) now binds
held intents to stable jobs and exact claims, with durable attempt/review history.
It supplies no price authorization or paid dispatcher. The next paid-path
increment still needs immutable maximum-cost/restoration consent and a committed
dispatch fence before any paid request. Any lost
reply, timeout, process crash or local persistence failure after that fence is
**unknown**, never safe for blind retry. Read-only account/domain/order evidence
and an authorized reconciliation decision must resolve it. Domain-info presence
alone cannot attribute a particular renewal/charge. No NameSilo idempotency key,
global numeric rate limit or exactly-once API guarantee is assumed.

NameSilo registration codes301/302 mean registration succeeded with default
nameserver/contact fallback; they must be recorded as completed-with-warning,
then reconciled, not failed/retried. `renewDomain` may charge for restoration;
ordinary renewal consent must not silently authorize restoration or an unknown
cost. Future DNS record update support must persist the returned replacement
record ID; none is implemented/activated here. No API sandbox, credentials,
registration, renewal, transfer, nameserver or DNS mutation was requested/called.

## Official contract checked 2026-10-27

- [NameSilo API reference](https://www.namesilo.com/api-reference): HTTPS GET,
  version1, XML/JSON, query key; sandbox requires separately requested credentials.
- [Register a Domain](https://www.namesilo.com/api-reference/pages?uid=domains%2Fregister-domain):
  required domain/years, optional defaults, completed fallback codes301/302.
- [Renew a Domain](https://www.namesilo.com/api-reference/pages?uid=domains%2Frenew-domain):
  required domain/years and restoration behavior. Its success example does not
  provide authoritative new expiry or a durable idempotency token.
- [Official search-tool guide](https://www.namesilo.com/blog/en/automation/building-a-domain-search-tool-with-a-registrar-api):
  availability categories, up to200 domains per request, and separate account/TLD
  pricing. This implementation deliberately makes only single-domain reads.

Official GET/domain-info deep-link research was unavailable through the current
web view; no unverified replacement schema was introduced. Direct shell access
to the public API-reference page was denied by network proxy403 before fetching;
that route was stopped, with no retry or bypass. No authenticated API call was
made. Fixture tests do not establish live registrar or native hosting acceptance.

## Validation

`tests/Unit/NameSiloBoundaryTest.php` covers exact binding, malformed/ambiguous
results, missing prices, input/endpoint rejection, secret-bearing exceptions,
redirects/body bounds, XML/code/operation failures, expiry/status observations,
and repeated paid-operation refusal. Existing simulated registrar tests remain.
Run `php bin/test.php`, `php bin/lint.php` and PHPStanlevel7. PHP is absent in the
authoring executor; these checks require independent validation before source
publication. Prior independent validation of the same registrar source passed;
the combined current-baseline candidate still requires its own validation.
Screenshot tooling, dependencies and artifacts are excluded from this increment.

### Saved registrar update failures

In **Domain registration expiry review**, **Registrar update failed** lists
managed active or expired registrations with a saved failure, including those
whose last saved expiry date is more than 30 days away or unknown. Open the
exact domain record to review it. This is a read-only inventory of saved
information: it does not display raw provider errors, make a live registrar
request, refresh a date, or initiate a renewal.
