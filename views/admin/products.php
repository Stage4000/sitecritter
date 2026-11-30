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
        'description' => 'Set the monthly total and the inboxes it includes. This price is for the whole plan; it is not multiplied by the inbox count.',
        'priceLabel' => 'Monthly email plan total (USD)',
        'mailLabel' => 'Included inboxes',
        'mailDefault' => 1,
    ],
    'domain_service' => [
        'label' => 'Domain service',
        'description' => 'This form creates a monthly catalog plan only. Annual domain billing is not available here.',
        'priceLabel' => 'Monthly domain plan price (USD)',
        'mailLabel' => '',
        'mailDefault' => 0,
    ],
];
?>
<div class="container py-4">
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
                            <form class="mt-3" method="post" action="/admin/products" aria-label="Create <?= e($productType['label']) ?> plan">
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
                                    <input class="form-control" id="<?= e($prefix) ?>-price" type="number" step="0.01" min="0" max="99999999.99" name="price_monthly" aria-describedby="<?= e($prefix) ?>-price-help" required>
                                </div>
                                <?php if ($type !== 'domain_service'): ?>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-storage">Storage (GB)</label>
                                        <input class="form-control" id="<?= e($prefix) ?>-storage" type="number" min="1" name="storage_gb" value="10" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label" for="<?= e($prefix) ?>-inboxes"><?= e($productType['mailLabel']) ?></label>
                                        <input class="form-control" id="<?= e($prefix) ?>-inboxes" type="number" min="0" name="email_accounts" value="<?= e((string) $productType['mailDefault']) ?>" required>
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
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th scope="col">Product</th><th scope="col">Plan</th><th scope="col">Monthly price</th><th scope="col">Service type</th></tr></thead>
                            <tbody>
                                <?php foreach ($plans as $plan): ?>
                                    <tr>
                                        <td><?= e($plan['product_name']) ?></td>
                                        <td><?= e($plan['name']) ?></td>
                                        <td><?= format_money($plan['price_monthly']) ?></td>
                                        <td><?= e($productTypes[$plan['service_type']]['label'] ?? $plan['service_type']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
