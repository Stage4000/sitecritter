<?php
if (empty($recentPages)) return;
$canInspect = array_column($recentPages, 'revision') !== [];
?>
<link rel="stylesheet" href="/assets/dashboard-recent-pages.css?v=review-section-1">
<section class="dashboard-recent" aria-labelledby="dashboard-recent-heading">
    <h2 class="site-dashboard-kicker" id="dashboard-recent-heading">Recently updated pages</h2>
    <?php if ($canInspect): ?>
        <div class="dashboard-recent-board" hidden>
            <div class="dashboard-recent-header">
                <?php if (count($recentPages) > 1): ?>
                    <div class="dashboard-recent-picker" role="group" aria-label="Switch recent page">
                        <button type="button" data-move="-1" aria-label="Previous recent page">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m15 6-6 6 6 6"/></svg>
                        </button>
                        <label>
                            <span data-position aria-hidden="true"></span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m6 9 6 6 6-6"/></svg>
                            <select aria-label="Choose a recent page" autocomplete="off">
                                <?php foreach ($recentPages as $position => $item): ?>
                                    <option value="<?= $position ?>"><?= e(($position + 1) . '. ' . $item['title'] . ' · ' . $item['site'] . ' · ' . ($item['path'] ?? 'Page #' . $item['page'])) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="button" data-move="1" aria-label="Next recent page">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="m9 6 6 6-6 6"/></svg>
                        </button>
                    </div>
                    <span class="visually-hidden" role="status" data-selection></span>
                <?php endif; ?>
            </div>
            <div class="dashboard-recent-cover">
                <div class="dashboard-recent-chrome" aria-hidden="true">
                    <span></span><bdi dir="ltr"></bdi>
                </div>
                <div class="dashboard-recent-image"></div>
                <button type="button" class="dashboard-recent-expand" aria-haspopup="dialog" hidden>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M9 4H4v5m11-5h5v5m0 6v5h-5m-6 0H4v-5"/></svg>
                </button>
                <div class="dashboard-recent-state">
                    <span role="status"></span>
                    <button type="button" class="btn btn-outline-secondary" hidden>Refresh dashboard</button>
                </div>
            </div>
        </div>
    <?php endif; ?>
    <?php foreach ($recentPages as $index => $recentPage): ?>
        <?php
        $builderPath = '/services/' . $recentPage['service'] . '/builder';
        $editorPath = $builderPath . '/pages/' . $recentPage['page'];
        $pinned = isset($recentPage['revision'], $recentPage['path']);
        $recentLabel = 'dashboard-recent-' . $index;
        ?>
        <?php if ($index === 1): ?>
            <details>
                <summary>More recent pages (<?= count($recentPages) - 1 ?>)</summary>
        <?php endif; ?>
        <div class="dashboard-recent-row"<?php if ($pinned): ?>
             data-preview="<?= e($editorPath . '/preview?embedded=1&reviewed_revision=' . $recentPage['revision'] . '&preview_from=dashboard') ?>"
             data-path="<?= e($recentPage['path']) ?>"<?php endif; ?>>
            <?php if ($index === 0): ?>
                <svg class="dashboard-recent-art" viewBox="0 0 96 78" fill="none" aria-hidden="true" focusable="false">
                    <path d="M32 7h45l13 29-10 35H14L6 37Z" fill="currentColor" opacity=".12"/>
                    <rect x="7" y="18" width="62" height="43" rx="5" transform="rotate(-10 7 18)" fill="currentColor" opacity=".28"/>
                    <rect x="19" y="18" width="63" height="47" rx="5" fill="var(--dash-surface)" stroke="currentColor" stroke-width="2"/>
                    <path d="M20 29h61" stroke="currentColor" stroke-width="2"/>
                    <path d="M26 24h.1m5 0h.1m5 0h.1" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                    <path d="M27 37h18m-18 6h12m-12 6h17" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                    <rect x="26" y="54" width="10" height="4" rx="2" fill="currentColor"/>
                    <path d="M51 37h24v20H51z" fill="currentColor" opacity=".16"/>
                    <circle cx="69" cy="42" r="3" fill="currentColor"/>
                    <path d="M51 53l8-9 7 8 4-4 5 5v4H51Z" fill="currentColor"/>
                </svg>
            <?php endif; ?>
            <div class="dashboard-recent-copy">
                <h3 id="<?= $recentLabel ?>-page"><bdi><?= e($recentPage['title']) ?></bdi></h3>
                <p id="<?= $recentLabel ?>-site"><bdi><?= e($recentPage['site']) ?></bdi><?= $recentPage['home'] ? ' · Homepage' : '' ?></p>
                <div class="dashboard-recent-meta">
                    <?php if (isset($recentPage['version'])): ?>
                        <span><?= e($recentPage['version']->value) ?></span>
                    <?php endif; ?>
                    <time datetime="<?= e($recentPage['updated']->format(DATE_ATOM)) ?>"><?= e($recentPage['updated']->format('M j, Y · H:i')) ?> UTC</time>
                </div>
            </div>
            <div class="dashboard-recent-actions">
                <a class="btn <?= $index === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($editorPath . ($pinned ? '#design' : '')) ?>"
                   aria-labelledby="<?= $recentLabel ?>-edit <?= $recentLabel ?>-page <?= $recentLabel ?>-site">
                    <?php if ($canInspect): ?>
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M16 4 4 16l-1 5 5-1L20 8a2.83 2.83 0 0 0-4-4Zm-2 2 4 4"/></svg>
                    <?php endif; ?>
                    <span id="<?= $recentLabel ?>-edit">Edit page</span>
                </a>
                <a class="btn btn-outline-secondary" href="<?= e($editorPath . '/preview') ?>"
                   aria-labelledby="<?= $recentLabel ?>-preview <?= $recentLabel ?>-page <?= $recentLabel ?>-site">
                    <span id="<?= $recentLabel ?>-preview">Preview</span>
                </a>
            </div>
            <?php if ($canInspect): ?>
                <?php $showWording = $pinned && isset($recentPage['published']); ?>
                <div class="dashboard-recent-tools"<?= $showWording ? '' : ' hidden' ?>>
                    <?php if ($showWording): ?>
                        <a href="<?= e('/websites?' . http_build_query([
                            'view' => 'pages', 'from' => 'dashboard', 'version' => 'changed', 'site' => $recentPage['service'],
                            'compare' => $recentPage['page'], 'saved' => $recentPage['revision'], 'published' => $recentPage['published'],
                        ], '', '&', PHP_QUERY_RFC3986)) ?>" aria-labelledby="<?= $recentLabel ?>-compare <?= $recentLabel ?>-page <?= $recentLabel ?>-site">
                            <span id="<?= $recentLabel ?>-compare">Compare wording</span>
                        </a>
                    <?php endif; ?>
                    <a href="<?= e($builderPath) ?>">All pages</a>
                    <a href="<?= e($builderPath . '/releases') ?>">Review &amp; publish</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <?php if (count($recentPages) > 1): ?>
        </details>
    <?php endif; ?>
</section>

<?php if ($canInspect): ?>
    <?php $previewHomepage = false; require __DIR__ . '/saved-page-dialog.php'; ?>
    <script type="module" src="/assets/dashboard-recent-pages.js?v=review-painted-section-20261231"></script>
<?php endif; ?>
