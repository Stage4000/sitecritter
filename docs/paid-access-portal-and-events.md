# Paid Access member portal and payment events

## Offer setup in the control panel

The website owner opens **Paid access** from that website's workspace. List
draft, available and retired offers with their price, term and covered content.
Start with **New offer**, ask what the member gets, then ask how they pay.
Show a summary of the selected content and price before making the offer
available. Use the selected site's display currency and show it beside the
amount. Accept an exact decimal amount in the editor, validate it against the
currency's precision, and store integer minor units and an explicit currency.

| Offer | Price and term | Member sees before purchase |
| --- | --- | --- |
| One-time access | Positive amount and one payment. Initial scope grants ongoing access while the grant is valid. | Total, currency, covered content and “One payment” |
| Subscription | Positive amount and a monthly or yearly billing interval. Each confirmed payment funds a specific term. | Amount, currency, renewal interval, covered content and how to stop renewal |

Require an offer name, at least one eligible resource in the current website, a
valid amount and an interval for subscriptions. Keep currency fixed once an
offer has payment history. Changes to price, term or covered content create a
new offer revision for future purchases. Existing payments and access retain
their original terms and content scope. Retiring an offer hides it from new
purchases and keeps its prior term and receipts available to the member.

Resolve website and staff permissions at every entry point. Separate editing
offers, making an offer available, changing site-wide grace settings and issuing
refunds. Show field errors beside their inputs and preserve a stale editor's
values for review while reloading the saved state. Keep making offers available
and checkout inaccessible until the website passes the provider and protected
delivery acceptance checks. A saved draft can still be reviewed in the builder.

The future payment adapter needs operations to start checkout for a validated
offer snapshot, read the current checkout or payment status, verify signed
events, and open the member's provider-hosted renewal controls when supported.
Each operation receives the server's website/account binding. Start checkout
uses the stored intent identifier as an idempotency key and returns an opaque
reference with the provider-hosted URL. Confirm that the URL belongs to the
configured provider before redirecting. Until an adapter is configured, report
that payments are unavailable and create zero checkout attempts or entitlements.
The adapter contract here is a design for a future implementation.

## Access controls in the builder

### Page-level drafts and owner previews

On a Builder page that has never been published, choose **Members with an
offer**, select a saved offer draft that covers that page, and write the
message visitors can see. This stores the offer draft revision with the page
revision. Keep the draft text-only. Page images, linked buttons and contact
forms need their own protected delivery support.

Builder shows the version of each offer draft. A save checks that exact version
and page coverage again under the existing transaction. If the price, term or
other details changed in another tab, keep your edits open. Review the current
offer and select the intended version before retrying. A previously saved
members-only policy stays pinned until a successful edit. An older form that
sends only the offer ID cannot select a version later than the first.

Open **Visitor**, **Payment pending** or **Active member** to see the saved
draft with its theme. Visitor and payment-pending previews omit the private
page title, metadata and body. The active-member preview is an owner-only
simulation. No checkout or member access is created by these previews.

While protected delivery is unavailable, publishing a site with a
members-only draft stops before changing public files or publication state.
Regeneration and backup restore also reject restricted content. Previously
published Builder pages cannot be converted through this control. Existing
public copies and custom-domain delivery need a separate serving cutover.

### Full protected delivery design

In the page or section editor, **Who can see this?** defaults to **Everyone**.
Selecting **Members with an offer** displays eligible offers for the current
site and an editable short explanation for visitors. Require at least one
valid offer selection. Prevent publication if a gate has no valid offer or a
protected asset would be copied into an anonymous site directory. Deleting or
retiring an offer should explain which public gates reference it and whether
existing members keep access. Keep a retired offer's record while a gate or
payment refers to it. Existing grants can match the retired offer. List only
currently available offers that cover the current resource for new purchases.
If no offer is available, tell visitors the content is accessible to existing
members and give them a sign-in link.

Offer a preview selector for **Visitor**, **Payment pending** and **Active
member**, using the saved draft and its real theme. Treat the preview state as
an authorized editor simulation. It cannot grant real access, submit payment,
alter membership or create an anonymous URL for private content. A page-level
gate applies to every section and asset on the page. When both the page and a
section have a gate, the request must satisfy each gate. Within a single gate,
any valid grant for a selected offer that covers the requested resource in its
purchased revision is sufficient. Changing the offer's terms can never expand
an old grant's resource scope. On each download or media request, resolve the
saved attachment and its effective page and section gates on the server. Assets
with different gates across placements need separate access bindings. Use
separate copies for simultaneous public and private use. Request parameters
cannot select a less restrictive gate for an existing private attachment.

