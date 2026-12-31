<?php
// Only page coordinates enter the picker. Read the selected content through
// page history with the same owner, site and revision checks as recovery.
$blockSources = [];
$blockScope = [
    (int) ($authUser['id'] ?? 0),
    (int) ($service['customer_id'] ?? $authUser['customer_id'] ?? 0),
    (int) ($service['id'] ?? 0),
    (int) ($website['id'] ?? 0),
];
$canReuse = $sectionLibraryAllowed && ($access_policy ?? null) === null && min($blockScope) > 0;
if ($canReuse) {
    foreach (($website['pages'] ?? []) as $savedPage) {
        if ((int) ($savedPage['website_id'] ?? 0) !== (int) $website['id']) {
            continue;
        }
        $sourceId = (int) ($savedPage['id'] ?? 0);
        $revisionId = (int) ($savedPage['current_revision_id'] ?? 0);
        $sourcePath = \App\Services\BuilderPageNavigation::href($savedPage['slug'] ?? null);
        if ($sourceId < 1 || $sourceId === (int) ($page['id'] ?? 0) || $revisionId < 1 || $sourcePath === null) {
            continue;
        }
        try {
            $sourceSchema = \App\Services\BuilderPageHistory::schema($savedPage['current_content_json'] ?? null);
        } catch (\App\Services\BuilderPageValidationException) {
            continue;
        }
        if ($sourceSchema['sections'] !== []) {
            $blockSources[] = [$sourceId, $revisionId, (string) $savedPage['title'], $sourcePath];
        }
    }
}
?>
<template data-block-selection>
    <?php if ($blockSources): ?>
        <button type="button" class="studio-button" data-copy-page-blocks aria-haspopup="dialog">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M5 17H3V3h14v2"/><rect x="7" y="7" width="14" height="14" rx="2"/><path d="M7 13h14m-9 0v8"/>
            </svg>
            Copy blocks
        </button>
    <?php endif; ?>
    <?php if ($canReuse): ?>
        <button type="button" class="studio-button" data-select-saved aria-haspopup="dialog">Select multiple sections</button>
    <?php endif; ?>
    <button type="button" class="studio-button" data-select-many title="Select multiple blocks" aria-label="Select multiple blocks" aria-haspopup="dialog">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
            <rect x="7" y="3" width="14" height="14" rx="3"/><path d="M3 8v10a3 3 0 0 0 3 3h10M10.5 10l2.4 2.5L17.5 8"/>
        </svg>
        <span>Select<span> multiple</span></span>
    </button>
    <dialog class="block-selection" aria-labelledby="selection-title" data-view="browse">
        <header class="selection-bar">
            <div class="selection-heading">
                <button type="button" data-selection-back aria-label="Back to Add block" title="Back to Add block">
                    <svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true">
                        <path d="M20 12H4m7-7-7 7 7 7"/>
                    </svg>
                </button>
                <h2 id="selection-title">Select blocks</h2>
            </div>
            <div role="group" aria-label="Selection views" class="selection-views">
                <button type="button" data-selection-view="browse" title="Browse starter blocks" aria-pressed="true">
                    <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M2 2h6v6H2zM12 2h6v6h-6zM2 12h6v6H2zM12 12h6v6h-6z"/>
                    </svg>
                    <span>Browse</span>
                </button>
                <?php if ($blockSources): ?>
                    <button type="button" data-selection-view="pages" title="My pages" aria-pressed="false">
                        <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
                            <path d="M4 2h8l4 4v12H4zM11 2v5h5M7 11h6m-6 3h4"/>
                        </svg>
                        <span>My pages</span>
                    </button>
                <?php endif; ?>
                <?php if ($canReuse): ?>
                    <button type="button" data-selection-view="saved" title="My sections" aria-pressed="false">
                        <svg width="17" height="17" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" aria-hidden="true">
                            <path d="M5 2.5h10v15L10 14l-5 3.5z"/>
                        </svg>
                        <span>My sections</span>
                    </button>
                <?php endif; ?>
                <button type="button" data-selection-view="preview" title="Preview" aria-pressed="false" disabled>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path d="M2 12s4-7 10-7 10 7 10 7-4 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>
                    </svg>
                    <span>Preview</span>
                </button>
                <button type="button" data-selection-view="order" title="Review selection" aria-pressed="false" aria-keyshortcuts="Control+Enter Meta+Enter"><span>Review</span> <span data-selection-count>0</span></button>
            </div>
            <p class="selection-context" data-selection-page></p>
        </header>
        <div class="selection-browser"></div>
        <?php if ($canReuse): ?>
            <section class="selection-saved" aria-label="Saved sections on this site" hidden
                     data-identity="<?= e(implode(':', $blockScope)) ?>">
                <header>
                    <label>
                        <span class="visually-hidden">Search saved sections by name, heading, type or page</span>
                        <input type="search" maxlength="80" autocomplete="off" data-saved-search
                               placeholder="Search" enterkeyhint="search">
                    </label>
                    <button type="button" class="studio-button" data-saved-refresh aria-label="Refresh saved sections" title="Refresh saved sections">
                        <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17 3v5h-5m5 0a7.3 7.3 0 1 0-.4 5"/>
                        </svg>
                    </button>
                    <a href="/services/<?= $blockScope[2] ?>/builder/sections" target="_blank" rel="noopener noreferrer"
                       data-saved-manage>Manage library <span class="visually-hidden">in another tab</span><span aria-hidden="true">↗</span></a>
                </header>
                <div class="saved-page">
                    <p role="status" data-saved-status></p>
                    <button type="button" class="studio-button" data-saved-retry hidden>Try again</button>
                    <button type="button" class="studio-button" data-saved-clear hidden>Clear search</button>
                    <button type="button" class="studio-button" data-saved-newer hidden>Newer</button>
                    <button type="button" class="studio-button" data-saved-older hidden>Older</button>
                </div>
                <div class="saved-grid" data-saved-list></div>
                <div class="saved-empty" data-saved-empty hidden>
                    <svg viewBox="0 0 116 80" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
                        <rect x="9" y="21" width="77" height="49" rx="7" fill="var(--canvas-glow)" transform="rotate(-10 9 21)"/>
                        <rect x="22" y="17" width="81" height="55" rx="7" fill="var(--studio-surface)"/>
                        <path d="M35 32h25M35 41h39M35 49h30" stroke-linecap="round"/>
                        <path d="M75 17v19l7-5 7 5V17zM35 57h19v6H35z" fill="var(--studio-accent)" stroke="var(--studio-accent)"/>
                    </svg>
                    <h3>Keep your best blocks handy</h3>
                    <p>Choose a block from a saved page, then refresh here to add it to your selection.</p>
                    <a href="/services/<?= $blockScope[2] ?>/builder/sections/capture" target="_blank" rel="noopener noreferrer">
                        Save a section <span class="visually-hidden">in another tab</span><span aria-hidden="true">↗</span>
                    </a>
                </div>
                <?php foreach (\App\Services\BuilderBlockStack::TYPES as $sectionType): ?>
                    <template data-saved-mark="<?= e($sectionType) ?>"><?php require __DIR__ . '/builder-section-cue.php'; ?></template>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
        <?php if ($blockSources): ?>
            <section class="selection-sources" aria-label="Copy blocks from saved pages" hidden
                     data-identity="<?= e(implode(':', $blockScope)) ?>">
                <header>
                    <label>
                        <span>Copy from</span>
                        <select data-source-picker>
                            <?php foreach ($blockSources as [$sourceId, $revisionId, $sourceTitle, $sourcePath]): ?>
                                <option value="<?= $sourceId ?>" data-revision="<?= $revisionId ?>" data-path="<?= e($sourcePath) ?>"
                                        data-title="<?= e($sourceTitle) ?>"><?= e($sourceTitle . ' · ' . $sourcePath) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button type="button" class="studio-button" data-source-switch aria-pressed="false">List</button>
                    <p data-source-count></p>
                </header>
                <div class="source-outline">
                    <label>
                        <span class="visually-hidden">Search blocks on this page</span>
                        <input type="search" data-source-search placeholder="Find a block" autocomplete="off" maxlength="160">
                    </label>
                    <div data-source-list></div>
                    <p data-source-empty hidden>No matching blocks. Try another search.</p>
                </div>
                <div class="source-paper">
                    <div class="visual-preview" data-source-preview></div>
                </div>
                <div class="source-feedback">
                    <p role="status" data-source-message></p>
                    <button type="button" class="studio-button" data-source-retry hidden>Try again</button>
                </div>
                <p class="source-hint">Choose blocks to copy. The original page stays the same.</p>
            </section>
        <?php endif; ?>
        <section class="selection-canvas" aria-label="Page with selected blocks" hidden>
            <div class="selection-size">
                <span data-selection-width></span>
                <div role="group" aria-label="Preview width">
                    <button type="button" data-selection-size="fit" aria-pressed="true">Fit</button>
                    <button type="button" data-selection-size="1200" aria-pressed="false">Desktop</button>
                    <button type="button" data-selection-size="768" aria-pressed="false">Tablet</button>
                    <button type="button" data-selection-size="390" aria-pressed="false">Phone</button>
                </div>
            </div>
            <div class="visual-preview" data-selection-preview aria-busy="false"></div>
            <p class="selection-missing" role="status" hidden>This block needs content to appear in the preview.</p>
            <div class="selection-notice" hidden>
                <p role="status" data-selection-message></p>
                <button type="button" class="studio-button" data-selection-retry hidden>Try again</button>
            </div>
            <div class="selection-placement">
                <div role="group" aria-label="Insertion point" data-selection-stepper>
                    <button type="button" class="studio-button" data-selection-earlier
                            aria-label="Move insertion point up" title="Move insertion point up">
                        <svg width="18" height="18" aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 3h12M5 12l5-5 5 5m-5-5v10"/>
                        </svg>
                    </button>
                    <span role="status" aria-atomic="true" data-selection-location></span>
                    <button type="button" class="studio-button" data-selection-later
                            aria-label="Move insertion point down" title="Move insertion point down">
                        <svg width="18" height="18" aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 17h12M5 8l5 5 5-5m-5 5V3"/>
                        </svg>
                    </button>
                </div>
                <button type="button" class="studio-button studio-primary" data-selection-continue>
                    Review &amp; add
                    <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 10h14m-6-6 6 6-6 6"/>
                    </svg>
                </button>
            </div>
        </section>
        <aside class="selection-panel" aria-label="Block order">
            <header>
                <h3>Your selection</h3>
                <span data-selection-limit></span>
                <p class="selection-shortcuts" hidden>Press Ctrl+Enter or ⌘+Enter to jump here. Use Alt+↑ or Alt+↓ to move a block.</p>
            </header>
            <div class="selection-empty">
                <svg width="178" height="119" viewBox="0 0 178 119" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="18" y="20" width="130" height="75" rx="16" fill="var(--canvas-glow)" stroke="none" transform="rotate(-10 83 57)"/>
                    <g stroke="var(--studio-accent)">
                        <path d="M16 42v9m-4-4.5h8m125-30v12m-6-6h12M32 89l2 2 3-3M132 88h11m-5.5-5.5v11"/>
                        <circle cx="158" cy="62" r="3"/>
                    </g>
                    <rect x="42" y="11" width="86" height="43" rx="6" fill="var(--studio-surface)"/>
                    <path d="M53 25h27m-27 6h18m-18 10h11"/>
                    <rect x="91" y="20" width="27" height="25" rx="3" fill="var(--canvas-glow)"/>
                    <path d="m91 40 10-10 7 7 4-4 6 6"/>
                    <rect x="42" y="62" width="86" height="43" rx="6" fill="var(--studio-surface)"/>
                    <rect x="51" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <rect x="76" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <rect x="101" y="71" width="18" height="12" rx="2" fill="var(--canvas-glow)"/>
                    <path d="M51 90h15m10 0h15m10 0h15M51 95h10m15 0h10m15 0h10"/>
                    <circle cx="129" cy="57" r="14" fill="var(--studio-accent)" stroke="none"/>
                    <path d="m122 57 5 5 9-10" stroke="var(--studio-active)" stroke-width="2.6"/>
                </svg>
                <h4>Choose your first block</h4>
                <p>Mix blocks from any category, put them in order and preview them on your page.</p>
                <button type="button" data-selection-browse class="studio-button">Browse blocks</button>
            </div>
            <ol class="selection-list" aria-label="Selected blocks" aria-keyshortcuts="Control+Enter Meta+Enter" hidden></ol>
            <footer>
                <label for="selection-position">Where to add the blocks</label>
                <select id="selection-position"></select>
                <p data-selection-help id="selection-help">Your draft stays as it is until you add the blocks.</p>
                <button type="button" class="studio-button studio-primary" data-selection-add aria-describedby="selection-help" disabled>Add blocks</button>
            </footer>
        </aside>
        <p data-selection-status class="visually-hidden" role="status"></p>
        <dialog data-selection-discard aria-labelledby="discard-title">
            <h3 id="discard-title">Discard your selection?</h3>
            <p>The blocks you picked will be cleared. Your page will stay as it is.</p>
            <div>
                <button class="studio-button" type="button" data-selection-keep autofocus>Keep selecting</button>
                <button class="studio-button studio-primary" type="button" data-selection-leave>Discard selection</button>
            </div>
        </dialog>
    </dialog>
</template>
