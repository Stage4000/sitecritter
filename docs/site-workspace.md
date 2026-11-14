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
| Edit website | `/services/{id}/builder` | `BuilderController` and `BuilderService` manage pages, appearance, page-form design, starter templates, media, saved drafts and whole-site publication. `builder-index.php` links to the page editor and draft preview. |
| Messages | `/services/{id}/forms` and `/forms/{submissionId}` under the same service | `SiteWorkspaceController` and `FormService` provide a paginated inbox and individual messages. The public `POST /forms/submit/{websiteId}/{pageId}` reads an enabled form from the published page revision. |
| Email alerts | `/services/{id}/forms/email-settings` | `SiteWorkspaceController` and `FormsDeliveryService` manage the recipient and delivery state. Pending email work and saved submissions have separate outcomes. |
| Articles | `/services/{id}/articles` | `BlogController` and `BlogService` provide drafts, saved-version restore and private previews through the `article-*.php` views. `BlogReleaseRenderer` prepares release artifacts as a separate layer. Publishing and scheduling remain open. |
| Forum | `/services/{id}/forum` | `ForumController` and `ForumCategoryService` let customers add, edit, archive and restore private discussion categories for the selected website. |
| Products | `/services/{id}/store/products` | `StoreProductsController` and `StoreProducts` let customers create, edit and preview private product drafts for the selected website. |

`views/customer/partials/site-navigation.php` owns the shared labels, order and
active states. The builder landing and the website overview use the same links
as the content workspaces. Custom hosting can use Messages and Email alerts
where a website exists, with access to Edit website, Articles, Forum and Products determined by
`BuilderEnrollmentPolicy`. A service without a website has its own overview and
dashboard link. Controllers and services enforce ownership on every read or
write, including IDs copied from another site.

## Planned modules

| Module | Operations in the control panel | Design and preview in the builder |
| --- | --- | --- |
| Forum | Threads, member access, reports and moderation | Theme and category or thread layouts using a preview for the selected site |
| Store | Publishing products, inventory, orders and fulfillment | Catalog, product, cart and storefront presentation |
| Paid access | Offers, subscribers, entitlements and revocations | Plan display and what members or visitors see on members-only pages |

These remaining workflows still need routes and implementation. Article layouts also belong
in the builder, with the control panel responsible for the saved or scheduled
article. Store orders and paid-access entitlements belong to the selected
website. Platform hosting invoices and subscriptions continue to belong to
the customer's billing account.

Shared media outside the existing builder and article-photo flow, site-level
staff permissions, unified member profiles and a site switcher remain open.
Each module needs the same durable ownership checks, clear save and publish
states, responsive navigation and a recovery path for errors. Keep live provider
and clean-host acceptance tracked independently from source or fixture checks.
