# Member access workspace

Open **Paid access → Manage members and access** for the selected website.
The directory leads to one member's current access, history and next actions.
Members are existing manual-access records, with a name rather than an email
account or payment status. Search and native paging keep the selected website.

Add member saves the member and its operation receipt together, then opens the
actual inserted member ID. Duplicate names are allowed; they never locate a new
record. A reviewed site token prevents an old form from creating on a replaced
website. Repeating a saved request returns the same member without creating another.

## Review access

Choose current published private pages and standalone PDFs, retaining the typed
selection through native search, paging, review and Back. A review contains at
most 50 changes and each chooser page shows 20 items. Public Builder pages and
offer resource IDs are separate and cannot become private-page selections.

Page access names the exact published revision and generation. Its attached PDF
is included through that page grant. Standalone PDF access is a separate right
and never authorizes a page. Older publication generations remain historical.
The existing duration choices are Until removed, 7 days and 30 days; all timed
changes in one confirmation share one operation clock.

Confirmation applies all reviewed grant, restore and revoke changes atomically.
It refreshes actor, account, website, portal, member, publication, PDF and grant
state under the checked transaction. Stale review or any write/audit failure
cannot leave partial access. Active access is not silently extended. Restoring
expired or revoked access requires the reviewed current revision.

## Sign-in and revocation

Review and explicitly issue a one-time sign-in code from the member page. Share
the displayed My access address and code separately. The existing code lasts
30 minutes and is usable once. A replacement invalidates the prior unused code;
it does not end an existing member session or extend its lifetime.

Only the first confirmed response contains the raw code. Storage retains its
hash, never the code. An exact retry confirms the recorded issue with code:null,
reports current/expired/not-current state and never rotates or redisplays a secret.
If the response was lost, explicitly review a replacement. There is no automatic
email, background retry or new operation on a GET.

Review member revocation separately. It removes current sign-in and content
authority through the existing live checks. It does not delete the record or
introduce a member restoration policy. The owner can still inspect the record.

## Boundaries and verification

The existing active, unheld, Builder-enabled/enrolled hosting and current
customer/no-admin authority remain required. Shared portal reads now take the
owner transaction's row lock, preventing reassignment during both legacy and
new writes. Public member sessions and protected GET/HEAD delivery keep their
existing authorization, generation and PDF-inheritance rules.

Migration086 adds scoped durable operation receipts. Creation, access changes,
code issue and member revocation save their receipt and audits with the effect.
Matching replay never reapplies, renews or reverses a later change; changed input
under a prior operation key conflicts. Recovery retains the original request
identity and reviewed state until the owner explicitly retries or reviews afresh.

Positive route, member-session, exact page/PDF GET/HEAD, concurrency, rollback,
revocation and cross-site checks use disposable fixtures. Real provider payments,
public offers, subscription lifecycle, custom hosting and human/device/assistive
acceptance are separate. This workflow does not activate checkout or providers.
