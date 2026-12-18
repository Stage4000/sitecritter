# Native single-server pilot: evidence and remaining gates

This runbook keeps three results separate: source-contract tests, real isolated
runtime components, and a protected platform-managed native pilot. A component
PASS is useful evidence; it does not enable hosting or close the other gates.

The reviewed source baseline is
`ec6e876187b2ee67eaa997ba25f94bebdd8fb5f6`. This is a historical
baseline, not a promise that the current `main` checkout is reviewed.
It contains the harnesses listed below. Reuse them rather than creating a
second runtime, restore engine, or billing/enrollment workflow. This handoff
does not change billing or enrollment.

## Safe local evidence collection

Run the evidence collector from a separate checkout of the exact reviewed
baseline, as the ordinary user. From your SiteCritter checkout:

```sh
git worktree add --detach "$HOME/sitecritter-pilot-reviewed" \
  ec6e876187b2ee67eaa997ba25f94bebdd8fb5f6
cd "$HOME/sitecritter-pilot-reviewed"
git restore --source=a490d08eae0d05ae69b86cb3d63a426f138ebfd6 --staged --worktree -- \
  tests/Integration/NativePilotEvidence.py \
  tests/Integration/NativePilotEvidenceTest.py \
  docs/native-single-server-pilot-acceptance.md
git commit -m "Apply the verified collector handoff to its reviewed baseline"
```

The three-file handoff is necessary: the historical collector in the
baseline itself points to an earlier review pin. The handoff updates only
the collector, its self-test and this runbook; it does not import newer
application, fixture, dependency or configuration files. Run the collector
in that checkout after committing the handoff:

```sh
python3 -I -S -B tests/Integration/NativePilotEvidence.py \
  --output "$HOME/sitecritter-native-pilot-NEW-RUN"
```

Use a non-root account and a clean local commit. Every reviewed baseline Git
blob must remain unchanged; only the existing collector, its self-test and this
runbook may differ. The tracked file inventory must exactly match the reviewed
baseline. Uncommitted/untracked files, altered fixtures, ignored extras or
other additions are refused before execution. If the collector refuses a
clean current-main checkout for baseline drift, use the pinned checkout for
historical evidence. Do not refresh the pin without a fresh review of the
execution closure. A receipt from the pin does not verify the current main.

The output must be a new absolute, canonical path outside the checkout. Its
existing parent must be owned by your UID and not group/world writable; the
output path must not already exist. The collector uses a fixed allowlist and
a scrubbed environment. It accepts no arbitrary command, supplied proof,
activation or backend-enablement option. Keep the completed directory and its
receipt/log hashes together. Record the actual checkout revision/tree and
source hashes for the run; the baseline above is not a substitute for recording
later changes.

The collector's exit codes are deliberate:

| Exit | Meaning |
| --- | --- |
| `3` | Collection completed without a fixture/source failure, but the protected pilot is **still blocked**. Even all 134 passing cases return 3. An unavailable stage is not a PASS; inspect `safe_fixture_checks_passed` and each stage. |
| `1` | An allowed fixture failed or consumed source changed during collection. It does not become an unavailable stage or a successful pilot. |
| `2` | Invalid usage or a refused environment, including a privileged invocation, unreviewed/dirty source or unsafe output destination. |

Do not add `|| true`, force a zero exit, or report an exit 3 collection as a native
pilot PASS. Read `decision.json`: `pilot_accepted` remains `false` and lists the
remaining gates.

The fixed registry contains eight existing stages, with 134 cases in total:

| Stage | Cases | Scope |
| --- | --- | --- |
| `NativeAdmissionTest.py` | 10 | Model authority/readiness; no protected authorizer. |
| `FastCgiAdmissionTest.py` | 6 | Owned socketpair framing; no PHP/FPM execution. |
| `FpmLifecycleTest.py` | 32 | Fake privileged effects/process observations and owned journals. |
| `NativeCompositionTest.py` | 39 | Fake installation/policy; no host installation. |
| `CustomSiteRecoveryTest.py` | 17 | Real synthetic files/SQLite, loopback HTTP and a separate restore target. |
| `CustomSiteMigrationRehearsalTest.py` | 1 | Harbor Notes: real PHP CLI/PDO/SQLite and a separate previous-version restore; no native isolation. |
| Pure PHP renderer closures | 12 | Existing `PhpFpmPoolConfigTest.php`, `ApacheSiteConfigTest.php` and `ApacheAdmissionConfigTest.php`; no native service or SQL server. |
| `HostingRuntimeIntegrationTest.php` | 17 | Real Application/JobQueue/ServiceOperations with in-memory SQLite and owned files, but fake runtime/mail/Builder/audit/notifications; intent orchestration only. |

