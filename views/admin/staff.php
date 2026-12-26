<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/staff' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$account, $active, $after, $next, $staff] = $scope('account', 'active', 'after', 'next', 'staff');
    [$unavailable] = $scope('unavailable');
}
?><div class="container py-4 site-admin site-staff-directory">
    <link rel="stylesheet" href="/assets/staff-directory.css?v=2">
    <header class="site-staff-hero">
        <div class="site-staff-hero-copy">
            <p class="site-module-eyebrow">Administration</p>
            <h1>Staff directory</h1>
            <p>See the administrator accounts saved for this platform. Customer organizations and their services are managed separately.</p>
            <a class="btn btn-outline-secondary" href="/admin/customers">Customer organizations</a>
        </div>
        <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="240" height="160" alt="" class="site-staff-guide">
    </header>

    <section class="site-staff-panel card" aria-labelledby="site-staff-title">
        <div class="site-staff-heading">
            <div>
                <p class="site-module-eyebrow">Platform team</p>
                <h2 id="site-staff-title">Administrator accounts</h2>
            </div>
            <p><?= count($staff) ?> <?= count($staff) === 1 ? 'account' : 'accounts' ?> on this page</p>
        </div>
        <?php if ($unavailable): ?>
            <div class="site-staff-state" role="alert">
                <h3>Staff directory unavailable</h3>
                <p>The list could not be loaded. No account was changed.</p>
                <a class="btn btn-outline-secondary" href="/admin/staff">Try again</a>
            </div>
        <?php elseif ($staff === []): ?>
            <div class="site-staff-state">
                <span class="site-staff-state-mark" aria-hidden="true">◇</span>
                <h3>No administrator accounts on this page</h3>
                <p><?= $after > 0 ? 'You may have reached the end of the directory. Return to the first page to review earlier accounts.' : 'Staff accounts assigned the administrator role will appear here.' ?></p>
                <?php if ($after > 0): ?><a class="btn btn-outline-secondary" href="/admin/staff">Return to first page</a><?php endif; ?>
            </div>
        <?php else: ?>
            <p class="site-staff-explainer">These role labels describe saved accounts. Access is checked again when an administrator takes an action.</p>
            <ul class="site-staff-list" aria-label="Administrator accounts on this page">
                <?php foreach ($staff as $account): ?>
                    <?php $active = (bool) $account['is_active']; ?>
                    <li class="site-staff-person">
                        <span class="site-staff-person-mark" aria-hidden="true">◇</span>
                        <div class="site-staff-person-main">
                            <div class="site-staff-person-heading">
                                <div>
                                    <h3><?= e((string) $account['name']) ?></h3>
                                    <p class="site-staff-email"><?= e((string) $account['email']) ?></p>
                                </div>
                                <span class="site-staff-status <?= $active ? 'site-staff-status-active' : 'site-staff-status-inactive' ?>"><?= $active ? 'Active' : 'Inactive' ?></span>
                            </div>
                            <dl class="site-staff-facts">
                                <div><dt>Saved role label</dt><dd><?= e((string) ($account['staff_role'] ?? 'Administrator')) ?></dd></div>
                                <div><dt>Account ID</dt><dd>#<?= (int) $account['id'] ?></dd></div>
                            </dl>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <?php if (($after > 0 || $next !== null) && !$unavailable): ?>
            <nav class="site-staff-pages" aria-label="Admin staff pages">
                <?php if ($after > 0): ?><a class="btn btn-outline-secondary" href="/admin/staff">First page</a><?php endif; ?>
                <?php if ($next !== null): ?><a class="btn btn-outline-secondary" href="/admin/staff?after=<?= (int) $next ?>">Next page</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
