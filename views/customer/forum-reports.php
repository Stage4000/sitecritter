<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forum-reports' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $before, $canEdit, $categoryQuery, $cursorKey] = $scope('authUser', 'before', 'canEdit', 'categoryQuery', 'cursorKey');
    [$detailQuery, $detailSuffix, $direction, $filterPath, $firstPage] = $scope('detailQuery', 'detailSuffix', 'direction', 'filterPath', 'firstPage');
    [$forumBackToWebsiteTools, $forumCategoriesUrl, $forumPath, $forumReportsUrl, $forumThreadsUrl] = $scope('forumBackToWebsiteTools', 'forumCategoriesUrl', 'forumPath', 'forumReportsUrl', 'forumThreadsUrl');
    [$forumWorkspaceAction, $forumWorkspaceBack, $forumWorkspaceBase, $forumWorkspaceDescription, $forumWorkspaceHeadingId] = $scope('forumWorkspaceAction', 'forumWorkspaceBack', 'forumWorkspaceBase', 'forumWorkspaceDescription', 'forumWorkspaceHeadingId');
    [$forumWorkspaceSection, $forumWorkspaceSelected, $forumWorkspaceTab, $forumWorkspaceTabLabel, $forumWorkspaceTabUrl] = $scope('forumWorkspaceSection', 'forumWorkspaceSelected', 'forumWorkspaceTab', 'forumWorkspaceTabLabel', 'forumWorkspaceTabUrl');
    [$forumWorkspaceTabs, $forumWorkspaceTitle, $forumWorkspaceTool, $forumWorkspaceTools, $hasMessage] = $scope('forumWorkspaceTabs', 'forumWorkspaceTitle', 'forumWorkspaceTool', 'forumWorkspaceTools', 'hasMessage');
    [$isolatedSiteNavigationSection, $item, $message, $nextBefore, $nextPage] = $scope('isolatedSiteNavigationSection', 'item', 'message', 'nextBefore', 'nextPage');
    [$oldestFirst, $openPath, $openQuery, $queuePath, $reportCategory] = $scope('oldestFirst', 'openPath', 'openQuery', 'queuePath', 'reportCategory');
    [$reportSearch, $reports, $resolved, $resolvedPath, $searchQuery] = $scope('reportSearch', 'reports', 'resolved', 'resolvedPath', 'searchQuery');
    [$service, $siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey] = $scope('service', 'siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey');
    [$siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder] = $scope('siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder');
    [$siteNavSection, $siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups] = $scope('siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups');
    [$siteNavigationItems, $siteNavigationLinks, $siteNavigationSection, $sortQuery, $stateQuery] = $scope('siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection', 'sortQuery', 'stateQuery');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$forumPath = '/services/' . (int) $service['id'] . '/forum';
