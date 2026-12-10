# Private Ubuntu 26.04 mail submission, delivery, and quota test

This fixture proves actual Dovecot IMAP login, mailbox read, and Unix-socket LMTP delivery and loopback authenticated Postfix submission against a SiteCritter-shaped MariaDB primary. It is **not** a deployment recipe or a supported daemon configuration. Nothing in the application discovers or runs it. The guest seeds two synthetic tenant records and one message per inbox, then delivers fresh messages. Do not run it against a deployed database, live mail installation, customer backup, or the shared development host.

## Run

Use a new copy-on-write child of an Ubuntu **26.04 amd64** QEMU image with the Ubuntu PHP CLI, MariaDB server/client, OpenSSL, growpart, and cloud-init installed and with no customer data. Give the virtual disk 8 GiB and the guest at least 3 GiB RAM. The host must boot the child with **no virtual NIC**, no host shares or port forwarding, a serial log, and both CDs read-only. Use a fresh overlay for every run. The source guest stays read-only. The fixture checks the guest OS, expected hostname, virtualization, empty network, and fixture medium before altering stock guest services.

Prepare two media images:

1. Copy this directory's `guest.sh`, `check.py`, `pilot.conf`, `lmtp.conf`, `deliver.py`, `smtp-fixture.sh`, `postfix-fixture.conf`, `submission.py`, `smtp-recipient.py`, `smtp-outage.py`, `quota.py`, `alias.py`, `application-fixture.php`, `recovery.py`, `provision.py`, `owned-inbox-submission.py`, and `authority.sql` to `mail/` on the data medium. Copy the source migrations `001_initial.sql`, `002_operational_details.sql`, `003_hosting_foundation.sql`, `008_email_services.sql`, `009_service_operations_and_notifications.sql`, `011_backup_restore_support.sql`, `012_subscription_billing.sql`, `013_service_hierarchy.sql`, `020_parent_cascade_hold.sql`, `057_product_billing_terms.sql`, and `100_mailbox_hold_restore_provenance.sql` to `mail/migrations/`. Export only tracked `src/` at the same revision into `mail/app/src/`; never copy environment files or live account configuration.
2. Use a dedicated download-only Apt directory with official Ubuntu 26.04 signed indexes. Fetch the pinned-together `dovecot-core`, `dovecot-imapd`, `dovecot-lmtpd`, `dovecot-mysql`, `postfix`, and `postfix-mysql` packages and their dependencies. Copy the verified debs into `packages/`. Generate both indexes with `dpkg-scanpackages . /dev/null > Packages; gzip -n -c Packages > Packages.gz`, and write `sha256sum -- *.deb > SHA256SUMS` in that directory. Build a Rock Ridge ISO with label `SC_IMAP_FIXTURE`. The guest checks the offline package hashes before installing; this is not a substitute for signed Apt verification on download.
3. Build a NoCloud seed ISO with this directory's `user-data`, a fresh instance ID, and hostname `sc-resolute-imap-fixture`. Pass it to the guest alongside the data ISO. Read the serial log for `SC_SMTP_DB_RECOVERY_DELIVERY_OK`, `SC_SMTP_DB_OUTAGE_TEMPFAIL_NO_QUEUE`, `SC_SMTP_CURRENT_RECIPIENT_AUTHORITY_OK`, `SC_NATIVE_LOCAL_ALIAS_OK`, `SC_NATIVE_MAIL_QUOTA_OK`, `SC_SMTP_TLS_AUTH_LOCAL_DELIVERY_OK`, `SC_NATIVE_LOCAL_DELIVERY_OK`, `SC_APPLICATION_OWNED_INBOX_SMTP_ROUNDTRIP_OK`, `SC_IMAP_PRIVATE_PILOT_OK`, and `SC_IMAP_GUEST_EXIT=0`.

## Boundary and expected results

