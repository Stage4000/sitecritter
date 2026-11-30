# Disposable Blog artifact staging acceptance

`tests/Support/BlogArtifactFixtureWriter.php` is deliberately test support, not a
production output adapter. It creates its own random private temporary root and
never accepts a hosting destination. It validates the immutable artifact's fixed
paths, file count (1–101), per-file cap (512 KiB), total byte cap (6 MiB), sorted file manifest and canonical binding metadata,
per-file SHA-256/size and manifest-derived release ID before creating output. The
metadata files section must equal the verified file manifest; metadata provenance
and media-byte attestation remain caller responsibilities.

Only index.html and lowercase ASCII slug/index.html are supported. Exclusive
creation refuses existing releases and symlinks. Writes must report every byte,
flush and close successfully, then pass independent read-back size/hash checks.
Fault fixtures exercise partial/false/throwing writes and a lying byte count.
Failure removes only the newly owned release directory; prior releases remain
unchanged. Cleanup refuses unexpected directories or replaced roots rather than
recursively following arbitrary paths.

These checks assume a private disposable root with no concurrent filesystem
attacker. PHP pathname checks do not provide a dirfd/no-follow race-free boundary.
This is NOT proof of production symlink-race safety, filesystem crash durability,
atomic multi-file activation or rollback of a public website. No capability flag,
Publish button, public metadata or hosting adapter is enabled by this increment.
A production activation boundary remains a separately reviewed prerequisite.
