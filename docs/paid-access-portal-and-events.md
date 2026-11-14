# Paid Access member portal and payment events

## Member portal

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

Before activation, verify duplicate and out-of-order events, mismatched amounts
or site bindings, uncertain writes, paid-through cancellation, refunds, grace
expiry, revoked memberships and direct file access. Exercise each state with
synthetic events and a sample website. Provider configuration, fulfillment and
human browser acceptance require their own evidence.
