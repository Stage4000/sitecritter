# SiteCritter support: first working increment

This module adds the shared support inbox. The December 1 increment also connects
remembered-device revocation and cookie cleanup to platform authentication, as described
below. Hosting lifecycle, existing notification email delivery and production
configuration are unchanged.

## Current implementation

- One durable conversation/ticket store shared by embedded client support and in-house workspaces.
- Separate workspaces and explicit active support membership for every operation.
  An ordinary platform administrator has NO implicit right to customer support content.
- Visitor capabilities: 256-bit random browser-held secrets, hashed in the database;
  no email-based history lookup. Initial capability life is 24 hours. Verified recovery
  after expiry is NOT implemented; do not promise indefinite visitor access.
- Open / pending / resolved, assignment, reopen-on-public-reply, private notes, monotonic
  agent read cursors, ordered polling with a reconnect cursor.
- Idempotent initial ticket creation and message sends. A lost response keeps the same
  client-generated operation ID on retry. Conflicting reuse is rejected.
- Version compare-and-swap prevents silent agent ticket-update overwrites.
- Plain text messages; UI uses textContent, never inserts message HTML.
- Explicit support-only remembered device: Secure/HttpOnly/SameSite Strict cookie,
  hashed secret, 7-day idle / 30-day absolute upper bounds, role/account status checks
  every request, password-hash fingerprint invalidation. These are provisional defaults,
  not an approved production security policy. This is an opaque session, not a refresh-token
  protocol; no refresh token is issued.
- Responsive installable manifest and scoped service worker. Service worker is network-only:
  private responses, inbox HTML, tokens and messages are never cached.
- Foreground opt-in browser notifications, generic text, user-gesture permission request,
  quiet toggle. No background Web Push or outbound email/SMS is implemented or sent.
- Per-remote-address and site/start/message rate buckets; remote IP comes ONLY from
  REMOTE_ADDR, not an arbitrary client-supplied forwarded header.
- Embeddable lazy iframe, exact configured frame ancestor, same-origin JSON API;
  no broad CORS access or global CSP weakening. A site public key isn't a history credential.

## Install in a disposable test system first

Requires PHP 8.2+ PDO SQLite (tests) / PDO MySQL (platform), existing platform database,
a same-origin HTTPS webroot serving actual PHP files, and explicit support operator setup.
Support has not been enabled in production.

1. Apply only this branch's new support files over the platform.
2. Back up schema, then explicitly run:
   php bin/support-install.php --install-schema
3. Set SUPPORT_PUBLIC_ORIGIN to the exact HTTPS panel origin, without trailing slash.
   Unconfigured or invalid origins fail closed. The origin is never inferred from Host.
4. Provision disabled support_workspaces, explicit support_members using existing
   users, and support_sites referencing their workspace. A public site key must be
   16–64 unguessable alphanumeric/underscore/hyphen characters; use random_bytes.
   Do not grant in-house operators membership of client workspaces by default.
5. Review membership, owner/tenant linkage and the supported embed/privacy/session policy.
   Only then enable that workspace/site. No automatic tenant bootstrap is included yet.
6. Visit /support/?workspace=ID while signed in to SiteCritter. For an embed use:
   <script async src="https://PANEL/support/embed.js" data-site="PUBLIC_SITE_KEY"></script>
   The host must permit this script and iframe specifically. Theme the two embed classes
   (.sitecritter-support-toggle and .sitecritter-support-frame) with host-owned CSS.
   The iframe is not given host DOM access. All visitor API capability values are POST
   bodies, never URLs; exclude those bodies from proxy/telemetry logs.
7. Authenticate using SiteCritter before explicit trusted-device enrollment. Account
   changes take precedence over a previous user's persistent support cookie.

## Outstanding acceptance / rollout gates

- The disposable MySQL-compatible concurrency fixtures pass; production database/host
  rollout acceptance remains separate.
- Panel workspace/member/site settings screens and an explicit in-house enrollment workflow.
  No self-service membership or raw user-supplied tenant IDs are trusted.
- Secure capability renewal/recovery for visitors beyond the first 24 hours.
- Device controls and platform logout revocation are implemented in the December 1
  increment below. Approved policy and real-device acceptance still gate persistence.
  Future membership/security mutations must require their own fresh authentication.
