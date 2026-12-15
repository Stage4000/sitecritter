<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-appearance-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $canEdit, $forumAccent, $forumBackToWebsiteTools, $forumCategoriesUrl] = $scope('authUser', 'canEdit', 'forumAccent', 'forumBackToWebsiteTools', 'forumCategoriesUrl');
    [$forumFontPair, $forumPath, $forumReportsUrl, $forumThreadsUrl, $forumWorkspaceAction] = $scope('forumFontPair', 'forumPath', 'forumReportsUrl', 'forumThreadsUrl', 'forumWorkspaceAction');
    [$forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId, $forumWorkspaceSection] = $scope('forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId', 'forumWorkspaceSection');
    [$forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl, $forumWorkspaceTabs] = $scope('forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl', 'forumWorkspaceTabs');
    [$forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools, $hasMessage, $id] = $scope('forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage', 'id');
    [$isolatedSiteNavigationSection, $kind, $message, $sample, $sampleCopy] = $scope('isolatedSiteNavigationSection', 'kind', 'message', 'sample', 'sampleCopy');
    [$sampleHtml, $sampleLink, $sampleRenderer, $sampleScreens, $sampleSite] = $scope('sampleHtml', 'sampleLink', 'sampleRenderer', 'sampleScreens', 'sampleSite');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $website, $workspaceArticleIndex] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
}
?><?php
/** Private synthetic samples rendered by the same class as a checked public Forum copy. */
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$sampleSite = ['name' => (string) $website['name'], 'accent' => (string) $forumAccent];
if ($forumFontPair !== 'original') {
    $sampleSite['fontPair'] = $forumFontPair;
}
$sampleCopy = [
    'schema' => $forumFontPair === 'original' ? 1 : 2,
    'site' => $sampleSite,
    'categories' => [
        ['id' => 1, 'name' => 'Introductions', 'description' => 'Meet the people behind this community and start with a question.'],
        ['id' => 2, 'name' => 'Ideas & updates', 'description' => 'Follow what is new and share what you would like to see next.'],
    ],
    'threads' => [
        ['id' => 1, 'categoryId' => 1, 'title' => 'Welcome to the community', 'body' => "Introduce yourself and share a question.\n\nThis is sample text, not a saved discussion."],
        ['id' => 2, 'categoryId' => 2, 'title' => 'What should we explore next?', 'body' => 'Tell us which topics would help you most.'],
    ],
];
$sampleRenderer = new \App\Services\ForumPublicRenderer();
$sampleLink = static fn (string $kind, ?int $id): string => '#sample-' . $kind;
$sampleScreens = [
    ['kind' => 'index', 'id' => null, 'heading' => 'Sample forum index', 'frame' => 'sample-index'],
    ['kind' => 'category', 'id' => 1, 'heading' => 'Sample category view', 'frame' => 'sample-category'],
    ['kind' => 'thread', 'id' => 1, 'heading' => 'Sample thread: Welcome to the community', 'frame' => 'sample-thread'],
];
?>
<div class="site-workspace forum-workspace forum-appearance-preview" style="--accent:<?= e($forumAccent) ?>">
    <?php
    $forumWorkspaceTitle = 'Forum appearance preview';
    $forumWorkspaceDescription = 'See the public reading design with your saved website accent and typography. These examples use sample discussions only.';
    $forumWorkspaceSection = 'appearance';
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <p class="forum-section-context">Preview for <?= e((string) $website['name']) ?>. No actual categories, threads, replies, reports or members are shown.</p>
    <nav aria-label="Appearance preview actions">
        <a class="site-link" href="/services/<?= (int) $service['id'] ?>/builder" target="_blank" rel="noopener">Edit design in Builder (new tab)</a>
        <a class="site-link" href="<?= e($forumPath) ?>">Manage community</a>
        <a class="site-link" href="<?= e($forumPath) ?>">Close preview</a>
    </nav>
    <details class="forum-opening-message">
        <summary>About this preview</summary>
        <p>The frames show the same reading layout used by published discussions. The text is synthetic and no changes are saved or published here. Sample links move between the three examples below.</p>
        <p>Builder controls the saved accent and typography. Manage community handles categories, discussions and moderation.</p>
    </details>
    <nav aria-label="Sample screens">
        <a class="site-link" href="#sample-index">Sample index</a>
        <a class="site-link" href="#sample-category">Sample category</a>
        <a class="site-link" href="#sample-thread">Sample thread</a>
    </nav>
    <?php foreach ($sampleScreens as $sample): ?>
        <?php $sampleHtml = str_replace('<head>', '<head><base target="_parent">', $sampleRenderer->render($sampleCopy, $sampleLink, $sample['kind'], $sample['id'], ['backUrl' => '#sample-index'])); ?>
        <section id="<?= e($sample['frame']) ?>" tabindex="-1" aria-labelledby="<?= e($sample['frame']) ?>-heading" class="my-4">
            <h2 class="h4" id="<?= e($sample['frame']) ?>-heading"><?= e($sample['heading']) ?></h2>
            <iframe title="<?= e($sample['heading']) ?> public reading sample" sandbox="allow-top-navigation-by-user-activation" loading="lazy" style="display:block;width:100%;height:34rem;border:1px solid var(--bs-border-color,#cbd6de);border-radius:1rem;background:#fff" srcdoc="<?= e($sampleHtml) ?>"></iframe>
        </section>
    <?php endforeach; ?>
</div>
