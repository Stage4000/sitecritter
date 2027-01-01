<details class="inside-pages">
    <summary>
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round">
            <rect x="7" y="3" width="13" height="15" rx="2"/><path d="M4 7v12a2 2 0 0 0 2 2h10M10 8h7m-7 4h5"/>
        </svg>
        <span>Add an inside page</span>
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2">
            <path d="m5 8 5 5 5-5"/>
        </svg>
    </summary>
    <p>Choose an editable starting point. Replace the sample words and photos before publishing.</p>
    <?php foreach ([
        'Studio essentials' => \App\Services\BuilderInsidePages::STUDIO,
        'Customer guides' => \App\Services\BuilderInsidePages::CUSTOMER_GUIDES,
    ] as $insideGroup => $insideDesigns): ?>
        <p><strong><?= e($insideGroup) ?></strong></p>
        <div class="inside-pages-grid">
            <?php foreach ($insideDesigns as $insideKey => $insideDesign): ?>
                <?php $insideUrl = '/services/' . (int) $service['id'] . '/builder/pages/create?design=' . $insideKey; ?>
                <div class="inside-page-card">
                    <img alt="" loading="lazy" width="320" height="158" src="/assets/builder-demos/cover-<?= e($insideDesign['cover']) ?>.webp">
                    <div>
                        <strong><?= e($insideDesign['title']) ?></strong>
                        <p><?= e($insideDesign['description']) ?></p>
                        <div class="inside-page-actions">
                            <a href="<?= e($insideUrl) ?>#design" rel="noopener">Start <?= e($insideDesign['title']) ?></a>
                            <?php if (!$insideDrawer): ?>
                                <a href="<?= e($insideUrl) ?>&amp;design_preview=1" target="_blank" rel="noopener"
                                   aria-label="Preview <?= e($insideDesign['title']) ?> in a new tab">Preview ↗</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
</details>
