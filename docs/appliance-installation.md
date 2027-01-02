# Advanced Ubuntu 24.04 installation and update status

For the minimal email/password wizard and loopback-only panel, use the
[secure 24.04 quickstart](ubuntu-quickstart.md). Ubuntu26.04 uses the separate
[experimental FPM companion](ubuntu26-companion.md), not this bootstrap.
The commands below are the advanced, configurable 24.04 path.

The supported target is a dedicated, brand-new **Ubuntu Server 24.04 LTS** machine booted with systemd, with root/sudo access, an interactive terminal, outbound HTTPS for the existing configuration lookup and Ubuntu package mirrors, and `bash`, `curl`, `ca-certificates`, `tar`, `util-linux` and coreutils already present. Python 3 and a reviewed local artifact are required before starting. Containers, chroots, shared customer servers, other OS versions and existing unmanaged installations are not supported by this bootstrap. No DNS, TLS, mail delivery, workload isolation or complete recovery acceptance is implied by successful installation.

Use the existing `install/ubuntu-24.04/bootstrap.sh` for fresh installation only. Updates and interrupted migration/activation recovery remain disabled until verified backup and recovery acceptance exists. There is no accepted updater. Choose a reviewed immutable 40-character lowercase commit containing the local-artifact tool.

## Local artifact acquisition and packaging

On a trusted Linux machine with Git, Python 3 and an already authorized checkout, use the reviewed `install/ubuntu-24.04/release-artifact.py` to package a chosen exact commit. This requires no new token, signing key, provider service or public release upload:

```bash
python3 install/ubuntu-24.04/release-artifact.py pack --repository /absolute/trusted/sitecritter --commit '<reviewed-40-character-commit>' --output /absolute/private/sitecritter.tar.gz
```

The output reports the commit and archive SHA-256. Record both through a trusted channel. Packaging reads Git objects, not working-tree files: dirty edits, untracked files, runtime storage, uploads, backups, known secret/key paths and unrelated roots are excluded. It includes only selected tracked application, migration, installer and documentation paths. Review tracked source for embedded credentials before packaging; path exclusions are not a content secret scanner. Local artifacts contain private source; keep them private and do not upload them to public release hosting.

Acquire/copy the archive and the reviewed `bootstrap.sh` plus `release-artifact.py` from that same exact commit through an existing authorized channel. Keep the two scripts beside each other. Acquisition and transfer are separate prerequisites, not hidden steps in the two-command installer claim. Never execute a verifier taken from an unverified archive. A trusted verifier can extract a verified archive into a new private directory if needed. The archive needs no Git checkout on the target machine.

## Two commands after acquisition

With the trusted scripts in the current directory and the archive already on the target machine:

```bash
RELEASE='<reviewed-40-character-commit>'; SHA256='<independently-expected-64-character-sha256>'; python3 ./release-artifact.py verify --archive /absolute/private/sitecritter.tar.gz --commit "$RELEASE" --sha256 "$SHA256" --check-installer-scripts
sudo bash ./bootstrap.sh --target "$RELEASE" --archive /absolute/private/sitecritter.tar.gz --sha256 "$SHA256"
```

The first command is unprivileged verification. The second is an operator-run privileged installation, **not exercised by component CI**. The bootstrap rechecks the local artifact before installer-state/package changes and again when extracting the candidate, including byte equality of its bootstrap/verifier pair against that commit. Local payload delivery makes no GitHub request and does not use a token. This is offline **release delivery**, not an air-gapped installer: existing configuration lookup, package installation and all native host requirements remain. Fresh-machine and reboot acceptance are still outstanding.

The expected commit must come from reviewed trusted source. The SHA-256 must be independently expected, not accepted solely from an untrusted neighboring checksum file. Verification hashes a bounded private snapshot, checks Git commit/tree object proofs and each included blob, enforces the payload selection, and rejects unexpected paths, duplicates, traversal, links, special files, damaged proofs and noncanonical archive metadata. Extraction creates only regular files in a new directory under a canonical caller-owned parent that is not group/world writable; existing destinations are refused. Exactly one gzip member and canonical regular-file USTAR entries are accepted. Archive proof metadata contains tracked tree names/hashes, not excluded file contents. SHA-1 Git identity plus the independently trusted archive SHA-256 binds bytes to the chosen commit; this does not manufacture a publisher signature or authenticate the human who selected that commit. Packaging is deterministic for the same commit, policy and Python/zlib implementation; CI checks repeat-byte equality. Limits: 64 MiB compressed, 128 MiB included payload/proof, 16 MiB per source file, 8 MiB manifest, 20,000 paths and tree depth 32. Larger releases require a separately reviewed policy change.

