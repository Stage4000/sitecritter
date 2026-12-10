# Native Apache frontend contract v1 — proposed, disabled source design

Status: **proposed contract for parent review**, not an installed profile,
coordinator, activation flag or acceptance record. Base is draft PR18
`0304835879c81cc9ec9d3c8c86cabf2c304b5539` (successful CI `40428127681`).
The machine-readable companion is [contracts/apache-frontend-v1.json](contracts/apache-frontend-v1.json).
Contract tests are a pure behavioral oracle; they do not parse Apache or prove
that a running server enforces this contract.

## 1. Architecture decision

Retain the single-node LAMP appliance, distribution Apache binary, name-based
public HTTP/HTTPS on the existing public addresses/ports, existing panel hostname,
application, certificate-provider settings, tenant Unix identities and per-service
FPM design. Do not require another public IP, a reverse proxy layer, another
hosting provider or a simultaneous second listener.

The **native opt-in profile** uses one independently pinned Apache instance for
both panel and tenant vhosts. Proposed unit name: `sitecritter-frontend.service`;
proposed executable: `/usr/sbin/apache2`. It is a replacement configuration
profile for the existing Apache architecture, not an additional public edge.
The legacy `apache2.service` remains installed but must be stopped, fully drained
and prevented from competing for the public sockets during an explicitly held
native-mode cutover. Neither this document nor a per-tenant coordinator performs
that cutover. The ordinary installer/default service is unchanged.

The native profile cannot load shared mod_php: existing tenant rendering already
refuses it. Before cutover, migrate panel PHP execution to a separately accepted
control-plane FPM pool under the existing application identity; it is not a tenant
pool, the frontend worker, or root. Preserve the panel application and its URL;
verify its existing authentication, sessions, uploads, routes and extension needs.
Do not rewrite the ordinary installer or declare this migration accepted without
source implementation and controlled tests. Both panel and tenant PHP then use
explicit, disjoint FPM sockets/targets behind Apache. No tenant may access panel
private paths, credentials or its FPM socket.

These are engineering choices grounded in the existing architecture and renderer
requirements. Keeping legacy mod_php in the native instance is incompatible;
adding a second public Apache listener would need competing addresses/ports;
a loopback proxy tier adds routing, metadata and trust boundaries unnecessarily.
There is no new owner preference required for this decision.

## 2. Trusted profile and routing boundary

All paths below are **proposed names**, not observations of a host. A future
native-profile installation must independently stage/approve their ownership,
executable/module digests, service arguments and complete configuration inventory:

| Item | Proposed source contract |
|---|---|
| Root configuration | `/etc/sitecritter/frontend`, root-owned immutable ancestors |
| Stable regular selector | `/etc/sitecritter/frontend/frontend.conf` |
| Immutable generation root | `/etc/sitecritter/frontend/generations/GENERATION` |
| Durable state/floors | `/var/lib/sitecritter/frontend`, private root ownership |
| Public ports | Existing 80/443, exact accepted address family/listener inventory |
| Tenant authorizer | Existing protected `127.0.0.1:991`, unchanged peer/port-floor gates |
| Worker PHP | Explicit pool sockets; no inherited shared handler or source fallback |

A future native service uses fixed minimal-environment argv equivalent to
`/usr/sbin/apache2 -f /etc/sitecritter/frontend/frontend.conf -DFOREGROUND`.
The root-approved unit pins that exact selector and a single PID/runtime directory.
A configuration test may select only an internally derived immutable candidate
under the generation root. A reload may target only that verified native instance;
no application command string, `apache2ctl` environment wrapper, legacy
`/etc/apache2/envvars`, wildcard include or `sites-enabled` tree is consumed.
These are adapter constraints, not executable commands introduced by this change.
Distribution module dependencies remain independently hash-pinned. The finite
module inventory must include required HTTP/authz/FastCGI/TLS capabilities and
exclude shared mod_php, unapproved handlers and uncontrolled includes. Missing or
extra handlers/modules deny native acceptance rather than causing a fallback.

Every address/port generation has the following **explicit include order**, with
no more-specific IP binding allowed to create another default mapping:

1. A permanent deny-all default vhost. It has no panel/tenant DocumentRoot, PHP
   handler, proxy backend, redirect to the panel, or DirectoryIndex fallback.
2. The exact canonical panel host. Every permitted directory/PHP route also
   checks that exact HTTP Host and logical port; there is no wildcard alias.
3. Explicit admission-aware tenant vhosts or path-free held/retired tombstones.

The panel is independently bound to its accepted profile and control-plane FPM
pool, identical across ordinary tenant generations. It does not depend on tenant
SQL/FPM admission or the tenant serving-generation proof: a tenant hold must not
remove the panel's repair endpoint. Unknown/unaccepted panel process/config/handler
state still denies. Native acceptance requires exact panel Host enforcement in
every possible native cohort; stable panel identity/profile changes require a full
held cutover and old-cohort drain. Do not copy the legacy unrestricted panel vhost
unchanged: render explicit approved directory/handler/rewrite rules with those
Host checks, preserving and testing existing application routes without depending
on unreviewed inherited `.htaccess` behavior.

The first vhost is never deleted or reordered. Unknown, removed, IP-literal,
missing, duplicate or malformed Host values deny. Exact port, case normalization
and hostname syntax follow the existing renderer/authorizer policy: no implicit
`www`, trailing-dot alias, alternate port or wildcard is invented. Apache chooses
the first vhost for unmatched names, so panel `ServerName` alone is insufficient:
it must neither be the default nor permit an incorrect Host if selected.

HTTPS must independently bind SNI, HTTP Host, the selected vhost and its approved
certificate inventory. Unknown SNI or SNI/Host disagreement must fail handshake
or deny before content; neither may expose the panel or another tenant. The
fallback certificate, if needed by the actual parser, must be independently
approved and must never make the default serve application content. No certificate
or private-key material is generated/included by this contract. Existing configured
certificate-provider policy is retained; TLS/default behavior must be tested before
native activation. This contract does not extend the current HTTP-only tenant
renderer to TLS or claim that `SSLStrictSNIVHostCheck` alone solves these cases.

