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

## Apache and PHP database rehearsal

On a disposable Ubuntu 24.04 VM, also install stock Apache, PHP 8.3 CLI and
FPM, and the PHP 8.3 MySQL module package. The kernel must protect the fixed
loopback authorizer port from unprivileged binds.

```sh
sudo env SITECRITTER_TENANT_SQL_DISPOSABLE=1 python3 tests/Integration/TenantPhpDatabaseAcceptance.py
```

The test opens real Apache requests through port 991's FastCGI authorizer to
two generated systemd PHP-FPM pools. The fixture supplies synthetic readiness
and authority, real tenant Unix identities, and schema grants in a separate
stock MariaDB instance. It covers per-tenant database writes, removal of
authorization metadata from PHP, an admission hold that blocks writes for one
tenant, database reconnect without replacing either pool, and FPM stop during
backend outage. Production primary authority, Apache profile installation,
and public activation remain prerequisites.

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

## Database-enabled FPM profile

The original FPM artifact and installation approval retain version 1 and render
the bare launcher byte for byte. The optional database profile uses version 2
for both the installed FPM target manifest and the exact per-attempt artifact
approval. Its `database` object has four lowercase SHA-256 fields for the
independently approved Noble modules and executable:

| Field | Fixed path |
| --- | --- |
| `mysqlnd_sha256` | `/usr/lib/php/20230831/mysqlnd.so` |
| `pdo_sha256` | `/usr/lib/php/20230831/pdo.so` |
| `pdo_mysql_sha256` | `/usr/lib/php/20230831/pdo_mysql.so` |
| `relay_binary_sha256` | `/usr/lib/systemd/systemd-socket-proxyd` |

The native FPM target remains bound to the prepared service, customer and
tenant Unix UID/GID. Root verifies the exact rendered relay unit files and
effective systemd registrations. The tenant socket must be the fixed
root-owned, mode-0660 listener for that tenant. If the relay process is active,
root also checks its executable, Unix identity and cgroup. The dedicated
backend peer and pinned module bytes must be available for install, start and
health. FPM stop still works if the SQL relay or backend is down. No FPM or
relay path, module path or credentials can be chosen through the approval.

The FPM pool uses `-n` and explicitly loads only `mysqlnd`, `pdo` and
`pdo_mysql` in dependency order. The PHP socket default points at the
in-jail tenant socket. The process still uses only AF_UNIX, and application
connections remain subject to the independent MariaDB account and schema
grants. The exact native runtime bundle manifest must include the relay source;
an older bundle manifest must be reviewed against the updated source.

The guest proof above exercises the systemd/MariaDB transport with separate
Unix identities. A database-enabled FPM profile does not grant tenant SQL
privileges. Production grant provisioning, protected ingress, and actual
web recovery remain separate integration gates. Fixture results cannot
authorize producing an accepted native runtime manifest.
