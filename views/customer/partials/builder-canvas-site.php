<?php
$siteDesignIdentity = (int) ($authUser['id'] ?? 0) . ':' . (int) ($service['customer_id'] ?? $authUser['customer_id'] ?? 0)
    . ':' . (int) $service['id'] . ':' . (int) ($website['id'] ?? 0);
foreach (['header' => 'Header & menu', 'footer' => 'Site footer', 'styles' => 'Site styles'] as $sitePart => $partTitle): ?>
<template data-site-design="<?= $sitePart ?>">
    <dialog class="site-design-editor site-<?= $sitePart ?>-editor shared-design" aria-labelledby="site-design-title" data-identity="<?= e($siteDesignIdentity) ?>">
        <div class="site-design-bar">
            <button type="button" class="studio-button" data-design-close aria-label="Back to page" title="Back to page" autofocus>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
            </button>
            <h2 id="site-design-title"><?= e($partTitle) ?></h2>
            <div role="group" aria-label="<?= ucfirst($sitePart) ?> preview size" class="site-design-sizes">
                <?php foreach ([
                    'fit' => ['Fit', 'M4 8V4h4m8 0h4v4M4 16v4h4m8 0h4v-4M4 12h16m-3-3 3 3-3 3M7 9l-3 3 3 3'],
                    '1200' => ['Desktop', 'M3 4h18v13H3zM12 17v3m-4 0h8'],
                    '768' => ['Tablet', 'M5 3h14v18H5zM11 18h2'],
                    '390' => ['Phone', 'M7 2h10v20H7zM11 19h2'],
                    '320' => ['Small phone', 'M8 4h8v16H8zM11 17h2'],
                ] as $size => [$device, $shape]): ?>
                    <button type="button" data-design-size="<?= $size ?>" aria-pressed="<?= $size === 'fit' ? 'true' : 'false' ?>"
                            aria-label="<?= $device ?>" title="<?= $device ?><?= $size === 'fit' ? '' : ' · ' . $size . ' px' ?>">
                        <svg width="19" height="19" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="<?= $shape ?>"/>
                        </svg>
                        <span><?= $device ?></span>
                        <small aria-hidden="true"><?= $size === 'fit' ? 'Fit' : $size ?></small>
                    </button>
                <?php endforeach; ?>
            </div>
            <?php if ($sitePart === 'styles'): ?>
                <div class="site-style-history" role="group" aria-label="Unsaved style changes">
                    <?php foreach (['undo' => 'Undo', 'redo' => 'Redo'] as $direction => $caption): ?>
                        <button type="button" data-style-step="<?= $direction ?>" aria-disabled="true"
                                title="<?= $caption ?> style change" aria-label="<?= $caption ?> style change">
                            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"
                                 stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M9 5 3 11l6 6M3 11h11a7 7 0 0 1 7 7v1"/>
                            </svg>
                        </button>
                    <?php endforeach; ?>
                    <span class="visually-hidden" data-style-step-status role="status"></span>
                </div>
            <?php endif; ?>
            <button type="button" class="studio-button studio-primary" data-design-save disabled>Save <span><?= $sitePart ?></span></button>
        </div>
        <div class="site-design-canvas">
            <div class="site-design-caption">
                <?php if ($sitePart === 'styles'): ?>
                    <span class="site-icon-pin" aria-hidden="true">
                        <img width="16" height="16" alt="" hidden>
                        <b></b>
                    </span>
                <?php endif; ?>
                <div class="design-page-controls" hidden>
                    <button type="button" data-design-page aria-haspopup="dialog" aria-label="Choose a page to preview">
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M5 3h9l5 5v13H5zM14 3v6h5M9 13h6m-6 4h4"/>
                        </svg>
                        <span data-design-page-name></span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <button type="button" data-design-previous aria-label="Preview previous page" title="Preview previous page">
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6"/></svg>
                    </button>
                    <button type="button" data-design-next aria-label="Preview next page" title="Preview next page">
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>
                    </button>
                </div>
                <span data-design-width></span>
                <?php if ($sitePart === 'styles'): ?><span data-style-example hidden>Sample page</span><?php endif; ?>
                <button type="button" data-design-compare aria-pressed="false" hidden>Show saved</button>
                <button type="button" data-design-expand aria-pressed="false" aria-label="Expand preview" title="Expand preview" hidden>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 10V4h6m4 0h6v6m0 4v6h-6m-4 0H4v-6"/>
                        <path d="M10 4v6H4m16 0h-6V4m0 16v-6h6M4 14h6v6"/>
                    </svg>
                </button>
                <span class="visually-hidden" role="status" data-design-page-status></span>
            </div>
            <div class="visual-preview" data-design-preview aria-label="<?= ucfirst($sitePart) ?> preview" aria-busy="true"></div>
            <span class="site-design-empty" role="status" data-design-empty hidden>No footer yet. Choose a layout to start.</span>
            <div class="site-design-loading">
                <span role="status" data-design-loading>Opening site <?= $sitePart ?>…</span>
                <?php if ($sitePart === 'styles'): ?>
                    <div class="palette-suggestion" data-palette-suggestion hidden>
                        <strong>Make the text easier to read</strong>
                        <div class="palette-pairs" aria-hidden="true">
                            <span> Aa </span>
                            <svg viewBox="0 0 20 20" width="20" height="20" stroke="currentColor" stroke-width="1.8" fill="none">
                                <path d="M2 10h16m-6-6 6 6-6 6"/>
                            </svg>
                            <span> Aa </span>
                        </div>
                        <p id="palette-suggested-colors"></p>
                        <button type="button" class="studio-primary" data-palette-apply aria-describedby="palette-suggested-colors">Fix colors</button>
                    </div>
                <?php endif; ?>
                <button type="button" data-design-retry class="studio-button" hidden>Try again</button>
                <button type="button" data-design-return class="studio-button" hidden>Back to this draft</button>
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
        <dialog class="design-page-browser" aria-labelledby="design-browser-title">
            <header>
                <h3 id="design-browser-title">Preview on a page</h3>
                <button type="button" data-design-page-close aria-label="Close page chooser">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
                </button>
            </header>
            <p>Try the design on a saved page. Your open draft stays here.</p>
            <label class="studio-field">
                <span class="visually-hidden">Find a page to preview</span>
                <input type="search" data-design-page-search placeholder="Search names or addresses" maxlength="255" autocomplete="off" spellcheck="false" autofocus>
            </label>
            <div data-design-page-list></div>
            <p data-design-page-total role="status"></p>
        </dialog>
    </dialog>
</template>
<?php endforeach; ?>
