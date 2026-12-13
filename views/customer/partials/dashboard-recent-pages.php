<?php if (empty($recentPages)) return; ?>
<link rel="stylesheet" href="/assets/dashboard-recent-pages.css">
<section class="dashboard-recent" aria-labelledby="dashboard-recent-heading">
    <h2 class="site-dashboard-kicker" id="dashboard-recent-heading">Recently updated pages</h2>
    <?php foreach ($recentPages as $index => $recentPage): ?>
        <?php
        $editorPath = '/services/' . $recentPage['service'] . '/builder/pages/' . $recentPage['page'];
        $recentLabel = 'dashboard-recent-' . $index;
        ?>
        <?php if ($index === 1): ?>
            <details>
                <summary>More recent pages (<?= count($recentPages) - 1 ?>)</summary>
        <?php endif; ?>
        <div class="dashboard-recent-row">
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
                <time datetime="<?= e($recentPage['updated']->format(DATE_ATOM)) ?>"><?= e($recentPage['updated']->format('M j, Y · H:i')) ?> UTC</time>
            </div>
            <div class="dashboard-recent-actions">
                <a class="btn <?= $index === 0 ? 'btn-primary' : 'btn-outline-secondary' ?>" href="<?= e($editorPath) ?>"
                   aria-labelledby="<?= $recentLabel ?>-edit <?= $recentLabel ?>-page <?= $recentLabel ?>-site">
                    <span id="<?= $recentLabel ?>-edit">Edit page</span>
                </a>
                <a class="btn btn-outline-secondary" href="<?= e($editorPath . '/preview') ?>"
                   aria-labelledby="<?= $recentLabel ?>-preview <?= $recentLabel ?>-page <?= $recentLabel ?>-site">
                    <span id="<?= $recentLabel ?>-preview">Preview</span>
                </a>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (count($recentPages) > 1): ?>
        </details>
    <?php endif; ?>
</section>
