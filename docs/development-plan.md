# Unified Hosting, Billing, Provisioning, and Website Builder Platform

Primary audience: Development team

## Overview

This project is a self-hosted LAMP-based platform that replaces Clientexec, Plesk, and site.pro with one integrated system.

The platform must provide:

- Customer billing and service lifecycle management
- Website hosting and provisioning
- Drag-and-drop website building
- Website import capability from site.pro
- Domain, DNS, SSL, and email service management
- A simplified UX for non-technical users

The product must behave as one cohesive system with shared service state, shared authentication, shared customer records, and shared automation.

## Product goals

1. Replace Clientexec functionality with native billing, customer, order, and subscription management.
2. Replace Plesk functionality with native provisioning, hosting, email, DNS, and SSL handling.
3. Replace site.pro functionality with a native drag-and-drop website builder integrated with hosting.
4. Provide import/migration tooling for site.pro-hosted sites where technically possible.
5. Prioritize a non-technical customer UX.
6. Use a LAMP stack as the core platform.
7. Provision websites and related services directly without external hosting control panels.
8. Keep architecture modular for future multi-server and reseller support.

## Non-goals (initial release)

- Enterprise DevOps control panel feature parity
- Full low-level server administration for end users
- Every advanced hosting edge case
- One-to-one recreation of every Plesk/Clientexec feature
- Arbitrary third-party builder engines (outside import tooling)
- Generic cloud hosting orchestrator scope

## Primary users

1. End customers (small business users)
2. Internal staff/admins
3. Future reseller users (not v1 core, but must not be blocked architecturally)

## Core product principles

1. Unified system state
2. UX-first design
3. Automation-first provisioning
4. Layered complexity
5. Modularity
6. Operational clarity

## Technology requirements

### Primary stack

- OS: Ubuntu LTS
- Web server: Apache
- Backend: PHP
- Database: MySQL or MariaDB
- Frontend: HTML/CSS/JS (Bootstrap preferred)
- Job processing: PHP-driven queue/worker system
- Website builder foundation: GrapesJS or similar (heavily customized)

### Architecture expectations

- Monolith with strong internal modular boundaries is acceptable for v1
- Clear separation between UI, application logic, and infrastructure automation
- Background jobs for slow/failure-prone work
- Idempotent infrastructure actions where practical
- API-first internal design

## Core system modules and responsibilities

1. **Authentication and Identity**: login, reset, session, role/permission, optional staff MFA, auditable actions.
2. **Customer and Account Management**: customer profile, service ownership, contact/billing data, preferences.
3. **Billing and Subscription**: product/plan definitions, orders, recurring billing, invoices, payments, tax, suspension logic, gateway abstraction.
4. **Product Catalog / Service Definitions**: plan quotas/defaults/templates and add-ons without hardcoded provisioning behavior.
5. **Order and Provisioning Orchestration**: async provisioning, retries, status tracking, lifecycle states (`pending`, `provisioning`, `active`, `suspended`, `failed`, `terminated`).
6. **Website Hosting Provisioning**: hosting environment creation, vhost/domain binding, SSL trigger, suspension/unsuspension, controlled teardown/retention.
7. **Website Builder**: drag-and-drop editing, template support, page/navigation/media/style controls, draft/publish flow, SEO basics, form blocks.
8. **Template and Theme**: full-site/page/section templates, versioning, independent editing from live customer sites.
9. **Site.pro Import / Migration**: staged pipeline, source preservation, best-effort import modes, migration reporting.
10. **Domain Management**: domain attach/validate/assign flows tied to customer services.
11. **DNS Management**: zones/records (A, AAAA, CNAME, MX, TXT), presets, validation, simplified and advanced UX.
12. **Email Hosting**: mailbox lifecycle, aliases/forwarders/autoresponders, quotas, DNS dependencies, audit coverage.
13. **SSL / Certificate**: automated issuance/renewal, status visibility, clear failure reason reporting.
14. **Notification / Messaging**: event-driven template notifications and delivery logs.
15. **Backup and Restore**: scheduled backups, restore workflows, retention metadata visibility.
16. **Job Queue / Worker**: async job execution, retries, logging, status visibility, scale-ready queue design.
17. **Audit Logging and Observability**: structured, queryable logs for state changes and staff/admin actions.

