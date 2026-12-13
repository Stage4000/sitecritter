<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/customers' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$app, $authUser, $canManageCustomers, $customer, $customerSearch] = $scope('app', 'authUser', 'canManageCustomers', 'customer', 'customerSearch');
    [$customerSearchInvalid, $customers] = $scope('customerSearchInvalid', 'customers');
}
?><?php
$customerSearch ??= '';
$customerSearchInvalid ??= false;
$canManageCustomers = \App\Services\AdminSupportPolicy::fullPanel($app, $authUser);
?>
<div class="container py-4 site-admin site-customer-directory">
    <link rel="stylesheet" href="/assets/customer-directory.css">
    <header class="site-customer-hero">
        <div class="site-customer-hero-copy">
            <p class="site-module-eyebrow">Administration · Customer accounts</p>
            <h1>Customers</h1>
            <p>Find an organization and open its saved account to review services. Staff accounts are managed separately.</p>
            <?php if ($canManageCustomers): ?>
                <div class="site-customer-hero-actions">
                    <a class="btn btn-primary" href="/admin/customers/new">Add customer</a>
                    <a class="btn btn-outline-secondary" href="/admin/staff">Admin staff</a>
                </div>
            <?php endif; ?>
        </div>
        <img class="site-customer-guide" src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="192" height="192" alt="">
    </header>

    <section class="site-customer-panel card" aria-labelledby="site-customer-list-title">
        <form action="/admin/customers" method="get" class="site-customer-search" role="search" aria-label="Customers">
            <div class="site-customer-search-copy">
                <label class="form-label fw-semibold" for="customer-search">Search by name, billing email, or account ID</label>
                <p id="customer-search-help">For an exact account, enter its ID with #, such as #123.</p>
            </div>
            <div class="site-customer-search-controls">
                <input class="form-control" type="search" id="customer-search" name="q" maxlength="120"
                       value="<?= e($customerSearch) ?>" aria-describedby="customer-search-help<?= $customerSearchInvalid ? ' customer-search-error' : '' ?>"<?= $customerSearchInvalid ? ' aria-invalid="true"' : '' ?>>
                <button class="btn btn-primary" type="submit">Search</button>
                <?php if ($customerSearch !== '' || $customerSearchInvalid): ?>
                    <a class="btn btn-outline-secondary" href="/admin/customers">Clear search</a>
                <?php endif; ?>
            </div>
            <?php if ($customerSearchInvalid): ?>
                <p class="site-customer-search-error" id="customer-search-error" role="alert">That search could not be run. Enter up to 120 characters on one line, or use # followed by a valid account ID.</p>
            <?php endif; ?>
        </form>

        <div class="site-customer-list-heading">
            <div>
                <p class="site-module-eyebrow">Directory</p>
                <h2 id="site-customer-list-title">Customer accounts</h2>
            </div>
            <?php if (!$customerSearchInvalid): ?>
                <?php if ($customerSearch !== ''): ?>
                    <p role="status"><?= count($customers) ?> matching <?= count($customers) === 1 ? 'customer' : 'customers' ?>.</p>
                <?php else: ?>
                    <p><?= count($customers) ?> <?= count($customers) === 1 ? 'customer' : 'customers' ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if (!$customerSearchInvalid && $customers === []): ?>
            <div class="site-customer-empty">
                <span class="site-customer-empty-mark" aria-hidden="true">◇</span>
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
            <ul class="site-customer-list" aria-label="Customer accounts">
                <?php foreach ($customers as $customer): ?>
                    <li class="site-customer-item">
                        <span class="site-customer-item-mark" aria-hidden="true">◇</span>
                        <div class="site-customer-item-body">
                            <div class="site-customer-item-heading">
                                <div>
                                    <h3><?= e($customer['name']) ?></h3>
                                    <p><?= e($customer['billing_email']) ?></p>
                                </div>
                                <span class="<?= e(status_class($customer['status'])) ?>"><?= e($customer['status']) ?></span>
                            </div>
                            <div class="site-customer-item-footer">
                                <dl>
                                    <div><dt>Services</dt><dd><?= (int) $customer['service_count'] ?></dd></div>
                                    <div><dt>Account ID</dt><dd>#<?= (int) $customer['id'] ?></dd></div>
                                </dl>
                                <a class="btn btn-outline-primary" href="/admin/customers/<?= (int) $customer['id'] ?>" aria-label="Open <?= e($customer['name']) ?>">Open</a>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