## 3. Admission-aware rendering and approval

Active tenant source must reuse `ApacheAdmissionConfig` and `ApacheSiteConfig`
validation/escaping, not a copied Python renderer or output from the legacy
`bin/hosting-site-config.php`. The future trusted rendering bundle stages and pins
those same source bodies plus their small dependencies under root ownership;
it uses explicit requires, never application autoload/bootstrap, `.env`, plugins
or a release selected by the worker. The legacy CLI remains read-only application
output and is not a root rendering/installation boundary. Its preview denies all
requests and never includes a FastCGI upstream, even when the saved service is
active. This does not change the trusted admission renderer.

Reuse `CurrentFpmAuthority` / `current_snapshot` for exact job/attempt, tenant,
operation, path, current primary epoch and tenant host digest validation. To supply
the renderer's missing global context, perform one bounded complete primary-domain
inventory read (limit10001, reject over10000) **between two fresh existing authority
reads**. Require identical exact request binding, epoch and tenant host digest
before/after; domain-trigger epoch changes, including ABA, invalidate the rendering.
No SQL transaction is held across filesystem, parser or reload work. Do not copy
the exact-pair SQL into a new authority implementation. Reconstructing hostnames
from a digest or accepting worker domain text is forbidden.

Validate the complete inventory with the existing rules: ownership, one primary
per live tenant, DNS readiness for active source, unique strict hostnames, bounded
host sets, control-plane origin separation and cross-service suffix conflicts.
Canonicalize/order it once and pin both the full inventory digest and the target's
own host digest. The panel hostname/paths are read from independently accepted
panel-profile data matching the existing installed URL, never request headers.
Existing conservative suffix policy remains; broadening it needs a separate
reviewed public-suffix policy.

The independently approved envelope pins: exact positive job/attempt and current
epoch; service/customer/target fingerprint; own host-set digest; complete global
inventory digest; accepted panel-profile and renderer-bundle digests; operation and
held/admission/retired mode; parent/candidate frontend generations; and complete
candidate manifest digest. A withdrawal additionally pins the previous owned
hostname set and prior artifact digest from the durable frontend ledger. Current
stop authority's empty host digest must not be mistaken for evidence that there
are no previously served names. The approval is fixed-path root data, not a
worker-supplied payload. It does not itself prove serving state.

Envelope version is integer1 (never boolean); job/attempt/epoch/service/customer
and candidate generation are positive signed64 integers. Parent generation is
integer0 only for the first held native publication, otherwise the exact retained
positive floor; candidate generation must be greater. Fingerprints/digests are
lowercase64-hex strings. Operation is `admit`, `hold` or `retire`, with mode
respectively `admission`, `held` or `retired`; no cross-mode substitution is allowed.
New admission uses existing `start` authority; hold/retire uses existing `stop`
authority. `retiring_hosts_sha256` and `prior_artifact_sha256` are explicit nulls
for first publication with no prior ownership, and required exact prior-ledger
digests for any withdrawal/retirement. Unknown fields, duplicate keys, wrong types,
unsupported renderer versions and oversized inputs refuse. The panel profile is
independently pinned, not a synthetic customer service/job in this envelope.

## 4. Serving-generation proof: do not substitute FPM health

Existing FPM readiness and primary acceptance prove their existing exact tenant
binding; they do **not** prove which Apache generation handled an HTTP request.
Future integration must additionally check a root-owned, boot/expiry-bound frontend
proof for the exact accepted profile, complete candidate manifest and monotonic
frontend generation. The proof references an immutable routing manifest so root
can verify the service/customer/target/host digest without trusting caller paths.

Every generated tenant vhost supplies an immutable server-set
`SITECRITTER_FRONTEND_GENERATION` to the authorizer. The future strict authorizer
requires it to match both the serving vhost's known generation and the current
unheld frontend proof, in addition to all existing FPM/primary checks. Client
HTTP-prefixed lookalikes are ignored/rejected, not promoted to server variables.
Strip this plumbing variable before forwarding to customer PHP, like the existing
guest-role variables. Keep the existing exact-pair/epoch/generation validation;
this is an additional frontend condition, not a replacement or second SQL policy.
This field/proof is a **required future protocol change**, not implemented here.

Old Apache workers retain old configuration on graceful restart. Their old
server-set generation must therefore deny new external tenant requests once the
new frontend generation is current/held; they must not borrow a new proof. A
command exit, syntax success, config-file hash or FPM ping cannot manufacture this
proof. The initial contract is conservative: while the global tenant frontend
proof is held/uncertain, all tenant requests may deny, while the independently
pinned panel repair endpoint remains available. Unaffected-tenant continuity is
not promised by this first profile; optimizing overlap would require a separately
reviewed multi-generation proof. Bootstrap from legacy must fully eliminate legacy workers that lacked this
check. Already admitted responses/streams may finish; instantaneous cancellation
of requests authorized before a hold is not claimed. Bounded drain/timeout policy
and overload/keep-alive/HTTP2 behavior require real acceptance.

## 5. Generation publication and lock/uncertainty contract

Reuse descriptor-relative no-follow/exclusive creation, private durable registries,
monotonic request floors and the existing retained artifact global lease. Do not
reuse an FPM `installed_disabled` record as Apache proof. The frontend has its own
journal and immutable routing manifest. Acquire the shared global configuration
lease first, then affected service leases in increasing ID order, then frontend
journal mutation. Any reuse of FPM readiness/journal helpers must follow the
existing global-before-service-before-lifecycle-journal order; never wait for the
global lease while holding a service/lifecycle lock. SQL remains outside host I/O.

A coherent transaction proceeds as follows:

1. Fresh current authority/approval; retain primary/root delivery hold for the
   affected service. A removed/rebound target may not use a newer tenant's proof.
2. Reserve a new monotonic frontend generation and persist `held` before any
   effect. Render a **complete** immutable generation containing the deny-default,
   exact panel profile and the approved tenant/held/retired route inventory.
3. Exclusively write/sync all files under the derived new generation. Record their
   exact names, bytes, ownership, modes and identities; no collision is adopted.
