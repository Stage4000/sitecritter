<nav aria-label="<?= isset($directory['page_library']) ? 'Page layout' : 'Website layout' ?>">
    <?php foreach (['cards' => 'Cards', 'list' => 'List'] as $key => $label): ?>
        <a href="<?= e($directoryUrl(['layout' => $key] + ($directory['position'] ?? []))) ?>"<?= $layout === $key ? ' aria-current="true"' : '' ?>>
            <svg width="18" height="18" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                <path d="<?= $key === 'cards' ? 'M2 2h6v6H2zM12 2h6v6h-6zM2 12h6v6H2zM12 12h6v6h-6z' : 'M2 4h2m3 0h11M2 10h2m3 0h11M2 16h2m3 0h11' ?>"/>
            </svg>
            <span><?= $label ?></span>
        </a>
    <?php endforeach; ?>
</nav>