## User experience requirements

### Customer UX priorities

- Use plain language over hosting jargon
- Organize by outcomes, not infrastructure objects
- Guided onboarding and clear status visibility
- One-click entry to builder/edit flows

Preferred language examples:

- “Start your website” (not “Create hosting account”)
- “Business email” (not “Mail service”)
- “Connect your domain” (not “Configure DNS zone”)
- “Publish changes” (not “Deploy web root”)

### Dashboard should clearly answer

- Is my website live?
- Is my domain connected?
- Is SSL working?
- Are there unpaid invoices?
- Are business emails set up?
- What should I do next?

### Recommended onboarding sequence

1. Account creation
2. Plan selection
3. Service purchase
4. Automatic provisioning
5. Template selection or site.pro import
6. Domain connection
7. Email setup
8. Content editing
9. Publish
10. Post-launch maintenance prompts

During step 4, users must see live progress states (for example: "Provisioning in progress", "Usually completes in 1-3 minutes", and clear retry/failure messaging).

### Staff/admin UX priorities

- Fast service/account search and management
- Provisioning queue visibility and diagnosis
- Efficient invoice/account actions
- Centralized template and builder controls
- Controlled advanced access without customer UX clutter

## Data model expectations

Core entities include:

- users, roles, customers/accounts
- products/plans, services, subscriptions
- invoices, payments
- domains, DNS zones/records
- websites, pages, templates, media/assets
- mailboxes, certificates
- jobs/tasks, notifications, audit logs
- migration/import jobs, backups

Relationship expectations:

- Customers own services
- Services map to plan/product definitions
- Website/domain/mail/DNS resources map back to services
- Billing maps subscriptions/invoices/payments to service lifecycle
- Builder data maps to websites
- Import jobs map to websites and source metadata

## Provisioning requirements

Initial provisioning actions:

- Create service record
- Allocate site identifier/path
- Create website directory structure
- Create database resources as needed
- Create vhost configuration
- Attach primary domain/subdomain
- Prepare DNS requirements
- Request SSL when eligible
- Initialize builder content from template/blank state
- Mark service active when complete

Suspension behavior must be explicit by service type:

- Website suspension disables public access while preserving data
- Panel access usually remains available unless explicitly disabled
- Email suspension policy is configurable
- DNS suspension behavior is explicitly defined

## Import/migration requirements

Site.pro import is required and should be adaptive:

- Full-fidelity import where possible
- Content-only fallback when exact reconstruction is impossible
- Readable migration result reports with partial success support
- Unsupported features clearly flagged
- Imported sites open directly in internal builder for cleanup

## Security requirements

- Secure password storage
- CSRF/XSS protection
- Strict input validation
- Safe file upload handling
- Permission checks on all resource boundaries
- Audit logging for staff actions
- Rate limiting for sensitive flows
- Secure secret storage for infrastructure credentials

Operational security requirements:

- Controlled privileged layers for provisioning operations
- No raw shell exposure through web handlers
- Centralized and validated infrastructure actions
- Clear separation between admin-only and customer-safe actions

## Scalability and future architecture

v1 can be single-server, but architecture must not block:

- Separating DNS, mail, or web workloads to other nodes
- Reseller scoping
- Geographic or per-cluster provisioning expansion

## Recommended internal layering

1. UI layer
2. Application layer
3. Infrastructure orchestration layer
4. Background execution layer
5. Persistence layer

Avoid embedding infrastructure shell logic directly in controllers/views.

## Phased implementation plan

### Phase 1: Core platform foundation

Objectives:

- Establish base data model
- Build authentication and user roles
- Build customer/account model
- Build product/plan model
- Build billing basics
- Build service lifecycle model
- Build job queue framework
- Build admin panel skeleton
- Build customer dashboard skeleton

Deliverables:

- Login/auth
- Customer accounts
- Basic products/plans
- Order creation
- Invoice generation basics
- Service records
- Background jobs