4. Run the exact trusted offline configuration/module/vhost-order tests against
   that candidate. Recheck authority, epoch, approved input/output and profile.
5. Atomically replace only the positively owned, unchanged regular selector with
   an explicit include of the new immutable generation; sync it and its parent.
   No symlink selector, arbitrary glob, unknown-file overwrite or partial tree
   becomes active. Persist `reload-pending` **before** sending the reload request.
6. Observe the exact native process identity, root executable/argv/selector,
   effective configuration/listener/module/vhost inventory and worker generations.
   Prove new generation identity/denial on controlled requests, including stale
   keep-alive requests from old cohorts. A parser or reload exit alone is not
   `observed`. Full old-worker drain remains necessary before physical retirement.
7. Recheck primary/root authority and complete bindings; publish the matching
   short-lived frontend proof only after observation. Only then record `accepted`.

Model phases are `held -> rendered -> config-tested -> selector-committed ->
reload-pending -> observed -> accepted`. Any effect/authority/observation failure
or process death retains pending/`uncertain`, keeps denial and blocks automatic
replay. A future invocation must not infer success from matching files or cached
reload output. There is no automatic rollback to an older active generation,
blind cleanup, floor deletion or unknown-resource adoption. SQL/root/Apache are
separate commits; inconsistent evidence denies rather than claiming atomicity.

## 6. Hold and removal semantics

A suspend/removal request first has current stop authority and the existing
primary epoch revocation/root hold. Render **path-free** tombstone vhosts for the
previously owned names, using the retained root ledger even if current domains or
tenant directories disappeared. Tombstones contain no customer DocumentRoot,
PHP/proxy handler, admission allow rule or redirect. Do not run an active renderer
that requires healthy tenant directories to obtain a denial configuration.

Publish/test/reload the complete held generation under section5. Its permanent
default deny and exact panel guard are mandatory even when the last tenant is
removed. Record denial only after all new external requests for the affected names—including static,
PHP, index, HTTP/HTTPS, old keep-alive/cohort and unmatched/retired host requests—
are observed denied under current proof. Failed confirmation remains held/uncertain.
FPM stop can then be independently confirmed using the existing trusted stop path.

Removing an active include/file is **never** the hold operation. Once the held
generation is confirmed and no old cohort can reference it, a later bounded
retirement may unlink only exact unchanged owned obsolete generation artifacts.
Unknown content/ownership or failed fsync retains uncertainty; customer files,
FPM files, credentials and unrelated vhosts are never removed. Physical retirement
must finish under the same still-current running stop attempt and approved epoch;
a completed job is not silently treated as fresh stop authority. If drain exceeds
the bounded attempt or authority changes, retain obsolete artifacts. A later
cleanup needs a separately reviewed currently authorized maintenance/stop path;
there is no implicit completed-job garbage collector in this contract. Persistent default
deny, hostname tombstones, retired ownership history and generation floors remain.
A retired hostname cannot silently become a panel/default alias or be adopted by
another service; a deliberate reassignment needs independently authorized old/new
ownership handoff and current inventory/epoch checks. Stable panel identity changes
require a full held profile cutover, not a tenant-removal shortcut.

## 7. Testable acceptance contract and remaining work

The pure Python tests exercise routing and publication invariants with synthetic
bindings: default disabled behavior; unmatched/malformed/IP/alternate-port names;
exact panel routing; current vs stale worker/frontend generations; FPM/primary
failure; holds and last-vhost removal; TLS SNI/Host disagreement; retained tombstones;
strict ID types; every publication phase and uncertainty; and review-required
profile deviations. They are not an Apache parser, network simulation or runtime
coordinator, and do not establish that the current native code implements this
future contract. No production module imports the test oracle or JSON contract.

Before an executable coordinator is ready: implement/review the pinned rendering
bundle and epoch-bracketed inventory reader, deny/panel/tombstone rendering and TLS
profile, frontend proof/server-generation protocol, immutable generation publication
and observation adapter, and the panel-FPM/legacy-drain cutover preconditions.
Then run owned/fake crash/race suites and real rootless HTTP fixtures as permitted;
only a later authorized fresh Ubuntu server can establish protected endpoint,
real FPM/panel isolation, module/parser/reload/boot/keep-alive behavior and capacity.
Do not run those host operations or enable any default gate for this design task.

No new owner preference blocks source design. Existing panel URL, actual accepted
listener addresses, certificate-provider settings and application identity are
installation inputs already defined by the project, to be independently bound at
native cutover. Availability/drain budgets must be measured against existing
lease/capacity requirements; an impossible budget blocks acceptance rather than
loosening safety or silently adding infrastructure. Source/design review by the
parent is still required; no publication is authorized by this document.

