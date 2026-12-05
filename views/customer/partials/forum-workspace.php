<?php
$forumWorkspaceBase = '/services/' . (int) $service['id'] . '/forum';
$forumWorkspaceSelected = $forumWorkspaceSection ?? 'categories';
$forumWorkspaceTabs = [
    'categories' => ['Categories', $forumCategoriesUrl ?? $forumWorkspaceBase],
    'threads' => ['All threads', $forumThreadsUrl ?? $forumWorkspaceBase . '/threads'],
    'reports' => ['Owner reports', $forumReportsUrl ?? $forumWorkspaceBase . '/reports'],
];
?>
<header class="site-module-header forum-workspace-header">
    <div>
        <p class="site-module-eyebrow">Forum <span aria-hidden="true">·</span> <?= e($website['name']) ?></p>
        <?php if (!empty($forumBackToWebsiteTools)): ?>
            <a class="site-workspace-home" href="/services/<?= (int) $service['id'] ?>#site-content-hub-heading">Back to website tools</a>
        <?php endif; ?>
        <h1<?= !empty($forumWorkspaceHeadingId) ? ' id="' . e($forumWorkspaceHeadingId) . '"' : '' ?>><?= e($forumWorkspaceTitle ?? 'Forum') ?></h1>
        <?php if (!empty($forumWorkspaceDescription)): ?><p class="site-module-description"><?= e($forumWorkspaceDescription) ?></p><?php endif; ?>
    </div>
    <?php if (!empty($forumWorkspaceAction) || !empty($forumWorkspaceTools)): ?>
        <div class="site-module-actions">
            <?php if (!empty($forumWorkspaceAction)): ?><a class="btn btn-primary" href="<?= e($forumWorkspaceAction['href']) ?>"><?= e($forumWorkspaceAction['label']) ?></a><?php endif; ?>
            <?php if (!empty($forumWorkspaceTools)): ?>
                <details class="site-module-tools">
                    <summary class="btn btn-outline-secondary">Forum tools <span aria-hidden="true">⌄</span></summary>
                    <div>
                        <?php foreach ($forumWorkspaceTools as $forumWorkspaceTool): ?>
                            <a class="site-link" href="<?= e($forumWorkspaceTool['href']) ?>"><?= e($forumWorkspaceTool['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </details>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</header>
<?php
// Navigation is presentation only and must not replace a caller's draft values.
(static function (array $forumWorkspaceContext): void {
    extract($forumWorkspaceContext, EXTR_SKIP);
    require __DIR__ . '/site-navigation.php';
})(get_defined_vars());
?>
<?php if (!empty($forumWorkspaceBack)): ?>
    <div class="forum-workspace-back"><a class="site-link" href="<?= e($forumWorkspaceBack['href']) ?>"><?= e($forumWorkspaceBack['label']) ?></a></div>
<?php endif; ?>
<nav class="site-module-tabs forum-workspace-tabs" aria-label="Forum workspace">
    <?php foreach ($forumWorkspaceTabs as $forumWorkspaceTab => [$forumWorkspaceTabLabel, $forumWorkspaceTabUrl]): ?>
        <a href="<?= e($forumWorkspaceTabUrl) ?>"<?= $forumWorkspaceSelected === $forumWorkspaceTab ? ' aria-current="page"' : '' ?>><?= e($forumWorkspaceTabLabel) ?></a>
    <?php endforeach; ?>
</nav>
<style>
.forum-workspace .forum-workspace-back { margin: 0 0 .5rem; }
.forum-workspace .forum-workspace-back .site-link { border: 0; padding: .4rem 0; font-size: .85rem; }
.forum-workspace :is(.forum-filter-panel,.forum-edit-panel,.forum-opening-message) { min-width: 0; margin-bottom: 1.25rem; }
.forum-workspace :is(.forum-filter-panel,.forum-edit-panel,.forum-opening-message) > summary { min-height: 44px; padding: .65rem 0; font-weight: 650; cursor: pointer; }
.forum-workspace :is(.forum-filter-panel,.forum-edit-panel,.forum-opening-message) > summary:focus-visible { outline: 3px solid var(--dash-action, #124a83); outline-offset: 3px; }
.forum-workspace .forum-filter-panel > form { margin-top: .5rem; }
.forum-workspace .forum-edit-panel { padding: 0 1.2rem; border: 1px solid var(--dash-edge, #dce3e9); border-radius: .75rem; background: var(--dash-surface, #fff); }
.forum-workspace .forum-edit-panel > form { margin: .5rem 0 1.2rem; }
.forum-workspace .forum-opening-message { border-block: 1px solid var(--dash-edge, #dce3e9); padding-block: .25rem; }
.forum-workspace .forum-opening-message > :last-child { margin-bottom: 1rem; }
.forum-workspace .forum-categories { margin-top: 0; padding-left: 0; }
.forum-workspace .forum-category { padding: 1.25rem; }
.forum-workspace .forum-category__heading h3 { font-size: 1.1rem; }
.forum-workspace .forum-category__actions { display: flex; gap: .6rem; flex-wrap: wrap; }
.forum-workspace .forum-category__actions a { min-height: 44px; }
@media (max-width: 767.98px) {
    .forum-workspace .forum-workspace-tabs { gap: .25rem .85rem; }
    .forum-workspace .forum-edit-panel { padding-inline: 1rem; }
}
</style>
