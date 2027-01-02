<?php

use App\Services\WebsitePageLibrary;
use App\View\BuilderPageVersion;

$library = $directory['page_library'];
$search = $directory['query'];
$version = $library['version'];
$site = $library['site'];
$layout = $directory['layout'];
$filtered = $search !== '' || $version !== 'all';
$heading = $search !== '' ? 'Results for “' . $search . '”' : ($version === 'all' ? 'All pages' : WebsitePageLibrary::VERSIONS[$version]);
if ($search !== '' && $version !== 'all') {
    $heading .= ' · ' . WebsitePageLibrary::VERSIONS[$version];
}
if ($site !== null) {
    $heading .= ' · Website #' . $site;
}
$directoryUrl = static function (array $changes = [], bool $focusResults = true) use ($search, $version, $site, $layout): string {
    $params = $changes + ['layout' => $layout, 'site' => $site, 'q' => $search, 'version' => $version];
    $params = array_diff_assoc($params, ['layout' => 'cards', 'site' => null, 'q' => '', 'version' => 'all']);
    return '/websites?' . http_build_query(['view' => 'pages'] + $params, '', '&', PHP_QUERY_RFC3986) . ($focusResults ? '#website-results' : '');
};
if (array_key_exists('comparison', $library)) {
    require __DIR__ . '/website-page-comparison.php';
    return;
}
?>
<div class="container site-workspace site-directory directory-library py-3">
    <link rel="stylesheet" href="/assets/website-directory.css?v=wording-1">
    <div class="library-intro">
        <a class="directory-back" href="/websites">
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 10H3m6 6-6-6 6-6"/></svg>
            Your websites
        </a>
        <details class="library-guide">
            <summary>Version guide</summary>
            <p><strong>Draft only</strong> means the page hasn’t been published or has been withdrawn. <strong>Unpublished edits</strong> means a different version is published.</p>
            <p><strong>Published revision</strong> means the saved page matches the published version. Use Publish review to check the whole site before publishing.</p>
        </details>
    </div>
    <header>
        <div>
            <h1>Saved pages</h1>
            <?php if ($site === null): ?><p>Search across your Builder websites.</p><?php endif; ?>
        </div>
        <?php if ($site !== null && isset($library['pages'][0])): ?>
            <a class="btn btn-outline-secondary" href="/services/<?= $library['pages'][0]['service'] ?>/builder/pages/create#design">
                <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 3v14M3 10h14"/></svg>
                Create page<span class="visually-hidden"> · <?= e($library['pages'][0]['site']) ?> #<?= $site ?></span>
            </a>
        <?php endif; ?>
    </header>
    <form method="get" action="/websites#website-results" role="search" aria-label="Find a saved page">
        <input type="hidden" name="view" value="pages">
        <?php if ($layout === 'list'): ?><input type="hidden" name="layout" value="list"><?php endif; ?>
        <?php if ($site !== null): ?>
            <input type="hidden" name="site" value="<?= $site ?>">
            <div class="library-scope">
                <strong><?= isset($library['pages'][0]) ? e($library['pages'][0]['site']) : 'Website' ?> #<?= $site ?></strong>
                <a href="<?= e($directoryUrl(['site' => null])) ?>">Search all websites</a>
            </div>
        <?php endif; ?>
        <div class="directory-controls">
            <div>
                <div class="library-query-label">
                    <label for="directory-search">Find a page</label>
                    <span id="library-search-hint">Title, path, site or domain</span>
                </div>
                <div class="directory-query">
                    <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" stroke="currentColor" stroke-width="2" fill="none"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <input class="form-control" type="search" id="directory-search" name="q" maxlength="120" value="<?= e($search) ?>" aria-describedby="library-search-hint">
                </div>
            </div>
            <div>
                <label for="library-version">Page version</label>
                <div class="library-choice">
                    <select class="form-select" name="version" id="library-version">
                        <?php foreach (WebsitePageLibrary::VERSIONS as $key => $label): ?>
                            <option value="<?= e($key) ?>"<?= $key === $version ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php foreach (WebsitePageLibrary::VERSIONS as $key => $label): ?>
                        <span class="form-select" data-version="<?= e($key) ?>" aria-hidden="true"><?= e($label) ?></span>
                    <?php endforeach; ?>
                </div>
            </div>
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
    </form>
    <section aria-labelledby="website-results">
        <div class="directory-toolbar library-results">
            <div>
                <h2 id="website-results" tabindex="-1"><?= e($heading) ?></h2>
                <?php if ($filtered): ?>
                    <a href="<?= e($directoryUrl(['site' => null, 'version' => 'all', 'q' => ''])) ?>">Clear filters</a>
                <?php elseif ($site === null && $library['pages']): ?>
                    <span>Newest saves first</span>
                <?php endif; ?>
            </div>
            <?php require __DIR__ . '/website-layout.php'; ?>
        </div>
        <?php if (!$library['pages']): ?>
            <div class="directory-empty">
                <img src="/assets/scenes/sitecritter-guide-red-v2-512.webp" width="152" height="134" alt="">
                <?php if ($directory['notice'] !== ''): ?>
                    <p role="alert"><?= e($directory['notice']) ?></p>
                    <a class="btn btn-outline-secondary" href="<?= e($directoryUrl()) ?>">Reload first page</a>
                <?php elseif ($filtered): ?>
                    <p>No saved pages match. Try a different title or change the page version.</p>
                    <?php if ($search !== '' && $version !== 'all'): ?>
                        <a href="<?= e($directoryUrl(['version' => 'all'])) ?>">Search all versions</a>
                    <?php endif; ?>
                    <?php if ($site !== null): ?>
                        <a class="btn btn-primary" href="<?= e($directoryUrl(['q' => '', 'version' => 'all'])) ?>">Show all pages for website #<?= $site ?></a>
                    <?php endif; ?>
                    <a class="btn btn-outline-secondary" href="#directory-search">Try another search</a>
                <?php elseif ($site !== null): ?>
                    <p>There are no saved pages to show for this website.</p>
                    <a class="btn btn-primary" href="/websites">Choose a website</a>
                <?php else: ?>
                    <p>Pages you save on active Builder sites will appear here.</p>
                    <a class="btn btn-primary" href="/websites">Choose a website</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <ul class="directory-list <?= $layout === 'cards' ? 'directory-cards' : 'directory-rows' ?>" role="list">
                <?php foreach ($library['pages'] as $saved):
                    $id = $saved['id'];
                    $service = $saved['service'];
                    $builder = '/services/' . $service . '/builder';
                    $editor = $builder . '/pages/' . $id;
                    $url = $editor . '/preview?embedded=1&reviewed_revision=' . $saved['revision'] . '&preview_from=pages';
                    $title = $saved['title'] . ' · ' . $saved['site'] . ' #' . $service;
                    $state = match ($saved['version']) {
                        BuilderPageVersion::Published => 'is-active',
                        BuilderPageVersion::Draft => 'is-setup',
                        default => '',
                    };
                ?>
                    <li>
                        <article aria-labelledby="saved-page-<?= $id ?> saved-site-<?= $id ?>">
                            <div class="directory-cover">
                                <?php if ($layout === 'cards'): ?>
                                    <div class="directory-image">
                                        <img src="/assets/scenes/sitecritter-builder-red-v2-512.webp" alt="" loading="lazy">
                                    </div>
                                <?php endif; ?>
                                <a class="directory-preview" href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" data-preview-title="<?= e($title) ?>">
                                    <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 4H4v5m11-5h5v5M4 15v5h5m11-5v5h-5"/></svg>
                                    Preview<span class="visually-hidden"> · <?= e($title) ?> · Opens in new tab</span>
                                </a>
                            </div>
                            <div class="directory-site">
                                <div class="directory-meta">
                                    <span class="directory-state <?= $state ?>"><?= e($saved['version']->value) ?></span>
                                    <?php if ($saved['saved'] !== null): ?>
                                        <time datetime="<?= e($saved['saved']->format(DATE_ATOM)) ?>"><?= e($saved['saved']->format('M j, Y')) ?></time>
                                    <?php endif; ?>
                                </div>
                                <h3 id="saved-page-<?= $id ?>" tabindex="-1"><bdi><?= e($saved['title']) ?></bdi></h3>
                                <p dir="ltr"><?php if ($saved['home']): ?><span class="visually-hidden">Homepage · </span><?php endif; ?><?= e($saved['domain'] . $saved['path']) ?></p>
                                <div class="library-website">
                                    <span id="saved-site-<?= $id ?>"><bdi><?= e($saved['site']) ?></bdi> #<?= $service ?></span>
                                    <?php if ($site === null): ?>
                                        <a href="<?= e($directoryUrl(['site' => $service], focusResults: false)) ?>">Only this site<span class="visually-hidden"> · <?= e($saved['site']) ?> #<?= $service ?></span></a>
                                    <?php endif; ?>
                                </div>
                                <?php if ($library['can_compare'] && $saved['version'] === BuilderPageVersion::Changed):
                                    $compare = $directoryUrl($directory['position'] + [
                                        'compare' => $id, 'saved' => $saved['revision'], 'published' => $saved['published'],
                                    ], focusResults: false);
                                ?>
                                    <a class="library-compare" href="<?= e($compare) ?>">
                                        <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                                            <path d="M3 7h17m-5-5 5 5-5 5M21 17H4m5-5-5 5 5 5"/>
                                        </svg>
                                        Compare wording<span class="visually-hidden"> · <?= e($title) ?></span>
                                    </a>
                                <?php endif; ?>
                            </div>
                            <div class="directory-links">
                                <a class="btn btn-outline-secondary" href="<?= e($builder) ?>/releases">Publish review<span class="visually-hidden"> · <?= e($saved['site']) ?> #<?= $service ?></span></a>
                                <a class="btn btn-primary" href="<?= e($editor) ?>#design">Edit page<span class="visually-hidden"> · <?= e($title) ?></span></a>
                            </div>
                        </article>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($directory['older'] !== null || $directory['newer'] !== null): ?>
                <nav class="directory-pager" aria-label="Saved page results">
                    <?php if ($directory['newer'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl(['newer' => $directory['newer']])) ?>">Newer pages</a>
                    <?php endif; ?>
                    <?php if ($directory['older'] !== null): ?>
                        <a class="btn btn-outline-secondary" href="<?= e($directoryUrl(['older' => $directory['older']])) ?>">Older pages</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </section>
    <?php if ($library['pages']): ?>
        <?php $previewHomepage = false; require __DIR__ . '/saved-page-dialog.php'; ?>
        <script type="module" src="/assets/website-directory.js?v=photo-compare-composed-20270101"></script>
    <?php endif; ?>
</div>
