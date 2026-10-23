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

Queued lifecycle execution also carries an immutable `ClaimedJobAttempt` containing
both the claimed job ID and attempt ID. This is separate from the stable operation
ID: retrying a job changes the attempt ID while keeping its operation ID. The
runtime service validates the running job, latest running attempt, attempt number,
payload, operation, service and tenant binding before reconciliation and again
before publishing success or failure. Publication locks the service, job and
attempt rows in the same order as interrupted-job recovery. An interrupted or
replaced attempt cannot borrow a replacement worker's authority.

The wrapper requires a context bound to the operation's job generation and passes
the same object to its backend. The context is identity, not an authorization
lease: an effectful backend must independently check current authority using that
exact pair immediately before its effects. No runtime coordination record or
receipt establishes that an attempt is still running. Explicit manual calls to
the runtime service retain null context and their manual operation ID; this
durable-job wrapper continues to reject manual operations.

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
