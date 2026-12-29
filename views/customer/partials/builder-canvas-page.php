<?php
// Moving an existing homepage requires the two-page confirmation in Builder.
$canvasHome = 'available';
foreach (($website['pages'] ?? []) as $canvasPage) {
    if (($canvasPage['slug'] ?? null) !== '/' && empty($canvasPage['is_homepage'])) {
        continue;
    }
    if ((int) ($canvasPage['id'] ?? 0) !== (int) ($page['id'] ?? 0)) {
        $canvasHome = 'other';
        break;
    }
    if (($canvasPage['slug'] ?? null) === '/' && !empty($canvasPage['is_homepage'])) {
        $canvasHome = 'current';
    }
}
?>
<section data-visual-page data-home="<?= e($canvasHome) ?>" aria-labelledby="visual-page-heading" hidden>
    <div class="visual-page-head">
        <button type="button" data-page-back aria-label="Back to block settings" title="Back to block settings">
            <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m15 6-6 6 6 6"/></svg>
        </button>
        <h3 id="visual-page-heading">Page settings</h3>
    </div>
    <div class="visual-page-body">
        <div class="visual-page-group">
            <label class="studio-field">
                <span class="studio-label">Page title</span>
                <input type="text" data-page-field="title" required autocomplete="off">
            </label>
            <label class="studio-field">
                <span class="studio-label">Page address</span>
                <input type="text" data-page-field="slug" placeholder="/about" required autocomplete="off"
                       autocapitalize="none" spellcheck="false" aria-describedby="visual-address-help">
            </label>
            <p id="visual-address-help" role="status"></p>
            <button type="button" data-address-suggestion hidden></button>
            <label class="visual-page-switch">
                Set as homepage
                <input type="checkbox" data-page-field="is_homepage" aria-describedby="visual-address-help">
            </label>
            <label class="visual-page-switch">
                Show in site menu
                <input type="checkbox" data-page-field="hide_from_navigation" aria-describedby="visual-menu-help">
            </label>
            <p id="visual-menu-help" hidden></p>
            <?php if ($sectionLibraryAllowed): ?>
                <button type="button" data-site-header class="studio-button" aria-haspopup="dialog">Header &amp; menu</button>
                <button type="button" data-site-footer class="studio-button" aria-haspopup="dialog">Site footer</button>
                <button type="button" data-site-styles class="studio-button" aria-haspopup="dialog">Site styles</button>
                <button type="button" data-site-icon class="studio-button" aria-haspopup="dialog">Site icon</button>
                <?php if ($canvasHasHistory): ?>
                    <button type="button" data-history-open class="studio-button" aria-haspopup="dialog">Page history</button>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <?php $headerAccent = false; require __DIR__ . '/builder-accent-controls.php'; ?>
        <p data-site-color-note hidden>Site styles use <strong></strong> on every page. Your page accent stays saved for later.</p>
        <?php require __DIR__ . '/builder-share-card.php'; ?>
        <details class="visual-page-search visual-page-disclosure">
            <summary>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                Search listing
            </summary>
            <div class="visual-page-group">
                <label class="studio-field">
                    <span class="studio-label">Search title</span>
                    <input type="text" data-page-field="seo_title" autocomplete="off" aria-describedby="visual-search-help">
                </label>
                <p id="visual-search-help" data-search-suffix="<?= e($siteTitleSuffix) ?>"><?php if ($siteTitleSuffix !== ''): ?>Leave blank to use the page title and site suffix. A custom title replaces both.<?php else: ?>Leave blank to use the page title.<?php endif; ?></p>
                <label class="studio-field">
                    <span class="studio-label">Search description</span>
                    <textarea data-page-field="seo_description" rows="3" autocomplete="off"
                              placeholder="<?= e(trim((string) ($website['theme']['default_seo_description'] ?? ''))) ?>"></textarea>
                </label>
                <label class="visual-page-switch">
                    Ask search engines to skip this page
                    <input type="checkbox" data-page-field="exclude_from_search" aria-describedby="visual-listing-help">
                </label>
                <p id="visual-listing-help">Search preferences apply after publishing. They don’t make the page private.</p>
                <figure class="visual-page-result" hidden>
                    <figcaption>Example listing</figcaption>
                    <span class="visual-result-site">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg>
                        <span><?= e((string) ($website['name'] ?? '')) ?> <bdi data-page-result-path></bdi></span>
                    </span>
                    <strong data-page-result-title></strong>
                    <span data-page-result-description></span>
                </figure>
            </div>
        </details>
        <?php if ($sectionLibraryAllowed && !empty($siteNavigationGroupLinks['content'])): ?>
            <details class="visual-page-disclosure" data-website-tools>
                <summary>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/>
                        <rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>
                    </svg>
                    Manage content
                </summary>
                <p id="visual-content-note">Opens in a new tab. Your design stays here.</p>
                <?php
                // Use only destinations offered by this website's navigation.
                foreach ([
                    'messages' => ['Form inbox', 'Read messages and enquiries', 'inbox|form inbox|form messages|messages|form submissions'],
                    'articles' => ['Blog articles', 'Write posts and review drafts', 'blog|blog articles|blog posts|write a post|new post|articles'],
                    'products' => ['Store products', 'Edit the catalog and variants', 'store|store products|manage products|product catalog|online store'],
                    'forum' => ['Forum', 'Manage discussions and replies', 'forum|discussions|forum discussions'],
                    'paid-access' => ['Paid access', 'Review offers and access settings', 'paid access|paid offers|access settings'],
                ] as $toolKey => [$toolTitle, $toolHint, $toolSearch]):
                    if (!isset($siteNavigationGroupLinks['content'][$toolKey])) { continue; }
                ?>
                    <a href="<?= e($siteNavigationBase . $siteNavigationItems[$toolKey][0]) ?>" target="_blank" rel="noopener"
                       data-tool-search="<?= e($toolSearch) ?>"
                       aria-labelledby="visual-tool-<?= e($toolKey) ?>" aria-describedby="visual-hint-<?= e($toolKey) ?> visual-content-note">
                        <strong id="visual-tool-<?= e($toolKey) ?>"><?= e($toolTitle) ?></strong>
                        <small id="visual-hint-<?= e($toolKey) ?>"><?= e($toolHint) ?></small>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M8 4H4v12h12v-4M11 3h6v6m0-6-8 8"/>
                        </svg>
                    </a>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <button type="button" data-sample-open="setup" aria-haspopup="dialog" hidden>
            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h13v4m-7-4v15H6m6-4 7-7 3 3-7 7-4 1z"/></svg>
            Personalize text
        </button>
        <button type="button" data-find-open aria-haspopup="dialog" hidden>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="9" r="6"/><path d="m13.5 13.5 6 6M3 20h8m-3-3 3 3-3 3"/></svg>
            Find &amp; replace
        </button>
        <button type="button" data-links-open aria-haspopup="dialog" hidden>
            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a4.8 4.8 0 0 0 7 .2l3.3-3.3a4.7 4.7 0 0 0-6.6-6.6L11.8 5M14 11a4.8 4.8 0 0 0-7-.2l-3.3 3.3a4.7 4.7 0 0 0 6.6 6.6l1.9-1.9"/></svg>
            Review button links
        </button>
        <button type="button" data-images-open aria-haspopup="dialog" hidden>
            <svg width="20" height="20" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="m4 18 4-4 3 3 5-6 5 5"/></svg>
            Review page images
        </button>
        <button type="button" data-page-advanced>
            Open full page editor
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
        </button>
    </div>
</section>
<?php require __DIR__ . '/builder-canvas-find.php'; ?>
