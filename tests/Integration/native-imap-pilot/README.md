# Private Ubuntu 26.04 IMAP and local delivery integration test

This fixture proves actual Dovecot IMAP login, mailbox read, and Unix-socket LMTP delivery against a SiteCritter-shaped MariaDB primary. It is **not** a deployment recipe or a supported daemon configuration. Nothing in the application discovers or runs it. The guest seeds two synthetic tenant records and one message per inbox, then delivers fresh messages. Do not run it against a deployed database, live mail installation, customer backup, or the shared development host.

## Run

Use a new copy-on-write child of an Ubuntu **26.04 amd64** QEMU image with the Ubuntu PHP CLI, MariaDB server/client, OpenSSL, growpart, and cloud-init installed and with no customer data. Give the virtual disk 8 GiB and the guest at least 3 GiB RAM. The host must boot the child with **no virtual NIC**, no host shares or port forwarding, a serial log, and both CDs read-only. Use a fresh overlay for every run. The source guest stays read-only. The fixture checks the guest OS, expected hostname, virtualization, empty network, and fixture medium before altering stock guest services.

Prepare two media images:

1. Copy this directory's `guest.sh`, `check.py`, `pilot.conf`, `lmtp.conf`, `deliver.py`, and `authority.sql` to `mail/` on the data medium. Copy the source migrations `001_initial.sql`, `002_operational_details.sql`, `008_email_services.sql`, `009_service_operations_and_notifications.sql`, `013_service_hierarchy.sql`, and `020_parent_cascade_hold.sql` to `mail/migrations/`.
2. Use a dedicated download-only Apt directory with official Ubuntu 26.04 signed indexes. Fetch the pinned-together `dovecot-core`, `dovecot-imapd`, `dovecot-lmtpd`, and `dovecot-mysql` packages and their dependencies. Copy the verified debs into `packages/`. Generate both indexes with `dpkg-scanpackages . /dev/null > Packages; gzip -n -c Packages > Packages.gz`, and write `sha256sum -- *.deb > SHA256SUMS` in that directory. Build a Rock Ridge ISO with label `SC_IMAP_FIXTURE`. The guest checks the offline package hashes before installing; this is not a substitute for signed Apt verification on download.
3. Build a NoCloud seed ISO with this directory's `user-data`, a fresh instance ID, and hostname `sc-resolute-imap-fixture`. Pass it to the guest alongside the data ISO. Read the serial log for `SC_NATIVE_LOCAL_DELIVERY_OK`, `SC_IMAP_PRIVATE_PILOT_OK`, and `SC_IMAP_GUEST_EXIT=0`.

## Boundary and expected results

The stock MySQL driver reads a fixture-only view over its local Unix socket. The disposable database reader can select only the view's three columns. Login and the private Maildir path use one matching row: active website and email service on the same customer, attached verified domain, provisioned/unheld mailbox and PHP's bcrypt hash. Mail storage paths come from the canonical database IDs and names, never the saved absolute path. No Dovecot cache or fallback account source is enabled. The client verifies its ephemeral loopback certificate and opens each mailbox independently; the inbox contents must not cross tenants.

The check also expects a wrong password, alias, newly held mailbox, suspended website, moved domain and old password after rotation to be rejected. A database outage must return a temporary authentication failure, not allow a cached login. The stock 2.4.2 SQL pool may queue a retry for 60 seconds: the outage check uses an 85-second client deadline and still treats a timeout as failure. The separate LMTP process uses a root-only Unix socket and a password-blind SQL identity. It accepts synthetic messages for the two eligible inboxes and rejects unknown, forwarded, subaddressed, held and stale-domain recipients. The test finds only the intended message in each inbox over TLS. The fixture does not implement SMTP submission, external mail delivery, quota enforcement, session revocation, public TLS, or operating-system isolation for production inbox UIDs. It does not close the broader mailbox acceptance gate.

References: [Dovecot 2.4.2 SQL authentication](https://doc.dovecot.org/2.4.2/core/config/auth/databases/sql.html), [prefetch user database](https://doc.dovecot.org/2.4.2/core/config/auth/databases/prefetch.html), and [Ubuntu 26.04 Dovecot packages](https://packages.ubuntu.com/resolute-updates/mail/dovecot-core).

See [Dovecot 2.4.2 LMTP](https://doc.dovecot.org/2.4.2/core/config/delivery/lmtp.html) for the native delivery process.