- Final production choice for session durations; installation and update/relaunch tests
  on the actual supported Android/iOS/desktop matrix.
- Background Web Push transport, subscriptions, revocation, durable per-device delivery
  state, quiet-hours preferences and retry control. Existing email notification jobs are
  intentionally not reused as an automatic email fallback.
- Retention policy and bounded housekeeping for expired rate buckets, device rows and
  support data; set operator retention before opening an internet-facing pilot.
- Abuse controls beyond basic rate buckets; real embed CSP/third-party cookie restrictions.
- No attachments, visitor email recovery, AI responder, telephony or SLA promises in this slice.

## Test commands

php tests/SupportDesk/run.php
php bin/test.php  # includes the same lifecycle suite via tests/Unit/SupportDeskTest.php
node --check public/support/inbox.js
node --check public/support/widget.js

This is a first tested increment, not completion of the four Trello cards.

HTTP acceptance: SC_TEST_PHP=/path/to/php node tests/SupportDesk/http.cjs
This uses disposable synthetic fixture data and a loopback-only server, then removes both.
Local execution passed lifecycle/session (41 assertions) and HTTP security/lifecycle checks.
Browser acceptance was attempted but Chromium was blocked by sandbox socket restrictions;
no browser pass, install/relaunch pass, or production deployment is claimed.

Agent interaction logic: node tests/SupportDesk/polling.cjs
This validates the actual inbox JavaScript in a minimal DOM harness; it is not rendered-browser or device acceptance.

Trusted-device enrollment fails closed unless SUPPORT_TRUSTED_DEVICES_ENABLED=1.
Leave that flag unset in production until the documented policy and real-device acceptance gates are complete.

## November 30 concurrency and rendered-browser acceptance

The first published increment is reconciled with main `458e136`. Database-only
support effects now require a confirmed commit and transactional participants.
On MariaDB, metadata locks pin the actual InnoDB tables, and write authority,
site/workspace state and conversation versions use current locking reads.
Membership revocation serializes with an already authorized write; every write
after revocation observes the new state. A failed event insert rolls back the
message and ticket version together. A false commit acknowledgment is an error,
including when the server might already have committed; an explicit retry keeps
the original operation ID and recovers the existing result without another
message. No external transport is called inside these transactions.

Run `php tests/Integration/SupportDeskWorkflowTest.php` only with the existing
`MIGRATION_TEST_ALLOW_CREATE=1` / DSN / user / password disposable-schema
contract. It uses actual platform migrations, InnoDB and independent PHP
processes to check simultaneous creation/messages/status updates/read cursors,
tenant and in-house isolation, internal-note privacy, write/revocation ordering,
atomic event faults and rejection of MyISAM participants. The development
rehearsal uses a separate temporary MariaDB server and never its installed
application database. Both Linux CI lanes include this fixture.

`node --test tests/Browser/SupportDeskTest.mjs` uses the existing Playwright and
Chromium environment variables. It renders real support HTML/CSS/JavaScript and
the HTTP entrypoints against disposable SQLite over loopback HTTPS. Its platform
authentication adapter and certificate are explicit fixtures. It tests phone
and desktop viewports, keyboard controls and skip links, labels, XSS text,
reply/private-note/resolve/reopen, revoked and switched accounts, lost-response
retry IDs, offline reconnect without silent resend, worker updates without draft
loss and empty private Cache Storage. It is not production authentication/TLS
acceptance or an actual mobile-device/app installation. Optional
`SUPPORT_SCREENSHOT_DIR` retains synthetic agent/visitor captures.

The November 17 panel-settings/visitor-recovery patch described on Trello is a
separate local artifact and is not included in this published support branch.
Its integration, secure visitor recovery beyond 24 hours, approved session/retention
policy, actual device
install/update/relaunch, background push and production pilot remain open.
Trusted-device enrollment remains disabled by default. No customer workspace
is automatically created or enabled by publishing these files.

