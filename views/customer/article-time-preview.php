<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-time-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$article, $articleId, $authUser, $base, $canEdit] = $scope('article', 'articleId', 'authUser', 'base', 'canEdit');
    [$cancel, $instant, $localTime, $message, $name] = $scope('cancel', 'instant', 'localTime', 'message', 'name');
    [$notice, $plan, $planActionsAllowed, $planElapsed, $planPath] = $scope('notice', 'plan', 'planActionsAllowed', 'planElapsed', 'planPath');
    [$planVersion, $plannerHandoff, $plannerHidden, $plannerReturnPath, $publicationPlan] = $scope('planVersion', 'plannerHandoff', 'plannerHidden', 'plannerReturnPath', 'publicationPlan');
    [$recordedOffset, $releaseReviewPath, $revision, $service, $siteNavCurrentAttribute, $siteNavDescendant] = $scope('recordedOffset', 'releaseReviewPath', 'revision', 'service', 'siteNavCurrentAttribute', 'siteNavDescendant');
    [$siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel, $siteNavOwnerModule] = $scope('siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel', 'siteNavOwnerModule');
    [$siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase, $siteNavigationCurrent] = $scope('siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase', 'siteNavigationCurrent');
    [$siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks, $siteNavigationSection] = $scope('siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks', 'siteNavigationSection');
    [$timeResult, $timezone, $timezones, $value, $values] = $scope('timeResult', 'timezone', 'timezones', 'value', 'values');
    [$website, $workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord] = $scope('website', 'workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord');
    [$workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection, $zone] = $scope('workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection', 'zone');
}
?><?php
$articleId = isset($article['id']) ? (int) $article['id'] : null;
$base = '/services/' . (int) $service['id'] . '/articles/time-preview';
$cancel = $base . ($articleId === null ? '' : '?article=' . $articleId);
$plannerHandoff = $plannerHandoff ?? [];
if ($plannerHandoff !== []) $cancel .= ($articleId === null ? '?' : '&') . http_build_query($plannerHandoff, '', '&', PHP_QUERY_RFC3986);
$plannerHidden = static function(array $values): void {
    foreach ($values as $name=>$value) echo '<input type="hidden" name="' . e($name) . '" value="' . e((string)$value) . '">';
};
$plan = $publicationPlan ?? null;
$planVersion = $plan['version'] ?? 0;
$revision = $article['revision'] ?? null;
$planPath = '/services/' . (int) $service['id'] . '/articles/' . $articleId . '/publication-plan';
$timeOffset = static function (int $seconds): string {
    $absolute = abs($seconds);
    $label = sprintf('UTC%s%02d:%02d', $seconds < 0 ? '-' : '+', intdiv($absolute, 3600), intdiv($absolute % 3600, 60));
    return $absolute % 60 === 0 ? $label : $label . sprintf(':%02d', $absolute % 60);
};

?>
<div class="site-workspace">
<p><?= e($website['name']) ?></p><h1>Check a publication time</h1>
<?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
<?php if ($revision === null): ?>
<p><strong>Time preview only — nothing is scheduled or published.</strong></p>
<p>Save an article draft first if you want to keep a planned time for it.</p>
<?php else: ?>
<p>Plan a time for the saved version of <strong><?= e($article['content']['title']) ?></strong>. Saving a private plan does not schedule or publish the article.</p>
<p><a class="site-link" href="<?= e('/services/' . (int) $service['id'] . '/articles/' . $articleId . '/preview') ?>">Review saved article version <?= (int) $revision ?></a></p>
<?php endif; ?>
<p>If you came from the editor, your unsaved text stays in that tab.</p>
<?php if (($plannerReturnPath ?? null) !== null): ?><p><a class="site-link" href="<?= e($plannerReturnPath) ?>">Back to editorial planner</a></p><?php endif; ?>
<?php if ($notice !== ''): ?><div class="article-notice" role="alert"><?= e($notice) ?><?php if ($localTime !== ''): ?><p>Entered date and time: <?= e($localTime) ?></p><?php endif; ?></div><?php endif; ?>
<?php if ($plan !== null): ?>
<section class="article-notice" aria-labelledby="publication-plan-heading">
<h2 id="publication-plan-heading"><?= $plan['cancelled'] ? 'Cancelled publication plan' : 'Saved publication plan' ?></h2>
<p><strong><?= e(str_replace('T', ' ', $plan['localTime'])) ?></strong> in <strong><?= e($plan['timezone']) ?></strong>
 (<time datetime="<?= e($plan['utc']) ?>" style="overflow-wrap:anywhere"><?= e($plan['utc']) ?></time>) for article version <?= (int) $plan['articleRevision'] ?>.</p>
