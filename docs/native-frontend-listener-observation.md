# Kernel listener ownership for native frontend serving

`frontend_listener_observation.ListenerObservation` supplies the Linux TCP
ownership measurement needed by the dormant v2 serving producer. It is available
through the pinned `frontend_serving_modules` import closure. It does not supply
the complete observer, source lease, accepted profile, serving proof or activation.
The production runtime and producer defaults remain unavailable.

The independently verified process facts and accepted listener list are trusted
constructor/call composition, never request fields. The collector opens one
numeric `/proc/PID` directory, checks start ticks, all four UIDs, network namespace,
executable bytes and NUL-delimited command-line bytes, and brackets the same
identity after collecting socket evidence. It reads kernel socket descriptor
links without opening their targets and correlates their inodes with listening
TCP rows in that process's IPv4/IPv6 network namespace.

Every configured endpoint must be owned by the master and carry its UID. The
entire master-owned TCP listener inventory must match. Additional listeners on
any expected port also refuse, including a foreign `SO_REUSEPORT` listener,
another local address or an IPv6 wildcard. Other daemons on unrelated ports do
not enter the measurement. The second pass includes newly acquired descriptors
so a newly owned unexpected listener cannot hide behind the first descriptor set.
Missing/inaccessible proc data, duplicate socket inodes, identity/descriptor/table
drift, reboot and the exact five-second observation expiry all refuse.

The finite input/size limits are 16 endpoints, 4096 process descriptors, 16384 rows
and 4 MiB per TCP table, 64 MiB executable bytes and 16 KiB command line. Over-limit
hosts fail rather than supply an incomplete inventory. IPv6 table absence is
supported when the kernel has no IPv6 interface; a configured IPv6 endpoint then
cannot be matched. IPv4/IPv6 address words use the Linux kernel's native byte
order, with canonical numeric endpoint names and no DNS lookup.

The `http`/`https` labels come from the separately accepted profile. The full v2
validator still requires both protocols; this primitive can also measure a
denied HTTP-only fixture without claiming a complete serving proof. This scope
does not infer TLS or HTTP behavior from a port number. It also does not establish
Apache config/module identity, worker cohort/drain, legacy cutover or routes.
Those independent measurements remain mandatory under the existing v2 contract.
It cannot prevent a privileged operator changing the host after observation;
accepted root lifecycle leases and the existing short-lived proof are still
required. No shell, service command, socket creation, account/grant, reload,
artifact publication or host mutation is exposed. Direct CLI execution exits 78.

Adding the collector changes the exact native bundle inventory and launcher
digest. Previous native acceptance manifests must not be reused. Installation
and activation require fresh independent acceptance of the complete bundle and
the original disposable Apache/PHP-FPM appliance gates; a collector test does
not authorize them.

## Evidence and remaining work

Run `python3 tests/Integration/FrontendListenerObservationTest.py` as an
unprivileged Linux user. Real owned loopback socket cases check IPv4/IPv6 inode
correlation, extra master listeners and a separate process sharing an expected
port. These use the Python test process, not an accepted Apache/FPM appliance.
The existing real rootless Apache cohort/drain fixture additionally verifies its
master-owned listener set before and after graceful worker replacement. Its two
ports are plain HTTP and do not stand in for TLS or positive serving acceptance.
Explicit fake/parser cases check substitution, process reuse/namespace/UID/exec
and argv changes, partial reads/permissions, mid-pass additions/removal and expiry.
The pinned-loader suite also rejects foreign or changed collector modules before
executing them. Both primary and compatibility CI lanes run these checks.

Next native recovery work must compose the accepted full Apache/FPM profile,
the other actual observation scopes, current primary source/root leases and
protected publication/activation handoff before the original isolated full-site
restore can be accepted. Existing SQL/SQLite and built-in-server MariaDB restore
fixtures remain useful evidence of their own scope. They do not establish this
appliance path or mailbox recovery. Routine customer backups remain Builder-only.

The [TLS collector](native-frontend-tls-observation.md) now composes this kernel
reader before and after its local handshakes. This adds a separate measured scope;
the remaining complete observer and appliance acceptance gates still apply.

Kernel interface references:
[TCP table layout](https://docs.kernel.org/networking/proc_net_tcp.html),
[process start identity](https://man7.org/linux/man-pages/man5/proc_pid_stat.5.html),
[socket descriptor inodes](https://man7.org/linux/man-pages/man5/proc_pid_fd.5.html).
