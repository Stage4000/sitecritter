<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/paid-member-detail' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$accessParams, $accessResultsEmpty, $accessSearch, $authUser, $canEdit] = $scope('accessParams', 'accessResultsEmpty', 'accessSearch', 'authUser', 'canEdit');
    [$hasMessage, $isolatedSiteNavigationSection, $message, $notice, $pm] = $scope('hasMessage', 'isolatedSiteNavigationSection', 'message', 'notice', 'pm');
    [$pmBackToMember, $pmBase, $pmDescription, $pmGroup, $pmGroupTitle] = $scope('pmBackToMember', 'pmBase', 'pmDescription', 'pmGroup', 'pmGroupTitle');
    [$pmPath, $pmPortalUrl, $pmResource, $pmTitle, $service] = $scope('pmPath', 'pmPortalUrl', 'pmResource', 'pmTitle', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor] = $scope('siteNavigationLinks', 'siteNavigationSection', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor');
    [$workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php $pmTitle = (string) $pm['member']['name']; $pmDescription = 'Member #' . (int) $pm['member']['id'] . ' · ' . ($pm['member']['removedAt'] === null ? 'Active member' : 'Removed member'); ?>
<div class="site-workspace paid-member-workspace">
<?php require __DIR__ . '/partials/paid-member-workspace.php'; ?>
<?php if ($pm['canChange']): ?><div class="pm-actions mb-3"><a class="btn btn-primary" href="<?= e($pmPath) ?>/access">Choose access</a><a class="btn btn-outline-primary" href="<?= e($pmPath) ?>/code">Review sign-in code</a></div><?php else: ?><div class="pm-panel"><h2>This member has been removed</h2><p>They cannot sign in or open protected content. To invite someone again, add a new member.</p><a class="site-link" href="<?= e($pmBase) ?>/members#pm-add">Add a member</a></div><?php endif; ?>
<?php
$accessSearch = $pm['accessSearch'] ?? '';
$accessParams = $accessSearch === '' ? [] : ['q'=>$accessSearch];
$accessResultsEmpty = $pm['currentPages'] === [] && $pm['currentPdfs'] === [] && $pm['history'] === [];
?>
<form method="get" action="<?= e($pmPath) ?>" class="pm-panel mb-3" role="search" aria-label="Search saved access">
    <label class="form-label" for="pm-access-search">Find a saved page or PDF by title</label>
    <div class="d-flex flex-wrap gap-2 align-items-center">
        <input class="form-control w-auto" type="search" id="pm-access-search" name="q" maxlength="120" value="<?= e($accessSearch) ?>">
        <button class="btn btn-outline-primary" type="submit" style="min-height:44px">Search access</button>
        <?php if ($accessSearch !== ''): ?><a class="site-link" href="<?= e($pmPath) ?>">Clear access search</a><?php endif; ?>
    </div>
    <p class="pm-caption mb-0">Search this member’s current and past access. Nothing changes when you search.</p>
</form>
<?php if ($accessSearch !== '' && $accessResultsEmpty): ?><p class="pm-panel" role="status"><?= $pm['before'] === null ? 'No saved access matches this title.' : 'No older saved access matches this title.' ?></p><?php endif; ?>
<?php if ($accessSearch === '' && $accessResultsEmpty && $pm['before'] === null && $pm['nextBefore'] === null && $pm['canChange']): ?><section class="pm-panel site-empty-state"><h2>Choose what this member can access</h2><p>Published private pages and standalone PDFs can be added together. A page’s attached PDF is included through that page.</p></section><?php endif; ?>
<div class="pm-two"><?php foreach (['currentPages' => 'Private pages', 'currentPdfs' => 'Standalone PDFs'] as $pmGroup => $pmGroupTitle): ?><section class="pm-panel" aria-label="<?= e($pmGroupTitle) ?>"><h2><?= e($pmGroupTitle) ?></h2><?php if ($pm[$pmGroup] === []): ?><p class="pm-caption">No current <?= $pmGroup === 'currentPages' ? 'page access' : 'standalone PDF access' ?> on this page.</p><?php else: ?><ul class="pm-list"><?php foreach ($pm[$pmGroup] as $pmResource): ?><li class="pm-row"><?php require __DIR__ . '/partials/paid-member-resource.php'; ?></li><?php endforeach; ?></ul><?php endif; ?></section><?php endforeach; ?></div>
<?php if ($pm['history'] !== []): ?><details class="pm-panel"<?= !empty($pm['before']) || $accessSearch !== '' ? ' open' : '' ?>><summary>Past and removed access</summary><ul class="pm-list"><?php foreach ($pm['history'] as $pmResource): ?><li class="pm-row"><?php require __DIR__ . '/partials/paid-member-resource.php'; ?></li><?php endforeach; ?></ul></details><?php endif; ?>
<?php if ($pm['before'] !== null): ?><a class="site-link mt-3" href="<?= e($pmPath . ($accessParams === [] ? '' : '?' . http_build_query($accessParams))) ?>">First matching access page</a><?php endif; ?>
<?php if ($pm['nextBefore'] !== null): ?><a class="site-link mt-3" href="<?= e($pmPath . '?' . http_build_query(['before' => $pm['nextBefore']] + $accessParams)) ?>">More saved access</a><?php endif; ?>
<?php if ($pmPortalUrl !== null): ?><details class="pm-panel"><summary>Member sign-in</summary><p>Share this link with this member. Send their one-time code separately.</p><label class="form-label" for="pm-portal">My access link</label><input class="form-control" id="pm-portal" readonly value="<?= e($pmPortalUrl) ?>"><p class="pm-caption mt-2">A sign-in code lasts 30 minutes or one use. A new code does not end an existing member session.</p><?php if ($pm['canIssueCode']): ?><a class="site-link" href="<?= e($pmPath) ?>/code">Review sign-in code</a><?php endif; ?></details><?php endif; ?>
<?php if ($pm['canChange']): ?><details class="pm-panel"><summary>Remove this member</summary><p>Stops this member from signing in or opening protected content. Existing access is checked on each request.</p><a class="btn btn-outline-danger" href="<?= e($pmPath) ?>/remove">Review member removal</a></details><?php endif; ?>
</div>
