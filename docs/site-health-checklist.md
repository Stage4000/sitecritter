# Read-only site health and launch checklist

The customer website overview (`/services/{id}`) replaces its old setup-progress
score with evidence cards for the primary domain, HTTPS, saved publication and
backup coverage. Email-service onboarding is unchanged. The overview refreshes
the user's activation and roles and requires the customer role before the existing
`ServiceQueryService::forCustomer` ownership query. There is no new endpoint. The launch checklist also offers copyable plain text
with saved statuses, applicable UTC record times and a next step label. It
omits addresses, links, identifiers and detailed observations so owners can
share the summary without copying their private workspace. It works without
JavaScript, sends nothing, and does not assess live delivery or restore ability.

`SiteHealthChecklist` reads the same hydrated service detail as the existing
overview. `OnboardingService` supplies the existing service-setup explanation;
the shared website navigation retains the selected service. Every health action
is an anchor to that service's domain, SSL, website or backup section. These links
read details; the existing explicit action forms remain separate.

The screen never probes DNS, opens an HTTPS connection, dispatches a job or changes
DNS, certificates, publication, mail, backup or recovery settings. Provider timeout
work is therefore not introduced by this slice. Existing explicit checks remain
outside this read-only screen and their live-provider acceptance is not claimed.

Only an authorized, direct customer session gets a connection-workspace link
from the launch checklist. Held or inactive hosting offers saved connection
history, not a new-check prompt or an actionable previous observation. A
restricted view can still use the saved launch checklist but does not expose
a connection link or an owner-only observation. The actual connection-route
permissions and fresh-check requirements are unchanged.

## Reviewing a site after publication

Follow **View launch checklist** from the publish review or open **Launch
checklist** on the website overview. Check the website name first. The action
beside the selected pages comes from the existing priority rules. A recorded
selection alone cannot tell you which pages visitors can reach.

Use **Walk through checks** to review one record at a time, or jump directly to
any check from the overview. The guide uses the same records, dates, links and
backup warnings as the page. **Pages** includes **Compare saved pages** when
the current owner has a matching selection. Privileged links stay out of
restricted sessions. Custom hosting shows its delivery record instead.

**View summary** opens the next step and the text you can share. **Copy
summary** writes only that text to the clipboard on request. If the browser
blocks copying, use the selected text and the device’s Copy command. Without
JavaScript, open **Copy a launch summary** and select the text manually.

Use **Escape** to return to the control that opened the guide. The guide
doesn't save progress, contact a provider or sign off any check. The original
links, status explanations and manual checks remain usable without the guide.

## Evidence rules

An active delivery hold takes precedence over launch reminders and past
publication. During suspension, reactivation, or an inherited hold, the guide
withholds the saved address and places the service status first without
exposing its reason. DNS, certificate and backup histories remain visible.

- DNS reports the primary domain's `delegation_checked_at` as the last delegation
  check. Live verification is unavailable. A check over 24 hours old is stale,
  with its saved outcome still visible. A recent mismatch is pending, and a
  recent match means a DNS lookup returned the expected nameservers, not that
  the registrar's parent delegation or every intended authority was checked.
  The successful lookup notice uses the same distinction. Missing, invalid or future times
  are unknown.
- HTTPS binds the certificate to the primary domain. Failed, errored or expired
  records need attention; issuance requests are pending. Issuance time is shown
  as a record time, never as a successful HTTPS connection. Simulated issuance
  cannot establish live health. Issuance older than 24 hours is stale unless a more
  urgent saved certificate condition applies. A matching active primary-domain
  certificate expiring within 30 days shows its saved UTC expiry and exact
  record. For active certificates managed by the configured ACME provider,
  that notice explains whether the configured renewal window has opened only
  when the saved hosting and primary domain states qualify for the renewal
  sweep. Otherwise the expiry remains actionable; verify domain setup before
  relying on automatic renewal. Routine expiry information is not a launch blocker. A saved failure, expired
  record, or at most one day remaining still warrants review. If automatic
  management cannot be established from configuration, the early reminder
  remains. This does not establish a running worker, successful renewal, or
  the certificate served to visitors. The staff review window is unchanged.
