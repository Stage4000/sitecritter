# Read-only development release audit

The development server has previously retained an earlier artifact/version marker
after its code changed, omitted a packaged document, and kept a worker in an older
release directory. A healthy login page or self-consistent partial inventory did
not detect these mismatches. `bin/dev-release-audit.py` checks the actual release
against an independently chosen immutable commit and verified archive.

Run the auditor and its adjacent artifact verifier from trusted reviewed source,
not from an unverified archive. Obtain the expected commit and archive digest
through the trusted release workflow; this command does not discover/fetch main.
For the managed development layout:

```sh
sudo python3 -I -S -B bin/dev-release-audit.py \
  --root /opt/unified-hosting-platform \
  --commit '<reviewed-40-character-commit>' \
  --archive /absolute/private/release.tar.gz \
  --sha256 '<independently-verified-archive-sha256>'
```

The JSON result uses exit 0 for `verified`, 1 for `inconsistent`, and 2 for
`unverified`. Permission failures, unsupported layout/environment and changing
observations never become a successful verification. The CLI requires actual
worker evidence; it has no skip-worker or fixture mode. Root is normally needed
to observe the separate worker's `/proc` identity/CWD. Record results privately
outside webroots when retaining operational evidence.

The audit reuses the bounded archive snapshot/Git commit/tree/blob proof reader.
It checks the full packaged file inventory, including documents, against proven
bytes rather than trusting the deployment record's inventory. It also checks:

- Current release path, root-owned protected files/directories and core metadata.
- Artifact commit/digest/count, inventory hash, `.release-version` and provenance
  binding. Unrelated historical metadata need not be byte-identical.
- A missing release provenance marker is reported as an inconsistency while
  independent payload and process checks continue; it can never verify a release.
- Exact shared environment/storage/upload symlink destinations, without opening
  or enumerating their private contents.
- The fixed systemd worker's PID/start identity, actual CWD and every backend
  file. An older CWD fails even if its backend bytes happen to match.
- The loaded scheduler timer is active and linked to the fixed oneshot. Its
  effective working directory and script must select this same release (directly
  or through the checked current symlink), and the manager must not need a reload.
  The oneshot must also have a completed, normal exit with status zero. The
  auditor compares its start and exit times on the monotonic clock before and
  after the inventory. It never prints those values or the command line.
- Unchanged source file/directory identities, metadata, current link, scheduler and worker
  across the observation. Reads are descriptor-relative and do not follow payload
  symlinks. Unknown entries and hidden copies are not silently ignored.

Findings use fixed reason codes and proven source paths, with at most 100 detailed
entries; counts include findings omitted from those details. They do not echo exception messages, private config,
payload contents, unknown filenames or arbitrary metadata strings. The report
includes observation timestamps; it is evidence for that interval, not a promise
that the server cannot change afterward.

This tool never changes an application file, database, shared data, metadata,
service, account or security policy. It performs no repair and authorizes no
updater, production deployment or native activation. It supports the managed
development metadata layout only. Existing installer health, fresh-VM/reboot,
native hosting/isolation, provider delivery, recovery and human acceptance remain
separate gates. Its only transient storage is the existing verifier's bounded
private archive snapshot.

`tests/Integration/DevReleaseAuditTest.py` uses owned disposable files and real Git
proof archives with a synthetic worker observation. It covers the observed stale
metadata, missing-file and old-worker regressions, private-content exclusion,
symlink/FIFO/size/ownership failures, malformed metadata, redaction, changing
observations and bounded output. Real development-host execution must be reported
separately from these fixtures.


The running PHP worker must also target the exact worker script under its actual
working directory. A managed current symlink is allowed only when it resolves to
that script. Unexpected arguments block verification and are never reported.

## When a timer is waiting but its service failed

A waiting timer can still have a failed last run. A successful service exit
can also predate the latest trigger. The audit uses the system manager's
monotonic clock for the timer activation, trigger, process start and exit, in
that order. It reads the trigger with `/usr/bin/busctl` to avoid comparing
rounded durations. All four observations must stay stable during inventory.
Keep the previous release available until the evidence is complete.

| Finding | Next step |
| --- | --- |
| `scheduler_run_failed` | Stop the rollout. Review the scheduler service result privately and reconcile any work already queued before deciding on recovery. |
| `scheduler_run_unverified` | The manager has no usable completed run. After a fresh start or while the oneshot is running, wait for a normal completion before repeating the audit. |
| `scheduler_trigger_unverified` | Check local access to the system manager and the timer's last trigger. After a restart, wait for the timer to fire and its service to finish. Review skipped or overlapping runs before repeating the audit. |
| `scheduler_changed` | The observation spanned a transition or lost evidence. Repeat during a stable interval. |
| `scheduler_unavailable` | Confirm the expected loaded units, read access and required manager properties. |

A successful exit describes the last observed process. It does not establish
when the current release first ran, whether the timer launched that process, or
whether workers completed the queued jobs. Keep the separate post-switch
scheduler and job receipts in the rehearsal. The audit never triggers a run.

## Worker compatibility during rollback

Do not use a code-only rollback while a newer producer can still insert work.
Stop producers and workers, verify their actual release identities, and reconcile
running attempts and pending types before authorizing either side to resume.
A worker with the claim fence exits with code 78 if its oldest eligible job
requires a handler absent from its own dispatch. It does not reserve, skip,
retry, or decrement the job. The current installer configures systemd not to
restart the worker repeatedly on this exit. Older workers without the claim
fence and existing installations with an older unit are not retroactively
protected. This gate checks handler names, not compatibility of a changed
payload or database schema. It is not a rollback authorization or a substitute
for deployment and queue reconciliation.
