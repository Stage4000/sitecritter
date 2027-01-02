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
- The December 1 increment below provides manager setup and explicit disabled-workspace
  enrollment. No caller-supplied organization ID is trusted. Production review remains open.
- The December 1 increment provides opt-in saved-code recovery, off by default;
  approved privacy/retention choices and production rollout remain open.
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

Agent interaction logic: `node --experimental-vm-modules tests/SupportDesk/polling.cjs`
This loads the actual support JavaScript modules with a minimal DOM and simulated transport.
It covers duplicate/stale history, explicit same-operation retry after an uncertain reply,
workspace switching, and clearing the private view only for current-context authorization loss.
It does not send real messages or establish rendered-browser, server, or device acceptance.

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
An agent can limit foreground browser alerts to new unread activity on tickets
currently assigned to them. The selector is scoped to the authenticated agent and
inbox in the current tab; it never turns notifications on, changes a filter or
marks anything read. Suppressed activity stays visible in the inbox and is not
replayed upon changing the preference. Existing visible notices close when the
preference changes or an assigned-only ticket leaves the eligible inbox.
This is not an assignment-event subscription or background push.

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

## December 1 manager setup and saved-code visitor recovery

`/support/settings/` provides manager-controlled workspace, team and widget-site
configuration. New workspaces are disabled, belong to the current database user's
organization (NULL for an in-house administrator), and explicitly enroll that user
as their first manager. In-house administrators cannot enumerate or manage client
workspaces by default. Every manager read and mutation checks current activation,
platform-role eligibility, organization and explicit manager membership. Inactive
owned memberships remain revocable. The last eligible active manager cannot be
removed through this interface. Ordinary agent and remembered-device access now
also checks the current organization; old grants cannot follow a moved account.

Each mutation requires the current password, same-origin JSON, CSRF and displayed
actor binding. One configuration version covers workspace, membership and site
changes. Conflicts retain inputs and require an explicit reload; the reload keeps
unsaved form values for review. Uncertain operations retain an operation ID, version
and payload digest in sessionStorage, not passwords or form contents. Retrying the
same request recovers its committed receipt. Explicitly clearing an uncertain retry
requires reviewing saved settings before creating another operation. Account changes
and navigation clear private DOM/password state. Audit summaries and receipts commit
with the actual change; storage or commit-acknowledgement failure is never reported
as success. Current setup is bounded to 100 workspaces/sites/accounts per displayed
setup scope; larger installations require operator-assisted configuration.

Site settings control enablement, an exact HTTPS origin and a validated RGB brand
color. The widget consumes the saved color and selects black/white header text for
readability. A per-response style nonce permits only the validated theme, without
weakening host-site headers or adding CORS. Preview opens the actual widget in a new
tab; custom sites receive the same lazy embed script. This does not imply a Builder
component, a billing entitlement, domain ownership verification, or real-client
activation. Changing a site's origin revokes its existing visitor keys. An explicit
site action also revokes both browser and recovery factors while preserving staff
history. Disabling a site blocks existing visitors as well as new conversations;
staff can still inspect that site's history while the workspace remains enabled.

Recovery is **off by default**. A manager can select a lifetime of 1–30 days for new
recovery codes; zero disables recovery and revokes existing codes. This range is a
bound in the implementation, not an approved production lifetime/retention policy.
Changing a nonzero lifetime applies only to new codes. A recovery never extends the
absolute expiry recorded when its code was issued. A renewed browser key lasts at
most 24 hours and never beyond that recorded recovery expiry.

Before sending the first message, a visitor can prepare and download a random
256-bit recovery code, separately from the browser key. Creation sends/stores only
its SHA-256 digest. The code includes the public site key and random creation ID,
not an email-based history locator. An existing ticket can also be protected while
its browser key is still valid, using explicit
[existing-ticket recovery setup](support-existing-ticket-recovery.md). Tickets without
an activated code cannot be recovered by typing an email or guessing a ticket ID. Codes are
conversation/site scoped; disabled workspaces/sites, expiry and explicit revocation
all deny recovery without exposing current ticket state or internal notes.

Recovery rotates both the browser credential and recovery proof atomically with its
audit event and operation receipt. The browser creates replacements before sending.
For an interrupted operation it keeps an AES-GCM envelope encrypted under the typed
old recovery code, with the site/creation identity as authenticated data. It does not
store the typed proof or plaintext replacement proof. Re-entering the old code after
reload unlocks the same replacement keys/operation ID; no background resend occurs.
An exact retry does not rotate again or extend expiry. A successful response asks the
visitor to save the replacement code; acknowledgment removes the encrypted envelope.

The envelope is temporary browser state, not a forward-secrecy guarantee: possession
of both the old code and a copied envelope reveals its replacement keys. Clearing the
local envelope cannot erase copies already taken. Browser/extension compromise while
entering a code is outside this factor-separation guarantee. Treat both code and retry
envelope as private, and exclude recovery/setup request bodies from telemetry. New visitor
bearer credentials stay in site-scoped Secure, HttpOnly cookies, partitioned by the embedding
site on supported browsers. An existing localStorage credential is removed after the cookie
handoff is verified. If cookies are blocked, new access stays in memory until the tab closes.
Administrator conversation contents, drafts and passwords are not persisted in those stores.