The first six names are under `tests/Integration/`; the PHP closures and lifecycle
suite are under `tests/Unit/`. Actual counts, zero-skip results and source hashes
are recorded in the manifest. No CLI option can choose a different command or
turn models into real runtime proof. The environment is scrubbed to six fixed
keys, including a collector-owned temporary fixture workspace; caller credentials
and database settings are not inherited.
Ignored extra files are refused before execution, output is capped while each
fixture runs, and cleanup must confirm its collector-owned process group has
exited before another fixture can launch.

The collector guard self-tests are separate from those 134 fixture cases:

```sh
python3 -I -S -B tests/Integration/NativePilotEvidenceTest.py -v
```

This command checks the collector's refusals, classification and receipt contract;
it has no verification/activation flag and is not protected native acceptance.

The output contains:

- `manifest.json`: consumed source closure, observed versions, actual suite
  counts, log hashes and explicit coverage.
- `decision.json`: `pilot_accepted: false` and outstanding protected gates.
- `receipt.json`: hashes binding these local artifacts. It is an **untrusted
  local evidence receipt**, not a root-issued lease or native acceptance.
- `logs/`: retained stdout/stderr for the allowed stages.

At this development checkpoint Docker, Podman and tenant FPM are unavailable,
and no private/provenance-bound MariaDB3307 fixture is established. The collector
must not run real MariaDB/native fixtures by reusing an unrelated local database,
starting a new database launcher or bypassing those prerequisites.

This command is for bounded synthetic evidence, not installation or activation.
Only existing isolated, off-network/loopback fixtures are permitted. Missing
Python/PHP/database/native/container prerequisites must be recorded as
unavailable. Do not install packages, initialize LXD, create a server or VM, pull
or build an image, enable a backend, alter a firewall/listener/DNS/mail setting,
or substitute the development/customer database to make a stage pass. No real
customer files, database rows, credentials or domains belong in these fixtures.

A successful collection command is not an accepted native pilot. Inspect each
stage's kind, result and scope. Skipped, unavailable, unverified, interrupted or
failed stages must remain visible, must not turn into PASS, and cannot produce
an overall accepted result. Neither the collector nor its receipts authorize
accepted-native manifests, an installer flag or runtime availability.

## Existing source and fixture inventory

| Existing source | What its evidence can establish | What it cannot establish |
| --- | --- | --- |
| `CustomSiteRecoveryTest.py` | Bounded synthetic file/SQLite recovery, integrity, unsafe archives, interruption and no replay. | MariaDB, FPM jails, protected admission or full appliance recovery. |
| `CustomSiteMigrationRehearsalTest.py` | A staged custom PHP/JSON/SQLite fixture, real loopback requests, checkpoint comparison and return to the prior target. | Native account preparation, production routing compatibility or platform lifecycle. |
| `MariaDbRecoveryTest.py` | Actual logical dump/import into a separate schema/principal, relational/BLOB/DECIMAL comparison, PHP routes/assets/uploads and failure isolation. | Protected Apache admission, systemd FPM lifecycle or routed product backup coverage. |
| `NativeTenantHttpSmoke.sh` | Generated Apache/FPM mapping, one static asset, actual PHP SQL write/read, wrong Host denial and listener checks in its isolated container. | A second protected tenant, platform provisioning, suspend/reactivate or restore. |
| `NativeMariaDbRecovery.sh` and `NativeMariaDbRecoveryTest.py` | All five existing MariaDB recovery cases through actual Apache/FPM, separate source/target Unix accounts and chroots, real foreign-file/SQL denial and source rechecks. | Protected991/current-primary admission, platform restore orchestration, reboot or secret/config recovery. |
| `TenantSqlSocketAcceptance.py` | Real generated systemd tenant sockets/relays, Unix identities, scoped MariaDB grants, foreign account/socket/schema/DDL denial and reconnect/cleanup on a disposable guest. | A self-proving disposable/off-network host or application provisioning. |
| `TenantPhpDatabaseAcceptance.py` | Real two-tenant Apache/FPM/MariaDB requests, fixture admission hold/unhold, neighbor continuity, SQL reconnect and pool stop during outage. | Real primary authority, claimed application jobs or platform-managed suspend/reactivate. |
| `ApacheRequestAcceptance.py` | Rootless Apache routing/Host/path/source-denial and actual FastCGI wire parameters, invoked by `HostingPoolConfigTest.php`. | PHP execution: its FastCGI responder is synthetic. |
| `FpmRuntimePreflight.py` | Non-serving observations of the fixed distro binary and explicit PDO module files. | SQL transport/grants, HTTP delivery or an accepted runtime. |

