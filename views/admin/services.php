<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/services' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$filtersActive, $invalidFilters, $label, $newestUrl, $olderUrl] = $scope('filtersActive', 'invalidFilters', 'label', 'newestUrl', 'olderUrl');
    [$pageQuery, $service, $serviceBefore, $serviceCursorInvalid, $serviceNextBefore] = $scope('pageQuery', 'service', 'serviceBefore', 'serviceCursorInvalid', 'serviceNextBefore');
    [$serviceSearch, $serviceSearchInvalid, $services, $value, $websiteLaunchStage] = $scope('serviceSearch', 'serviceSearchInvalid', 'services', 'value', 'websiteLaunchStage');
    [$websiteLaunchStageInvalid, $websiteLaunchStages] = $scope('websiteLaunchStageInvalid', 'websiteLaunchStages');
    [$serviceBillingStatus, $serviceBillingInvalid] = $scope('serviceBillingStatus', 'serviceBillingInvalid');
}

$serviceSearch ??= '';
$serviceSearchInvalid ??= false;
$websiteLaunchStage ??= '';
$websiteLaunchStageInvalid ??= false;
$websiteLaunchStages ??= \App\Services\AdminWebsiteLaunch::LABELS;
$serviceBillingStatus ??= '';
$serviceBillingInvalid ??= false;
$billingQueue = $serviceBillingStatus !== '' && $websiteLaunchStage === '';
$filtersActive = $serviceSearch !== '' || $websiteLaunchStage !== '' || $serviceBillingStatus !== '';
$serviceBefore ??= null;
$serviceNextBefore ??= null;
$serviceCursorInvalid ??= false;
$invalidFilters = $serviceSearchInvalid || $websiteLaunchStageInvalid || $serviceCursorInvalid || $serviceBillingInvalid;
$pageQuery = array_filter([
    'q' => $serviceSearch,
    'launch_stage' => $websiteLaunchStage,
    'billing_status' => $serviceBillingStatus,
], static fn (string $value): bool => $value !== '');
$newestUrl = '/admin/services' . ($pageQuery === [] ? '' : '?' . http_build_query($pageQuery, '', '&', PHP_QUERY_RFC3986));
$olderUrl = $serviceNextBefore === null ? null :
    '/admin/services?' . http_build_query($pageQuery + ['before' => $serviceNextBefore], '', '&', PHP_QUERY_RFC3986);
