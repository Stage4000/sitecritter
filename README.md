# Unified Hosting Platform

This repository contains the first executable foundation for the unified hosting, billing, provisioning, and website builder platform described in [platform-development-plan.md](C:\Users\admin\OneDrive\Documents\2026%20SC\platform-development-plan.md).

## Included in this implementation

- modular PHP application skeleton
- authentication and role-aware navigation
- customer accounts
- products and plans
- order and invoice creation
- payment simulation for invoice settlement
- recurring subscriptions with renewal invoice generation and overdue collection sweeps
- shared service lifecycle records
- queue-backed provisioning jobs
- service detail pages with lifecycle timelines
- primary domain attachment and DNS guidance placeholders
- DNS preset generation and domain readiness flow
- queued SSL issuance and certificate status tracking
- manual backup jobs with restorable website snapshots and admin restore history
- builder MVP foundation with page CRUD, structured draft revisions, preview, and publish/unpublish
- starter template management for admins and template application for customer sites
- website-level builder settings for theme accent, footer text, SEO defaults, and business info
- media library basics for image uploads and image-backed builder sections
- contact form widgets with stored website submissions
- business email management with mailbox provisioning, forwarders, autoresponders, and mail DNS presets
- service suspend/reactivate operations with queue-backed website and mailbox holds
- customer-visible notification logs for billing and lifecycle events
- admin-triggered billing automation for renewals and collections
- staged site import jobs with raw-file retention and best-effort builder reconstruction
- job attempt logging for worker diagnostics
- audit logging
- Bootstrap-based customer and admin screens
- MySQL/MariaDB migration and seed scripts

## Stack

- PHP 8.2+
- MySQL or MariaDB
- Apache or PHP built-in server for development
- Bootstrap via CDN for the initial UI shell

## Quick start

1. Create a MySQL or MariaDB database.
2. Copy `.env.example` to `.env` or set equivalent environment variables.
3. Run the migration script:

```powershell
php bin/migrate.php
```

4. Seed baseline roles, admin user, and sample plans:

```powershell
php bin/seed.php
```

5. Start the application:

```powershell
php -S localhost:8000 -t public
```

6. Run the worker in a separate process:

```powershell
php bin/worker.php --once
```

7. Queue recurring maintenance sweeps:

```powershell
php bin/schedule.php
```

8. Run the repository lint checks:

```powershell
php bin/lint.php
```

## Ubuntu 24.04 appliance installer

The repository now includes an interactive full-host bootstrap at [install/ubuntu-24.04/bootstrap.sh](C:\Users\admin\OneDrive\Documents\2026%20SC\install\ubuntu-24.04\bootstrap.sh). It targets a fresh Ubuntu 24.04 LTS server, installs the Apache/PHP/MariaDB/DNS/mail runtime packages, downloads the application directly from a GitHub `main` branch tarball, renders the `.env`, Apache vhost, and systemd units, then runs migrations, seeds, and a post-install health check.

## Default seeded users

- Admin: `admin@example.com` / `ChangeMe123!`
- Customer: `owner@example.com` / `ChangeMe123!`

## Notes

- Configure `MAIL_HOST`, `MAIL_IP`, and related `MAIL_*` values in `.env` so generated DNS guidance and connection settings match your deployment.
- This environment does not currently expose a PDO driver, so local runtime verification here is limited to static PHP syntax checks.
- GitHub Actions runs `php bin/lint.php` and `php bin/test.php` for pull requests and pushes to protected development branches.
- The code targets MySQL/MariaDB for deployment, in line with the project plan.
