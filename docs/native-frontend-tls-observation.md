# Native frontend TLS measurement

`frontend_tls_observation.TLSObservation` supplies the TLS scope for the dormant
v2 serving observer. It makes local TLS handshakes; it does not publish a serving
proof, install certificates, activate hosting or send HTTP/application data.
The producer/runtime defaults remain unavailable. Direct CLI execution exits 78.

## Trusted composition

An accepted root observer supplies a fresh kernel listener reader and a sorted,
unique list of `Target` objects. Each target names an existing strict SNI hostname,
a canonical numeric loopback address/port, its network namespace and a `Trust`
object containing independently approved public CA PEM bytes and their SHA256.
No request JSON, certificate/key path, DNS lookup or external endpoint enters
the interface. Keys and credentials are not inputs.

The listener reader runs before and after TLS measurement. Both measurements must
be new, correctly timed and identical in their measured facts. A cached receipt,
changed owner/process binding or disappeared listener refuses. The target must
match exactly one HTTPS listener in the current network namespace (a matching
wildcard listener is permitted). All target/trust metadata is checked before any
connection; failure returns no partial TLS map and performs no retry.

The complete operation, including both kernel measurements and trust parsing,
must finish strictly before the five-second lease boundary. Each connect and
handshake has at most two seconds, shortened by the remaining global budget.
Boot, namespace and wall/boot clock bounds are checked throughout. Supported
capacity still needs measurement under the original appliance acceptance gates.

## Verification and data contract

Each connection uses a certificate-required client context configured with
the explicit CA bytes. The system CA store and ambient `SSL_CERT_FILE` are not
loaded. SNI and hostname verification are enabled, subject-common-name fallback
is disabled, and TLS1.2 is the minimum. Strict X509 validation is enabled, session
resumption is refused, and ambient `SSLKEYLOGFILE` does not enable key logging.
This does not perform online OCSP/CRL checks or claim browser trust equivalence.

Facts come from the same verified handshake. The leaf DER must match the first
certificate in the verified path. Missing chain APIs, empty/duplicate/malformed
or oversized chains refuse; there is no leaf-only or unverified-chain fallback.

The v2 fields have these concrete meanings:

| Field | Measurement |
|---|---|
| `sni` | Requested, successfully verified hostname |
| `certificate_sha256` | SHA256 of the leaf DER |
| `chain_sha256` | SHA256 of the ordered verified DER path, including its trust anchor; each DER is prefixed by its four-byte big-endian length |
| `trust_sha256` | SHA256 of the exact approved CA PEM bytes |
| `not_before_utc_s` | Latest notBefore in the verified path |
| `not_after_utc_s` | Earliest notAfter in the verified path |

The whole path must be valid at measurement start and completion, so an
intermediate/root cannot expire before the leaf without shortening the measured
interval. The existing v2 validator must still compare the facts with the
independently accepted profile; a successful handshake alone is not publication
authority or an approved certificate rotation.

Bounds are 4 MiB per public trust bundle, 8 MiB of unique trust bytes in one operation,
64 certificates/1 MiB of verified DER, 16 kernel listener facts and the v2 maximum
of 6401 target names. Invalid PEM or noncertificate material is rejected before
probing. These bounds do not promise that the maximum inventory fits the lease.

## Explicit interpreter dependency

The supported appliance pins Ubuntu24.04 AMD64 CPython3.12. The native acceptance
inventory additionally requires these readonly 0644 distribution files:

- `/usr/lib/python3.12/ssl.py`
- `/usr/lib/python3.12/lib-dynload/_ssl.cpython-312-x86_64-linux-gnu.so`

The collector uses that interpreter's internal verified-chain/X509 inspection
methods to include chain validity without a second connection or another crypto
dependency. This is a deliberate version dependency, not a portable public API.
Wrong interpreter/paths or missing methods refuse. Both files and the changed
native bundle/launcher require fresh independent acceptance before installation
or activation; previous manifests cannot be reused. The broader immutable
distribution/runtime acceptance remains required.

Primary implementation references are Python's
[TLS context and hostname controls](https://docs.python.org/3.12/library/ssl.html),
the pinned CPython
[verified path implementation](https://github.com/python/cpython/blob/v3.12.3/Modules/_ssl.c),
and its [X509 data interface](https://github.com/python/cpython/blob/v3.12.3/Modules/_ssl/cert.c).

## Actual test scope and remaining gates

Run `/usr/bin/python3.12 tests/Integration/FrontendTlsObservationTest.py --require-tools`
as an unprivileged Ubuntu24.04 user with distribution OpenSSL/Apache modules
already installed. Temporary CA/key material is generated only for the owned
fixture and removed with it. Actual loopback TLS covers IPv4/IPv6, complete chain
digests, the shorter intermediate lifetime, wrong trust/name, common-name-only,
expired/future leaf and expired intermediate, stalled handshakes, no partial map,
ambient CA/keylog refusal and listener disappearance. A separate owned Apache
TLS daemon verifies the handshake together with master-owned kernel listeners.
It denies HTTP content; it does not substitute for FPM/routing or appliance proof.
Explicit fake cases cover unavailable APIs, bounds, clock/namespace and receipt
faults. Primary and compatibility CI run the distribution interpreter explicitly.

Still open: independent review; full accepted Apache/FPM profile and parser;
process/config/modules/cohort/drain/cutover/routing composition; current primary
source/root leases; protected publication/activation; the original authorized
disposable full-site restore and mailbox acceptance. Routine customer backup
coverage remains unchanged. No live certificate, host configuration, package,
account/grant, listener or service activation occurs under this source increment.
