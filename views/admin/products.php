<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/products' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$activeDraft, $canEditProducts, $catalogDraft, $catalogUnavailable, $draftType] = $scope('activeDraft', 'canEditProducts', 'catalogDraft', 'catalogUnavailable', 'draftType');
    [$editDraft, $editPaused, $editPrice, $editRecovering, $editValue] = $scope('editDraft', 'editPaused', 'editPrice', 'editRecovering', 'editValue');
    [$error, $field, $hasCreateDraft, $invalidDraftType, $key] = $scope('error', 'field', 'hasCreateDraft', 'invalidDraftType', 'key');
    [$label, $mailValue, $missingEdit, $paused, $plan] = $scope('label', 'mailValue', 'missingEdit', 'paused', 'plan');
    [$plans, $prefix, $priceField, $priceValue, $productId] = $scope('plans', 'prefix', 'priceField', 'priceValue', 'productId');
    [$productType, $productTypes, $recovering, $removalOffered, $saved] = $scope('productType', 'productTypes', 'recovering', 'removalOffered', 'saved');
    [$storageValue, $type] = $scope('storageValue', 'type');
}
?><?php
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
<?php
$catalogDraft ??= [];
$catalogUnavailable ??= false;
$hasCreateDraft = ($catalogDraft['kind'] ?? '') === 'create_product';
$draftType = $hasCreateDraft ? \App\Services\AdminCatalogDraft::value($catalogDraft, 'service_type') : 'website_hosting';
$invalidDraftType = $hasCreateDraft && !isset($productTypes[$draftType]);
$missingEdit = ($catalogDraft['kind'] ?? '') === 'edit_product'
    && !in_array((int) ($catalogDraft['planId'] ?? 0), array_map(static fn (array $plan): int => (int) $plan['id'], $plans), true);
