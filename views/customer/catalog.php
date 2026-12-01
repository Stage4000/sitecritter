<?php
$hasEmailHosting = !empty($email_parent_services);
$hostingPlanId = null;
foreach ($plans as $plan) {
    if ($plan['service_type'] === 'website_hosting') {
        $hostingPlanId = $plan['id'];
        break;
    }
}
?>
<div class="container site-catalog py-3">
    <div class="site-catalog-heading">
        <div>
            <p class="site-catalog-kicker">Your SiteCritter workspace</p>
            <h1>Choose a plan</h1>
            <p class="text-muted mb-0">Choose a plan to create an invoice. Your service starts setting up after payment. Business email requires an active website hosting service.</p>
        </div>
        <a class="btn btn-outline-secondary" href="/dashboard">Back to dashboard</a>
    </div>

    <?php if (!$plans): ?>
        <p class="site-catalog-empty">No plans are available right now. You can still manage existing services from your dashboard.</p>
    <?php endif; ?>
    <div class="row g-4">
        <?php foreach ($plans as $plan): ?>
            <?php $isEmail = $plan['service_type'] === 'email_service'; $planFragment = 'plan-' . (string) $plan['id']; ?>
            <div class="col-md-4" id="<?= e($planFragment) ?>">
                <div class="card metric-card h-100">
                    <div class="card-body">
                        <p class="text-muted small mb-1"><?= e($plan['product_name']) ?></p>
                        <h2 class="h4"><?= e($plan['name']) ?></h2>
                        <div class="display-6 fw-bold mb-2"><?= format_money($plan['price_monthly']) ?><span class="fs-6 text-muted">/mo</span></div>
                        <ul class="text-muted">
                            <li><?= e((string) $plan['storage_gb']) ?> GB storage</li>
                            <?php if ($isEmail): ?>
                                <li><?= e((string) $plan['email_accounts']) ?> mailbox slots</li>
                                <li>Works with an active website hosting service</li>
                            <?php else: ?>
                                <li><?= $plan['builder_enabled'] ? 'Builder enabled' : 'Hosting only' ?></li>
                                <li>Manage your main domain and HTTPS with this hosting plan</li>
                            <?php endif; ?>
                        </ul>
                        <form method="post" action="/orders">
                            <?= csrf_input() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $plan['id']) ?>">
                            <?php if ($isEmail): ?>
                                <div class="mb-3">
                                    <label class="form-label" for="<?= e($planFragment . '-hosting') ?>">Website hosting service</label>
                                    <select class="form-select" id="<?= e($planFragment . '-hosting') ?>" name="parent_service_id" aria-describedby="<?= e($planFragment . '-help') ?>" <?= !$hasEmailHosting ? 'disabled' : '' ?>>
                                        <?php if (!$hasEmailHosting): ?>
                                            <option>No active hosting services</option>
                                        <?php endif; ?>
                                        <?php foreach ($email_parent_services ?? [] as $parentService): ?>
                                            <option value="<?= e((string) $parentService['id']) ?>">
                                                <?= e($parentService['name']) ?> / <?= e($parentService['plan_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p id="<?= e($planFragment . '-help') ?>" class="form-text site-catalog-help">
                                        <?php if (!$hasEmailHosting): ?>
                                            Business email needs an active website hosting service.
                                            <?php if ($hostingPlanId !== null): ?>
                                                <a href="#<?= e('plan-' . (string) $hostingPlanId) ?>">View a hosting plan</a>
                                                or <a href="/dashboard#services">check your existing services</a>.
                                            <?php else: ?>
                                                <a href="/dashboard#services">Check your existing services</a>.
                                            <?php endif; ?>
                                        <?php else: ?>
                                            Choose the website that should use this email add-on.
                                        <?php endif; ?>
                                    </p>
                                </div>
                            <?php endif; ?>
                            <button class="btn btn-primary w-100" type="submit" <?= $isEmail && !$hasEmailHosting ? 'disabled' : '' ?>>
                                Create order
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
