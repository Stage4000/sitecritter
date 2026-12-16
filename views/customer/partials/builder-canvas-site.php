<?php
$siteDesignIdentity = (int) ($authUser['id'] ?? 0) . ':' . (int) ($service['customer_id'] ?? $authUser['customer_id'] ?? 0)
    . ':' . (int) $service['id'] . ':' . (int) ($website['id'] ?? 0);
foreach (['header' => 'Header & menu', 'footer' => 'Site footer', 'styles' => 'Site styles'] as $sitePart => $partTitle): ?>
<template data-site-design="<?= $sitePart ?>">
    <dialog class="site-design-editor site-<?= $sitePart ?>-editor" aria-labelledby="site-design-title" data-identity="<?= e($siteDesignIdentity) ?>">
        <div class="site-design-bar">
            <button type="button" class="studio-button" data-design-close aria-label="Back to page" title="Back to page" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <h2 id="site-design-title"><?= e($partTitle) ?></h2>
            <div role="group" aria-label="<?= ucfirst($sitePart) ?> preview size" class="site-design-sizes">
                <button type="button" data-design-size="fit" aria-pressed="true">Fit</button>
                <button type="button" data-design-size="1200" aria-pressed="false">Desktop</button>
                <button type="button" data-design-size="390" aria-pressed="false">Phone</button>
            </div>
            <button type="button" class="studio-button studio-primary" data-design-save disabled>Save <?= $sitePart ?></button>
        </div>
        <div class="site-design-canvas">
            <div class="site-design-caption">
                <span data-design-width></span>
                <?php if ($sitePart === 'styles'): ?><span data-style-example hidden>Sample page</span><?php endif; ?>
                <button type="button" data-design-compare aria-pressed="false" hidden>Show saved</button>
            </div>
            <div class="visual-preview" data-design-preview aria-label="<?= ucfirst($sitePart) ?> preview" aria-busy="true"></div>
            <span class="site-design-empty" role="status" data-design-empty hidden>No footer yet. Choose a layout to start.</span>
            <div class="site-design-loading">
                <span role="status" data-design-loading>Opening site <?= $sitePart ?>…</span>
                <button type="button" data-design-retry class="studio-button" hidden>Try again</button>
            </div>
        </div>
        <aside class="site-design-controls" aria-label="Site <?= $sitePart ?> settings">
            <div class="site-design-message">
                <p role="status" data-design-message>Changes apply to all pages after publishing.</p>
                <div data-design-confirm hidden>
                    <button type="button" class="studio-button" data-design-keep>Keep editing</button>
                    <button type="button" class="studio-button" data-design-discard>Discard changes</button>
                </div>
                <div data-design-conflict hidden>
                    <button type="button" class="studio-button" data-design-reload>Load saved <?= $sitePart ?></button>
                </div>
            </div>
            <fieldset disabled>
                <legend class="visually-hidden">Shared website <?= $sitePart ?></legend>
                <?php if ($sitePart === 'header'): ?>
                    <?php require __DIR__ . '/builder-canvas-header.php'; ?>
                <?php elseif ($sitePart === 'styles'): ?>
                    <?php require __DIR__ . '/builder-canvas-styles.php'; ?>
                <?php else: ?>
                    <?php require __DIR__ . '/builder-canvas-footer.php'; ?>
                <?php endif; ?>
            </fieldset>
        </aside>
    </dialog>
</template>
<?php endforeach; ?>