All paths in this table are under `tests/Integration/`. The related fixed custom
fixtures are under `tests/Fixtures/RecoverySite/` and
`tests/Fixtures/CustomSiteMigration/`. None needs Builder enrollment or a new
paid/trial enrollment.

The recovery test's dedicated MariaDB endpoint is exactly
`mysql:host=127.0.0.1;port=3307;charset=utf8mb4`, with explicit
`RECOVERY_TEST_ALLOW_CREATE=1` and credentials for that **dedicated synthetic
fixture server only**. `MariaDbRecoveryTest.py` rejects other DSNs. A listening
MariaDB process on that port is not evidence it is safe: its disposable identity
and absence of other workloads must already be established. Do not supply shared
or customer credentials. The test creates and cleans only its registered random
`sc_recovery_*` schemas/users.

## Source-bound receipts

Retain the collector's exact command, source revision/tree and consumed-source
SHA-256 inventory; stage kind and result; dependency/tool versions actually
observed; exit status and stdout/stderr hashes; and explicit remaining gates.
For real recovery, retain trusted manifest/archive/member hashes, original and
separate-target schema/row/file checkpoints, independent neighbor checks,
publication state and cleanup outcome. Keep synthetic fixture identities and
measurements distinct from customer identities or service guarantees.

These are baseline reference hashes, not acceptance credentials:

| Baseline input | SHA-256 |
| --- | --- |
| `tests/Integration/NativeTenantHttpSmoke.sh` | `64e45b8fe7a2faf9606916dd11685466f3bb422bc59204118b2506c6b039df04` |
| `tests/Integration/NativeMariaDbRecovery.sh` | `eb9890e0025178788077935ea17c06471331fa42c230039e9d16b2cced31bb9d` |
| `tests/Integration/NativeMariaDbRecoveryTest.py` | `4e2b078d318f2a1e8f3cc58336c0f5655d8fd3f23a569559f6f2410661377ae5` |
| `tests/Integration/TenantPhpDatabaseAcceptance.py` | `c12b0e8d35bf065c3084e638cb352812cc11e9df7ab271549e8915d4e04dd31d` |
| `tests/Integration/TenantSqlSocketAcceptance.py` | `02d48caf4b9b54312ac4cde6c905b57c84316e1b6aad2bd2f51a1aed0342e037` |

A hash proves byte identity, not that a run was authorized or successful. Preserve
its provenance and result alongside it. Do not transplant a passing receipt to a
different source, guest, target, database principal or admission generation.

## Optional native component containers

The existing `.github/workflows/native-tenant-http-smoke.yml` describes a
network-none component environment. Its image-build/package/account-creation
steps are **not local pilot instructions**. Docker is unavailable at this audit's
development checkpoint; the run's actual tool inventory must record that stage
as unavailable. Do not
install Docker or build/pull an image for this task.

Only when Docker and an independently approved, prebuilt **local immutable image**
already exist, and running that isolated fixture is separately authorized, the
existing shell stages can be invoked with equivalent restrictions. The image
must already contain the stock Noble packages and exact fixture accounts
`scsite_1` and `scsite_2`; the source mount must be read-only. For each stage use a
fresh disposable container, network `none`, no published ports, a read-only root,
no-new-privileges, PID/memory limits and temporary writable `/tmp` and `/run`.

Conditional component command shape, not a prerequisite-installation command:

```sh
# PRECONDITION: the approved sha256 image is already local; no pull/build allowed.
# PRECONDITION: this isolated fixture run is separately authorized.
docker image inspect 'sha256:APPROVED_LOCAL_IMAGE_DIGEST'
docker run --rm --pull=never --network none --read-only \
  --security-opt no-new-privileges --pids-limit 128 --memory 1536m \
  --mount "type=bind,source=$PWD,target=/source,readonly" \
  --tmpfs /tmp:rw,nosuid,nodev,size=768m \
  --tmpfs /run:rw,nosuid,nodev,size=32m \
  'sha256:APPROVED_LOCAL_IMAGE_DIGEST' \
  /bin/bash /source/tests/Integration/NativeTenantHttpSmoke.sh
```

