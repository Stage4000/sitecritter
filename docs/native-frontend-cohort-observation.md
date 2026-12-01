# Apache worker generation and drain measurements

`frontend_cohort_observation.CohortObservation` supplies the existing v2 `cohort`
and `drain` scope shapes from actual private Apache observations. It does not
approve configuration, choose a full observer, publish proof, control a service,
kill workers or activate hosting. Direct CLI exits78 before imports; missing
probe capability refuses before clock/proc/filesystem access.

## Trusted composition and measured facts

The protected caller supplies the accepted parent identity, current generation
and manifest SHA256, prior publication floor (generation, MPM generation and
worker PID/start identities), renewal mode and accepted bootstrap MPM generation.
These are trusted native composition inputs, never public request JSON. The
caller must validate the current manifest and previous protected publication;
this collector cannot turn an arbitrary prior-worker list into root authority.
Its default supplies no probe or acceptance reader.

`ApacheCohortProbe` wraps an already approved `apache_denied_observation.Observer`
and its private cohort key. That observer authenticates a fresh nonce-correlated
loopback status request and its root-owned private access-log record, matches the
served generation/manifest and worker identity, and correlates the event-MPM
status table with the parent's complete kernel child inventory. Root operation
requires a protected port in the same network namespace. The explicit same-user
fixture seam permits rootless temporary Apache tests. This adapter does not read,
generate, expose or discover keys, configurations, endpoints or approval.

The collector brackets two private observations with three independent kernel
parent PID/start/all-UID/executable/argv/network-namespace identity reads. Both
observations must agree on the complete sorted worker PID/start set and exact
expected MPM generation. The worker that handled each nonce may differ, but must
belong to that measured current set. Old or stopping workers refuse; an old
identity reclassified as a current worker cannot pass a new-generation cutover.

For every prior identity absent from the current set, both passes corroborate
kernel exit, terminal state or PID reuse with a different start time. A still
live or unreadable prior identity refuses even if absent from Apache's status
table. Renewal may retain the same generation's current workers, but cannot hide
an unreported prior worker still alive. New generation increments MPM generation
exactly once; renewal preserves it; bootstrap uses its separately accepted value.

Successful output contains both complete scope envelopes with the same boot-time
start/end bracket. `cohort` identifies parent, current generation/manifest, MPM
generation and workers. `drain` retains the exact prior floor generation/workers
and reports an empty remaining set only after corroboration. Changed parent or
workers, malformed reports or proc data, stale markers, reboot and expiry refuse
without partial facts, cached success, polling or retry.

The existing128-worker bound applies. The five-second lease includes both
private probes (each already bounded to two seconds) and kernel reads. It is a
cooperative expiry check, not a hard interrupt of a blocking filesystem syscall.
The collector cannot defend against a hostile root/kernel after its snapshot.

## Verification and open gates

Both CI lanes run19 focused seam tests and the required-tools Apache suite. The
actual temporary Apache test measures bootstrap and renewal, rejects a staged
new generation before reload, holds an old request across graceful reload and
rejects its undrained cohort, then measures success after that worker drains.
Other tests exercise missing/foreign/drifted pinned modules, default refusal and
direct use of the resulting scopes by the complete v2 producer/validator/gate.
The latter uses explicit kernel/probe fakes; its other scopes are also fixtures.

The pinned native inventory is now27 files with protected process capture. The serving import closure includes
both this component and its private Apache observer with shared admission/listener
types. Existing26-file acceptance cannot authorize the changed source. Profile
and acceptance require format4; artifact/manifest/proof/floor format2 is unchanged.

These measurements do not prove that arbitrary on-disk configuration is loaded,
that directives/handlers are safe, or that TLS/FPM/routing/legacy-cutover scopes
pass. Independent complete profile/config approval, full observer and current
primary/source/root leases, protected publication/guarded activation, and the
original platform-managed Apache/FPM full-site restore remain open. The rootless
fixture is not independent protected-host or full-recovery acceptance. Native
hosting remains unavailable; routine customer backups remain Builder-only and
mailbox coverage is unverified.
