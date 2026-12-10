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
