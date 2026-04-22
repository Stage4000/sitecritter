<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 class="h3 mb-1">Choose a plan</h1>
            <p class="text-muted mb-0">Website hosting stays the parent service. Business email is ordered as an add-on against an active hosting service.</p>
        </div>
        <a class="btn btn-outline-secondary" href="/dashboard">Back to dashboard</a>
    </div>

    <div class="row g-4">
        <?php foreach ($plans as $plan): ?>
            <div class="col-md-4">
                <div class="card metric-card h-100">
                    <div class="card-body">
                        <p class="text-muted small mb-1"><?= e($plan['product_name']) ?></p>
                        <h2 class="h4"><?= e($plan['name']) ?></h2>
                        <div class="display-6 fw-bold mb-2"><?= format_money($plan['price_monthly']) ?><span class="fs-6 text-muted">/mo</span></div>
                        <ul class="text-muted">
                            <li><?= e((string) $plan['storage_gb']) ?> GB storage</li>
                            <?php if ($plan['service_type'] === 'email_service'): ?>
                                <li><?= e((string) $plan['email_accounts']) ?> mailbox slots</li>
                                <li>Requires an active hosting parent</li>
                            <?php else: ?>
                                <li><?= $plan['builder_enabled'] ? 'Builder enabled' : 'Hosting only' ?></li>
                                <li>Primary domain and SSL authority live here</li>
                            <?php endif; ?>
                        </ul>
                        <form method="post" action="/orders">
                            <?= csrf_input() ?>
                            <input type="hidden" name="plan_id" value="<?= e((string) $plan['id']) ?>">
                            <?php if ($plan['service_type'] === 'email_service'): ?>
                                <div class="mb-3">
                                    <label class="form-label">Parent hosting service</label>
                                    <select class="form-select" name="parent_service_id" <?= empty($email_parent_services) ? 'disabled' : '' ?>>
                                        <?php foreach ($email_parent_services as $parentService): ?>
                                            <option value="<?= e((string) $parentService['id']) ?>">
                                                <?= e($parentService['name']) ?> / <?= e($parentService['plan_name']) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if (empty($email_parent_services)): ?>
                                        <div class="form-text text-danger">Order a website hosting service first. Email add-ons cannot be purchased standalone.</div>
                                    <?php endif; ?>
                                </div>
                            <?php endif; ?>
                            <button class="btn btn-primary w-100" type="submit" <?= $plan['service_type'] === 'email_service' && empty($email_parent_services) ? 'disabled' : '' ?>>
                                Create order
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
