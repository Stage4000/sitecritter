# Private raw-site restore review

The private review CLI fingerprints one prepared raw backup and a separate
destination on the same customer account. It does not open the archive,
connect to a database, create a job, or authorize any restore.

Use only independently verified inventory: the exact committed backup ledger
receipt SHA-256, the backup customer/service/job/attempt and the current
destination authority digest. Never derive authority from archived data; the
destination digest must come from the protected runtime inventory, not the
service name or an HTTP request. A restore worker must re-observe those exact
bindings and compare with the review recorded for the specific restore request.

The operator-only CLI is off by default. With
SITECRITTER_PRIVATE_RAW_RESTORE_REVIEW=1, it accepts a compact JSON object
on standard input, without duplicate keys:

    {"backup":{"customer_id":1,"service_id":10,"job_id":31,"attempt_id":41},"backup_receipt_sha256":"<64 lowercase hex>","destination":{"customer_id":1,"service_id":20,"authority_sha256":"<64 lowercase hex>"},"restore_request_id":51}

Identifiers are positive integers. The digest covers the complete choice,
including the destination's current authority. A changed digest means a new
review is required; a matching digest is not a signature, authorization, or
proof of a fresh destination. The output always has restore_authorized=false.

Before any effects, a future worker still has to verify operator approval,
current ownership and job/attempt authority; secure the exact destination,
prove it has no data, hold serving and writes, verify the encrypted artifact,
and record an interruption-safe attempt. No live routing, DNS, billing or
production recovery is changed by this component.
