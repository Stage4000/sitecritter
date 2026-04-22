# Unified Hosting Platform Development Plan

## Purpose

This document translates the product scope into an implementation-oriented plan for the development team. It keeps the original goals intact while adding clearer architecture boundaries, data ownership guidance, phased delivery expectations, and early engineering decisions that should be made before feature work expands.

## Product Summary

The platform is a self-hosted LAMP application intended to replace three separate product categories with one integrated system:

- billing and service lifecycle management
- hosting provisioning and service operations
- drag-and-drop website building and migration

The product must behave as one cohesive application with:

- shared authentication
- shared customer records
- shared service state
- shared automation and job execution
- shared auditability and diagnostics

The primary user is a non-technical small-business customer who wants to launch and maintain a website, email, and domain from one interface without understanding hosting internals.

For v1, this platform is a full control plane rather than a workflow wrapper around third-party hosting products. It is expected to directly control website hosting, authoritative DNS, ACME-based SSL, and a self-hosted business email stack. In this model, `website_hosting` remains the parent service, `email_service` is a child add-on attached to the parent hosting service and its primary domain, and domain ownership and lifecycle authority remain centered on the hosting service. v1 should operate as a managed single-node appliance, use Stripe as the sole payment gateway, support one registrar integration for domain acquisition and renewal, store local restore points plus encrypted daily offsite backups, and notify customers through both the portal and transactional email. Distribution should be centered on a GitHub-hosted installer workflow where a single installer file can bootstrap the full application by downloading the required release payload, dependencies, and supporting files automatically, while prompting the operator only for configuration values that cannot be safely inferred.

## Primary Product Goals

1. Replace Clientexec with native billing, subscriptions, invoicing, payments, and lifecycle automation.
2. Replace Plesk with native provisioning, hosting operations, domain binding, DNS, SSL, and email management.
3. Replace site.pro with a native drag-and-drop builder and import pipeline.
4. Deliver a simplified UX organized around business tasks instead of server concepts.
5. Keep the architecture modular enough to support future multi-node and reseller expansion after the single-node v1 appliance is stable.

## Non-Goals for v1

- enterprise DevOps hosting workflows
- full root/server administration exposure to end users
- arbitrary third-party builder engines beyond import tooling
- advanced cloud orchestration
- full reseller feature set
- one-to-one feature parity with Plesk or Clientexec

## Recommended Architecture

v1 should be implemented as a modular monolith on LAMP, not as microservices. The system is operationally simpler that way, but internal boundaries still need to be strict. The explicit v1 operating target is a managed single-node appliance that runs the web application, worker, authoritative DNS, ACME automation, hosted site runtime, and self-hosted mail stack on one host. Multi-node separation is a future expansion path and should not be treated as a hidden v1 requirement.

Recommended layers:

1. Presentation layer
   - customer portal
   - admin/staff portal
   - internal JSON APIs for frontend interaction

2. Application layer
   - workflow orchestration
   - billing rules
   - Stripe webhook intake and billing event handling
   - service lifecycle rules
   - permission enforcement
   - module-to-module coordination
   - notification delivery coordination

3. Domain modules
   - auth
   - accounts
   - billing
   - catalog
   - services
   - provisioning
   - websites/builder
   - templates
   - domains
   - DNS
   - email
   - SSL
   - notifications
   - backups
   - migrations
   - audit/observability

4. Infrastructure orchestration layer
   - filesystem actions
   - vhost generation
   - database creation
   - installer bootstrap and release retrieval
   - registrar integration for one supported provider
   - authoritative DNS zone and record management
   - ACME certificate issuance and renewal
   - mail system actions
   - backup job execution
   - offsite backup replication

5. Background execution layer
   - queue
   - workers
   - retries
   - scheduled jobs
   - job event logging
   - operator alert dispatch

6. Persistence layer
   - MySQL or MariaDB for system records
   - filesystem/object-like storage for site assets and local restore points
   - encrypted offsite backup storage metadata

## Core Design Rule

No controller or UI handler should directly execute shell provisioning logic. Infrastructure work must go through a defined orchestration interface and almost always run asynchronously through jobs.

The v1 installer should follow the same rule: a single bootstrap installer file may orchestrate setup, but it must delegate application installation, dependency retrieval, configuration rendering, and privileged system actions through explicit installation steps rather than ad hoc shell composition.

