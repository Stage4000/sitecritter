# Read-only site health and launch checklist

The customer website overview (`/services/{id}`) replaces its old setup-progress
score with evidence cards for the primary domain, HTTPS, saved publication and
backup coverage. Email-service onboarding is unchanged. The overview refreshes
the user's activation and roles and requires the customer role before the existing
`ServiceQueryService::forCustomer` ownership query. There is no new endpoint.

`SiteHealthChecklist` reads the same hydrated service detail as the existing
overview. `OnboardingService` supplies the existing service-setup explanation;
the shared website navigation retains the selected service. Every health action
is an anchor to that service's domain, SSL, website or backup section. These links
read details; the existing explicit action forms remain separate.

The screen never probes DNS, opens an HTTPS connection, dispatches a job or changes
DNS, certificates, publication, mail, backup or recovery settings. Provider timeout
work is therefore not introduced by this slice. Existing explicit checks remain
outside this read-only screen and their live-provider acceptance is not claimed.

## Evidence rules

- DNS uses the primary domain's `delegation_checked_at`, not a registrar sync time
  or a general update time. More than 24 hours is stale. A saved ready flag has
  no live probe provenance and remains unknown for live health. A recorded
  delegation mismatch is pending. Missing, invalid or future times are unknown.
- HTTPS binds the certificate to the primary domain. Failed, errored or expired
  records need attention; issuance requests are pending. Issuance time is shown
  as a record time, never as a successful HTTPS connection. Simulated issuance
  cannot establish live health. Issuance older than 24 hours is stale.
- Publication shows the saved draft, pending or failure outcome. A published flag
  does not establish public delivery or an accepted current release. Its recorded
  publication time is separate from verification; more than 24 hours is stale.
- A healthy **backup record** requires a completion within 48 hours, a stored
  path, declared website content with Builder metadata coverage, and the checksum
  and byte count metadata required by restore. Missing or invalid evidence stays
  unknown even on older records. A newer pending or failed attempt stays visible
  alongside the last completion time. Site Health only checks the saved record.
  File integrity and restore outcomes require separate verification. A checked
  release backup has its own coverage and requires a release identifier. Legacy
  metadata backups omit checked releases and their redirect rules. [Checked release recovery](builder-redirect-publication.md#repair-from-a-checked-release-backup)

All displayed record times are UTC. The freshness windows are conservative UI
review prompts, not provider SLAs or proof that an older publication stopped
working. There is no overall launch-ready score.

## Validation and boundaries

Focused PHP checks cover missing, invalid and future timestamps, primary-domain
binding, stale evidence, pending and failure outcomes, limited backup coverage,
UTC handling, escaped descriptions, current-role denial and actual tenant-scoped
SQL denial. Browser tests render the real overview and navigation using synthetic
records at 390px and 1280px, check keyboard reachability, visible focus, target
size, anchor destinations, site context and overflow, and intercept every request.
They are included in the existing hosted browser job.

These are source and synthetic-fixture checks. Live DNS/HTTPS, accepted public
delivery, backup-file integrity, a successful restore, human novice walkthroughs,
assistive technology, physical devices and other browsers remain unverified.
No migration, installation, provider activation, deployment or production release
is included. Existing migration 043 and backup/recovery/release holds remain.
