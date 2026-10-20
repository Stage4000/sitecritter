# Hosting-only plan boundaries

`plans.builder_enabled = 0` now keeps custom hosting independent of the builder:

- Provisioning creates the website/service directories and metadata but does not create builder pages or revisions. Existing website files remain subject to the no-clobber provisioning checks.
- Customer builder routes reject hosting-only plans. Dashboard, service details and onboarding no longer direct these plans into the builder.
- Import upload and queued import execution both check the current plan before storing sources or changing website pages.
- Builder output synchronization leaves hosting-only files unchanged, including during backup metadata restoration.
- Suspension/reactivation requests and worker handlers reject hosting-only website services before mailbox holds, queue dispatch or lifecycle changes. Replacing an HTML homepage is not a safe way to suspend arbitrary PHP applications; a verified hosting runtime adapter is required. Such jobs fail visibly rather than reporting a successful suspension.

Builder-enabled plans retain their existing behavior. The plan flag is an entitlement, not an explicit per-site choice: custom content on builder-enabled plans still needs a separate ownership/enrollment model before the builder can safely coexist with arbitrary deployments. This increment does not infer or migrate that choice, delete existing revisions, or change plan assignments.

Changing a plan to hosting-only preserves any existing builder metadata and files, but removes builder access and automatic output regeneration until the plan is enabled again. Review existing customers and workflows before any live plan changes.

This is a source-level safety boundary, not a hosting runtime, content health check, full backup or migration-readiness claim. Current backup snapshots remain builder metadata/revisions rather than complete PHP/database/uploads/mail backups. Billing collection sweeps record `billing.suspension_blocked` in the audit log for unsupported hosting-only candidates and continue processing supported services. A runtime adapter and its failure/recovery acceptance remain release prerequisites.

Renewal payments still settle normally for previously billing-suspended hosting-only services. Automatic reactivation records `billing.reactivation_blocked` for those services, leaves their runtime unchanged, and continues queuing supported builder and email services on the same invoice. Operators must resolve blocked custom-site reactivation through a verified hosting runtime adapter; payment settlement is not a claim that the custom site was reactivated.
