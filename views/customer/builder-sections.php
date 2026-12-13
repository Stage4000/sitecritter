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
}
?><?php $sectionHasSearch=(string)($search??'')!=='';$sectionTitle='My sections';$sectionCurrent='library';$sectionPrimary=['href'=>$basePath.'/capture','label'=>'Save a section']; ?>
<section class="site-workspace section-library">
<?php require __DIR__.'/partials/builder-sections-header.php'; ?>
<details class="section-help"><summary>How saved sections work</summary><p>Save one section from a saved public page. In another page’s block picker, choose <strong>My sections</strong> to insert a copy. Edit and save that page as usual; publishing remains a separate step.</p><p>Copies are independent. Changing or deleting a library entry never changes a page. Inserting structured blocks needs the enhanced editor; this library works without JavaScript.</p><p>Unused library entries are not included in Builder backups. Copied content is covered only after the ordinary page save. Images remain references to this site’s media; they are not copied into a separate asset backup.</p></details>
<p><a class="section-link" href="<?= e($basePath) ?>/download">Download My sections reference (JSON)</a></p><p class="section-muted">Private snapshot of saved section names and layout data only. It does not include photos, a backup, or an import tool. Your library stays unchanged.</p>
<form class="section-search" method="get" action="<?= e($basePath) ?>"><label for="section-search">Find a saved section</label><div><input class="form-control" type="search" id="section-search" name="q" value="<?= e($search??'') ?>" maxlength="80"><button class="btn btn-outline-primary">Search sections</button></div></form>
<?php if($sections===[]): ?>
<div class="section-empty"><img src="/assets/scenes/sitecritter-builder-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy" decoding="async"><div><h2><?= $sectionHasSearch?'No sections match':'A good section is worth keeping' ?></h2><p><?= $sectionHasSearch?'Try another name, or return to all saved sections.':'Save a section you have already written, such as your services, contact form or frequently asked questions.' ?></p><a class="section-link" href="<?= e($sectionHasSearch?$basePath:$basePath.'/capture') ?>"><?= $sectionHasSearch?'Show all sections':'Choose a saved page' ?></a></div></div>
<?php else: ?>
<ul class="section-grid" aria-label="Saved sections"><?php foreach($sections as $savedSection): ?><li class="section-card"><p class="section-kicker"><?= e(ucfirst($savedSection['type'])) ?></p><h2><a href="<?= e($basePath.'/'.(int)$savedSection['id']) ?>"><?= e($savedSection['name']) ?></a></h2><?php if($savedSection['heading']!==''): ?><p><?= e($savedSection['heading']) ?></p><?php endif; ?><p class="section-muted">From <?= e($savedSection['sourceTitle']) ?> · saved page revision <?= e((string)$savedSection['sourceRevisionNumber']) ?></p><a class="section-link" href="<?= e($basePath.'/'.(int)$savedSection['id']) ?>">Preview and manage<span class="visually-hidden"> <?= e($savedSection['name']) ?></span></a></li><?php endforeach; ?></ul>
<?php endif; ?>
<?php if(($nextBefore??null)!==null): ?><a class="section-link" href="<?= e($basePath.'?'.http_build_query(['q'=>$search??'','before'=>$nextBefore])) ?>">Older sections</a><?php endif; ?>
</section>
