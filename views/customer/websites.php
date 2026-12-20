<?php
if (($template ?? null) === 'customer/websites' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$directory] = $scope('directory');
}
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
$hasPreview = false;
?>
<div class="container site-workspace site-directory py-3">
    <link rel="stylesheet" href="/assets/website-directory.css?v=20261219">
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
                <p>Manage your sites or pick up where you left off in Builder.</p>
            <?php endif; ?>
        </div>
        <?php if ($source === null): ?>
            <a class="btn btn-primary" href="/catalog?category=websites">
                <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 3v14M3 10h14"/></svg>
                Add website
            </a>
        <?php endif; ?>
    </header>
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
    <section aria-labelledby="website-results">
        <h2 id="website-results" tabindex="-1"<?= $search === '' ? ' class="visually-hidden-focusable"' : '' ?>><?= $search === '' ? $filters[$show] : 'Results for “' . e($search) . '”' ?></h2>
        <?php if ($search !== ''): ?><a href="<?= e($directoryUrl(['q' => ''])) ?>">Clear search</a><?php endif; ?>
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
            <nav aria-label="Website layout">
                <?php foreach (['cards' => 'Cards', 'list' => 'List'] as $key => $label): ?>
                    <a href="<?= e($directoryUrl(['layout' => $key] + ($directory['position'] ?? []))) ?>"<?= $layout === $key ? ' aria-current="true"' : '' ?>>
                        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                            <path d="<?= $key === 'cards' ? 'M2 2h6v6H2zM12 2h6v6h-6zM2 12h6v6H2zM12 12h6v6h-6z' : 'M2 4h2m3 0h11M2 10h2m3 0h11M2 16h2m3 0h11' ?>"/>
                        </svg>
                        <span><?= $label ?></span>
                    </a>
                <?php endforeach; ?>
            </nav>
        </div>
        <?php if ($directory['notice'] !== '' || !$sites): ?>
            <div class="directory-empty">
                <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="152" height="134" alt="">
                <?php if ($directory['notice'] !== ''): ?>
                    <p role="alert"><?= e($directory['notice']) ?></p>
                    <a class="btn btn-outline-secondary" href="<?= e($directoryUrl()) ?>">First page</a>
                <?php elseif ($search !== ''): ?>
                    <p>No websites match “<?= e($search) ?>”. Check the spelling or try a website number.</p>
                    <a class="btn btn-outline-secondary" href="#directory-search">Try another search</a>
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
                    $setup = in_array($status, ['Pending', 'Queued', 'Provisioning', 'Payment needed', 'Not public yet', 'Reactivating'], true);
                    $scene = $site['builder'] ? 'builder-red-v2' : ($setup ? 'workshop-red-v2' : 'account-doorway-v1');
                    $shortcut = $site['shortcut'];
                    $action = $directory['label'];
                    if ($tool === 'overview' && $site['builder']) {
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
                                    <span class="directory-state <?= $status === 'Active' ? 'is-active' : ($setup ? 'is-setup' : '') ?>"><?= e($status) ?></span>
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
                                <?php elseif ($layout === 'cards' && !$site['builder']): ?>
                                    <p><?= match ($status) {
                                        'Active' => 'Manage domains, backups and hosting settings.',
                                        'Payment needed' => 'Review the outstanding payment to continue setup.',
                                        'Pending', 'Queued', 'Provisioning', 'Not public yet', 'Reactivating' => 'Check setup progress in Overview.',
                                        default => 'Review the service status in Overview.',
                                    } ?></p>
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
        <dialog class="directory-dialog" aria-labelledby="directory-preview-title" aria-describedby="directory-preview-note">
            <div class="directory-preview-bar">
                <div>
                    <h2 id="directory-preview-title"></h2>
                    <p id="directory-preview-note">Saved homepage · Read-only preview</p>
                </div>
                <div class="directory-device" role="group" aria-label="Preview width">
                    <button type="button" data-width="1200" aria-pressed="true">Desktop</button>
                    <button type="button" data-width="390" aria-pressed="false">Phone</button>
                </div>
                <button type="button" class="btn btn-outline-secondary" data-close autofocus>Close</button>
            </div>
            <p role="status"></p>
            <div class="directory-stage" role="region" aria-label="Scroll saved homepage" tabindex="0"><div></div></div>
            <footer>
                <a target="_blank" rel="noopener noreferrer">Open in new tab</a>
                <a class="btn btn-primary">Edit homepage</a>
            </footer>
        </dialog>
    <?php endif; ?>
    <?php if ($source === null || $hasPreview): ?>
        <script defer src="/assets/website-directory.js?v=20261219"></script>
    <?php endif; ?>
</div>
