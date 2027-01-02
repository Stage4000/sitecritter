<?php
use App\Services\AdminCatalogDraft;
use App\Services\CatalogService;
use App\Services\FreeWebsiteSignup;
use App\Services\MailboxSeatReservation;
use App\Services\RecurringPrice;
use App\Services\UsdAmount;
?>
<section class="staff-plans<?= !empty($canEditProducts) ? ' staff-plans-editable' : '' ?>" aria-labelledby="catalog-plans-title">
    <div class="staff-plans-heading">
        <h2 id="catalog-plans-title">Existing plans</h2>
        <?php if (!$catalogUnavailable && $plans !== []): ?>
            <span role="status" aria-atomic="true">
                <span data-plan-count><?= count($plans) ?></span>
                <span class="visually-hidden"><?= count($plans) === 1 ? 'plan' : 'plans' ?></span>
            </span>
            <button class="staff-plan-clear" type="button" aria-label="Clear filters" data-plan-clear hidden>Clear<span> filters</span></button>
        <?php endif; ?>
    </div>
    <?php if ($catalogUnavailable): ?>
        <div class="site-empty-state" role="status">
            <h3 class="h6">Catalog temporarily unavailable</h3>
            <p>We could not load the saved plans. Open a fresh catalog before starting another change.</p>
            <a href="/admin/products" target="_blank" rel="noopener noreferrer">Open latest saved catalog (new tab)</a>
        </div>
    <?php elseif ($plans === []): ?>
        <div class="site-empty-state">
            <h3 class="h6">No products for sale yet</h3>
            <p>Create a product and its first plan to make a service available in the catalog.</p>
            <a href="#add-product">Add your first product</a>
        </div>
    <?php else: ?>
        <?php if (count($plans) > 1): ?>
            <div class="staff-plan-tools" role="search" aria-label="Filter plans" hidden>
                <div class="staff-plan-query">
                    <label for="plan-query">Find a plan</label>
                    <div>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="10.5" cy="10.5" r="7"/><path d="m16 16 6 6"/>
                        </svg>
                        <input type="search" class="form-control" id="plan-query" autocomplete="off" maxlength="255"
                               placeholder="Product, plan or #ID" aria-controls="staff-plan-results">
                    </div>
                </div>
                <div>
                    <label for="plan-service">Service</label>
                    <select class="form-select" id="plan-service" aria-controls="staff-plan-results">
                        <option value="">All</option>
                        <option value="website_hosting">Hosting</option>
                        <option value="email_service">Email</option>
                        <option value="domain_service">Domains</option>
                    </select>
                </div>
                <div>
                    <label for="plan-billing">Billing</label>
                    <select class="form-select" id="plan-billing" aria-controls="staff-plan-results">
                        <option value="">All</option>
                        <option value="monthly">Flat monthly</option>
                        <option value="inbox">Per inbox</option>
                        <option value="annual">Annual</option>
                        <option value="legacy">Legacy flat</option>
                        <option value="approval">Approval</option>
                        <option value="review">Review</option>
                    </select>
                </div>
            </div>
            <p class="staff-plan-hidden" data-plan-hidden hidden>Filters are hiding an open editor. Clear filters to see all edits.</p>
        <?php endif; ?>
        <div id="staff-plan-results">
            <div class="staff-plan-columns" aria-hidden="true">
                <span>Plan and product</span><span>Price and terms</span><span>Service details</span>
            </div>
            <ul class="staff-plan-list" role="list" aria-labelledby="catalog-plans-title">
                <?php
                $removalPlans = [];
                if (!empty($canEditProducts)) {
                    foreach ($plans as $saved) {
                        $removalPlans[(int) $saved['product_id']][] = $saved;
                    }
                }
                ?>
                <?php foreach ($plans as $plan): ?>
                    <?php
                    $planId = (int) ($plan['id'] ?? 0);
                    $serviceType = (string) $plan['service_type'];
                    $model = $plan['billing_model'] ?? null;
                    $unit = $plan['billing_unit_amount'] ?? null;
                    $free = FreeWebsiteSignup::eligible($plan);
                    $billing = match (true) {
                        $free => 'approval',
                        $serviceType === 'email_service' && $model === RecurringPrice::EMAIL => 'inbox',
                        $serviceType === 'domain_service' && $model === RecurringPrice::DOMAIN => 'annual',
                        $model === null && $unit === null => $serviceType === 'website_hosting' ? 'monthly' : 'legacy',
                        default => 'review',
                    };
                    $renewal = !empty($canEditProducts) && $billing === 'annual' ? ($plan['domain_renewal'] ?? null) : null;
                    $amount = $model === null ? $plan['price_monthly'] : $unit;
                    $inboxLimit = null;
                    try {
                        // A missing unit rate must never look like the $0 monthly placeholder.
                        $rate = UsdAmount::decimal($amount, $plan['currency'] ?? 'USD');
                        if ($billing === 'inbox' || $billing === 'annual') {
                            $cents = UsdAmount::minorUnits($rate);
                            if ($billing === 'inbox') {
                                // Match the effective limit in the customer catalog, including the invoice cap.
                                $inboxLimit = min(RecurringPrice::seats($plan['email_accounts'] ?? null), intdiv(RecurringPrice::MAX_INVOICE_CENTS, $cents));
                            }
                        }
                    } catch (RuntimeException) {
                        $billing = 'review';
                    }
                    $terms = match ($billing) {
                        'approval' => 'Free by approval',
                        'monthly' => 'per month',
                        'inbox' => 'per inbox / month',
                        'annual' => $renewal !== null ? 'registration · first year' : 'per year',
                        'legacy' => 'Legacy flat / month',
                        default => 'Check saved terms',
                    };
                    ?>
                    <li class="staff-plan" data-service="<?= e($serviceType) ?>" data-billing="<?= $billing ?>" data-plan="<?= $planId ?>">
                        <div class="staff-plan-facts">
                            <div class="staff-plan-name">
                                <span class="staff-plan-mark" aria-hidden="true">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round">
                                        <?php if ($serviceType === 'website_hosting'): ?>
                                            <rect x="2" y="4" width="20" height="16" rx="2"/><path d="M2 9h20M6 6.5h.1M9 6.5h.1m-2 6.5h6m-6 3h10"/>
                                        <?php elseif ($serviceType === 'email_service'): ?>
                                            <rect x="2" y="5" width="20" height="14" rx="2"/><path d="m3 6 9 7 9-7"/>
                                        <?php else: ?>
                                            <circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20"/>
                                        <?php endif; ?>
                                    </svg>
                                </span>
                                <div>
                                    <span class="staff-plan-type"><?= e($productTypes[$serviceType]['label'] ?? $serviceType) ?></span>
                                    <?php if ($planId > 0): ?><span class="staff-plan-id">#<?= $planId ?></span><?php endif; ?>
                                    <h3><?= e($plan['name']) ?></h3>
                                    <span class="staff-plan-product"><?= e($plan['product_name']) ?></span>
                                </div>
                            </div>
                            <div class="staff-plan-rate">
                                <strong><?= $billing === 'review' ? 'Rate unavailable' : format_money($rate) ?></strong>
                                <span><?= e($terms) ?></span>
                            </div>
                            <div class="staff-plan-detail">
                                <?php if ($serviceType === 'domain_service'): ?>
                                    <?php if ($renewal !== null): ?>
                                        <strong>.<?= e($renewal['suffix']) ?> renewal</strong>
                                        <span><?= format_money($renewal['amount']) ?> per year</span>
                                        <span>Saved terms only</span>
                                    <?php else: ?>
                                        <strong>Catalog only</strong>
                                        <span><?= $billing === 'annual' && !empty($canEditProducts)
                                            ? 'Renewal price unconfirmed' : 'Register or renew in domain tools' ?></span>
                                    <?php endif; ?>
                                <?php elseif ($serviceType === 'website_hosting' || $serviceType === 'email_service'): ?>
                                    <?php if ($serviceType === 'email_service' && $model === RecurringPrice::EMAIL): ?>
                                        <span><?= number_format(MailboxSeatReservation::PURCHASED_QUOTA_MB) ?> MB per inbox</span>
                                    <?php elseif (isset($plan['storage_gb'])): ?>
                                        <span><?= (int) $plan['storage_gb'] ?> GB storage</span>
                                    <?php endif; ?>
                                    <?php if ($serviceType === 'website_hosting'): ?>
                                        <?php if (isset($plan['email_accounts'])): ?>
                                            <span><?= (int) $plan['email_accounts'] ?> email <?= (int) $plan['email_accounts'] === 1 ? 'account' : 'accounts' ?></span>
                                        <?php endif; ?>
                                        <?php if (isset($plan['builder_enabled'])): ?>
                                            <span><?= $plan['builder_enabled'] ? 'Builder included' : 'No Builder' ?></span>
                                        <?php endif; ?>
                                    <?php elseif ($inboxLimit !== null): ?>
                                        <span>Up to <?= $inboxLimit ?> <?= $inboxLimit === 1 ? 'inbox' : 'inboxes' ?> per order</span>
                                    <?php elseif ($billing === 'legacy' && isset($plan['email_accounts'])): ?>
                                        <span><?= (int) $plan['email_accounts'] ?> mailbox <?= (int) $plan['email_accounts'] === 1 ? 'slot' : 'slots' ?></span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if (!empty($canEditProducts)): ?>
                            <?php
                            $productId = (int) $plan['product_id'];
                            $editDraft = ($catalogDraft['kind'] ?? '') === 'edit_product' && (int) ($catalogDraft['planId'] ?? 0) === $planId ? $catalogDraft : [];
                            $editRecovering = $editDraft !== [];
                            $editPaused = !empty($editDraft['paused']);
                            $editValue = static fn (string $key, string $saved): string => AdminCatalogDraft::value($editDraft, $key, $editRecovering ? '' : $saved);
                            $editPrice = $editValue('price', (string) $amount);
                            ?>
                            <details class="staff-plan-editor"<?= $editRecovering ? ' open' : '' ?>>
                                <summary aria-label="Edit <?= e($plan['product_name']) ?> / <?= e($plan['name']) ?>">Edit</summary>
                                <div class="staff-plan-edit-body">
                                    <h4 class="h6" id="edit-product-<?= $planId ?>" tabindex="-1">Edit product and plan</h4>
                                    <?php if ($editRecovering): ?>
                                        <div class="alert alert-warning" role="alert" tabindex="-1" autofocus>
                                            <strong>Your edits are not confirmed saved.</strong>
                                            <p class="mb-1"><?= e((string) ($editDraft['message'] ?: 'Check the details below, then save deliberately.')) ?></p>
                                            <?php if ($editDraft['errors'] !== []): ?><ul><?php foreach ($editDraft['errors'] as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul><?php endif; ?>
                                            <a href="/admin/products#edit-product-<?= $planId ?>" target="_blank" rel="noopener noreferrer">Open latest saved plan (new tab)</a>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($editPaused): ?>
                                        <div class="staff-plan-fields" role="group" aria-label="Retained product edit" data-catalog-draft data-catalog-rejected="true">
                                    <?php else: ?>
                                        <form class="staff-plan-fields" method="post" action="/admin/products/<?= $planId ?>/edit" data-catalog-draft data-catalog-rejected="<?= $editRecovering ? 'true' : 'false' ?>">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="edit_version" value="<?= e($editRecovering ? AdminCatalogDraft::value($editDraft, 'edit_version') : CatalogService::productEditVersion($plan)) ?>">
                                    <?php endif; ?>
                                        <label class="form-label">Product name
                                            <input class="form-control" name="product_name" value="<?= e($editValue('product_name', (string) $plan['product_name'])) ?>" maxlength="255" required>
                                        </label>
                                        <label class="form-label">Plan name
                                            <input class="form-control" name="plan_name" value="<?= e($editValue('plan_name', (string) $plan['name'])) ?>" maxlength="255" required>
                                        </label>
                                        <label class="form-label staff-plan-wide">Description
                                            <textarea class="form-control" name="description" rows="2" maxlength="2000"><?= e($editValue('description', (string) ($plan['product_description'] ?? ''))) ?></textarea>
                                        </label>
                                        <label class="form-label"><?= e(match ($model) {
                                            RecurringPrice::EMAIL => 'Price per inbox per month (USD)',
                                            RecurringPrice::DOMAIN => $renewal !== null ? 'First-year registration (USD)' : 'Catalog rate per year (USD)',
                                            default => 'Flat price per month (USD)',
                                        }) ?>
                                            <input class="form-control" name="price"<?= $model === RecurringPrice::DOMAIN ? ' aria-describedby="domain-rate-' . $planId . '"' : '' ?> type="<?= AdminCatalogDraft::numberType($editPrice) ?>" inputmode="decimal" min="0" step="0.01" max="99999999.99" value="<?= e($editPrice) ?>" required>
                                        </label>
                                        <div class="staff-plan-wide">
                                            <?php if ($model === RecurringPrice::DOMAIN): ?>
                                                <p id="domain-rate-<?= $planId ?>" class="form-text">
                                                    <?php if ($renewal !== null): ?>
                                                        The .<?= e($renewal['suffix']) ?> renewal stays at <?= format_money($renewal['amount']) ?> USD per year.
                                                    <?php else: ?>
                                                        A separate renewal price could not be verified for this plan.
                                                    <?php endif; ?>
                                                    Saving this rate does not change renewals or enable domain sales.
                                                </p>
                                            <?php endif; ?>
                                            <?php if ($free): ?><p class="form-text">Keep the price at $0.00. Create a separate plan for paid hosting.</p><?php endif; ?>
                                            <p class="form-text">The product name and description apply to all its plans. Price changes apply only to new orders. Existing subscription prices and billing terms are unchanged.</p>
                                            <?php if (!$editPaused): ?>
                                                <button class="btn btn-primary" type="submit">Save changes</button>
                                            <?php else: ?>
                                                <p class="mb-0">Saving is paused until you compare a fresh saved copy. This draft cannot overwrite a newer plan.</p>
                                            <?php endif; ?>
                                        </div>
                                    <?php if ($editPaused): ?></div><?php else: ?></form><?php endif; ?>
                                    <?php if (!empty($plan['removal_unavailable'])): ?>
                                        <p class="staff-plan-remove">Removal is unavailable because this product includes plans outside this directory.</p>
                                    <?php elseif (isset($removalPlans[$productId])): ?>
                                        <?php
                                        $affectedPlans = $removalPlans[$productId];
                                        $withdrawalLabel = match (count($affectedPlans)) {
                                            1 => 'this plan',
                                            2 => 'both plans',
                                            default => 'all ' . count($affectedPlans) . ' plans',
                                        };
                                        unset($removalPlans[$productId]);
                                        ?>
                                        <details class="staff-plan-remove">
                                            <summary>Remove <?= e($plan['product_name']) ?> from sale</summary>
                                            <form method="post" action="/admin/products/<?= $productId ?>/remove-from-sale">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="removal_version" value="<?= e(CatalogService::productRemovalVersion($plan, $affectedPlans)) ?>">
                                                <p id="remove-product-<?= $productId ?>" tabindex="-1">All plans for <strong><?= e($plan['product_name']) ?></strong> (product #<?= $productId ?>) will disappear from the catalog. Existing services, subscriptions and invoices stay unchanged.</p>
                                                <dl class="staff-removal-scope" aria-label="Plans leaving the catalog">
                                                    <?php foreach ($affectedPlans as $affected): ?>
                                                        <div>
                                                            <dt>Plan #<?= (int) $affected['id'] ?></dt>
                                                            <dd><bdi><?= e($affected['name']) ?></bdi></dd>
                                                        </div>
                                                    <?php endforeach; ?>
                                                </dl>
                                                <label class="staff-plan-check">
                                                    <input type="checkbox" name="confirm_remove" value="1" required aria-describedby="remove-product-<?= $productId ?>">
                                                    <span>Stop selling <?= e($withdrawalLabel) ?>.</span>
                                                </label>
                                                <button class="btn btn-outline-danger" type="submit">Remove from sale</button>
                                            </form>
                                        </details>
                                    <?php else: ?>
                                        <a class="staff-plan-remove" href="#remove-product-<?= $productId ?>">Remove <?= e($plan['product_name']) ?> from sale</a>
                                    <?php endif; ?>
                                </div>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <div class="site-empty-state" data-plan-empty hidden>
            <h3 class="h6">No matching plans</h3>
            <p class="mb-0">Try another name or clear the filters to see all plans.</p>
        </div>
    <?php endif; ?>
</section>