require __DIR__ . '/partials/service-directory-style.php';
?>
<script src="/assets/service-review.js" defer></script>
<div class="container py-4 site-admin service-directory">
    <div class="service-finder">
        <header class="service-heading">
            <div>
                <p class="service-eyebrow">Customer operations</p>
                <h1>Services</h1>
            </div>
            <a href="/admin/customers">Browse customers <span aria-hidden="true">→</span></a>
            <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" alt="" width="144" height="104">
        </header>
        <form action="/admin/services" method="get" role="search" aria-label="Services">
            <div class="service-filters">
                <div class="service-query">
                    <label for="service-search">Service ID, service name or customer</label>
                    <input class="form-control" type="search" id="service-search" placeholder="ID or name" name="q" maxlength="120" value="<?= e($serviceSearch) ?>"
                           <?= $serviceSearchInvalid ? 'aria-invalid="true" aria-describedby="service-search-error"' : '' ?>>
                </div>
                <?php if ($websiteLaunchStages !== []): ?>
                    <div class="service-launch">
                        <label for="website-launch-stage"><span class="visually-hidden">Website </span>Launch stage</label>
                        <select class="form-select" id="website-launch-stage" name="launch_stage" aria-describedby="website-launch-stage-help<?= $websiteLaunchStageInvalid ? ' website-launch-stage-error' : '' ?>"<?= $websiteLaunchStageInvalid ? ' aria-invalid="true"' : '' ?>>
                            <option value="">Any stage</option>
                            <?php foreach ($websiteLaunchStages as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $websiteLaunchStage === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div>
                    <label for="service-billing-status">Billing status</label>
                    <select class="form-select" id="service-billing-status" name="billing_status"
                            <?= $serviceBillingInvalid ? 'aria-invalid="true" aria-describedby="service-billing-error"' : '' ?>>
                        <option value="">Any status</option>
                        <?php foreach (\App\Services\AdminServiceBilling::LABELS as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $serviceBillingStatus === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="service-actions">
                    <button class="btn btn-primary" type="submit">Search</button>
                    <?php if ($filtersActive || $invalidFilters): ?>
                        <a class="btn btn-outline-secondary" href="/admin/services">Clear search</a>
                    <?php endif; ?>
                </div>
            </div>
            <?php if ($websiteLaunchStages !== []): ?>
                <p class="small text-muted mb-0 mt-2" id="website-launch-stage-help">Launch stage filters websites only. It does not check whether a site is live.</p>
            <?php endif; ?>
            <?php if ($websiteLaunchStageInvalid): ?>
                <p class="mb-0 mt-2" id="website-launch-stage-error" role="alert">Choose a valid website launch stage, or clear the search.</p>
            <?php endif; ?>
            <?php if ($serviceCursorInvalid): ?>
                <p class="mb-0 mt-2" role="alert">This page link is invalid. Search again to start with the newest results.</p>
            <?php endif; ?>
            <?php if ($serviceBillingInvalid): ?>
                <p class="mb-0 mt-2" id="service-billing-error" role="alert">Choose a listed billing status or clear the search.</p>
            <?php endif; ?>
            <?php if ($serviceSearchInvalid): ?>
                <p class="mb-0 mt-2" id="service-search-error" role="alert">That search could not be run. Enter up to 120 characters on one line, or clear the search.</p>
            <?php endif; ?>
        </form>
    </div>
    <section class="service-results" aria-labelledby="service-results-title">
        <h2 id="service-results-title" class="visually-hidden">Service results</h2>
        <p class="service-missing" hidden>
            The service you opened is no longer on this page.
            <a href="#service-search">Change search</a>
        </p>

        <?php if (!$invalidFilters && $services === []): ?>
            <div class="service-empty">
                <?php if ($serviceBefore !== null): ?>
                    <p>No older services match this view.</p>
                <?php elseif ($filtersActive): ?>
                    <p>No matching services.</p>
                    <?php if (str_starts_with($serviceSearch, '#')
                        && ($lookupId = \App\Services\CustomerSupportGrants::id(substr($serviceSearch, 1))) !== null): ?>
                        <a href="/admin/services?<?= e(http_build_query(['q' => $lookupId] + $pageQuery, '', '&', PHP_QUERY_RFC3986)) ?>">Search for <?= $lookupId ?> without the #</a>
                    <?php elseif ($serviceSearch !== '' && ($serviceBillingStatus !== '' || $websiteLaunchStage !== '')): ?>
                        <a href="/admin/services?q=<?= e(rawurlencode($serviceSearch)) ?>">Search this term across all stages and billing statuses</a>
                    <?php else: ?>
                        <p>Try another ID, name, launch stage or billing status.</p>
                        <a href="#service-search">Edit search</a>
                    <?php endif; ?>
                <?php else: ?>
                    <p>No services yet.</p>
                <?php endif; ?>
            </div>
        <?php elseif (!$invalidFilters): ?>
            <p class="service-count" role="status">
                <?php if ($serviceBefore !== null || $serviceNextBefore !== null): ?>
                    Showing <?= count($services) ?> <?= count($services) === 1 ? 'service' : 'services' ?> on this page, newest first.
                <?php elseif ($filtersActive): ?>
                    <?= count($services) ?> matching <?= count($services) === 1 ? 'service' : 'services' ?>.
                <?php else: ?>
                    <?= count($services) ?> <?= count($services) === 1 ? 'service' : 'services' ?> · Newest first
                <?php endif; ?>
            </p>
            <div class="service-records">
                <table role="table" aria-label="Services table">
                    <thead role="rowgroup"><tr role="row">
                        <th role="columnheader" scope="col">Service</th>
                        <th role="columnheader" scope="col">Customer</th>
                        <th role="columnheader" scope="col">Status</th>
                        <th role="columnheader" scope="col">Billing</th>
                        <th role="columnheader" scope="col">Updated</th>
                        <th role="columnheader" scope="col">Review</th>
                    </tr></thead>
                    <tbody role="rowgroup">
                        <?php foreach ($services as $service):
                            $id = (int) $service['id'];
                            $customerId = \App\Services\CustomerSupportGrants::id($service['customer_id'] ?? null);
                            $shortcut = \App\Services\AdminServiceReview::shortcut($service, $billingQueue);
                        ?>
                            <tr role="row">
                                <th role="rowheader" scope="row">
                                    <div id="service-record-<?= $id ?>">
                                        <span class="service-id">#<?= $id ?></span>
                                        <?= e($service['name'] ?? $service['product_name']) ?>
                                    </div>
                                    <div class="service-plan"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></div>
                                </th>
                                <td role="cell" class="service-customer">
                                    <span class="service-caption" aria-hidden="true">Customer</span>
                                    <?php if ($customerId !== null): ?>
                                        <a id="service-customer-<?= $id ?>" href="/admin/customers/<?= $customerId ?>">
                                            <?= e($service['customer_name']) ?> <span>#<?= $customerId ?></span>
                                        </a>
                                    <?php else: ?>
                                        <?= e($service['customer_name']) ?>
                                    <?php endif; ?>
                                </td>
                                <td role="cell">
                                    <span class="service-caption" aria-hidden="true">Status</span>
                                    <span class="<?= e(status_class($service['status'])) ?>"><?= e(ucfirst(str_replace('_', ' ', $service['status']))) ?></span>
                                    <?php if (!empty($service['suspension_reason'])): ?>
                                        <div class="service-note"><?= e($service['suspension_reason']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td role="cell">
                                    <span class="service-caption" aria-hidden="true">Billing</span>
                                    <span class="<?= e(status_class($service['billing_status'])) ?>"><?= e(\App\Services\AdminServiceBilling::label($service['billing_status'])) ?></span>
                                </td>
                                <td role="cell" class="service-date">
                                    <span class="service-caption" aria-hidden="true">Updated</span>
                                    <?= e((string) $service['updated_at']) ?>
                                </td>
                                <td role="cell" class="service-review">
                                    <a id="service-details-<?= $id ?>" aria-describedby="service-record-<?= $id ?>" href="/admin/services/<?= $id ?>">View details</a>
                                    <?php if ($shortcut !== null): ?>
                                        <a id="service-<?= e($shortcut['section']) ?>-<?= $id ?>" aria-describedby="service-record-<?= $id ?>" href="<?= e($shortcut['href']) ?>"><?= e($shortcut['label']) ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <?php if (!$invalidFilters && ($serviceBefore !== null || $olderUrl !== null)): ?>
            <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Service result pages">
                <?php if ($serviceBefore !== null): ?>
                    <a class="btn btn-outline-secondary" href="<?= e($newestUrl) ?>">Newest results</a>
                <?php endif; ?>
                <?php if ($olderUrl !== null): ?>
                    <a class="btn btn-outline-primary" href="<?= e($olderUrl) ?>">Older results</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
