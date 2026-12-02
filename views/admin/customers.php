<?php
$customerSearch ??= '';
$customerSearchInvalid ??= false;
?>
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
            <form action="/admin/customers" method="get" class="mb-3" role="search" aria-label="Customers">
                <label class="form-label fw-semibold" for="customer-search">Search by name or billing email</label>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <input class="form-control w-auto mw-100" type="search" id="customer-search" name="q"
                           maxlength="120" value="<?= e($customerSearch) ?>" style="min-height:44px"<?= $customerSearchInvalid ? ' aria-invalid="true" aria-describedby="customer-search-error"' : '' ?>>
                    <button class="btn btn-outline-primary" style="min-height:44px" type="submit">Search</button>
                    <?php if ($customerSearch !== '' || $customerSearchInvalid): ?>
                        <a class="btn btn-outline-secondary" style="min-height:44px" href="/admin/customers">Clear search</a>
                    <?php endif; ?>
                </div>
                <?php if ($customerSearchInvalid): ?>
                    <p class="mb-0 mt-2" id="customer-search-error" role="alert">That search could not be run. Enter up to 120 characters on one line, or clear the search.</p>
                <?php endif; ?>
            </form>

            <?php if (!$customerSearchInvalid && $customers === []): ?>
                <?php if ($customerSearch !== ''): ?>
                    <p class="mb-0">No matching customers. Try another name or billing email, or clear the search.</p>
                <?php else: ?>
                    <p class="mb-0">No customers yet.</p>
                <?php endif; ?>
            <?php elseif (!$customerSearchInvalid): ?>
            <?php if ($customerSearch !== ''): ?>
                <p class="small" role="status"><?= count($customers) ?> matching <?= count($customers) === 1 ? 'customer' : 'customers' ?>.</p>
            <?php endif; ?>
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
            <?php endif; ?>
        </div>
    </div>
</div>
