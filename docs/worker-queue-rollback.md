# Check queued work before restarting a different worker release

Keep the web application, worker, timer, and any other job producers quiesced during a code rollback. A previous worker can otherwise reserve a type it does not recognize and spend an attempt. For example, a worker from before the managed DNS publication change does not recognize a queued `dns.sync_zone` job.

From the reviewed current release, use the same database and pass the exact reviewed target worker file:

    php bin/worker-queue-compatibility.php /srv/sitecritter/releases/PREVIOUS/bin/worker.php --expect-sha256=APPROVED_SHA256

The inventory uses one database query. It never claims a job, changes attempts
or sends job bodies to the CLI. It includes delayed and exhausted queued work.
Unknown job names remain private. The report identifies the verified target
checksum and gives aggregate counts.

| Exit | What to do |
| --- | --- |
| 0 | No running jobs, unsupported types or unreadable queued documents were observed. Continue the separate handler and release checks below. |
| 2 | Keep workers stopped. Reconcile running jobs, unsupported types and `invalid_queued_payloads` using supported tooling. Repeat the check before restarting. |
| 75 | The observation could not be verified. Check the approved bytes, worker dispatch, database and active states. A checksum mismatch stops before application startup. |

The database checks that each queued document is valid JSON with an object
or array at the top level. A string, number, boolean or null would cost a
worker attempt before dispatch. An unsupported job can also have an unreadable
document, so do not add the counts.

For `service.provision`, `service.suspend` and `service.reactivate`, the same
`invalid_queued_payloads` count includes a missing or unusable `service_id`.
If present, `expected_customer_id` must also be usable. Older jobs may omit
that field. IDs must be positive integers or their exact decimal strings.
An ambiguous value such as a fraction or a string with a numeric prefix
requires review. A job contributes at most once to this count.

The same count covers backup jobs. A queued backup needs a positive
`backup_id`. A restore also needs `backup_restore_id`, and a checked Builder
release repair requires `service_id`. Older metadata restores may omit the
scope and service. Creation and metadata restore jobs must supply a valid
service ID if they include one. An unknown restore scope requires review.
Offsite replication requires `replication_id` even while delivery is disabled.
The daily sweep has no individual backup target.

Check the referenced backup and restore records, scope, destination and
availability of any offsite copy separately. Check service existence, actual ownership, current intent and all other
handler-specific fields separately. The inspection reads no service records
and reports neither identifiers nor job bodies.

A passing result checks only literal dispatch names and the observed queue. It does not confirm payload compatibility, a stable queue after producers restart, process identity, schema rollback safety, or provider state. Check those separately before starting the matching application and worker. Do not delete or reset attempts to make this check pass.
