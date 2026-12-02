# Legacy Apache retirement measurement

`frontend_cutover_observation.CutoverObservation` supplies the finite `cutover`
scope of the dormant v2 serving contract. It captures actual legacy process and
TCP listener/connection identities before cutover, then measures their retirement. It does
not stop, mask, reload, install or activate anything. The ordinary dev Apache
service and control-plane installer remain unchanged.

The [frontend contract](apache-frontend-contract.md) requires `apache2.service`
to be fully drained and prevented from competing with the separately accepted
native profile. An empty caller-provided list or a successful stop command
cannot establish that state.

## Capture and retirement

A trusted root caller supplies independently selected legacy process identities
and accepted endpoint labels. Capture requires the loaded, active distribution
unit, no queued job, trigger, drop-in or daemon-reload drift, and exact
`/system.slice/apache2.service` cgroup membership. It compares PID/start identity,
UIDs, executable/argv digests and network namespace and takes two matching
descriptor/TCP inventories. Missing, extra, shared-port, foreign-UID and changing
listeners refuse. The immutable in-process capability retains actual listener and connected TCP socket
inodes. Its seal binds the captured fields; a bare constructor or changed copy
cannot substitute an empty history. No JSON loader, durable history importer or
default approval is supplied. Full source/bootstrap must independently approve
the complete legacy inventory and retain the capability under its root lease.
The future held-cutover source must quiesce legacy ingress before capture and
prevent untracked new accepts or out-of-group FD handoffs until retirement. This
component observes captured resources; it cannot establish that operational hold.

Retirement requires fresh bracketed evidence:

- Persistent `masked` unit state, inactive/dead service, no main PID, cgroup,
  queued job, trigger, drop-in or pending daemon reload. The fragment must be
  `/etc/systemd/system/apache2.service`: a root-owned symlink to the actual
  `/dev/null` character device. Systemd reports the mask path, not its target.
  Disabled and runtime-only masks refuse. The approved bounded executor permits
  one fixed `systemctl show` operation; no service-control command is allowed.
- An absent final service cgroup directory, or empty `cgroup.procs` with
  `cgroup.events` reporting `populated 0` and `frozen 0`. Recursive population
  prevents an empty direct PID file hiding a live descendant. Ancestor absence,
  missing/inaccessible files, partial records, writable files and substitute
  mounts refuse. The fixed hierarchy must be cgroup v2.
- No live captured PID/start pair. PID reuse with a different start identity is
  distinct; zombies cannot execute or retain descriptors. Unknown/inaccessible
  status never counts as absence.
- No captured TCP inode in the accepted public network namespace, including
  an established connection FD or listener inherited or transferred to another process. Rebinding with a new socket
  is distinct. The separately measured current process anchors the namespace
  before/after both passes; process or namespace drift refuses.

Unit/cgroup reads and old-process checks bracket both TCP passes. Reboot, future
captures, clock reversal and exact five-second expiry refuse. The result must
still match the accepted manifest's `legacy_cutover_sha256`. Protocol names are
profile labels, not HTTP/TLS probes. This component supports the contract's single
public network namespace; other or unavailable namespaces refuse. It cannot
discover every unmanaged server or stop privileged changes afterward. Complete
source inventory, root leases and all other v2 scopes remain mandatory.

Systemd masking prevents start operations; the kernel's `populated` state includes
descendants. See [systemctl states](https://www.freedesktop.org/software/systemd/man/latest/systemctl.html)
and [cgroup-v2 populated notifications](https://docs.kernel.org/admin-guide/cgroup-v2.html#un-populated-notification).

## Evidence and remaining gates

Run `python3 tests/Integration/FrontendCutoverObservationTest.py` as an ordinary
Linux user. The 30 cases include five actual owned-process/socket tests: a live
old process refuses, real exit/socket closure permits this finite scope, a
transferred listening or connected FD still refuses, and a rebound endpoint uses a distinct
socket. They use unprivileged Python children and ephemeral loopback ports.
Systemd/cgroup inputs are explicit fakes, not Apache/systemd/appliance acceptance.
Other cases cover seals, unit/recursive-group state, PID reuse, permission and
partial-record failures, mount/file substitution, races, boot/clock and defaults.
Pinned loading rejects missing, changed or foreign collector source before
execution. Both primary and compatibility workflows run the suite.

The exact native bundle inventory and launcher digest change; old acceptance
manifests cannot authorize it. No service, configuration, cgroup, listener,
credential, application runtime or production gate is modified here. Complete
routing observation, source/profile composition, root/primary leases, protected
publication/activation and authorized fresh-host, reboot, isolation and
separate-target recovery acceptance remain open.
