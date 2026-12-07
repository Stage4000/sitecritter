<?php
$serviceSearch ??= '';
$serviceSearchInvalid ??= false;
$websiteLaunchStage ??= '';
$websiteLaunchStageInvalid ??= false;
$websiteLaunchStages ??= [];
$filtersActive = $serviceSearch !== '' || $websiteLaunchStage !== '';
$invalidFilters = $serviceSearchInvalid || $websiteLaunchStageInvalid;
?>
<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <h1 class="h4 mb-3">Services</h1>
            <form action="/admin/services" method="get" class="mb-3" role="search" aria-label="Services">
                <label class="form-label fw-semibold" for="service-search">Search by service ID, service name, or customer name</label>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input class="form-control w-auto mw-100" type="search" id="service-search" name="q"
                           maxlength="120" value="<?= e($serviceSearch) ?>" style="min-height:44px"<?= $serviceSearchInvalid ? ' aria-invalid="true" aria-describedby="service-search-error"' : '' ?>>
                    <?php if ($websiteLaunchStages !== []): ?>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <label class="form-label mb-0" for="website-launch-stage">Website launch stage</label>
                        <select class="form-select w-auto mw-100" id="website-launch-stage" name="launch_stage" style="min-height:44px" aria-describedby="website-launch-stage-help<?= $websiteLaunchStageInvalid ? ' website-launch-stage-error' : '' ?>"<?= $websiteLaunchStageInvalid ? ' aria-invalid="true"' : '' ?>>
                            <option value="">All services</option>
                            <?php foreach ($websiteLaunchStages as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $websiteLaunchStage === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <button class="btn btn-outline-primary" style="min-height:44px" type="submit">Search</button>
                    <?php if ($filtersActive || $invalidFilters): ?>
                        <a class="btn btn-outline-secondary" style="min-height:44px" href="/admin/services">Clear search</a>
                    <?php endif; ?>
                </div>
                <?php if ($websiteLaunchStages !== []): ?>
                    <p class="small text-muted mb-0 mt-2" id="website-launch-stage-help">Choose a saved stage to see only website services. This does not check whether a site is live.</p>
                <?php endif; ?>
                <?php if ($websiteLaunchStageInvalid): ?>
                    <p class="mb-0 mt-2" id="website-launch-stage-error" role="alert">Choose a valid website launch stage, or clear the search.</p>
                <?php endif; ?>
                <?php if ($serviceSearchInvalid): ?>
                    <p class="mb-0 mt-2" id="service-search-error" role="alert">That search could not be run. Enter up to 120 characters on one line, or clear the search.</p>
                <?php endif; ?>
            </form>

            <?php if (!$invalidFilters && $services === []): ?>
                <p class="mb-0"><?= $filtersActive ? 'No matching services. Try another ID, name or launch stage, or clear the search.' : 'No services yet.' ?></p>
            <?php elseif (!$invalidFilters): ?>
            <?php if ($filtersActive): ?>
                <p class="small" role="status"><?= count($services) ?> matching <?= count($services) === 1 ? 'service' : 'services' ?>.</p>
            <?php endif; ?>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Services table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Status</th><th>Billing</th><th>Updated</th></tr></thead>
                    <tbody>
                        <?php foreach ($services as $service): ?>
                            <tr>
                                <td><?= e((string) $service['id']) ?></td>
                                <td><?= e($service['customer_name']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($service['name'] ?? $service['product_name']) ?></div>
                                    <div class="small text-muted"><?= e($service['product_name']) ?> · <?= e($service['plan_name']) ?></div>
                                    <div class="small"><a href="/admin/services/<?= e((string) $service['id']) ?>">View details</a></div>
                                </td>
                                <td>
                                    <span class="<?= e(status_class($service['status'])) ?>"><?= e($service['status']) ?></span>
                                    <?php if (!empty($service['suspension_reason'])): ?>
                                        <div class="small text-muted mt-1"><?= e($service['suspension_reason']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><span class="<?= e(status_class($service['billing_status'])) ?>"><?= e($service['billing_status']) ?></span></td>
                                <td><?= e((string) $service['updated_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
