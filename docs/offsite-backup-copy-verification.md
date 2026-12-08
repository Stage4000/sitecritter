# Review a detached offsite copy

On an approved isolated pilot, an operator can check already retrieved
ciphertext against the exact saved transfer receipt without using a decryption
key or contacting storage. This is a byte comparison, not permission to
retrieve a production backup or a successful restore. A verified copy does
not change the receipt's status; a copy marked **Needs review** still needs
operator reconciliation.

Keep `SITECRITTER_PRIVATE_OFFSITE_COPY_VERIFY` off by default. For a disposable
fixture, use a local MariaDB Unix socket and a dedicated account with
`SELECT` only on `backups` and `backup_offsite_replications`. Set
`SITECRITTER_OFFSITE_VERIFY_DSN`, `SITECRITTER_OFFSITE_VERIFY_DB_USER`, and
`SITECRITTER_OFFSITE_VERIFY_DB_PASSWORD` in the environment. Set
`SITECRITTER_OFFSITE_VERIFY_STAGING` to an absolute private directory outside
the web root; only the operator should be able to change files there. Supply
the exact service, backup and replication numbers. Stage the already retrieved
file with the saved basename, for example `backup-5-replication-8.enc.json`.

`php bin/offsite-backup-copy-verify.php 1 5 8`

The checker rejects an absent or incomplete receipt, missing file, nonregular
file, length mismatch and same-length checksum mismatch. It reads at most
64 MiB plus one byte, reports only the result and replication number, and
does not upload, download, decrypt, restore, retry or record changes.
