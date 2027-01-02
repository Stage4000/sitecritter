# Unified Hosting Platform

This repository contains the first executable foundation for the unified hosting, billing, provisioning, and website builder platform described in [platform-development-plan.md](platform-development-plan.md).

## Included in this implementation

- modular PHP application skeleton
- authentication and role-aware navigation
- configurable auth rate limiting and lockout protection for login/registration workflows
- customer accounts
- products and plans
- order and invoice creation
- Stripe-hosted checkout sessions for invoice payment with webhook-driven settlement
- recurring subscriptions with renewal invoice generation and overdue collection sweeps
- shared service lifecycle records
- queue-backed provisioning jobs
- provisioning step telemetry for per-service and per-job lifecycle diagnostics
- service detail pages with lifecycle timelines
- primary domain attachment plus integrated registrar domain search/registration
- DNS preset generation and domain readiness flow
- authoritative DNS runtime synchronization through BIND zone rendering/reload (configurable)
- automated nameserver delegation checks and delegation sweeps
- queue-backed domain renewal and registrar synchronization jobs with recurring registrar sync sweeps
- DNS reconciliation sweeps for platform-managed records
- queued SSL issuance and certificate status tracking
- queued SSL renewal sweeps and per-certificate renewal jobs
- ACME DNS-01 certificate issuance/renewal through certbot RFC2136 mode (configurable)
- manual backup jobs with builder-content/settings snapshots, explicit recovery coverage and admin restore history
- tenant-scoped hosting runtime orchestration with default-unavailable backend, validated state receipts and stale lifecycle intent checks
- scheduled daily backup sweep automation
- queued offsite backup replication to SFTP destinations with encrypted transfer payloads
- builder MVP foundation with page CRUD, structured draft revisions, preview, and publish/unpublish
- drag-and-drop page section ordering in the builder editor with order-aware preview and publish rendering
- responsive builder quality guardrails with edit-time warnings and publish-time blocking checks for high-risk layout issues
- starter template management for admins and template application for customer sites
- expanded default starter template catalog for restaurants, freelancers, real estate, and fitness workflows
- website-level builder settings for theme accent, footer text, SEO defaults, business info, and social links
- media library basics for image uploads and image-backed builder sections
- Pixabay image search support inside the builder editor for fast third-party photo sourcing
- contact form widgets with stored website submissions
- business email management with mailbox provisioning, forwarders, autoresponders, and mail DNS presets
- service suspend/reactivate operations with queue-backed website and mailbox holds
- mailbox reconciliation sweeps for storage drift detection
- customer-visible notification logs plus queue-backed transactional email delivery attempts
- operator alert persistence for final job failures, optional alert email dispatch, and admin acknowledge actions
- admin-triggered billing automation for renewals and collections
- guided onboarding checklists and next-step UX tied to live service state
- staged site import jobs with raw-file retention and best-effort builder reconstruction
- secure Ubuntu 24.04 quickstart and advanced bootstrap using verified local release artifacts
- experimental Ubuntu 26.04 PHP-FPM quickstart companion (real-host acceptance pending)
- scheduler entrypoint for recurring billing/DNS/SSL/mail maintenance queue jobs
- job attempt logging for worker diagnostics
- audit logging
- in-repo PHPStan level-7 runner and config (`php bin/phpstan.php`, `phpstan.neon.dist`)
- Bootstrap-based customer and admin screens
- MySQL/MariaDB migration and seed scripts

## Stack

- PHP 8.2+
- MySQL or MariaDB
- Apache or PHP built-in server for development
- Bootstrap via CDN for the initial UI shell

## Manual development setup

1. Create a MySQL or MariaDB database.
2. Copy `.env.example` to `.env` or set equivalent environment variables.
3. Run the migration script:

```powershell
php bin/migrate.php
```

MySQL/MariaDB schema migrations are not transactional: DDL can commit immediately.
The runner records each successfully executed file and skips it on later runs. On
failure it stops, reports the filename and original database error, and warns that
partial changes may remain. Back up before applying migrations. Inspect and repair
the database before retrying a failed file; the runner does not automatically undo
or repair partially applied DDL, nor coordinate concurrent migration processes.

CI also runs `php tests/Integration/MigrationCliTest.php` against a disposable
MariaDB service. To run it locally, explicitly set `MIGRATION_TEST_ALLOW_CREATE=1`,
`MIGRATION_TEST_DSN` (server DSN without a database), `MIGRATION_TEST_USER` and
`MIGRATION_TEST_PASSWORD` for a disposable test server with database creation rights.
The test creates and drops only randomly named `sitecritter_migration_test_*`
databases and checks fresh installation, repeat execution and partial failure.

4. Seed catalog plans and starter templates only (this does **not** create an administrator):

