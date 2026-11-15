# Atomic stored form receipts

Historical increment note: the later disabled-by-default email-alert workflow and
expanded transaction profile are documented in [Forms email alerts](forms-email-alerts.md).

The original atomicity increment explicitly stacks on PR26 `746ba377` (and PR24 underneath).
It wraps only the submission, service-event and audit writes in one owned PDO
transaction. The application database caches that PDO; the existing AuditService
uses the same application connection. The configured thank-you note is resolved
before entering the write phase. No schema, roles, external delivery or provider
integration is added.

In that original three-table increment, the helper refuses ambient transactions, unsupported drivers and non-exception
PDO modes. It verifies exactly the three write tables. For MySQL/MariaDB it reads
the tables inside the transaction to hold metadata locks, then checks all three
are InnoDB before any write. SQLite is supported for fixture acceptance. There is
no nesting, implicit joining, retry, or callback re-execution.

Success is returned only after commit reports success. A failed/throwing commit
may have committed: the helper reports uncertainty and never automatically tries
again. If its transaction remains active it attempts rollback; false/throwing
rollback is likewise an uncertain outcome, never a claim that data was removed.
The original error remains chained internally while the public receipt controller
in PR25 gives a generic uncertainty response. No idempotency guarantee is claimed.

The published-form gate remains a snapshot at query time. This does not serialize
concurrent publication/unpublication with a submission, nor add spam/rate controls.

Tests use actual disposable SQLite submission/event/audit writes and injected
SQL triggers to prove atomic rollback. PDO fault doubles cover MySQL query order,
engine rejection, ambient transactions, begin/commit/rollback faults and lost
commit acknowledgement. These doubles are not a real MySQL execution result.
A dedicated disposable MariaDB integration test is wired into the existing CI
fixture service for actual commit, event/audit trigger rollback, ambient ownership,
and each of the three tables being nontransactional. It requires explicit fixture
creation opt-in, creates its own random database and removes only that database.
Actual MySQL/MariaDB and browser/live acceptance remain unrun locally.

A separate combined PR25 acceptance copy updates that branch's old partial-write
expectation to zero rows under this transaction. Standalone PR25 stays unchanged;
its prior nontransactional invariant is still valid without this increment.