The stock MySQL driver reads a fixture-only view over its local Unix socket. The disposable database reader can select only the view's three columns. Login and the private Maildir path use one matching row: active website and email service on the same customer, attached verified domain, provisioned/unheld mailbox and PHP's bcrypt hash. Mail storage paths come from the canonical database IDs and names, never the saved absolute path. No Dovecot cache or fallback account source is enabled. The client verifies its ephemeral loopback certificate and opens each mailbox independently; the inbox contents must not cross tenants.

The check also expects a wrong password, alias, newly held mailbox, suspended website, moved domain and old password after rotation to be rejected. A database outage must return a temporary authentication failure, not allow a cached login. The stock 2.4.2 SQL pool may queue a retry for 60 seconds: the outage check uses an 85-second client deadline and still treats a timeout as failure. The separate LMTP process uses a root-only Unix socket and a password-blind SQL identity. It accepts synthetic messages for the two eligible inboxes and rejects unknown, inactive alias, subaddressed, held and stale-domain recipients. The test finds only the intended message in each inbox over TLS. The separate Postfix listener uses the fixture TLS certificate and a Unix SASL socket, requires authentication, verifies the authenticated envelope sender, and routes solely to the two fixture inboxes. The test verifies messages arriving over the whole SMTP-to-LMTP-to-IMAP path. Postfix checks eligibility at RCPT using a separate account that can read only the current recipient column. The test denies an inactive alias and a held mailbox before DATA, accepts a restored local alias, and denies a moved or paused alias without another queue entry. Both Dovecot processes read the current positive mailbox storage limit from the SiteCritter fixture database. The native count driver enforces it with no delivery grace. The test changes limits, checks the newly advertised size over IMAP, and checks real LMTP and IMAP rejections without a partial message. The same body is accepted by the larger eligible mailbox and by the smaller one after its limit is raised. An enabled one-hop alias routes only to its current canonical inbox on the same active email service. The test denies alias sign-in, chained/cyclic aliases, external and foreign-service targets, and stale source-domain bindings. A mailbox address takes priority over an overlapping alias. A separate test shuts down only the fixture database after SMTP login, requires temporary recipient refusal and an empty queue, then restarts it and verifies fresh delivery. The fixture does not implement external forwarding or mail delivery, automatic production session revocation, public TLS, or operating-system isolation for production inbox UIDs. It does not close the broader mailbox acceptance gate.

