# Offline native HTTPS and routing hold rehearsal

This operator test exercises stock Apache, certificate-checked HTTPS, a real
Ubuntu 26.04 PHP 8.5 FPM pool and the dedicated tenant MariaDB relay. It keeps
Apache open while toggling the fixture’s admission hold. The same static and
PHP routes must then return HTTP 403 over both transports, with no additional
SQL writes or changes to the neighbor’s schema.

Run only in a disposable Ubuntu 26.04 VM named `sc-native-tls-fpm-proof`
with **loopback only**, no shared host mounts and no production native
configuration. Use the distro Apache, PHP-FPM, MariaDB, OpenSSL and systemd
packages. The normal web and DB daemons must not be running; the fixture owns
and removes its temporary processes, accounts, schemas and configuration.
Keep the stock MariaDB AppArmor profile enforcing; the disposable image needs
its local accommodation for the fixture database and socket paths used by
`TenantSqlSocketAcceptance.py`, not changes to the production profile.

At the exact reviewed checkout, as root **in the disposable VM only**:

```sh
SITECRITTER_NATIVE_TLS_REHEARSAL=1 \
SITECRITTER_TENANT_SQL_DISPOSABLE=1 \
SITECRITTER_FIXTURE_RUNTIME=ubuntu-26.04-php8.5 \
  python3.14 -B -u tests/Integration/NativeHttpsIsolationRehearsal.py
```

Success requires the `SC_REAL_TLS_APACHE_FPM_MARIADB_AND_LIVE_HOLD_VERIFIED`
marker **and** an exit status of zero after fixture cleanup. This is component
evidence. The application admission record is synthetic and the fixture’s
loopback authorizer transport is not commissioned. This does not prove a
production configuration, external DNS or TLS, public delivery, an actual
customer’s eligibility, or the paid hosting activation.

## Join private DNS to that same HTTPS request

In the same offline VM only, install the distribution's BIND server and
tools from the verified offline package source. Stop the stock DNS resolver
and BIND service first. No existing process may serve the fixture's loopback
DNS addresses. Add `SITECRITTER_NATIVE_JOINED_DNS_REHEARSAL=1` to the command
above. The fixture creates a private parent, two authoritative instances and
a recursive resolver for its fixed `.invalid` hostname. It checks ownership,
type, the full referral, and both authoritative answers before using the
resolved loopback address for the actual certificate-verified request.
After changing the admission hold it resolves the same name again; DNS
must still agree but the website must return HTTP 403, with the same SQL
counts. Neither the system's resolver configuration nor real DNS is changed.

Require `SC_REAL_PRIVATE_DNS_HTTPS_AND_LIVE_HOLD_VERIFIED` **and** exit status
zero. This is one joined private rehearsal, not evidence of registrar
delegation, ACME issuance, public visibility or authorized production hosting.
