<?php
$productTypes = [
    'website_hosting' => [
        'label' => 'Website hosting',
        'description' => 'Set a monthly hosting price, storage, and whether this plan includes the website builder.',
        'priceLabel' => 'Monthly hosting price (USD)',
        'mailLabel' => 'Included email accounts',
        'mailDefault' => 1,
    ],
    'email_service' => [
        'label' => 'Business email',
        'description' => 'Set the monthly price for one inbox and the maximum a customer may order. The invoice is the price per inbox multiplied by the number purchased.',
        'priceLabel' => 'Price per inbox per month (USD)',
        'mailLabel' => 'Maximum inboxes per order',
        'mailDefault' => 1,
    ],
    'domain_service' => [
        'label' => 'Domain service',
        'description' => 'Record the annual catalog rate. Registrations and renewals use the separate domain workflow; this is not a standalone checkout.',
        'priceLabel' => 'Annual domain rate (USD)',
        'mailLabel' => '',
        'mailDefault' => 0,
    ],
];
?>
<div class="container py-4 site-admin">
    <?php if (!empty($canEditProducts)): ?><p><a href="/admin/trial-offers">Configure website trial offers</a></p><?php endif; ?>
    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card table-card">
                <div class="card-body">
                    <h1 class="h4 mb-2">Create product and plan</h1>
                    <p class="mb-3">Choose a service type to see its form.</p>
                    <?php foreach ($productTypes as $type => $productType): ?>
                        <?php $prefix = 'product-' . $type; ?>
                        <details class="border rounded p-3 mb-3"<?= $type === 'website_hosting' ? ' open' : '' ?>>
                            <summary class="fw-semibold"><?= e($productType['label']) ?></summary>
                            <form class="mt-3 product-plan-create" method="post" action="/admin/products" aria-label="Create <?= e($productType['label']) ?> plan">
                                <?= csrf_input() ?>
                                <input type="hidden" name="service_type" value="<?= e($type) ?>">
                                <p id="<?= e($prefix) ?>-price-help" class="small"><?= e($productType['description']) ?></p>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-name">Product name</label>
                                    <input class="form-control" id="<?= e($prefix) ?>-name" type="text" name="product_name" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-description">Description</label>
                                    <textarea class="form-control" id="<?= e($prefix) ?>-description" name="description" rows="2"></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-plan">Plan name</label>
                                    <input class="form-control" id="<?= e($prefix) ?>-plan" type="text" name="plan_name" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-price"><?= e($productType['priceLabel']) ?></label>
                                    <input class="form-control" id="<?= e($prefix) ?>-price" type="number" step="0.01" min="0" max="99999999.99" name="<?= $type === 'website_hosting' ? 'price_monthly' : 'billing_unit_amount' ?>" aria-describedby="<?= e($prefix) ?>-price-help" required>
                                </div>
                                <?php if ($type !== 'domain_service'): ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-storage">Storage (GB)</label>
                                        <input class="form-control" id="<?= e($prefix) ?>-storage" type="number" min="1" name="storage_gb" value="10" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-inboxes"><?= e($productType['mailLabel']) ?></label>
                                        <input class="form-control" id="<?= e($prefix) ?>-inboxes" type="number" min="<?= $type === 'email_service' ? 1 : 0 ?>" <?= $type === 'email_service' ? 'max="1000"' : '' ?> name="email_accounts" value="<?= e((string) $productType['mailDefault']) ?>" required>
                                    </div>
                                <?php else: ?>
                                    <input type="hidden" name="storage_gb" value="1">
                                    <input type="hidden" name="email_accounts" value="0">
                                <?php endif; ?>
                                <?php if ($type === 'website_hosting'): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="builder_enabled" id="<?= e($prefix) ?>-builder" value="1" checked>
                                        <label class="form-check-label" for="<?= e($prefix) ?>-builder">Enable website builder</label>
                                    </div>
                                    <?php if (!empty($canEditProducts)): ?>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="checkbox" name="free_website_signup" id="hosting-free-signup" value="1">
                                            <label class="form-check-label" for="hosting-free-signup">Offer free websites by approval</label>
                                            <div class="form-text">Enter $0.00. A Super Admin must approve a customer before they can start one website on this plan.</div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <button class="btn btn-primary w-100" type="submit">Create <?= e(strtolower($productType['label'])) ?> plan</button>
                            </form>
                        </details>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card table-card">
                <div class="card-body">
                    <h2 class="h5 mb-3">Existing plans</h2>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Plans table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Product</th><th scope="col">Plan</th><th scope="col">Price and terms</th><th scope="col">Service type</th></tr></thead>
                            <tbody>
                                <?php $removalOffered = []; ?>
                                <?php foreach ($plans as $plan): ?>
                                    <tr>
                                        <td><?= e($plan['product_name']) ?></td>
                                        <td><?= e($plan['name']) ?></td>
                                        <td><?= format_money($plan['billing_unit_amount'] ?? $plan['price_monthly']) ?>
                                            <?= e(match ($plan['billing_model'] ?? null) {
                                                'email_per_inbox_month' => 'per inbox / month',
                                                'domain_annual' => 'per year (catalog only)',
                                                default => ($plan['service_type'] ?? '') === 'website_hosting' ? 'per month' : 'legacy flat / month',
                                            }) ?></td>
                                        <td><?= e($productTypes[$plan['service_type']]['label'] ?? $plan['service_type']) ?></td>
                                    </tr>
                                    <?php if (!empty($canEditProducts)): ?>
                                        <tr>
                                            <td colspan="4">
                                                <details class="p-2">
                                                    <summary><span class="text-primary">Edit <?= e($plan['product_name']) ?> / <?= e($plan['name']) ?></span></summary>
                                                    <form class="row g-2 mt-2" method="post" action="/admin/products/<?= e((string) $plan['id']) ?>/edit">
                                                        <?= csrf_input() ?>
                                                        <input type="hidden" name="edit_version" value="<?= e(\App\Services\CatalogService::productEditVersion($plan)) ?>">
                                                        <label class="col-md-6 form-label">Product name
                                                            <input class="form-control" name="product_name" value="<?= e($plan['product_name']) ?>" maxlength="255" required>
                                                        </label>
                                                        <label class="col-md-6 form-label">Plan name
                                                            <input class="form-control" name="plan_name" value="<?= e($plan['name']) ?>" maxlength="255" required>
                                                        </label>
                                                        <label class="col-12 form-label">Description
                                                            <textarea class="form-control" name="description" rows="2" maxlength="2000"><?= e((string) ($plan['product_description'] ?? '')) ?></textarea>
                                                        </label>
                                                        <label class="col-md-6 form-label"><?= e(match ($plan['billing_model'] ?? null) {
                                                            'email_per_inbox_month' => 'Price per inbox per month (USD)',
                                                            'domain_annual' => 'Catalog rate per year (USD)',
                                                            default => 'Flat price per month (USD)',
                                                        }) ?>
                                                            <input class="form-control" name="price" type="number" min="0" step="0.01" max="99999999.99" value="<?= e((string) ($plan['billing_unit_amount'] ?? $plan['price_monthly'])) ?>" required>
                                                        </label>
                                                        <div class="col-12"><p class="form-text mb-2">Price changes apply only to new orders. Existing subscription prices and billing terms are unchanged. Product names and descriptions are shared by any other plans for the same product.</p>
                                                            <button class="btn btn-outline-primary" type="submit">Save changes</button>
                                                        </div>
                                                    </form>
                                                </details>
                                                <?php $productId = (int) $plan['product_id']; ?>
                                                <?php if (!isset($removalOffered[$productId])): ?>
                                                    <?php $removalOffered[$productId] = true; ?>
                                                    <details class="p-2">
                                                        <summary><span class="text-danger">Remove <?= e($plan['product_name']) ?> from sale</span></summary>
                                                        <form class="mt-2" method="post" action="/admin/products/<?= $productId ?>/remove-from-sale">
                                                            <?= csrf_input() ?>
                                                            <input type="hidden" name="removal_version" value="<?= e(\App\Services\CatalogService::productRemovalVersion($plan)) ?>">
                                                            <p>All plans for this product disappear from the catalog. Existing services, subscriptions and invoices stay unchanged.</p>
                                                            <label class="form-check mb-2">
                                                                <input class="form-check-input" type="checkbox" name="confirm_remove" value="1" required>
                                                                <span class="form-check-label">I want to stop selling this product.</span>
                                                            </label>
                                                            <button class="btn btn-outline-danger" type="submit">Remove from sale</button>
                                                        </form>
                                                    </details>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