References: [Dovecot 2.4.2 SQL authentication](https://doc.dovecot.org/2.4.2/core/config/auth/databases/sql.html), [prefetch user database](https://doc.dovecot.org/2.4.2/core/config/auth/databases/prefetch.html), and [Ubuntu 26.04 Dovecot packages](https://packages.ubuntu.com/resolute-updates/mail/dovecot-core).

See [Dovecot 2.4.2 LMTP](https://doc.dovecot.org/2.4.2/core/config/delivery/lmtp.html) for the native delivery process.

See [Dovecot 2.4.2 quota configuration](https://doc.dovecot.org/2.4.2/core/plugins/quota.html) for the per-mailbox native quota fields.

See [Ubuntu 26.04 Postfix mysql_table(5)](https://manpages.ubuntu.com/manpages/resolute/man5/mysql_table.5.html) for the Unix-socket recipient lookup.

The initial TLS IMAP rehearsal invokes real application mailbox methods over the disposable Unix-socket database. It verifies cross-customer denial, customer suspension/restoration, a service hold that a customer cannot override, and password rotation. It verifies every transition with a new native TLS login, then checks the application audit and service events and password-free private metadata. Storage-path fixtures are isolated from native mail roots. This does not provision mail through the application or replace external-delivery acceptance.
 Clear an ambiguous legacy service hold without automatically opening a suspended mailbox. Known previously active mailboxes resume; manually and ambiguously suspended mailboxes still require an explicit owner activation. Repeated hold and release calls are exercised against native login.

The local recovery rehearsal captures a synthetic native Maildir with Dovecot dsync into a separate disposable snapshot before exposing a new private restore target. It compares checksums before copy, refuses a modified capture before touching the new target, and verifies the nested folder, flags, exact message and attachment bytes through TLS IMAP. User flags and the test keyword must be preserved exactly. The only permitted addition is the packaged Dovecot-derived attachment indicator when the matching attachment is intact. It checks the source and a neighboring test tenant afterward and records independent capture/restore/verification timings. No live or offsite backup workflow, external delivery, or recovery SLA is implied.

The application provisioning rehearsal uses a third synthetic customer and one purchased inbox. The actual application queues one mailbox, rejects a foreign request and a second seat, and keeps queued storage/login unavailable. Only the actual mailbox job is claimed and executed under the native mailbox UID. The verified active inbox accepts local LMTP and exposes that test message over TLS IMAP. DNS remains simulated and email notification jobs are not executed.


The app-created forwarding-address check starts from the same purchased-seat
inbox: foreign service and selected-domain attempts are refused, creating one
same-site alias uses no additional inbox seat or provision job, and a duplicate
create adds no second alias. Authenticated TLS SMTP submits to that saved
address, and the canonical inbox returns the exact message over TLS IMAP.
The alias cannot sign in, and a second tenant's inbox never sees the message.
Only the disposable fixture's Postfix configuration adds the synthetic domain.
No external delivery or production forwarding configuration changes.

The purchased-inbox round-trip is separate from the forwarding test. The same
application-provisioned inbox authenticates to both SMTP and IMAP, submits as
its own address, and reads the exact message from its own mailbox. The fixture
also checks that the authenticated inbox cannot use the neighbor's envelope
sender and that the neighbor does not receive the message. Require the
round-trip marker as well as the final guest exit; an ordinary LMTP or alias
marker alone does not prove authenticated submission from the purchased inbox.

The copied-settings rehearsal builds the same setup note as the customer
panel and uses its listener addresses, TLS modes and selected usernames in
the native IMAP and authenticated SMTP/forwarder round trip. It requires
`SC_COPIED_MAIL_SETUP_NATIVE_ROUNDTRIP_OK`; the note must omit POP and
passwords. It configures only the disposable guest's implicit TLS IMAP and
SMTP STARTTLS listeners. Existing deployments keep their shared setting and
POP instructions unless their own client configuration explicitly changes.

The purchased-inbox provisioning rehearsal submits a different quota and verifies the fixed 1,024 MB database value and 1,048,576 KiB limit reported by TLS IMAP on that same inbox (`SC_APPLICATION_PURCHASED_QUOTA_VISIBLE_OK`). The smaller-quota native delivery tests retain their separate enforcement checks.


## Existing IMAP sessions

The lifecycle test opens two selected TLS IMAP sessions for the exact synthetic
mailbox and one for its neighbor before the application commits a service hold
or password rotation. New logins with the old credentials fail. Existing
sessions remain usable until the fixture explicitly disconnects only the
prior generation of that mailbox inside its local Dovecot instance. Both old connections must then
return a protocol disconnect, the neighbor must still read its own message, and
a session opened with the new password before the old-generation disconnect
must still read mail after two dispatches. A timeout alone
does not count.

Require both `SC_NATIVE_IMAP_HOLD_SESSIONS_DISCONNECTED` and
`SC_NATIVE_IMAP_ROTATED_SESSIONS_DISCONNECTED` in the guest log. This is
isolated operator evidence, not an automatic production hook, relay/session
revocation, or proof across multiple mail servers. The privileged command uses
a fixed synthetic mailbox ID, checked prior generation, and local socket; no
wildcard or web-request argument is accepted. The fixture adds a test-only
MariaDB trigger to increment this generation on a password change or active
mailbox hold, in the same transaction. The tag contains no password material. See [Dovecot’s session tools](https://doc.dovecot.org/2.4.2/core/config/proxy/overview.html).
