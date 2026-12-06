# Dormant v2 serving evidence and request admission

`native/frontend_serving_v2.py` and `frontend_serving_store.py` implement a
separate strict v2 wire contract for review. No service entry, installation,
live observer, primary publication source or activation switch selects them.
Constructor capabilities are trusted native composition: callers cannot submit
observations or select paths. Existing v1 consumers/coordinators are unchanged.

## Immutable provenance and current installation

The artifact document has version 2 and purpose `frontend-artifact-inventory`;
the serving manifest has purpose `frontend-serving-manifest`. Both bind current
generation/parent, profile/bundle/source, complete inventory, legacy cutover and
candidate digest. The manifest binds the artifact digest. Fragments are exactly
the deny-first, panel and numerically ordered service files, with root ownership,
0644 mode and content hashes. The producer checks ordered PHP candidate bytes
against each fragment and the candidate digest.

Admission routes contain actual PHP activation `context_json`, a stable route
core, current hosts and retained names that must stay held. The core binds
activation/runtime pairs, actual E0/E1, immutable payload, derived FPM target,
host digest and profile/bundle/source. Initial global generation and inventory
are provenance outside that core. An unchanged route keeps its original context
and SQL receipt when another service changes the global installation. A carried
context must exactly match a previously admitted root route; another service's
publication cannot revive a held route or substitute older SQL provenance. Its FPM
binding and fresh primary authority must still match. A global domain edit that
rotates epochs cannot use carryover to bypass reproof.

The manifest projects complete current inventory plus retained ownership.
Missing, duplicate, rebound, unsorted, cross-service and panel-overlapping names
refuse. Held/retired routes have no context, path, socket or grant fields. Empty
live inventory retains the last tenant's deny tombstone. A separate root
bootstrap authority for an installation with no previous tenant is not supplied.

## SQL receipt binding

Mutable root proof contains `route_arms`: canonical PHP serving-receipt JSON for
each admission route, alongside current SQL renewal sequences. A new armed
target supplies an actual `observed-frontend-v2` SQL receipt; the producer changes
only its purpose to `serving-frontend-v2`. Its hashes must name the exact current
artifact/manifest. Carried receipts retain original global hashes. These receipts
cannot be embedded in the initial manifest, since they name its own digest.

The single-statement `admit-activated` projection now also returns
`activation_receipt_sha256`. The v2 gate compares it to the corresponding root
receipt, along with activation ID/context hash, lease sequence/status, exact FPM
binding, host and tenant. Each decision makes exactly one fresh activated SQL
call, bracketed by unchanged fresh frontend and FPM evidence. There is no legacy
or FPM-only fallback.

## Complete observations and bounded renewal

Owned acceptance/profile files use fixed paths under
`/etc/sitecritter/frontend-serving-v2.*.json`. Acceptance and profile now require
version **4**; older/mixed versions refuse without migration or fallback. Artifact,
manifest, proof and floor wire versions remain **2**, as do the fixed filenames.
Acceptance binds profile, bundle,
source, producer, boot ID, minimum generation and acceptance evidence. The
profile specifies panel origin, bootstrap MPM generation and exact approved
expectations for six scopes. Explicit `$binding` references substitute current
generation/digests and route identities; expressions are unavailable. Changed
expected hosts, certificates, processes, modules or listeners need separately
accepted expectations and any required reproof. The producer never writes these
files.

Producer and request gate share one validator for eight scopes:

- Apache parent identity and executable/argv/config digests.
- Complete approved loaded-module paths/digests and executable-image closure digest.
- HTTP/HTTPS listeners with namespace and parent/worker ownership.
- Current generation, manifest, MPM generation and worker identities.
- Previous-generation workers with no remaining drain members.
- Legacy process/listener inventory with no remaining cutover members.
- SNI, leaf/chain/trust digests and certificate validity for panel/admitted hosts.
- Complete HTTP/HTTPS, default, panel, wrong-SNI and old-authorizer probes.

The optional [mapped-image collector](native-frontend-module-observation.md)
provides the backing-code measurement for the module scope. It requires an
independently approved complete executable-image closure in addition to module
paths. The profile binds `executable_images`, an exact canonical map of
all approved executable-image paths to static SHA256 digests, including
`/usr/sbin/apache2`. The module scope contains `modules` plus
`executable_images_sha256`, the SHA256 of that sorted canonical ASCII JSON map.
The module subset must exactly match the image list, and the Apache executable
must match the process digest. Code-image hashes cannot use `$binding` references.
Both proof production and request admission check this closure digest.

`ProfileModuleObservation` is an optional composition component. Its explicitly
supplied protected approval reader (such as `PublicationStore.inputs`) must match
the exact accepted/profile bytes before and after collection. It derives module,
image and process expectations only from those bytes, resolves trusted process
bindings, checks boot identity and brackets both reads plus measurement in the
five-second lease. Its default refuses before clock/filesystem access. It does
not select a full observer or create acceptance from discovered maps.
Mapped bytes do not establish module registration/configuration;
the accepted full profile and remaining behavioral scopes are still required.

The optional [process/configuration capture](native-frontend-process-observation.md)
binds the complete protected static include tree, derived selector/fragment bytes,
approved environment and private probe template/key to the current frame.
Version4 requires static `apache_configuration` policy. Its canonical provenance
digest includes the actual measured files and a secret-redacted probe descriptor,
avoiding a self-reference between profile and manifest. It replaces the old
candidate-only process config hash. `$configuration_sha256` is derived from exact
accepted policy and current immutable artifact/manifest, and both producer and
request gate require it. The private probe remains inside the held capture; the
process scope is unavailable until final file/policy checks complete. This does
not prove a past reload: controlled test/reload execution and the full observer
with root/source leases and functional probes remain required.