- Publication shows saved drafts, pending work, failures and explicit withdrawal.
  The withdrawal record carries its own label and timestamp. A saved published
  flag leaves live delivery unknown. A saved publication over 24 hours old is stale.
  Active custom hosting, including service records with no Builder website row,
  shows Website delivery as unknown rather than implying that publishing is required.
  The manual guide can show a saved address only for a canonical primary domain
  with a current matching certificate record. The address is not a live test.
  When a fresh saved check for that exact primary domain reports a DNS or HTTPS
  failure, the guide links to the saved check instead of offering the address.
  A recent HTTPS check can also suppress the address if the observed certificate
  has since expired. That does not mean the site still serves the same certificate.
  Old checks, upcoming expiry, and verification-file-only failures do not suppress
  the manual URL.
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

The **Review first** cue now appears directly below the checklist introduction,
with the selected saved check's explanation and direct site-scoped action. A
custom website's files and application database need a separate backup and
restore plan when the recorded backup is **Not covered**. When the next step
would otherwise be **See what visitors see**, the checklist instead leads with
**Make a separate backup before sharing** and still links to the manual checks.
When another setup or review step takes priority, the backup guidance appears
separately under **Also check before launch**.
Missing verification remains **Unknown** in the checklist; neither notice is
a launch-ready claim.

The website connection workspace links directly back to the same site's launch
checklist from the page header. Returning opens the saved overview without
starting a connection check or changing any records.

## Validation and boundaries

Focused PHP checks cover missing, invalid and future timestamps, primary-domain
binding, stale evidence, pending and failure outcomes, limited backup coverage,
UTC handling, escaped descriptions, current-role denial and actual tenant-scoped
SQL denial. Browser tests render the real overview and navigation using synthetic
records at 390px and 1280px, check keyboard reachability, visible focus, target
size, anchor destinations, site context and overflow, and intercept every request.
The same browser job runs the guided review at 320, 390, 768, 1200 and 1440
pixels. Tests cover keyboard and touch, both themes, short screens, forced
colors, doubled text, browser history, disclosure state, clipboard failure
and the unenhanced checklist. The fixtures exercise actual service-detail
output, including owners, preview sessions, support sessions and held sites.

These are source and synthetic-fixture checks. Live DNS/HTTPS, accepted public
delivery, backup-file integrity, a successful restore, human novice walkthroughs,
assistive technology, physical devices and other browsers remain unverified.
No migration, installation, provider activation, deployment or production release
is included. Existing migration 043 and backup/recovery/release holds remain.

For a direct owner of an active hosting service, **Last saved connection check**
also shows the three separately recorded DNS, HTTPS and verification-file
outcomes. It uses only the newest settled attempt for the exact current target
and verification file, marks observations older than 15 minutes, and withholds
results during a newer unsettled attempt or a service hold. The overview reads
saved state only. It does not run another check, display any proof or raw
diagnostic data, or change the existing Site Health status badges or launch
gates. Use the same site's connection workspace for detail or a new check.

## Real certificate record validity

The Certbot worker records its leaf certificate’s start and expiry in UTC.
A successful Certbot exit alone does not mark an HTTPS request active or a
renewal complete. If the leaf is missing, unreadable, invalid, expired or not
yet valid, the job can be investigated without replacing the saved active
certificate record or claiming a new expiry. Initial requests remain pending.
The worker must be able to read the public certificate chain and its path;
this check does not read private keys. Treat the dates as saved evidence,
not as a test of what the public website is currently serving.

The launch checklist, backup history and private backup summary use the same
recorded coverage rules. A checked-release record needs a consistent release
identifier and integrity metadata. A contradictory or unrecognized record does
not claim to contain Builder content or a selected release. The checklist still
requires a usable path and checksum metadata to call a recent website backup
record healthy; even then it does not check the file or verify a restore.

Customer service activity no longer loads the complete event history into the
overview. The filtered, exact-count navigation selects at most 15 messages
from the authorized service, newest first. Each database read rechecks the
current customer binding. A changed or unavailable page does not imply there
are no saved events. The prepaid custom-hosting indicator still checks the
exact saved marker independently of the currently displayed activity page.
Staff history, launch actions, and event writes are unchanged.

The exact saved connection report and its text download distinguish a
certificate that passed during the chosen check but has since expired.
They keep the original expiry, link to HTTPS details on the same site,
and never substitute a newer check, claim that HTTPS is down, or run a probe.
