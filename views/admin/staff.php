<div class="container py-4 site-admin">
    <div class="card table-card">
        <div class="card-body">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                <h1 class="h4 mb-0">Admin staff</h1>
                <a class="btn btn-outline-secondary" href="/admin/customers">Customer organizations</a>
            </div>
            <p class="text-muted">Accounts assigned the administrator role. Customer organizations and their services are managed on the Customers page.</p>
            <?php if ($unavailable): ?>
                <p class="alert alert-warning mb-0">The staff directory could not be loaded. Please try again.</p>
            <?php elseif (!$staff): ?>
                <p class="text-muted mb-0">No administrator accounts on this page.</p>
            <?php else: ?>
                <div class="table-responsive" tabindex="0" role="region" aria-label="Staff accounts table">
                    <table class="table align-middle mb-0">
                        <caption class="visually-hidden">Administrator accounts</caption>
                        <thead><tr><th scope="col">ID</th><th scope="col">Name</th><th scope="col">Sign-in email</th><th scope="col">Role</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($staff as $account): ?>
                                <tr>
                                    <td><?= (int) $account['id'] ?></td>
                                    <th scope="row"><?= e((string) $account['name']) ?></th>
                                    <td class="text-break"><?= e((string) $account['email']) ?></td>
                                    <td><?= e((string) ($account['staff_role'] ?? 'Administrator')) ?></td>
                                    <td><?= (bool) $account['is_active'] ? 'Active' : 'Inactive' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <?php if (($after > 0 || $next !== null) && !$unavailable): ?>
                <nav class="d-flex flex-wrap gap-2 mt-3" aria-label="Admin staff pages">
                    <?php if ($after > 0): ?><a class="btn btn-outline-secondary" href="/admin/staff">First page</a><?php endif; ?>
                    <?php if ($next !== null): ?><a class="btn btn-outline-secondary" href="/admin/staff?after=<?= $next ?>">Next page</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        </div>
    </div>
</div>
