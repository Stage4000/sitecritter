# SiteCritter product design pass

This is a living checklist for the draft PR. Do not mark it ready just because the first screen looks better or CI is green.

## Standard for each surface

- The heading tells someone where they are. The next useful action stands out without competing equally with another primary button.
- Show the saved state in plain language. Make loading, empty, unavailable, failed, and confirmed states distinct. Never imply live verification, publication, or payment from a preview or a record.
- Preserve ownership, roles, confirmations, URLs, and native form behavior. The redesign must not turn a read into a write or change the product's boundaries.
- Inspect the flow on desktop and a 320px phone, in light and dark, at 200% text, with keyboard focus visible and reduced motion respected. Where native controls already work without JavaScript, keep that path.
- Keep custom-site hosting independent of Builder. Use the existing mascot only where it helps orient people. Keep the public sites independent of the panel's visual styling.

## Beginner and power-user paths

- Default to one recommended next step and clearly explain why it matters. Use short optional help where a beginner may need it.
- Keep native deep links, action shortcuts, search, filters and full saved records available to experienced operators. No forced tour or extra confirmation for a read-only action.
- An expert shortcut must land at the intended control. A beginner must be able to recover from a blocked step without guessing what to do next.

## Dashboard-first content management

- Use the website dashboard to manage products, blog articles, form submissions, discussions and paid access. An eligible owner should not have to launch the editor to complete these everyday tasks.
- Use Builder to design pages, place content blocks and review the layout before publishing. Put operational shortcuts on the website overview rather than hiding them in an editor menu.
- The Form Inbox returns to the website tools by keyboard and distinguishes saved messages from alerts. Empty filtered views can clear the search and page filter without changing the current folder or alert scope.
- Blog drafts keep the website-tools return and make older drafts reachable before the list. Recover from a failed title search without clearing the chosen topic; drafting and preview still do not publish.
- Store product drafts distinguish private editing from public catalog review. Recover from a dead-end search without losing the saved availability filter, or keep the query while widening availability.
- Forum moderation keeps the return to the originating report queue above the decision, explains report resolution separately from thread visibility, and links the queue back to website tools.
- Backup requests show current scope before submission: where no Builder website record exists, the request covers service information only. Past entries keep their recorded coverage. Existing custom sites have a separate hosting path: connect a domain or check saved launch evidence, then review what backups cover. Do not imply an upload, database, or live recovery tool is available when it is not.
- Verify each module opens directly with its existing role, plan and enrollment rules. Do not imply that a custom hosting site has modules it does not have or that editing content publishes it.

## Completed implementation review — December 5, 2026

The candidate integrates main `1b3b7fd` without dropping its Builder export/template,
Forum history, Statistics, Forms save-race, stock-count, variant-batch or media-description changes. The review below
covers the implementation and synthetic browser behavior; an actual device or
screen-reader acceptance review is a separate delivery gate.

The shared product theme now uses a red primary palette with clean light and dark
surfaces, static geometric accents and contextual mascot scenes. The public hero
uses concrete challenger positioning; full-resolution 1536 × 1024 scene masters
and responsive delivery images replace enlargement of the small guide icon.
See the [brand specification](sitecritter-brand-spec.md) and
[red scene provenance](sitecritter-red-scene-provenance.json) for asset boundaries,
exact prompts and digests. Existing customer-site themes remain independent.

| Surface | Implemented flow and focused evidence |
| --- | --- |
| Customer dashboard and billing | One recommended next step; compact native mobile tools; direct service, account and invoice links; independent service/invoice filters; unpaid, paid and waived records remain distinct. Active custom hosting reaches Statistics without a Builder record. `CustomerProductPolishTest`, `CustomerDashboardWorkspaceTest`, `CustomerDashboardCustomHostingTest` and existing billing/filter tests cover these boundaries. |
| Website, domains, DNS, HTTPS, backups and email | Guided next steps coexist with direct task links. Recorded evidence, queued requests and verified state have distinct copy. Backup scope is stated before submission, including service-information-only requests without a Builder record. Mailbox saves return to the exact saved mailbox and preserve independent searches. `CustomerServiceNavigationTest`, `SiteConnectionWorkspaceTest`, `BackupSummaryTest` and the mailbox navigation/return tests cover the native paths. |
| Builder and everyday content | Builder landing, editing, saved previews and release review separate Save, Preview and Publish. Website tools remain native and keyboard reachable. Forms, Blog, Store and Forum retain direct operations and filtered-empty recovery. `BuilderAuthoringReleaseTest`, `BuilderPublicationTest`, `FormsReceiptWorkflowTest`, `BlogWorkspacePolishTest`, `StoreWorkspacePolishTest` and `ForumModerationTest` cover these flows. |
| Plans, onboarding and trials | Public plans distinguish selection from ordering; consent and payment state remain explicit. A converted trial links directly to saved invoices/payment status. Active cancellation keeps its unchecked confirmation and native required control. `SignupFunnelTest`, `TrialBillingNavigationTest` and trial-review browser tests cover these states. |
| Staff operations and support | Staff summaries, open alerts, jobs and saved billing records expose direct queue/record links with useful empty states. The initial-invoice waiver form uses the existing full-admin presentation guard; read-only staff see an explanation. Missing Builder metadata does not claim that a custom site is absent. The staff Support inbox keeps SiteCritter tickets separate from visitor tickets, with optional guidance and direct queue/conversation jumps. `AdminDashboardPolishTest`, `StaffBillingControlsViewTest`, `StaffSupportHandoffTest` and Support recovery tests cover the role/queue boundaries. |
| Public account, catalog, Forum and support | Account entry, product review, public catalog/Forum and visitor Support retain their own styling and truthful waiting/error/confirmation states. Public customer-site output stays independent of private panel styling. `SignupFunnelTest`, `StoreCatalogPublicationTest`, `ForumPublicationTest` and Support recovery tests cover the existing contracts. |

### Required candidate checks

- Run the real screenshot route/view/template inventory, HTML and native editor-failure fixtures, then coverage validation. Inventory is not a PNG-capture claim.
- Run `PanelFieldLabelsTest`, `WorkspaceAppearanceTest` and `StaffAppearanceTest` with the actual candidate styles and local Bootstrap assets.
- Retain targeted native/no-JavaScript, narrow phone, dark, 200%-text and keyboard checks, and inspect their actual captures. Do not replace behavioral assertions with static markup checks.
- Run full configured PHPStan, repository syntax checks, actionlint, CI-scope tests and the fresh hosted CI matrix on the published head. Fix relevant review findings before marking ready.

### Delivery boundaries

Human/device/screen-reader acceptance and actual native-hosting, mail, billing or
recovery acceptance remain separate. This PR changes presentation and navigation;
it does not install or activate a backend, migrate customer data, prove live
publication/payment, or authorize deployment. Full-platform PNG export is not a
prerequisite substituted for the native interaction and appearance checks above.
Do not mark a broad Trello module complete from this design increment. Mark the
corresponding design card done only after its complete scope is accepted and the
PR is merged. CI success alone does not establish that acceptance.