$queuePath = $forumPath . '/reports';
$reportSearch = $reportSearch ?? \App\Services\ForumReportSearch::fromInput();
$reportCategory ??= null;
$oldestFirst ??= false;
$cursorKey = $oldestFirst ? 'after' : 'before';
$firstPage = $oldestFirst ? 'Oldest reports' : 'Newest reports';
$nextPage = $oldestFirst ? 'Newer reports' : 'Older reports';
$direction = $oldestFirst ? 'newer' : 'older';
$sortQuery = $oldestFirst ? ['sort' => 'oldest'] : [];
$categoryQuery = $reportCategory === null ? [] : ['category' => (int) $reportCategory['id']];
$searchQuery = $reportSearch->term === '' ? [] : ['q' => $reportSearch->term];
$stateQuery = ['state' => $resolved ? 'resolved' : 'open'];
$filterPath = $queuePath . '?' . http_build_query($stateQuery + $categoryQuery + $searchQuery + $sortQuery);
$openQuery = $categoryQuery + $searchQuery + $sortQuery;
$openPath = $queuePath . ($openQuery === [] ? '' : '?' . http_build_query($openQuery));
$resolvedPath = $queuePath . '?' . http_build_query(['state' => 'resolved'] + $openQuery);
$detailQuery = ['queue_state' => $resolved ? 'resolved' : 'open'];
if ($before !== null) {
    $detailQuery['queue_' . $cursorKey] = (int) $before;
}
if ($reportSearch->term !== '') $detailQuery['queue_q'] = $reportSearch->term;
if ($reportCategory !== null) $detailQuery['queue_category'] = (int) $reportCategory['id'];
if ($oldestFirst) $detailQuery['queue_sort'] = 'oldest';
$detailSuffix = '?' . http_build_query($detailQuery);
?>
<div class="site-workspace forum-workspace">
    <?php
    $forumWorkspaceTitle = 'Owner reports';
    $forumWorkspaceDescription = 'Review issues awaiting a decision, or revisit resolved reports.';
    $forumWorkspaceSection = 'reports';
    $forumBackToWebsiteTools = true;
    $forumReportsUrl = $filterPath . ($before === null ? '' : '&' . $cursorKey . '=' . (int) $before);
    require __DIR__ . '/partials/forum-workspace.php';
    ?>
    <?php if ($reportCategory !== null): ?>
        <p>Reports in <strong class="text-break"><?= e($reportCategory['name']) ?></strong>
            <a class="site-link" href="<?= e($queuePath . '?' . http_build_query($stateQuery + $searchQuery + $sortQuery)) ?>">Show reports in all categories</a>
        </p>
    <?php endif; ?>
    <details class="site-module-help">
        <summary>What happens when I resolve a report?</summary>
        <p>Resolving moves the saved report to the Resolved queue and records your decision. It does not lock the thread or change what visitors can see. Reopen the report if it needs another review.</p>
        <p>Enter a reference like #42 to find one saved report. Other searches match thread titles and report reasons literally, not discussion messages or private decision notes.</p>
    </details>

    <nav class="site-module-tabs forum-report-filters" aria-label="Report status">
        <a class="site-link" href="<?= e($openPath) ?>"<?= !$resolved ? ' aria-current="page"' : '' ?>>Open reports</a>
        <a class="site-link" href="<?= e($resolvedPath) ?>"<?= $resolved ? ' aria-current="page"' : '' ?>>Resolved reports</a>
    </nav>

    <form method="get" action="<?= e($queuePath) ?>" class="d-grid gap-2 mb-3" role="search" aria-label="Search owner reports">
        <input type="hidden" name="state" value="<?= $resolved ? 'resolved' : 'open' ?>">
        <?php if ($reportCategory !== null): ?><input type="hidden" name="category" value="<?= (int) $reportCategory['id'] ?>"><?php endif; ?>
        <label for="report-search" class="form-label mb-0">Search thread titles or report reasons</label>
        <input type="search" id="report-search" name="q" class="form-control" maxlength="120" value="<?= e($reportSearch->value) ?>" aria-describedby="report-search-hint<?= $reportSearch->error !== '' ? ' report-search-error' : '' ?>"<?= $reportSearch->error !== '' ? ' aria-invalid="true"' : '' ?>>
        <p id="report-search-hint" class="mb-0">Search this website's <?= $resolved ? 'resolved' : 'open' ?> reports by text or enter a reference like #42.</p>
        <label for="report-sort" class="form-label mb-0">Report order</label>
        <select id="report-sort" name="sort" class="form-select">
            <option value="newest"<?= !$oldestFirst ? ' selected' : '' ?>>Newest first</option>
            <option value="oldest"<?= $oldestFirst ? ' selected' : '' ?>>Oldest first</option>
        </select>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary">Search reports</button>
            <?php if ($reportSearch->term !== '' || $reportSearch->error !== ''): ?><a class="site-link" href="<?= e($queuePath . '?' . http_build_query($stateQuery + $categoryQuery + $sortQuery)) ?>">Clear search</a><?php endif; ?>
        </div>
    </form>

    <?php if ($reportSearch->error !== ''): ?>
        <div class="alert alert-warning" role="alert" id="report-search-error"><?= e($reportSearch->error) ?> No report results are shown until the search is corrected.</div>
    <?php elseif ($reports === []): ?>
        <section class="site-empty-state" aria-labelledby="report-queue-empty">
            <h2 class="h5" id="report-queue-empty"><?= $before !== null ? ('No ' . $direction . ($reportSearch->term !== '' ? ' matching reports' : ' reports')) : ($reportSearch->term !== '' ? 'No matching reports' : (($resolved ? 'No resolved reports' : 'No open reports') . ($reportCategory === null ? '' : ' in this category'))) ?></h2>
            <?php if ($before !== null): ?>
                <p>There are no more reports in this group. You can return to the first page without changing the filter.</p>
                <div><a class="site-link" href="<?= e($filterPath) ?>"><?= e($firstPage) ?></a></div>
            <?php elseif ($reportSearch->reportId !== null): ?>
                <p>No report with that reference matches this view. A report may have moved between open and resolved.</p>
                <div class="d-flex flex-wrap gap-2">
                    <a class="site-link" href="<?= e($resolved ? $openPath : $resolvedPath) ?>">Check <?= $resolved ? 'open' : 'resolved' ?> reports for this reference</a>
                    <?php if ($reportCategory !== null): ?>
                        <a class="site-link" href="<?= e($queuePath . '?' . http_build_query($stateQuery + $searchQuery + $sortQuery)) ?>">Look for this reference in all categories</a>
                    <?php endif; ?>
                </div>
            <?php elseif ($reportSearch->term !== ''): ?>
                <p>No <?= $resolved ? 'resolved' : 'open' ?> reports match this search. Try a shorter title or reason, clear the search, or check the other status above.</p>
            <?php elseif ($reportCategory !== null): ?>
                <p>No <?= $resolved ? 'resolved' : 'open' ?> reports are saved in <strong class="text-break"><?= e($reportCategory['name']) ?></strong>. Other categories may have reports.</p>
                <div><a class="site-link" href="<?= e($queuePath . '?' . http_build_query($stateQuery + $sortQuery)) ?>">Show <?= $resolved ? 'resolved' : 'open' ?> reports in all categories</a></div>
            <?php elseif ($resolved): ?>
                <p>Reports appear here after a decision is saved.</p>
                <div><a class="site-link" href="<?= e($openPath) ?>">View open reports</a></div>
            <?php else: ?>
                <p>Nothing is waiting for review. To flag an issue, open a thread and choose Report thread.</p>
                <div><a class="site-link" href="<?= e($forumPath . '/threads' . ($categoryQuery === [] ? '' : '?' . http_build_query($categoryQuery))) ?>">Browse threads</a></div>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <ul class="list-unstyled d-grid gap-3">
            <?php foreach ($reports as $item): ?>
                <li class="card card-body d-grid gap-2">
                    <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2">
                        <h2 class="h5 mb-0"><?= e($item['thread_title']) ?></h2>
                        <span class="badge <?= $resolved ? 'text-bg-secondary' : 'text-bg-primary' ?>"><?= $resolved ? 'Resolved' : 'Open' ?></span>
                    </div>
                    <p class="forum-description mb-0"><?= e($item['reason']) ?></p>
                    <?php
                        $reportedAt = \App\Support\SavedTimestamp::parse($item['created_at'] ?? null);
                        $decisionAt = \App\Support\SavedTimestamp::parse($item['current_decision_at'] ?? null);
                        if ($reportedAt !== null && $decisionAt !== null && $decisionAt < $reportedAt) {
                            $decisionAt = null;
                        }
                    ?>
                    <p class="small text-body-secondary mb-0" id="report-reference-<?= (int) $item['id'] ?>">Report #<?= (int) $item['id'] ?></p>
                    <?php if ($reportedAt !== null || $decisionAt !== null): ?>
                        <p class="small text-body-secondary mb-0 d-flex flex-wrap column-gap-3 row-gap-1">
                            <?php if ($reportedAt !== null): ?>
                                <span>Reported <time data-report-time="reported" datetime="<?= e($reportedAt->format('Y-m-d\TH:i:s')) ?>"><?= e($reportedAt->format('M j, Y H:i')) ?></time></span>
                            <?php endif; ?>
                            <?php if ($decisionAt !== null): ?>
                                <span><?= $resolved ? 'Resolved' : 'Reopened' ?> <time data-report-time="decision" datetime="<?= e($decisionAt->format('Y-m-d\TH:i:s')) ?>"><?= e($decisionAt->format('M j, Y H:i')) ?></time></span>
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <div><a class="site-link" href="<?= e($queuePath . '/' . (int) $item['id'] . $detailSuffix) ?>" aria-describedby="report-reference-<?= (int) $item['id'] ?>" aria-label="Review report for <?= e($item['thread_title']) ?>">Review report</a></div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <nav aria-label="Report pages and forum links">
        <?php if ($before !== null && $reports !== []): ?><a class="site-link" href="<?= e($filterPath) ?>"><?= e($firstPage) ?></a><?php endif; ?>
        <?php if ($nextBefore !== null): ?><a class="site-link" href="<?= e($filterPath . '&' . $cursorKey . '=' . (int) $nextBefore) ?>"><?= e($nextPage) ?></a><?php endif; ?>
    </nav>
</div>
