# Appliance installation and update status

The supported target is a dedicated, brand-new **Ubuntu Server 24.04 LTS** machine booted with systemd, with root/sudo access, an interactive terminal, outbound HTTPS to GitHub and Ubuntu package mirrors, and `bash`, `curl`, `ca-certificates`, `tar`, `util-linux` and coreutils already present. Containers, chroots, shared customer servers, other OS versions and existing unmanaged installations are not supported by this bootstrap. No DNS, TLS, mail delivery, workload isolation or complete recovery acceptance is implied by successful installation.

Use the existing `install/ubuntu-24.04/bootstrap.sh` for fresh installation only. Updates and interrupted migration/activation recovery are deliberately disabled until verified backup and recovery acceptance exists. There is no accepted updater. Choose a reviewed immutable 40-character lowercase commit that contains this installer. In two terminal commands:

```bash
RELEASE='<reviewed-40-character-commit>'; curl --proto '=https' --tlsv1.2 --fail --show-error --location "https://raw.githubusercontent.com/Stage4000/sitecritter/${RELEASE}/install/ubuntu-24.04/bootstrap.sh" -o bootstrap.sh
sudo bash bootstrap.sh --target "$RELEASE"
```

These are operator-run deployment commands, not commands exercised by the source-only test suite. Inspect and trust the chosen commit before running it. If the minimal machine lacks the listed download tools, provision those prerequisites through the OS first; the two-command path assumes them. The application and bootstrap target must be the same reviewed commit. `main` and mutable branch targets are rejected. The installer does not manufacture a release signature or claim that commit pinning is cryptographic publisher authentication.

The interactive prompts collect the application hostname, local database configuration, initial administrator and optional provider settings. Passwords/API secrets use hidden input, never command-line arguments or printed final status. Saved shell configuration is root-owned under `/var/lib/unified-hosting-installer`, its directory is mode 0700, and new files inherit umask 077. Do not put secrets in a shell command/history or enable tracing. The rendered application `.env` remains accessible only to its service account and web group. Saved configuration may resume a fresh attempt before migrations, but an existing current release, shared directory or pending migration marker is rejected before configuration persistence or any application/shared-state mutation.

The supported appliance database is local MariaDB on `127.0.0.1:3306`. Packages and service-account setup retain completion markers, but any attempt that already created shared state needs a reviewed offline recovery procedure before retry; the guard deliberately refuses to overwrite partial or legacy state. Configuration, candidate download, migrations, health check and activation are rerun intentionally. A single `flock` excludes overlapping installer/update executions. A failed candidate directory is retained; inspect and move it aside before retrying the same target. No automatic deletion of an unknown candidate or customer storage occurs.

Managed install/release parents and candidate executable code are root-owned and readable but not writable by the web/worker identity. Only named shared data directories are service-writable. Existing customer file ownership is not recursively rewritten. Existing linked managed directories or writable/non-root parent directories are rejected rather than followed.

Legacy application-owned or group/world-writable managed parents require an offline reviewed ownership repair before this installer accepts an update. Root ownership alone is insufficient for a shell-sourced saved configuration: group/world-writable legacy state/configuration is also rejected before it is sourced. The installer does not silently harden an actively mutable legacy directory tree.

Progress prints the current version, target version and named stage. Another terminal can inspect:

```bash
sudo bash bootstrap.sh --status
sudo php /opt/unified-hosting-platform/current/bin/install-status.php
```

The first command prints the root-private atomic status JSON even when no application release has activated. The second renders a human-readable stage number, versions, completion/failure state and rollback state. Status excludes saved configuration, passwords and raw failing command output. Individual migration results remain visible from the existing migration runner (`Applied migration: filename`, or the failing filename and partial-commit warning).

An existing `current` entry (including a dangling symlink), `shared` directory/entry or migration-pending marker blocks execution before saved configuration is persisted or packages, shared directories, environment, services or database are changed. Acknowledging migration repair does not bypass this guard. Do not remove these markers to force an update. Use a separately reviewed offline backup/recovery procedure; update automation must remain unavailable until that procedure is implemented and accepted.

Before schema work the installer stops Apache, the worker and scheduler. This is an explicit maintenance outage. For a fresh installation, the candidate release is health-checked using the service identity before `current` is switched; then Apache configuration is tested and runtime services start. Shared storage, uploads and environment are reused; customer sites are not replaced by the release payload.

MySQL/MariaDB DDL may partially commit even during a fresh installation. At the migration boundary a root-private pending marker and `manual recovery required` rollback state are persisted. A failed or interrupted migration/activation does not automatically roll back database, shared files, environment or code. The installer will refuse to continue that attempt, even with `--acknowledge-migration-repair`; an operator must use a separately reviewed offline recovery procedure. No backup is automatically created and no rollback is claimed. Do not use this source foundation on a machine containing customer data.

The final screen prints the application URL, administrator email, target version and status command, never the password. It separately warns that live TLS/DNS/mail, tenant isolation and complete recovery need acceptance. The existing HTTP vhost does not establish a valid HTTPS certificate merely because the configured application URL uses `https`.

“Control-plane installation complete” means the application/database/path health checks passed. The hosting runtime adapter remains unavailable by default; hosting provisioning and custom-site lifecycle operations fail closed until a reviewed isolated Linux backend is wired and accepted. There is no installer configuration flag to bypass that boundary. The installed control plane is **not yet a production-ready hosting service**. Parent release coordination must complete runtime/isolation, custom PHP/database/assets/mail recovery and staging acceptance separately.

## Required disposable-machine release acceptance

The [offline upgrade recovery-material tool](offline-upgrade-recovery.md) can now copy and integrity-check an explicitly prepared five-artifact bundle for a disposable rehearsal. It does not capture live data or prove restore safety, and it does not enable updates. Installer status separately names unproven database and code rollback and keeps update automation blocked.

Before declaring the service production ready, use a disposable supported Ubuntu 24.04 host and synthetic accounts only:

1. Verify the two-command install, every progress stage, private file ownership/modes, web/service identity and health check; confirm no secret appears in logs, argv or status. Verify no sample customer is seeded unless requested.
2. Exercise download, render, package and health failures; inspect retained candidates and useful failure status. Kill the installer before and during migrations and activation; verify the pending marker refuses blind resume and that maintenance services do not silently resume against an uncertain schema.
3. Confirm updates, existing current entries and interrupted migrations are rejected before shared-state mutation, including with repair acknowledgement. Before enabling updates in a future release, implement and accept verified pre-change backups and restoration of database, shared state and code, then test updates between reviewed commits. Check concurrent invocations are denied by the lock.
4. Exercise real MariaDB migration failures and backup reconciliation. Prove a reviewed manual recovery procedure for database, shared state and code; do not interpret a release symlink as database rollback.
5. Run ShellCheck and `bash -n` against the bootstrap, the PHP tests/lint/static analysis, and the full platform staging/security/recovery gates. Windows synthetic status tests do not replace these checks.
