# sitecritter

Sitecritter rebuild 2026.

## Development plan

The unified platform scope and phased implementation requirements are documented for the development team in:

- [`docs/development-plan.md`](docs/development-plan.md)

## Phase 1 foundation prototype

This repository now includes a minimal PHP implementation of Phase 1 foundations:

- authentication basics (`/api/register`, `/api/login`)
- customer/plan/order/invoice/service records
- invoice visibility and payment endpoint (`/api/invoices`, `/api/invoices/pay`)
- asynchronous provisioning queue simulation (`/api/jobs/run-next`)
- admin queue visibility (`/api/admin/jobs`, `/admin/queue`)
- customer dashboard focused on plain-language outcomes (`/`)

Run locally:

```bash
php -S 127.0.0.1:8000 -t public public/index.php
```
