# Review a detached offsite copy

On an approved isolated pilot, an operator can check already retrieved
ciphertext against the exact saved transfer receipt without using a decryption
key or contacting storage. This is a byte comparison, not permission to
retrieve a production backup or a successful restore. A verified copy does
not change the receipt's status; a copy marked **Needs review** still needs
operator reconciliation.

## Encrypted envelope format

The existing uploader writes a version 1 AES-256-GCM envelope. Unlocking an
envelope requires the exact version and algorithm, the expected backup context,
a 12-byte IV and the complete 16-byte authentication tag. Fields use canonical
base64. Uploads already use this format; validating it does not change the
encryption key, rewrite saved copies, or enable any decrypt/restore command.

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
file, length mismatch and same-length checksum mismatch. It checks the exact
saved receipt again after a byte match; a replaced or revoked receipt reports
`receipt_changed`, not verified. A database transaction that could retain an
old snapshot is not accepted. If the staged file is moved, replaced or changed
while the receipt is refreshed, the checker reports `unreadable_copy`, not
verified. The checker reads at most
64 MiB plus one byte, reports only the result and replication number, and
does not upload, download, decrypt, restore, retry or record changes.

## Optional remote read-back

The separate operator CLI can check one encrypted object on the existing pinned
SFTP server without downloading a file to disk. It reads through a bounded
hashing stream, compares the saved byte count and SHA-256, and reports only the
result and replication reference. It does not decrypt, restore, upload, change a
receipt, or retry a transfer. Keep the feature disabled by default.

Supply a dedicated local SELECT-only account through the same verification DSN
variables described above. Configure the normal offsite SFTP host, port, user,
password, one verified known-hosts entry and remote base path in the private
operator environment. Use an SFTP account with read-only remote access where
available. The saved path must be within that configured base and correspond
exactly to the three receipt references. Do not point the tool at another
storage endpoint or paste credentials into a command line.

To explicitly allow one operator check in that environment:

    SITECRITTER_PRIVATE_OFFSITE_REMOTE_VERIFY=1 php bin/offsite-backup-remote-verify.php SERVICE_ID BACKUP_ID REPLICATION_ID

A match proves only that the encrypted bytes read back match the saved receipt.
Before reporting a match, the operator tool reads the exact receipt again. If
it was replaced, withdrawn, or is no longer eligible, the result is
`receipt_changed`; review the current receipt before checking again. No
database lock is held during the remote transfer and the tool does not retry.
A match does not establish a restore, ongoing remote availability, or a
recovery time. An unverified result leaves the saved receipt and provider untouched.

## Require read-back before a new upload is marked complete

For an approved offsite environment, the deployment operator can opt in by
setting `BACKUP_OFFSITE_REQUIRE_READBACK=1` in addition to the existing
offsite settings. It is off by default and never enables offsite by itself.
The pinned SFTP account must have permission to read its newly written object.
The worker compares the bounded encrypted stream with the exact receipt
before marking the copy complete. A missing, mismatched or unacknowledged
read leaves **Needs review** with that receipt intact and does not upload
again. Existing copies and the operator read-only commands are unchanged.
A match is not a restore or evidence that the object will remain available.
