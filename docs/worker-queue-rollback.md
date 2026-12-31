# Check queued work before restarting a different worker release

Keep the web application, worker, timer, and any other job producers quiesced during a code rollback. A previous worker can otherwise reserve a type it does not recognize and spend an attempt. For example, a worker from before the managed DNS publication change does not recognize a queued `dns.sync_zone` job.

From the reviewed current release, use the same database and pass the exact reviewed target worker file:

    php bin/worker-queue-compatibility.php /srv/sitecritter/releases/PREVIOUS/bin/worker.php --expect-sha256=APPROVED_SHA256

A checksum mismatch exits 75 before bootstrapping the application or querying
the database. The report still records the verified SHA-256. Exit 0 means this snapshot contains no running jobs and no queued job type missing from the target dispatch. Exit 2 means stay stopped: drain or reconcile the reported jobs using supported tooling and verify the queue again. Exit 75 means the observation failed or the target dispatch could not be read conservatively. The inventory never claims a job, retries it, reads payloads, or changes database state. It includes delayed and exhausted queued work and groups unrecognized values without printing them.

A passing result checks only literal dispatch names and the observed queue. It does not confirm payload compatibility, a stable queue after producers restart, process identity, schema rollback safety, or provider state. Check those separately before starting the matching application and worker. Do not delete or reset attempts to make this check pass.

## Repeat a failed migration and restore on disposable data

Run as an unprivileged Linux user with PHP CLI, PDO MySQL, Python 3, MariaDB
server and client tools installed. Select **trusted** builds from reviewed Git
commits and obtain each SHA-256 independently. The rehearsal runs their PHP
code. Both builds must support migration 104 and the queue inventory command.

```sh
python3 -IB tests/Integration/ReleaseRollbackRehearsal.py \
  --previous "$PRIOR_ARCHIVE" "$PRIOR_COMMIT" "$PRIOR_SHA256" \
  --candidate "$NEW_ARCHIVE" "$NEW_COMMIT" "$NEW_SHA256"
```

This creates a fresh private socket-only database server under a temporary
directory and uses no configured application database. It verifies both
archives before execution. The prior build creates the schema and a fixture
with two customers, one custom-site approval and one queued renewal sweep.
With no producers or consumers running, the test checks the prior dispatch,
takes a logical dump and applies the candidate migrations. A temporary copy
then deliberately commits DDL and changes rows before a SQL error. The test
checks the failed ledger, restores to an empty database, compares the approval
revision, customers, ledger and queue, and runs the prior worker twice.
Exactly one attempt must complete.

Save the two verification records and the final JSON summary. Stop on any
nonzero exit. This covers one synthetic payload. Reconcile other job types,
customer writes since the backup and provider effects separately. A release
operator still needs to verify the actual installed web, worker and timer
versions, shared files, alerts and reboot on a separate disposable host.
Keep producers stopped if any version, schema, job or recovery check is unresolved.
