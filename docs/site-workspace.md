# Website workspace

The customer opens a website from their dashboard. The website overview keeps
hosting status, domains, backups and related services together. From there, the
same website navigation leads to the builder and the daily content tools. All
workspace URLs keep the service ID in the path, so a customer with two websites
can tell which one they are working on and return to the same overview.

## Current routes and owners

| Workspace | Entry point | Source and responsibilities |
| --- | --- | --- |
| Overview | `/services/{id}` | `CustomerController::serviceDetail` loads the customer's service through `ServiceQueryService::forCustomer`. `views/customer/service-detail.php` shows hosting and the launch checklist. |
| Edit website | `/services/{id}/builder` | `BuilderController` and `BuilderService` manage pages, appearance, page-form design, starter templates, saved drafts and whole-site publication. `builder-index.php` links to the page editor, draft preview and shared Media workspace. |
| Media | `/services/{id}/media` | `MediaController` and `WebsiteMedia` manage the existing website image collection. Customers upload, search and choose images for Builder and Articles without publishing or saving the editor. See [shared website media](shared-website-media.md). |
| Messages | `/services/{id}/forms` and `/forms/{submissionId}` under the same service | `SiteWorkspaceController` and `FormService` provide a paginated inbox and individual messages. Direct owners can [read and organize results in place](website-inbox-reader.md). The public `POST /forms/submit/{websiteId}/{pageId}` reads an enabled form from the published page revision. |
| Email alerts | `/services/{id}/forms/email-settings` | `SiteWorkspaceController` and `FormsDeliveryService` manage the recipient and delivery state. Pending email work and saved submissions have separate outcomes. |
| Articles | `/services/{id}/articles` | `BlogController` and `BlogService` provide drafts, saved-version restore and private publication plans tied to saved revisions. Blog layout under Edit website sets the design for private article, list and topic archive previews. `BlogReleaseRenderer` prepares release artifacts separately. Publishing and automatic scheduling remain open. |
| Forum | `/services/{id}/forum` | Customers manage private discussion categories, create and moderate threads, and review owner reports for the selected website. |
| Products | `/services/{id}/store/products` | Customers create, edit and preview private product drafts with shared Media photos, manage variant stock and low-stock settings, and save checkout quotes for the selected website. |
| Paid access | `/services/{id}/paid-access` | Owners draft and review offers and grant invited site members access to private PDFs or a specific private page publication. Offer saves append immutable price and page bindings. |

`views/customer/partials/site-navigation.php` owns the shared labels, order and
active states. On phones, the **Website menu** displays the current section and
opens the same destinations with a tap or keyboard press. The builder landing
and the website overview use the same links as the content workspaces. Custom
hosting can use Messages and Email alerts
where a website exists, with access to Edit website, Media, Articles, Forum, Products and Paid access determined by
`BuilderEnrollmentPolicy`. A service without a website has its own overview and
dashboard link. Controllers and services enforce ownership on every read or
write, including IDs copied from another site.

## Planned modules

| Module | Operations in the control panel | Design and preview in the builder |
| --- | --- | --- |
| Forum | Member access, replies, member reporting and moderator permissions | Theme and category or thread layouts using a preview for the selected site |
| Store | Publishing products, tracking stock across orders, and fulfillment | Catalog, product, cart and storefront presentation |
| Paid access | Offer activation, payment-linked entitlements and published page protection | Plan display and what members or visitors see on members-only pages |

These remaining workflows still need routes and implementation. The builder owns
Blog preview design while the control panel owns article drafts. Store orders
and paid-access entitlements belong to the selected
website. Platform hosting invoices and subscriptions continue to belong to
the customer's billing account.

The shared Media workspace serves Builder, article and private product images. Public Store presentation,
site-level staff permissions, unified member profiles and a site switcher remain open.
Each module needs the same durable ownership checks, clear save and publish
states, responsive navigation and a recovery path for errors. Keep live provider
and clean-host acceptance tracked independently from source or fixture checks.

## Content navigation while editing a page

The create/edit page designer now includes the same selected-website menu as the
Builder overview and content workspaces. **Messages**, **Articles**, **Forum**,
**Products** and **Paid access** open the existing daily operations pages for that
service. **Edit website** is marked as the current location while a page editor
is open. The menu is outside the page-save and image-search forms, so navigation
does not submit either form. The compact keyboard-operable menu is used on phones.
Builder still owns appearance/layout; content workspaces own daily operations.

The existing unsaved-design warning also applies to these links: cancel leaving
to retain the current fields, or deliberately leave to manage content. No new
storage, autosave or history persistence is introduced. After leaving deliberately,
browser Back may restore the prior document or reload its last saved draft; do
not rely on it as a save. Return through **Edit website** for the same selected
site and reopen the page to continue. No arbitrary return URL or permissions
expansion is added; destination controllers retain their existing checks.

`WorkspaceNavigationTest.mjs` uses actual registered Builder and Messages routes,
real services/views and one disposable SQLite database. Its 390px/1440px journeys
exercise dirty-edit cancellation, deliberate transition to the inbox, browser
Back, repeated design/content round trips, scoped links, keyboard focus and target
size, foreign website/customer denial, signed-out and administrator redirects,
and unchanged revision/audit/job counts and publication directory. HTTP and auth
identities are synthetic; no provider, host or public submission is contacted.
Run with `PHP_BINARY`, `FORMS_BOOTSTRAP_CSS`, `PLAYWRIGHT_MODULE` and `CHROMIUM_BIN`
as for the other routed browser tests. Optional `WORKSPACE_SCREENSHOT_DIR` writes
viewport screenshots to an existing directory. Human novice, assistive technology,
physical-device, cross-browser and actual-host acceptance remain unverified.
