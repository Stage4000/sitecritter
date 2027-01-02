# Shared development scratch admission (Card 02)

Heavy MariaDB recovery, full browser matrices and filesystem-copy rehearsals
belong on hosted CI or an independent disposable runner by default. Keep
persistent sc-dev code, running services, logs, mail spool, and release/rollback
artifacts separate from agent-owned fixture storage. This is a **source-only
optional admission helper** for cooperating jobs; it is not an installed
daemon, quota, cleanup tool, host acceptance result, or automatic failover.

When a local run is unavoidable, use one caller-owned private registry and a
different private scratch directory on the same underlying filesystem. Both
directories must be canonical and mode 0700. All cooperating jobs on that
filesystem must use the same registry and policy, including after a failure.
Do not initialize a second registry for an existing scratch area.

1. Measure service and rollback requirements first; preserve headroom for
   logging, queued mail, deployed/rollback artifacts, filesystem overhead and
   realistic growth. Obtain explicit byte and inode reserve values. A single
   current free-space snapshot does **not** establish a safe reserve.
2. Estimate peak **additional** bytes and inodes per job, including database
   temporary tables, extraction, duplicate copies, sparse-file expansion,
   and the fixture's final size. Record both logical bytes and allocated
   blocks on disposable fixtures; do not rely on unwritten allocations
   remaining sparse on the next copy.
3. Initialize once, only on a new empty agent scratch root and registry. Use
   the same registry for all subsequent launches. In scripts, use argument
   arrays or quoted variables; the example below assumes an operator has
   assigned the measured variables (no default host reserve is implied).

```sh
python bin/test-scratch-admission.py \
  --registry "$REGISTRY" --scratch-root "$SCRATCH_ROOT" \
  --service-bytes "$SERVICE_BYTES" --service-inodes "$SERVICE_INODES" initialize
```

4. Immediately before allocating or starting a local test, reserve the
   independent peak estimate. A refused or uncertain reservation means do
   not launch locally; use a separate hosted/isolated runner.

```sh
python bin/test-scratch-admission.py \
  --registry "$REGISTRY" --scratch-root "$SCRATCH_ROOT" \
  --service-bytes "$SERVICE_BYTES" --service-inodes "$SERVICE_INODES" \
  reserve --job "$JOB_ID" --head "$EXACT_GIT_HEAD" \
  --peak-bytes "$PEAK_BYTES" --peak-inodes "$PEAK_INODES"
```

   Use only the returned job-specific scratch path. Record the job, exact
   revision, estimated and measured peak, creator and completion/retention
   in its compact test evidence. The helper serializes checks with a fixed
   advisory lock and persists reservations before returning success.
   It deliberately counts all outstanding peak reservations against current
   available space, even if some bytes are already allocated. This is
   conservative and may decline extra local work.

5. Keep a failed/interrupted job's reservation until its actual fixtures are
   stopped and verified inactive. Preserve any needed test evidence, dispose
   only of the newly created job-owned artifacts through the approved test
   lifecycle, then confirm the job-specific directory is absent or empty.
   **Do not** clean existing, dirty, unclassified or active trees. Only then
   release the matching job and exact head. The helper removes a reservation;
   it never removes fixture data.

```sh
python bin/test-scratch-admission.py \
  --registry "$REGISTRY" --scratch-root "$SCRATCH_ROOT" \
  --service-bytes "$SERVICE_BYTES" --service-inodes "$SERVICE_INODES" \
  release --job "$JOB_ID" --head "$EXACT_GIT_HEAD" --inactive-verified
```

A missing/corrupt ledger, policy mismatch, unexpected filesystem or uncertain
result fails closed. Do not recreate a missing ledger to continue a job. Review
the preserved fixtures and genuinely outstanding reservations first. The
reserve cannot stop a non-cooperating process, sudden service growth, a job
exceeding its estimate, or filesystem remount changes. Keep launch-time
capacity observation and actual service alert/recovery acceptance separate.

## Verification

`python tests/Integration/ScratchAdmissionTest.py` uses disposable local
directories and synthetic capacity data to exercise aggregate byte and inode
admission, concurrent attempts, failure retention, exact-head release, and
non-destructive refusal. A CLI round trip also uses the disposable runner’s
actual filesystem observation with tiny test-only budgets. The helper performs
no sc-dev, network, service
or application operations in those tests. Running the actual local runner
with one measured policy and proving alert delivery and isolation remain
separate operational acceptance for Card 02.