## Canonical Shared Service Model

The service model is the foundation of the platform and should be defined first.

Each customer-facing purchasable unit should map to a `service` record with:

- owner account
- product/plan
- service type
- lifecycle state
- billing state linkage
- provisioning status
- operational metadata
- parent/child relationships where needed

Recommended service types for v1:

- website_hosting
- domain_service
- email_service
- addon

Recommended service lifecycle states:

- pending
- awaiting_payment
- queued
- provisioning
- active
- suspended
- failed
- terminating
- terminated

Recommended service traits:

- state changes must be auditable
- state transitions must be explicit
- billing-triggered transitions must be deterministic
- infrastructure completion should not be inferred from UI actions alone
- `email_service` must reference a parent `website_hosting` service in v1
- email add-ons cannot exist without an active parent hosting service
- suspension and reactivation of the parent hosting service must cascade to the email add-on

## Suggested Module Ownership

### Auth and Identity

Owns:

- users
- credentials
- sessions
- MFA state
- roles and permissions

Key rules:

- customer, staff, and admin roles must be distinct
- delegated access should be considered in schema design even if not exposed in v1

### Accounts and Customers

Owns:

- customer profiles
- contacts
- billing contact data
- notification preferences
- account status

Key rules:

- customer is the top-level business owner object
- services attach to customer accounts, not directly to login identities

### Catalog

Owns:

- products
- plans
- quotas
- add-ons
- defaults used by provisioning

Key rules:

- plan behavior must be configuration-driven
- provisioning should consume a normalized service definition, not raw pricing records

### Billing

Owns:

- orders
- subscriptions
- invoices
- payments
- credits
- tax calculation hooks
- billing notices

Key rules:

- billing events are authoritative triggers for lifecycle changes
- payment gateway adapters must be isolated from billing rules
- Stripe is the sole v1 payment gateway for cards, webhooks, and payment lifecycle authority
- Stripe webhook confirmation and scheduled billing runs are operational inputs for activation, overdue handling, suspension, and reactivation

### Services and Lifecycle

Owns:

- service state machine
- lifecycle transitions
- suspension/reactivation rules
- service-event history

Key rules:

- centralize lifecycle transitions here instead of scattering them across billing or provisioning code
- hard suspend means public website interception to a suspension page plus full mailbox access disablement
- reactivation restores the last published website output and mailbox access from preserved state

### Provisioning

Owns:

- provisioning requests
- execution plans
- step status
- retries
- final activation and failure handling

Key rules:

- provisioning is asynchronous
- each action step should be independently logged
- retries must be safe

### Websites and Builder

Owns:

- sites
- pages
- content nodes
- theme settings
- media
- publish state
- preview state

Key rules:

- internal content schema must be stable before serious import work begins
- site content storage must not be tied to a builder vendor format

### Templates

Owns:

- starter sites
- page templates
- reusable blocks
- template versions

Key rules:

- template updates must never silently mutate live customer sites

### Domains, DNS, SSL, Email

These can be separate modules with shared coordination through application services.

Each should own its own state:

- domains: registration, renewal, assignment, and readiness
- DNS: authoritative zones, records, reconciliation, and validation
- SSL: certificate request, status, renewal, binding
- email: mailboxes, forwarders, autoresponders, quotas, suspension, onboarding, and credentials lifecycle

Operational rules:

- one registrar integration is supported in v1 for search, purchase, renewal, and domain sync
- authoritative DNS remains owned by the platform after registration or delegation
- public website, SSL, and email lifecycle authority remain centered on the parent `website_hosting` service
- standalone email products remain out of scope for v1 even when registrar integration is present

### Migrations

Owns:

- source ingestion
- parser results
- mapping steps
- migration reports
- raw artifacts for troubleshooting

## Suggested Data Model

At minimum, plan for the following core tables or entities:

- users
- roles
- user_role_assignments
- customers
- customer_contacts
- products
- plans
- plan_entitlements
- orders
- order_items
- subscriptions
- invoices
- invoice_items
- payments
- services
- service_events
- provisioning_jobs
- provisioning_steps
- websites
- website_pages
- website_page_revisions
- website_assets
- templates
- template_versions
- domains
- domain_bindings
- dns_zones
- dns_records
- mail_domains
- mailboxes
- mailbox_aliases
- certificates
- jobs
- job_attempts
- notifications
- notification_deliveries
- migrations
- migration_artifacts
- backups
- audit_logs

