<!DOCTYPE html>
<html lang="en" data-site-panel>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <script>
    (() => {
        const key = 'sitecritter:appearance';
        const allowed = value => ['light', 'dark', 'system'].includes(value) ? value : 'system';
        const device = window.matchMedia('(prefers-color-scheme: dark)');
        const read = () => { try { return allowed(localStorage.getItem(key)); } catch { return 'system'; } };
        let preference = read();
        function apply() {
            const theme = preference === 'system' ? (device.matches ? 'dark' : 'light') : preference;
            document.documentElement.setAttribute('data-bs-theme', theme);
            const select = document.querySelector('[data-site-appearance]');
            if (select) select.value = preference;
        }
        // Resolve before styles load; this preference belongs to this browser, not an account.
        apply();
        device.addEventListener('change', () => { if (preference === 'system') apply(); });
        window.addEventListener('storage', event => {
            if (event.key !== key && event.key !== null) return;
            try { if (event.storageArea !== localStorage) return; } catch { return; }
            preference = read();
            apply();
        });
        document.addEventListener('DOMContentLoaded', () => {
            const select = document.querySelector('[data-site-appearance]');
            if (!select) return;
            select.value = preference;
            select.addEventListener('change', () => {
                preference = allowed(select.value);
                try { localStorage.setItem(key, preference); } catch { /* Keep the current tab usable. */ }
                apply();
            });
            select.closest('[data-site-appearance-control]').hidden = false;
        }, { once: true });
    })();
    </script>
    <script>
    document.addEventListener('DOMContentLoaded', () => {
        const menu = document.querySelector('[data-panel-menu]');
        if (!menu) return;
        const desktop = window.matchMedia('(min-width: 64rem)');
        const resize = () => { menu.open = desktop.matches; };
        resize();
        desktop.addEventListener('change', resize);
        menu.addEventListener('keydown', event => {
            if (event.key !== 'Escape' || event.defaultPrevented || desktop.matches || !menu.open) return;
            menu.open = false;
            menu.querySelector('summary').focus();
            event.preventDefault();
        });
    }, { once: true });
    </script>
    <title><?= e(!empty($staffSupportInbox) ? 'Support inbox | ' . ($platformDisplayName ?? $app->config('name')) : ($documentTitle ?? $app->config('name'))) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/app.css?v=store-settings-inline-1" rel="stylesheet">
    <?php if (!empty($staffSupportInbox)): ?>
        <link href="/support/inbox.css?v=scrollbars-1" rel="stylesheet">
    <?php endif; ?>