Remote-only bootstrap has been retired for fresh installs: the secure helper/catalog payload must be verified before host changes. A reviewed local archive and independent SHA256 are mandatory. Mutable targets remain rejected.

The interactive prompts collect the application hostname, local database configuration, initial administrator and optional provider settings. The administrator password is hidden, confirmed and immediately hashed via stdin; no account password is saved/exported/rendered. Other provider/database secrets still use protected configuration and are not covered by that account-password guarantee. Saved shell configuration is root-owned under `/var/lib/unified-hosting-installer`, its directory is mode 0700, and new files inherit umask 077. Do not put secrets in a shell command/history or enable tracing. The rendered application `.env` remains accessible only to its service account and web group. Saved configuration may resume a fresh attempt before migrations, but an existing current release, shared directory or pending migration marker is rejected before configuration persistence or any application/shared-state mutation.

The supported appliance database is local MariaDB on `127.0.0.1:3306`. Packages and service-account setup retain completion markers, but any attempt that already created shared state needs a reviewed offline recovery procedure before retry; the guard deliberately refuses to overwrite partial or legacy state. Configuration, candidate download, migrations, health check and activation are rerun intentionally. A single `flock` excludes overlapping installer/update executions. A failed candidate directory is retained; inspect and move it aside before retrying the same target. No automatic deletion of an unknown candidate or customer storage occurs.

Managed install/release parents and candidate executable code are root-owned and readable but not writable by the web/worker identity. Only named shared data directories are service-writable. Existing customer file ownership is not recursively rewritten. Existing linked managed directories or writable/non-root parent directories are rejected rather than followed.

Legacy application-owned or group/world-writable managed parents require an offline reviewed ownership repair before this installer accepts an update. Root ownership alone is insufficient for a shell-sourced saved configuration: group/world-writable legacy state/configuration is also rejected before it is sourced. The installer does not silently harden an actively mutable legacy directory tree.

Progress prints the current version, target version and named stage. Another terminal can inspect:

```bash
sudo bash bootstrap.sh --status
sudo php /opt/unified-hosting-platform/current/bin/install-status.php
```

The first command prints the root-private atomic status JSON even when no application release has activated. The second renders a human-readable stage number, versions, completion/failure state and rollback state. Status excludes saved configuration, passwords and raw failing command output. The candidate health check separately requires a readable ledger with a receipt for every packaged SQL migration. It does not apply or repair migrations, and receipts do not prove that tables were not changed afterward. Individual migration results remain visible from the existing migration runner (`Applied migration: filename`, or the failing filename and partial-commit warning).

An existing `current` entry (including a dangling symlink), `shared` directory/entry or migration-pending marker blocks execution before saved configuration is persisted or packages, shared directories, environment, services or database are changed. Acknowledging migration repair does not bypass this guard. Do not remove these markers to force an update. Use a separately reviewed offline backup/recovery procedure; update automation must remain unavailable until that procedure is implemented and accepted.

Before schema work the installer stops Apache, the worker and scheduler. This is an explicit maintenance outage. For a fresh installation, the candidate release is health-checked using the service identity before `current` is switched; then Apache configuration is tested and runtime services start. Shared storage, uploads and environment are reused; customer sites are not replaced by the release payload.

MySQL/MariaDB DDL may partially commit even during a fresh installation. Before database and account setup, the installer persists the exact target in the root-private `migration-pending` marker and records `manual recovery required`. The installer-owned systemd startup gate keeps Apache, the worker and the scheduler stopped until candidate health checks pass. It allows the live installer to activate those units and closes if the installer exits before accepting the release. Later starts and reboots require the root-private `runtime-accepted` receipt, promoted atomically from the pending marker after acceptance. A failed or interrupted database setup, migration or activation requires separately reviewed offline recovery of the database, shared files, environment and code. The installer refuses to continue that attempt, including with `--acknowledge-migration-repair`. Use a disposable machine with synthetic data to rehearse recovery.

