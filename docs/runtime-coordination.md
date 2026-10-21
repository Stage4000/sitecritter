# Runtime reconciliation coordination

`SerializedHostingRuntime` implements the existing adapter interface as an optional
single-host wrapper. Nothing wires it into production. Its default backend is
`UnavailableHostingRuntime`; no configuration or environment flag enables hosting.
An operator must first supply an independently accepted isolation backend through
trusted application construction. Capabilities are declarations, not acceptance.
Recovery capabilities are deliberately not propagated.

For each service the wrapper holds a nonblocking exclusive advisory lock across
the backend call and receipt validation. Other services can proceed independently.
Only existing canonical `hosting:<service>:<operation>:job-<id>` identities are
accepted, with the requested state matching the operation. Manual identities,
overflow, changed tenant/path bindings, older job IDs and conflicting use of the
same generation fail before invoking the backend. This relies on durable,
monotonically increasing job IDs; database restore/reseed requires operator
reconciliation rather than automatic ledger deletion.

A bounded, checksummed record stores only the target fingerprint, job generation,
operation and desired state. The record is flushed and synced **before** invoking
the backend. Unknown results and worker exits therefore retain the generation
floor. Every retry calls the backend again under the lock; receipts are never
cached. The backend still has to inspect actual isolated runtime state and return
only a confirmed, matching receipt. This wrapper cannot prove a backend honest,
roll back host effects, or prevent independently invoked backend operations.

The ledger directory must already exist, be canonical and private (0700), outside
the sites tree, with trusted ownership and ancestors. Files must be private (0600),
regular and singly linked; symlinks, hardlinks, damaged/empty existing records and
unexpected file identity fail closed. Never unlink or replace lock/ledger files
while workers can run. All cooperating workers must use this same directory and
wrapper. A same-user attacker, shared/network filesystems, multiple hosts, storage
loss and power-loss/directory durability are outside this component's acceptance.
It establishes process-exit coordination on a trusted local filesystem, not an OS
tenant isolation boundary. Corrupt state needs operator inspection, not a reset.

Tests exercise synthetic backends, actual competing PHP processes and a worker
exiting without a receipt. They do not launch containers, invoke privileged
commands, activate services or contact providers. The existing default runtime,
installer and updater gates remain closed. Native identity/pool/resource/origin
isolation and end-to-end installer/reboot acceptance remain separate release gates.

Implementation semantics follow the PHP primary references for
[advisory `flock` and automatic release on close](https://www.php.net/manual/en/function.flock.php)
and [`fsync` file synchronization](https://www.php.net/manual/en/function.fsync.php).
