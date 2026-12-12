# Check queued work before restarting a different worker release

Keep the web application, worker, timer, and any other job producers quiesced during a code rollback. A previous worker can otherwise reserve a type it does not recognize and spend an attempt. For example, a worker from before the managed DNS publication change does not recognize a queued `dns.sync_zone` job.

From the reviewed current release, use the same database and pass the exact reviewed target worker file:

    php bin/worker-queue-compatibility.php /srv/sitecritter/releases/PREVIOUS/bin/worker.php --expect-sha256=APPROVED_SHA256

A checksum mismatch exits 75 before bootstrapping the application or querying
the database. The report still records the verified SHA-256. Exit 0 means this snapshot contains no running jobs and no queued job type missing from the target dispatch. Exit 2 means stay stopped: drain or reconcile the reported jobs using supported tooling and verify the queue again. Exit 75 means the observation failed or the target dispatch could not be read conservatively. The inventory never claims a job, retries it, reads payloads, or changes database state. It includes delayed and exhausted queued work and groups unrecognized values without printing them.

A passing result checks only literal dispatch names and the observed queue. It does not confirm payload compatibility, a stable queue after producers restart, process identity, schema rollback safety, or provider state. Check those separately before starting the matching application and worker. Do not delete or reset attempts to make this check pass.
