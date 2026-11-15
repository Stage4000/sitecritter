# Reliable manual backup requests

The customer panel requests the existing builder-content/settings backup. This increment does not add custom-site file, database or mailbox backup coverage. The existing recovery-scope warning remains visible.

A request uses one owned SQL transaction for the backup record, service event, notification, its delivery job, backup execution job and all audit rows. No file, provider or email worker runs in that transaction. The seven participating tables must exist and be InnoDB on MySQL/MariaDB; unsupported drivers, silent PDO errors and nested caller transactions are refused.

The customer-specific entry point checks current service ownership and the active customer's actor record under locks. Requests for the same service serialize on its row. A queued/running backup job for a manual backup causes a no-op response, including repeated clicks from another tab. A completed/failed job permits a new explicit request. The queue job is authoritative because legacy backup status may lag a terminal failure or mark a retryable attempt failed. This is active-request deduplication, not an eternal idempotency key; a fresh request after completion intentionally creates another backup. Daily backups and restore workers are unchanged.

The panel disables its request button when it can see pending manual work, but the server is authoritative. Success says queued, not finished. Unknown database outcomes tell the customer to check the list before retrying; no automatic retry is performed and internal errors are not displayed. Authentication is refreshed and malformed IDs or CSRF tokens are rejected.

Verification includes real SQL fault injection at each write stage, late-job/audit rollback, repeated requests, tenant/actor revocation, outer-transaction refusal, controller error messages and the rendered backup panel. A disposable MariaDB CI suite tests overlapping independent processes and nontransactional-engine rejection. Deployment, worker execution, actual backup/restore coverage and human/browser acceptance remain separate gates.
