**October 20, 2026 source readiness note:** The assessment below is historical and does not establish production readiness. Tenant runtime activation now requires an explicitly wired adapter; the default remains unavailable. See [runtime/recovery foundation and phased launch gates](docs/hosting-runtime-foundation.md) and [appliance installation/status](docs/appliance-installation.md). Real workload isolation, concurrent lifecycle fencing, full files/database/assets/mail recovery, atomic rollback and disposable appliance acceptance remain unproven.

**Current State Report (vs. [platform-development-plan.md](platform-development-plan.md))**  
Assessment date: April 24, 2026

I reviewed architecture, routes, services, installer rendering, and UI, then ran verification:
- `php bin/test.php`: 74 passed, 0 failed
- `php bin/lint.php`: 120 checked, 0 failed
- `php bin/phpstan.php`: 0 errors

**Phase Status**
1. **Phase 1 (Platform Foundation): Mostly complete**
   - Implemented: auth/roles, customers, catalog, orders/invoices, subscriptions, Stripe checkout/webhooks, queue, notifications, audit, admin/customer shells.
   - Stripe-only settlement is enforced in customer billing flows.
   - Evidence: [src/Services/AuthService.php](src/Services/AuthService.php), [src/Services/BillingService.php](src/Services/BillingService.php), [src/Services/JobQueue.php](src/Services/JobQueue.php), [src/Services/NotificationService.php](src/Services/NotificationService.php), [views/customer/dashboard.php](views/customer/dashboard.php).

2. **Phase 2 (Hosting & Lifecycle): Mostly complete (config-driven production adapters added)**
   - Implemented: provisioning flow, domain attach/register/renew/sync jobs, delegation checks, DNS reconciliation, SSL issuance/renewal jobs, suspend/reactivate with hold pages and email cascade.
   - Added real registrar adapter path (`namesilo`) with API parsing and injectable client.
   - Added ACME DNS-01 certificate service (certbot RFC2136 path) with apex + wildcard handling.
   - Added authoritative DNS runtime sync path via BIND zone rendering + reload.
   - Evidence: [src/Services/RegistrarService.php](src/Services/RegistrarService.php), [src/Services/AcmeDnsCertificateService.php](src/Services/AcmeDnsCertificateService.php), [src/Services/SslService.php](src/Services/SslService.php), [src/Services/BindZoneRenderer.php](src/Services/BindZoneRenderer.php), [src/Services/BindAuthoritativeDnsService.php](src/Services/BindAuthoritativeDnsService.php), [src/Services/DnsService.php](src/Services/DnsService.php).
   - Remaining gap: these adapters are configuration/host-dependent for live appliance activation (certbot credentials, BIND runtime wiring, registrar credentials), and currently rely on unit coverage rather than end-to-end appliance integration tests in this repo.

3. **Phase 3 (Builder MVP): Improved to visual section-order editing + responsive quality guardrails**
   - Implemented: page CRUD, revisions, preview/publish/unpublish, templates, assets, form capture.
   - Added drag-and-drop visual section ordering in page editor and persisted layout order in schema.
   - Preview/publish renderer now respects saved section order instead of fixed hardcoded order.
   - Added responsive guardrails that evaluate draft content per page, surface warnings/errors in the editor/index UI, and block publish on critical quality failures (hero/content/image heuristics).
   - Evidence: [src/Services/BuilderService.php](src/Services/BuilderService.php), [src/Services/BuilderSectionLayoutPolicy.php](src/Services/BuilderSectionLayoutPolicy.php), [src/Services/BuilderQualityPolicy.php](src/Services/BuilderQualityPolicy.php), [views/customer/builder-page-form.php](views/customer/builder-page-form.php), [views/customer/builder-index.php](views/customer/builder-index.php).
   - Remaining gap: editor is section-level drag/drop, not a full in-canvas freeform block editor with arbitrary component nesting. This does not conflict with the current quality goal; the new guardrails still enforce mobile/desktop-safe content patterns within the existing editor model.

4. **Phase 4 (Email & Service Unification): Partially complete**
   - Implemented: `email_service` child model, parent-child lifecycle coupling, mailbox/forwarder/autoresponder flows, mail DNS presets, mailbox reconciliation sweep.
   - Evidence: [src/Services/EmailService.php](src/Services/EmailService.php), [migrations/013_service_hierarchy.sql](migrations/013_service_hierarchy.sql).
   - Gap: mailbox runtime remains storage/metadata driven and not fully integrated with a production self-hosted mail auth/runtime stack.

5. **Phase 5 (Migration Framework): Early implementation**
   - Implemented: queued import jobs, raw artifact retention, parser/mapping/reporting, partial-success reporting.
   - Evidence: [src/Services/ImportService.php](src/Services/ImportService.php), [migrations/010_site_imports.sql](migrations/010_site_imports.sql).
   - Gap: fidelity remains limited for complex source formats/layout reconstruction.

6. **Phase 6 (UX & Operational Hardening): Partial**
   - Implemented: admin ops dashboard, job timelines/attempts, operator alerts, scheduled sweeps.
   - Evidence: [views/admin/dashboard.php](views/admin/dashboard.php), [src/Services/OperatorAlertService.php](src/Services/OperatorAlertService.php), [src/Services/AutomationSchedulePolicy.php](src/Services/AutomationSchedulePolicy.php).
   - Gaps: onboarding/runbooks/support tooling depth and tighter permission hardening are still in progress.

**Cross-Plan Observations**
- Installer/distribution model remains aligned: single bootstrap installer, GitHub release retrieval, env/config rendering, systemd units: [install/ubuntu-24.04/bootstrap.sh](install/ubuntu-24.04/bootstrap.sh), [src/Installer/InstallerRenderer.php](src/Installer/InstallerRenderer.php).
- Phase 2 runtime options are now exposed in config/installer (`SSL_*`, `DNS_*`, `REGISTRAR_*`) for real adapter activation.
- Core asynchronous orchestration rule is followed in practice (controllers queue work; workers execute).
- Data model coverage is broad, with remaining simplifications versus full plan depth in some entities and operational workflows.
- Security baseline is improved (including auth rate limiting), but MFA/delegated access and deeper ops hardening remain future work.

**Overall**
The platform now covers most plan-critical flows in code, with major Phase 2 integration gaps materially reduced and Phase 3 builder maturity improved via drag-and-drop section ordering plus publish-time quality guardrails. The largest remaining deltas are operational hardening and full production runtime integrations for email stack depth and appliance-level end-to-end validation.