The separate recovery stage uses the same conditional restrictions and
`/bin/bash /source/tests/Integration/NativeMariaDbRecovery.sh` as its command.
Never remove restrictions or publish a host port to get past a refusal. The
harnesses additionally refuse non-Docker/root contexts, non-loopback interfaces,
IPv4/IPv6 default routes, existing TCP listeners or reserved runtime paths. The
outer runtime's network, mounts and port bindings still need independent
verification; `/.dockerenv` alone is not an isolation proof.

These stages start fixture daemons only inside the isolated component
environment. They do not install or enable SiteCritter's native backend on the
development server. A skipped container stage leaves native component evidence
unavailable; passing it still leaves the protected pilot gates below open.

For DNS, the [isolated cutover lab and evidence checklist](native-dns-cutover-evidence.md)
separate the direct parent referral, each authority, and application HTTPS.
The lab is standalone and is not a stage in the collector above.

## Later component evidence: the restored MariaDB catalog

This is separate evidence from the reviewed baseline and pinned collector
above. It does not update that pin, the collector registry, or any protected
acceptance flags.

On December 18, 2026 UTC, commit
`e3c89c9782bac799d6430b6ca981be31f8245859` ran the same post-capture checkpoint
case in two hosted synthetic suites:

| Receipt | What passed |
| --- | --- |
| [MariaDB recovery](https://github.com/Stage4000/sitecritter/actions/runs/50234975519/job/154933684722) | All seven recovery cases passed. The fresh SQL target and loopback PHP catalog showed the captured title while the original database and catalog retained the later title. |
| [Loopback native components](https://github.com/Stage4000/sitecritter/actions/runs/50234975521/job/154933683861) | All seven inherited MariaDB cases passed through disposable Apache/PHP-FPM. The same catalog comparison ran on separate source/target fixtures, and the unrelated Host could not read either catalog. |

The source was quiescent **during capture**. Two synthetic commits made afterward
were intentionally absent from the restored target, which served checkpoint 1;
the source retained checkpoint 3. This is a bounded checkpoint comparison, not
a production RPO, a concurrent-capture test, or a general recovery guarantee.

No proof of protected activation, customer mail, a real hostname/certificate,
or a production restore is claimed. The gates below remain open.

## Synthetic non-Builder acceptance matrix

Use an existing fixed custom-site fixture; do not enroll it in Builder or infer
hosting acceptance from a Builder release. Bind the original, neighbor and
separate restore target before observing effects.

| Check | Positive observation | Required negative/control observation |
| --- | --- | --- |
| PHP/routes/assets | Exact expected dynamic response, static CSS/upload bytes and the actual PHP SAPI. | Wrong Host, private SQL/manifest paths, traversal, alternate PHP/source paths and unsupported routing do not expose content. State which fixture routing adapters were added. |
| Database | Expected principal and original schema/checkpoint, exact UTF-8, binary, decimal, NULL and related rows. | Existing foreign/control tables cannot be read; source user cannot write; restore principal cannot alter source/neighbor schemas. Missing tables must not masquerade as access denial. |
| Tenant runtime | Distinct actual UIDs/chroots/sockets and expected native PHP execution. | Foreign-jail files, SQL principals and control-plane configuration are denied; authorization metadata/administrator credentials are absent from the worker environment. |
| Hold and return | Held tenant requests/writes deny, then the expected tenant content returns while its neighbor continues serving. | Do not call a fixture held flag a completed platform suspend/reactivate job. Current-primary/job/epoch fencing requires the protected gate. |
| Separate-target restore | A new empty schema/principal and separate files match the trusted stopped checkpoint before publication. | Missing/corrupt/truncated archives import nothing; failed/partial imports remain unpublished; changed-source/foreign-tenant evidence refuses. Original and neighbor checkpoints remain unchanged. |
| Unknown outcome | Committed staging state is retained for inspection after interruption. | `automatic_retry:false`, no published tree and refusal to replay the same attempt; never automatically drop data or restore the source to hide uncertainty. |
| Cleanup | Exact fixture processes/accounts/paths/schemas/units created by that stage are removed or explicitly retained as uncertain evidence. | No cleanup of unregistered resources; cleanup failure prevents a successful stage receipt. No continuous-availability or production RPO/SLA claim from a stopped fixture. |

## Protected disposable-VM handoff — gate descriptions only

The following stages are not runnable development-server steps and are not
closed by the safe collector. Do not run the privileged guest harnesses under
the current authorization.

1. **Existing guest provenance and isolation.** An independently approved,
   already-created disposable Noble guest needs a recorded immutable source,
   systemd as PID1, required stock tools already present, exclusive fixture
   identities/paths/units, no customer workloads and verified off-network policy.
   `TenantSqlSocketAcceptance.py` checks root, an opt-in environment variable,
   OS/systemd/tools and collisions. Those checks do **not** establish disposable
   VM identity or off-network isolation. No VM/LXD initialization, package
   installation, account commissioning or host network changes are authorized
   by this runbook.
2. **Protected admission and real application lifecycle.** Existing
   `TenantPhpDatabaseAcceptance.py` uses fixture current-primary/readiness and
   holds an in-memory admission flag. A future accepted gate must bind real
   restricted primary authority, claimed operations, target/epoch/generation,
   protected authorizer transport, actual prepared FPM and application
   suspend/reactivate, including stale/foreign/revoked and outage cases. The
   privilege-protected991 endpoint/kernel policy must already be established;
   changing a sysctl or listener is not an allowed workaround.
3. **Protected recovery continuity.** Connect that same admitted synthetic
   tenant to the independent separate-target recovery proof, with verified
   target authority, preserved source/neighbor state, exact restored HTTP and
   uncertain-outcome handling. Existing native recovery adds private connection
   configuration and an HTTP adapter outside the archive; it does not prove
   restoration of production secrets/configuration or the full protected path.
4. **Appliance commissioning and operational limits.** Fresh installation,
   reboot, crash recovery, capacity/resource/process/network isolation and
   lifecycle reconciliation require their own observed protected acceptance.
   No receipt here can generate an accepted native manifest or activate a
   runtime. The default application adapter remains unavailable. Mailbox,
   offsite-loss and arbitrary application compatibility remain outside this
   bounded pilot.

Production `BackupRecoveryScope::assertSupported()` admits `builder_metadata`
and `checked_builder_release`. Both are Builder-only scopes; neither admits raw
custom-site files or application databases into the platform restore workflow.
The offline `RecoveryFileTreeCLI` engine and its recovery fixtures already exist,
but do not expand that routed contract or close the native pilot gates above.

## Profile-bound denied-route component

The read-only static HTTP/HTTPS observer can compare default and held refusals
against an already approved profile. It requires the same boot and selected
manifest, pinned listener identities, two explicit 403s and the two approved
response digests. TLS trust for denied names remains separately pinned by the
caller. A failed request, wrong listener, different body or mismatched profile
does not supply refusal evidence. The existing component methods without a
profile comparison are not a substitute for this pinned check.

This covers static route responses only. It does not prove whether the
authorizer was called, does not observe an admitted PHP request or verify tenant
isolation, and cannot produce a complete serving receipt. The production
observer, activation, billing and recovery gates above remain separate.

## Existing CI and detailed references

- `native-tenant-http-smoke.yml`: real network-none Apache/FPM/MariaDB component
  smoke and the five-case native HTTP recovery rehearsal. Require actual run
  evidence; source presence is not a hosted PASS.
- `mariadb-recovery.yml`: unprivileged custom recovery/migration fixtures plus a
  dedicated MariaDB service and native-client recovery. It is a different,
  less-isolated environment from the network-none component lane.
- `ci-run-lane.yml`: unprivileged preparation/admission/lifecycle/frontend
  contracts and the rootless Apache/FastCGI responder through
  `HostingPoolConfigTest.php`. These do not execute the two privileged systemd
  guest acceptance scripts.

See [native hosting source assessment](native-hosting-source-assessment.md),
[tenant SQL transport](native-tenant-sql-socket.md),
[native HTTP component boundaries](native-tenant-http-smoke.md),
[synthetic MariaDB recovery](synthetic-mariadb-recovery.md), and
[backup/restore safety](backup-restore-safety.md) for the existing detailed
contracts. Keep their open gates explicit in every pilot handoff.


### Composition with the paid pilot

The collector's exact source pin is the reviewed baseline above, after the
paid pilot changes were integrated. Its fixed invocation list remains the eight
isolated fixture stages. The source pin and fixture receipt do not establish
protected runtime acceptance or authorize customer activation.

Before customer activation, capture a single protected, disposable journey
correlating the same tenant, initial invoice and matching test payment, queued
worker job plus claimed attempt, actual PHP/SQL serving, held denial with a
neighbor still responding, then restoration of a file and database row
to a different target. Save the revision and proof at each stage. This receipt
must come from actual protected runtime transitions, not an SQL status edit.
An isolated payment fixture plus independent serving or restore components
does not establish this result.
