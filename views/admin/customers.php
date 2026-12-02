<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="h4 mb-0">Customers</h1>
                <?php if (\App\Services\AdminSupportPolicy::fullPanel($app, $authUser)): ?>
                <div class="d-flex flex-wrap gap-2">
                    <a class="btn btn-outline-secondary" href="/admin/staff">Admin staff</a>
                    <a class="btn btn-primary" href="/admin/customers/new">Add customer</a>
                </div>
                <?php endif; ?>
            </div>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Customers table">
                <table class="table align-middle mb-0">
                    <thead><tr><th>ID</th><th>Name</th><th>Billing email</th><th>Status</th><th>Services</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($customers as $customer): ?>
                            <tr>
                                <td><?= e((string) $customer['id']) ?></td>
                                <td><?= e($customer['name']) ?></td>
                                <td><?= e($customer['billing_email']) ?></td>
                                <td><span class="<?= e(status_class($customer['status'])) ?>"><?= e($customer['status']) ?></span></td>
                                <td><?= e((string) $customer['service_count']) ?></td>
                                <td><a href="/admin/customers/<?= e((string) $customer['id']) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