</head>
<body<?= !empty($staffSupportInbox) ? ' class="support-inbox-page"' : '' ?>>
    <a class="site-skip-link" href="#sitecritter-app-main">Skip to main content</a>
    <?php
    $panelSignedIn = (bool) $authUser;
    $panelNavigationPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    $panelNavCurrent = static function (string $href) use ($panelNavigationPath): string {
        if (!is_string($panelNavigationPath) || $panelNavigationPath === '') return '';
        $matches = $panelNavigationPath === $href
            || ($href !== '/admin' && str_starts_with($href, '/admin/') && str_starts_with($panelNavigationPath, $href . '/'));
        return $matches ? ' aria-current="page"' : '';
    };
    ?>
    <?php if ($panelSignedIn): ?><div class="site-panel-shell"><?php endif; ?>
    <nav class="navbar navbar-expand-lg site-header<?= $panelSignedIn ? ' site-sidebar' : '' ?>" aria-label="Main navigation">
        <div class="container">
            <?php $supportLayout = isset($app) && $app->auth()->inCustomerSupport(); ?>
            <a class="navbar-brand site-brand" href="<?= $supportLayout ? '/dashboard' : '/' ?>" aria-label="<?= e($supportLayout ? 'Customer dashboard' : (($platformDisplayName ?? 'SiteCritter') . ' home')) ?>">
                <span class="site-brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" focusable="false">
                        <path d="m8.5 7-5 5 5 5m7-10 5 5-5 5M13 6l-2 12" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span><?= e($platformDisplayName ?? 'SiteCritter') ?></span>
            </a>
            <?php if ($panelSignedIn): ?>
                <details class="site-sidebar-menu" data-panel-menu open>
                    <summary>Menu <span aria-hidden="true">⌄</span></summary>
                    <div class="site-sidebar-links">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?php if ($supportLayout): ?>
                        <li class="nav-item"><a class="nav-link" href="/dashboard"<?= $panelNavCurrent('/dashboard') ?>>Customer dashboard</a></li>
                    <?php elseif ($authUser): ?>
                        <?php $fullAdminPanel = \App\Services\AdminSupportPolicy::fullPanel($app, $authUser); ?>
                        <?php if ($fullAdminPanel || in_array('admin', $authUser['roles'], true)): ?>
                            <?php if ($fullAdminPanel): ?>
                                <li class="nav-item"><a class="nav-link" href="/admin"<?= $panelNavCurrent('/admin') ?>>Admin</a></li>
                            <?php endif; ?>
                            <li class="nav-item"><a class="nav-link" href="/admin/customers"<?= $panelNavCurrent('/admin/customers') ?>>Customers</a></li>
                            <li class="nav-item"><a class="nav-link" href="/admin/services"<?= $panelNavCurrent('/admin/services') ?>>Services</a></li>
                            <?php if (\App\Services\PlatformSuperAdmin::isDirectSession()): ?>
                                <li class="nav-item"><a class="nav-link" href="/admin/support"<?= !empty($staffSupportInbox) ? ' aria-current="page"' : '' ?>>Support inbox</a></li>
                            <?php endif; ?>
                            <?php if ($fullAdminPanel): ?>
                                <li class="nav-item"><a class="nav-link" href="/admin/products"<?= $panelNavCurrent('/admin/products') ?>>Products</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/templates"<?= $panelNavCurrent('/admin/templates') ?>>Templates</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/staff"<?= $panelNavCurrent('/admin/staff') ?>>Staff</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/jobs"<?= $panelNavCurrent('/admin/jobs') ?>>Jobs</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/audit"<?= $panelNavCurrent('/admin/audit') ?>>Audit</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/platform-settings"<?= $panelNavCurrent('/admin/platform-settings') ?>>Platform settings</a></li>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $customerManagementNav = true; ?>
                            <li class="nav-item"><a class="nav-link" href="/dashboard"<?= $panelNavCurrent('/dashboard') ?>>Dashboard</a></li>
                            <li class="nav-item"><a class="nav-link" href="/catalog"<?= $panelNavCurrent('/catalog') ?>>Plans</a></li>
                            <li class="nav-item"><a class="nav-link" href="/account"<?= $panelNavCurrent('/account') ?>>Account</a></li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
                <?php if (!empty($customerManagementNav)): ?>
                    <nav class="site-header site-customer-nav" aria-label="Customer management">
                        <p class="site-sidebar-label">Manage services</p>
                        <a class="nav-link" href="/dashboard#websites">Websites</a>
                        <a class="nav-link" href="/dashboard#domains">Domains</a>
                        <a class="nav-link" href="/dashboard#email">Email</a>
                    </nav>
                <?php endif; ?>
                    </div>
                </details>
            <?php endif; ?>
                <div class="d-flex align-items-center site-header-actions">
                    <div class="site-appearance" data-site-appearance-control hidden>
                        <label for="site-appearance">Appearance</label>
                        <select id="site-appearance" class="form-select form-select-sm" data-site-appearance>
                            <option value="system">Device setting</option>
                            <option value="light">Light</option>
                            <option value="dark">Dark</option>
                        </select>
                    </div>
                    <?php if ($supportLayout): ?>
                        <span class="small site-account-name">Customer support: <?= e((string) ($authUser['name'] ?? '')) ?></span>
                        <form method="post" action="/admin/customer-support/end" class="m-0">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">End support session</button>
                        </form>
                    <?php elseif ($authUser): ?>
                        <span class="small site-account-name"><?= e($authUser['name']) ?></span>
                        <form method="post" action="/logout" class="m-0">
                            <?= csrf_input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
                        </form>
                    <?php else: ?>
                        <?php $entryPlan = \App\Services\CatalogService::signupPlanId($signup_plan_id ?? null); $entryQuery = $entryPlan !== null ? '?plan=' . $entryPlan : ''; ?>
                        <a class="btn btn-outline-primary btn-sm" href="/login<?= e($entryQuery) ?>">Sign in</a>
                        <a class="btn btn-primary btn-sm" href="/register<?= e($entryQuery) ?>">Create account</a>
                    <?php endif; ?>
                </div>
        </div>
    </nav>

    <main class="py-4" id="sitecritter-app-main" tabindex="-1">
        <div class="container">
            <?php foreach ($flashes as $flash): ?>
                <?php
                [$noticeStyle, $noticeLabel, $noticeRole] = match ($flash['type'] ?? '') {
                    'success' => ['success', 'Success', 'status'],
                    'warning' => ['warning', 'Attention', 'alert'],
                    'danger' => ['danger', 'Error', 'alert'],
                    default => ['info', 'Notice', 'status'],
                };
                ?>
                <div class="alert site-notice site-notice--<?= $noticeStyle ?>" role="<?= $noticeRole ?>">
                    <strong><?= $noticeLabel ?>:</strong> <?= e($flash['message']) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?= $content ?>
    </main>
    <?php if ($panelSignedIn): ?></div><?php endif; ?>
</body>
</html>
