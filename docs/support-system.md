# SiteCritter support: first working increment

This branch is support-only. Installer, hosting lifecycle, existing routes, existing auth,
existing notification email delivery and production configuration are unchanged.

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

- Full MySQL integration and simultaneous multi-process create/send/role-revocation tests.
- Panel workspace/member/site settings screens and an explicit in-house enrollment workflow.
  No self-service membership or raw user-supplied tenant IDs are trusted.
- Secure capability renewal/recovery for visitors beyond the first 24 hours.
- Device list, sign-out-other-devices UI, complete platform-logout security hook and fresh-auth
  checks for any future membership/security mutations. Existing global logout does not yet
  revoke a remembered support device; do not enable persistence in production before this hook.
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
Leave that flag unset in production until the documented global-logout/device-management and policy gates are complete.
