<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <h1 class="h4 mb-3">Services</h1>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Services table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Customer</th><th>Service</th><th>Status</th><th>Billing</th><th>Updated</th></tr></thead>
                    <tbody>
                        <?php foreach ($services as $service): ?>
                            <tr>
                                <td><?= e((string) $service['id']) ?></td>
                                <td><?= e($service['customer_name']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($service['product_name']) ?></div>
                                    <div class="small text-muted"><?= e($service['plan_name']) ?></div>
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
        </div>
    </div>
</div>
