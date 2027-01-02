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
| 0 | No running work, unsupported types or invalid payloads were detected. Continue the separate handler and release checks below. |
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

Other queued work uses the same count. Review the following before a restart.

| Job | What the query checks |
| --- | --- |
| Form and password recovery delivery | A single positive JSON integer, `intent_id` or `reset_id` respectively. A decimal string or an extra field fails this check. |
| Notifications, mailbox provisioning and site imports | A positive `notification_id`, `mailbox_id` or `import_job_id` respectively. |
| DNS zone publication | Exactly three positive JSON integers for zone, service and domain, plus a nonempty domain name. |
| Delegation and registrar sync | Service and domain IDs, plus the customer binding when supplied for delegation. |
| Registration and renewal | Service, domain name or domain ID, a recognized provider binding and a period of 1 to 10 years if supplied. Historical simulated jobs can omit the provider. NameSilo jobs require the ledger fields, including the renewal name and expiry for renewals. |
| Certificates | Certificate, service and domain IDs. Legacy renewals can omit both service and domain. A saved validity version requires both and must be 64 lowercase hexadecimal characters. |

Sweeps have no individual target. Check the actual service, backup, restore
and delivery records separately. Reconcile ownership, current intent, domain
syntax, expiry, certificate version, provider configuration, registrar ledger
and offsite copies with the reviewed release. The query checks the shape of
the targets and reads no linked records. It reports no identifiers or job bodies.

A passing result checks only literal dispatch names and the observed queue. It does not confirm payload compatibility, a stable queue after producers restart, process identity, schema rollback safety, or provider state. Check those separately before starting the matching application and worker. Do not delete or reset attempts to make this check pass.
