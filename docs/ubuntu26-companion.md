# Ubuntu 26.04 companion (experimental source; host acceptance pending)

This entrypoint is a separate candidate, not permission to run the Ubuntu24.04
installer on26.04. Use `install/ubuntu-26.04/quickstart.sh` from the exact reviewed
commit with the same `--target`, `--archive`, and `--sha256` arguments documented
in ubuntu-quickstart.md. The trusted24.04 artifact helper verifies both core and
companion bytes before package/account/database changes. Transfer both installer
directories. Never edit the version check or use an unverified tarball.

Before installing on a disposable Ubuntu 26.04 host, run
`sudo bash install/ubuntu-26.04/quickstart.sh --check-host` in a terminal.
This checks the same platform and existing-installation prerequisites, plus
leftover migration or initial-identity markers. It does not create installer
state, start services, read credentials, or contact package sources. A pass
does not verify your release archive, APT availability, or a working install.

The companion requires a fresh systemd Ubuntu26.04 machine and installs distro
PHP8.5 CLI/FPM, Apache and MariaDB. See the [Ubuntu package matrix](ubuntu-quickstart.md#ubuntu-package-matrix) for the required Ubuntu archive components.
Installer/application PHP calls and worker/scheduler units explicitly use `/usr/bin/php8.5`, not a mutable system alternative. It deliberately does not install mod_php or
weaken Apache MemoryDenyWriteExecute, AppArmor, or any systemd hardening. A fixed
FPM Unix socket handles only PHP within the public Directory; path-info is disabled.
The panel uses only 127.0.0.1:8080. Both `--check-host` and installation
require TCP port 8080 to be free across IPv4 and IPv6. Installation repeats
the check after the administrator prompt. If a conflict appears, leave the
existing listener alone and preserve any installer state for offline review.
Package installation can start the generic Apache page on port 80. The
loopback restriction applies to the panel.
Existing FPM configuration, Apache/MariaDB/platform state is refused, not adopted.
Shared mutable paths retain their existing scoped permissions; release files stay
root-owned and non-writable by the web process.

The email/password wizard, hash-only identity, clean subprocess environments,
explicit local root database socket, immutable release gates and conservative
interrupted-DDL recovery rules are retained. MariaDB is accessed with its native
`/usr/bin/mariadb` client; root socket authentication and actual distro socket/pool
configuration must be confirmed on the disposable host. No real host has been
validated by this source patch.

The additional CI workflow runs PHP8.5/MariaDB11.8 compatibility on an Ubuntu24.04
runner. Its successes do NOT validate an Ubuntu26.04 install. Required real-host
evidence includes package candidates, FPM config/service/socket ownership, HTTP
PHP execution/login, missing PHP file and path-info rejection, external8080 denial,
admin authentication, reboot, recovery gates and no plaintext admin secret leakage.
No public exposure, domain/TLS, DNS, mail, registrar or hosting-runtime acceptance
is implied. Do not replace or reimage an existing host without its owner's approval.

Official compatibility references:
- https://documentation.ubuntu.com/release-notes/26.04/changes-since-previous-interim/
- https://packages.ubuntu.com/resolute/php
- https://packages.ubuntu.com/resolute/apache2

Ubuntu's26.04 notes recommend FPM because Apache's hardened service interferes
with mod_php JIT. PHP8.5 and MariaDB11.8 differ from24.04 defaults; compatibility
checks and actual clean-host acceptance are separate required gates.
