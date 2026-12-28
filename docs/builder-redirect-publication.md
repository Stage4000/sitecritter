# Redirect publication integration

This integrates the current-main link review (PR82) and PR97 release builder into an owner workflow. PR97 predecessor head `2d1ff28d650e8ce1ea21ca7569d9af51990c3ca5` was reverified: primary43926323630, compatibility43926323814 and both recovery lanes passed. Those are predecessor results, not integration acceptance.

## Routing inventory

Before this change, Builder saved mutable page addresses and revisions; `/builder` offered read-only redirect proposals and link review. Legacy publish committed published revision metadata then wrote mutable HTML files, without applying redirect proposals. PR97 added a deterministic checksummed release/canonical/sitemap builder and rootless Apache artifact selection rehearsal; it did not save redirect rules or expose owner publication.

The new `/services/{id}/builder/releases` GET/POST workspace saves revisioned redirect rules and optional page omissions, reports changed addresses against the selected release, reviews internal links, and requires explicit confirmation of an exact content hash before selecting an immutable release. Save, restore, publish, rollback and withdrawal are distinct audited actions. Current actor/customer authority, Builder enrollment and stale revision are rechecked inside the transaction. Publisher and form receipt paths serialize on website/page rows. Publication/rollback bind the existing form authority to the exact selected page revisions; withdrawal and omission disable those receipts.

Review also keeps paths from a verified selected release visible when the
original saved pages are no longer in the draft. It distinguishes a different
page at the same address, a checked redirect, a missing next route, and a
candidate not yet ready. This comparison makes no live request and does not
retire the old selected path. Explicitly selecting the next checked release
is still required.

Migration048 is **code only** here. It adds isolated InnoDB draft/release tables; migration043 remains paused. No production migration, publication, URL change, provider/payment or owner-computer action is authorized by this source change.

## Preview and approve a saved website

Open **Publish & redirects** from the website menu. Select **Open site
preview** on the website cover to walk through the saved pages. **Resume
preview** picks the next included page you haven’t viewed, even if a list
filter hides it. Each opening checks the saved website again. **Preview
pages first** opens the page gallery instead. With scripts off, use the
individual **Preview** links.

The cover can show one photo from the checked homepage. It uses a local
JPEG, PNG or WebP up to 192 KiB and at least 320 × 160 pixels. For larger
built-in photos, review uses a small packaged copy only when the homepage
image and the copy both match their recorded fingerprints. The full photo
stays in the release. An illustration stands in for oversized uploads and
missing or changed copies. The review never requests the live address or an
external photo.

The viewed count lasts only for this visit. You can go straight to link
checks at any time. Viewing pages doesn’t grant approval. If you change
redirects or page exclusions, save the draft and review the new version.
With scripts off, trying to approve pending changes keeps those edits on
screen and leaves the selection alone. After editing in another tab,
choose **Recheck saved pages**.

Confirm the version you want and choose **Publish checked release**.
The launch checklist covers separate tasks such as connecting your
domain and enabling HTTPS.

## Binding and release scope

Stripe settlement writes `paid` on the invoice and `current` on the service.
For a standard Builder subscription in that state, the active period must
point to a single paid initial or renewal invoice for that customer and
service. The payment, saved Checkout session, amounts, order and settlement
audit must agree. Missing or ambiguous records, expired periods, holds and raw
hosting plans do not qualify through this path. A successful browser return
alone cannot authorize publication. Free websites, documented waivers and
existing services with the legacy `paid` marker retain their separate checks.

If a settled invoice has no matching saved Checkout session, reconcile the
records before retrying. Do not change the billing marker to force a release.
The same policy applies when reviewing, selecting or serving a checked
release and when validating a backup destination.

The destination comes from trusted operator application configuration `builder.release_bindings[serviceId] = ['website_id'=>..., 'customer_id'=>..., 'origin'=>'https://...']`, never Host or form input. The service/customer/website and one owned `dns_ready` primary domain must still match. A missing binding fails closed; the fixture supplies only `.invalid` synthetic identities. This database/configuration binding is not evidence of installed TLS, real domain control or production host activation. Those existing holds remain.

Bound checked-release sites cannot use legacy Builder publish/unpublish. Their Builder controls point to the new workspace. Sites without a binding retain legacy publishing only when the application can verify that there is no selected release and no checked release history. A redirect draft alone does not change this. A withdrawn release still counts as history.

If the operator record disappears or history cannot be read, the owner can still edit and preview drafts. Builder holds legacy publishing, unpublishing, imports and output regeneration. New visitor inquiries cannot fall back to mutable page data. Existing messages stay in the inbox. Verify the original destination and history before reviewing the selected release again. Do not clear history or use a legacy restore to make the hold disappear.

The selected release, published revision authority and audit commit together. Hash/read-back errors leave the prior selection and metadata intact. A corrupt current artifact is denied but recovery controls stay available for an intact prior release. Rollback rechecks current ownership, origin and managed paths rather than regenerating old bytes from new drafts.

Referenced owned uploads are copied into checksummed `media/<hash>.<extension>` release files. Foreign/missing/symlinked/invalid/oversize uploads fail closed. No remote image or external-site request is made. The release envelope stores binary bytes as base64 in the database; decoded files are verified against the manifest before use. External links are ignored by the link checker; broken internal links list source and repair guidance and block selection. Valid redirect chains flatten to one canonical destination.