Workspace and assignment controls show only current authorized workspace/member
names. A remembered device, if separately enabled, cannot use this discovery
response to expand its single-workspace scope. Removed/signed-out accounts clear
private messages and choices. Polling preserves edited ticket settings and their
original version; a concurrent change needs an explicit settings reload while
keeping the reply draft. The PHP directory entrypoint works with the appliance's
`DirectoryIndex index.php`. The disabled remembered-device option cannot enroll
or authenticate a dormant cookie while the feature flag is off.
New tickets appear while an existing ticket button keeps keyboard focus. Unsent
or uncertain replies cannot follow a switch to another ticket/workspace; send or
clear the draft, and update or reload dirty settings, before switching context.
Foreground notification permission/constructor failures do not abort polling or
message history. The browser suite injects a refusing notification implementation
to verify that durable messages and agent replies continue without any real
system notification. The later merge baseline is main `38c5cc9`, which includes
the notification, recovery and current panel/customer UI changes.
The separate customer-consented read-only support session is not an agent-inbox
credential. Its trusted session marker denies direct agent reads and writes,
without borrowing a customer identity or relying on the main router to intercept
this separate PHP entrypoint. A browser fixture checks denial and unchanged
message/event counts; the running development consent feature is preserved
separately when it is newer than the main baseline.

## December 1 remembered-device controls (persistence remains disabled)

The support inbox now has a device list for the current platform account, individual
revocation and **Sign out other remembered devices** across that account's support
workspaces. Only public random handles, available workspace names and creation/expiry
times are returned. Removed workspace membership hides its name. Pages contain at most
100 devices; a cursor retrieves the next page without disclosing other accounts' rows.
A cookie alone cannot open device management or enroll another device: platform login
and current-password confirmation are required for each enrollment or remote revocation.
The API limits these security operations to ten per account per 15-minute bucket in
addition to the existing per-IP limit. This is provisional source behavior, not a change
to the deployment's platform authentication or an approved production session policy.

Password confirmation, enrollment, device authentication and revocation serialize on
the user's database row. Participating tables must be InnoDB, and a confirmed commit
is required. Password, support role and workspace-owner fingerprints are rechecked on
each remembered request; observed membership removal commits token revocation before
returning denial. No refresh-token protocol is introduced. All older support cookies
using the previous fingerprint require a fresh sign-in/enrollment; do not preserve them
as a compatibility bypass.

Ordinary SiteCritter logout revokes all remembered support devices belonging to its
current platform user, including devices in other workspaces. It also expires the
support cookie. Optional support tables need not exist for platform logout to work.
If an installed support store fails, the platform session still ends and the browser
cookie is cleared, but the response explicitly reports that server revocation could not
be confirmed. Other copies of a token may remain usable in that failure case; it does
not report successful global revocation. A later sign-in can inspect/revoke those rows.
Successful platform login/registration clears the previous narrow-path support cookie
so changing accounts cannot later fall back to an earlier account's remembered cookie.
This hook does not claim to terminate other ordinary SiteCritter platform sessions.

Support agent mutations bind the displayed actor (`X-Support-User`) as well as origin
and CSRF. An account change refuses an old command before effects, even if both accounts
belong to the same workspace. The UI clears private conversations, drafts, choices,
device lists and password input on authorization loss, account change or pagehide.
A restored browser history snapshot reloads from the network. Drafts and uncertain reply
IDs stay only in the current page's memory; closing/navigating away loses them. They are
not written to localStorage or Cache Storage and are never silently resent. Passwords
are cleared from the form before submitting an operation, on closing controls and on
account/navigation changes; request bodies must remain excluded from logging/telemetry.
An uncertain device operation asks the user to refresh the device list before another
explicit password-confirmed attempt. It never silently repeats enrollment. A lost
confirmation may leave an unused enrollment visible in that list for revocation.

The provisional seven-day idle / thirty-day absolute bounds are unchanged. Leave
`SUPPORT_TRUSTED_DEVICES_ENABLED=0` (or unset) on development and production until the
session-duration/threat-model decision and rollout acceptance are complete. Controls
can still list/revoke dormant rows while enrollment and cookie authentication are off.
Real-device installation/update/relaunch, approved policy, visitor recovery/settings
integration and production rollout remain separate gates. Browser fixtures can enable
persistence only in their disposable loopback environment; they are not a production
policy decision or mobile-device acceptance.
