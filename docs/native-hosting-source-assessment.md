# Native hosting: source milestone and acceptance boundary

Assessment baseline: `69925a302e3e19bbd49610d638f7366d22a41dd2`.
The resolved v1 target is a managed single-node LAMP appliance with per-service
filesystem isolation and controlled privileged operations. It does not require a
new container/cloud provider. This assessment introduces no such dependency.

## Actual architecture

| Component | Current evidence | Consequence |
| --- | --- | --- |
| Installer | `bootstrap.sh` installs Apache `libapache2-mod-php`; installer vhost serves the control-plane public directory. | Shared Apache PHP is not an accepted customer PHP isolation backend. |
| Provisioning | `ProvisioningService` preflights `HostingRuntimeService`, creates canonical `service-ID/public` and data metadata, then requires a confirmed runtime receipt. | A directory or generated configuration cannot activate a purchased site. |
| Runtime boundary | `RuntimeTarget` binds service/customer/path; default `UnavailableHostingRuntime` has no capabilities. Optional serialized wrapper fences generations and validates receipts. | Coordination does not implement Unix accounts, PHP pools or serving. |
| Native PHP | No per-service pool configuration existed before this milestone. | Configuration generation is a concrete missing component that can be implemented without host mutation. |
| Public serving | No accepted tenant Apache vhost/TLS binding or chroot FastCGI mapping. | Pool configuration alone does not deliver a live site. |

## Implemented source component

`PhpFpmPoolConfig` emits native FPM pool INI from a trusted `RuntimeTarget`, with
no customer-supplied directives. It revalidates canonical service directories at
render time and rejects path characters that could affect INI interpretation.
The output contains a target fingerprint, deterministic `scsite_SERVICE` account,
group and socket, a service-root chroot, `/public` working directory, tenant-local
temporary/session/log paths with an explicit file session handler, a cleared worker environment and PHP-only script
extension restriction. It disables tenant opcode caching rather than assuming a
shared cache is isolated. Conservative process/request/memory defaults are not
OS CPU, memory, disk or process quota enforcement.

The read-only entry point is:

```text
php bin/hosting-pool-config.php SERVICE_ID CUSTOMER_ID
```

It checks the expected database customer binding and website path, then prints
configuration to stdout. It has no apply/install/start/reload mode, does not create
directories or accounts, and emits no database diagnostics or environment values.
Do not install its output as an accepted runtime: no application/installer path
consumes it, and no runtime capability is enabled. Previously rendered artifacts
must not be reused after ownership/path changes; an eventual executor must bind
the fingerprint to current database intent under the existing generation fence.

## What was tested

Unprivileged tests parse actual emitted text using PHP's INI parser. Real MariaDB
fixtures exercise the exact CLI with ownership-bound service queries, including
wrong customer, missing/nonhosting service, mismatched website destination,
symlink replacement, malformed IDs and unsupported apply arguments. Snapshots
check that rendering changes no fixture database rows, files or permissions.
Distinct tenants receive different accounts, sockets and jail roots. Injection
characters fail before output. No FPM/Apache daemon or privileged command runs.

INI parsing is not `php-fpm -t`, process execution, chroot/UID enforcement or
negative OS isolation acceptance. Apache/FPM binaries are not installed or started
for these tests. The selected runner does not provide evidence of a prepared
tenant identity/filesystem; no package/security/network configuration is changed.

## Remaining implementation and minimal dependencies

1. Implement/review an allowlisted privileged executor: reserve and verify distinct
   Unix identities, reject collisions/supplementary access, prepare root-owned jail
   ancestors and tenant-owned writable subdirectories, private sockets and safe
   lifecycle cleanup. Reconcile current target and monotonic intent on every call.
2. Implement tenant Apache vhosts, default-deny unknown hosts and PHP source files,
   FastCGI script mapping **inside** the chroot, controlled static-file access and
   separate control-plane/customer cookie origins. Never reuse the control-plane
   `AllowOverride All`/shared mod_php vhost as the tenant configuration.
3. Add per-tenant database grants/credentials through a restricted runtime boundary,
   OS resource quotas and process/network controls. This is runtime provisioning,
   not the offline database-recovery engine; that engine remains untouched.
4. Define/test the supported application/extension matrix, including chroot DNS,
   CA files, database sockets, inherited global PHP/extension settings and any required subprocesses. A chroot is not a
   container, a network boundary or a complete isolation claim.
5. Obtain one explicitly authorized disposable privileged appliance lane to install
   the selected Ubuntu PHP-FPM/Apache packages, validate real configurations and
   prove cross-tenant/control-plane read/write/process denial, suspend/reactivate,
   interruption/retry and resource exhaustion. Existing rootless CI cannot close
   that gate. Domain/TLS staging and minimal-machine/reboot acceptance remain later
   controlled integration requirements; no production credentials are needed here.

The source milestone needs no new product pricing/provider decision. Production
activation still depends on implementing and accepting the above boundaries;
there is no automatic promotion from rendered output to an available adapter.

Primary references: [PHP-FPM configuration](https://www.php.net/manual/en/install.fpm.configuration.php)
defines the account, socket, chroot, environment and script-extension directives;
[PHP INI parsing](https://www.php.net/manual/en/function.parse-ini-string.php)
documents the parser used by these unprivileged tests;
[Apache FastCGI proxying](https://httpd.apache.org/docs/2.4/mod/mod_proxy_fcgi.html)
requires an externally managed backend and appropriate request mapping. These
references do not establish that the generated pools are installed or isolated.