Important relationships:

- a customer owns many services
- a service references one product/plan definition
- a website belongs to a service
- a primary domain is owned by the parent `website_hosting` service and may be consumed by child email add-on services
- a subscription links recurring billing to one or more services
- invoices and payments must preserve traceability to services and subscriptions
- registrar, DNS, SSL, billing, and notification records must preserve traceability back to the owning service family

## Infrastructure Orchestration Contract

Define a narrow internal interface early. The application should request desired outcomes, not compose shell commands ad hoc.

Recommended orchestration responsibilities:

- installRelease(installerContext)
- downloadReleaseBundle(version, targetPath)
- installRuntimeDependencies(installerContext)
- collectConfiguration(installerContext)
- renderConfiguration(configValues)
- validateInstallation(installerContext)
- provisionWebsite(serviceId)
- publishWebsite(serviceId)
- suspendWebsite(serviceId)
- reactivateWebsite(serviceId)
- registerDomain(customerId, searchRequest)
- renewDomain(domainId)
- syncRegistrarDomain(domainId)
- createAuthoritativeZone(serviceId, domainId)
- verifyNameserverDelegation(domainId)
- upsertDnsRecords(domainId, recordSet)
- issueCertificate(serviceId, domainId, coverage)
- renewCertificate(certificateId)
- provisionEmailService(serviceId)
- provisionMailbox(serviceId, mailboxId)
- suspendMailboxAccess(mailboxId)
- reactivateMailboxAccess(mailboxId)
- reconcileMailboxState(serviceId)
- applyServiceHold(serviceId)
- releaseServiceHold(serviceId)
- createBackup(serviceId)
- replicateBackupOffsite(backupId)
- restoreBackup(serviceId, backupId)
- notifyCustomer(eventId)

Implementation guidance:

- each operation should emit structured events
- each operation should accept idempotency keys or infer them from job/service state
- shell and system actions should live behind infrastructure adapters
- workers should record stdout/stderr summaries in a structured form rather than raw dumps only
- DNS changes must be applied by the platform itself rather than rendered only as customer guidance
- SSL issuance and renewal must be automated through DNS-based validation using the platform's authoritative DNS
- mailbox state in the application must match real mailbox access state in the self-hosted mail stack
- every orchestration step must be idempotent, step-logged, and repairable through staff tooling
- offsite backup replication must occur after successful local backup completion on a daily schedule
- customer-visible lifecycle events must be emitted for both in-app activity feeds and transactional email delivery
- the installer must support a GitHub-based distribution flow where the operator needs only the installer file and network access to retrieve the rest of the release payload
- the installer should automate dependency and file retrieval as far as possible, prompting the operator only for required configuration inputs such as hostname, database credentials, mail settings, Stripe keys, and registrar credentials when those values cannot be inferred

## Installer and Distribution Model

v1 should include an explicit installation path suitable for GitHub distribution and operator-led appliance setup.

Installer requirements:

- one bootstrap installer file can be downloaded or copied independently from the GitHub repository
- the installer retrieves the correct tagged release bundle, supporting files, and dependency manifests automatically from GitHub
- the installer installs or verifies required runtime dependencies before application bootstrap continues
- the installer creates the application directory structure, downloads the release payload, and renders initial configuration
- the installer prompts interactively for only the configuration values that cannot be discovered or safely defaulted
- the installer validates connectivity and prerequisites before finalizing setup
- the installer records installation progress and failures in a way that can be retried safely

Operational expectations:

- GitHub is the source of truth for installer distribution and release payload retrieval in v1
- the installer should prefer safe defaults and environment inspection over excessive questioning
- installation should remain operator-driven for privileged host changes, but the workflow should be as automatic as possible once required inputs are provided
- the installer must support repeatable setup on a clean single-node host without requiring a full repository checkout

## Runtime and Operational Contracts

The following contracts should be treated as v1 implementation constraints across the entire system:

- runtime contract: one managed appliance host for the web app, worker, DNS, ACME automation, hosted site runtime, and mail stack
- installer contract: a single GitHub-distributed bootstrap installer file can fetch and install the full release plus dependencies automatically
- billing contract: Stripe is the sole v1 payment gateway and webhook authority
- notification contract: critical customer lifecycle events are surfaced in-app and sent by transactional email
- backup contract: daily local plus offsite encrypted backups with operator-driven service restore
- domain contract: one supported registrar integration plus platform-authoritative DNS
- observability contract: built-in dashboards, step logs, job timelines, and actionable failure alerts
- cadence contract: the platform must define concrete operational cadences for queue pickup, billing runs, backup execution, delegation checks, DNS reconciliation, mailbox reconciliation, and certificate renewal checks

## Website Builder Recommendation

Use GrapesJS only as an editing foundation, not as the final source-of-truth format.

Recommended internal builder model:

- `websites`
  - site-level settings, theme, SEO defaults, business info
- `website_pages`
  - slug, title, SEO fields, publish state
- `website_page_revisions`
  - versioned structured content document
- `website_assets`
  - images, uploads, metadata
- `template_versions`
  - structured template snapshots

Recommended content primitives:

- section
- row
- column
- heading
- text
- button
- image
- gallery
- form
- map
- embed
- spacer
- social_links
- business_info
- navigation
- footer

Recommended schema characteristics:

- structured JSON document per page revision
- explicit component type names
- explicit props and style tokens
- stable IDs for nodes
- separation between content values and theme tokens where practical

This is important because:

- publishing becomes deterministic
- imports can map into a stable internal format
- templates can be versioned cleanly
- rendering can later evolve independently from editor internals

## Site.pro Migration Strategy

Build migration as a staged pipeline:

1. source acquisition
   - import available export package, raw files, or accessible source data

2. source parsing
   - detect version/source format
   - extract pages, assets, navigation, components, metadata

3. normalization
   - convert source artifacts into an intermediate canonical import model

4. mapping
   - map normalized content into internal builder primitives

5. asset ingestion
   - import images and media into internal storage

6. report generation
   - summarize imported, partial, and unsupported items

7. post-import editing
   - open the result directly in the internal builder for cleanup

Important implementation rule:

Preserve raw source artifacts and parsed intermediate output. Do not make migration a black box. Troubleshooting will otherwise become expensive and slow.

## Job Queue and Reliability Requirements

The queue system is operationally central. Treat it as a core platform feature, not a utility.

Required behavior:

- named job types
- per-job payload validation
- retries with explicit backoff rules
- dead-letter or terminal failure state
- idempotent handlers where practical
- structured logs for every attempt
- user-visible status for customer-safe workflows
- admin-visible diagnostics for failed workflows

Recommended initial job types:

- order provisioning
- website provisioning
- registrar domain sync
- domain verification
- SSL issuance
- DNS sync
- mailbox provisioning
- mailbox reconciliation
- backup execution
- offsite backup replication
- scheduled billing runs
- Stripe webhook reconciliation
- reminder delivery
- migration execution
- operator alert delivery

Recommended v1 cadences:

- queue pickup: continuous worker polling with near-real-time pickup under normal conditions
- billing jobs: scheduled daily renewal and collections sweeps, with Stripe webhooks processed on receipt
- backup jobs: daily local backup execution followed by encrypted offsite replication
- nameserver delegation checks: recurring checks for pending domains until activation
- DNS reconciliation: scheduled consistency checks for authoritative zones and records
- mailbox reconciliation: scheduled verification that platform mailbox state matches the self-hosted mail system
- certificate renewal checks: daily renewal scans with renewal attempted before certificates enter the final 30-day window

## Security Baseline

Must-have controls from the beginning:

- password hashing with modern defaults
- CSRF protection
- output encoding and XSS prevention
- strict authorization checks on all resource access
- upload validation and storage isolation
- rate limiting for auth and sensitive workflows
- secret storage outside web root
- staff action auditing
- privileged infrastructure actions behind restricted worker paths

Operationally:

- the web application should not require broad shell privileges
- use a controlled privileged execution boundary for infrastructure actions
- keep customer-safe actions separate from admin-only operational actions
- shared-host tenant safety must rely on per-service filesystem isolation, ownership enforcement, upload isolation, and audited privileged operations
- privileged actions must run only through controlled worker paths and never directly from controllers
- local restore points and offsite backups must be restorable at the service level by operators
- staff must have built-in dashboards, job timelines, step logs, and failure alerts for provisioning, DNS, SSL, mail, backup, and billing exceptions

