# Prospective Ubuntu 26.04 commissioning readback

This comparison is an offline contract for a future independently protected
observer, not an installed launcher, an acceptance producer or proof of a
running SiteCritter service. Neither document goes in the server's native
acceptance location. Do not build the operator plan from the measured input.

Reference implementation: `native/resolute_commissioning_readback.py`. The
two bounded JSON documents tie a planned exact config, code bundle, distro
dependencies, installed units and scoped database-config hashes to the
measured host. Also pin role/group identities, all three scoped runtime
profiles and the initial boot ID independently. The observation references
the exact plan bytes by SHA-256 and identifies a different boot on that host.
Do not record database configuration contents or output any secrets.

Measure actual listeners from independent systemd and kernel evidence, not
directory presence, config text, or a tenant response. The comparison
includes the fixed root-owned Unix control listener with its group and mode;
the private admission listener must bind only to the named IPv4 loopback
address and protected port, with the expected socket unit. A stock boot can
create runtime directories without binding either listener. The exact
port-floor observation is required even with correct loopback binding.

Success returns no acceptance token or file. This contract does not gather
the input or prove its provenance, listener process ownership, current routing
generation, PHP-FPM isolation, database authorization or end-to-end restore.
Keep the current launcher fail-closed until those independent gates are met.
Run its source contract tests with
`python3 -B tests/Integration/ResoluteCommissioningReadbackTest.py -v`.
