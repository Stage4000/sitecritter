<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/blog-layout' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$blogAccent, $layoutStory] = $scope('blogAccent', 'layoutStory');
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
$recentArticles = array_slice($articles, 0, 3);
$previewArticle = $recentArticles[0] ?? null;
$descriptions = [
    'reading' => 'One column for focused reading.',
    'feature' => 'Photo and title side by side.',
    'magazine' => 'A lead story above a grid.',
    'chronicle' => 'A numbered list with side photos.',
    'lookbook' => 'Gallery with wide story covers.',
];
$examplePath = isset($layoutStory) ? $layoutPath . '?story=' . (int) $layoutStory : $layoutPath;
?>
<section class="site-workspace site-blog-layout" data-blog-layout data-workspace-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-blog-unsaved="<?= $notice !== '' ? 'true' : 'false' ?>" data-blog-save-paused="<?= $savePaused ? 'true' : 'false' ?>">
    <p class="text-secondary mb-1"><?= e((string) $website['name']) ?></p>
    <h1>Blog layout</h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <p id="blog-layout-help">Choose one style for your whole blog. Saving updates private previews and future releases without publishing.</p>
    <?php if (isset($layoutStory) && $previewArticle !== null): ?>
        <p class="blog-layout-context">
            <span>Trying layouts with <strong><bdi><?= e((string) $previewArticle['title']) ?></bdi></strong></span>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $layoutStory . '/preview') ?>">Back to story preview</a>
        </p>
    <?php endif; ?>

    <div class="alert alert-warning site-notice site-notice--warning" role="alert" data-blog-feedback<?= $notice === '' ? ' hidden' : '' ?>>
        <p class="mb-0" id="blog-layout-error"><?= e($notice) ?></p>
    </div>
    <p data-blog-current<?= $currentLayoutSnapshot === null ? ' hidden' : '' ?>><?php if ($currentLayoutSnapshot !== null): ?>Currently saved: <?= e(\App\Services\BlogLayoutSnapshot::LABELS[$currentLayoutSnapshot['values']['layout']]) ?>; author and topic <?= $currentLayoutSnapshot['values']['show_details'] ? 'shown' : 'hidden' ?>. Your choices remain below.<?php endif; ?></p>
    <section data-blog-recovery aria-labelledby="blog-layout-recovery-title"<?= !$savePaused ? ' hidden' : '' ?>>
        <h2 class="h5" id="blog-layout-recovery-title">How to finish saving</h2>
        <ol>
            <li>Keep this tab open. <a class="site-link" href="<?= e($examplePath) ?>" target="_blank" rel="noopener noreferrer">Open saved layout in a new tab</a>.</li>
            <li>Compare the saved layout with your choices below. If the new tab already shows what you wanted, you do not need to save again.</li>
            <li>Apply only any remaining change in the new tab and choose Save layout there. Keep this copy open until the save is confirmed.</li>
        </ol>
    </section>

    <div class="blog-layout-workbench">
        <div class="blog-layout-choices" id="blog-choices" tabindex="-1">
        <?php if (!$savePaused): ?>
            <form method="post" action="<?= e($examplePath) ?>" data-blog-layout-form>
                <?= csrf_input() ?>
                <input type="hidden" name="layout_identity" value="<?= e($layoutSnapshot['identity']) ?>">
                <input type="hidden" name="revision" value="<?= e($layoutRevision) ?>">
        <?php endif; ?>
            <fieldset class="mb-3" aria-describedby="blog-layout-help blog-layout-status"<?= $savePaused ? ' disabled' : '' ?>>
                <legend class="h5 mb-3">Article style</legend>
                <?php foreach (\App\Services\BlogLayoutSnapshot::LABELS as $variant => $name): ?>
                    <label class="blog-layout-option">
                        <span class="blog-sketch blog-sketch-<?= e($variant) ?>" aria-hidden="true"><i></i><i></i><i></i></span>
                        <input class="form-check-input" type="radio" name="layout" value="<?= e($variant) ?>"<?= $variant === 'reading' ? ' required' : '' ?><?= $blogLayout['layout'] === $variant ? ' checked' : '' ?>>
                        <span><strong class="d-block"><?= e($name) ?></strong><?= e($descriptions[$variant]) ?></span>
                    </label>
                <?php endforeach; ?>
                <label class="d-flex gap-3 align-items-center py-2 blog-layout-details">
                    <input class="form-check-input m-0 flex-shrink-0" type="checkbox" name="show_details" value="1"<?= $blogLayout['showDetails'] ? ' checked' : '' ?>>
                    Show author and topic
                </label>
            </fieldset>
        <?php if (!$savePaused): ?>
                <div class="blog-layout-actions">
                    <button class="btn btn-primary" type="submit" style="min-height:44px">Save layout</button>
                    <button class="btn btn-outline-secondary" type="button" data-blog-restore hidden>Undo layout changes</button>
                </div>
            </form>
        <?php endif; ?>
            <p class="mt-3" id="blog-layout-status" role="status" aria-live="polite"><?= $notice !== '' ? 'Your choices are not confirmed saved. Keep this copy open while you review them.' : 'Choose Save layout to keep changes, then open a saved preview.' ?></p>

            <a class="site-link blog-layout-jump" href="#blog-layout-example">See this layout</a>
        </div>
        <?php require __DIR__ . '/partials/blog-layout-example.php'; ?>
    </div>
    <div class="blog-layout-saved border-top mt-4 pt-3">
        <h2 class="h5">Preview with saved articles</h2>
        <p>These full previews use your last saved layout. Save changes above to include them.</p>
        <div class="blog-layout-links">
            <a class="site-link" href="<?= e($layoutPath . '/preview') ?>">Preview article list</a>
            <?php if ($previewArticle !== null): ?>
                <?php foreach ($recentArticles as $savedArticle): ?>
                    <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $savedArticle['id'] . '/preview') ?>">Preview <?= e((string) $savedArticle['title']) ?></a>
                <?php endforeach; ?>
                <?php if ($previewArticle['category'] !== ''): ?>
                    <a class="site-link" href="<?= e($layoutPath . '/preview?topic=' . rawurlencode($previewArticle['category'])) ?>">Preview topic archive</a>
                <?php endif; ?>
            <?php else: ?>
                <p>Save an article draft to see how this layout looks with your content.</p>
                <a class="site-link" href="<?= e($servicePath . '/articles/new') ?>">Write an article</a>
            <?php endif; ?>
        </div>
    </div>
    <script type="application/json" data-blog-snapshot><?= json_encode($layoutSnapshot, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="/assets/blog-layout-save.js?v=5" defer></script>
</section>
<style>
.site-blog-layout { overflow-wrap: anywhere; }
<?php readfile(dirname(__DIR__, 2) . '/public/assets/blog-layout-studio.css'); ?>
.site-blog-layout [hidden] { display: none !important; }
.site-blog-layout .text-secondary { color: var(--dash-muted) !important; }
.site-blog-layout .blog-layout-details { min-height: 48px; cursor: pointer; }
.site-blog-layout :is(a,button,input,select):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 4px; }
.site-blog-layout .btn-primary {
    --bs-btn-color: var(--dash-on-action); --bs-btn-bg: var(--dash-action); --bs-btn-border-color: var(--dash-action);
    --bs-btn-hover-color: var(--dash-on-action); --bs-btn-hover-bg: var(--dash-action-hover); --bs-btn-hover-border-color: var(--dash-action-hover);
    --bs-btn-active-color: var(--dash-on-action); --bs-btn-active-bg: var(--dash-action); --bs-btn-active-border-color: var(--dash-action);
}
.site-blog-layout .form-check-input { appearance: auto; background-image: none !important; accent-color: var(--dash-action); width: 1.25em; height: 1.25em; }
@media (forced-colors: active) { .site-blog-layout :is(a,button,input,select):focus-visible { outline-color: Highlight; } }
</style>
