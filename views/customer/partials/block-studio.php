<?php
$hasStack = is_array($block_stack ?? null);
$startBlank = $mode === 'create' && !$selectedTemplatePageId && !isset($copied_page_title) && empty($draft_unsaved);
$displayStack = $hasStack ? array_values($block_stack) : ($startBlank ? []
    : \App\Services\BuilderEditorBlocks::fromFields($editor, $orderedTypes));
$mediaChoices = [];
foreach (array_slice((array) ($website['assets'] ?? []), 0, 75) as $asset) {
    if (is_array($asset) && is_string($asset['public_path'] ?? null) && str_starts_with($asset['public_path'], '/uploads/')) {
        $mediaChoices[] = ['path' => $asset['public_path'], 'label' => is_string($asset['original_name'] ?? null) ? $asset['original_name'] : basename($asset['public_path'])];
    }
}
$sectionLibraryAllowed = is_array($authUser ?? null)
    && in_array('customer', (array) ($authUser['roles'] ?? []), true)
    && array_intersect((array) ($authUser['roles'] ?? []), ['admin', 'support', 'support_agent']) === []
    && ($authUser['support_mode'] ?? null) !== 'admin_switch'
    && !array_key_exists(\App\Services\CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []);
$sectionLibraryPath = '/services/' . (int) $service['id'] . '/builder/sections';
$studioJson = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
?>
<link rel="stylesheet" href="/assets/block-studio.css?v=visual-canvas-5">
<link rel="stylesheet" href="/assets/builder-gallery-comparison.css?v=1">
<section id="block-studio" class="block-studio" data-media-service="<?= isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY]) ? '0' : e((string) $service['id']) ?>" <?= $sectionLibraryAllowed ? 'data-section-library="' . e($sectionLibraryPath) . '"' : '' ?> aria-labelledby="block-studio-title" hidden>
    <input type="hidden" name="content_mode" data-stack-mode value="<?= $hasStack ? 'blocks' : '' ?>">
    <input type="hidden" name="block_stack_json" data-stack-input value="<?= e((string) json_encode($displayStack, $studioJson)) ?>"
           data-block-limit="<?= \App\Services\BuilderBlockStack::MAX_BLOCKS ?>" data-page-limit="<?= \App\Services\BuilderPageSubmission::MAX_BYTES ?>">
    <script type="application/json" data-studio-media><?= json_encode($mediaChoices, $studioJson) ?></script>
    <script type="application/json" data-studio-examples><?= json_encode(\App\Services\BuilderLibraryMedia::paths(), $studioJson) ?></script>
    <script type="application/json" data-block-spacing><?= json_encode(\App\Services\BuilderBlockSpacing::scale(), $studioJson) ?></script>
    <script type="application/json" data-builder-composition-catalog><?= json_encode(\App\Services\BuilderCompositionCatalog::snapshot(), $studioJson) ?></script>
    <script type="application/json" data-builder-authored-catalog><?= json_encode(\App\View\BuilderBlockPreviews::forPicker(\App\Services\BuilderAuthoredCatalog::snapshot()), $studioJson) ?></script>
    <div class="studio-intro">
        <?php if ($sectionLibraryAllowed): ?>
            <svg class="studio-workspace-art" viewBox="0 0 124 88" width="124" height="88" fill="none" aria-hidden="true">
                <path d="m4 25 104-21 12 56L16 82z" fill="currentColor" opacity=".13"/>
                <rect x="10" y="10" width="103" height="66" rx="5" fill="var(--studio-surface)" stroke="currentColor" stroke-width="1.6"/>
                <path d="M10 22h103m-27 0v54" stroke="currentColor" stroke-width="1.5"/>
                <path d="M17 16h1m5 0h1m5 0h1" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <rect x="16" y="28" width="64" height="32" rx="2" fill="var(--studio-selected)" stroke="currentColor"/>
                <path d="M21 37h22m-22 6h16m-16 22h42m-42 5h32" stroke="var(--studio-ink)" stroke-width="2" stroke-linecap="round"/>
                <rect x="21" y="49" width="12" height="5" rx="2" fill="currentColor"/>
                <path d="M50 55V44a12 12 0 0 1 24 0v11z" fill="currentColor" opacity=".25"/>
                <path d="m50 54 8-9 4 4 7-9 5 5v10H50Z" fill="currentColor" opacity=".65"/>
                <path d="M92 30h15m-15 6h15m-15 10h15m-15 6h15" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"/>
                <circle cx="101" cy="69" r="13" fill="currentColor"/>
                <path d="M95 69h12m-6-6v12" stroke="var(--studio-active)" stroke-width="2" stroke-linecap="round"/>
            </svg>
        <?php endif; ?>
        <div class="studio-intro-copy">
            <h2 id="block-studio-title">Page content</h2>
            <p class="studio-canvas-intro">Edit text on the page. Use block settings for photos, buttons and layout.</p>
            <p class="studio-manual-intro">Add a block or open one below to edit it. Save your draft before leaving.</p>
            <p role="status" data-canvas-error hidden></p>
        </div>
        <div class="studio-start-actions">
            <?php if ($sectionLibraryAllowed): ?>
                <button type="button" class="studio-button studio-primary" aria-haspopup="dialog" data-canvas-open hidden>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="2" y="3" width="20" height="17" rx="3"/><path d="M2 8h20M15 8v12M6 12h5M6 15h3"/>
                    </svg>
                    Visual editor
                </button>
            <?php endif; ?>
            <button class="studio-button" type="button" aria-controls="block-studio-palette" aria-expanded="false" data-open-palette>Add block</button>
        </div>
    </div>
    <?php if ($sectionLibraryAllowed): ?>
        <?php require __DIR__ . '/builder-canvas.php'; ?>
    <?php endif; ?>
    <div class="studio-history" role="group" aria-label="Block edit history" aria-describedby="block-history-help">
        <button class="studio-button" type="button" data-history-undo aria-controls="block-studio-list" aria-keyshortcuts="Control+Z Meta+Z" disabled>Undo block change</button>
        <button class="studio-button" type="button" data-history-redo aria-controls="block-studio-list" aria-keyshortcuts="Control+Shift+Z Meta+Shift+Z Control+Y" disabled>Redo block change</button>
        <p id="block-history-help">Undo and redo block edits in this tab. Nothing saves automatically. Reloading clears this history.</p>
    </div>
    <div class="studio-palette" id="block-studio-palette" data-palette hidden>
        <div class="studio-palette-head"><h3 tabindex="-1" data-palette-heading>Choose a block</h3><button class="studio-button" type="button" data-close-palette>Close</button></div>
        <?php if ($sectionLibraryAllowed): ?>
        <div class="studio-library-tabs" role="group" aria-label="Block sources"><button class="studio-button" type="button" data-section-builtins aria-pressed="true">Starter blocks</button><button class="studio-button" type="button" data-section-library-open aria-pressed="false">My sections</button></div>
        <div data-section-library-panel hidden>
            <p>Insert an independent copy into this draft. Nothing is saved or published until you save the page.</p>
            <label class="studio-field"><span class="studio-label">Find my sections</span><input type="search" data-section-search maxlength="80" autocomplete="off"></label>
            <div class="studio-actions"><button class="studio-button" type="button" data-section-search-button>Search my sections</button><a class="studio-button" href="<?= e($sectionLibraryPath) ?>" target="_blank" rel="noopener noreferrer">Manage library in another tab</a></div>
            <p role="status" aria-live="polite" data-section-message></p><div class="studio-library-results" data-section-results></div><button class="studio-button" type="button" data-section-older hidden>Older sections</button>
        </div>
        <?php endif; ?>
        <div class="studio-palette-fields" data-starter-control>
            <label class="studio-field">
                <span class="studio-label">Search blocks</span>
                <input type="search" data-palette-search autocomplete="off" placeholder="Try gallery, studio or booking" aria-describedby="block-search-help">
            </label>
            <label class="studio-field">
                <span class="studio-label">Block category</span>
                <select data-palette-category aria-describedby="block-category-help">
                    <option value="">All blocks</option>
                    <?php foreach (\App\Services\BuilderBlockCategories::all() as $category => $definition): ?>
                        <option value="<?= e($category) ?>" data-block-types="<?= e(implode(',', $definition['types'])) ?>" data-search-aliases="<?= e($definition['keywords']) ?>"><?= e($definition['label']) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </div>
        <div class="studio-actions studio-favorites-toolbar" data-starter-control>
            <button class="studio-button" type="button" data-palette-fit aria-pressed="false" aria-describedby="block-fit-help" aria-controls="block-palette-results">Only blocks that fit</button>
            <button class="studio-button" type="button" data-palette-favorites aria-pressed="false" aria-describedby="block-favorites-help" aria-controls="block-palette-results">Favorites</button>
            <button class="studio-button" type="button" data-palette-recent aria-pressed="false" aria-describedby="block-favorites-help" aria-controls="block-palette-results">Recent blocks</button>
            <button class="studio-button" type="button" data-clear-palette-recent aria-controls="block-palette-results" hidden>Clear recent blocks</button>
            <button type="button" class="studio-button" data-palette-reset aria-controls="block-palette-results" hidden>Reset starter filters</button>
        </div>
        <p class="studio-item-guidance" role="status" data-palette-favorite-status data-starter-control></p>
        <div class="studio-palette-meta" data-starter-control>
            <p role="status" aria-live="polite" tabindex="-1" data-palette-result-status></p>
            <details>
                <summary>How to choose</summary>
                <p id="block-search-help">Press the down arrow in search to reach the first available block. Select a block to add an editable copy to this draft.</p>
                <p data-place-help hidden>Drag a thumbnail onto the page to add it. To choose a position first, tap the grip or press P on a block. Escape returns to these results.</p>
                <p id="block-category-help">Mix blocks from any category. Previews show sample content. Your site’s fonts and colors apply when you add a block.</p>
                <p id="block-fit-help">Only blocks that fit hides extra contact forms, public-only blocks on members-only pages and all blocks when the page is full.</p>
                <p id="block-favorites-help">Favorites stay in this browser. Recent blocks show the last 12 layouts you added to this website in this tab.</p>
            </details>
        </div>
        <p hidden data-palette-empty>No blocks match. Try a different search.</p>
        <div class="studio-palette-grid" id="block-palette-results" data-palette-options></div>
        <div class="studio-actions" data-starter-control>
            <div class="studio-actions" data-palette-pagination hidden>
                <button class="studio-button" type="button" data-palette-previous>Previous blocks</button>
                <button class="studio-button" type="button" data-palette-next>Next blocks</button>
            </div>
        </div>
    </div>
    <p class="studio-help">Edits stay private until you save and publish. Open one block at a time; use the outline to jump between them.</p>
    <details class="border rounded p-2 mb-3" data-stack-outline hidden>
        <summary class="p-2" data-stack-outline-label>Page outline</summary>
        <label class="studio-field mb-2">
            <span class="studio-label">Find a block on this page</span>
            <input type="search" data-outline-search maxlength="120" autocomplete="off" aria-describedby="studio-outline-help" aria-keyshortcuts="Alt+Shift+J">
        </label>
        <p class="studio-help" id="studio-outline-help">Search by heading, block type, or position. Enter jumps to the first match. From within the editor, Alt+Shift+J opens this search.</p>
        <p class="studio-help" role="status" aria-live="polite" data-outline-results></p>
        <ol class="d-grid gap-2 mb-0 ps-4" data-stack-outline-list></ol>
    </details>
    <div class="studio-list" id="block-studio-list" data-stack-list></div>
    <?php if ($sectionLibraryAllowed): ?>
        <template data-layout-preview>
            <dialog class="studio-layout-dialog" aria-labelledby="studio-layout-title" aria-describedby="studio-layout-description">
                <div class="studio-layout-panel">
                    <header>
                        <div class="studio-layout-heading" aria-live="polite" aria-atomic="true">
                            <span data-layout-position>Block preview</span>
                            <h2 id="studio-layout-title"></h2>
                        </div>
                        <div class="studio-layout-tools" role="group" aria-label="Preview controls">
                            <button type="button" class="studio-button" data-layout-previous aria-label="Previous block preview" title="Previous block preview" aria-keyshortcuts="ArrowLeft">
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M15 5l-7 7 7 7"/></svg>
                            </button>
                            <button type="button" class="studio-button" data-layout-next aria-label="Next block preview" title="Next block preview" aria-keyshortcuts="ArrowRight">
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M9 5l7 7-7 7"/></svg>
                            </button>
                            <button type="button" class="studio-button" data-layout-favorite aria-label="Favorite block" aria-describedby="studio-layout-title" aria-pressed="false"></button>
                            <button type="button" class="studio-button" data-layout-info aria-label="Layout details" title="Layout details" aria-controls="studio-layout-description" aria-expanded="false">
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 16v-4h-1M12 8h.01"/></svg>
                            </button>
                            <button type="button" class="studio-button" data-layout-close aria-label="Close preview" title="Close preview" autofocus>
                                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"><path d="M5 5l14 14M19 5 5 19"/></svg>
                            </button>
                        </div>
                    </header>
                    <div class="studio-layout-intro">
                        <p id="studio-layout-description"></p>
                        <p role="status" data-layout-feedback></p>
                    </div>
                    <div class="studio-layout-stage" tabindex="0" role="region" aria-label="Sample block">
                        <p role="status" data-layout-status>Loading preview…</p>
                        <button type="button" class="studio-button" data-layout-retry hidden>Retry preview</button>
                        <iframe title="Sample block with your saved site settings" tabindex="-1" sandbox="allow-same-origin" referrerpolicy="no-referrer" hidden></iframe>
                    </div>
                    <footer>
                        <span data-layout-note>Sample content · Saved site settings</span>
                        <button type="button" class="studio-button" data-layout-try hidden disabled>Try on page</button>
                        <button type="button" class="studio-button" data-layout-phone aria-pressed="false" disabled>Phone width</button>
                        <button type="button" class="studio-button studio-primary" data-layout-add>Add to draft</button>
                    </footer>
                </div>
            </dialog>
        </template>
    <?php endif; ?>
    <template data-position-picker>
        <dialog class="studio-position" aria-labelledby="studio-position-title" aria-describedby="studio-position-source">
            <div class="studio-position-body">
                <header>
                    <h2 id="studio-position-title">Move a block</h2>
                    <p id="studio-position-source"></p>
                    <label for="studio-position-search">Find a position or heading</label>
                    <input id="studio-position-search" type="search" maxlength="120" autocomplete="off" autofocus>
                    <p role="status" data-position-result></p>
                </header>
                <div class="studio-position-list" role="radiogroup" aria-label="New position"></div>
                <footer>
                    <button type="button" data-position-cancel>Cancel</button>
                    <button type="button" data-position-apply disabled>Move block</button>
                </footer>
            </div>
        </dialog>
    </template>
    <p class="visually-hidden" role="status" aria-live="polite" data-stack-status></p>
    <div class="studio-bottom">
        <button class="studio-button studio-primary" type="button" aria-controls="block-studio-palette" aria-expanded="false" data-open-palette>Add another block</button>
        <button class="studio-button" type="button" data-undo-remove hidden>Undo remove</button>
    </div>
</section>
<?php if ($sectionLibraryAllowed): ?>
    <p class="studio-library-native">Keep useful sections for this site: <a href="<?= e($sectionLibraryPath) ?>" target="_blank" rel="noopener noreferrer">Open My sections in another tab</a>. Native library management works without JavaScript; inserting a section needs the enhanced block editor. Save this page before capturing a section from its saved revision.</p>
<?php endif; ?>
<?php if ($hasStack): ?>
    <p class="alert alert-info" id="builder-stack-fallback" data-builder-stack-fallback>Block editing is unavailable. Your block content is preserved. You can still save Page setup and appearance settings. Save those edits before enabling JavaScript or reloading to edit blocks.</p>
<?php endif; ?>
<script src="/assets/block-studio.js?v=visual-canvas-gallery-saved-text-palette-site-title-escape-66" defer></script>
<?php require __DIR__ . '/builder-outline-search.php'; ?>

<script src="/assets/builder-starter-reset.js?v=1" defer></script>