Successful tenant probes require the intended FPM tenant and current server-set
authorizer generation. Wrong-SNI probes must present a different SNI; old
authorizer probes must present an older generation. Missing apparatus cannot
replace required successful probes. A future real observer needs protected
prospective probes while public SQL is still armed. The existing denied-only
observer cannot supply these observations.

The optional [worker/cohort collector](native-frontend-cohort-observation.md)
supplies `cohort` and `drain` facts through the existing independently approved
private nonce/status probe. It compares two complete current worker sets, brackets
kernel parent identity and corroborates prior-worker exit twice. An old request
held across graceful reload prevents success; renewal may retain current workers.
It accepts the validated prior publication floor from trusted native composition,
not a public request or discovered history. Missing probe, stale markers, old or
stopping workers, hidden live prior identities, parent/worker drift and expiry
refuse without partial facts. This is not a complete observer or configuration
approval, and its rootless fixture does not establish protected FPM recovery.

Every scope has boot-time start/end measurements. The five-second lease starts
at the earliest observation, stays in the accepted boot, and includes bounded
UTC/certificate checks. The floor binds exact proof bytes, sequence, previous
cohort, MPM generation and retained ownership. Renewal preserves immutable
manifests, requires accepted/completed read-only primary authority and a new
full observation. Expired records may supply history, never request permission
or cached lease extension.

An internal expected private-probe binding now pairs the original in-process
held reservation with the exact armed primary projection. It validates the
immutable artifact, manifest, candidate bytes, approved profile, host inventory,
initial activation/attempt, observed receipt digest and stable boot/floor before
returning identifiers. It does not mark the claim accepted, expose an operation,
modify writer anchors, or replace independently measured FPM/socket and live
SQL checks. The PHP private read-only projection remains unreachable through
the public bridge; it refuses if the exact running armed row changes. Contract
fixtures check Python/PHP identity parity and descriptor tests refuse a
byte-identical replacement of the held floor. A protected endpoint and a full
prospective observer are still required.

The private transport component can exchange one bounded, canonical,
nonce-bound record over an independently pinned local Unix peer. The client
checks a fixed owner-only directory/socket, kernel credentials, process guard
and unchanged endpoint before and after I/O. The client also requires the exact
marker digest for its challenge and bound identity, not just a well-formed hash.
The private handler accepts only
the same independently checked evidence and a matching marker from its
controlled endpoint, then rechecks before returning a digest. Neither component
creates a listener, chooses a public route, installs a factory, or supplies
real protected endpoint measurements by itself. Component tests use real
kernel sockets and an explicit synthetic measurement seam.

## Durable hold and publication

The internal SQL ledger can read the exact initial prepared E0 context without
exposing a bridge operation or changing state. It requires the current running
claim and unchanged completed origin, validates the exact context digest, and
checks both claim and ledger again before returning canonical bytes. An internal
inventory projection on the same primary connection binds complete current
canonical inventory to the context's independently pinned digest and repeats
its reads to refuse drift. Source/root leases are still separately required;
neither read is a reservation or a grant to apply configuration.

Before configuration effects, `PublicationStore.hold` requires fresh trusted E0
authority and normal global/affected-service lease order. It replaces the
complete floor with `held`, binding the claim and previous floor. Old proof
immediately denies. Only the original in-process reservation can continue;
restarts, new attempts and copied reservations cannot adopt a held floor. The
trusted source must recheck current SQL authority on every collection, including
the armed E1 edge. The constructor-only prepared source implements the E0 part:
validate the exact context and inventory against the commissioned profile, plan
locks from current and historical inactive/retired owners, take the existing
artifact-journal global lease and sorted service leases, and re-read SQL and the
owned complete predecessor on both sides of lease acquisition. The final read
inside the producer writer lease refuses drift or journal uncertainty before
the floor changes. History is used only to scope locks; it cannot grant serving
authority or renew old proof. At rest this source remains uninstalled, with no
dispatcher, default adapter, armed E1 implementation, or observer.

Under source/producer locks, publication writes a durable `pending` floor,
immutable content-addressed artifact/manifest files, replaced proof, then the
complete floor. Storage uses exclusive writes, descriptor-relative no-follow
reads, single-link regular files, exact ownership/modes, ancestor/name identity,
full reads and file/directory fsync. A new publication cannot adopt a pre-existing
immutable pathname. Renewal reuses only unchanged prior immutable documents.
Unfinished held/pending states require reconciliation; no cleanup or replay is
automatic.

`OwnedIO` requires preprovisioned directories, bootstrap floor and a 0600 producer
lock. It creates no accounts or installation state. Atomic rename relies on
cooperative trusted-root leases and owned ancestors, not a kernel inode CAS
against hostile root. Constructor owner/root substitutions are owned-tree test
seams, absent from protocol fields.

## Verification and open gates

`FrontendServingV2Test.py` obtains prepared/armed/accepted contexts and receipts
from the actual PHP orchestrator/authority using explicit SQLite and OS fakes.
It exercises request revocation/races, carryover, last-tenant tombstones,
expiry/renewal, hold/restart behavior and interrupted publication. POSIX cases
also use real owned descriptors, flock, hardlinks, symlinks and atomic rename.
These tests do not prove protected root ownership, MariaDB publication leases
or actual Apache observations.

Both modules are in the pinned native inventory. Their import-only factory
preserves shared types and permits root or explicitly activated admission
composition. Default producer/gate refuse; existing services do not select the
factory. Real primary source/leases, host observer, held config-test/reload
composition, installation, activation, protected-host tests and production
acceptance remain open.