## Recommended Phase Plan

### Phase 1: Platform Foundation

Scope:

- auth and roles
- accounts/customers
- products/plans
- services model
- orders and invoice basics
- Stripe integration foundations and webhook handling
- installer bootstrap workflow for GitHub-hosted release distribution
- queue foundation
- notification delivery foundations for in-app activity and transactional email
- audit log foundation
- admin and customer shell UIs

Exit criteria:

- a customer can create an account
- staff can create products/plans
- an order can produce a service record
- invoices can be created and tracked
- Stripe payment and webhook events can drive billing state changes
- an operator can install the platform from a single GitHub-distributed installer file and complete required configuration prompts successfully
- service events are logged
- background jobs can be queued, monitored, and surfaced in operational dashboards

### Phase 2: Hosting and Lifecycle

Scope:

- single registrar integration for domain purchase, renewal, and sync
- website filesystem provisioning under a platform-controlled site root
- authoritative DNS zone creation for attached domains
- nameserver delegation verification before domain activation
- automatic authoritative record creation for apex, `www`, and ACME support
- ACME DNS-01 certificate issuance and renewal for apex plus wildcard coverage
- explicit lifecycle transitions from payment through provisioning, activation, suspension, reactivation, and failure recovery
- hard suspend behavior that replaces the live site with a suspension page
- recurring delegation checks, DNS reconciliation, and certificate renewal monitoring
- staff-visible provisioning step history and rerun diagnostics

Exit criteria:

- a paid website order provisions website storage and publish target automatically after Stripe-backed payment confirmation
- a customer can register or attach a primary domain and have it synchronized with the platform's authoritative DNS
- attaching a primary domain creates a platform-controlled authoritative DNS zone
- a domain becomes active only after nameserver delegation is verified
- the platform automatically issues and tracks an apex plus wildcard certificate using ACME DNS-01
- suspension replaces the public site with a hold page and reactivation restores the last published output
- staff can inspect failed provisioning steps and rerun failed operations safely

### Phase 3: Builder MVP

Scope:

- site/page data structures
- visual editor integration
- templates
- media library basics
- publish workflow
- responsive preview

Exit criteria:

- a customer can choose a template or start blank
- edit multiple pages
- publish changes to their hosted site
- manage basic navigation and assets

### Phase 4: Email and Service Unification

Scope:

- email service as a hosting add-on bound to the parent hosting service domain
- self-hosted mailbox lifecycle with real mailbox storage and auth state
- v1 email features limited to mailbox provisioning, forwarders, autoresponders, password reset, quota assignment, and status changes
- automatic mail DNS record management through platform-authoritative DNS
- platform-generated SPF, DKIM, DMARC, MX, and autoconfig records
- hard suspend behavior that disables mailbox login, sending, and receiving while preserving recoverable mailbox state
- parent-child lifecycle coupling so billing or staff holds on hosting cascade to email access
- customer onboarding that shows mailbox setup readiness, domain state, and connection settings from actual platform state
- operator recovery workflows for mailbox provisioning failure, reconciliation drift, and restore-driven reactivation

Exit criteria:

- a customer can provision at least one mailbox on an active hosting service domain
- mail DNS records are created automatically in the platform DNS zone
- mailbox status in the portal matches real mailbox access state
- forwarders and autoresponders are customer-manageable
- the registrar-to-DNS-to-mail onboarding path is understandable to non-technical customers
- suspending the parent hosting service disables related mailbox access and reactivation restores it
- staff can inspect mailbox provisioning failures and recover from them without direct server spelunking

### Phase 5: Migration Framework

Scope:

- ingestion
- parser isolation
- canonical import model
- mapping pipeline
- migration reporting
- staff troubleshooting tools

Exit criteria:

- partial import is operational
- pages, text, images, and navigation import where available
- unsupported features are clearly reported

### Phase 6: UX and Operational Hardening

Scope:

- onboarding polish
- clearer status messaging
- queue visibility improvements
- permission tightening
- recovery tooling
- support tooling
- operational dashboards, alerts, and operator runbooks for the single-node appliance

Exit criteria:

- non-technical onboarding is linear and understandable
- admins can diagnose failures without server spelunking
- support staff can follow operator runbooks for provisioning, suspend/reactivate, backup restore, and mail recovery
- core workflows are logged and supportable