The original installation adds six sidecar tables through the explicit, repeatable
`php bin/support-install.php --install-schema` command after a database backup:
workspace settings, site settings, admin operations/events, requester keys and recovery
operations. Existing-ticket setup additionally needs the `support_recovery_enrollments`
receipt table from the same explicit installer. There is no DDL in a web request
and no automatic workspace/client enablement.
The standalone, full PHP, browser and real disposable-MariaDB fixture entrypoints cover
this increment. The original November17 artifact is still unavailable; this is a new
implementation against the published support/device source, not a byte-for-byte claim
about that missing artifact. Production review, approved privacy/session/retention
choices, real supported-device install/update/relaunch, Builder integration, the actual
multi-origin client/CSP matrix and broader support production acceptance remain open.

## Cross-origin custom-site embed

Support setup now supplies an ordinary new-tab contact link followed by the async
embed script. Keep both. The link remains usable when JavaScript, the stylesheet,
or native dialog support is unavailable. The enhanced launcher loads the widget
iframe only when opened, with a labelled native dialog, a visible close control,
keyboard focus containment and focus return. Escape inside the cross-origin frame
uses a narrow message to close the owning dialog. Closing retains its in-memory
draft; reopening a loaded frame does not recreate it or resend a command.

The opted-in host must permit the support origin in its existing `script-src`,
`style-src` and `frame-src` directives. For example, add only
`https://support.example.com` to those directives for that integration. The embed
does not require inline scripts/styles, a wildcard, an added parent `connect-src`
permission, or a CORS exception. Retain the host's other CSP restrictions. A blocked
frame or an unavailable widget shows a host-side loading failure with explicit
retry and new-tab choices; the rest of the host page remains usable.

The widget response independently restricts `frame-ancestors` to its configured
exact HTTPS origin. A different parent cannot make itself supported by presenting
the public site key. The frame uses scripts, same-origin access, forms and downloads;
downloads allow user-initiated export of the private recovery code. Popups and top
navigation are not granted. A same-origin parent is trusted with that origin and
is not isolated from its iframe: untrusted customer pages must use a different
origin from the platform. Origin allowlisting does not replace visitor credentials
or per-operation tenant/membership checks.

Parent/frame messages contain only the public site key and readiness, close or
visibility state. Both sides bind messages to the exact origin, owning window,
expected type and site. They never transfer a capability, recovery proof, draft,
password or conversation history. Hidden embeds pause history polling; reopening
only refreshes saved history. A failed message send stays unsent/uncertain in the
frame until the visitor explicitly retries the same request identity.

`tests/Browser/SupportEmbedTest.mjs` exercises real HTTPS documents at separate
`client-a.test`, `client-b.test`, `in-house.test` and `support.test` origins, mapped
only inside Chromium to loopback. The fixture uses disposable SQLite and explicit
synthetic identities; it does not prove the platform login implementation. Its
short-lived fixture CA is trusted only in the test browser's disposable profile and
in the fixture Node HTTPS client. No system trust or DNS settings change, and
the client checks hostnames. Running this Linux fixture requires OpenSSL and NSS
`certutil` (Ubuntu: `libnss3-tools`; override the binary with `CERTUTIL_BIN`).
The matrix covers 320/390/1280px, light/dark styling,
branding/history/agent separation, denied visitor and foreign-agent reads, quota
separation, host/ancestor CSP, no CORS relaxation, keyboard/draft behavior, recovery
downloads, forged messages, offline/lost-response retry and unavailable resources.
This is automated synthetic browser acceptance. Real customer activation, the
Builder component, the supported-device/screen-reader matrix and production review
remain separate requirements.

## Optional support widget in Builder

After a private database backup, run `php bin/support-install.php --install-schema`
to add `support_builder_widgets` and `support_builder_operations`. Existing support
tables are retained. Set `SUPPORT_PUBLIC_ORIGIN` to the trusted HTTPS support-panel
origin and explicitly set `SUPPORT_BUILDER_WIDGETS_ENABLED=1` to show the controls.
The rollout switch defaults to 0; existing deployments make no new Builder support
queries until enabled. Every website's widget choice starts Off. This switch does
not activate a customer website, change DNS, select a published release or enable
any support workspace/site.

On an enrolled Builder website, the Support widget card lists sites belonging to
the customer's organization for which the current user is an explicit active
support manager. The support site's configured HTTPS origin must match the
website's unique, customer-owned primary domain. Platform administrator status
alone grants no support-manager authority. The Builder route uses the existing
customer-account entry guard; customer support sessions and administrator preview
sessions cannot change this setting. Every save rechecks live account activation,
ownership, Builder enrollment/entitlement and current password, plus origin, CSRF
and displayed actor. An owned website's editor can remove a widget after their
support-manager membership ends. Removing it never grants access to its inbox.

