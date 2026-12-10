# Native control endpoint kernel observation

`native/resolute_endpoint_observation.py` is a read-only source component
for a future protected host observer. The root-only entry reads PID 1's
network namespace and descriptor set twice, exact live Unix and IPv4
listeners, root ownership and mode of the Unix socket path, the kernel's
unprivileged port floor, and the boot-bound elapsed interval. Missing,
duplicate, changed or conflicting same-port listeners fail closed. It
returns hashes and identities, not traffic, config contents, or a native
runtime acceptance file. A tmpfiles-created directory or a stale pathname
left after closing a socket cannot establish listening.

Before accepting evidence, an independent commissioner must still verify
the expected PID 1 executable and argv hashes, effective systemd socket
units, namespace, protected bundle, mandatory runtime policy, and scope.
A PID 1-owned socket alone does not identify which systemd unit owns it.
Nothing imports this observer into the currently installed launcher. It
does not start or stop any host process, open ports, or assert that an
active protected SiteCritter host has been commissioned.