## MVP Definition

The MVP should support this end-to-end path:

1. customer signs up
2. an operator installs the platform from the single GitHub-distributed installer file
3. the installer retrieves the release payload, dependencies, and supporting files automatically
4. the operator provides only the required configuration inputs the installer cannot infer
5. customer purchases a website plan and pays through Stripe
6. customer registers or manages a domain through the supported registrar integration
7. the platform provisions hosting automatically
8. the platform manages authoritative DNS delegation and verification
9. platform enables SSL
10. customer picks a template or starts blank
11. customer edits site content in the builder
12. customer creates a business email account
13. customer receives critical lifecycle notices in-app and by transactional email
14. staff can see operational state and recover failures from one interface
15. customer publishes and updates the site from one interface

## High-Risk Areas and Required Mitigations

### 1. Service lifecycle ambiguity

Risk:

Billing, provisioning, and operational state can drift if there is no single lifecycle authority.

Mitigation:

- central state machine for services
- explicit transition rules
- service-event log as the system-of-record trail

### 2. Provisioning fragility

Risk:

Infrastructure work fails in messy ways and may leave partial state behind.

Mitigation:

- step-based provisioning records
- idempotent operations
- retry strategy
- cleanup and re-run tooling for staff

### 3. Builder scope creep

Risk:

The editor becomes overloaded and never reaches a usable MVP.

Mitigation:

- constrain v1 components
- prioritize onboarding simplicity over advanced design freedom
- defer code editing, advanced animation, ecommerce, and heavy app-like behavior

### 4. Site.pro import fidelity

Risk:

Exact layout reconstruction may be impossible or unstable.

Mitigation:

- define a canonical import model
- preserve raw source
- support partial-success outcomes
- present readable migration reports

### 5. Email operational complexity

Risk:

Mailbox operations, DNS dependencies, and deliverability issues can create support burden.

Mitigation:

- simplify v1 scope
- keep mailbox lifecycle tightly coupled to service policy
- expose mail setup requirements in plain language
- use built-in dashboards and failure alerts to surface mail provisioning and deliverability issues quickly

## Resolved v1 Operating Decisions

These decisions are no longer open for v1 and should be treated as implementation constraints:

1. Platform control model
   - v1 is a full control plane for hosting, DNS, SSL, and self-hosted business email.

2. Runtime topology
   - v1 runs as a managed single-node appliance with future multi-node expansion deferred.

3. DNS authority model
   - v1 uses platform-authoritative DNS rather than external provider synchronization as the primary automation path.

4. Mail stack choice
   - v1 uses a self-hosted mail stack governed by platform state.

5. SSL model
   - v1 uses ACME DNS-01 with apex plus wildcard certificate coverage.

6. Service packaging
   - business email is a hosting add-on bound to a parent `website_hosting` service and its primary domain.

7. Suspension policy
   - v1 uses hard suspend for website and email, replacing the public site with a hold page and disabling mailbox access until reactivation.

8. Billing gateway
   - Stripe is the sole v1 payment gateway and webhook authority.

9. Backup posture
   - v1 stores local restore points and encrypted daily offsite backups.

10. Isolation model
   - v1 uses a shared runtime with per-service filesystem isolation and controlled privileged operations.

11. Observability
   - v1 includes built-in dashboards, job timelines, step logs, and actionable failure alerts.

12. Domain scope
   - v1 includes one registrar integration for domain acquisition, renewal, and sync.

13. Customer notices
   - critical billing, provisioning, suspension, reactivation, backup, and mailbox events are delivered in-app and by transactional email.

14. Distribution model
   - v1 uses a GitHub-hosted bootstrap installer where one installer file can retrieve and install the full release automatically.

## Remaining Open Technical Decisions to Resolve Early

These should still be decided before implementation spreads further:

1. Builder renderer strategy
   - static file publish, PHP-rendered pages, or hybrid rendering pipeline.

## Phase 2 and Phase 4 Scenario Checks

The tightened Phase 2 and Phase 4 scope should clearly support the following operational stories:

1. Customer hosting activation
   - operator installs the platform from the GitHub-distributed installer and completes required setup prompts
   - customer buys or manages a domain through the supported registrar
   - customer pays for hosting through Stripe
   - platform provisions the site
   - customer delegates nameservers
   - platform verifies delegation
   - platform issues the certificate
   - customer publishes the site

