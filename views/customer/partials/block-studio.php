<?php
$fromLegacyFields = [
    'hero' => ['type'=>'hero', 'heading'=>$editor['hero_heading'] ?? '', 'subheading'=>$editor['hero_subheading'] ?? '',
        'body'=>$editor['hero_body'] ?? '', 'image_url'=>$editor['hero_image_url'] ?? '',
        'button'=>['label'=>$editor['button_label'] ?? '', 'url'=>$editor['button_url'] ?? '']],
    'content' => ['type'=>'content', 'heading'=>$editor['content_heading'] ?? '', 'body'=>$editor['content_body'] ?? ''],
    'features' => ['type'=>'features', 'heading'=>$editor['features_heading'] ?? '', 'items'=>preg_split('/\R/', (string) ($editor['features_items'] ?? '')) ?: []],
    'gallery' => ['type'=>'gallery', 'heading'=>$editor['gallery_heading'] ?? '', 'items'=>preg_split('/\R/', (string) ($editor['gallery_images'] ?? '')) ?: []],
    'form' => ['type'=>'form', 'enabled'=>!empty($editor['form_enabled']), 'heading'=>$editor['form_heading'] ?? '',
        'intro'=>$editor['form_intro'] ?? '', 'submit_label'=>$editor['form_submit_label'] ?? 'Send message',
        'success_message'=>$editor['form_success_message'] ?? 'Thanks. Your submission was received.',
        'layout'=>$editor['form_layout'] ?? 'split', 'collect_phone'=>($editor['form_phone'] ?? '') !== 'hidden'],
];
$hasStack = is_array($block_stack ?? null);
$startBlank = $mode === 'create' && !$selectedTemplatePageId && !isset($copied_page_title) && empty($draft_unsaved);
$displayStack = $hasStack ? array_values($block_stack) : ($startBlank ? [] : array_map(
    static fn (string $type): array => $fromLegacyFields[$type], $orderedTypes
));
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
<link rel="stylesheet" href="/assets/block-studio.css?v=visual-canvas-1">
<section id="block-studio" class="block-studio" data-media-service="<?= isset($_SESSION[\App\Services\CustomerSupportGrants::SESSION_KEY]) ? '0' : e((string) $service['id']) ?>" <?= $sectionLibraryAllowed ? 'data-section-library="' . e($sectionLibraryPath) . '"' : '' ?> aria-labelledby="block-studio-title" hidden>
    <input type="hidden" name="content_mode" data-stack-mode value="<?= $hasStack ? 'blocks' : '' ?>">
    <input type="hidden" name="block_stack_json" data-stack-input value="<?= e((string) json_encode($displayStack, $studioJson)) ?>">
    <script type="application/json" data-studio-media><?= json_encode($mediaChoices, $studioJson) ?></script>
    <script type="application/json" data-builder-composition-catalog><?= json_encode(\App\Services\BuilderCompositionCatalog::snapshot(), $studioJson) ?></script>
    <script type="application/json" data-builder-authored-catalog><?= json_encode(\App\View\BuilderBlockPreviews::forPicker(\App\Services\BuilderAuthoredCatalog::snapshot()), $studioJson) ?></script>
    <div class="studio-intro">
        <div><h2 id="block-studio-title">Page content</h2>
            <p>Add a block, open it to edit, then save your draft. Move buttons work with keyboard and touch.</p></div>
        <div class="studio-start-actions">
            <?php if ($sectionLibraryAllowed): ?>
                <button type="button" class="studio-button" aria-haspopup="dialog" data-canvas-open hidden>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <rect x="2" y="3" width="20" height="17" rx="3"/><path d="M2 8h20M15 8v12M6 12h5M6 15h3"/>
                    </svg>
                    Visual editor
                </button>
            <?php endif; ?>
            <button class="studio-button studio-primary" type="button" aria-controls="block-studio-palette" aria-expanded="false" data-open-palette>Add block</button>
        </div>
    </div>
    <?php if ($sectionLibraryAllowed): ?>
        <template data-canvas-dialog>
            <dialog class="block-studio visual-editor" aria-labelledby="visual-editor-title" aria-describedby="visual-notice">
                <div class="visual-top">
                    <div class="visual-identity">
                        <button type="button" data-canvas-done class="studio-button" aria-label="Back to page editor" title="Back to page editor">
                            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12H4m7-7-7 7 7 7"/></svg>
                        </button>
                        <div><h2 id="visual-editor-title">Visual editor</h2><p id="visual-notice">Back keeps your edits on this page. Save to keep a draft.</p></div>
                    </div>
                    <div class="visual-devices" role="group" aria-label="Canvas width">
                        <button type="button" data-device="fit" aria-pressed="true">Fit</button>
                        <button type="button" data-device="390" aria-pressed="false">Phone</button>
                        <button type="button" data-device="1200" aria-pressed="false">Desktop</button>
                    </div>
                    <div class="visual-finish">
                        <button type="button" class="studio-button" data-canvas-undo aria-label="Undo block change" title="Undo block change" disabled>
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 5-6 6 6 6M4 11h10a6 6 0 0 1 6 6v2"/></svg>
                        </button>
                        <button type="button" class="studio-button" data-canvas-redo aria-label="Redo block change" title="Redo block change" disabled>
                            <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 5 6 6-6 6M20 11H10a6 6 0 0 0-6 6v2"/></svg>
                        </button>
                        <button type="button" class="studio-button studio-primary" data-canvas-save></button>
                    </div>
                </div>
                <div class="visual-workspace">
                    <div class="visual-stage">
                        <div class="visual-summary">
                            <span data-canvas-status role="status"></span>
                            <span data-canvas-width></span>
                            <button type="button" data-canvas-expand aria-controls="visual-inspector" aria-expanded="true" aria-label="Hide editing controls" title="Hide editing controls">
                                <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M4 10V4h6m4 0h6v6m0 4v6h-6m-4 0H4v-6" data-expand-icon/>
                                    <path d="M3 9h6V3m6 0v6h6m0 6h-6v6m-6 0v-6H3" data-collapse-icon/>
                                </svg>
                            </button>
                            <button type="button" data-canvas-retry hidden>Try again</button>
                        </div>
                        <div class="visual-preview" aria-busy="true" data-canvas-preview></div>
                    </div>
                    <div class="visual-inspector" id="visual-inspector">
                        <div class="visual-controls">
                            <label for="visual-section">Selected block</label>
                            <select id="visual-section" autofocus></select>
                            <div class="visual-arrange">
                                <button type="button" class="studio-button" data-canvas-up aria-label="Move selected block up">↑ Up</button>
                                <button type="button" class="studio-button" data-canvas-down aria-label="Move selected block down">↓ Down</button>
                                <button type="button" class="studio-button" data-canvas-add>Add after</button>
                            </div>
                        </div>
                        <div class="visual-fields"></div>
                    </div>
                </div>
            </dialog>
        </template>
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
                        <div>
                            <span>Block preview</span>
                            <h2 id="studio-layout-title"></h2>
                        </div>
                        <button type="button" class="studio-button" data-layout-close autofocus>Close preview</button>
                    </header>
                    <p id="studio-layout-description"></p>
                    <div class="studio-layout-stage" tabindex="0" role="region" aria-label="Sample block">
                        <p role="status" data-layout-status>Loading preview…</p>
                        <iframe title="Sample block with your saved site settings" tabindex="-1" sandbox="allow-same-origin" referrerpolicy="no-referrer" hidden></iframe>
                    </div>
                    <footer>
                        <span>Sample content · Saved site settings</span>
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
<script src="/assets/block-studio.js?v=visual-canvas-1" defer></script>
<?php require __DIR__ . '/builder-outline-search.php'; ?>

<script src="/assets/builder-starter-reset.js?v=1" defer></script>
