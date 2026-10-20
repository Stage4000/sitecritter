# Hosting runtime and recovery foundation

Source milestone based on main `409c2e3922833b5ee664b2bf3d508c6703c050f5`, October 20, 2026. This is control-plane groundwork, not an accepted live hosting backend. The original plan's shared single-node appliance and per-service isolation requirements still apply. See [appliance installation](appliance-installation.md) for the integrated fresh installer and status path. Updates are disabled pending verified backup and recovery acceptance.

## Implemented boundary

`Application` accepts an optional trusted `HostingRuntimeAdapter` at construction. The default `UnavailableHostingRuntime` denies all operations. There is no environment flag that silently enables a simulated provider. A future reviewed appliance backend must be wired explicitly and independently accepted before hosting activation.

The runtime receives an immutable `RuntimeTarget` constructed from database service/customer IDs and the configured canonical sites root. Existing website metadata must name the same service's canonical public directory. Links, traversal, files replacing service directories, missing identities and mismatched destinations fail before lifecycle or filesystem mutations. Directory ownership must prevent concurrent path replacement; these checks do not establish OS isolation or prevent privileged hard-link aliases.

Provisioning requires backend availability and a valid current lifecycle intent before directory/metadata work. It preserves existing custom PHP, HTML, assets, routing files and builder enrollment. It reconciles runtime state and validates the returned tenant fingerprint, operation ID, state and isolation declaration before marking the service active. A directory alone is no longer activation evidence. Default unavailable provisioning fails before altering an existing service's status/files.

Custom-site suspend/reactivate reconciles the runtime before mail holds, child lifecycle changes or success notifications. Builder-enrolled sites retain their existing builder path. Backend exceptions or unconfirmed receipts never mark runtime success. Unknown backend outcomes require operator reconciliation; there is no claimed rollback of an already-applied runtime or mailbox side effect.

Custom lifecycle queue requests persist lifecycle state, events and the job in one transaction; MySQL takes a service-row lock and revalidates the request. Dispatch failure rolls back the database changes. Worker intent checks use the latest persisted provision/suspend/reactivate job for that service, including failed/completed newer intents, so old jobs cannot reverse later holds/reactivation. Missing/foreign IDs fail closed. Calls without job IDs are internal/manual reconciliation and remain constrained by current service state; they are not a customer API.

The latest-job lookup is not a worker lock. A newer request can race a worker after the lookup. A production adapter must serialize each service, reject stale generations under its own lock and freshly observe state rather than replaying cached success. Database intent fencing and runtime execution need joint concurrent acceptance. Job retention must preserve relevant lifecycle intent; purged job IDs fail closed.

## Observability and recovery truth

Runtime reconciliation emits `hosting.runtime_requested`, `hosting.runtime_confirmed` or `hosting.runtime_failed` audit actions with service, operation, job ID and a target fingerprint. Existing provisioning-step records include `runtime.ensure_active`; existing job attempts/final-failure alerts remain in use. Raw backend output or secrets are not added to audit context. Backend exceptions are translated to a generic operator-reconciliation message before lifecycle handlers forward them to job logs or customer notices. A future backend must keep detailed diagnostics in a restricted, redacted channel; host commands and credentials are outside this interface.

Capability values are backend declarations, not independent isolation evidence. Default and synthetic backends explicitly declare no file/database/mail recovery. `BackupRecoveryScope` defines the actual v1 snapshot coverage: builder metadata/settings only, excluding custom files, application databases, uploaded assets and mail. Backup summaries carry that coverage. Queue and worker reject unsupported recovery scopes; legacy jobs retain builder-metadata semantics. Customer/admin copy and the restore button state this boundary. A verified checksum does not expand backup coverage.

Full recovery needs a new accepted artifact/consistency protocol, not a flag set on this interface. Do not advertise the existing restore action as full-site recovery, change legacy verification metadata, or attempt production restore from these synthetic tests.

## Acceptance demonstrated locally

Stateful synthetic SQLite integration exercises the actual provisioning/lifecycle/queue/step code with a runtime model that performs no host operations. Tests cover repeated provisioning, source-file hashes, destination enrollment, tenant binding, receipt errors, unavailable providers, runtime failures, retry, mail ordering/cascade, atomic queue failure rollback, stale intent and explicit recovery scope rejection. Existing portable builder/hosting/billing/restore regressions remain passing.

The synthetic backend is test-only. It does not execute PHP sites, configure Apache/FPM, enforce quotas, isolate processes, run databases or provision mail. Windows socket/WSL/symlink/rename restrictions were not bypassed. Parent Linux validation must run the full repository test/lint/PHPStan suites and real MariaDB tests before source publication.

## Phased production launch gap map

| Phase | Deliverable | Evidence required before advancing |
| --- | --- | --- |
| 1. Source acceptance | Review this milestone and integrated installer on exact main plus patch | Full non-root Linux tests/lint, pinned PHPStan, Bash syntax/ShellCheck, installer mock tests, MariaDB JSON/row-lock/rollback tests and exact-commit CI. This milestone has only portable local evidence. |
| 2. Real tenant runtime | Reviewed least-privilege appliance backend for verified static/PHP compatibility | Per-service OS identities, isolated PHP pools/sockets/files/temp/session/storage, control-plane cookie/origin separation, quota/resource limits, audited allowlisted privileged operations. Negative cross-tenant/control-plane read/write/process tests and actual suspend/reactivate under load. Default adapter stays unavailable until accepted. |
| 3. Durable lifecycle coordination | Monotonic generations and reconciliation across workers/runtime/mail | Controlled multi-process provision/suspend/reactivate races; queued intent rollback; stale/duplicate deliveries; process crashes; unknown provider outcomes; retry after partial mail cascade. No claim of atomic runtime/database state until demonstrated. |
| 4. Complete recovery | Consistent tenant-scoped files/database/assets/mail artifacts and restore/rollback | Fresh backups, artifact identity/digests, off-host encryption, retention, snapshot/write-freeze or delta consistency, staged output, database/mail reconciliation, fault-injected partial failures, recovery time/data-loss measurements and isolated full restores. Never overwrite newer orders/payments/mail through blind replay. |
| 5. Appliance acceptance | One-or-two-command install and observable immutable-target updates | Disposable fresh Ubuntu 24.04 LTS install, safe secrets, health/final instructions, interrupted stages, failed download/migration/health, explicit maintenance/rollback limits and least-privilege release ownership. An installed control plane is not accepted hosting. |
| 6. Pilot and original product scope | Inventory/classify real legacy sites, agreed pilot and eventual platform replacements | Supported app/runtime matrix, owned-domain/mail/DNS/certificate checks, Stripe duplicate/out-of-order billing reconciliation, portability/export and measured recovery, customer communications/rollback owner, seven-day pilot soak and agreed load/accessibility gates. Optional builder/store/blog/forum and all three platform replacements remain original scope. |

No production installation, configuration, service activation, migration, credential creation, network/security change or deployment is part of this source milestone.