```powershell
php bin/seed.php
```

Before signing in, create the first administrator with the stdin-only identity helper described below. For a fresh Ubuntu machine, prefer the interactive installer rather than this manual development path.

5. Start the application:

```powershell
php -S localhost:8000 -t public
```

6. Run the continuous worker in a separate process:

```powershell
php bin/worker.php
```

7. Queue recurring maintenance sweeps:

```powershell
php bin/schedule.php
```

For an isolated release rehearsal, keep producers and other workers stopped. Confirm the exact release supports the option below. Older workers ignore unfamiliar options and can consume the entire queue. Verify the target database, synthetic job, type, saved input and expected effects independently. Use only a disposable environment with external delivery disabled.

```powershell
php bin/worker.php --once --expect-job=42:billing.renewal_sweep
```

Replace the example with the reviewed ID and type. The worker checks the next eligible job under its usual claim lock. It accepts only a first attempt and stops after that job. A different job, a previous attempt or an empty queue returns 75 without a claim. Usage errors return 64 and unsupported dispatch returns 78. After an error or interruption, reconcile the saved attempt and effects before taking any further action. The ID and type do not attest to the payload, host or provider state.

`--once` alone retains its existing behavior of processing eligible jobs until the queue is empty or a job fails. Use the [rollback preflight](docs/worker-queue-rollback.md) separately before changing worker versions.

8. (Optional) Run codebase lint checks:

```powershell
php bin/lint.php
```

9. (Optional) Run unit tests:

```powershell
php bin/test.php
```

10. (Optional) Run static analysis at PHPStan level 7:

```powershell
php bin/phpstan.php
```

11. If using Stripe checkout, set `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET` in `.env`, then point Stripe webhook delivery to:

```text
POST /webhooks/stripe
```

The snapshot webhook endpoint must receive `checkout.session.completed` and
`checkout.session.async_payment_succeeded`. An unpaid completed Checkout waits for
later paid confirmation. Settlement requires matching invoice/customer metadata,
amount and currency; receiving a completion event alone does not establish payment.
Configure and accept webhook delivery separately in an authorized Stripe test environment.

A different signed, paid Checkout session matching an invoice already settled by
Stripe creates one private operator alert per additional session. A super admin
can match the alert ID to the audit event `billing.stripe_additional_payment` and
reconcile the saved session references in Stripe. SiteCritter does not create a
second invoice payment, repeat fulfillment, email anyone, or automatically refund.

## Choose an installer

| Fresh target | Entrypoint | Operator input |
| --- | --- | --- |
| Ubuntu 24.04 LTS | [Secure quickstart](docs/ubuntu-quickstart.md) | Admin email (sign-in name), hidden password and confirmation |
| Ubuntu 26.04 LTS | [Experimental FPM companion](docs/ubuntu26-companion.md) | Same identity prompts; separate 26.04 script |
| Ubuntu 24.04 LTS, advanced configuration | [Advanced bootstrap](docs/appliance-installation.md) | Hostname, database, administrator and optional provider settings |

All paths require an independently verified local archive and exact reviewed commit before privileged installation. Quickstart binds the panel to **127.0.0.1:8080**; use existing private access/SSH forwarding. Other Ubuntu versions are rejected. Do not substitute the advanced bootstrap for the loopback quickstart: its configurable HTTP vhost requires separate access/TLS review.

Use the existing [Ubuntu 24.04 LTS bootstrap](install/ubuntu-24.04/bootstrap.sh) with a reviewed immutable commit for fresh installation. The [two-command installation guide](docs/appliance-installation.md) separates credential-free local artifact acquisition/verification from privileged installation, and defines prerequisites, private secret prompts, current/target version and stage status, candidate health checks, maintenance outages and manual recovery limits. Updates and interrupted migration recovery are blocked before shared-state mutation until verified backup and recovery acceptance exists. Fresh-machine execution still requires disposable appliance acceptance.

Installing the control plane does not establish production-ready hosting. The hosting runtime backend remains unavailable by default; a reviewed isolated backend must confirm state before website provisioning becomes active. See the [runtime/recovery architecture and phased launch gap map](docs/hosting-runtime-foundation.md). Full custom PHP/database/assets/mail recovery and atomic rollback are not implemented by builder snapshots.

## Initial administrator and catalog seeding

Before any future upgrade, use the [offline recovery-material workflow](docs/offline-upgrade-recovery.md) to prepare and check rehearsal artifacts. This copies operator-staged bytes only; installer updates remain disabled until actual backup/restore and interruption acceptance is demonstrated.

