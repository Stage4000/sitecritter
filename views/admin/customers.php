<div class="container py-4">
    <div class="card table-card">
        <div class="card-body">
            <h1 class="h4 mb-3">Customers</h1>
            <div class="table-responsive">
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