The binding is website metadata independent of a selected template or page draft.
Saving records an audit event and retry receipt in the same transaction. Conflicts
keep the unsaved choice and require a reload. An uncertain response can be retried
with the same operation identity after reload; session storage retains only actor,
site, version and operation IDs. Passwords clear before submission and are never
stored by this component. Review the current setting before explicitly clearing an
uncertain retry record. This metadata workflow sends no customer/provider message.

Normal Builder publishing applies the setting to generated public Builder pages.
The renderer captures the owned exact-origin configuration once per candidate,
while holding the website lock shared by configuration writers. The same fallback
link and lazy `/support/embed.js` used by custom sites become immutable release
bytes. A change that affects those bytes invalidates an earlier release review.
Previews show an inert placeholder and optional new-tab widget link; previewing a
page does not automatically start a visitor conversation. Member portals are not
given this public widget. Custom-site embed instructions remain unchanged.

Turning the Builder choice Off takes effect in website HTML on the next ordinary
publish. Existing selected artifacts and rollbacks keep their captured bytes.
Disable the support site/workspace in Support setup to deny widget/API access
immediately, including for an older artifact. Current branding and service
availability are evaluated by the shared support backend. Configure the customer's
existing CSP for the support origin as described above; no global policy is relaxed.

`tests/Unit/SupportBuilderWidgetTest.php` covers ownership, exact origins, manager
revocation, audit rollback, caller-transaction ownership and actual checked Builder
release identity/immutability. `node --test tests/Browser/SupportBuilderTest.mjs`
uses a disposable loopback fixture with an explicit authentication seam and the real
controller, partial, browser script and SQLite state. It checks responsive controls,
password clearing, retry after a lost response, conflicts and account/session
changes. It does not prove production authentication. Run
`php tests/Integration/SupportBuilderWidgetTest.php` only with the disposable
`MIGRATION_TEST_*` authority described above. Its real MariaDB checks include
concurrent changes and duplicate retries, atomic audit failure, publication capture
locking and refusal of nontransactional tables. Supported-device/screen-reader and
real-client pilot acceptance still remain separate gates.

## Assigned staff and client inbox regression coverage

The normal Support entry opens an account's sole authorized inbox without a
workspace picker. In-house staff and clients retain separate inboxes and existing
membership checks. An explicit workspace URL cannot select another account's
inbox. Missing or ambiguous assignments remain unavailable; no membership or
conversation is created, moved or combined by opening Support. Generic setup is
available only through the explicit legacy opt-in described by the API flag
`SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED`; these tests do not enable it on a server.

`node --test tests/Browser/SupportDeskTest.mjs` includes three default-mode
regressions alongside its explicitly enabled legacy fixtures. Using real Chromium,
the existing loopback HTTPS fixture and SQLite persistence, the cases exercise
in-house staff and two clients, a private client visitor ticket, all six opposing
inbox requests, denied preview/delegated sessions, and missing or ambiguous inbox
assignments even when a workspace URL is supplied. They check both the rendered
entry flow and the direct API boundary. The authentication adapter is a fixture;
these checks do not establish real platform login, supported-device acceptance,
automatic provisioning or production rollout readiness.

## Agent reading queues

The ticket filter can show all reading states, unread for the current agent, or
read for the current agent. Reading state counts only saved visitor messages
beyond that agent's existing monotonic read cursor. Agent replies and private
notes do not create visitor unread activity; another agent's acknowledgement does
not mark a ticket read for you.

Reading state combines with ticket status, assignment and literal subject search
before the 100-ticket page limit. Older/Newest navigation retains all applied
filters; applying a new filter returns to the newest matching page. Filtering
does not acknowledge a message or send a reply. Opening visible history retains
the existing explicit read acknowledgement behavior, so a ticket can leave the
unread list on a later refresh while its selected history and unsent reply stay
open. An empty unread queue does not mean an uncertain send was confirmed.

The API accepts only an empty, unread or read reading filter. The authenticated
actor supplies the read cursor owner; query parameters cannot select another
reader. Existing live membership, tenant and in-house checks still authorize the
request independently. Transient failures restore the applied filter and leave
the displayed page intact. Access loss, account changes and private page resets
clear the reading control with the rest of the inbox.


### Latest ticket activity

The queue can show **Latest activity first** alongside the default newest-ticket
order. This is display-only: changing the sort does not acknowledge messages,
clear a reply draft, send notifications or change assignments. The saved ticket
update time includes replies, internal notes and changes to assignment or status.
Use First page to return to the newest activity if a ticket moves while browsing.

Activity paging uses both the last row's update time and ticket ID. Ties keep
a stable order; the query stays scoped to the selected workspace and the
existing server-verified search, status, assignment and per-agent read filters.
This is a live queue, not a historical snapshot: a new update can move a ticket
to an earlier page. The existing explicit Support schema installer adds the
workspace/activity/id index for new or existing installations; reads never
perform schema changes. Use the normal deployment procedure before enabling
any updated installation; this change does not alter access or trusted devices.
