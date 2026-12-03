# Assigned Support configuration

Managers can open **Support configuration** from the normal Support inbox or visit
/support/configuration/. This entry works without enabling legacy workspace
setup. It configures the current account's existing assigned workspace; it does
not create, choose, move or combine workspaces.

The page supports ordinary HTML forms with JavaScript disabled. The enhanced
version keeps unsaved section edits while showing updated saved values, clears
passwords before sending, and provides recovery for uncertain responses.

## Authority and scope

Every GET, save, retry, resume and review independently checks a live platform
session, current database user, owner and active membership. Customer preview,
delegated customer-support sessions and remembered Support-device sessions cannot
configure Support. In-house administrators still need explicit in-house manager
membership and gain no default access to customer configuration.

Exactly one current-owner active membership must exist, and its role must be
manager. Missing and multiple assignments fail without returning workspace
choices. An agent membership does not become manager authority. Disabled
workspaces remain included in resolution so a manager can repair their settings.

Workspace IDs in form envelopes are assertions of the already resolved scope.
They cannot select another workspace. Native member/site selectors are checked
against the authorized detail. The inbox's assigned_configuration response field
is only a navigation hint; failures in this optional hint do not break inbox
reads and cannot grant configuration access.

## Editing the assigned workspace

The workspace section manages its name, availability and recovery-code lifetime.
Opening the page has no activation effect. Saving requires the current password
and explicit confirmation of availability/recovery consequences.

Recovery lifetime zero revokes existing recovery codes when recovery was enabled.
Other changes apply to new codes, up to the existing 30-day maximum. Browser
conversation keys retain the existing 24-hour bound. No retention policy or
notification/SLA promise is introduced.

Team controls list accounts only within the current owner. Membership changes
reuse Settings transactions, keep at least one active manager, and revoke the
target account's remembered Support devices. A manager who removes their own
authority receives a saved confirmation without further private configuration.

Widget controls create or edit sites within this workspace. Origins remain exact
HTTPS origins, with no path, wildcard or credentials. Changing an existing origin
signs its visitors out and revokes recovery codes. Preview and embed code use the
configured Support origin and the site's public identifier, never a requester
capability. Both workspace and site must be enabled before preview is offered.

Visitor revocation is a separate confirmed, password-protected action for the
selected site. Staff ticket history remains. The action does not disable the
site or stop new conversations.

## Save, conflict and uncertainty protocol

Native and enhanced requests post the same URL-encoded form contract. The entry
checks the configured Origin, normal-session CSRF token and current account.
Each issued envelope binds user, workspace, action and version to a server-owned
operation ID. Clients cannot supply an arbitrary business operation ID.

Settings rechecks assigned owner and manager scope inside the same owned database
transaction as the existing version check, business mutation, audit event and
durable operation receipt. Identical retries return the original receipt; changed
inputs cannot reuse a committed or uncertain operation.

A stale form displays current saved values beside retained edits. **Keep reviewed
edits** requires explicit confirmation and a current review version. It rotates
the form binding without writing settings. A subsequent Save needs a fresh
password and the applicable effect confirmation. If saved state changes again,
the review must be repeated.

An uncertain request may already be saved. The operator can retry its original
inputs with the same binding, or inspect current saved state and explicitly
abandon the old retry through review. Other changes wait while a known uncertain
operation is unresolved. Reconnect, reload and refresh never resend a business
mutation automatically.

Server-session envelopes contain IDs, hashes, times and protocol flags, not
passwords or editable input values. They expire after 30 minutes and are bounded
to 24 records; expired/pruned forms need saved-state review. Enhanced per-tab
retry storage contains only bound IDs and the opaque form token. It carries no
password, name, origin, message or recovery code.

If no original input fingerprint reached the server, resumption requires review instead of guessing an exact retry. A late request using an abandoned envelope cannot execute.

A temporary unavailable refresh clears private DOM but retains the opaque retry pointer for an authorized reload. Known authority denials clear that pointer.

A refreshed page cannot restore plaintext edits because they are not stored.
It shows saved values and the unconfirmed binding; the operator must re-enter
original inputs or explicitly review. Native server errors retain submitted
display fields in the response, with escaped rendering and an empty password.

Native successful saves use a redirect to current saved state. JavaScript-off
users save one section at a time. Enhanced responses preserve other edited
sections and require review before rebasing them onto a newer version.

Page-history handling clears private field properties, initial value attributes,
lists, selector options, embed code and bootstrap data. Late responses cannot
repopulate a view after its request generation has ended. Back/forward restoration
reloads the authorized page.

## Validation and release boundary

The focused unit cases exercise assigned scope, metadata bounds/expiry, replay,
stale review, unknown commits, rollback, team/device changes, widget/recovery
revocation, account changes and escaped native rendering.

The Chromium fixture serves real PHP through disposable loopback HTTPS and uses
synthetic SQLite state. It covers native/enhanced mobile and desktop editing,
strict Origin/CSRF/account/envelope rejection, disabled repair, conflict review,
held/lost responses, reload without autosends, secret clearing and native fallback
when temporary retry storage is unavailable.

Run:

    php bin/test.php
    node --test tests/Browser/SupportConfigurationTest.mjs

The MariaDB integration requires explicit disposable-database creation authority:

    MIGRATION_TEST_ALLOW_CREATE=1 MIGRATION_TEST_DSN='mysql:unix_socket=/path/to/test.sock' \
      MIGRATION_TEST_USER=TEST_USER MIGRATION_TEST_PASSWORD=TEST_PASSWORD \
      php tests/Integration/SupportAssignedConfigurationTest.php

The DSN must omit a database name. The fixture creates a unique sc_cfg_ database,
uses only synthetic identities, tests real InnoDB locks/concurrent writers and
failure rollback, and drops that database in cleanup. It never runs against an
existing customer database.

Source validation does not deploy the page, change a live workspace/site, enable
remembered devices/recovery, send provider notifications or complete production
preflight, human/supported-device acceptance or the bounded-pilot release gate.
Legacy /support/settings/ remains behind SUPPORT_LEGACY_WORKSPACE_SETUP_ENABLED.

## Discard one section's local edits

With JavaScript enabled, workspace, team and widget forms each have an explicit
Discard edits button. Confirmation restores that section's last loaded saved
fields and clears its password, confirmation and review checkbox. Other sections,
the selected account/site, form bindings and server state stay intact. This is a
local undo; it does not fetch fresher settings, save, grant access or activate a
workspace or widget. The existing refresh action loads current saved settings.

Discard stays disabled during requests and whenever a save is unconfirmed or the
section requires saved-state review. It cannot abandon a pending retry or bypass
version/operation recovery. New widget drafts reset to their original empty
fields and default color. Standard native forms retain their existing reload
behavior and do not show an inactive enhanced control.
