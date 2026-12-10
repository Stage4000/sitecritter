# Raw-site encrypted capture envelope

`RawSiteBackupEnvelope` joins the separately verified native files-only
and MariaDB receipts for the same customer and service. Its input binding
also names the protected job and attempt. The owning worker must verify
those details independently and supply a dedicated 32-byte key. This
component does not read keys, query authorization, or register a worker.

It verifies both capture digests, binds the two private ciphertexts to
the same random package identity and protected attempt, and uses the
existing authenticated backup encryption. Readback checks an independently
stored envelope digest and the expected identity before returning private
payloads to trusted code. It rejects a mix of parts from separate capture
runs, including runs for the same job and attempt. Nothing is written to
storage or returned from a web or customer endpoint here.

A separate no-overwrite durable store and current-attempt authorization
must exist before recording a raw backup as available. Restore remains a
different privileged workflow: a distinct private target, independently
validated file/import scope, and no replay after an uncertain outcome.
This envelope never executes SQL or touches production backups.
