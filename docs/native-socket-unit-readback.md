# Native socket unit readback

The root-only `observe_native_socket_units` function in
`native/resolute_socket_unit_observation.py` checks the manager's effective
state for the fixed native control and admission socket units. The protected
caller must independently supply three exact SHA-256 pins: the canonical
`/usr/bin/systemctl` binary and both canonical `/etc/systemd/system` socket
fragments. It is not valid to use freshly measured hashes as self-approval.

The helper only runs bounded `systemctl show` queries for the two fixed units.
It rejects noncanonical fragments, aliases, drop-ins, pending reloads, transient
units, different socket addresses or activation targets, non-listening states
and changes across its short boot-clock window. It does not connect to the
sockets, alter systemd, validate tenant traffic, emit an acceptance file, or
import into today's native launcher.

This evidence is one scope. Separately measure actual kernel listener
descriptors and process/boot identity, join both scopes within the same boot
and accepted observation window, and require the remaining runtime and
protected tenant gates. This module alone does not attribute a kernel inode
to a unit or commission a host.

Local contract tests: `python3 -B tests/Integration/ResoluteSocketUnitObservationTest.py`.
