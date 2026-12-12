# BIND reload readiness

Before selecting **bind** DNS runtime on a reviewed server, configure the
zone directory and set `DNS_BIND_RELOAD_COMMAND="rndc reload"` to use the
system BIND client. The executable is pinned to `/usr/sbin/rndc` and
runs directly, without a shell or a PATH search. You can append the zone name
only when it matches the zone being published. Zone-specific reloads also
require `/usr/bin/python3` and the release's `bin/bind-reload-zone.py`.
SiteCritter passes the zone name to that helper on standard input, not as
part of the process launch command. Custom commands, options,
wrappers, and additional shell operations are not supported. If an existing
deployment uses them, review its local rndc configuration and confirm the
standard invocation works on that server before updating. An explicitly empty
`DNS_BIND_RELOAD_COMMAND` is not a publish-only mode; SiteCritter refuses the
request before staging or replacing any zone files. Simulated mode continues
to record settings without writing authoritative zone files.

A successful reload command is a local acknowledgement, not proof that a
nameserver or secondary is answering with the expected records. Before
a cutover, separately verify the records and SOA served by the approved
authorities. No changes to a live daemon are made by the configuration check.
