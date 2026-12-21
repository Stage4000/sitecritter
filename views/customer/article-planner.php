<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-planner' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$adjacent, $article, $articleBase, $authUser, $calendarDay] = $scope('adjacent', 'article', 'articleBase', 'authUser', 'calendarDay');
    [$canConfirm, $canEdit, $change, $clearPlannerSearch, $dayPlans] = $scope('canConfirm', 'canEdit', 'change', 'clearPlannerSearch', 'dayPlans');
    [$direction, $draft, $drafts, $entry, $hasDraftFilters] = $scope('direction', 'draft', 'drafts', 'entry', 'hasDraftFilters');
    [$hasMovablePlans, $isToday, $label, $local, $message] = $scope('hasMovablePlans', 'isToday', 'label', 'local', 'message');
    [$name, $nextAfter, $nextDraftBefore, $notice, $plannerActionsAllowed] = $scope('name', 'nextAfter', 'nextDraftBefore', 'notice', 'plannerActionsAllowed');
    [$plannerArticlePath, $blockedPlannerSelection, $showBlockedSelection] = $scope('plannerArticlePath', 'blockedPlannerSelection', 'showBlockedSelection');
    [$plannerBase, $plannerGroups, $plannerHidden, $plannerMonthName, $plannerState] = $scope('plannerBase', 'plannerGroups', 'plannerHidden', 'plannerMonthName', 'plannerState');
    [$plannerTimePath, $plans, $query, $review, $selectedId] = $scope('plannerTimePath', 'plans', 'query', 'review', 'selectedId');
    [$selection, $service, $shiftDays, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('selection', 'service', 'shiftDays', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$timing, $todayUrl, $total, $value, $values] = $scope('timing', 'todayUrl', 'total', 'value', 'values');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection, $zone] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection', 'zone');
}
?><?php
$plannerBase = '/services/' . (int)$service['id'] . '/articles/planner';
$articleBase = '/services/' . (int)$service['id'] . '/articles';
$plannerState = [];
parse_str((string)parse_url($query->url((int)$service['id']), PHP_URL_QUERY), $plannerState);
$plannerHidden = static function(array $values): void {
    foreach ($values as $name=>$value) {
        if ($value !== null && $value !== '') echo '<input type="hidden" name="' . e($name) . '" value="' . e((string)$value) . '">';
    }
};
$plannerTimePath = static function(int $article, string $local, string $zone) use ($articleBase, $query): string {
    return $articleBase . '/time-preview?' . http_build_query(['article'=>$article, 'local_time'=>$local, 'timezone'=>$zone]
        + $query->handoff(), '', '&', PHP_QUERY_RFC3986);
};
$plannerArticlePath = static function(int $article, string $section) use ($articleBase, $query): string {
    return $articleBase . '/' . $article . '/preview?' . http_build_query(
        ['planner_from'=>$section] + $query->handoff(includePaging: true), '', '&', PHP_QUERY_RFC3986);
};
$plannerGroups = [];
$blockedPlannerSelection = [];
$hasMovablePlans = false;
foreach ($plans as $entry) {
    $plannerGroups[$entry['displayDate']][] = $entry;
    $hasMovablePlans = $hasMovablePlans || $entry['movable'];
    if (!empty($showBlockedSelection) && !$entry['movable'] && in_array($entry['id'], $selection, true)) {
        $blockedPlannerSelection[$entry['id']] = $entry['title'];
    }
}
$hasDraftFilters = $query->title !== '' || $query->topic !== null;
$clearPlannerSearch = ['q'=>null, 'topic'=>null, 'after'=>null, 'draft_before'=>null];
$plannerMonthName = (new DateTimeImmutable($query->month . '-01', new DateTimeZone('UTC')))->format('F Y');
?>
<div class="site-workspace article-planner-workspace">
<p><?= e($website['name']) ?></p>
<h1>Editorial planner</h1>
<?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
<link rel="stylesheet" href="/assets/article-planner.css?v=editorial-planner-1">
<p class="article-notice"><strong>Plan your saved drafts.</strong> This calendar shows private time plans, not a promise that an article will publish. Publication needs its separate checked release review. Moving plans holds their recorded pending approvals for another review.</p>
<nav class="article-actions" aria-label="Article authoring workflow">
<a class="site-link" href="<?= e($articleBase) ?>">Saved drafts</a>
<a class="site-link" href="<?= e($articleBase . '/new') ?>" target="_blank" rel="noopener">Write an article (new tab)</a>
<a class="site-link" href="#planner-drafts">Choose a saved draft to plan</a>
</nav>
<?php if ($notice !== ''): ?><div class="article-notice" role="alert"><?= e($notice) ?>
<a class="site-link" href="<?= e($query->url((int)$service['id'], ['after'=>null])) ?>" target="_blank" rel="noopener">Open current planner in a new tab</a>
</div><?php endif; ?>
<?php if ($blockedPlannerSelection !== []): ?>
<section class="article-notice" aria-labelledby="planner-selection-recovery">
<h2 id="planner-selection-recovery" class="h5">Selected plans here that need individual review</h2>
<p>Jump to a saved plan to see why it can no longer move with this batch. Other eligible choices on this page stay selected.</p>
<ul class="list-unstyled article-actions">
<?php foreach ($blockedPlannerSelection as $selectedId => $label): ?>
<li><a class="site-link" href="#planner-title-<?= (int)$selectedId ?>"><?= e($label) ?></a></li>
<?php endforeach; ?>
</ul>
</section>
<?php endif; ?>
<section aria-labelledby="planner-view-heading">
<h2 id="planner-view-heading">Choose your planning view</h2>
<form class="article-form planner-filters" method="get" action="<?= e($plannerBase) ?>">
<label for="planner-month">Month</label><input id="planner-month" name="month" type="month" min="2000-01" max="9998-12" value="<?= e($query->month) ?>" required>
<label for="planner-zone">Display times in</label><select id="planner-zone" name="timezone" required aria-describedby="planner-zone-help">
<?php foreach (DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC) as $zone): ?>
<?php if ($zone === 'UTC' || str_contains($zone, '/')): ?><option value="<?= e($zone) ?>"<?= $zone === $query->timezone ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $zone)) ?></option><?php endif; ?>
<?php endforeach; ?></select>
<small id="planner-zone-help">This changes the calendar display only. Every saved plan keeps its own named timezone and local clock time.</small>
<label for="planner-view">View</label><select id="planner-view" name="view"><option value="agenda"<?= $query->view === 'agenda' ? ' selected' : '' ?>>Agenda</option><option value="calendar"<?= $query->view === 'calendar' ? ' selected' : '' ?>>Month calendar</option></select>
<label for="planner-search">Saved title contains</label><input id="planner-search" name="q" type="search" maxlength="80" value="<?= e($query->title) ?>">
<label for="planner-topic">Exact saved topic (optional)</label><input id="planner-topic" name="topic" maxlength="80" value="<?= e($query->topic ?? '') ?>" aria-describedby="planner-topic-help"><small id="planner-topic-help">Spelling, accents and capitalization stay significant.</small>
<label for="planner-timing">Planned time</label>
<select id="planner-timing" name="timing" aria-describedby="planner-timing-help">
<?php foreach ([''=>'All planned times','past'=>'Now or earlier','upcoming'=>'After now'] as $timing => $label): ?>
<option value="<?= e($timing) ?>"<?= $query->timing === $timing ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?>
</select>
<small id="planner-timing-help">Filters saved times only. Whether a time has passed does not tell you whether the article was published.</small>
<label class="planner-check"><input type="checkbox" name="cancelled" value="1"<?= $query->includeCancelled ? ' checked' : '' ?>> Include cancelled private plans</label>
<button type="submit">Show planner</button>
</form>
</section>
<?php if ($review !== null): ?>
<section class="planner-review" aria-labelledby="planner-review-heading">
<h2 id="planner-review-heading">Review <?= count($review['changes']) ?> planned moves</h2>
<p>Move by <?= (int)$review['days'] ?> calendar days. Each article keeps its own timezone and local clock time. No plan has moved yet.</p>
<div class="planner-review-list">
<?php foreach ($review['changes'] as $change): ?>
<article class="planner-review-card">
<h3><?= e($change['title']) ?></h3><p>Saved article version <?= (int)$change['articleRevision'] ?> · Plan version <?= (int)$change['planVersion'] ?></p>
<dl><dt>Before</dt><dd><?= e(str_replace('T', ' ', $change['oldLocal'])) ?> in <?= e($change['timezone']) ?><br><time datetime="<?= e($change['oldUtc']) ?>"><?= e($change['oldUtc']) ?></time></dd>
<dt>After</dt><dd><?= e(str_replace('T', ' ', $change['newLocal'])) ?> in <?= e($change['timezone']) ?><br><time datetime="<?= e($change['newUtc']) ?>"><?= e($change['newUtc']) ?></time></dd></dl>
<?php if ($change['approvalId'] !== null): ?><p class="article-notice">A recorded pending release approval will be held. Open the saved article preview and review its release again after the move.</p><?php endif; ?>
</article>
<?php endforeach; ?></div>
<?php if ($canConfirm): ?>
<form class="article-form" method="post" action="<?= e($plannerBase . '/move') ?>">
<?= csrf_input() ?><?php $plannerHidden($plannerState); ?>
<input type="hidden" name="website_id" value="<?= (int)$review['website'] ?>"><input type="hidden" name="review_hash" value="<?= e($review['hash']) ?>"><input type="hidden" name="shift_days" value="<?= (int)$review['days'] ?>">
<?php foreach ($selection as $selectedId): ?><input type="hidden" name="articles[]" value="<?= (int)$selectedId ?>"><?php endforeach; ?>
<label class="planner-check"><input type="checkbox" name="confirm_move" value="1" required> Move these private plans. Any recorded pending release approvals must be reviewed again.</label>
<div class="article-actions"><button type="submit">Confirm planned moves</button><a class="site-link" href="<?= e($query->url((int)$service['id'])) ?>">Keep the current times</a></div>
</form>
<?php endif; ?>
</section>
<?php endif; ?>
<section id="planner-plans" tabindex="-1" aria-labelledby="planner-month-heading">
<h2 id="planner-month-heading"><?= e($plannerMonthName) ?> in <?= e($query->timezone) ?></h2>
<nav class="article-actions" aria-label="Planner months">
<?php if (($todayUrl = $query->todayUrl((int)$service['id'])) !== null): ?>
<a class="site-link" href="<?= e($todayUrl) ?>">Go to today</a>
<?php endif; ?>
<?php foreach ([-1=>'Previous month', 1=>'Next month'] as $direction=>$label): ?>
<?php $adjacent = $query->adjacentMonth($direction); if ($adjacent !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['month'=>$adjacent, 'day'=>$adjacent.'-01', 'after'=>null, 'draft_before'=>null])) ?>#planner-plans"><?= e($label) ?></a><?php endif; ?>
<?php endforeach; ?>
<?php if ($query->after !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'], ['after'=>null])) ?>#planner-plans">First plan page</a><?php endif; ?>
</nav>
<p><?= (int)$total ?> matching private plans in this month. Showing <?= count($plans) ?> on this page, up to 100 at a time. The calendar shows this page’s plans; use More plans for the remainder.</p>
<?php if ($notice === '' && $plannerActionsAllowed): ?>
<?php if ($total <= \App\Services\BlogEditorialPlanner::CALENDAR_LIMIT): ?>
<div class="article-actions"><a class="site-link" href="<?= e($query->url((int)$service['id'], ['after'=>null, 'draft_before'=>null]) . '&format=ical') ?>">Download private calendar (.ics)</a></div>
<details><summary class="site-link">About calendar downloads</summary><p>This file includes all matching plans in the selected month, including later pages. It contains private article titles and recorded times. Treat it as private. It is a snapshot; later changes do not sync, and it does not confirm publication.</p></details>
<?php else: ?><p class="article-notice">Use title or topic filters to choose at most <?= \App\Services\BlogEditorialPlanner::CALENDAR_LIMIT ?> plans before downloading the month.</p><?php endif; ?>
<?php endif; ?>
<?php if ($plans === []): ?>
<div class="article-notice">
<p><?= $total > 0 ? 'There are no more plans on this page.' : 'No matching plans in this month. Choose a saved draft below or try another month.' ?></p>
<?php if ($total > 0): ?>
<a class="site-link" href="<?= e($query->url((int)$service['id'], ['after'=>null])) ?>#planner-plans">Show the first page of plans</a>
<?php elseif ($hasDraftFilters || $query->timing !== '' || $query->includeCancelled): ?>
<a class="site-link" href="<?= e($query->url((int)$service['id'], $clearPlannerSearch + ['timing'=>null, 'cancelled'=>null])) ?>#planner-plans">Clear plan filters</a>
<?php endif; ?>
</div>
<?php endif; ?>
<form class="article-form" method="post" action="<?= e($plannerBase . '/review') ?>">
<?= csrf_input() ?><?php $plannerHidden($plannerState); ?>
<fieldset<?= !$plannerActionsAllowed ? ' disabled' : '' ?> class="planner-batch-selection"><legend class="visually-hidden">Choose saved plans to move</legend>
<div class="planner-days planner-<?= e($query->view) ?>">
<?php foreach ($query->days() as $calendarDay): ?>
<?php $dayPlans = $plannerGroups[$calendarDay['date']] ?? []; ?>
<?php $isToday = $calendarDay['date'] === $query->today; ?>
<section id="planner-day-<?= e($calendarDay['date']) ?>" tabindex="-1" class="planner-day<?= $dayPlans === [] ? ' planner-empty-day' : '' ?><?= $calendarDay['date'] === $query->day ? ' planner-selected-day' : '' ?>"<?= $query->view === 'calendar' && $calendarDay['day'] === 1 ? ' style="grid-column:'.(int)$calendarDay['weekday'].'"' : '' ?>>
<h3><a class="site-link" href="<?= e($query->url((int)$service['id'], ['day'=>$calendarDay['date']])) ?>#planner-drafts"<?= $isToday ? ' aria-current="date"' : '' ?>><time datetime="<?= e($calendarDay['date']) ?>"><?= e((new DateTimeImmutable($calendarDay['date'], new DateTimeZone('UTC')))->format('D j')) ?></time><?= $isToday ? ' · Today' : '' ?></a></h3>
<?php foreach ($dayPlans as $entry): ?>
<article class="planner-plan" aria-labelledby="planner-title-<?= (int)$entry['id'] ?>">
<h4 id="planner-title-<?= (int)$entry['id'] ?>"<?= isset($blockedPlannerSelection[$entry['id']]) ? ' tabindex="-1"' : '' ?>><?= e($entry['title']) ?></h4>
<p><strong><?= e($entry['displayTime']) ?></strong> in the display timezone<br>Saved: <?= e(str_replace('T',' ', $entry['localTime'])) ?> in <?= e($entry['timezone']) ?></p>
<p><time datetime="<?= e($entry['utc']) ?>"><?= e($entry['utc']) ?></time><br>Article version <?= (int)$entry['articleRevision'] ?> · Plan version <?= (int)$entry['planVersion'] ?></p>
<?php if ($entry['topic'] !== ''): ?><p>Topic: <?= e($entry['topic']) ?></p><?php endif; ?>
<?php if ($entry['cancelled']): ?><p><strong>Cancelled plan.</strong> Review it before planning another time.</p><?php endif; ?>
<?php if ($entry['stale']): ?><p><strong>Newer draft saved.</strong> Current version <?= (int)$entry['currentRevision'] ?> needs an individual plan review.</p><?php endif; ?>
<?php if ($entry['past'] && !$entry['cancelled']): ?><p><strong>Planned time passed.</strong> Review it individually before moving it.</p><?php endif; ?>
<?php if ($entry['selectedApproval']): ?><p>A selected release is recorded for this plan. Review its publication state individually before moving it.</p><?php endif; ?>
<?php if ($entry['approvalNeedsReview']): ?><p>A recorded release approval needs a fresh review from the saved article preview.</p><?php endif; ?>
<?php if ($entry['recordedApproval']): ?><p><?= $entry['approvalMatches'] ? 'A pending release approval is recorded. Check its release review for current eligibility.' : 'An older release approval does not match this plan and needs review.' ?></p><?php endif; ?>
<label class="planner-check"><input type="checkbox" name="articles[]" value="<?= (int)$entry['id'] ?>"<?= in_array($entry['id'], $selection, true) ? ' checked' : '' ?><?= !$entry['movable'] ? ' disabled' : '' ?>> Select <?= e($entry['title']) ?> to move</label>
<div class="planner-plan-links"><a class="site-link" href="<?= e($plannerArticlePath((int)$entry['id'], 'plans')) ?>">Review saved article</a>
<a class="site-link" href="<?= e($plannerTimePath($entry['id'], $entry['localTime'], $entry['timezone'])) ?>">Review this time plan</a></div>
</article>
<?php endforeach; ?>
<?php if ($dayPlans === []): ?><p><a class="site-link" href="<?= e($query->url((int)$service['id'], ['day'=>$calendarDay['date']])) ?>#planner-drafts">Plan a draft for this day</a></p><?php endif; ?>
</section>
<?php endforeach; ?></div>
<?php if ($hasMovablePlans): ?>
<fieldset class="planner-move-controls"><legend>Move selected private plans</legend>
<p>Choose up to 20 future plans tied to their current saved article versions. Review all old and new times before anything moves. A clock change, stale plan or unavailable article blocks the whole move.</p>
<label for="planner-shift">Calendar days to move (negative means earlier)</label><input id="planner-shift" name="shift_days" type="number" min="-365" max="365" step="1" value="<?= e($shiftDays) ?>" required aria-describedby="planner-shift-help"><small id="planner-shift-help">For example, 7 moves each plan one week later, keeping its own local clock and named timezone. Zero does not move plans.</small>
<button type="submit">Review planned moves</button>
</fieldset>
<?php elseif ($plans !== []): ?>
<p class="article-notice">No plans on this page can be moved together. Open a time plan to review it individually.</p>
<?php endif; ?>
</fieldset>
</form>
<?php if ($nextAfter !== null): ?><p><a class="site-link" href="<?= e($query->url((int)$service['id'], ['after'=>$nextAfter])) ?>#planner-plans">More plans in this month</a></p><?php endif; ?>
</section>
<section id="planner-drafts" tabindex="-1" aria-labelledby="planner-drafts-heading">
<h2 id="planner-drafts-heading">Choose a saved draft to plan</h2>
<p>These matching drafts have no active private time plan. Start a time check, then save the plan only after reviewing its exact UTC result.</p>
<form class="article-form" method="get" action="<?= e($plannerBase) ?>">
<?php $plannerHidden(array_diff_key($plannerState, ['day'=>true, 'draft_before'=>true])); ?>
<label for="planner-day">Day to start the time check</label><input id="planner-day" type="date" name="day" value="<?= e($query->day) ?>" min="<?= e($query->month . '-01') ?>" max="<?= e($query->month . '-' . count($query->days())) ?>" required>
<button type="submit">Choose planning day</button>
</form>
<p>Selected day: <strong><?= e($query->day) ?></strong>. The initial time below is 09:00 in <?= e($query->timezone) ?>; you can change it before checking.</p>
<?php if ($drafts === []): ?>
<div class="article-notice">
<p>No matching drafts without an active plan are on this page.</p>
<?php if ($hasDraftFilters): ?>
<p><a class="site-link" href="<?= e($query->url((int)$service['id'], $clearPlannerSearch)) ?>#planner-drafts">Clear draft title and topic filters</a></p>
<?php endif; ?>
</div>
<?php endif; ?>
<div class="planner-draft-choices">
<?php foreach ($drafts as $draft): ?><article class="planner-draft-choice"><h3><?= e($draft['title']) ?></h3><p>Saved version <?= (int)$draft['revision'] ?><?= $draft['topic'] !== '' ? ' · '.e($draft['topic']) : '' ?></p>
<a class="site-link" href="<?= e($plannerTimePath($draft['id'], $query->day . 'T09:00', $query->timezone)) ?>">Plan this saved draft</a>
<a class="site-link" href="<?= e($plannerArticlePath((int)$draft['id'], 'drafts')) ?>">Preview saved text first</a></article><?php endforeach; ?>
</div>
<?php if ($nextDraftBefore !== null): ?><p><a class="site-link" href="<?= e($query->url((int)$service['id'], ['draft_before'=>$nextDraftBefore])) ?>#planner-drafts">Older drafts without an active plan</a></p><?php endif; ?>
<?php if ($query->draftBefore !== null): ?><p><a class="site-link" href="<?= e($query->url((int)$service['id'], ['draft_before'=>null])) ?>#planner-drafts">Newest drafts without an active plan</a></p><?php endif; ?>
</section>
</div>
