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

### Include the web request in a switch or rollback check

For web evidence, add `--web-request` to the command above. The command
waits for a single code on standard input. Run it from a private terminal,
then paste the code and press Enter. Keep codes out of command arguments,
shell history and shared logs.

1. Sign in directly to the protected development panel as the platform owner
   or an active full-panel delegate with the administrator role. Open
   **Admin → Recent operator alerts → Open the alert queue**.
2. Reload the queue after the switch. Expand **Check the web release** and
   copy the **Web request code**. With JavaScript off, focus the read-only
   field, select all and copy. Finish the audit within five minutes.
3. Require exit 0, `status` equal to `verified`, `checks.web_request` true
   and `observations.web_request` equal to `matched`. Record the request UTC
   time alongside the audited commit, checksum and separate recovery evidence.
   Repeat from a fresh page after a rollback. Without the flag, the audit says
   `not_requested` and supplies no evidence about web traffic.

| Finding | Action |
| --- | --- |
| `web_request_invalid` or `web_request_expired` | Check the clock, reload and copy one complete code. |
| `web_request_unavailable` or no code | Hold. Confirm the reviewed build includes the check and the panel uses the exact development URL. Keep private access in place. |
| `web_request_mismatch` | Stop. Check the selected web root, PHP pool and immutable release directory against the audited selection. Reconcile before resuming. |

The code binds the request time to a digest of the PHP release path and the
device and inode numbers of five included scripts. The auditor compares
those identities with entries read during its verified inventory. No path,
revision or user ID appears in the code. The comparison requires a common
filesystem view and immutable releases. It catches a different release
directory even when its contents match. It does not authenticate the sender,
prove cached bytecode freshness, establish routing for other requests or
authorize a rollout. Use an independently trusted operator session and tool.
An older release without this check needs separate web evidence.

### Interpret the audit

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
  This does not prove that a timer invocation or scheduled job succeeded.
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
