# Isolated tenant MariaDB socket relay

The native source can render one fixed systemd socket and relay pair for an
already prepared FPM target. SiteCritter's normal installer and native runtime
do not stage or start these units. An operator staging them must first establish
the prepared service and customer binding and validate the local identities,
directories and dedicated data backend. The source entry performs a host
transport check separately from rendering. It does not create a database user
or publish an accepted native manifest.

Each listener is under the prepared jail at
`/var/lib/sitecritter/tenants/service-ID/run/sitecritter-sql/mariadb.sock`. The
`run` and `sitecritter-sql` directories have root ownership and mode 0711.
The socket is available inside the jail at `/run/sitecritter-sql/mariadb.sock`.
The listener is root-owned, with mode 0660 and the tenant's exclusive GID.
Root ownership prevents tenant processes from broadening its permissions.
The relay runs under the tenant UID/GID, uses a fixed backend, and opens only
Unix sockets. The systemd socket unit retains the tenant path while the backend
process restarts. The GID is reserved for this tenant. Staging checks reject
other primary or supplementary members and group aliases. A privileged account
change can grant another process access later, and existing processes retain
their group credentials until they exit. Keep membership exclusive and stop the
listener before reconciling host account or group changes.

The backend uses a separate instance of MariaDB that listens only on
`/run/sitecritter-tenant-mariadb/mariadb.sock` under
`sitecritter-tenant-db`. The control-plane socket remains outside the tenant
jail and is never a relay target. The transport check reads the actual listener
peer credentials and checks local ownership and inode stability. The relay
opens a fresh backend connection for each accepted client. An established
session can fail during restart and new sessions connect once MariaDB returns.

systemd's relay does not carry the original peer credential through to MariaDB.
MariaDB sees the relay UID, which equals the tenant account's UID. Each
prepared account `scsite_ID` therefore needs its own
`'scsite_ID'@'localhost' IDENTIFIED VIA unix_socket` account and grants limited
to the exact tenant schema. Never use a shared SQL account or a grant that
matches sibling databases. This proof uses names without wildcard characters
and grants SELECT, INSERT, UPDATE and DELETE only. It compares both tenants and
a separate sentinel schema. [systemd relay documentation](https://www.freedesktop.org/software/systemd/man/latest/systemd-socket-proxyd.html)
· [MariaDB Unix-socket authentication](https://mariadb.com/docs/server/reference/plugins/authentication-plugins/authentication-plugin-unix-socket)

## Disposable Ubuntu 24.04 proof

Use a disposable Ubuntu 24.04 VM with systemd as PID 1, stock
`mariadb-server`/`mariadb-client`, Python 3.12, systemd socket proxy, and
`setpriv`. From the reviewed checkout, run with guest root authorization.

```sh
sudo env SITECRITTER_TENANT_SQL_DISPOSABLE=1 python3 tests/Integration/TenantSqlSocketAcceptance.py
```

The harness reserves only two synthetic tenant identities, a dedicated backend
identity, and their exact jail directories and systemd units. It refuses
collisions before changing anything. It starts a temporary socket-only MariaDB
with a new private data directory, installs the rendered tenant units, and
removes its fixture state when finished. On the installed units it checks
account and schema identity, local write access, inability to broaden listener
permissions, denial for the other tenant listener and SQL account, denial of foreign schema access and DDL, and
reconnection through the existing tenant listeners after a MariaDB restart.
It verifies removal of the fixture accounts, groups, services and data paths.
It never connects to the control-plane socket.

The proof exercises real systemd and MariaDB with separate Unix identities.
Tenant FPM configuration, runtime activation and admission, durable
production grant provisioning and actual PHP web recovery are separate
integration steps. These units do not authorize producing an accepted runtime
manifest from fixture results.
