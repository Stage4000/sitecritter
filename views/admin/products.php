<?php
use App\Services\AdminCatalogDraft;
use App\Services\CatalogQuota;
use App\Services\RecurringPrice;
use App\Services\MailboxSeatReservation;

if (($template ?? null) === 'admin/products' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$plans, $canEditProducts, $catalogDraft, $catalogUnavailable] = $scope('plans', 'canEditProducts', 'catalogDraft', 'catalogUnavailable');
}

$productTypes = [
    'website_hosting' => [
        'label' => 'Website hosting',
        'terms' => 'Monthly',
        'description' => 'Set one monthly price for hosting, including the storage and email accounts below.',
        'priceLabel' => 'Monthly hosting price (USD)',
        'mailLabel' => 'Included email accounts',
    ],
    'email_service' => [
        'label' => 'Business email',
        'terms' => 'Per inbox / month',
        'description' => 'Set the price for one inbox. The monthly invoice multiplies this rate by the number of inboxes ordered.',
        'priceLabel' => 'Price per inbox per month (USD)',
        'mailLabel' => 'Maximum inboxes per order',
    ],
    'domain_service' => [
        'label' => 'Domain service',
        'terms' => 'Annual · catalog only',
        'description' => 'Save a first-year catalog rate. Domain extensions and renewal prices are configured separately. Creating a plan does not enable domain sales.',
        'priceLabel' => 'Annual domain rate (USD)',
    ],
];
$catalogDraft ??= [];
$catalogUnavailable ??= false;
$hasCreateDraft = ($catalogDraft['kind'] ?? '') === 'create_product';
$draftType = $hasCreateDraft ? AdminCatalogDraft::value($catalogDraft, 'service_type') : 'website_hosting';
$invalidDraftType = $hasCreateDraft && !isset($productTypes[$draftType]);
$missingEdit = ($catalogDraft['kind'] ?? '') === 'edit_product'
    && !in_array((int) ($catalogDraft['planId'] ?? 0), array_map(static fn (array $plan): int => (int) $plan['id'], $plans), true);
