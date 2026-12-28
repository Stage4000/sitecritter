<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/blog-layout' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$articles, $authUser, $blogLayout, $canEdit, $currentLayoutSnapshot] = $scope('articles', 'authUser', 'blogLayout', 'canEdit', 'currentLayoutSnapshot');
    [$layoutPath, $layoutRevision, $layoutSnapshot, $message, $notice] = $scope('layoutPath', 'layoutRevision', 'layoutSnapshot', 'message', 'notice');
    [$previewArticle, $savePaused, $service, $servicePath, $siteNavCurrentAttribute] = $scope('previewArticle', 'savePaused', 'service', 'servicePath', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('siteNavigationSection', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$servicePath = '/services/' . (int) $service['id'];
$layoutPath = $servicePath . '/builder/blog-layout';
$previewArticle = $articles[0] ?? null;
?>
<section class="site-workspace site-blog-layout" data-blog-layout data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-blog-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-blog-save-paused="<?= $savePaused ? 'true' : 'false' ?>">
    <p class="text-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Blog layout</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p id="blog-layout-help">Choose how saved articles look in private previews. Saving a layout does not publish your website.</p>

    <div class="alert alert-warning site-notice site-notice--warning" role="alert" data-blog-feedback<?= $notice === '' ? ' hidden' : '' ?>>
        <p class="mb-0" id="blog-layout-error"><?= e($notice) ?></p>
    </div>
    <p data-blog-current<?= $currentLayoutSnapshot === null ? ' hidden' : '' ?>><?php if ($currentLayoutSnapshot !== null): ?>Currently saved: <?= e(\App\Services\BlogLayoutSnapshot::LABELS[$currentLayoutSnapshot['values']['layout']]) ?>; author and topic <?= $currentLayoutSnapshot['values']['show_details'] ? 'shown' : 'hidden' ?>. Your choices remain below.<?php endif; ?></p>
    <section data-blog-recovery aria-labelledby="blog-layout-recovery-title"<?= !$savePaused ? ' hidden' : '' ?>>
        <h2 class="h5" id="blog-layout-recovery-title">How to finish saving</h2>
        <ol>
            <li>Keep this tab open. <a class="site-link" href="<?= e($layoutPath) ?>" target="_blank" rel="noopener noreferrer">Open saved layout in a new tab</a>.</li>
            <li>Compare the saved layout with your choices below. If the new tab already shows what you wanted, you do not need to save again.</li>
            <li>Apply only any remaining change in the new tab and choose Save layout there. Keep this copy open until the save is confirmed.</li>
        </ol>
    </section>

    <?php if (!$savePaused): ?>
        <form method="post" action="<?= e($layoutPath) ?>" data-blog-layout-form>
            <?= csrf_input() ?>
            <input type="hidden" name="layout_identity" value="<?= e($layoutSnapshot['identity']) ?>">
            <input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
    <?php endif; ?>
        <fieldset class="mb-3" aria-describedby="blog-layout-help blog-layout-status"<?= $savePaused ? ' disabled' : '' ?>>
            <legend class="h5 mb-3">Article style</legend>
            <label class="blog-layout-option card d-flex flex-row gap-3 align-items-start p-3 mb-2">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="reading" required<?= $blogLayout['layout'] === 'reading' ? ' checked' : '' ?>>
                <span><strong class="d-block">Reading</strong>Keep the headline, photo and story in a single column.</span>
            </label>
            <label class="blog-layout-option card d-flex flex-row gap-3 align-items-start p-3 mb-3">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="feature"<?= $blogLayout['layout'] === 'feature' ? ' checked' : '' ?>>
                <span><strong class="d-block">Photo feature</strong>Place the photo beside the headline on wider screens.</span>
            </label>
            <label class="blog-layout-option card d-flex flex-row gap-3 align-items-start p-3 mb-3">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="magazine"<?= $blogLayout['layout'] === 'magazine' ? ' checked' : '' ?>>
                <span><strong class="d-block">Magazine</strong>Give the first article extra space, followed by a compact grid. Use a wider photo and headline for each story.</span>
            </label>
            <label class="blog-layout-option card d-flex flex-row gap-3 align-items-start p-3 mb-3">
                <input class="form-check-input mt-1 flex-shrink-0" type="radio" name="layout" value="chronicle"<?= $blogLayout['layout'] === 'chronicle' ? ' checked' : '' ?>>
                <span><strong class="d-block">Chronicle</strong>Present stories as a numbered editorial sequence, with the headline and summary leading and an optional cover alongside.</span>
            </label>
            <label class="d-flex gap-3 align-items-center py-2 blog-layout-details">
                <input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="show_details" value="1"<?= $blogLayout['showDetails'] ? ' checked' : '' ?>>
                Show author and topic
            </label>
        </fieldset>
    <?php if (!$savePaused): ?>
            <button class="btn btn-primary" type="submit" style="min-height:44px">Save layout</button>
        </form>
    <?php endif; ?>
    <p class="mt-3" id="blog-layout-status" role="status" aria-live="polite"><?= $notice !== '' ? 'Your choices are not confirmed saved. Keep this copy open while you review them.' : 'Choose Save layout to keep changes, then open a saved preview.' ?></p>

    <div class="border-top mt-4 pt-3">
        <h2 class="h5">Preview with saved articles</h2>
        <p>Previews use saved choices. Save your layout before checking a change.</p>
        <a class="site-link" href="<?= e($layoutPath . '/preview') ?>">Preview article list</a>
        <?php if ($previewArticle !== null): ?>
            <p>The preview uses your saved layout and the latest saved version of this draft.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $previewArticle['id'] . '/preview') ?>">Preview <?= e((string) $previewArticle['title']) ?></a>
            <?php if ($previewArticle['category'] !== ''): ?>
                <a class="site-link" href="<?= e($layoutPath . '/preview?topic=' . rawurlencode($previewArticle['category'])) ?>">Preview topic archive</a>
            <?php endif; ?>
        <?php else: ?>
            <p>Save an article draft to see how this layout looks with your content.</p>
            <a class="site-link" href="<?= e($servicePath . '/articles/new') ?>">Write an article</a>
        <?php endif; ?>
    </div>
    <script type="application/json" data-blog-snapshot><?= json_encode($layoutSnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/assets/blog-layout-save.js?v=4" defer></script>
</section>
<style>
.site-blog-layout { overflow-wrap: anywhere; }
.site-blog-layout form { max-width: 48rem; }
.site-blog-layout [hidden] { display: none !important; }
.site-blog-layout .text-secondary { color: var(--dash-muted) !important; }
.site-blog-layout .blog-layout-option { cursor: pointer; border: 2px solid var(--dash-edge); }
.site-blog-layout .blog-layout-option:has(input:checked) { border-color: var(--dash-action); }
.site-blog-layout .blog-layout-option span { min-width: 0; }
.site-blog-layout .blog-layout-details { min-height: 48px; cursor: pointer; }
.site-blog-layout :is(a,button,input):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 4px; }
.site-blog-layout .btn-primary {
    --bs-btn-color: var(--dash-on-action); --bs-btn-bg: var(--dash-action); --bs-btn-border-color: var(--dash-action);
    --bs-btn-hover-color: var(--dash-on-action); --bs-btn-hover-bg: var(--dash-action-hover); --bs-btn-hover-border-color: var(--dash-action-hover);
    --bs-btn-active-color: var(--dash-on-action); --bs-btn-active-bg: var(--dash-action); --bs-btn-active-border-color: var(--dash-action);
}
.site-blog-layout .form-check-input { appearance: auto; background-image: none !important; accent-color: var(--dash-action); width: 1.25em; height: 1.25em; }
@media (forced-colors: active) { .site-blog-layout :is(a,button,input):focus-visible { outline-color: Highlight; } }
</style>
