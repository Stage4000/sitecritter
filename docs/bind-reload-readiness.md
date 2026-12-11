# BIND reload readiness

Before selecting **bind** DNS runtime on a reviewed server, configure the
operator-approved reload command and zone directory. An explicitly empty
`DNS_BIND_RELOAD_COMMAND` is not a publish-only mode; SiteCritter refuses the
request before staging or replacing any zone files. Simulated mode continues
to record settings without writing authoritative zone files.

A successful reload command is a local acknowledgement, not proof that a
nameserver or secondary is answering with the expected records. Before
a cutover, separately verify the records and SOA served by the approved
authorities. No changes to a live daemon are made by the configuration check.
