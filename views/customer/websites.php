<?php
if (($template ?? null) === 'customer/websites' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$directory, $websiteGuide, $showDomainDates] = $scope('directory', 'websiteGuide', 'showDomainDates');
}
if (isset($directory['page_library'])) {
    require __DIR__ . '/partials/website-saved-pages.php';
    return;
}
$websiteUnavailable = isset($websiteGuide) && !$websiteGuide->hasWebsite();
$sites = $directory['sites'];
$search = $directory['query'];
$tool = $directory['tool'];
$source = $directory['source'];
$path = $source === null ? '/websites' : '/services/' . $source . '/switch-website';
$defaultLayout = $source === null ? 'cards' : 'list';
$layout = $directory['layout'] ?? $defaultLayout;
$show = $directory['show'] ?? 'all';
$fromTool = $directory['from_tool'];
$filters = ['all' => 'All websites', 'builder' => 'In Builder', 'setup' => 'In setup', 'attention' => 'Needs attention'];
$directoryUrl = static function (array $changes = []) use ($path, $tool, $search, $show, $layout, $defaultLayout, $fromTool): string {
    $values = $changes + ['tool' => $tool, 'q' => $search, 'show' => $show, 'layout' => $layout, 'from_tool' => $fromTool];
    $params = http_build_query(array_diff_assoc($values, ['tool' => 'overview', 'q' => '', 'show' => 'all', 'layout' => $defaultLayout, 'from_tool' => 'overview']), '', '&', PHP_QUERY_RFC3986);
    return $path . ($params !== '' ? '?' . $params : '') . '#website-results';
};
// A filtered or failed lookup still needs its controls and recovery links.
$emptyAccount = $websiteUnavailable && $source === null && $sites === [] && $show === 'all'
    && $search === '' && $tool === 'overview' && $directory['notice'] === '';