Primary references:
- [Apache name-based default selection](https://httpd.apache.org/docs/2.4/vhosts/name-based.html).
- [Apache graceful restart and old worker behavior](https://httpd.apache.org/docs/2.4/stopping.html).
- [Apache FastCGI authorizer limitations](https://httpd.apache.org/docs/2.4/mod/mod_authnz_fcgi.html#limitations).
- [Apache TLS/SNI configuration](https://httpd.apache.org/docs/2.4/mod/mod_ssl.html).

## 8. Disabled pure HTTP candidate component

`ApacheFrontendCandidate` is a bounded source step toward the rendering bundle,
not that trusted bundle or an installed profile. It consumes already decoded,
unverified source values and returns an ordered map of fragment names/bytes and a
content digest. There is no JSON/file reader, application/installer entry point,
selector/include, listener/module configuration, filesystem observation, authority
lookup, command adapter, service operation or activation flag. No runtime imports
this component. Its `activation_allowed` result is always false. The digest
identifies candidate bytes only; neither the profile fields nor that digest attest
root ownership, accepted modules, panel identity, current job/attempt, epoch,
serving generation or TLS. Duplicate-key rejection belongs to the future trusted
reader, before these decoded arrays can enter a verified rendering envelope.

The only profile input schema is integer version1, positive integer generation,
canonical panel hostname, panel public path and panel socket. Unknown fields
(including `accepted`, certificate/HTTPS or claimed approval/bundle digests) reject.
The fixed candidate socket namespace `/run/sitecritter-panel/*.sock` is a proposed
reserved name, not evidence that a pool exists. No actual host layout is inferred.
Paths use a narrow absolute ASCII grammar without traversal, empty components,
quotes, interpolation, whitespace or dot directories; syntax acceptance is not
`realpath`, permissions, filesystem ownership or isolation validation.

This component reuses `ApacheSiteConfig`'s tenant validation/body and
`ApacheAdmissionConfig`'s admission decoration. The legacy RuntimeTarget APIs still
perform their existing path observations and preserve their previous output and
opt-in/default behavior. A separate `ApacheRenderTarget` contains strict integer
identities and syntactic service-bound public/data paths without any filesystem
I/O. All new pure candidate APIs, including the lower-level entry points, retain
unconditional denial in every otherwise allowed directory/PHP branch. The pure
tenant base adds a constant-false conjunct to each host expression at its original
section scope. Admission decoration then adds its authentication directives at
that same scope and a literal denial inside each resulting flat RequireAll block,
avoiding authentication directives nested in authorization containers.
The planned server generation variable is emitted and stripped from tenant PHP,
but existing authorizers do not implement the additional frontend-proof protocol.
Consequently **no new candidate is a serving configuration**, even when the
unverified route mode is called `admission`. Removing the denial latch requires a
separate reviewed implementation of the authority/profile/proof gates; no boolean
input removes it.

Fragment order is permanent deny-default, exact panel, then numeric service ID.
The default uses `localhost`, outside the accepted dotted panel/tenant grammar,
so it cannot collide with an explicit route. It has no DocumentRoot, PHP/proxy
handler or panel redirect. The panel candidate has its own exact Host/port guard,
explicit front-controller rewrite equivalent to current `public/.htaccess`, fixed
index.php mapping and disjoint panel FPM socket. It has no tenant authorizer or
tenant-generation dependency, and is also unconditionally denied until independent
panel/profile acceptance exists. This source fragment does not assert that panel
sessions/uploads/routes, module availability, rewrite semantics or PHP execution
have been accepted. Panel/tenant base-directory ancestor overlap and all pairs of
admission tenant-root ancestor overlap reject.

The complete inventory is canonical, bounded and ownership-consistent; exactly
one route covers every current domain. It reuses existing primary/DNS-readiness
and conservative suffix rules for admission. Strict schema/type checks additionally
reject boolean/string/float IDs, noncanonical hostnames, duplicate names/routes,
foreign ownership, uncovered inventory and panel/cross-service cookie origins.
Held/retired routes accept a bounded explicit historical hostname list, with no
path fields or target construction; they emit path-free denial tombstones even
when the current domain inventory is empty. They reject cross-service rebinding
and retain coverage of any current domain. This syntax model cannot prove the
history came from the root ledger: the future coordinator must supply independently
verified ledger/authority input. Inventories/routes are limited to10000, service
host sets to100, status strings to64 bytes, paths to4096 bytes and candidate output
to16MiB. Input order does not affect fragment bytes or their manifest digest.

`tests/Unit/ApacheFrontendCandidateTest.php` exercises this component with pure
values only, including malformed/coercible values, generation changes, root and
origin conflicts, historical rebinding, last-tenant removal, output ordering and
mandatory denial. It is not an Apache syntax/configuration/parser test or a live
routing proof. Full trusted rendering still needs the independently pinned source
bundle and profile/epoch-bracketed inventory reader, verified envelope, complete
TLS profile and frontend-proof authorizer integration before coordinator work can
publish a serving generation. Those gates and later real acceptance remain open.

## 9. Disabled candidate input provider and staged-source validator

`native/frontend_inputs.py` adds a class-only source dependency, with a direct
entry that exits78 before imports. `Provider` defaults to an unavailable policy
and unavailable source/target/staging adapters. No constructor or request field
turns it into a native activation/serving path. The existing native application,
control-plane source/dependency lists, SQL bridge operation/grant allowlists,
installer, unavailable runtime adapter and permanently denied renderer are
unchanged. The provider itself does not execute PHP, render/write candidate files, load
Apache modules, publish a selector/proof, or perform service operations.

The provider accepts one constructor-only combined primary source, never separate
worker-selected authority and inventory sources. The PHP source model
`CurrentFrontendInventory` keeps one private PDO for `current()` and `read()`:
`current()` delegates to the existing `CurrentFpmAuthority`; `read()` brackets one
bounded `domains` query with two calls to that same existing authority on that
same PDO and requires exact snapshot equality. It opens no transaction and rejects
ambient transactions. Its fixed global query uses LIMIT10001 and rejects over10000,
normalizes legitimate PDO integer strings, reuses `ApacheSiteConfig` hostname
validation and returns canonical scalar rows sorted by hostname. It neither copies
the exact-pair authority SQL nor treats a completed/refresh job as current start or
stop authority. Readonly completed-pair refresh is supported by the separate source
integration described below. All lifecycle status/billing/customer/attempt checks remain with
the existing authority model.

Migration022 already bumps service epochs for all global-domain insert/update/
delete changes, including ownership changes and ABA restoration. The provider uses
`fpm_lifecycle.current_snapshot` for its outer fresh reads, validates the inner
same-PDO snapshot against the first outer snapshot with canonical serialized
identity (so boolean/float values cannot masquerade as integer IDs/epochs), and
requires the final fresh outer snapshot to match. It checks the entire global
inventory's unique canonical names, service/customer bindings, strict scalar
schema and conservative cookie-origin separation against the staged panel host.
For start it recomputes the target's complete sorted ready-host digest, bounded
host count and exactly one primary. Stop does not require current DNS readiness or
healthy website paths and does not invent historical host ownership from its empty
current host digest. Retained verified history/tombstones remain a separate future
coordinator dependency. Provider failure is not wired as a prerequisite for the
existing native FPM stop/denial path and must not block that separate path.

The existing `PreparedTargets.resolve` boundary is reused for root-approved tenant
identity/Unix IDs/paths and preparation validation, rather than duplicating its
registry/account/filesystem rules. Resolution is repeated after input/staging work
and must equal the first target before the final fresh authority read. The result
is frozen scalar-byte input data and the existing frozen target model, not a lease:
any later rendering/publication/effect must independently revalidate current
primary, preparation and staging evidence. A returned capsule cannot authorize a
later effect after an intervening change.

`RootStaging` has fixed proposed paths, not caller-selected files:

- `/etc/sitecritter/frontend-source.accepted.json` — root-staging pin manifest,
  purpose `disabled-apache-source-staging`, integer version1 and positive revision;
- `/etc/sitecritter/frontend-source-profile.json` — stable panel source fields
  version/panel_host/panel_public/panel_socket, without generation/enablement or
  asserted accepted/native flags;
- `/usr/lib/sitecritter/frontend-source/` — explicit pinned bodies for
  ApacheAdmissionConfig.php, ApacheFrontendCandidate.php, ApacheRenderTarget.php,
  ApacheSiteConfig.php, RuntimeTarget.php, current-frontend-inventory.php,
  current-fpm.php and frontend-bridge.php.

Its reader defaults unavailable. A future reviewed root composition must supply
existing `fpm_artifacts.Files('/',0,0)` descriptor-relative reads: independent root
ownership, immutable/no-follow parents, regular single-link files, exact mode0644,
identity/name/parent stability and bounded complete bytes. RootStaging compares
actual profile/source bytes to that separately provisioned root manifest, rejects
unknown/missing/duplicate fields and malformed hashes/revisions, rereads the anchor
after each set and repeats full verification before returning provider inputs.
There is no fallback to application source, worker path/hash/profile, `.env`,
legacy autoload, wildcard include or automatic acceptance. No staging files or
acceptance manifests are created by this increment.

These checks identify **independently root-staged source bytes only** when used
with that trusted reader. The test memory reader is synthetic, not root evidence.
Matching root-staging pins, a purpose string, profile field or revision do not
prove that the current process loaded those PHP bodies, that installed panel URL/
identity/FPM/modules/certificates match, or that any Apache configuration works.
The source revision is not a persisted monotonic serving-generation floor. No
native profile/renderer/serving trust is minted by this component; its result's
`activation_allowed` property is always false. The panel source paths are narrow
syntax, not observed host paths, and must not overlap the native tenant-root
namespace, including `/public` whose base is `/`.

The source-only channel described below now composes both methods with one pinned
configuration identity and a dedicated bounded inventory protocol. Its production
factory remains unavailable: two coincident snapshot dictionaries do not establish
server identity. The same-PDO PHP model supplies the source contract; synthetic
adapters exercise it without credentials or service operations. The existing16KiB
SQL bridge retains its independent limit and operation/grant allowlists. Protected
framing, accepted primary connection identity and capacity still require reviewed
production composition and real runtime evidence before native activation.

The new Python suite uses pure in-memory source/profile/preparation adapters plus
SQLite `:memory:` synthetic domain rows. It covers exact pairs, retries, malformed
evidence, epoch/ABA changes, root-source/profile/revision drift, prepared-target
rebinding, default unavailable and manual stop semantics. The inventory PHP cases use
only SQLite `:memory:` fixtures with the existing authority query body; fixture-only
scalar JSON adapters accommodate MySQL function spelling; a fixture-only statement
explicitly binds integers so SQLite does not compare parameter text '1' unequal to
numeric1. Neither fixture adaptation becomes a production compatibility policy. They exercise the actual same-PDO model, strict
requests, ambient and mid-query snapshot refusal, foreign-domain ABA, stopped/deleted domains,
canonical rows and overflow. These are source/unit tests, not real MariaDB trigger,
protected-transport, root metadata, Apache parser, native profile or fresh-server
acceptance. Existing gates and later owner-supplied fresh-server acceptance remain.


## Source integration: bounded rendering channel and admission consumer

The source profile file has one required byte encoding: recursively sorted JSON
object keys, compact separators, ASCII escapes, unescaped slashes and no trailing
newline. Staging pins those exact bytes; the PHP dispatcher recomputes the same
canonical profile hash. Approved but noncanonical formatting refuses explicitly.

The disabled source pipeline in `native/frontend_transport.py` composes the
existing prepared-target provider with `native/frontend-bridge.php`. A single
channel pins one accepted database-config identity and one immutable root-staged
profile/bundle revision. Current authority, combined inventory and renderer calls
cannot switch channels. The dispatcher uses the same injected primary PDO for
both exact-pair authority and epoch-bracketed global domain inventory. Root-side
inputs are rechecked after rendering. Current responses remain 4 KiB; inventory
and denied-render responses have their own 8 MiB ceiling. The ordinary SQL bridge
retains its 16 KiB response ceiling and current/inventory requests remain 4 KiB. The dedicated render request
permits up to 8 MiB to carry bounded retained history; no SQL operation limit grows.

A completed provision/reactivate pair may supply **readonly refresh** inputs,
including the held `runtime_ready` state. This never invents a running attempt,
starts a pool, writes a generation, or grants publication authority. Stop input
still does not infer retired routes or historical ownership. All candidate
fragments retain unconditional denial and `activation_allowed=false`.

`native/frontend_evidence.py` is a separate admission consumer. Every actual
request requires the immutable server-set frontend generation, an accepted
profile/bundle identity, matching generation floor, content-addressed route
manifest and fresh non-held observed-serving evidence on the current boot.
Snapshots are checked before and after the existing exact eight-field FPM/SQL
admission decision. HTTP header lookalikes cannot supply the generation. Route
manifests bind static tenant identity/target/hosts; current FPM job, attempt,
generation and intent epoch are independently checked on every request, so a
health renewal does not itself imply an Apache routing reload. An old frontend
worker still fails the frontend generation floor even with healthy current FPM.

These classes do **not** establish host trust. Their default runners, staging
readers and serving-evidence readers refuse. The standalone frontend-bridge.php entry still exits78. The independently
gated native SQL helper now has the explicit read/render factory described below;
its default installed configuration remains disabled. Source hashes identify
bytes, not a server or a live database connection. The accepted serving record's
`evidence_sha256` is an opaque identifier of external independently accepted
attestation; this consumer validates its syntax only, and does not retrieve or
verify that attestation's contents. A future approved factory must establish
root-owned no-follow metadata/transport and actual primary connection identity;
a separately accepted producer must establish live worker proof. There is no
proof producer, generation file publication, TLS lifecycle or activation wiring
in this increment. Native admission without an injected serving-evidence gate
now fails closed. Legacy builder/manual lifecycle behavior remains separate.

Regression suites use synthetic primary SQLite fixtures, an RPC fake command
adapter, real repository source hashes, the actual PHP dispatcher/renderer and
Python provider, and an in-memory FastCGI stream. They exercise mixed sources,
foreign-domain ABA, bundle/profile drift, inventory larger than ordinary SQL
limits, completed-pair refresh, healthy-FPM/old-frontend rejection, spoofed,
held and expired evidence. Their metadata and serving proof are explicitly fake;
they establish protocol composition, never host or fresh-server acceptance.


## Disabled complete-generation coordinator source

`native/frontend_generation.py` composes the actual provider/renderer pipeline
with the existing retained artifact global/service leases and owned/no-follow
filesystem primitives. It remains a class-only source component: direct entry
exits78; no installer, service or application factory activates it. Default policy,
approval and backend adapters refuse. A separately supplied bootstrap Owned record
must establish the exact existing regular selector before any replacement; merely
finding an equal unjournalled file is not adoption authority. Root approval binds
the exact current running job/attempt, epoch, parent/new generation, profile,
bundle, database-source identity, global inventory, retained routes, complete
candidate and prior selector digest. It is not live-host acceptance.

Mutation accepts start/stop only. Completed-pair refresh stays readonly; publishing
a frontend for the previously completed held provision uses the separate claimed
maintenance source path below. The completed provision itself never becomes
mutation authority. Production scheduling/worker composition remains unavailable. A running provisioning integration
may stage a generation before completion; final native acceptance remains closed.

Complete retained history is preflighted before floor reservation (at most64
services,100 names each,32KiB total canonical retained history; each fragment and
complete manifest is at most64KiB, matching reused Files bounds). All storage
capacity checks run before reservation. The dedicated render request permits8MiB; inventory/
current requests remain4KiB and the ordinary SQL reply stays16KiB. The PHP renderer
validates retained old/new owner collisions and emits path-free tombstones when
names vanish from SQL. A live target whose historical names disappeared cannot
silently replace their tombstones with an admission route. Unsupported capacity
refuses before durable reservation. There is no automatic hostname reassignment.

The private journal reserves monotonic generation and exact request floors before
filesystem effects. It writes immutable fragments and complete content manifests,
fsyncs files/parents, tests via an injected offline parser interface, then replaces
only the positively owned unchanged selector with explicit ordered includes.
Fragment/manifest ownership, identities and bytes are rechecked across parser,
selector, reload and observation boundaries. All participating root writers must
honor the shared global lease: rename/unlink is not a kernel inode-CAS against a
hostile root. Ancestors must remain independently trusted.

Pending frontend work is also fenced in the shared ArtifactJournal, so existing
coordinated FPM reload/installation paths refuse frontend uncertainty after reopen.
The frontend coordinator bypasses only its own exact-generation pending guard,
including explicitly threaded readonly prepared-target revalidation. Existing
FPM mutation/lease calls do not receive that token and remain blocked,
while all FPM uncertainty continues to block it. Failed writes, syncs, parser,
selector replacement, reload, authority, observation or retirement preserve
pending/uncertain state; there is no automatic replay, rollback or cleanup.

Backend receipts are explicitly named DisabledObservation. Even a matching fake
reload/observation returns activation_allowed=false and serving_proof=null, records
only disabled_observed, and writes no frontend-readiness Store evidence. A real
host-proof producer with independently accepted profile/worker observations is
still absent. The generic owned/no-follow read-only adapter in frontend_evidence.py
can consume fixed metadata paths in owned trees, but Store does not select it by
default and it cannot create evidence. Primary read/render factory composition is implemented below but not
server-accepted. Protected publication peer composition, permission/access and
real worker/TLS/profile observations remain unaccepted; no settings are changed here.

Physical retirement requires the same still-running stop pair/epoch and separate
root retirement approval, a newer confirmed disabled tombstone generation, exact
current selector and explicit old-cohort drain interface receipt. Only exact
unchanged obsolete .conf fragment bodies may be unlinked, with sync after every
unlink; directories, immutable manifests, history and floors are retained. Last-
tenant removal keeps deny-default, panel guard and tombstones. Drain/unlink failure
leaves uncertainty. This source-only receipt never proves real cohorts drained.

Owned-tree fault tests cover writes/sync, parser/observation/authority drift,
selector substitution and post-rename failures, shared lock exclusion, request
floors, large retained-history transport, last-tenant removal, drain/unlink and
restart fencing. Connected PHP cases use the actual same-PDO dispatcher, renderer,
Python provider/coordinator and synthetic root approvals with fake backend only.
Their outputs establish source composition, never fresh-server acceptance.


## Claimed maintenance handoff for a completed held provision

`native/frontend-maintenance.php` supplies a source-only queue/handler composition
for `service.frontend_publish`. It is not registered in Application, scheduler or
production worker. Its default executor refuses before enqueue or effects. No
new grants, installed factory, migration or real queue is enabled by this source.

Enqueue requires an exact completed latest provision origin, `runtime_ready`,
current customer/billing/domain eligibility, existing non-builder website and an
owned service transaction. It rejects a queued/running maintenance intent instead
of manufacturing a replacement claim. Within that transaction it explicitly
advances the existing epoch and dispatches a real JobQueue job carrying service,
customer, origin job/attempt and the new pinned epoch. Queue.claimNext creates the
new running attempt; the origin's completed attempt is never rewritten or reused.
The existing FPM lifecycle job family remains distinct from frontend maintenance.
Migration022 need not pretend this is an FPM start intent: the explicit enqueue
fence is atomic with the new job. No deployed schema is changed.

`CurrentFrontendPublicationAuthority` in current-fpm.php composes shared immutable
claim validation with the existing same-PDO completed-origin FPM refresh reader.
It brackets that origin read with the latest maintenance claim, requiring running
job/attempt, exact canonical payload, attempt count/worker consistency, retained
origin IDs, pinned epoch and held service state. Builder enrollment is rechecked
on every claim because enrollment alone does not rotate migration022's epoch.
Superseding suspension/provision/reactivation, new maintenance, origin retry,
customer/service/website deletion or rebinding, held/billing/domain changes and
epoch drift all refuse. Fresh reads are mandatory; transaction use is restricted
to the owned final SQL publication/enqueue boundary.

Only the frontend provider explicitly accepts the resulting composite snapshot:
job_id/attempt_id are the new running mutation claim; runtime_job_id/
runtime_attempt_id remain the completed provision origin. Both identities travel
through renderer, approvals and durable coordinator records. Ordinary FPM
lifecycle/artifact authority parsing rejects the maintenance type; it cannot start,
stop or renew an FPM pool with the new pair. FPM readiness and SQL admission retain
the original runtime identity and their existing independent guards.

The handler validates its actual claimed payload, invokes only its injected
executor, and rechecks the same claim/origin/epoch under the service transaction
before recording a disabled-generation audit result. It does not set active,
notify active, complete the job, produce serving proof or accept activation.
Only the outer source fixture completes the exact claim with JobQueue.complete.
A future reviewed production worker must preserve exact completion/failure and
require operator reconciliation for uncertain executor effects. Existing
recoverInterrupted deliberately does not recover this new family automatically;
unknown generation journal phases block replay even if a generic queue retry has
created a new attempt. No automatic root-journal recovery is added.

The connected regression uses real synthetic JobQueue dispatch/claim/completion,
the actual PHP source dispatcher/renderer and Python provider/coordinator, then
the actual in-memory FastCGI decision with SQL admission. Even injected synthetic
frontend evidence plus healthy FPM cannot admit a `runtime_ready` service. Default
evidence also denies. Additional source cases exercise retry identities, stale/
foreign/missing/completed/interrupted attempts, builder flips, epoch/suspension/
deletion/rebinding, newer maintenance, origin drift and post-effect revocation.
These are source-model tests; production PDO/transport/access composition, actual
profile/worker/drain/TLS proof and owner-supplied fresh-server acceptance remain
unmet. Default factories stay unavailable and every public fragment stays denied.


## Fixed primary read/render subprocess composition

`NativePrimaryFactory` in native/sql-bridge.php factors the existing fixed primary
setup: native root-owned configuration/source pins, actual Unix account and group
identity, fixed local MariaDB socket/schema/user, no active roles and exact native
grants. Contexts retain configuration digests and nonsecret schema/user identity,
not raw database authentication bytes. Configuration, source, identity, grants and
transaction state are rechecked before/after source work. Constructor IO/connector
seams are explicit owned synthetic fixture adapters, never protocol parameters.
The existing native root Policy remains the independently checked outer gate; this
PHP context is a primary/source binding, not Apache/profile/server acceptance.

The same fixed SQL helper has a separate `frontend-source current|inventory|render`
CLI mode, restricted to the DB role. Ordinary no-argument SQL behavior, its4KiB
request and16KiB response ceiling, grants and control peer operations are unchanged.
Frontend current/inventory requests stay4KiB; only the dedicated render request
can be8MiB. NativeFrontendSourceFactory composes CurrentFrontendInventory and the
actual FrontendSourceBridge from the same PDO, deriving source_sha256 from verified
DB-config bytes. It validates exact8-body staging, canonical profile/approval,
matching native/frontend current-fpm bodies and reflected loaded class locations;
all pins are rechecked before result publication. Canonical request framing rejects
duplicate/ambiguous JSON. No application bootstrap, release autoload or caller path
is used by the installed helper. Staging approvals now have one canonical byte
encoding, matching the profile and PHP factory, rather than interchangeable raw
and canonical hashes.

The explicit Python source_factory context composes RootStaging, one Channel and
Primary, PreparedTargets, Provider and Pipeline under the native root policy. Its
fixed argv drops to the DB identity using the existing setpriv/PHP extension list,
then invokes `/usr/lib/sitecritter/native/sql-bridge.php frontend-source OP`.
The new Runner writes stdin while draining stdout/stderr, bounds combined output,
uses one deadline including writes, rejects stderr/nonzero outcomes and kills/
reaps the private process group. waitid(WNOWAIT) keeps the leader PID unreaped until
cleanup, avoiding a stale PID signal after reuse. Default factory policy still
refuses before opening files or spawning. Ordinary SQL process limits are untouched.
No socket, listener, unit, worker or scheduler is installed or enabled here.

Owned Python child tests exercise the real pipe machinery with large input/output,
blocked input, short/interrupted writes, error floods, timeout and revocation.
They never execute the fixed native argv. PHP factory fixtures use explicit virtual
root metadata and synthetic SQLite metadata statements; source class bytes are
real repository bytes. Existing connected queue/dispatcher/coordinator/FastCGI
fixtures now traverse these factories, including the owned readonly evidence
adapter over explicitly synthetic records. Those observations are not host proof.

This completes the read/render source transport, not live publication. Current
fragments remain permanently denied. A positive publication/active handoff still
needs a trusted complete Apache/TLS profile/parser, effective worker generations,
old-cohort drain observations, a serving-proof producer and reviewed protected
publication peer/final SQL transition semantics. Those interfaces cannot be filled
with successful reload exits, source hashes or synthetic accepted flags. No such
proof or transition is produced here. Production defaults remain unavailable;
owner-supplied fresh-server evidence and later explicit acceptance remain gates.

### Portable disabled-candidate rendering

The pure candidate composer treats its paths as POSIX configuration values rather
than paths on the developer's operating system. Ancestor traversal uses the input
slash grammar, so Windows `dirname()` root behavior cannot create an infinite loop.
Candidate heredoc output is normalized to LF before line-anchored denial rewriting
and fragment hashing. This preserves mandatory denial on CRLF checkouts and stable
candidate bytes across source checkout newline conventions. The root-ancestry and
existing denial/inventory/overlap tests exercise these source-only rules; they do
not enable native hosting or establish Apache/server acceptance.

## Observing a denied Apache generation

`native/apache_denied_observation.py` defines a deny-only loopback vhost for a
complete, separately pinned Apache profile. Its Apache access log records the
serving worker PID, HTTP status, and the generation and manifest digest fixed
in that vhost's configuration. The observer sends a fresh nonce in a denied
request and checks the corresponding record in the owned log. It brackets the
observation with the parent executable, process start time and exact foreground
profile arguments, then corroborates the worker's effective UID, executable and
parent PID. The directory descriptor and log inode are checked throughout the
bounded observation.

The optional cohort observer uses the stock event MPM connection summary with
`ExtendedStatus Off`. Its loopback-only location requires a private 256-bit
capability from the owned profile. Before connecting and again before sending
the key, the root-owned observer checks the pinned Apache parent's network
namespace against the sending thread and reads the current Linux unprivileged
port floor. The approved loopback port must be below that floor. A missing
measurement, namespace mismatch, or unprotected port blocks the request. Only
the same-user unprivileged fixture can use an ephemeral port. The managed
profile must establish its protected binding before startup.

A fresh status request must match an owned
Apache log record for the expected generation and manifest. The Apache PID
inventory must match Linux child PID and start-time observations before and
after that request. Incomplete, unstable, or unrecognized reports refuse the
observation. The serving worker must belong to the current Apache generation.
The drain check compares one exact reload on the same boot and parent process.
It reports every worker Apache still identifies as old and rejects a retained
PID and start time relabelled as current. It also reads the kernel's process
record directly for each known old PID that disappears from the inventories.
[Apache event MPM process handling](https://httpd.apache.org/docs/2.4/mod/event.html).

Run the package test on Ubuntu with an unprivileged account using
`python3 tests/Integration/ApacheDeniedObservationTest.py --require-tools`.
It confirms that replacing the Include file leaves the old generation visible.
It holds a request open through a real graceful reload, observes both worker
generations, and checks for drain after releasing the old request. It also checks
refusal for a foreign profile, incorrect capability, wrong manifest, and
substituted log. Both Ubuntu CI lanes run this test.

On a disposable Ubuntu host with an unused loopback port 990 below the
configured Linux unprivileged port floor, the same test can verify a root
Apache parent and distribution `www-data` workers using
`sudo env SITECRITTER_APACHE_COHORT_DISPOSABLE=1 python3 tests/Integration/ApacheDeniedObservationTest.py --require-tools`.

The managed profile installer, protected cohort capability provisioning,
TLS/SNI, serving-proof publication, artifact retirement and positive admission
remain separate requirements.

### Approved read-only cohort adapter

`native/frontend_denied_observer.ApprovedDeniedObserver.observe_disabled` binds
the stock observation to the existing selector and v1 artifact manifest. It
requires enabled root policy and independently approved, root-owned inputs.
Without a root policy it refuses before reading files or contacting Apache.

The separate canonical JSON approval is
`/etc/sitecritter/frontend/denied-observer.approved.json`, mode 0600. Its
version-1 purpose is `observe-denied-apache-cohort`. It contains the exact
generation, selected manifest and selector SHA-256 digests, Apache executable
digest, a fixed-path-to-digest map named `files`, and stock module-name-to-digest
map named `modules`. The independent reviewer must approve the full held
configuration and emitted deny fragments. The adapter validates these paths.

| File | Mode |
| --- | --- |
| `/etc/sitecritter/frontend/apache-denied.conf` | 0600 |
| `/etc/sitecritter/frontend/denied-probe.conf` | 0600 |
| `/etc/sitecritter/frontend/denied-probe.key` | 0600 |
| `/etc/systemd/system/sitecritter-frontend.service` | 0644 |

The approved parent config uses exactly the literal selector Include and the
literal private sidecar Include. The existing `frontend.conf` remains the
selector containing only the ordered generation fragment Includes. The parent
runs `/usr/sbin/apache2 -f /etc/sitecritter/frontend/apache-denied.conf -DFOREGROUND`.
The adapter checks the effective systemd MainPID and invocation, absence of
aliases and drop-ins, parent argv and process identity, module digests and
parent mappings, fixed `www-data` worker identity, and root-owned mode-0700
observation log directory at `/var/log/sitecritter/frontend-observation`.

The sidecar must match the existing fixed loopback renderer on port 990, with the
current generation and artifact hash and the root-only key. The key is exactly
64 lowercase hex characters followed by a newline. Keeping the sidecar outside
the hashed fragment list allows it to name the manifest without hashing its own
embedded hash. A protected port and matching namespace are required before the
stock observer transmits the key. The adapter rechecks the policy, owned artifacts,
unit and module bindings before returning the exact disabled receipt.

This API does not install or reload Apache, perform retirement, mint a serving
record, or provide a positive admission path. It observes the denied worker
marker and complete cohort. The adapter does not infer every effective Apache
directive or positive route from that observation. The next integration needs
independently staged global profile and sidecar installation, and a separately
authorized held config-test and reload path.

The fixed native inventory now also pins `apache_denied_observation.py` and
`frontend_denied_observer.py`. The explicit root-only
`control_plane.denied_frontend_observer(policy)` factory loads their complete
native dependency closure from the exact owned bytes that passed the accepted
hashes. It does not reopen module paths through an import loader. All source
bodies are read, hashed and compiled before any new module executes. Ambient
native modules, including objects with a forged source path, are refused.

Base services, the renewal client and this observer reuse the same pinned module
objects, preserving target/selector/class identity across their interfaces.
Replacing an imported module or repinning source in a running process refuses.
An execution failure or post-import source drift holds further native policy
checks and module loads for process restart and reconciliation. Pre-execution
validation failures do not publish a partial module closure.

This factory is not selected by any service command or installer. It creates the
existing read-only denied observer, which still independently verifies its fixed
profile, sidecar, selector, effective Apache unit/modules and observed cohort.
No config test/reload, installation, serving writer or positive admission path is
added. The v2 serving reader and full process/TLS/request/drain proof producer
remain separate required work. Isolated interpreter tests use explicit synthetic
source/acceptance/uid adapters and prove import behavior, not root ownership or
protected-host acceptance.