| State | Content and next step |
| --- | --- |
| Visitor | Clearly labelled locked notice, explicitly public offer copy and a sign-in or offer link. The response contains no protected body, title, asset address or metadata. |
| Payment pending | Explain that payment is processing. Link to **My access** to check status and preserve the member's return destination within the same website. |
| Active member | Show the approved content and protected downloads, with a clear link back to **My access**. |
| Status unavailable | If the local membership or grant cannot be verified, explain that access cannot be checked and link to **My access**. Serve no private content during the failure. |

Use text to communicate each state, readable theme colours, a visible focus
indicator and links in logical keyboard order. Preview all three supported
member states at phone and desktop widths. Verify anonymous HTML, direct asset
requests, thumbnails, feeds, search and CDN caching separately. The authorized
preview and member delivery paths must send private responses that shared
caches cannot reuse.

## Member portal

### Private member downloads

Owners of an active, enrolled website can open **Paid access** and choose
**Member downloads**. Add a named member and a PDF up to 1 MB, then grant that
member access to the PDF. Access can last until it is removed, for 7 days, or
for 30 days. Removing the member ends access to all their downloads. To end
access to one PDF, remove only that download grant.
The access list shows removed and expired grants. Choose **Restore access** on
that record to grant access again.

Share the site's **My access** link and send the sign-in code separately. A
code expires after 30 minutes or one successful sign-in. Issuing a new code
replaces an unused one. A sign-in lasts up to six hours in that browser session.
The member needs a new code after signing out or after the session expires.

The site, member, grant and private PDF record must still agree when a member
requests a download. The application serves the PDF as a private attachment
and disables caching. The PDF is stored in the database outside the public
website and panel file directories. The owner grants this access directly.
Offer activation, payment-linked grants, protected published pages and
custom-domain member sign-in remain separate deliverables.

### Pages for invited members

Open **Paid access → Private pages** after adding a member. Save a plain-text
draft and publish the saved revision. The page appears in **My access** only
for members to whom you grant access to that publication. Saving more edits
keeps the published version in place. Publishing a different draft, or
unpublishing and publishing the same draft again, starts a new publication.
Choose who can read it before sharing the page link again.

To include a PDF, add it under **Member downloads**, then select it in the
private page draft. The published page grants its readers access to that PDF
through the page. A standalone download grant is separate. The selected PDF
stays with its saved revision. To replace it or remove it, save and publish
a new revision, then grant access to the new publication. Removing page access
or unpublishing also closes the current publication’s PDF link.

Removing access or unpublishing stops delivery through **My access**. The
application stores the page revision in the database and checks the current
website, member, publication and grant together for each request. Private
pages use their own signed-in route. Site Builder’s public files, page and
section gates, protected media placements and custom-domain activation still
need separate support.

### Planned offer and billing portal

The visitor opens **My access** on the selected website. The portal keeps the
website name visible across sign-in, access details and account settings. Every
request resolves the current website and signed-in membership. A member cannot
select another customer's membership, payment or protected resource by ID.

| State | What the member sees | What the member can do |
| --- | --- | --- |
| Signed out | A sign-in link and the public offer details | Sign in and return to the same site's offer or access page |
| Payment pending | “Payment is processing” and the date access was requested | Return to the status page without starting a second payment |
| Active one-time access | The offer name, covered content and purchase date | Open the protected content or view the purchase receipt |
| Active subscription | The covered content, current term and next billing date | Open content, view receipts, or manage renewal |
| Ending after cancellation | “Access ends on” with the paid-through date | Continue to use content until that date and view receipts |
| Past due | A payment update link and any applicable grace end date | Update payment details through the configured provider's secure flow and return to status |
| Expired or revoked | The effective date and an explanation appropriate for the member | View previous receipts and the current offer if it is still available |

The access page shows **Manage renewal** only for recurring purchases. The
confirmation names the actual subscription and the date access will end.
One-time purchases have receipt and support links. Visitors can sign out from
the same website and can correct account details through the authenticated
account flow. Changing an email address preserves the membership identity.
The page uses readable state text, visible keyboard focus and next steps beside
errors. If status is temporarily unavailable, provide a link back to My access
and an explanation without suggesting that a new charge is needed.

## Payment event verification

Keep merchant access events and provider accounts separate from SiteCritter's
hosting invoice settlement in `BillingService`. Staging and live events use
separate credentials and account bindings. A provider adapter verifies the raw
body, signature and freshness before parsing the event. Return a generic
failure for invalid signatures. Capture minimal identifiers and dispositions
in logs and exclude credentials and full payment payloads.

Use the verified provider account and a server-created payment intent to find
the website, membership, offer and expected charge. Compare the actual amount
in minor units, currency, purchase type and bound IDs to that record. Apply a
new grant or renewal only for an authenticated settled payment. A checkout
return or unpaid completion leaves the offer pending. Records that disagree are
held for review and create no grant.