$hasPreview = false;
?>
<div class="container site-workspace site-directory py-3">
    <link rel="stylesheet" href="/assets/website-directory.css?v=wording-1">
    <a class="directory-back" href="<?= e($directory['back_url']) ?>">
        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 10H3m6 6-6-6 6-6"/></svg>
        <?= e($directory['back_label']) ?>
    </a>
    <header>
        <div>
            <h1><?= $source === null ? 'Your websites' : 'Switch website' ?></h1>
            <?php if ($tool !== 'overview'): ?>
                <p>Open <?= e($directory['label']) ?> on another website, or choose Overview for service details.</p>
            <?php elseif ($source !== null): ?>
                <p>Choose a website or pick a tool to open there.</p>
            <?php else: ?>
                <p>Manage the websites linked to this account.</p>
            <?php endif; ?>
        </div>
        <?php if ($source === null): ?>
            <nav class="directory-actions" aria-label="Website actions">
                <?php if (\App\Services\PlatformSuperAdmin::isDirectSession()): ?>
                    <a class="btn btn-outline-secondary" href="/websites?view=pages">
                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="7" y="3" width="14" height="15" rx="2"/><path d="M3 6v13a2 2 0 0 0 2 2h12M10 8h8m-8 4h5"/></svg>
                        Saved pages
                    </a>
                <?php endif; ?>
                <?php if (!empty($showDomainDates) && !$emptyAccount): ?>
                    <a class="btn btn-outline-secondary" href="/websites?view=domains">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>
                        Domain dates
                    </a>
                <?php endif; ?>
                <?php if ($websiteUnavailable): ?>
                    <a class="btn btn-outline-secondary" href="/catalog?category=websites">Website plans</a>
                <?php else: ?>
                    <a class="btn btn-primary" href="/catalog?category=websites">
                        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 3v14M3 10h14"/></svg>
                        Add website
                    </a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </header>
    <?php if (!$emptyAccount): ?>
    <form method="get" action="<?= e($path) ?>#website-results" role="search" aria-label="Find a website" id="directory-search-form">
        <?php if ($fromTool !== 'overview'): ?><input type="hidden" name="from_tool" value="<?= e($fromTool) ?>"><?php endif; ?>
        <?php if ($layout !== $defaultLayout): ?><input type="hidden" name="layout" value="<?= e($layout) ?>"><?php endif; ?>
        <?php if ($show !== 'all'): ?><input type="hidden" name="show" value="<?= e($show) ?>"><?php endif; ?>
        <div class="directory-controls">
            <div>
                <label for="directory-search">Find a website</label>
                <div class="directory-query">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" stroke="currentColor" stroke-width="2" fill="none"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <input class="form-control" type="search" id="directory-search" name="q" maxlength="120" value="<?= e($search) ?>" placeholder="Name, domain or #number">
                </div>
            </div>
            <div>
                <label for="directory-tool">Open in</label>
                <select class="form-select" name="tool" id="directory-tool">
                    <?php foreach ($directory['choices'] as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $key === $tool ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-outline-secondary">Search</button>
        </div>
    </form>
    <?php endif; ?>
    <section aria-labelledby="website-results">
        <h2 id="website-results" tabindex="-1"<?= $search === '' ? ' class="visually-hidden-focusable"' : '' ?>><?= $search === '' ? $filters[$show] : 'Results for “' . e($search) . '”' ?></h2>
        <?php if ($search !== ''): ?><a href="<?= e($directoryUrl(['q' => ''])) ?>">Clear search</a><?php endif; ?>
        <?php if (!$emptyAccount): ?>
        <div class="directory-toolbar">
            <?php if ($source === null): ?>
                <button type="button" class="btn btn-outline-secondary directory-toggle" aria-controls="directory-search-form directory-filters" aria-expanded="true" hidden>
                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M2 6h5m5 0h10M2 18h10m5 0h5"/><circle cx="9" cy="6" r="2.5"/><circle cx="15" cy="18" r="2.5"/></svg>
                    Find &amp; filter
                </button>
            <?php endif; ?>
            <nav aria-label="Filter websites" id="directory-filters">
                <?php foreach ($filters as $key => $label): ?>
                    <a href="<?= e($directoryUrl(['show' => $key])) ?>"<?= $show === $key ? ' aria-current="true"' : '' ?>><?= $label ?></a>
                <?php endforeach; ?>
            </nav>
            <?php require __DIR__ . '/partials/website-layout.php'; ?>
        </div>
        <?php endif; ?>
        <?php if ($directory['notice'] !== '' || !$sites): ?>
            <div class="directory-empty">
                <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="152" height="134" alt="">
                <?php if ($directory['notice'] !== ''): ?>
                    <p role="alert"><?= e($directory['notice']) ?></p>
                    <a class="btn btn-outline-secondary" href="<?= e($directoryUrl()) ?>">First page</a>
                <?php elseif ($search !== ''): ?>
                    <p>No websites match “<?= e($search) ?>”. Check the spelling or try a website number.</p>
                    <a class="btn btn-outline-secondary" href="#directory-search">Try another search</a>
                <?php elseif ($show === 'all' && $websiteUnavailable): ?>
                    <p>No websites are linked to this account. Expected to see a site here? Check the email address you used to sign in.</p>
                    <a class="btn btn-primary" href="/account">Review account</a>
                <?php elseif ($show === 'all'): ?>
                    <p>You don’t have any website services yet. Choose a hosting plan to get started.</p>
                    <a class="btn btn-primary" href="/catalog?category=websites">Compare website plans</a>
                <?php else: ?>
                    <p><?= match ($show) {
                        'builder' => 'No websites are ready to edit in Builder.',
                        'setup' => 'No websites are in setup.',
                        default => 'No websites need attention.',
                    } ?></p>
                <?php endif; ?>
                <?php if ($show !== 'all'): ?><a href="<?= e($directoryUrl(['show' => 'all', 'q' => ''])) ?>">Show all websites</a><?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="directory-list<?= $layout === 'cards' ? ' directory-cards' : ' directory-rows' ?>" role="list">
                <?php foreach ($sites as $site):
                    $id = (int) $site['id'];
                    $base = '/services/' . $id;
                    $current = $id === $source;
                    $activity = $directory['activity'][$id] ?? null;
                    $recent = $activity['recent'] ?? null;
                    $home = $activity['home'] ?? null;
                    $first = ($activity['count'] ?? null) === 0;
                    $status = $site['status'];
                    $state = $site['state'];
                    $setup = \App\Services\DashboardWebsiteFilter::bucket($state) === 'setup';
                    $step = match ($state) {
                        'awaiting_payment' => ['Review payment', '#website', 'Check the saved payment status before continuing.'],
                        'pending', 'queued', 'provisioning' => ['Check setup status', '#website', 'Keep your current nameservers while setup is pending.'],
                        'runtime_ready' => ['Review launch checks', '#site-health', 'Hosting is prepared. Public access still needs verification.'],
                        'failed', 'provisioning_failed', 'activation_failed' => ['Review setup', '#website', 'Setup could not finish. Check the support steps before placing another order.'],
                        'reactivating', 'suspended', 'suspending', 'on_hold' => ['Review hold', '#service-hold', 'Check the hold before changing settings or sharing this address.'],
                        default => null,
                    };
                    $scene = $site['builder'] ? 'builder-red-v2' : ($setup ? 'workshop-red-v2' : 'account-doorway-v1');
                    $shortcut = $site['shortcut'];
                    $action = $directory['label'];
                    if ($tool === 'overview' && $step !== null) {
                        [$action, $shortcut] = $step;
                    } elseif ($tool === 'connect-domain' && $step !== null && $state !== 'runtime_ready') {
                        $action = 'Review domain setup';
                    } elseif ($tool === 'overview' && $site['builder']) {
                        $shortcut = '/builder';
                        $action = 'Edit website';
                        if ($recent !== null) {
                            $shortcut = '/builder/pages/' . $recent['id'] . '#design';
                            $action = 'Continue editing';
                        } elseif ($first) {
                            $shortcut = '/builder/pages/create#design';
                            $action = 'Create first page';
                        }
                    }
                ?>
                    <li>
                        <article aria-labelledby="website-<?= $id ?>">
                            <?php if ($layout === 'cards'): ?>
                                <div class="directory-cover">
                                    <div class="directory-address">
                                        <svg width="32" height="10" viewBox="0 0 32 10" aria-hidden="true" fill="currentColor"><circle cx="4" cy="5" r="3"/><circle cx="15" cy="5" r="3"/><circle cx="26" cy="5" r="3"/></svg>
                                        <span><?= e($site['domain'] !== '' ? $site['domain'] : 'Website #' . $id) ?></span>
                                    </div>
                                    <div class="directory-image" aria-hidden="true">
                                        <img loading="lazy" src="/assets/scenes/sitecritter-<?= $scene ?>-512.webp" width="220" height="184" alt="">
                                    </div>
                                    <?php if ($home !== null):
                                        $hasPreview = true;
                                        $editor = $base . '/builder/pages/' . $home['id'];
                                        $url = $editor . '/preview?embedded=1&reviewed_revision=' . $home['revision'] . '&preview_from=websites';
                                    ?>
                                        <a class="directory-preview" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer">
                                            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/></svg>
                                            Saved homepage<span class="visually-hidden"> · Website #<?= $id ?> · Opens in new tab</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            <?php else: ?>
                                <div class="directory-icon" aria-hidden="true">
                                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                        <rect x="2" y="4" width="20" height="16" rx="2.5"/><path d="M2 9h20M5 6.5h1.5m1 0H9M6 13h8m-8 3h5"/>
                                    </svg>
                                </div>
                            <?php endif; ?>
                            <div class="directory-site">
                                <div class="directory-meta">
                                    <span class="directory-state <?= $state === 'active' ? 'is-active' : ($setup ? 'is-setup' : '') ?>"><?= e($status) ?></span>
                                    <span>Website #<?= $id ?></span>
                                    <?php if ($current): ?><strong>Current website</strong><?php endif; ?>
                                </div>
                                <h3 id="website-<?= $id ?>"><?= e($site['name']) ?></h3>
                                <?php if ($layout === 'list' && $site['domain'] !== ''): ?><p><?= e($site['domain']) ?></p><?php endif; ?>
                                <?php if ($site['service'] !== $site['name']): ?><p>Service · <?= e($site['service']) ?></p><?php endif; ?>
                                <?php if ($tool !== 'overview' && $shortcut === null): ?>
                                    <p><?= e($action) ?> is unavailable for this website. Check Overview for details.</p>
                                <?php elseif ($first): ?>
                                    <p>Choose a design to start your homepage.</p>
                                <?php elseif ($recent !== null): ?>
                                    <p class="directory-recent">Last edited · <bdi><?= e($recent['title']) ?></bdi><?php if ($recent['updated'] !== null): ?>
                                        · <time datetime="<?= e($recent['updated']->format(DATE_ATOM)) ?>"><?= e($recent['updated']->format('M j, Y')) ?></time>
                                    <?php endif; ?></p>
                                <?php elseif ($step !== null && $tool === 'overview'): ?>
                                    <p><?= e($step[2]) ?></p>
                                <?php elseif ($layout === 'cards' && !$site['builder']): ?>
                                    <p><?= $state === 'active' ? 'Manage domains, backups and hosting settings.' : 'Review the service status in Overview.' ?></p>
                                <?php endif; ?>
                                <?php if ($activity !== null && !$first): ?>
                                    <a class="directory-pages" href="<?= e($base) ?>/builder#builder-pages"><?= $activity['count'] ?> <?= $activity['count'] === 1 ? 'page' : 'pages' ?> in Builder<span class="visually-hidden"> · Website #<?= $id ?></span></a>
                                <?php endif; ?>
                            </div>
                            <div class="directory-links">
                                <a class="btn btn-outline-secondary" href="<?= e($base) ?>">Overview<span class="visually-hidden"> · Website #<?= $id ?></span></a>
                                <?php if ($shortcut !== null): ?>
                                    <a class="btn btn-primary" href="<?= e($base . $shortcut) ?>"><?= e($action) ?><span class="visually-hidden"> · Website #<?= $id ?></span></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($directory['older'] !== null || $directory['newer'] !== null): ?>
                <nav class="directory-pager" aria-label="Website results">
                    <?php if ($directory['newer'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl(['newer' => $directory['newer']])) ?>">Newer websites</a>
                    <?php endif; ?>
                    <?php if ($directory['older'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl(['older' => $directory['older']])) ?>">Older websites</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php if ($hasPreview): ?>
        <?php $previewHomepage = true; require __DIR__ . '/partials/saved-page-dialog.php'; ?>
    <?php endif; ?>
    <?php if (!$emptyAccount && ($source === null || $hasPreview)): ?>
        <script type="module" src="/assets/website-directory.js?v=review-painted-section-20261231"></script>
    <?php endif; ?>
</div>