There are no default administrator/customer credentials. The reviewed installer prompts for a sign-in email and hidden password and creates only the first administrator. `bin/seed.php` now seeds catalog/templates only; it never creates accounts. Manual development setup must provision an initial administrator through the stdin-only `bin/install-initial-admin.php` hash/identity helper with privately handled input, not a plaintext command argument. See [secret retirement and legacy recovery](docs/installer-secret-retirement.md).

## Notes

- Configure `MAIL_HOST`, `MAIL_IP`, and related `MAIL_*` values in `.env` so generated DNS guidance and connection settings match your deployment.
- Stripe checkout requires both `STRIPE_SECRET_KEY` and `STRIPE_WEBHOOK_SECRET`; without both values, unpaid invoices remain blocked from settlement.
- `NOTIFICATION_EMAIL_TRANSPORT=log` writes transactional email payloads to `storage/transactional-email.log`; switch to `mail` to use PHP mail transport.
- `OPERATOR_ALERT_EMAIL` enables outbound email dispatch for persisted operator alerts; alerts are always stored in-app regardless of email configuration.
- Auth throttling defaults can be tuned with `AUTH_LOGIN_RATE_LIMIT_*` and `AUTH_REGISTER_RATE_LIMIT_*` environment variables.
- `REGISTRAR_PROVIDER=simulated` is the default registrar mode and enables deterministic search/register/renew/sync flows without external API calls; set provider credentials when replacing with a real registrar adapter.
- `REGISTRAR_PROVIDER` supports `simulated` and `namesilo`; use `REGISTRAR_API_KEY` and optionally `REGISTRAR_NAMESILO_ENDPOINT` for Namesilo.
- Automatic SSL renewals default to one-third of the saved certificate lifetime remaining (half for certificates shorter than 10 days). Records with a known expiry but no usable issuance date use 10 days. A numeric SSL_RENEWAL_WINDOW_DAYS override (1–366) remains supported; set it to `auto` to use the adaptive default. Existing explicit values are not changed by upgrading. The admin certificate expiry review links to the latest failed renewal attempt; permanent failures also follow existing operator-alert configuration.
- SSL DNS-01 settings: `SSL_PROVIDER`, `SSL_WILDCARD_ENABLED`, `SSL_ACME_EMAIL`, `SSL_ACME_SERVER`, `SSL_CERTBOT_BIN`, `SSL_DNS_CREDENTIALS_FILE`, `SSL_DNS_PROPAGATION_SECONDS`, `SSL_FORCE_RENEWAL`.
- Authoritative DNS runtime settings: `DNS_RUNTIME_MODE`, `DNS_WEB_IPV4`, `DNS_BIND_ZONE_DIR`, `DNS_BIND_RELOAD_COMMAND`, `DNS_SOA_MNAME`, `DNS_SOA_RNAME`, `DNS_DEFAULT_TTL`.
  Before attaching websites in BIND mode, set `DNS_WEB_IPV4` to the actual website ingress IPv4 (installer: `INSTALLER_DNS_WEB_IPV4`). The control-panel hostname is not an ingress default. This setting does not rewrite previously saved targets or configure mail DNS.
- Backup offsite replication settings: `BACKUP_OFFSITE_ENABLED`, `BACKUP_OFFSITE_ENCRYPTION_KEY`, `BACKUP_OFFSITE_SFTP_HOST`, `BACKUP_OFFSITE_SFTP_PORT`, `BACKUP_OFFSITE_SFTP_USER`, `BACKUP_OFFSITE_SFTP_PASSWORD`, and `BACKUP_OFFSITE_SFTP_REMOTE_PATH`.
- `BACKUP_DAILY_ENABLED` controls scheduled daily backup sweep job creation.
- Offsite encryption uses OpenSSL-backed AES-256-GCM; keep the OpenSSL PHP extension enabled on appliance hosts when offsite replication is enabled.
- Offsite replication checks the local snapshot's recorded checksum and length before encrypting it. Create a fresh backup when older records have no verification metadata. If the transfer outcome is uncertain, the worker holds that copy for operator review instead of sending it again. The worker saves the encrypted payload's expected destination, byte count and SHA-256 before transfer; these remain available on held copies and do not by themselves confirm delivery. A saved offsite completion is not a restore test.
- The scheduler (`php bin/schedule.php`) queues billing renewals/collections plus delegation, registrar sync, DNS, SSL, mailbox reconciliation, and daily backup sweeps.
- Portable tests use synthetic fixtures and PDO SQLite where available; supported Linux and connected MariaDB acceptance are required separately.
- Current verification target is: `php bin/lint.php`, `php bin/test.php`, and `php bin/phpstan.php` (level 7, zero findings).
- GitHub Actions runs `php bin/lint.php` and `php bin/test.php` for pull requests and pushes to protected development branches.
- The code targets MySQL/MariaDB for deployment, in line with the project plan.
