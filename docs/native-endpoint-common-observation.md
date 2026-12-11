# Common observation of the native control endpoints

`native/resolute_endpoint_bracket.py` joins a protected kernel endpoint reader
with a protected effective-unit reader and an independently pinned plan. It
does not open listeners, run systemd, write a commissioning receipt or grant
serving authority. Do not use it on data from a tenant or HTTP response.

The read order is kernel, units, kernel, units, kernel. One short boot-clock
interval must contain the entire sequence. All three kernel samples must agree
on PID 1 identity, network namespace, listener inodes, ownership and the port
floor. Both unit scopes must agree with their independent binary and fragment
pins and require the exact protected Unix and loopback socket definitions,
without an effective override. A changing sample or stale/out-of-order timestamp
means the measurements cannot be joined.

This is an input check for future commissioning, not proof of installed
configuration, public routing, tenant isolation, billing or availability.
