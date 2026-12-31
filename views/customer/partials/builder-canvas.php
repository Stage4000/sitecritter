<?php
$canvasHasHistory = $sectionLibraryAllowed && $mode === 'edit' && ($access_policy ?? null) === null
    && (int) ($page['current_revision_id'] ?? 0) > 0;
?>
<template data-canvas-dialog data-header-active="<?= !empty($website['theme']['site_header']) ? 'true' : 'false' ?>"
          data-footer-active="<?= !empty($website['theme']['site_footer']) ? 'true' : 'false' ?>">
    <link rel="stylesheet" href="/assets/builder-canvas-page.css?v=7">
    <link rel="stylesheet" href="/assets/builder-share-card.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-find.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-organize.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-layers.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-starters.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-site.css?v=inside-pages-organize-20261230">
    <link rel="stylesheet" href="/assets/builder-inside-pages.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-styles.css?v=3">
    <?php if ($canvasHasHistory): ?>
        <link rel="stylesheet" href="/assets/builder-canvas-history.css?v=1">
    <?php endif; ?>
    <link rel="stylesheet" href="/assets/builder-canvas-library.css?v=4">
    <link rel="stylesheet" href="/assets/builder-canvas-selection-list.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-try.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-place.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-workflow.css?v=5">
    <link rel="stylesheet" href="/assets/builder-canvas-layouts.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-photos.css?v=photo-contact-checked-20261231">
    <link rel="stylesheet" href="/assets/builder-canvas-media.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-items.css?v=3">
    <link rel="stylesheet" href="/assets/builder-canvas-gallery.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-design.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-style-match.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-contact.css?v=photo-contact-checked-20261231">
    <link rel="stylesheet" href="/assets/builder-canvas-links.css?v=3">
    <link rel="stylesheet" href="/assets/builder-canvas-format.css?v=1">
    <link rel="stylesheet" href="/assets/builder-canvas-dock.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-setting-index.css?v=3">
    <link rel="stylesheet" href="/assets/builder-canvas-locate.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-release.css?v=5">
    <link rel="stylesheet" href="/assets/builder-canvas-button-links.css?v=3">
    <link rel="stylesheet" href="/assets/builder-canvas-samples.css?v=2">
    <link rel="stylesheet" href="/assets/builder-canvas-image-review.css?v=photo-contact-checked-20261231">
    <link rel="stylesheet" href="/assets/builder-canvas-finder.css?v=2">
    <link rel="stylesheet" href="/assets/builder-website-preview.css?v=5">
    <link rel="stylesheet" href="/assets/builder-layout-comparison.css?v=1">
    <?php if ($canvasHasHistory): ?>
        <link rel="stylesheet" href="/assets/builder-canvas-history-text.css?v=1">
    <?php endif; ?>
    <template data-page-destinations>
        <?php foreach (($page_destinations ?? []) as $destinationPath => $destinationLabel): ?>
            <option value="<?= e($destinationPath) ?>"><?= e($destinationLabel) ?> · <?= e($destinationPath) ?></option>
        <?php endforeach; ?>
    </template>
    <dialog class="block-studio visual-editor" aria-labelledby="visual-editor-title" aria-describedby="visual-notice">
        <header class="visual-header">
            <div class="visual-top">
                <div class="visual-identity">
                    <button type="button" data-canvas-done aria-label="Back to page editor" title="Back to page editor"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M19 12H5m6 6-6-6 6-6"/></svg></button>
                    <div>
                        <h2 id="visual-editor-title" class="visually-hidden">Visual editor</h2>
                        <strong data-canvas-page></strong>
                        <span data-canvas-save-state role="status"></span>
                    </div>
                    <?php require __DIR__ . '/builder-canvas-finder.php'; ?>
                </div>
                <div class="visual-devices" role="group" aria-label="Canvas width">
                    <button type="button" data-device="fit" aria-pressed="true" aria-label="Fit" title="Fit available width"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 4H4v4m12-4h4v4M4 16v4h4m8 0h4v-4M4 12h16m-3-3 3 3-3 3M7 9l-3 3 3 3"/></svg><span>Fit</span></button>
                    <button type="button" data-device="1200" aria-pressed="false" aria-label="Desktop" title="Desktop · 1200 px"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 4h16a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Zm8 13v3m-4 0h8"/></svg><span>Desktop</span></button>
                    <button type="button" data-device="768" aria-pressed="false" aria-label="Tablet" title="Tablet · 768 px"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18H5zM11 18h2"/></svg><span>Tablet</span></button>
                    <button type="button" data-device="390" aria-pressed="false" aria-label="Phone" title="Phone · 390 px"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 2.5h8a2 2 0 0 1 2 2v15a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2v-15a2 2 0 0 1 2-2ZM11 18h2"/></svg><span>Phone</span></button>
                </div>
                <div class="visual-finish">
                    <button type="button" data-canvas-undo aria-label="Undo block change" title="Undo block change" disabled><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 4 3 10l6 6M3 10h11c4 0 6 2 6 6v3"/></svg></button>
                    <button type="button" data-canvas-redo aria-label="Redo block change" title="Redo block change" disabled><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4l6 6-6 6m6-6H10c-4 0-6 2-6 6v3"/></svg></button>
                    <button type="button" data-canvas-review aria-haspopup="dialog" aria-label="Preview page" title="Preview page" disabled><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12S5 5 12 5s10 7 10 7-3 7-10 7S2 12 2 12Zm7 0a3 3 0 1 0 6 0 3 3 0 1 0-6 0"/></svg><span>Preview</span></button>
                    <button type="button" class="studio-primary" data-canvas-save>
                        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M4 3h12l5 5v13H3V3h1Zm3 0v6h9V3m-9 18v-8h10v8"/></svg>
                    </button>
                    <button type="button" data-canvas-publish aria-label="Review before publishing" title="Review before publishing" aria-haspopup="dialog">
                        <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 16V3m-5 5 5-5 5 5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/></svg>
                        <span>Publish</span>
                    </button>
                </div>
            </div>
            <div data-canvas-save-issue hidden>
                <span role="alert" data-canvas-save-message></span>
                <button type="button" data-canvas-review-save>Review in page editor</button>
                <button type="button" data-canvas-copy-local aria-haspopup="dialog" hidden>Copy local text</button>
                <template data-local-text-template>
                    <dialog class="canvas-local-text" aria-labelledby="local-text-title" aria-describedby="local-text-description">
                        <header>
                            <h2 id="local-text-title" class="h5 mb-0">Text from this tab</h2>
                            <button type="button" class="btn btn-outline-secondary" data-text-close>Close</button>
                        </header>
                        <p id="local-text-description">Keep this tab open. Copy a passage, then choose Review in page editor to compare versions. Links, photos and layout stay here.</p>
                        <div data-text-fields>
                            <div class="local-text-pickers">
                                <label>Block<select class="form-select" data-text-section></select></label>
                                <label>Passage<select class="form-select" data-text-passage></select></label>
                            </div>
                            <label>Your text<textarea class="form-control" readonly dir="auto" rows="4" spellcheck="false"></textarea></label>
                            <div class="local-text-actions">
                                <button type="button" class="btn" data-text-copy>
                                    <svg width="18" height="18" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><rect x="8" y="8" width="13" height="13" rx="2"/><path d="M5 16H4a1 1 0 0 1-1-1V5a2 2 0 0 1 2-2h10a1 1 0 0 1 1 1v1"/></svg>
                                    Copy text
                                </button>
                                <button type="button" class="btn btn-outline-secondary" data-text-select>Select text</button>
                            </div>
                        </div>
                        <p role="status" class="small mt-2 mb-0"></p>
                    </dialog>
                </template>
            </div>
        </header>
        <div class="visual-workspace">
            <div class="visual-tools" role="group" aria-label="Page tools">
                <button type="button" data-canvas-add title="Add block" aria-expanded="false" aria-controls="visual-library">
                    <svg aria-hidden="true" width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg><span>Add block</span>
                </button>
                <button type="button" data-canvas-layers title="Page layers" aria-expanded="false" aria-controls="visual-layers">
                    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 7l10-5 10 5-10 5zM2 12l10 5 10-5M2 17l10 5 10-5"/></svg><span>Layers</span>
                </button>
                <button type="button" data-canvas-pages title="Site pages" aria-expanded="false" aria-controls="visual-pages">
                    <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3h9l4 4v11H8zM16 3v5h5M4 7v14h12M11.5 11h6m-6 3h4"/></svg><span>Pages</span>
                </button>
                <?php if ($sectionLibraryAllowed): ?>
                    <button type="button" data-site-styles aria-label="Site styles" title="Site styles" aria-haspopup="dialog">
                        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                            <path d="M12 2a10 10 0 1 0 0 20c3 0 3.6-2.5 2.4-4.1-1.3-1.8-.2-3.9 2-3.9H19c2 0 3-1.3 3-3C22 6 17.7 2 12 2Z"/>
                            <path stroke-width="2.8" d="M6.5 13h.01M8 8h.01M13 6.5h.01M17.5 9h.01"/>
                        </svg><span>Styles</span>
                    </button>
                <?php endif; ?>
                <button type="button" data-canvas-review aria-haspopup="dialog" aria-label="Preview page" title="Preview page" disabled><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12S5 5 12 5s10 7 10 7-3 7-10 7S2 12 2 12Zm7 0a3 3 0 1 0 6 0 3 3 0 1 0-6 0"/></svg><span>Preview</span></button>
                <?php if ($canvasHasHistory): ?>
                    <button type="button" data-history-open aria-haspopup="dialog" title="Page history" aria-label="Page history">
                        <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M3 4v6h6M3 10a9 9 0 1 1 1 7M12 7v5l3 2"/>
                        </svg>
                        <span>History</span>
                    </button>
                <?php endif; ?>
                <button type="button" data-canvas-setup aria-controls="visual-inspector" aria-pressed="false" title="Page setup">
                    <svg aria-hidden="true" width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22.5 10.5 22.5 13.5 19.9 13.5 18.6 16.5 20.5 18.4 18.4 20.5 16.5 18.6 13.5 19.9 13.5 22.5 10.5 22.5 10.5 19.9 7.5 18.6 5.6 20.5 3.5 18.4 5.4 16.5 4.1 13.5 1.5 13.5 1.5 10.5 4.1 10.5 5.4 7.5 3.5 5.6 5.6 3.5 7.5 5.4 10.5 4.1 10.5 1.5 13.5 1.5 13.5 4.1 16.5 5.4 18.4 3.5 20.5 5.6 18.6 7.5 19.9 10.5Z"/><circle cx="12" cy="12" r="3.5"/></svg><span>Page setup</span>
                </button>
            </div>
            <div class="visual-stage">
                <div class="visual-summary">
                    <span data-canvas-status role="status"></span>
                    <span class="visual-location" data-location hidden>
                        <span data-location-name></span>
                        <span data-location-state></span>
                        <kbd aria-hidden="true">Alt ⇧ L</kbd>
                    </span>
                    <button type="button" data-canvas-retry hidden>Try again</button>
                    <button type="button" class="sample-shortcut" data-sample-open="stage" aria-haspopup="dialog" hidden>
                        <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h13v4m-7-4v15H6m6-4 7-7 3 3-7 7-4 1z"/></svg>
                        Personalize text <span></span>
                    </button>
                    <button type="button" class="sample-shortcut" data-images-stage aria-haspopup="dialog" hidden>
                        <span class="stage-photos" aria-hidden="true"></span>
                        Photos
                        <span data-photo-total></span>
                    </button>
                    <?php if ($sectionLibraryAllowed): ?>
                        <button type="button" class="visual-site-action" data-site-header aria-haspopup="dialog">
                            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                                <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 9h16M6 6h2m4 0h2"/>
                            </svg>
                            Header &amp; menu
                        </button>
                        <button type="button" class="visual-site-action" data-site-footer aria-haspopup="dialog">
                            <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                                <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 11h16M6 14h2m4 0h2"/>
                            </svg>
                            Footer
                        </button>
                    <?php endif; ?>
                    <span data-canvas-width></span>
                </div>
                <div class="visual-preview" aria-busy="true" data-canvas-preview></div>
                <div class="visual-blank" hidden>
                    <div>
                        <?php if ($mode === 'create'): ?>
                        <div class="blank-composition" aria-hidden="true">
                            <?php foreach (['supper', 'stay', 'studio'] as $cover): ?>
                                <img loading="lazy" alt="" src="/assets/builder-demos/start-<?= e($cover) ?>.webp" width="800" height="500">
                            <?php endforeach; ?>
                        </div>
                        <h3 data-blank-title>Start your page</h3>
                        <p data-blank-help>Choose a complete design or build one section at a time.</p>
                        <button type="button" class="studio-button studio-primary" data-page-gallery aria-haspopup="dialog">Browse designs</button>
                        <?php else: ?>
                        <svg viewBox="0 0 184 118" width="184" height="118" fill="none" aria-hidden="true">
                            <g transform="rotate(-9 85 62)">
                                <rect x="28" y="17" width="111" height="83" rx="6" fill="currentColor" opacity=".18"/>
                                <rect x="28" y="17" width="111" height="83" rx="6" stroke="currentColor" stroke-dasharray="5 3"/>
                            </g>
                            <rect x="42" y="23" width="111" height="82" rx="7" fill="var(--studio-surface)" stroke="currentColor" stroke-width="2"/>
                            <path d="M42 39h111M51 31h1m6 0h1m6 0h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                            <rect x="52" y="49" width="47" height="31" rx="3" fill="currentColor" opacity=".14"/>
                            <path d="m52 76 16-16 9 9 6-6 16 15v2H52z" fill="currentColor" opacity=".42"/>
                            <path d="M110 53h30m-30 9h22M54 92h70" stroke="currentColor" stroke-width="4" stroke-linecap="round"/>
                            <circle cx="147" cy="93" r="19" fill="currentColor"/>
                            <path d="M139 93h16m-8-8v16" stroke="var(--studio-active)" stroke-width="3" stroke-linecap="round"/>
                            <path d="M157 4v13m-6-6h12M17 62v9m-4-5h8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                        </svg>
                        <h3 data-blank-title>Start with a block</h3>
                        <p data-blank-help>Pick a layout, then click the text on the page to make it yours.</p>
                        <?php endif; ?>
                        <button type="button" class="studio-button<?= $mode === 'create' ? '' : ' studio-primary' ?>" data-blank-add><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg> Add a block</button>
                    </div>
                </div>
                <section id="visual-library" class="visual-library" aria-label="Add a block" hidden>
                    <div class="visual-placement" role="group" aria-label="Where to insert">
                        <span>Insert</span>
                        <button type="button" data-place="before" aria-pressed="false">Before</button>
                        <button type="button" data-place="after" aria-pressed="true">After</button>
                        <select aria-label="Reference block" data-place-target></select>
                    </div>
                    <div data-palette-slot></div>
                </section>
                <?php require __DIR__ . '/builder-canvas-pages.php'; ?>
                <?php require __DIR__ . '/builder-canvas-starters.php'; ?>
                <?php require __DIR__ . '/builder-canvas-organize.php'; ?>
                <?php require __DIR__ . '/builder-canvas-item-order.php'; ?>
                <?php require __DIR__ . '/builder-canvas-style-match.php'; ?>
                <section id="visual-layers" class="visual-layers" aria-labelledby="visual-layer-title" hidden>
                    <div class="visual-layer-head">
                        <h3 id="visual-layer-title">Page layers</h3>
                        <button type="button" data-organize-open aria-haspopup="dialog" title="Organize several blocks together" hidden>
                            <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m3 6 2 2 4-5m-6 14 2 2 4-5M13 6h8M13 17h8"/></svg>
                            Organize
                        </button>
                        <button type="button" data-canvas-close-layers aria-label="Close layers" title="Close layers"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M6 6l12 12M6 18 18 6"/></svg></button>
                    </div>
                    <label class="studio-field">
                        <span class="visually-hidden">Find a layer</span>
                        <input type="search" data-layer-search placeholder="Search headings or text" maxlength="120" autocomplete="off">
                    </label>
                    <div class="visual-layer-bar">
                        <p data-layer-count id="visual-layer-count" role="status"></p>
                        <div role="group" aria-label="Layer view">
                            <button type="button" data-layer-view="visual" aria-pressed="true" title="Block previews" aria-label="Block previews">
                                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round">
                                    <rect x="1.5" y="3" width="7" height="5.5" rx="1"/><rect x="1.5" y="11.5" width="7" height="5.5" rx="1"/>
                                    <path d="M12 4h6m-6 3.5h4m-4 5h6m-6 3.5h4"/>
                                </svg>
                            </button>
                            <button type="button" data-layer-view="compact" aria-pressed="false" title="Compact list" aria-label="Compact list">
                                <svg aria-hidden="true" width="19" height="19" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                    <path d="M2 4h1m4 0h11M2 10h1m4 0h11M2 16h1m4 0h11"/>
                                </svg>
                            </button>
                        </div>
                    </div>
                    <button type="button" class="studio-button" data-organize-matches hidden aria-haspopup="dialog"
                            aria-describedby="visual-layer-count" aria-keyshortcuts="Control+Enter Meta+Enter">
                        Organize matches
                    </button>
                    <p data-layer-help id="visual-layer-help">Drag to reorder or press Alt + ↑ or ↓.</p>
                    <ol data-layer-list></ol>
                    <p class="visually-hidden" role="status" data-layer-feedback></p>
                </section>
            </div>
            <div class="visual-divider" role="separator" tabindex="0" aria-orientation="vertical"
                 aria-controls="visual-inspector" aria-label="Block settings width"
                 aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"
                 title="Drag or use the arrow keys to resize. Click to switch widths."></div>
            <aside class="visual-inspector" id="visual-inspector" aria-label="Block settings">
                <div class="visual-controls">
                    <div class="visual-block-label">
                        <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h9m4 0h3M4 12h3m4 0h9M4 18h9m4 0h3M13 4v4h4V4zM7 10v4h4v-4zM13 16v4h4v-4z"/></svg>
                        <label for="visual-section">Block settings</label>
                        <span data-block-count></span>
                    </div>
                    <div class="visual-block-picker">
                        <select id="visual-section" aria-label="Selected block" autofocus></select>
                        <button type="button" data-locate aria-keyshortcuts="Alt+Shift+L" aria-disabled="true" aria-label="Locate in preview">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2">
                                <g data-locate-target><circle cx="12" cy="12" r="7"/><path d="M12 2v5m0 10v5M2 12h5m10 0h5"/><circle cx="12" cy="12" r="1"/></g>
                                <path data-locate-arrow d="M12 20V4m-7 7 7-7 7 7"/>
                                <path data-locate-return d="M9 4 3 10l6 6M3 10h12a6 6 0 0 1 6 6v4"/>
                            </svg>
                            <span>Locate</span>
                        </button>
                    </div>
                    <span class="visually-hidden" role="status" data-locate-feedback></span>
                    <div class="visual-tabs" role="group" aria-label="Settings view">
                        <button type="button" data-panel="content" aria-pressed="true"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h16v4M12 4v16m-4 0h8"/></svg>Content</button>
                        <button type="button" data-panel="design" aria-pressed="false"><svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4h14v7H3zM17 7h4v7H10v3M8 17h4v5H8z"/></svg>Design</button>
                    </div>
                </div>
                <div class="visual-fields">
                    <p class="visual-empty-settings">Add a block to edit its content and design here.</p>
                    <div data-panel-body="content"></div>
                    <button type="button" data-images-inspector class="studio-button" aria-haspopup="dialog" hidden>
                        <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m4 18 4-4 3 3 5-6 5 5"/></svg>
                        Review page images
                    </button>
                    <div data-panel-body="design" hidden>
                        <?php require __DIR__ . '/builder-canvas-design.php'; ?>
                        <button type="button" class="studio-button" data-browse-layouts aria-haspopup="dialog" hidden>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><path d="M3 3h10v8H3zM17 3h4v8h-4zM3 15h5v6H3zM12 15h9v6h-9z"/></svg>
                            Browse layouts
                        </button>
                    </div>
                    <button type="button" class="studio-button" data-address-open hidden aria-haspopup="dialog">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                            <path d="M10 3 6 21m12-18-4 18M4 8h17M3 16h17"/>
                        </svg>
                        <span>Section link<small></small></span>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m9 6 6 6-6 6"/></svg>
                    </button>
                    <?php if ($canvasHasHistory && $hasStack): ?>
                        <a class="studio-button" data-capture-section="<?= e($sectionLibraryPath . '/capture') ?>"
                           target="_blank" rel="noopener noreferrer" hidden>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                                <path d="M5 3h14v18l-7-4-7 4zM8 9h8m-4-4v8"/>
                            </svg>
                            <span>Save to My sections<small></small></span>
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
                                <path d="M6 18 18 6M7 6h11v11"/>
                            </svg>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="visual-arrange" role="group" aria-label="Selected block actions">
                    <button type="button" data-canvas-up aria-label="Move selected block up" title="Move selected block up"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20V4m-7 7 7-7 7 7"/></svg></button>
                    <button type="button" data-canvas-down aria-label="Move selected block down" title="Move selected block down"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v16m-7-7 7 7 7-7"/></svg></button>
                    <button type="button" data-canvas-duplicate aria-label="Duplicate selected block" title="Duplicate selected block"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 9h12v12H9zM15 6V3H3v12h3"/></svg></button>
                    <button type="button" data-canvas-visibility aria-label="Keep selected block in draft only" title="Keep selected block in draft only" aria-pressed="false"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12S5 5 12 5s10 7 10 7-3 7-10 7S2 12 2 12Zm7 0a3 3 0 1 0 6 0 3 3 0 1 0-6 0"/><path class="visual-hidden-eye" d="M3 3l18 18" stroke-width="2.5"/></svg></button>
                    <button type="button" data-canvas-remove aria-label="Remove selected block" title="Remove selected block"><svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18M6 6l1 15h10l1-15M10 10v7m4-7v7M9 6V3h6v3"/></svg></button>
                </div>
                <?php require __DIR__ . '/builder-canvas-page.php'; ?>
            </aside>
        </div>
        <template data-site-images>
            <div>
                <div class="visual-image-launch">
                    <button type="button" class="studio-button" aria-haspopup="dialog" data-open-images>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m4 18 5-4 3 2 5-6 4 5"/></svg>
                        Browse images
                    </button>
                    <button type="button" class="studio-button" aria-haspopup="dialog" data-open-upload>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 15V3m-5 5 5-5 5 5M4 14v5a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5"/></svg>
                        Upload
                    </button>
                </div>
                <div class="visual-site-images" data-media-quick role="group" aria-label="Images from this site">
                    <div class="visual-image-head">
                        <strong>Recent images</strong>
                        <span data-image-count role="status"></span>
                    </div>
                    <div class="visual-image-tools">
                        <div class="visual-image-search studio-field">
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                            <input type="search" aria-label="Search site images" placeholder="Find by name" autocomplete="off" maxlength="180">
                            <button type="button" data-image-clear aria-label="Clear image search" title="Clear image search" hidden>
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 6l12 12M6 18 18 6"/></svg>
                            </button>
                        </div>
                        <div data-image-turn>
                            <button type="button" aria-label="Previous images" title="Previous images">
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m15 5-7 7 7 7"/></svg>
                            </button>
                            <button type="button" aria-label="Next images" title="Next images">
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 5 7 7-7 7"/></svg>
                            </button>
                        </div>
                    </div>
                    <div data-image-grid></div>
                    <span data-image-note role="status"></span>
                </div>
            </div>
        </template>
        <?php require __DIR__ . '/builder-canvas-layouts.php'; ?>
        <?php require __DIR__ . '/builder-canvas-contact.php'; ?>
        <?php if (!empty($siteNavigationGroupLinks['content'])): ?>
            <?php require __DIR__ . '/builder-canvas-inquiries.php'; ?>
        <?php endif; ?>
        <?php require __DIR__ . '/builder-canvas-selection-list.php'; ?>
        <?php require __DIR__ . '/builder-canvas-try.php'; ?>
        <?php require __DIR__ . '/builder-canvas-place.php'; ?>
        <?php require __DIR__ . '/builder-canvas-links.php'; ?>
        <?php require __DIR__ . '/builder-canvas-media.php'; ?>
        <?php if ($sectionLibraryAllowed) require __DIR__ . '/builder-canvas-site.php'; ?>
        <?php if ($canvasHasHistory) require __DIR__ . '/builder-canvas-history.php'; ?>
        <?php require __DIR__ . '/builder-canvas-release.php'; ?>
        <?php require __DIR__ . '/builder-canvas-samples.php'; ?>
        <template data-draft-review>
            <?php require __DIR__ . '/builder-canvas-page-preview.php'; ?>
        </template>
        <?php require __DIR__ . '/builder-canvas-photo-colors.php'; ?>
        <p id="visual-notice" class="visually-hidden">Choose a block on the page or in the block settings. Back keeps your edits on this page. Save to keep a draft.</p>
    </dialog>
</template>