The native hosting production consumer/activation is still held. The synthetic acceptance consumer obtains **only the application's selected release**, then uses PR97's existing admitted rootless Apache fixture. It never serves an arbitrary newly built candidate. This makes the authorised controller-to-selected-snapshot-to-HTTP chain testable without changing any real host or site.

One checked rule covers the bare path and the published trailing-slash address. The application derives these two exact request paths when it reads its selected release, keeping the checksummed manifest and release ID intact. The fixture independently checks both paths against the manifest and probes them for renamed and omitted pages, then confirms that rollback restores the original canonical pages.

The checked release HTTP responder reads the current selection for each admitted GET or HEAD on the bound primary origin. It responds from the release’s exact HTML, sitemap, immutable media and redirect routes. It compares the original request path and marks its responses `Cache-Control: no-store` so a later visit can see a rollback or withdrawal. A bare page link keeps its query when redirected to the canonical path. Saved redirect rules point to their reviewed destination.

Delivery reads a bounded site profile and one size-capped release record. It verifies the artifact and checks the profile and selection revision again before responding. If ownership, enrollment, the primary domain, service availability or the revision changes during that check, the in-flight request is refused. The revision also covers redirect draft saves. A later request reads the current selection.

## Original acceptance matrix

| Original criterion | Implementation and acceptance evidence |
| --- | --- |
| Inventory current routing before code | Inventory above; main76e7edf and exact PR97 inspected before changes. |
| Old URLs resolve after explicit publish; drafts do not change selected routes | Revisioned saved draft and reviewed hash confirmation. New owner-controller/Apache journey probes before and after rename, rejected/stale approval, publication, removal and rollback. Hosted execution pending when this document was written. |
| Reject loops/conflicts/reserved/cross-tenant/open redirects; bounded chains | Existing PR82/97 validator reused; reserved platform paths added. Focused tests cover invalid rules, foreign page omissions, stale content, authority changes and managed-path changes. Chains remain at most five hops and are flattened. |
| Broken internal links show source/repair; unrelated external outages do not block | Existing report reused; selected-page review blocks unresolved internal issues, permits redirect repair recommendations and never fetches external sites. Focused tests pass. |
| Canonical/sitemap match selected public content; no draft/private leak | PR97 exact public revision renderer reused. Omitted/deleted page files and sitemap entries disappear only after publish. Protected/unverifiable revisions block release. Uploaded bytes are immutable. Focused tests and fixture exporter pass; rootless HTTP proof is in normal CI. |
| Reversible edits; renamed/deleted pages on mobile/keyboard | Save/edit/restore draft, explicit page omission, publish, rollback and withdraw controls. 390/1440px Playwright journeys use real routed PHP responses; pending hosted execution at document creation. Physical deletion uses a disposable PHP regression; omission preserves editor drafts. |

## Validation and limits

`BuilderRedirectPublicationTest.php` currently has15 focused cases, including actual FormService receipts across publish/draft/rollback/omit/withdraw. Source lint/type checks and aggregate results are recorded on the draft PR with exact head. The local wrapper required SimpleXML for unrelated NameSilo tests; one pre-existing renewal subprocess/runtime failure remains locally. Hosted aggregate is the decisive check; do not silently call the local aggregate clean.

The ordinary primary/compatibility CI jobs run both the predecessor rootless artifact checks and `BuilderOwnerPublishAcceptance.py`. The latter exercises actual owner controllers and the checked release responder behind one rootless Apache listener across publish, rename, omission, rollback and withdrawal. Native admission checks the fixture’s synthetic authority and prevents held or wrong-host requests from reaching the responder. Installed host and TLS acceptance remain separate.

Broad completion must distinguish synthetic source acceptance from real TLS/host/runtime/backup/recovery activation and human novice/screen-reader/real-device testing. Existing migration032/042 recovery and migration043 write pause, production/backups and deployment holds remain unchanged. Parent owns independent merge review and final Trello status; this work does not mark the card Done.

Omitting a page is reversible and preserves its source rows. An explicit publication can also replace a physically deleted page, then redirect its old address. Rollback refuses a release when its source page or revision is unavailable. The owner workflow does not delete source rows.

### Repair from a checked release backup

Manual and daily backups capture the selected checked release when the site has a verified binding and a selected release. The archive includes the immutable output, canonical redirects, the published redirect draft, and the exact public source revisions. The backup record stores its checksum and coverage. An unselected website keeps the legacy metadata backup behavior.

An administrator can choose **Repair saved release data** from the service’s Backups section for a completed checked release backup. The backup, service, current primary domain and original customer must match. When the backed-up release is still selected, the owner must first withdraw it or select another release. The queued worker checks the current administrator, the archive checksum, exact artifact and revisions, current reserved paths and conflicts before inserting any missing same-site records. Repair and completion commit together. It preserves current drafts, public selection, and form receipt and delivery history. The owner can then explicitly review and roll back to the repaired release.

Legacy metadata restores are unavailable for checked-release websites and for websites with checked release history after a binding is removed. The checked archive repairs one recorded release in the original website. Other draft content, submitted messages, arbitrary hosting files, application databases, and mail are outside its coverage. Recovering the website itself, moving an archive to another service, and accepting public delivery on an installed host remain separate work.
