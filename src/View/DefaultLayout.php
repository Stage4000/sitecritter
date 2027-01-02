<?php

declare(strict_types=1);

namespace App\View;

use App\Application;
use App\Services\PlatformSuperAdmin;
use App\Support\FlashMessages;

final class DefaultLayout
{
    /** Use the browser preference before first paint, including on standalone public screens. */
    public static function renderAppearance(?string $nonce = null): void
    {
?>
    <script<?= $nonce === null ? '' : ' nonce="' . self::escape($nonce) . '"' ?>>
    (() => {
        const key = 'sitecritter:appearance';
        const allowed = value => ['light', 'dark', 'system'].includes(value) ? value : 'system';
        const device = window.matchMedia('(prefers-color-scheme: dark)');
        const read = () => { try { return allowed(localStorage.getItem(key)); } catch { return 'system'; } };
        let preference = read();
        function apply() {
            const theme = preference === 'system' ? (device.matches ? 'dark' : 'light') : preference;
            document.documentElement.setAttribute('data-bs-theme', theme);
            for (const input of document.querySelectorAll('[data-site-appearance-control] input')) {
                input.checked = input.value === preference;
            }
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
            const control = document.querySelector('[data-site-appearance-control]');
            if (!control) return;
            apply();
            control.addEventListener('change', event => {
                preference = allowed(event.target.value);
                try { localStorage.setItem(key, preference); } catch { /* Keep the current tab usable. */ }
                apply();
            });
            control.hidden = false;
        }, { once: true });
    })();
    </script>
<?php
    }

    public static function renderContent(Application $app, string $content): string
    {
        $brand = (new PlatformSuperAdmin($app))->configuredDisplayName();

        return self::render(
            $app,
            $app->auth()->user(),
            FlashMessages::consume(),
            $brand,
            $brand ?? (string) $app->config('name'),
            null,
            false,
            $content,
        );
    }

    /**
     * @param array<mixed>|null $authUser
     * @param list<array{type:string,message:string}> $flashes
     */
    public static function render(
        Application $app,
        ?array $authUser,
        array $flashes,
        ?string $platformDisplayName,
        string $documentTitle,
        ?string $signup_plan_id,
        bool $layoutSupportInbox,
        string $content,
    ): string {
        $authUser = $authUser === [] ? null : $authUser;
        $layoutIsAdmin = self::isAdmin($authUser['roles'] ?? null);
        $layoutUserName = self::text($authUser['name'] ?? null);
        $layoutAppLabel = self::text($app->config('name'));
        ob_start();
        try {
?><!DOCTYPE html>
<html lang="en" data-site-panel>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php self::renderAppearance(); ?>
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
    <title><?= self::escape($layoutSupportInbox ? 'Support inbox | ' . ($platformDisplayName ?? $layoutAppLabel) : $documentTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="/assets/app.css?v=appearance-focus-20270102-1" rel="stylesheet">
    <link href="/assets/panel-product.css?v=workspace-certificate-layout-20261225-2" rel="stylesheet">
    <?php if ($layoutSupportInbox): ?>
        <link href="/support/inbox.css?v=red-support-20261211" rel="stylesheet">
    <?php endif; ?>
</head>
<body class="<?= $authUser !== null ? 'site-product-panel' : 'site-public-panel' ?><?= $layoutSupportInbox ? ' support-inbox-page' : '' ?>">
    <a class="site-skip-link" href="#sitecritter-app-main">Skip to main content</a>
    <?php
    $panelSignedIn = $authUser !== null;
    $panelNavigationPath = parse_url(($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if ($panelNavigationPath === '/websites') {
        parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $directoryQuery);
        if (($directoryQuery['view'] ?? null) === 'pages') {
            $panelNavigationPath = '/websites?view=pages';
        }
    }
    $panelNavCurrent = static function (string $href) use ($panelNavigationPath): string {
        if (!is_string($panelNavigationPath) || $panelNavigationPath === '') return '';
        $matches = $panelNavigationPath === $href
            || ($href !== '/admin' && str_starts_with($href, '/admin/') && str_starts_with($panelNavigationPath, $href . '/'));
        return $matches ? ' aria-current="page"' : '';
    };
    ?>
    <?php
    $panelIcon = static function (string $name): string {
        $paths = [
            'overview'=>'M3 3h5v5H3zM12 3h5v5h-5zM3 12h5v5H3zM12 12h5v5h-5z',
            'websites'=>'M3 4h14v12H3zM3 8h14M6 6h.01M8 6h.01',
            'pages'=>'M6 2h11v12H6zM3 5v12h11M9 6h5m-5 4h3',
            'domains'=>'M17 10a7 7 0 1 1-14 0 7 7 0 0 1 14 0ZM3 10h14M10 3c4 4 4 10 0 14-4-4-4-10 0-14Z',
            'email'=>'M3 5h14v10H3zM3 5l7 6 7-6',
            'people'=>'M12 6a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM3 17v-2a5 5 0 0 1 10 0v2M14 4a3 3 0 0 1 0 6M17 17v-2a5 5 0 0 0-2-4',
            'catalog'=>'m3 6 7-3 7 3v9l-7 3-7-3ZM3 6l7 3 7-3M10 9v9',
            'settings'=>'M4 5h12M4 10h12M4 15h12M7 3v4M13 8v4M8 13v4',
            'activity'=>'M2 10h4l2-6 4 12 2-6h4',
            'records'=>'M5 2h8l3 3v13H5zM13 2v4h3M8 10h5M8 14h5',
        ];
        return '<svg class="site-nav-icon" viewBox="0 0 20 20" fill="none" aria-hidden="true" focusable="false"><path d="' . self::escape($paths[$name] ?? $paths['overview']) . '" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/></svg>';
    };
    ?>
    <?php if ($panelSignedIn): ?><div class="site-panel-shell"><?php endif; ?>
    <nav class="navbar navbar-expand-lg site-header<?= $panelSignedIn ? ' site-sidebar' : '' ?>" aria-label="Main navigation">
        <div class="container">
            <?php $supportLayout = $app->auth()->inCustomerSupport(); ?>
            <a class="navbar-brand site-brand" href="<?= $supportLayout ? '/dashboard' : '/' ?>" aria-label="<?= self::escape($supportLayout ? 'Customer dashboard' : (($platformDisplayName ?? 'SiteCritter') . ' home')) ?>">
                <span class="site-brand-mark" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" focusable="false">
                        <path d="m8.5 7-5 5 5 5m7-10 5 5-5 5M13 6l-2 12" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </span>
                <span><?= self::escape($platformDisplayName ?? 'SiteCritter') ?></span>
            </a>
            <?php if ($panelSignedIn): ?>
                <details class="site-sidebar-menu" data-panel-menu>
                    <summary>Menu <span aria-hidden="true">⌄</span></summary>
                    <div class="site-sidebar-links">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <?php if ($supportLayout): ?>
                        <li class="nav-item"><a class="nav-link" href="/dashboard"<?= $panelNavCurrent('/dashboard') ?>><?= $panelIcon('overview') ?>Customer dashboard</a></li>
                    <?php else: ?>
                        <?php $fullAdminPanel = \App\Services\AdminSupportPolicy::fullPanel($app, $authUser); ?>
                        <?php if ($fullAdminPanel || $layoutIsAdmin): ?>
                            <li class="site-nav-heading" role="presentation">Customer operations</li>
                            <?php if ($fullAdminPanel): ?>
                                <li class="nav-item"><a class="nav-link" href="/admin"<?= $panelNavCurrent('/admin') ?>><?= $panelIcon('overview') ?>Admin</a></li>
                            <?php endif; ?>
                            <li class="nav-item"><a class="nav-link" href="/admin/customers"<?= $panelNavCurrent('/admin/customers') ?>><?= $panelIcon('people') ?>Customers</a></li>
                            <li class="nav-item"><a class="nav-link" href="/admin/services"<?= $panelNavCurrent('/admin/services') ?>><?= $panelIcon('websites') ?>Services</a></li>
                            <?php if (\App\Services\PlatformSuperAdmin::isDirectSession()): ?>
                                <li class="nav-item"><a class="nav-link" href="/admin/support"<?= $layoutSupportInbox ? ' aria-current="page"' : '' ?>><?= $panelIcon('email') ?>Support inbox</a></li>
                            <?php endif; ?>
                            <?php if ($fullAdminPanel): ?>
                                <li class="site-nav-heading" role="presentation">Catalog</li>
                                <li class="nav-item"><a class="nav-link" href="/admin/products"<?= $panelNavCurrent('/admin/products') ?>><?= $panelIcon('catalog') ?>Products</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/templates"<?= $panelNavCurrent('/admin/templates') ?>><?= $panelIcon('websites') ?>Templates</a></li>
                                <li class="site-nav-heading" role="presentation">Administration</li>
                                <li class="nav-item"><a class="nav-link" href="/admin/staff"<?= $panelNavCurrent('/admin/staff') ?>><?= $panelIcon('people') ?>Staff</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/jobs"<?= $panelNavCurrent('/admin/jobs') ?>><?= $panelIcon('activity') ?>Jobs</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/audit"<?= $panelNavCurrent('/admin/audit') ?>><?= $panelIcon('records') ?>Audit</a></li>
                                <li class="nav-item"><a class="nav-link" href="/admin/platform-settings"<?= $panelNavCurrent('/admin/platform-settings') ?>><?= $panelIcon('settings') ?>Platform settings</a></li>
                            <?php endif; ?>
                        <?php else: ?>
                            <?php $customerManagementNav = true; ?>
                            <li class="nav-item"><a class="nav-link" href="/dashboard"<?= $panelNavCurrent('/dashboard') ?>><?= $panelIcon('overview') ?>Dashboard</a></li>
                            <li class="nav-item"><a class="nav-link" href="/catalog"<?= $panelNavCurrent('/catalog') ?>><?= $panelIcon('catalog') ?>Plans</a></li>
                            <li class="nav-item"><a class="nav-link" href="/account"<?= $panelNavCurrent('/account') ?>><?= $panelIcon('people') ?>Account</a></li>
                        <?php endif; ?>
                    <?php endif; ?>
                </ul>
                <?php if (!empty($customerManagementNav)): ?>
                    <nav class="site-header site-customer-nav" aria-label="Customer management">
                        <p class="site-sidebar-label">Manage services</p>
                        <?php $websitesPath = PlatformSuperAdmin::isDirectSession() ? '/websites' : '/dashboard#websites'; ?>
                        <a class="nav-link" href="<?= $websitesPath ?>"<?= $panelNavCurrent($websitesPath) ?>><?= $panelIcon('websites') ?>Websites</a>
                        <?php if ($websitesPath === '/websites'): ?>
                            <a class="nav-link" href="/websites?view=pages"<?= $panelNavCurrent('/websites?view=pages') ?>><?= $panelIcon('pages') ?>Saved pages</a>
                        <?php endif; ?>
                        <a class="nav-link" href="/dashboard#domains"><?= $panelIcon('domains') ?>Domains</a>
                        <a class="nav-link" href="/dashboard#email"><?= $panelIcon('email') ?>Email</a>
                        <p class="site-sidebar-label">Billing</p>
                        <a class="nav-link" href="/dashboard#subscriptions"><?= $panelIcon('catalog') ?>Subscriptions</a>
                        <a class="nav-link" href="/dashboard#invoices"><?= $panelIcon('records') ?>Invoices</a>
                    </nav>
                <?php endif; ?>
            <?php endif; ?>
                <div class="d-flex align-items-center site-header-actions">
                    <div class="site-appearance" role="radiogroup" aria-label="Appearance" data-site-appearance-control hidden>
                        <span title="Light">
                            <input type="radio" name="site-appearance" value="light" aria-label="Light">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24">
                                <circle cx="12" cy="12" r="4"/>
                                <path d="M12 2v2m0 16v2M2 12h2m16 0h2M5 5l1.5 1.5m11 11L19 19M5 19l1.5-1.5m11-11L19 5"/>
                            </svg>
                        </span>
                        <span title="System · Follow your device">
                            <input type="radio" name="site-appearance" value="system" aria-label="System">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24">
                                <rect x="2.5" y="4" width="19" height="13" rx="2.5"/>
                                <path d="M12 17v3m-4 0h8"/>
                            </svg>
                        </span>
                        <span title="Dark">
                            <input type="radio" name="site-appearance" value="dark" aria-label="Dark">
                            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24">
                                <path d="M20.5 14.7A9 9 0 0 1 9.3 3.5a9 9 0 1 0 11.2 11.2Z"/>
                            </svg>
                        </span>
                    </div>
                    <?php if ($supportLayout): ?>
                        <span class="small site-account-name">Customer support: <?= self::escape($layoutUserName) ?></span>
                        <form method="post" action="/admin/customer-support/end" class="m-0">
                            <?= \App\Support\CsrfToken::input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">End support session</button>
                        </form>
                    <?php elseif ($authUser !== null): ?>
                        <span class="small site-account-name"><?= self::escape($layoutUserName) ?></span>
                        <form method="post" action="/logout" class="m-0">
                            <?= \App\Support\CsrfToken::input() ?>
                            <button type="submit" class="btn btn-outline-secondary btn-sm">Sign out</button>
                        </form>
                    <?php else: ?>
                        <?php $entryPlan = \App\Services\CatalogService::signupPlanId($signup_plan_id ?? null); $entryQuery = $entryPlan !== null ? '?plan=' . $entryPlan : ''; ?>
                        <a class="btn btn-outline-primary btn-sm" href="/login<?= self::escape($entryQuery) ?>">Sign in</a>
                        <a class="btn btn-primary btn-sm" href="/register<?= self::escape($entryQuery) ?>">Create account</a>
                    <?php endif; ?>
                </div>
            <?php if ($panelSignedIn): ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    </nav>

    <main class="py-4" id="sitecritter-app-main" tabindex="-1">
        <?php if ($panelSignedIn): ?>
            <div class="site-product-bar">
                <nav aria-label="Breadcrumbs">
                    <a href="<?= $supportLayout || !$layoutIsAdmin ? '/dashboard' : '/admin' ?>"><?= $supportLayout ? 'Customer workspace' : ($layoutIsAdmin ? 'Administration' : 'My workspace') ?></a>
                    <?php $location = trim(explode(' | ', $documentTitle, 2)[0]); ?>
                    <?php if ($location !== '' && $location !== ($platformDisplayName ?? $layoutAppLabel)): ?>
                        <span aria-hidden="true">/</span>
                        <span aria-current="page"><?= self::escape($location) ?></span>
                    <?php endif; ?>
                </nav>
                <?php if ($supportLayout): ?>
                    <span class="site-product-bar-caption">Customer support session</span>
                <?php elseif (!$layoutSupportInbox): ?>
                    <?php require __DIR__ . '/../../views/layouts/tool-finder.php'; ?>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        <div class="container">
            <?php
            $maintenance = $panelSignedIn
                ? \App\Services\PanelMaintenanceWindow::visible($app->config('panel_maintenance'), new \DateTimeImmutable()) : null;
            ?>
            <?php if ($maintenance !== null): ?>
                <aside class="alert alert-warning mb-3" aria-labelledby="panel-maintenance-heading">
                    <h2 class="h6 mb-1" id="panel-maintenance-heading"><?= $maintenance['phase'] === 'in_window' ? 'Scheduled maintenance window now' : 'Planned maintenance' ?></h2>
                    <p class="mb-1">
                        <time datetime="<?= self::escape($maintenance['start']->format('Y-m-d\TH:i:s\Z')) ?>"><?= self::escape($maintenance['start']->format('D, M j, Y H:i') . ' UTC') ?></time>
                        to <time datetime="<?= self::escape($maintenance['end']->format('Y-m-d\TH:i:s\Z')) ?>"><?= self::escape($maintenance['end']->format('D, M j, Y H:i') . ' UTC') ?></time>
                    </p>
                    <p class="mb-0">Some services may be unavailable during this window.</p>
                </aside>
            <?php endif; ?>
            <?php foreach ($flashes as $flash): ?>
                <?php
                [$noticeStyle, $noticeLabel, $noticeRole] = match ($flash['type']) {
                    'success' => ['success', 'Success', 'status'],
                    'warning' => ['warning', 'Attention', 'alert'],
                    'danger' => ['danger', 'Error', 'alert'],
                    default => ['info', 'Notice', 'status'],
                };
                ?>
                <div class="alert site-notice site-notice--<?= $noticeStyle ?>" role="<?= $noticeRole ?>">
                    <strong><?= $noticeLabel ?>:</strong> <?= self::escape($flash['message']) ?>
                </div>
            <?php endforeach; ?>
        </div>
        <?= $content ?>
    </main>
    <?php if ($panelSignedIn): ?></div><?php endif; ?>
</body>
</html>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function isAdmin(mixed $roles): bool
    {
        return is_array($roles) && in_array('admin', $roles, true);
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