<?php if (($recordedOffset ?? null) !== null): ?>
<p>Clock offset when checked: <strong data-recorded-time-offset><?= e($timeOffset($recordedOffset)) ?></strong>.</p>
<?php endif; ?>
<?php if (!$plan['cancelled']): ?>
<?php if ($planElapsed ?? false): ?><p>The planned time has passed. Check another time to replace it.</p><?php endif; ?>
<?php if ($plan['articleRevision'] !== $revision): ?><p>A newer article version is saved. Review it and check a time to replace this plan.</p><?php endif; ?>
<?php if (($releaseReviewPath ?? null) !== null): ?>
<p><a class="site-link" href="<?= e($releaseReviewPath) ?>">Review Blog release</a></p>
<p>Cancelling the plan stops its pending schedule.</p>
<?php endif; ?>
<?php if ($planActionsAllowed ?? false): ?>
<form class="article-form" method="post" action="<?= e($planPath) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><?php $plannerHidden($plannerHandoff); ?>
<input type="hidden" name="action" value="cancel">
<input type="hidden" name="plan_version" value="<?= (int) $planVersion ?>">
<div class="article-actions"><button type="submit">Cancel saved plan</button></div>
</form>
<?php endif; ?>
<?php endif; ?>
</section>
<?php endif; ?>
<?php if ($timeResult !== null): ?>
<section class="article-notice" aria-labelledby="time-result-heading" role="status">
<h2 id="time-result-heading">Time check result</h2>
<p>Entered time: <strong><?= e($localTime) ?></strong> in <strong><?= e($timezone) ?></strong>.</p>
<?php if ($timeResult['status'] === 'unique'): ?>
<p>This time has one UTC interpretation: <time datetime="<?= e($timeResult['instants'][0]['utc']) ?>" style="overflow-wrap:anywhere"><?= e($timeResult['instants'][0]['utc']) ?></time>.</p>
<?php if (is_int($timeResult['instants'][0]['offsetSeconds'] ?? null)): ?>
<p>Clock offset at this time: <strong data-time-offset><?= e($timeOffset($timeResult['instants'][0]['offsetSeconds'])) ?></strong>.</p>
<?php endif; ?>
<p><?= e(match ($timeResult['relativeToNow']) {
    'past' => 'This time is in the past.',
    'present' => 'This time matches the reference clock.',
    default => 'This time is in the future.',
}) ?></p>
<?php elseif ($timeResult['status'] === 'nonexistent'): ?>
<p><strong>This local time does not exist because the clocks change.</strong> Choose another time and check again. We have not moved your time forward.</p>
<?php else: ?>
<p><strong>This local time happens more than once because the clocks change.</strong> No occurrence has been selected. Choose a time outside the repeated period and check again.</p>
<ol class="list-unstyled d-grid gap-2 mb-0">
<?php foreach ($timeResult['instants'] as $occurrence=>$instant): ?>
    <li class="border rounded p-3" style="overflow-wrap:anywhere">
        <p class="fw-semibold mb-1">Occurrence <?= (int) $occurrence + 1 ?><?php if (is_int($instant['offsetSeconds'] ?? null)): ?> · <span data-time-offset><?= e($timeOffset($instant['offsetSeconds'])) ?></span><?php endif; ?></p>
        <time datetime="<?= e($instant['utc']) ?>"><?= e($instant['utc']) ?></time>
    </li>
<?php endforeach; ?>
</ol>
<?php endif; ?>
</section>
<?php if ($revision !== null && ($planActionsAllowed ?? false) && $timeResult['status'] === 'unique' && $timeResult['relativeToNow'] === 'future'): ?>
<form class="article-form" method="post" action="<?= e($planPath) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><?php $plannerHidden($plannerHandoff); ?>
<input type="hidden" name="action" value="save">
<input type="hidden" name="article_revision" value="<?= (int) $revision ?>">
<input type="hidden" name="plan_version" value="<?= (int) $planVersion ?>">
<input type="hidden" name="local_time" value="<?= e($localTime) ?>">
<input type="hidden" name="timezone" value="<?= e($timezone) ?>">
<input type="hidden" name="checked_utc" value="<?= e($timeResult['instants'][0]['utc']) ?>">
<div class="article-actions"><button type="submit"><?= $plan !== null && !$plan['cancelled'] ? 'Replace planned time' : 'Save planned time' ?></button></div>
</form>
<?php endif; ?>
<?php endif; ?>
<form class="article-form" method="get" action="<?= e($base) ?>">
<?php if ($articleId !== null): ?><input type="hidden" name="article" value="<?= $articleId ?>"><?php endif; ?>
<input type="hidden" name="check" value="1"><?php $plannerHidden($plannerHandoff); ?>
<label for="publication-local-time">Date and local time</label>
<input type="datetime-local" id="publication-local-time" name="local_time" required value="<?= e($localTime) ?>" aria-describedby="publication-time-help">
<small id="publication-time-help">Enter the time as shown on a clock in the timezone you choose below.</small>
<label for="publication-timezone">Timezone for this check</label>
<select id="publication-timezone" name="timezone" required aria-describedby="publication-zone-help">
<option value="">Choose a timezone</option>
<?php if ($timezone !== '' && !in_array($timezone, $timezones, true)): ?><option selected value="<?= e($timezone) ?>"><?= e($timezone) ?> (choose a listed timezone)</option><?php endif; ?>
<?php foreach ($timezones as $zone): ?><option value="<?= e($zone) ?>"<?= $zone === $timezone ? ' selected' : '' ?>><?= e(str_replace('_', ' ', $zone)) ?></option><?php endforeach; ?>
</select>
<small id="publication-zone-help">Choose UTC or a named area and city. This choice is only for this check; no website timezone is saved.</small>
<div class="article-actions"><button type="submit">Check time</button><a class="site-link" href="<?= e($cancel) ?>">Cancel time check</a></div>
</form>
<p>Cancel time check clears the entered fields.</p>
</div>
