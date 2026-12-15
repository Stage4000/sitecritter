<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customers' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$app, $authUser, $canManageCustomers, $customer, $customerSearch] = $scope('app', 'authUser', 'canManageCustomers', 'customer', 'customerSearch');
    [$customerSearchInvalid, $customers] = $scope('customerSearchInvalid', 'customers');
}

$customerSearch ??= '';
$customerSearchInvalid ??= false;
$withoutServices = count(array_filter($customers, static fn (array $row): bool => (int) $row['service_count'] === 0));
$canManageCustomers = \App\Services\AdminSupportPolicy::fullPanel($app, $authUser);
?>
<div class="container py-4 site-admin site-customer-directory">
    <?php require __DIR__ . '/partials/account-directory-style.php'; ?>
    <script src="/assets/account-review.js" defer></script>
    <div class="account-search-panel">
        <header class="account-search-heading">
            <div>
                <p class="site-module-eyebrow">Customer operations</p>
                <h1>Customers</h1>
            </div>
            <?php if ($canManageCustomers): ?>
                <div class="account-admin-actions">
                    <a class="btn btn-primary" href="/admin/customers/new">Add customer</a>
                    <a class="btn btn-outline-secondary" href="/admin/staff">Admin staff</a>
                </div>
            <?php endif; ?>
            <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="144" height="104" alt="">
        </header>
        <form action="/admin/customers" method="get" role="search" aria-label="Customers">
            <label class="form-label fw-semibold" for="customer-search">Search by name, billing email, or account ID</label>
            <div class="site-customer-search-controls">
                <input class="form-control" type="search" id="customer-search" name="q" autocomplete="off" maxlength="120"
                       value="<?= e($customerSearch) ?>" aria-describedby="customer-search-help<?= $customerSearchInvalid ? ' customer-search-error' : '' ?>"<?= $customerSearchInvalid ? ' aria-invalid="true"' : '' ?>>
                <button class="btn btn-primary" type="submit">Search</button>
                <?php if ($customerSearch !== '' || $customerSearchInvalid): ?>
                    <a class="btn btn-outline-secondary" href="/admin/customers">Clear search</a>
                <?php endif; ?>
            </div>
            <p id="customer-search-help">For an exact account, enter its ID with #, such as #123.</p>
            <?php if ($customerSearchInvalid): ?>
                <p class="site-customer-search-error" id="customer-search-error" role="alert">That search could not be run. Enter up to 120 characters on one line, or use # followed by a valid account ID.</p>
            <?php endif; ?>
        </form>

    </div>

    <section class="account-directory-results" aria-labelledby="site-customer-list-title">
        <div class="site-customer-list-heading">
            <h2 id="site-customer-list-title">Customer accounts</h2>
            <?php if (!$customerSearchInvalid): ?>
                <?php if ($customerSearch !== ''): ?>
                    <p role="status"><?= count($customers) ?> matching <?= count($customers) === 1 ? 'customer' : 'customers' ?>.</p>
                <?php else: ?>
                    <p><?= count($customers) ?> <?= count($customers) === 1 ? 'customer' : 'customers' ?></p>
                <?php endif; ?>
                <?php if ($withoutServices > 0 && $withoutServices < count($customers)): ?>
                    <p class="account-subset-count">Showing <?= $withoutServices ?> of <?= count($customers) ?></p>
                    <label class="account-no-services">
                        <input type="checkbox" id="account-no-services" aria-controls="account-results" autocomplete="off">
                        No services (<?= $withoutServices ?>)
                    </label>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <p class="account-no-longer-listed" hidden>
            That account is no longer in these results.
            <a href="#customer-search">Change search</a>
        </p>
        <?php if (!$customerSearchInvalid && $customers === []): ?>
            <div class="site-customer-empty">
                <?php if ($customerSearch !== ''): ?>
                    <h3>No matching customers.</h3>
                    <p>Try another name, billing email, or account ID, or clear the search to see every customer.</p>
                    <a class="btn btn-outline-secondary" href="/admin/customers">Show all customers</a>
                <?php else: ?>
                    <h3>No customers yet.</h3>
                    <p>Customer accounts will appear here after they are created.</p>
                    <?php if ($canManageCustomers): ?><a class="btn btn-primary" href="/admin/customers/new">Add customer</a><?php endif; ?>
                <?php endif; ?>
            </div>
        <?php elseif (!$customerSearchInvalid): ?>
            <ul class="site-customer-list" id="account-results" role="list" aria-label="Customer accounts">
                <?php foreach ($customers as $customer):
                    $id = (int) $customer['id'];
                    $total = (int) $customer['service_count'];
                ?>
                    <li class="site-customer-item">
                        <div class="account-identity">
                            <h3><bdi><?= e($customer['name']) ?></bdi> <span>#<?= $id ?></span></h3>
                            <bdi dir="ltr"><?= e($customer['billing_email']) ?></bdi>
                        </div>
                        <span class="<?= e(status_class($customer['status'])) ?>"><?= e(ucfirst($customer['status'])) ?></span>
                        <dl class="account-service-count" data-services="<?= $total ?>">
                            <dt>Services</dt><dd><?= $total ?></dd>
                        </dl>
                        <div class="account-review-actions">
                            <a id="account-invoices-<?= $id ?>" href="/admin/customers/<?= $id ?>#customer-invoices"
                               aria-label="Invoices for <?= e($customer['name']) ?>, customer #<?= $id ?>">Invoices</a>
                            <a class="btn btn-outline-primary" id="account-open-<?= $id ?>" href="/admin/customers/<?= $id ?>"
                               aria-label="Open <?= e($customer['name']) ?>, customer #<?= $id ?>">Open</a>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
