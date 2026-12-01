# Shared site workspace navigation

This source acceptance maps the original foundation criterion, “Deliver consistent
site workspace navigation, Edit design/Manage content deep links and clear module
state”, to the currently implemented workspaces. It also supports the linked UX
criterion for design deep links preserving site context, roles and tenant isolation.
It does not complete either broad card or its separate human/assistive-technology gates.

## Entry and return paths

The shared Website menu appears on the selected site's Overview (including health),
Edit website, Media, Messages, Email alerts, Statistics, Articles, Forum, Products, Paid
access and Redirects workspaces. Links use the service returned by the existing
customer-scoped destination lookup. Every workspace returns to the same site's
Overview or design/content workspaces. Descendant editors and private previews
retain their existing location marker, data ownership and truthful saved/private/
unavailable status. The later shared Media increment adds the image workspace;
it does not save editor drafts or publish content on navigation.

Builder links require the existing plan entitlement and explicit website enrollment.
Statistics remains available for an owned hosting website without Builder enrollment;
its menu projects the same existing enrollment policy. Customer-only module links
are omitted for an actor without that role. Existing legacy customer-scoped catalog,
Builder and Messages reads retain their current semantics; destination and write
checks remain authoritative. Admin, signed-out and foreign-tenant requests do not
receive a site's private menu. The real Statistics route now resolves its controller;
previous standalone rendering tests did not exercise this missing resolver entry.

## Unsaved edits

Existing article, Forum, Store product/options/settings, paid offer, email settings
and Builder editor guards retain their specialized recovery and validation behavior.
The shared fallback covers other POST editing forms, including Blog layout, private
pages, member forms, quote quantities and redirect drafts. It checks text, multiline
text, select, checkbox/radio and file controls against their original values. It
ignores GET filters and readonly/disabled/hidden controls. It never submits a form,
changes a field, saves to browser storage or selects a release.

Canceling the browser's leave warning keeps every control in the current document.
A valid explicit submit may navigate; invalid/canceled submits and later input remain
protected. Restored history pages are checked again. Retained failed-save data is
marked unsaved even when the returned fields are now their HTML defaults; paused
recovery without a save form is protected too. Accepting a discard does not promise
cross-reload persistence or recovery of browser file selections.

## Verification scope

`WorkspaceNavigationTest.mjs`, run in the ordinary hosted browser job, dispatches the
production router/controllers/views against disposable SQLite and synthetic actors.
It covers the implemented entries and return paths at 390/1440px on two same-owner sites,
foreign tenant/admin/signed-out denial, keyboard targets/focus/overflow, repeated
cancel, Back/restored entries, existing design-to-Messages journeys, secondary
validation/save recovery and interrupted/newer routed navigation. Module guard
scripts and Bootstrap are served from local fixture assets; no external service is
contacted. PHP routed tests additionally cover enrollment and role changes and
failed-save retained controls. Focused JavaScript VM tests cover fallback lifecycle,
late canceled submit, files, defaults, repeat and paused recovery behavior.

Fixture schema conversion creates only temporary SQLite tables. It does not run
live migrations or activate 043/044/045/048. No provider, worker, live publication,
email, payment, native host activation or production deployment is exercised.

Human beginner and assistive-technology testing, production/runtime acceptance and
the cards' other original criteria remain separate and open. Hosted test evidence
must be linked to the exact reviewed PR head before accepting the navigation item.

## Development acceptance, November 30, 2026

The integrated main baseline `4152d9902423067765b6da28643f2da7f8e93e89`
rendered two nested `main` landmarks on Statistics and its error pages. A new
production-router/layout regression reproduced the duplicate before the repair.
Statistics now uses a named section inside the existing application main, keeping
the skip link attached to the one actual main landmark. The test covers normal
200, invalid-filter 422, missing-site 404 and database-unavailable 503 responses,
including denial of private site navigation on error pages.

Fresh local Chromium 143 / Playwright 1.57 browser validation passed all 17
workspace tests at 390px and 1440px. This includes all ten module entry/return
paths on two synthetic sites, keyboard focus, canceled navigation, retained fields,
Back, validation recovery, interrupted requests, tenant/actor denial, and the new
Statistics skip-link checks. Nine focused PHP cases passed. The separate
JavaScript-disabled Statistics journeys passed at 390px and 1280px. That suite
allows only the existing shared navigation guard script while continuing to reject
write forms and every other script; scripts remain disabled in its browser context.

Eight workspace screenshots and ten Statistics-state screenshots were retained
on the dev server. Phone and wide integrated Statistics renders were visually
inspected for wrapping, readable status and unobscured controls. This is actual
browser rendering of disposable SQLite/synthetic-authentication journeys. It does
not represent live visitor collection, a real customer login journey, human novice
testing, screen-reader testing, an independent source review or completion of the
other foundation requirements. Deployment identity and review status are recorded
separately on the linked Trello foundation card.