2. Customer email activation
   - customer adds email to hosting
   - platform creates authoritative mail records
   - customer provisions a mailbox
   - mailbox becomes active with real connection settings
   - customer receives onboarding details in the portal and by transactional email

3. Overdue hard suspend
   - Stripe payment failure and scheduled collections handling trigger hard suspend
   - customer receives in-app and transactional email notices
   - the public website shows a suspension state
   - mailbox access is disabled
   - the audit trail remains visible to staff

4. Paid reactivation
   - customer pays overdue billing
   - service reactivates
   - the published website returns
   - mailbox access is restored

5. Mid-flight failure recovery
   - website provisioning or mailbox creation fails mid-flight
   - staff can inspect step-level diagnostics
   - staff can rerun failed operations safely

6. Backup and restore recovery
   - local backup is created
   - encrypted offsite replication completes
   - operator restores the service from a known restore point
   - website and mailbox state return in a supportable way

7. Billing failure visibility
   - Stripe payment failure is visible to staff in dashboards and timelines
   - the customer receives clear billing and lifecycle notices
   - suspension and later reactivation occur without conflicting operational language

8. Installer bootstrap
   - operator starts with only the installer file
   - installer retrieves the release payload and dependencies from GitHub automatically
   - installer prompts only for required configuration values
   - installation completes in a repeatable way on a clean single-node host

## Assumptions and Defaults for Tightened v1 Scope

- v1 supports one authoritative DNS implementation owned by the platform; multi-provider DNS support is out of scope for these phases
- v1 supports one registrar integration and one payment gateway
- v1 email scope excludes aliases, catch-alls, advanced routing, reseller mail management, and multi-tenant provider abstraction
- hard suspend means website traffic is intercepted to a suspension page and mailbox login, sending, and receiving are fully disabled until reactivation
- ACME automation is DNS-driven by default; HTTP-based certificate validation is not part of the v1 phase definition
- email add-ons depend on an active hosting service and its primary managed domain; standalone email products are deferred
- offsite backups are required for disaster recovery, but restores remain operator-driven rather than self-service
- observability and alerting are in-product operational features rather than outsourced requirements
- the installer is expected to fetch the release bundle and supporting files directly from GitHub rather than requiring a full repository clone
- installer prompts are limited to configuration inputs that are operationally necessary and cannot be derived automatically

## Recommended First Engineering Milestones

The team should not start with the builder UI. Start with the platform backbone.

### Milestone A: Core domain model

Produce:

- entity map
- service state machine
- billing-to-service transition rules
- initial schema draft

### Milestone B: Orchestration contract

Produce:

- provisioning interface definitions
- job payload schemas
- step/event model
- error handling conventions

### Milestone C: Admin operational skeleton

Produce:

- service detail view
- job status view
- audit/event timeline
- basic product and plan management

### Milestone D: Website content schema

Produce:

- page document schema
- component type registry
- template version model
- publish/revision model

Only after these are stable should builder UI work and migration work accelerate.

## Delivery Guidance

For implementation discipline:

- keep UI vocabulary non-technical
- keep infrastructure actions asynchronous
- make all major workflows observable
- define concrete operational cadences instead of best-effort timing language
- keep service ownership and lifecycle logic centralized
- define module boundaries before chasing feature breadth

## Definition of Success

The platform is successful when:

- a customer can launch a site without staff intervention in normal cases
- a customer can register, bill, provision, publish, and operate a site and email service from one managed control plane
- billing, hosting, builder, DNS, SSL, and email live in one coherent system
- staff can diagnose failures from internal tooling, receive actionable alerts, and restore affected services without server spelunking
- the platform no longer depends on Clientexec, Plesk, or site.pro for core workflows
- site.pro migrations succeed either directly or as assisted best-effort imports
- non-technical users can maintain websites and email without learning hosting internals

## Immediate Next Documents to Produce

After this plan, the most valuable follow-up artifacts are:

1. system architecture diagram
2. initial ERD / schema draft
3. service lifecycle state machine
4. provisioning orchestration interface spec
5. installer bootstrap and distribution spec
6. builder content schema spec
7. MVP backlog with epics and acceptance criteria
