<li>
    <a target="_blank" rel="noopener noreferrer" href="<?= e($builderPath) ?>/pages/<?= (int) $page['id'] . e($use['target']) ?>">
        <span class="photo-location">
            <span class="photo-address">Block <?= (int) $use['block'] ?> · <?= e($use['label']) ?></span>
            <?php if ($use['heading'] !== ''): ?><bdi><?= e($use['heading']) ?></bdi><?php endif; ?>
        </span>
        <span class="photo-description" data-kind="<?= e($use['description']) ?>"><?= e($filters[$use['description']]) ?></span>
        <span class="builder-word-edit">Review<span class="visually-hidden"> on <?= e($page['title']) ?> <bdi dir="ltr"><?= e($page['slug']) ?></bdi> (new tab)</span>
            <svg width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg>
        </span>
    </a>
</li>
