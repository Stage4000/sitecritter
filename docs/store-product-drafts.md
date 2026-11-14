# Private store product drafts

The Products link in the website workspace opens a draft catalog for the selected
website. Add a product, enter a name, SKU and USD price, and save it. Reopen the
draft from Products to edit its details or preview the saved product in a new tab.
The availability label is part of the preview.

The control panel uses the existing customer identity and builder enrollment
checks. Product reads bind the current customer, service and website. Saves check
CSRF, recheck ownership under lock, and commit the product revision and audit
record together. Each SKU is unique within its website. Prices use exact USD
decimals and never pass through floating-point arithmetic. A stale or unconfirmed
save keeps the submitted values visible while the user opens the saved draft.

The draft catalog is separate from SiteCritter's hosting plans. Variants, store
settings, stock counts and reservations, themed public storefront pages, cart,
orders, fulfillment, refunds and payment integration remain open.

The routed SQLite acceptance test starts from the website overview and exercises
the production route registry, controllers and views with sample data. It
verifies draft creation and editing, private preview, site and customer isolation,
stale revision recovery, exact price formatting, duplicate SKU handling, and
rollback when the audit record cannot be written. Live deployment and human
usability testing remain open.

Chromium checks with intercepted sample data at 390 px and 1440 px covered
keyboard navigation, saving and previewing a draft, retaining an old tab's edits
after a conflict, and refusing a different site or customer.