?>
<div class="container py-4 site-admin" data-admin-catalog>
    <header class="site-module-header mb-4">
        <div><h1 class="h3 mb-2">Products and plans</h1><p class="text-muted mb-0">Manage the services customers can choose and the terms for new orders.</p></div>
        <a class="btn btn-primary" href="#add-product">Add product</a>
    </header>
    <nav class="site-module-tabs mb-4" aria-label="Catalog sections">
        <a href="/admin/products" aria-current="page">Products and plans</a><a href="/admin/templates">Starter templates</a>
        <?php if (!empty($canEditProducts)): ?><a href="/admin/trial-offers">Configure website trial offers</a><?php endif; ?>
    </nav>
    <section class="card table-card mb-4" aria-labelledby="catalog-plans-title">
        <div class="card-body">
            <h2 class="h5 mb-2" id="catalog-plans-title">Existing plans</h2>
            <?php if ($catalogUnavailable): ?><div class="site-empty-state" role="status"><h3 class="h6">Catalog temporarily unavailable</h3><p class="mb-0">We could not load the saved plans. Open a fresh catalog before starting another change.</p></div>
            <?php elseif ($plans === []): ?><div class="site-empty-state"><h3 class="h6">No products for sale yet</h3><p>Create a product and its first plan to make a service available in the catalog.</p><a href="#add-product">Add your first product</a></div>
            <?php else: ?><p class="small text-muted mb-3"><?= count($plans) ?> <?= count($plans) === 1 ? 'plan is' : 'plans are' ?> currently available for new orders.</p>
                    <div class="table-responsive" tabindex="0" role="region" aria-label="Plans table">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Product</th><th scope="col">Plan</th><th scope="col">Price and terms</th><th scope="col">Service type</th></tr></thead>
                            <tbody>
                                <?php $removalOffered = []; ?>
                                <?php foreach ($plans as $plan): ?>
                                    <?php
                                        $editDraft = ($catalogDraft['kind'] ?? '') === 'edit_product' && (int) ($catalogDraft['planId'] ?? 0) === (int) $plan['id'] ? $catalogDraft : [];
                                        $editRecovering = $editDraft !== [];
                                        $editPaused = !empty($editDraft['paused']);
                                        $editValue = static fn (string $key, string $saved): string => \App\Services\AdminCatalogDraft::value($editDraft, $key, $editRecovering ? '' : $saved);
                                        $editPrice = $editValue('price', (string) ($plan['billing_unit_amount'] ?? $plan['price_monthly']));
                                    ?>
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
                                                <details class="p-2"<?= $editRecovering ? ' open' : '' ?>>
                                                    <summary><span class="text-primary">Edit <?= e($plan['product_name']) ?> / <?= e($plan['name']) ?></span></summary>
                                                    <h3 class="h6 mt-3" id="edit-product-<?= (int) $plan['id'] ?>" tabindex="-1">Edit product and plan</h3>
                                                    <?php if ($editRecovering): ?>
                                                        <div class="alert alert-warning" role="alert" tabindex="-1" autofocus><strong>Your edits are not confirmed saved.</strong><p class="mb-1"><?= e((string) ($editDraft['message'] ?: 'Check the details below, then save deliberately.')) ?></p>
                                                        <?php if ($editDraft['errors'] !== []): ?><ul><?php foreach ($editDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                                                        <a href="/admin/products#edit-product-<?= (int) $plan['id'] ?>" target="_blank" rel="noopener noreferrer">Open latest saved plan (new tab)</a></div>
                                                    <?php endif; ?>
                                                    <?php if ($editPaused): ?><div class="row g-2 mt-2" role="group" aria-label="Retained product edit" data-catalog-draft data-catalog-rejected="true">
                                                    <?php else: ?><form class="row g-2 mt-2" method="post" action="/admin/products/<?= e((string) $plan['id']) ?>/edit" data-catalog-draft data-catalog-rejected="<?= $editRecovering ? 'true' : 'false' ?>"><?php endif; ?>
                                                        <?php if (!$editPaused): ?><?= csrf_input() ?>
                                                        <input type="hidden" name="edit_version" value="<?= e($editRecovering ? \App\Services\AdminCatalogDraft::value($editDraft, 'edit_version') : \App\Services\CatalogService::productEditVersion($plan)) ?>"><?php endif; ?>
                                                        <label class="col-md-6 form-label">Product name
                                                            <input class="form-control" name="product_name" value="<?= e($editValue('product_name', (string) $plan['product_name'])) ?>" maxlength="255" required>
                                                        </label>
                                                        <label class="col-md-6 form-label">Plan name
                                                            <input class="form-control" name="plan_name" value="<?= e($editValue('plan_name', (string) $plan['name'])) ?>" maxlength="255" required>
                                                        </label>
                                                        <label class="col-12 form-label">Description
                                                            <textarea class="form-control" name="description" rows="2" maxlength="2000"><?= e($editValue('description', (string) ($plan['product_description'] ?? ''))) ?></textarea>
                                                        </label>
                                                        <label class="col-md-6 form-label"><?= e(match ($plan['billing_model'] ?? null) {
                                                            'email_per_inbox_month' => 'Price per inbox per month (USD)',
                                                            'domain_annual' => 'Catalog rate per year (USD)',
                                                            default => 'Flat price per month (USD)',
                                                        }) ?>
                                                            <input class="form-control" name="price" type="<?= \App\Services\AdminCatalogDraft::numberType($editPrice) ?>" inputmode="decimal" min="0" step="0.01" max="99999999.99" value="<?= e($editPrice) ?>" required>
                                                        </label>
                                                        <div class="col-12"><p class="form-text mb-2">Price changes apply only to new orders. Existing subscription prices and billing terms are unchanged. Product names and descriptions are shared by any other plans for the same product.</p>
                                                            <?php if (!$editPaused): ?><button class="btn btn-outline-primary" type="submit">Save changes</button><?php else: ?><p class="mb-0">Saving is paused until you compare a fresh saved copy. This draft cannot overwrite a newer plan.</p><?php endif; ?>
                                                        </div>
                                                    <?php if ($editPaused): ?></div><?php else: ?></form><?php endif; ?>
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
            <?php endif; ?>
        </div>
    </section>

    <?php if ($missingEdit): ?>
        <section class="card card-body mb-4" data-catalog-draft data-catalog-rejected="true" aria-labelledby="missing-edit-title">
            <h2 class="h5" id="missing-edit-title" tabindex="-1" autofocus>Retained product edit</h2>
            <p role="alert"><?= e((string) ($catalogDraft['message'] ?: 'The selected plan is not currently available. Your draft is kept here for comparison.')) ?></p>
            <?php if ($catalogDraft['errors'] !== []): ?><ul><?php foreach ($catalogDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <dl><?php foreach (['product_name'=>'Product name','plan_name'=>'Plan name','description'=>'Description','price'=>'Price'] as $field=>$label): ?><dt><?= e($label) ?></dt><dd class="text-break"><?= nl2br(e(\App\Services\AdminCatalogDraft::value($catalogDraft, $field))) ?></dd><?php endforeach; ?></dl>
            <a href="/admin/products" target="_blank" rel="noopener noreferrer">Open latest saved catalog (new tab)</a>
        </section>
    <?php endif; ?>

    <details class="card table-card"<?= $hasCreateDraft ? ' open' : '' ?>>
        <summary class="p-4 fw-semibold">Add product</summary>
        <div class="card-body pt-0">
            <h2 class="h5" id="add-product" tabindex="-1">Create product and plan</h2>
            <p class="text-muted">Choose a service type, enter its details, then create the plan. Existing customer billing stays unchanged.</p>
            <?php if ($invalidDraftType): ?>
                <section class="alert alert-warning" data-catalog-draft data-catalog-rejected="true" aria-labelledby="invalid-service-type-title">
                    <h3 class="h6" id="invalid-service-type-title" tabindex="-1" autofocus>Choose a supported service type</h3>
                    <p>The submitted service type <?= $draftType === '' ? 'was not retained' : '&quot;' . e($draftType) . '&quot;' ?> cannot be used. This draft has not been moved into a different product form.</p>
                    <?php if ($catalogDraft['errors'] !== []): ?><ul><?php foreach ($catalogDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <p>Keep these retained details while you choose the correct service type below.</p>
                    <dl><?php foreach (['product_name'=>'Product name','plan_name'=>'Plan name','description'=>'Description','price_monthly'=>'Monthly price','billing_unit_amount'=>'Unit price','storage_gb'=>'Storage','email_accounts'=>'Email accounts'] as $field=>$label): ?><dt><?= e($label) ?></dt><dd class="text-break"><?= nl2br(e(\App\Services\AdminCatalogDraft::value($catalogDraft, $field))) ?></dd><?php endforeach; ?></dl>
                </section>
            <?php endif; ?>
                    <?php foreach ($productTypes as $type => $productType): ?>
                        <?php
                            $prefix = 'product-' . $type;
                            $activeDraft = $hasCreateDraft && !$invalidDraftType && $draftType === $type ? $catalogDraft : [];
                            $recovering = $activeDraft !== [];
                            $paused = !empty($activeDraft['paused']);
                            $priceField = $type === 'website_hosting' ? 'price_monthly' : 'billing_unit_amount';
                            $priceValue = \App\Services\AdminCatalogDraft::value($activeDraft, $priceField);
                            $storageValue = \App\Services\AdminCatalogDraft::value($activeDraft, 'storage_gb', $recovering ? '' : '10');
                            $mailValue = \App\Services\AdminCatalogDraft::value($activeDraft, 'email_accounts', $recovering ? '' : (string) $productType['mailDefault']);
                        ?>
                        <details class="border rounded p-3 mb-3"<?= $type === ($hasCreateDraft ? $draftType : 'website_hosting') ? ' open' : '' ?>>
                            <summary class="fw-semibold"><?= e($productType['label']) ?></summary>
                            <?php if ($paused): ?>
                            <div class="mt-3 product-plan-create" role="group" aria-label="Retained product draft" data-catalog-draft data-catalog-rejected="true">
                            <?php else: ?>
                            <form class="mt-3 product-plan-create" method="post" action="/admin/products" aria-label="Create <?= e($productType['label']) ?> plan" data-catalog-draft data-catalog-rejected="<?= $recovering ? 'true' : 'false' ?>">
                            <?php endif; ?>
                                <?php if (!$paused): ?><?= csrf_input() ?><?php endif; ?>
                                <input type="hidden" name="service_type" value="<?= e($type) ?>">
                                <?php if ($recovering): ?>
                                    <div class="alert alert-warning" role="alert" tabindex="-1" autofocus>
                                        <strong>Your entered product is not confirmed saved.</strong>
                                        <p class="mb-1"><?= e((string) ($activeDraft['message'] ?: 'Check the details below, then save deliberately.')) ?></p>
                                        <?php if ($activeDraft['errors'] !== []): ?><ul class="mb-0"><?php foreach ($activeDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                                        <?php if ($paused): ?><a href="/admin/products" target="_blank" rel="noopener noreferrer">Open latest saved catalog (new tab)</a><?php endif; ?>
                                    </div>
                                <?php endif; ?>
                                <p id="<?= e($prefix) ?>-price-help" class="small"><?= e($productType['description']) ?></p>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-name">Product name</label>
                                    <input class="form-control" id="<?= e($prefix) ?>-name" type="text" name="product_name" maxlength="255" value="<?= e(\App\Services\AdminCatalogDraft::value($activeDraft, 'product_name')) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-description">Description</label>
                                    <textarea class="form-control" id="<?= e($prefix) ?>-description" name="description" rows="2" maxlength="2000"><?= e(\App\Services\AdminCatalogDraft::value($activeDraft, 'description')) ?></textarea>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-plan">Plan name</label>
                                    <input class="form-control" id="<?= e($prefix) ?>-plan" type="text" name="plan_name" maxlength="255" value="<?= e(\App\Services\AdminCatalogDraft::value($activeDraft, 'plan_name')) ?>" required>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($prefix) ?>-price"><?= e($productType['priceLabel']) ?></label>
                                    <input class="form-control" id="<?= e($prefix) ?>-price" type="<?= \App\Services\AdminCatalogDraft::numberType($priceValue) ?>" inputmode="decimal" value="<?= e($priceValue) ?>" step="0.01" min="0" max="99999999.99" name="<?= $type === 'website_hosting' ? 'price_monthly' : 'billing_unit_amount' ?>" aria-describedby="<?= e($prefix) ?>-price-help" required>
                                </div>
                                <?php if ($type !== 'domain_service'): ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-storage">Storage (GB)</label>
                                        <input class="form-control" id="<?= e($prefix) ?>-storage" type="<?= \App\Services\AdminCatalogDraft::numberType($storageValue) ?>" inputmode="numeric" min="1" name="storage_gb" value="<?= e($storageValue) ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-inboxes"><?= e($productType['mailLabel']) ?></label>
                                        <input class="form-control" id="<?= e($prefix) ?>-inboxes" type="<?= \App\Services\AdminCatalogDraft::numberType($mailValue) ?>" inputmode="numeric" min="<?= $type === 'email_service' ? 1 : 0 ?>" <?= $type === 'email_service' ? 'max="1000"' : '' ?> name="email_accounts" value="<?= e($mailValue) ?>" required>
                                    </div>
                                <?php else: ?>
                                    <input type="hidden" name="storage_gb" value="1">
                                    <input type="hidden" name="email_accounts" value="0">
                                <?php endif; ?>
                                <?php if ($type === 'website_hosting'): ?>
                                    <div class="form-check mb-3">
                                        <input class="form-check-input" type="checkbox" name="builder_enabled" id="<?= e($prefix) ?>-builder" value="1"<?= (!$recovering || \App\Services\AdminCatalogDraft::value($activeDraft, 'builder_enabled') === '1') ? ' checked' : '' ?>>
                                        <label class="form-check-label" for="<?= e($prefix) ?>-builder">Enable website builder</label>
                                    </div>
                                    <?php if (!empty($canEditProducts)): ?>
                                        <div class="form-check mb-3">
                                            <input class="form-check-input" type="checkbox" name="free_website_signup" id="hosting-free-signup" value="1"<?= \App\Services\AdminCatalogDraft::value($activeDraft, 'free_website_signup') === '1' ? ' checked' : '' ?>>
                                            <label class="form-check-label" for="hosting-free-signup">Offer free websites by approval</label>
                                            <div class="form-text">Enter $0.00. A Super Admin must approve a customer before they can start one website on this plan.</div>
                                        </div>
                                    <?php endif; ?>
                                <?php endif; ?>
                                <?php if (!$paused): ?><button class="btn btn-primary w-100" type="submit">Create <?= e(strtolower($productType['label'])) ?> plan</button><?php else: ?><p class="mb-0">Saving from this copy is paused. Keep these details while you compare the saved catalog.</p><?php endif; ?>
                            <?php if ($paused): ?></div><?php else: ?></form><?php endif; ?>
                        </details>
                    <?php endforeach; ?>
        </div>
    </details>
</div>
<script src="/assets/admin-catalog.js" defer></script>