?>
<link rel="stylesheet" href="/assets/staff-plan-directory.css">
<div class="container py-3 site-admin staff-catalog" data-admin-catalog>
    <header class="site-module-header">
        <div>
            <h1 class="h3">Products and plans</h1>
            <p class="site-module-description">Price changes apply only to new orders.</p>
        </div>
        <a class="btn btn-primary" href="#add-product">
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 8h12M8 2v12"/></svg>
            Add product
        </a>
    </header>
    <nav class="site-module-tabs" aria-label="Catalog sections">
        <a href="/admin/products" aria-current="page" aria-label="Products and plans">
            <span>Products and plans</span><span class="staff-plans-short">Plans</span>
        </a>
        <a href="/admin/templates">Starter templates</a>
        <?php if (!empty($canEditProducts)): ?>
            <a href="/admin/trial-offers">Trial offers</a>
            <a href="/admin/audit?q=catalog.product#audit-results">Catalog history</a>
        <?php endif; ?>
    </nav>

    <?php require __DIR__ . '/partials/product-plan-directory.php'; ?>

    <?php if ($missingEdit): ?>
        <section class="card card-body mb-4" data-catalog-draft data-catalog-rejected="true" aria-labelledby="missing-edit-title">
            <h2 class="h5" id="missing-edit-title" tabindex="-1" autofocus>Retained product edit</h2>
            <p role="alert"><?= e((string) ($catalogDraft['message'] ?: 'The selected plan is not currently available. Your draft is kept here for comparison.')) ?></p>
            <?php if ($catalogDraft['errors'] !== []): ?><ul><?php foreach ($catalogDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
            <dl><?php foreach (['product_name'=>'Product name','plan_name'=>'Plan name','description'=>'Description','price'=>'Price'] as $field=>$label): ?><dt><?= e($label) ?></dt><dd class="text-break"><?= nl2br(e(AdminCatalogDraft::value($catalogDraft, $field))) ?></dd><?php endforeach; ?></dl>
            <a href="/admin/products" target="_blank" rel="noopener noreferrer">Open latest saved catalog (new tab)</a>
        </section>
    <?php endif; ?>

    <details class="staff-plan-add"<?= $hasCreateDraft ? ' open' : '' ?>>
        <summary>Add product</summary>
        <div class="staff-plan-add-body">
            <h2 class="h5" id="add-product" tabindex="-1">Choose a service</h2>
            <?php if ($invalidDraftType): ?>
                <section class="alert alert-warning" data-catalog-draft data-catalog-rejected="true" aria-labelledby="invalid-service-type-title">
                    <h3 class="h6" id="invalid-service-type-title" tabindex="-1" autofocus>Choose a supported service type</h3>
                    <p>The submitted service type <?= $draftType === '' ? 'was not retained' : '&quot;' . e($draftType) . '&quot;' ?> cannot be used. This draft has not been moved into a different product form.</p>
                    <?php if ($catalogDraft['errors'] !== []): ?><ul><?php foreach ($catalogDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                    <p>Keep these retained details while you choose the correct service type below.</p>
                    <dl><?php foreach (['product_name'=>'Product name','plan_name'=>'Plan name','description'=>'Description','price_monthly'=>'Monthly price','billing_unit_amount'=>'Unit price','storage_gb'=>'Storage','email_accounts'=>'Email accounts'] as $field=>$label): ?><dt><?= e($label) ?></dt><dd class="text-break"><?= nl2br(e(AdminCatalogDraft::value($catalogDraft, $field))) ?></dd><?php endforeach; ?></dl>
                </section>
            <?php endif; ?>
            <fieldset class="staff-plan-choices">
                <legend class="visually-hidden">Service type</legend>
                <?php foreach ($productTypes as $type => $productType): ?>
                    <label>
                        <input type="radio" name="plan_kind" value="<?= e($type) ?>" autocomplete="off"<?= $type === $draftType ? ' checked' : '' ?>>
                        <span>
                            <?= e($productType['label']) ?>
                            <small><?= e($productType['terms']) ?><?= $hasCreateDraft && $type === $draftType ? ' · Retained draft' : '' ?></small>
                        </span>
                    </label>
                <?php endforeach; ?>
            </fieldset>
            <?php foreach ($productTypes as $type => $productType): ?>
                <?php
                $prefix = 'product-' . $type;
                $activeDraft = $hasCreateDraft && !$invalidDraftType && $draftType === $type ? $catalogDraft : [];
                $recovering = $activeDraft !== [];
                $paused = !empty($activeDraft['paused']);
                $quotaFields = $type === 'domain_service' ? [] : [
                    'storage_gb' => $prefix . '-storage',
                    'email_accounts' => $prefix . '-inboxes',
                ];
                $storageError = isset($activeDraft['errors']['storage_gb']);
                $mailError = isset($activeDraft['errors']['email_accounts']);
                $correctQuota = $quotaFields !== [] && ($storageError || $mailError) && !$paused;
                $priceField = $type === 'website_hosting' ? 'price_monthly' : 'billing_unit_amount';
                $priceValue = AdminCatalogDraft::value($activeDraft, $priceField);
                $storageValue = AdminCatalogDraft::value($activeDraft, 'storage_gb', $recovering ? '' : '10');
                $mailValue = AdminCatalogDraft::value($activeDraft, 'email_accounts', $recovering ? '' : '1');
                ?>
                <?php if ($paused): ?>
                    <div class="product-plan-create" data-create="<?= e($type) ?>" role="group" aria-label="Retained product draft" data-catalog-draft data-catalog-rejected="true">
                <?php else: ?>
                    <form class="product-plan-create" data-create="<?= e($type) ?>" method="post" action="/admin/products" aria-label="Create <?= e($productType['label']) ?> plan" data-catalog-draft data-catalog-rejected="<?= $recovering ? 'true' : 'false' ?>">
                    <?= csrf_input() ?>
                <?php endif; ?>
                    <input type="hidden" name="service_type" value="<?= e($type) ?>">
                    <h3 class="staff-plan-fallback h6"><?= e($productType['label']) ?></h3>
                    <?php if ($recovering): ?>
                        <div class="alert alert-warning" role="alert"<?= $correctQuota ? '' : ' tabindex="-1" autofocus' ?>>
                            <?php if ($correctQuota): ?>
                                <h4 class="h6 mb-1" tabindex="-1" autofocus>Plan not saved</h4>
                            <?php else: ?>
                                <strong>Your entered product is not confirmed saved.</strong>
                                <p class="mb-1"><?= e((string) ($activeDraft['message'] ?: 'Check the details below, then save deliberately.')) ?></p>
                            <?php endif; ?>
                            <?php if ($activeDraft['errors'] !== []): ?>
                                <ul class="mb-0">
                                    <?php foreach ($activeDraft['errors'] as $field => $error): ?>
                                        <?php if (isset($quotaFields[$field])): ?>
                                            <li id="<?= e($quotaFields[$field]) ?>-error">
                                                <a href="#<?= e($quotaFields[$field]) ?>"><?= e($error) ?></a>
                                            </li>
                                        <?php else: ?>
                                            <li><?= e($error) ?></li>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                            <?php if ($paused): ?><a href="/admin/products" target="_blank" rel="noopener noreferrer">Open latest saved catalog (new tab)</a><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <p id="<?= e($prefix) ?>-price-help" class="staff-plan-help"><?= e($productType['description']) ?></p>
                    <div class="staff-plan-fields">
                        <div>
                            <label class="form-label" for="<?= e($prefix) ?>-name">Product name</label>
                            <input class="form-control" id="<?= e($prefix) ?>-name" name="product_name" maxlength="255" value="<?= e(AdminCatalogDraft::value($activeDraft, 'product_name')) ?>" required>
                        </div>
                        <div>
                            <label class="form-label" for="<?= e($prefix) ?>-plan">Plan name</label>
                            <input class="form-control" id="<?= e($prefix) ?>-plan" name="plan_name" maxlength="255" value="<?= e(AdminCatalogDraft::value($activeDraft, 'plan_name')) ?>" required>
                        </div>
                        <div class="staff-plan-wide">
                            <label class="form-label" for="<?= e($prefix) ?>-description">Description <span>(optional)</span></label>
                            <textarea class="form-control" id="<?= e($prefix) ?>-description" name="description" rows="2" maxlength="2000"><?= e(AdminCatalogDraft::value($activeDraft, 'description')) ?></textarea>
                        </div>
                        <div class="staff-plan-terms staff-plan-wide">
                            <div>
                                <label class="form-label" for="<?= e($prefix) ?>-price"><?= e($productType['priceLabel']) ?></label>
                                <input class="form-control" id="<?= e($prefix) ?>-price" type="<?= AdminCatalogDraft::numberType($priceValue) ?>" inputmode="decimal" value="<?= e($priceValue) ?>" step="0.01"
                                       <?= $type === 'website_hosting' ? 'min="0" max="99999999.99"' : 'min="0.01" max="999999.99"' ?>
                                       name="<?= e($priceField) ?>" aria-describedby="<?= e($prefix) ?>-price-help" required>
                            </div>
                            <?php if ($type !== 'domain_service'): ?>
                                <div>
                                    <label class="form-label" for="<?= e($prefix) ?>-storage"><?= $type === 'email_service' ? 'Catalog reference (GB)' : 'Storage (GB)' ?></label>
                                    <input class="form-control<?= $storageError ? ' is-invalid' : '' ?>" id="<?= e($prefix) ?>-storage" type="<?= AdminCatalogDraft::numberType($storageValue) ?>"
                                           inputmode="numeric" min="1" max="<?= CatalogQuota::MAXIMUM ?>"
                                           name="storage_gb" value="<?= e($storageValue) ?>" required
                                           <?php if ($storageError): ?>aria-invalid="true" aria-describedby="<?= e($prefix) ?>-storage-error<?= $type === 'email_service' ? ' ' . e($prefix) . '-storage-help' : '' ?>"
                                           <?php elseif ($type === 'email_service'): ?>aria-describedby="<?= e($prefix) ?>-storage-help"<?php endif; ?>>
                                    <?php if ($type === 'email_service'): ?>
                                        <p class="staff-plan-help" id="<?= e($prefix) ?>-storage-help">Saved for reference only. Storage is fixed at <?= number_format(MailboxSeatReservation::PURCHASED_QUOTA_MB) ?> MB per inbox.</p>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <label class="form-label" for="<?= e($prefix) ?>-inboxes"><?= e($productType['mailLabel']) ?></label>
                                    <input class="form-control<?= $mailError ? ' is-invalid' : '' ?>" id="<?= e($prefix) ?>-inboxes" type="<?= AdminCatalogDraft::numberType($mailValue) ?>"
                                           inputmode="numeric" min="<?= $type === 'email_service' ? 1 : 0 ?>"
                                           max="<?= $type === 'email_service' ? RecurringPrice::MAX_SEATS : CatalogQuota::MAXIMUM ?>"
                                           name="email_accounts" value="<?= e($mailValue) ?>" required
                                           <?php if ($mailError): ?>aria-invalid="true" aria-describedby="<?= e($prefix) ?>-inboxes-error"<?php endif; ?>>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="storage_gb" value="1">
                                <input type="hidden" name="email_accounts" value="0">
                            <?php endif; ?>
                        </div>
                        <?php if ($type === 'website_hosting'): ?>
                            <div class="staff-plan-wide">
                                <div class="staff-plan-check">
                                    <input type="checkbox" name="builder_enabled" id="<?= e($prefix) ?>-builder" value="1"<?= (!$recovering || AdminCatalogDraft::value($activeDraft, 'builder_enabled') === '1') ? ' checked' : '' ?>>
                                    <label for="<?= e($prefix) ?>-builder">Enable website builder</label>
                                </div>
                                <?php if (!empty($canEditProducts)): ?>
                                    <div class="staff-plan-check">
                                        <input type="checkbox" name="free_website_signup" id="hosting-free-signup" value="1" aria-describedby="hosting-free-signup-help"<?= AdminCatalogDraft::value($activeDraft, 'free_website_signup') === '1' ? ' checked' : '' ?>>
                                        <label for="hosting-free-signup">Offer free websites by approval</label>
                                    </div>
                                    <p class="form-text" id="hosting-free-signup-help">Enter $0.00 for a free plan. A Super Admin must approve each customer for one website.</p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="staff-plan-wide">
                            <?php if (!$paused): ?><button class="btn btn-primary" type="submit">Create <?= e(strtolower($productType['label'])) ?> plan</button>
                            <?php else: ?><p class="mb-0">Saving from this copy is paused. Keep these details while you compare the saved catalog.</p><?php endif; ?>
                        </div>
                    </div>
                <?php if ($paused): ?></div><?php else: ?></form><?php endif; ?>
            <?php endforeach; ?>
        </div>
    </details>
</div>
<?php if (!$catalogUnavailable && count($plans) > 1): ?><script src="/assets/staff-plan-directory.js" defer></script><?php endif; ?>
<script src="/assets/admin-catalog.js" defer></script>
