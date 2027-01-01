# Offline private file-tree capture and restore

The existing recovery CLI now has an executable file-only path. It captures regular files and directories into a new private structured artifact, then restores verified bytes into a **new** private directory. No tar extraction, SQL execution, application bootstrap, service action or release activation occurs.

With a quiesced source tree under trusted operator ownership:

```text
php bin/install-recovery.php capture-tree SOURCE NEW_ARCHIVE
php bin/install-recovery.php verify-tree ARCHIVE TRUSTED_MANIFEST_SHA256
php bin/install-recovery.php restore-tree ARCHIVE TRUSTED_MANIFEST_SHA256 NEW_DESTINATION
```

Save the manifest SHA256 from capture in a separately trusted operator record. Do not take the expected digest from an untrusted artifact at restore time. The digest identifies the exact inventory; it is not publisher authentication, encryption, or proof of a consistent live backup. The older five-artifact upgrade bundle and its pinned commit checks remain separate and unchanged. Opaque legacy tar files cannot be passed to this structured tree restore path.

Use verify-tree to check a stored copy without allocating a restore destination.
It applies the same inventory, private permissions and per-file SHA256 checks as
restore preflight. Success reports archive integrity, not restored files or a
validated application; failure exits nonzero without exposing paths or contents.
Keep the archive offline and unchanged while verifying it.

## Plan destination space before writing

Use the same new destination path and reserve in both the plan and the copy.
The optional `--keep-free-bytes=N` takes a nonnegative whole number in bytes.
Choose N from the measured operating reserve and other concurrent work on
that filesystem, including logs, mail, backups and retained rollback data.
Omitting the option adds zero extra reserve.

```text
php bin/install-recovery.php plan-capture-tree SOURCE NEW_ARCHIVE --keep-free-bytes=N
php bin/install-recovery.php capture-tree SOURCE NEW_ARCHIVE --keep-free-bytes=N

php bin/install-recovery.php plan-restore-tree ARCHIVE TRUSTED_MANIFEST_SHA256 NEW_DESTINATION --keep-free-bytes=N
php bin/install-recovery.php restore-tree ARCHIVE TRUSTED_MANIFEST_SHA256 NEW_DESTINATION --keep-free-bytes=N
```

Planning reads the source or fully verifies the pinned archive. It creates
nothing and issues no receipt. The JSON report omits names and contents.
Exit 0 means the byte budget fits at observation time. Exit 2 reports
`insufficient_space` and `shortfall_bytes`. Exit 1 signals an invalid
request or unverifiable input or destination.

Each copy repeats the check against the destination parent before creating
anything. The budget includes the file bytes, the exact serialized manifest
for capture, a 1 MiB metadata allowance, 4 KiB per new filesystem entry for
allocation overhead and the requested reserve. Capture stores directories in
the manifest. Restore recreates them. Check `new_entries` against available
inodes separately. Existing files on that volume already reduce the measured
free space.

These are planning allowances. Filesystem allocation, quotas and concurrent
writes can change the outcome. Keep the source quiesced. If a copy refuses
to start, check the plan again or select another private destination.
If a write fails after it starts, retain the partial output and use a new path.
The existing `verify-tree` still needs no destination.

## Integrity and restore limits

The artifact stores a bounded inventory and numbered file blobs. Restore validates paths, hierarchy, inventory and every blob digest before creating the destination. Paths must use the supported portable ASCII subset. Case aliases, reserved device names, trailing dots/spaces, links, hard links, special files, traversal and overlaps are refused. Literal Maildir names containing colons are rejected; this does not establish full Maildir recovery. Limits are 10,000 entries, 512 MiB of file bytes and 32 path levels; the library permits lower bounds. Resource limits fail closed rather than silently skipping data. Capture assumes writers are stopped; per-file consistency checks cannot prove a coordinated snapshot across applications, database and mail.

Existing archives and restore destinations are never overwritten, merged or adopted. An interrupted copy may leave a private partial directory for inspection; retry with a fresh destination. No automatic cleanup deletes recovery evidence. Success is reported only after the accepted inventory is reconstructed and files are synced. On supported Unix filesystems, directory entries are also synced before returning a receipt; Windows rehearsals do not verify directory durability. Capture publishes the manifest only after its bytes are synced. A visible manifest from a failed command is not an accepted receipt. Standard error deliberately omits filenames, file contents and underlying I/O exception details.

Restored directories/files use private Unix recovery permissions on supported hosts. Windows portable tests do not establish ACL privacy. Original ownership, executable bits, ACLs, extended attributes, sparse layout, filesystem links and host service configuration are not activated or recreated. A synthetic PHP file, asset, mail message or environment file can be byte-restored without proving that its application/mail service runs. Operators must inspect and move accepted recovery material through a separately reviewed staging procedure; do not point a web/mail service at the private recovery destination automatically.

This is a file reconstruction capability, not complete recovery or rollback. Database capture/restore, coordinated quiescence, provider/runtime state, actual service startup, tenant isolation and disposable Ubuntu installation/interruption acceptance remain release gates. Installer updates stay disabled and the default production runtime remains unavailable.