The final screen prints the application URL, administrator email, target version and status command, never the password. It separately warns that live TLS/DNS/mail, tenant isolation and complete recovery need acceptance. The existing HTTP vhost does not establish a valid HTTPS certificate merely because the configured application URL uses `https`.

“Control-plane installation complete” means the application/database/path health checks passed. The hosting runtime adapter remains unavailable by default; hosting provisioning and custom-site lifecycle operations fail closed until a reviewed isolated Linux backend is wired and accepted. There is no installer configuration flag to bypass that boundary. The installed control plane is **not yet a production-ready hosting service**. Parent release coordination must complete runtime/isolation, custom PHP/database/assets/mail recovery and staging acceptance separately.

## Required disposable-machine release acceptance

The [offline upgrade recovery-material tool](offline-upgrade-recovery.md) can now copy and integrity-check an explicitly prepared five-artifact bundle for a disposable rehearsal. It does not capture live data or prove restore safety, and it does not enable updates. Installer status separately names unproven database and code rollback and keeps update automation blocked.

Before declaring the service production ready, use a disposable supported Ubuntu 24.04 host and synthetic accounts only:

1. Verify the two-command install, every progress stage, private file ownership/modes, web/service identity and health check; confirm no secret appears in logs, argv or status. Verify no sample customer or default-password account is seeded.
2. Exercise download, render, package and health failures and inspect retained candidates and failure status. Interrupt database setup, migrations and activation. Verify that the exact pending target remains, the installer refuses to resume and the application services stay stopped across reboot.
3. Confirm updates, existing current entries and interrupted migrations are rejected before shared-state mutation, including with repair acknowledgement. Before enabling updates in a future release, implement and accept verified pre-change backups and restoration of database, shared state and code, then test updates between reviewed commits. Check concurrent invocations are denied by the lock.
4. Exercise real MariaDB migration failures and backup reconciliation. Prove a reviewed manual recovery procedure for database, shared state and code; do not interpret a release symlink as database rollback.
5. Run ShellCheck and `bash -n` against the bootstrap, the PHP tests/lint/static analysis, and the full platform staging/security/recovery gates. Windows synthetic status tests do not replace these checks.

The artifact format follows the primary [Git object documentation](https://git-scm.com/book/en/v2/Git-Internals-Git-Objects), [Git local-object/protocol controls](https://git-scm.com/docs/git), and Python [zlib stream bounds](https://docs.python.org/3/library/zlib.html), [gzip](https://docs.python.org/3/library/gzip.html) / [USTAR metadata](https://docs.python.org/3/library/tarfile.html) references. Packaging disables lazy fetch and all Git transport protocols for its child reads; missing local objects are an error, not a request to acquire source.

### Shared directory access

Run the health check as the application service account. A privileged shell
can mask an access failure. Both installation and rollback checks require
write and search permissions on storage, sites, mail, backups, imports and
uploads. On Linux a writable directory without search permission still
prevents the application from creating an entry.

If a directory fails, keep services stopped. Check the selected mount and
shared link, directory ownership and effective access for the service account.
Compare with the reviewed installation layout before restoring permissions.
Avoid recursive permission changes. Rerun the check as the same account.
The check creates no test files. Free space, quotas and a real write and
restore on a disposable host still need separate verification.

### Migration receipts and code rollback

Before restarting application services, the installer health check compares
the release's migration filenames and the database's saved receipts in both
directions. Missing receipts block an incomplete upgrade. Receipts outside
the candidate release also block a code-only rollback or the wrong database
connection. For rollback, do not run the old candidate's checker. From a trusted
release with the new check, use its existing private configuration to target the
quiesced database, and point it at the verified rollback artifact's migration
directory explicitly:

    php bin/install-healthcheck.php --candidate-migrations=/absolute/path/to/verified/rollback/migrations

Only the migration inventory is taken from the candidate; no candidate PHP
or SQL is executed. The storage and environment checks still refer to the
trusted release. This is separate from queued-job and process readiness.
The report shows counts, not filenames or database details.
Never delete a receipt to clear the check. Select the matching release and
database or follow a reviewed recovery plan. A matching ledger is not proof
that the schema is intact or that a DDL statement succeeded after a partial
migration; inspect partial failures before retrying.