Deduplicate on provider, environment, account and event ID. Bound fulfillment
to a unique provider payment or subscription period as well, since different
event IDs can describe the same payment. In one owned transaction, claim the
event, lock the payment and applicable entitlement, record the state change and
write a minimal audit event. Record terminal outcomes before acknowledging
success. A replay of the same payload returns the stored outcome. Conflicting
payloads with the same event identity are held. A temporary database failure
before commit returns a retryable response. After an uncertain commit, reread
the durable event and entitlement before any replay. Arrival order alone
never determines which state wins.

## Entitlement lifecycle

- A confirmed one-time payment opens the purchased content for its recorded
  term. A confirmed subscription renewal extends the recorded paid period.
- Cancel-at-period-end stops renewal and preserves the current paid-through
  date. An expired or partially installed entitlement cannot admit a request.
- A retryable failed renewal does not extend the paid period. If the site has
  an approved grace policy, the entitlement records its exact end time.
  The portal displays that time separately from the paid-through date.
- Full refund or charge reversal applies only to the grant tied to that
  payment. Partial refunds and contradictory updates require reconciliation.
  A late event for an older term cannot roll back a newer confirmed grant.
- Re-evaluate current site membership, entitlement scope and effective dates
  on every protected request. Use the same decision for HTML, downloads and
  media. Private asset bytes need an authorized delivery path. A public site
  page may show a locked notice and the desired offer without disclosing the
  protected content or its file URL.

## Review payment outcomes before activation

| Outcome | Access decision | Next action |
| --- | --- | --- |
| Initial payment pending or outcome unknown | Hold the new grant while the provider result is unresolved. Existing valid grants continue. | Reopen the existing status page. Reconcile the same intent before offering another attempt. |
| Initial payment declined or cancelled | Create no new grant. Existing valid grants continue. | A terminal provider response allows a fresh attempt if the offer is still available, using its current terms. |
| Renewal retrying or failed | Keep access through the paid-through time and any recorded grace period. | Offer payment update and display the grace end time when present. |
| Cancellation awaiting confirmation | Apply the last verified term and grace state. | Show “Cancellation pending” and refresh the status. |
| Confirmed cancellation at period end | Keep access through the paid-through time. End grace eligibility for this term. | Show the verified end date and stopped renewal. A reversal requires provider confirmation. |
| Full refund or charge reversal | Remove the grant funded by that payment at the verified effective time. Independent grants remain valid. | Show the entitlement change and receipt or support link. |
| Partial refund, conflicting event or unknown provider state | Keep the last verified grant and revocation decisions. Hold the new event for review. | Show safe status text and let the authorized operator reconcile the relevant payment. |

Default grace to off. If the owner enables it for failed renewals, use a
whole number of 24-hour days. Add that duration to the paid-through instant
and display the deadline in the website's time zone. Record the deadline once
for the affected term using the then-current policy. Repeated events and later
setting changes leave that deadline intact. Initial payments are ineligible.
Confirmed cancellation, membership revocation and full reversal override any
remaining grace while preserving the recorded deadline for audit. Record who
changed the policy and when.

Before activation, verify duplicate and out-of-order events, mismatched amounts
or site bindings, uncertain writes, paid-through cancellation, refunds, grace
expiry, revoked memberships and direct file access. Exercise each state with
synthetic events and a sample website. Provider configuration, fulfillment and
human browser acceptance require their own evidence.

## Private offer edit recovery

Offer drafts show unsaved state for name, price, billing term and selected pages.
With JavaScript/browser support, leaving changed or retained edits warns before
discarding them; cancel keeps the original tab. An ordinary valid **Save and review
draft** proceeds through the existing server validation and revision checks.
Invalid prices retain all entered values and page choices for correction. Existing
stale/unconfirmed responses still pause saving; the local warning also protects
those retained fields while checking saved offers in a new tab.

On an existing draft, **Preview saved draft (new tab)** shows only the last saved
revision without changing or discarding the editor. Recovery also has an explicit
**Back to offer drafts** path. Neither action publishes content, creates checkout
or changes access. Without JavaScript, existing server saving/recovery still works,
but the leave warning is unavailable. This adds no offline storage or crash/retry
recovery guarantee.

Synthetic390/1440px routed browser checks cover price validation retention, page
selection/term edits, canceled/confirmed navigation, saved-preview comparison,
stale and failed-audit recovery, scoped reads and revoked-writer denial. A separate
no-JavaScript journey saves/reviews a draft with checkout unavailable. Human novice,
AT/device/cross-browser/actual-host and protected delivery/payment acceptance remain
open. No authorization/provider/business-policy changes or activation are included;
032/042 backup gates,043 pause,source044/045 and release safeguards remain.

The private My access library, sign-in and member-page views use a dedicated
same-origin stylesheet with no public CDN requests or JavaScript. The
presentation supports light/dark appearance, keyboard use and narrow layouts.
Existing download, account, grant, sign-out, no-store and revocation checks
remain unchanged. This does not enable payments or expand protected delivery.
