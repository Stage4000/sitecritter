<?php
if (($template ?? null) === 'customer/websites' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$directory] = $scope('directory');
}
$sites = $directory['sites'];
$search = $directory['query'];
$tool = $directory['tool'];
$path = $directory['source'] === null ? '/websites' : '/services/' . $directory['source'] . '/switch-website';
$filter = $tool === 'overview' ? [] : ['tool' => $tool];
$directoryUrl = static function (array $extra) use ($path, $filter): string {
    $params = http_build_query($filter + $extra, '', '&', PHP_QUERY_RFC3986);
    return $path . ($params !== '' ? '?' . $params : '') . '#website-results';
};
$searchParams = $search === '' ? [] : ['q' => $search];
?>
<div class="container site-workspace site-directory py-3">
    <link rel="stylesheet" href="/assets/website-directory.css">
    <a class="directory-back" href="/dashboard#websites">
        <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 10H3m6 6-6-6 6-6"/></svg>
        All services
    </a>
    <header>
        <div>
            <h1>Switch website</h1>
            <?php if ($tool !== 'overview'): ?>
                <p>Open the same tool on another website. Choose Overview for setup and service details.</p>
            <?php else: ?>
                <p>Choose a website to manage, or open its editor.</p>
            <?php endif; ?>
        </div>
        <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="160" height="142" alt="">
    </header>
    <form method="get" action="<?= e($path) ?>#website-results" role="search" aria-label="Find a website">
        <div class="directory-controls">
            <div>
                <label for="directory-search">Website name, primary domain or number</label>
                <input class="form-control" type="search" id="directory-search" name="q" maxlength="120" value="<?= e($search) ?>" placeholder="Search websites">
            </div>
            <div>
                <label for="directory-tool">Open in</label>
                <select class="form-select" name="tool" id="directory-tool">
                    <?php foreach ($directory['choices'] as $key => $label): ?>
                        <option value="<?= e($key) ?>"<?= $key === $tool ? ' selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>
    <section aria-labelledby="website-results">
        <div class="directory-toolbar">
            <h2 id="website-results" tabindex="-1"><?= $search === '' ? 'Your websites' : 'Search results' ?></h2>
            <?php if ($search !== ''): ?><a href="<?= e($directoryUrl([])) ?>">Clear search</a><?php endif; ?>
        </div>
        <?php if ($directory['notice'] !== ''): ?>
            <p role="alert"><?= e($directory['notice']) ?></p>
            <a class="btn btn-outline-secondary" href="<?= e($directoryUrl($searchParams)) ?>">First page</a>
        <?php elseif (!$sites): ?>
            <?php if ($search !== ''): ?>
                <p>No websites match “<?= e($search) ?>”. Check the spelling or search for the service number.</p>
                <a class="btn btn-outline-secondary" href="#directory-search">Try another search</a>
            <?php else: ?>
                <p>You don’t have any website services yet. Choose a hosting plan to get started.</p>
                <a class="btn btn-primary" href="/catalog">Compare plans</a>
            <?php endif; ?>
        <?php else: ?>
            <ul class="directory-list" role="list">
                <?php foreach ($sites as $site):
                    $base = '/services/' . $site['id'];
                    $current = $site['id'] === $directory['source'];
                    $shortcut = $site['shortcut'];
                    if ($tool === 'overview' && $site['builder']) {
                        $shortcut = '/builder';
                    }
                ?>
                    <li>
                        <article aria-labelledby="website-<?= $site['id'] ?>">
                            <div class="directory-icon" aria-hidden="true">
                                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65">
                                    <rect x="2" y="4" width="20" height="16" rx="2.5"/><path d="M2 9h20M5 6.5h1.5m1 0H9M6 13h8m-8 3h5"/>
                                </svg>
                            </div>
                            <div class="directory-site">
                                <div class="directory-meta">
                                    <span>Website #<?= $site['id'] ?></span>
                                    <span class="directory-state"><?= e($site['status']) ?></span>
                                    <?php if ($current): ?><strong>Current website</strong><?php endif; ?>
                                </div>
                                <h3 id="website-<?= $site['id'] ?>"><?= e($site['name']) ?></h3>
                                <?php if ($site['domain'] !== ''): ?><p><?= e($site['domain']) ?></p><?php endif; ?>
                                <?php if ($site['service'] !== $site['name']): ?><p>Service · <?= e($site['service']) ?></p><?php endif; ?>
                            </div>
                            <div class="directory-links">
                                <a class="btn btn-outline-secondary" href="<?= e($base) ?>">Overview<span class="visually-hidden"> · Website #<?= $site['id'] ?></span></a>
                                <?php if ($shortcut !== null): ?>
                                    <a class="btn btn-primary" href="<?= e($base . $shortcut) ?>"><?= $tool === 'overview' ? 'Edit website' : e($directory['label']) ?><span class="visually-hidden"> · Website #<?= $site['id'] ?></span></a>
                                <?php endif; ?>
                            </div>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($directory['older'] !== null || $directory['newer'] !== null): ?>
                <nav aria-label="Website results">
                    <?php if ($directory['newer'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl($searchParams + ['newer' => $directory['newer']])) ?>">Newer websites</a>
                    <?php endif; ?>
                    <?php if ($directory['older'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl($searchParams + ['older' => $directory['older']])) ?>">Older websites</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>
