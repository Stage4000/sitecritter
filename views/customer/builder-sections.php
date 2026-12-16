<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-sections' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $basePath, $canEdit, $errors, $hasMessage] = $scope('authUser', 'basePath', 'canEdit', 'errors', 'hasMessage');
    [$isolatedSiteNavigationSection, $message, $nextBefore, $notice, $savedSection] = $scope('isolatedSiteNavigationSection', 'message', 'nextBefore', 'notice', 'savedSection');
    [$search, $sectionBack, $sectionBase, $sectionCurrent, $sectionDescription] = $scope('search', 'sectionBack', 'sectionBase', 'sectionCurrent', 'sectionDescription');
    [$sectionError, $sectionHasSearch, $sectionPrimary, $sectionTitle, $sections] = $scope('sectionError', 'sectionHasSearch', 'sectionPrimary', 'sectionTitle', 'sections');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $website, $workspaceArticleIndex] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'website', 'workspaceArticleIndex');
    [$workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex] = $scope('workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex');
    [$workspaceSection] = $scope('workspaceSection');
    [$before, $sectionCues] = $scope('before', 'sectionCues');
}

$sectionHasSearch = (string) ($search ?? '') !== '';
$sectionFirst = $basePath . ($sectionHasSearch ? '?' . http_build_query(['q' => $search]) : '');
$sectionTitle = 'My sections';
$sectionCurrent = 'library';
$sectionPrimary = ['href' => $basePath . '/capture', 'label' => 'Save a section'];
?>
<section class="site-workspace section-library">
    <?php require __DIR__ . '/partials/builder-sections-header.php'; ?>

    <?php if ($sections !== [] || $sectionHasSearch || isset($before)): ?>
        <form class="section-search" method="get" role="search" action="<?= e($basePath) ?>">
            <label for="section-search">Find a saved section</label>
            <div>
                <input class="form-control" type="search" id="section-search" name="q" value="<?= e($search ?? '') ?>" maxlength="80" aria-describedby="section-search-help">
                <button class="btn btn-outline-primary" type="submit">Search sections</button>
            </div>
            <p class="section-muted" id="section-search-help">Search by name, heading, section type or original page title.</p>
        </form>
    <?php endif; ?>

    <?php if ($sections === []): ?>
        <div class="section-empty">
            <img src="/assets/scenes/sitecritter-builder-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy" decoding="async">
            <div>
                <?php if (isset($before)): ?>
                    <h2>No more saved sections</h2>
                    <a class="section-link" href="<?= e($sectionFirst) ?>">Newest sections</a>
                <?php elseif ($sectionHasSearch): ?>
                    <h2>No sections match</h2>
                    <p>Try a shorter phrase or the title of the page you saved it from.</p>
                    <a class="section-link" href="<?= e($basePath) ?>">Show all sections</a>
                <?php else: ?>
                    <h2>A good section is worth keeping</h2>
                    <p>Start with an introduction, services list or contact form from a saved public page. Your original page stays as it is.</p>
                    <a class="section-link" href="<?= e($basePath . '/capture') ?>">Choose a saved page</a>
                <?php endif; ?>
            </div>
        </div>
    <?php else: ?>
        <div class="section-results">
            <p>Showing <strong><?= count($sections) ?></strong> <?= count($sections) === 1 ? 'section' : 'sections' ?> · <?= isset($before) ? 'Older entries' : 'Newest first' ?></p>
            <?php if ($sectionHasSearch): ?><a class="section-link" href="<?= e($basePath) ?>">Show all sections</a><?php endif; ?>
        </div>
        <ul class="section-grid" aria-label="Saved sections">
            <?php foreach ($sections as $savedSection):
                $entry = $basePath . '/' . (int) $savedSection['id'];
                $cue = $sectionCues[$savedSection['id']] ?? [];
                $sectionType = $savedSection['type'];
                $sectionLabel = $savedSection['name'];
                $originId = 'section-origin-' . (int) $savedSection['id'];
                $previewPath = $entry . '/preview?' . http_build_query(['revision' => $savedSection['revision']]);
            ?>
                <li class="section-card section-choice">
                    <?php require __DIR__ . '/partials/builder-section-cue.php'; ?>
                    <h2><a href="<?= e($entry) ?>"><?= e($sectionLabel) ?></a></h2>
                    <?php if ($savedSection['heading'] !== '' && $savedSection['heading'] !== $sectionLabel): ?>
                        <p class="section-heading"><?= e($savedSection['heading']) ?></p>
                    <?php endif; ?>
                    <p class="section-origin" id="<?= e($originId) ?>">From <strong><?= e($savedSection['sourceTitle']) ?></strong><br>
                        Section <?= (int) $savedSection['sourcePosition'] + 1 ?> · Saved revision <?= (int) $savedSection['sourceRevisionNumber'] ?></p>
                    <div class="section-choices">
                        <?php require __DIR__ . '/partials/builder-section-trigger.php'; ?>
                        <a class="section-link" data-section-detail="Manage section" href="<?= e($entry) ?>" aria-describedby="<?= e($originId) ?>"><span>Preview and manage</span><span class="visually-hidden"> <?= e($sectionLabel) ?></span></a>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php require __DIR__ . '/partials/builder-section-browser.php'; ?>
        <?php if (isset($before) || isset($nextBefore)): ?>
            <nav class="section-actions" aria-label="Saved section pages">
                <?php if (isset($before)): ?><a class="section-link" href="<?= e($sectionFirst) ?>">Newest sections</a><?php endif; ?>
                <?php if (isset($nextBefore)): ?><a class="section-link" href="<?= e($basePath . '?' . http_build_query(['q' => $search ?? '', 'before' => $nextBefore])) ?>">Older sections</a><?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

    <aside class="section-notes" aria-label="Using your saved sections">
        <details class="section-help">
            <summary>How saved sections work</summary>
            <p>Save one section from a saved public page. In another page’s enhanced editor, choose <strong>Add block → My sections</strong> to insert an independent copy. Save and preview the page before publishing.</p>
            <p>Renaming or removing a library entry leaves page copies alone. The library works without JavaScript. Insertion needs the enhanced editor.</p>
            <p>Builder backups cover copies saved in pages. Library entries are excluded. Images remain references to the original files.</p>
        </details>
        <a class="section-link" href="<?= e($basePath) ?>/download">Download My sections reference (JSON)</a>
        <p class="section-muted">A private reference for names and layout data. It excludes photos and cannot restore or import entries.</p>
    </aside>
</section>
