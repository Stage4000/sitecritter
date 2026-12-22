<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'admin/staff' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$account, $active, $after, $next, $staff] = $scope('account', 'active', 'after', 'next', 'staff');
    [$unavailable, $staffFilters, $invalidFilters, $rolesAvailable] = $scope('unavailable', 'staffFilters', 'invalidFilters', 'rolesAvailable');
}
$staffFilters ??= null;
$invalidFilters ??= false;
$rolesAvailable ??= true;
$filtered = $staffFilters?->active() ?? false;
$firstPage = $staffFilters?->url() ?? '/admin/staff';
?><div class="container py-4 site-admin site-staff-directory">
    <link rel="stylesheet" href="/assets/staff-directory.css?v=2">
    <header class="site-staff-hero">
        <div class="site-staff-hero-copy">
            <p class="site-module-eyebrow">Administration</p>
            <h1>Staff directory</h1>
            <p>Look up administrator accounts by name, status or saved role.</p>
            <a class="btn btn-outline-secondary" href="/admin/customers">Customer organizations</a>
        </div>
        <img src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" width="240" height="160" alt="" class="site-staff-guide">
    </header>

    <form class="site-staff-lookup card" role="search" aria-label="Staff directory" action="/admin/staff#site-staff-title" method="get">
        <div class="site-staff-fields">
            <label>
                <span>Find staff</span>
                <input class="form-control" type="search" name="q" placeholder="Name, email or #ID" autocomplete="off"
                       maxlength="120" spellcheck="false" value="<?= e($staffFilters?->query ?? '') ?>" aria-describedby="site-staff-help">
            </label>
            <label>
                <span>Account status</span>
                <select class="form-select" name="state">
                    <option value="">All statuses</option>
                    <?php foreach (\App\Services\StaffDirectoryFilters::STATES as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $staffFilters?->state === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <?php if ($rolesAvailable): ?>
                <label>
                    <span>Saved role</span>
                    <select class="form-select" name="role">
                        <option value="">All roles</option>
                        <?php foreach (\App\Services\StaffDirectoryFilters::ROLES as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $staffFilters?->role === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endif; ?>
            <button class="btn btn-primary" type="submit">Search staff</button>
        </div>
        <div class="site-staff-guidance">
            <p id="site-staff-help">Use # followed by an account ID for an exact match. Search covers every page.</p>
            <?php if ($filtered || $invalidFilters): ?><a href="/admin/staff">Clear filters</a><?php endif; ?>
        </div>
    </form>

    <section class="site-staff-panel card" aria-labelledby="site-staff-title">
        <div class="site-staff-heading">
            <div>
                <p class="site-module-eyebrow">Platform team</p>
                <h2 id="site-staff-title" tabindex="-1"><?= $filtered ? 'Matching administrators' : 'Administrator accounts' ?></h2>
            </div>
            <?php if (!$invalidFilters && !$unavailable): ?>
                <p><?= count($staff) ?> <?= count($staff) === 1 ? 'account' : 'accounts' ?> on this page</p>
            <?php endif; ?>
        </div>
        <?php if ($filtered): ?>
            <nav class="site-staff-tags" aria-label="Applied staff filters">
                <?php foreach ([
                    'q' => $staffFilters->query,
                    'state' => \App\Services\StaffDirectoryFilters::STATES[$staffFilters->state] ?? '',
                    'role' => \App\Services\StaffDirectoryFilters::ROLES[$staffFilters->role] ?? '',
                ] as $key => $text): ?>
                    <?php if ($text !== ''): ?>
                        <a href="<?= e($staffFilters->url(exclude: $key)) ?>#site-staff-title" aria-label="Remove filter <?= e($text) ?>">
                            <span><?= e($text) ?></span>
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" stroke="currentColor" stroke-width="1.6">
                                <path d="m4 4 8 8M12 4l-8 8"/>
                            </svg>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        <?php if ($invalidFilters): ?>
            <div class="site-staff-state" role="alert">
                <h3>Check your search</h3>
                <p>Use up to 120 characters or a positive account ID such as #24. Select a listed status and role.</p>
                <a class="btn btn-outline-secondary" href="/admin/staff">Start over</a>
            </div>
        <?php elseif ($unavailable): ?>
            <div class="site-staff-state" role="alert">
                <h3>Staff directory unavailable</h3>
                <p>The list could not be loaded. No account was changed.</p>
                <a class="btn btn-outline-secondary" href="<?= e($staffFilters?->url((int) $after) ?? '/admin/staff') ?>">Try again</a>
            </div>
        <?php elseif ($staff === [] && $filtered): ?>
            <div class="site-staff-state">
                <h3><?= $after > 0 ? 'No more matching administrators' : 'No matching administrators' ?></h3>
                <p>Try a shorter name, check the account ID or change the filters. Only administrator accounts appear here.</p>
                <a class="btn btn-outline-secondary" href="/admin/staff">Show all administrators</a>
            </div>
        <?php elseif ($staff === []): ?>
            <div class="site-staff-state">
                <span class="site-staff-state-mark" aria-hidden="true">◇</span>
                <h3>No administrator accounts on this page</h3>
                <p><?= $after > 0 ? 'You may have reached the end of the directory. Return to the first page to review earlier accounts.' : 'Staff accounts assigned the administrator role will appear here.' ?></p>
                <?php if ($after > 0): ?><a class="btn btn-outline-secondary" href="/admin/staff">Return to first page</a><?php endif; ?>
            </div>
        <?php else: ?>
            <p class="site-staff-explainer">Role labels describe saved accounts. The platform checks access again before each action.</p>
            <ul class="site-staff-list" aria-label="Administrator accounts on this page">
                <?php foreach ($staff as $account): ?>
                    <?php $active = (bool) $account['is_active']; ?>
                    <li class="site-staff-person">
                        <span class="site-staff-person-mark" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim((string) $account['name']), 0, 1))) ?></span>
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
                <?php if ($after > 0): ?><a class="btn btn-outline-secondary" href="<?= e($firstPage) ?>">First page</a><?php endif; ?>
                <?php if ($next !== null): ?><a class="btn btn-outline-secondary" href="<?= e($staffFilters?->url((int) $next) ?? '/admin/staff?after=' . (int) $next) ?>">Next page</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>
</div>
