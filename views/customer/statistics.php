<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/statistics' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$absolute, $authUser, $blankChart, $canEdit, $canPairDays] = $scope('absolute', 'authUser', 'blankChart', 'canEdit', 'canPairDays');
    [$canPairVisitorDays, $compare, $coverage, $current, $dailyFinalized] = $scope('canPairVisitorDays', 'compare', 'coverage', 'current', 'dailyFinalized');
    [$date, $day, $daysWithData, $daysWithVisitorEstimates, $difference] = $scope('date', 'day', 'daysWithData', 'daysWithVisitorEstimates', 'difference');
    [$direction, $finalized, $hasPreviousDaily, $index, $label] = $scope('direction', 'finalized', 'hasPreviousDaily', 'index', 'label');
    [$maximum, $message, $messages, $missingDates, $missingPeriods] = $scope('maximum', 'message', 'messages', 'missingDates', 'missingPeriods');
    [$nextQuery, $notice, $number, $otherViews, $outsideKey] = $scope('nextQuery', 'notice', 'number', 'otherViews', 'outsideKey');
    [$outsideLabel, $page, $percentage, $period, $previous] = $scope('outsideLabel', 'page', 'percentage', 'period', 'previous');
    [$previousDaily, $previousDateLabels, $previousEnd, $previousQuery, $prior] = $scope('previousDaily', 'previousDateLabels', 'previousEnd', 'previousQuery', 'prior');
    [$rankedViews, $relative, $report, $row, $rows] = $scope('rankedViews', 'relative', 'report', 'row', 'rows');
    [$savedPilot, $selectedDays, $service, $site, $siteNavCurrentAttribute] = $scope('savedPilot', 'selectedDays', 'service', 'site', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $state, $stateText, $stateTitle, $statisticsComparisonExportQuery] = $scope('siteNavigationSection', 'state', 'stateText', 'stateTitle', 'statisticsComparisonExportQuery');
    [$statisticsCompleteSubrange, $statisticsDailyExportQuery, $statisticsPreviousSubrange, $statisticsSourceRecovery, $statisticsSourceZone] = $scope('statisticsCompleteSubrange', 'statisticsDailyExportQuery', 'statisticsPreviousSubrange', 'statisticsSourceRecovery', 'statisticsSourceZone');
    [$syntheticPreview, $value, $visitorScale, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('syntheticPreview', 'value', 'visitorScale', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
    [$zone] = $scope('zone');
}
?><?php
$previousDateLabels = $period->dates(true);
$previousEnd = new \DateTimeImmutable($previousDateLabels[array_key_last($previousDateLabels)], $period->zone);

/** @var \App\Services\StatisticsPeriod $period */
$number = static fn($value): string => $value === null ? '—' : number_format($value);
$compare = static function ($current, $previous): string {
    if ($current === null) {
        return $previous === null
            ? 'Neither period has a verified total for comparison'
            : 'Selected period unavailable; previous total is available';
    }
    if ($previous === null) { return 'Previous period unavailable'; }
    if ($current === $previous) { return $current === 0 ? 'No change from zero' : 'No change vs previous period'; }
    $difference = $current - $previous;
    $direction = $difference > 0 ? 'more' : 'fewer';
    $absolute = number_format(abs($difference)) . ' ' . $direction;
    if ($previous === 0) { return $absolute . ' vs previous period (which was zero)'; }
    $percentage = abs($difference) / $previous * 100;
    $relative = $percentage < 0.1 ? 'less than 0.1%' : rtrim(rtrim(number_format($percentage, 1, '.', ','), '0'), '.') . '%';
    return $absolute . ' vs previous period (' . $relative . ($difference > 0 ? ' increase)' : ' decrease)');
};
$daysWithVisitorEstimates = array_filter($report['daily'], static fn (array $day): bool => $day['visitors'] !== null);
$visitorScale = max([0, ...array_map(static fn (array $day): int => (int) $day['visitors'], $daysWithVisitorEstimates)]);
$state = $report['state'];
$savedPilot = !empty($report['savedPilot']);
$dailyFinalized = static fn (array $row): ?\DateTimeImmutable => $savedPilot && $row['views'] !== null
    ? \App\Support\SavedTimestamp::parse($row['finalizedAt'] ?? null)
    : null;
$blankChart = in_array($state, ['unavailable','noSavedDays','savedDaysError','savedZoneMismatch'], true);
$messages = [
    'unavailable'=>['Collection not connected', 'Visitor statistics are not being collected by this feature. No historical traffic has been imported. The dashes below mean there is no data to report, not that your site received zero visits.'],
    'noSavedDays'=>['No saved totals for these dates', 'No finalized daily totals match this date range. Try a different period. Missing data is not zero traffic.'],
    'savedZoneMismatch'=>['Choose the source reporting timezone', 'Saved totals use ' . ($statisticsSourceZone ?? '') . ' calendar days. Totals cannot be converted from one timezone to another.'],
    'savedDaysError'=>['Saved totals are temporarily unavailable', 'Reload this page to try again. Your website is unaffected; no traffic figures are shown while the saved report cannot be verified.'],
    'partial'=>['History incomplete', 'Some days are missing or unverified. Totals, comparison and rankings are withheld until the whole selected period is complete.'],
    'stale'=>['Update overdue', 'These are the last available figures. The source has not updated for more than 24 hours.'],
    'ready'=>['Completed-day report', 'Figures cover completed calendar days. Today is excluded.'],
];
[$stateTitle, $stateText] = $messages[$state];
if ($savedPilot && $state === 'stale') { $stateTitle = 'Historical saved totals'; $stateText = 'The newest selected daily total was finalized more than 24 hours ago. This can be normal for a historical period.'; }
$selectedDays = count($report['daily']);
$daysWithData = count(array_filter($report['daily'], static fn (array $day): bool => $day['views'] !== null));
$coverage = sprintf('%d of %d selected %s %s verified data.',
    $daysWithData, $selectedDays, $selectedDays === 1 ? 'day' : 'days', $daysWithData === 1 ? 'has' : 'have');
$previousDaily = $report['previousDaily'] ?? [];
$hasPreviousDaily = array_filter($previousDaily, static fn (array $day): bool => $day['views'] !== null) !== [];
if ($savedPilot && $state === 'partial' && $daysWithData === 0 && $hasPreviousDaily) {
    $stateTitle = 'No saved totals for the selected dates';
    $stateText = 'The previous period has saved data. Missing dates in the selected period do not mean zero traffic.';
}
$canPairDays = $report['views'] !== null && $report['previousViews'] !== null && $previousDaily !== []
    && count($previousDaily) === count($report['daily']);
$canPairVisitorDays = $canPairDays && is_int($report['visitors'] ?? null) && is_int($report['previousVisitors'] ?? null)
    && count($daysWithVisitorEstimates) === $selectedDays
    && count(array_filter($previousDaily, static fn (array $day): bool => is_int($day['visitors'] ?? null))) === $selectedDays;

$maximum = max(1, ...array_map(static fn (array $day): int => (int) ($day['views'] ?? 0), [...$report['daily'], ...$previousDaily]));
?>
<style>
.stats{max-width:1100px;margin:0 auto;padding:28px 20px 48px;color:#182b43;line-height:1.6;overflow-wrap:anywhere}.stats *{box-sizing:border-box}.stats-head a,.stats-state a{color:#14528b}.stats :is(a,input,select,button,summary):focus-visible{outline:3px solid #14528b;outline-offset:4px}.stats a,.stats summary{min-height:44px;display:inline-flex;align-items:center}.stats-head{display:flex;justify-content:space-between;gap:20px;align-items:start}.stats h1{font-size:clamp(2rem,5vw,3rem);letter-spacing:-.04em;margin:0}.stats h2{font-size:1.2rem;margin:0 0 8px}.stats-kicker{text-transform:uppercase;letter-spacing:.1em;font-size:.8rem;font-weight:750;color:#345d75}.stats-sub{color:#496075;margin:6px 0 22px}.stats-state{border:1px solid #b9cddd;border-left:5px solid #246782;background:#eff7fa;border-radius:10px;padding:18px 22px;margin:20px 0}.stats-state p{margin:4px 0 0}.stats-filters{display:flex;flex-wrap:wrap;align-items:end;gap:14px;padding:20px;background:#f4f7fb;border:1px solid #d4dee8;border-radius:12px}.stats-filters label{display:flex;flex-direction:column;gap:5px;font-size:.9rem;font-weight:650;flex:1 1 150px}.stats-filters input,.stats-filters select,.stats-filters button{font:inherit;min-height:44px;padding:8px 10px;border:1px solid #698096;border-radius:6px;max-width:100%;width:100%;background:white;color:#182b43}.stats-filters button{background:#174e75;color:white;border-color:#174e75;width:auto;min-width:100px}.stats-dates{font-size:.9rem;color:#496075;margin:14px 0 24px}.stats-cards{display:grid;grid-template-columns:1fr 1fr;gap:18px;margin-bottom:22px}.stats-card{padding:22px;border:1px solid #d4dee8;border-radius:14px;background:white;box-shadow:0 3px 12px #213e5710}.stats-card .stats-value{font-size:2.8rem;line-height:1.25;letter-spacing:-.04em;font-weight:700;margin:12px 0;color:#153c59}.stats-card p{font-size:.9rem;color:#496075;margin:0}.stats-grid{display:grid;grid-template-columns:3fr 2fr;gap:20px}.stats-chart{display:flex;align-items:end;gap:4px;height:180px;border-bottom:1px solid #9aaebe;margin:24px 0 8px}.stats-day{flex:1;min-width:0;height:100%;display:flex;align-items:end}.stats-bar{background:#287587;border-radius:4px 4px 0 0;width:100%;min-height:2px}.stats-missing{height:100%;border:1px dashed #9aaebe;background:repeating-linear-gradient(135deg,#f1f5f8,#f1f5f8 6px,#e4edf2 6px,#e4edf2 7px);width:100%}.stats-range{display:flex;justify-content:space-between;font-size:.8rem;color:#496075}.stats table{width:100%;border-collapse:collapse;font-size:.9rem;margin-top:10px}.stats th,.stats td{text-align:left;padding:10px 6px;border-bottom:1px solid #d4dee8}.stats td:last-child,.stats th:last-child{text-align:right}.stats caption{text-align:left;color:#496075}.stats details{margin-top:12px}.stats-note{font-size:.9rem;color:#496075}.stats-warning{padding:14px;border:2px solid #976025;border-radius:8px;background:#fff8e8}.stats ol{padding-left:24px}.stats li{margin:12px 0}.stats-page{display:flex;justify-content:space-between;gap:16px}.stats-method{margin-top:24px;border-top:1px solid #d4dee8;padding-top:16px}
@media(max-width:700px){.stats{padding:20px 16px}.stats-head{display:block}.stats-grid{grid-template-columns:1fr}.stats-card{padding:18px}.stats-cards{gap:12px}.stats-card .stats-value{font-size:2.2rem}.stats-filters label{flex-basis:140px}.stats-chart{height:150px}}
.stats table{table-layout:fixed;font-variant-numeric:tabular-nums}.stats th:first-child{width:38%;white-space:nowrap}.stats th:nth-child(2){width:40%}.stats th:last-child{width:22%;white-space:nowrap}
@media(max-width:540px){.stats-cards{grid-template-columns:1fr}}
@media(prefers-reduced-motion:reduce){.stats *{scroll-behavior:auto;animation:none;transition:none}}
.stats-estimate-card{margin-top:20px}.stats-estimate-chart{display:flex;align-items:end;gap:4px;height:140px;padding-top:8px;border-bottom:1px solid currentColor;margin:10px 0 6px}
.stats-estimate-day{flex:1;min-width:0;height:100%;display:flex;align-items:end}.stats-estimate-bar{background:#6656a3;width:100%;min-height:2px;border-radius:4px 4px 0 0}
.stats-estimate-zero{width:100%;border-top:2px solid currentColor}.stats-estimate-missing{width:100%;height:100%;border:1px dashed currentColor}
:root[data-bs-theme="dark"] .stats-estimate-bar{background:#bfabea}
@media(prefers-color-scheme:dark){:root:not([data-bs-theme]) .stats-estimate-bar{background:#bfabea}}
.stats-empty-chart{margin:18px 0;padding:16px 18px;border:1px solid #c5d7e3;border-radius:10px;background:#f4f8fb;color:#25455c}.stats-empty-chart strong{display:block;color:#153c59}.stats-empty-chart p{margin:4px 0 0}
@media (prefers-color-scheme: dark) {
:root:not([data-bs-theme]) .stats{color:#e2eaf4;background:#101c2c}
:root:not([data-bs-theme]) .stats-head a,:root:not([data-bs-theme]) .stats-state a{color:#a4d8ff}
:root:not([data-bs-theme]) .stats :is(a,input,select,button,summary):focus-visible{outline-color:#a4d8ff}
:root:not([data-bs-theme]) .stats .site-navigation{--site-link-ink:#a4d8ff;--site-link-paper:#182637;--site-link-current:#203b50;--dash-muted:#bacbdd;--dash-subtle:#203b50}
:root:not([data-bs-theme]) .stats .site-navigation :is(a,summary):focus-visible{outline-color:#a4d8ff}
:root:not([data-bs-theme]) .stats :is(.stats-kicker,.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption){color:#bacbdd}
:root:not([data-bs-theme]) .stats :is(.stats-state,.stats-filters,.stats-card,.stats-empty-chart){background:#182637;border-color:#486079}
:root:not([data-bs-theme]) .stats .stats-state{border-left-color:#75c3d7}
:root:not([data-bs-theme]) .stats :is(.stats-value,.stats-empty-chart strong){color:#d6efff}
:root:not([data-bs-theme]) .stats .stats-empty-chart p{color:#c8dfed}
:root:not([data-bs-theme]) .stats-filters :is(input,select){color:#f1f6fc;background:#101c2c;border-color:#738ba4;color-scheme:dark}
:root:not([data-bs-theme]) .stats-filters button{color:#11283d;background:#a4d8ff;border-color:#a4d8ff}
:root:not([data-bs-theme]) .stats :is(th,td,.stats-method,.stats-chart){border-color:#486079}
:root:not([data-bs-theme]) .stats-bar{background:#74c8d5}
:root:not([data-bs-theme]) .stats-missing{border-color:#9fb4c7;background:repeating-linear-gradient(135deg,#1a2b3b,#1a2b3b 6px,#4d6477 6px,#4d6477 7px)}
:root:not([data-bs-theme]) .stats-warning{color:#ffe3b4;background:#392a19;border-color:#c7904e}
}

:root[data-bs-theme="dark"] .stats{color:#e2eaf4;background:#101c2c}
:root[data-bs-theme="dark"] .stats-head a,:root[data-bs-theme="dark"] .stats-state a{color:#a4d8ff}
:root[data-bs-theme="dark"] .stats :is(a,input,select,button,summary):focus-visible{outline-color:#a4d8ff}
:root[data-bs-theme="dark"] .stats .site-navigation{--site-link-ink:#a4d8ff;--site-link-paper:#182637;--site-link-current:#203b50;--dash-muted:#bacbdd;--dash-subtle:#203b50}
:root[data-bs-theme="dark"] .stats .site-navigation :is(a,summary):focus-visible{outline-color:#a4d8ff}
:root[data-bs-theme="dark"] .stats :is(.stats-kicker,.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption){color:#bacbdd}
:root[data-bs-theme="dark"] .stats :is(.stats-state,.stats-filters,.stats-card,.stats-empty-chart){background:#182637;border-color:#486079}
:root[data-bs-theme="dark"] .stats .stats-state{border-left-color:#75c3d7}
:root[data-bs-theme="dark"] .stats :is(.stats-value,.stats-empty-chart strong){color:#d6efff}
:root[data-bs-theme="dark"] .stats .stats-empty-chart p{color:#c8dfed}
:root[data-bs-theme="dark"] .stats-filters :is(input,select){color:#f1f6fc;background:#101c2c;border-color:#738ba4;color-scheme:dark}
:root[data-bs-theme="dark"] .stats-filters button{color:#11283d;background:#a4d8ff;border-color:#a4d8ff}
:root[data-bs-theme="dark"] .stats :is(th,td,.stats-method,.stats-chart){border-color:#486079}
:root[data-bs-theme="dark"] .stats-bar{background:#74c8d5}
:root[data-bs-theme="dark"] .stats-missing{border-color:#9fb4c7;background:repeating-linear-gradient(135deg,#1a2b3b,#1a2b3b 6px,#4d6477 6px,#4d6477 7px)}
:root[data-bs-theme="dark"] .stats-warning{color:#ffe3b4;background:#392a19;border-color:#c7904e}

.stats-chart.stats-chart-prior{height:180px;margin-top:12px}.stats-chart-prior .stats-bar{background:#6656a3}.stats-chart .stats-zero{width:100%;border-top:2px solid currentColor}.stats-chart-label{margin-top:18px;font-weight:650}
.stats-periods{display:flex;flex-wrap:wrap;align-items:center;gap:12px 24px;margin:12px 0}.stats-periods a{color:inherit}
.stats-grid > .stats-card{min-width:0}
.stats th .stats-note{white-space:normal;overflow-wrap:anywhere}
:is(#statistics-paired-days,#statistics-visitor-comparison) table{table-layout:fixed}
:is(#statistics-paired-days,#statistics-visitor-comparison) :is(th,td,caption,time){white-space:normal;overflow-wrap:anywhere}

/* Keep Statistics in the same red, warm-neutral product family as the site panel. */
.stats {
    --stats-ink: #292329;
    --stats-muted: #605760;
    --stats-line: #d9cdd3;
    --stats-surface: #fff;
    --stats-wash: #f7f2f4;
    --stats-canvas: #fbf9fa;
    --stats-accent: #a51d2e;
    --stats-accent-soft: #fff0f1;
    --stats-prior: #62556c;
    max-width: 1180px;
    color: var(--stats-ink);
    background: var(--stats-canvas);
}
.stats :is(a,summary) { color: var(--stats-accent); text-underline-offset: .2em; }
.stats :is(a,input,select,button,summary):focus-visible { outline-color: var(--stats-accent); }
.stats .stats-head { position: relative; padding-block: 1.25rem 1.75rem; margin-bottom: 1.2rem; border-bottom: 1px solid var(--stats-line); }
.stats .stats-head::before { content: ""; position: absolute; inset-block-start: 0; inset-inline-start: 0; inline-size: 3.5rem; block-size: .3rem; background: var(--stats-accent); border-radius: .2rem; }
.stats .stats-head h1 { font-size: clamp(2.2rem, 5vw, 3.5rem); font-weight: 760; line-height: 1.08; }
.stats :is(.stats-kicker,.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption) { color: var(--stats-muted); }
.stats .stats-kicker { color: var(--stats-accent); }
.stats .stats-state { border-color: var(--stats-line); border-inline-start: 5px solid var(--stats-accent); background: var(--stats-accent-soft); border-radius: .85rem; }
.stats .stats-state a { color: var(--stats-accent); }
.stats .stats-filters { background: var(--stats-wash); border-color: var(--stats-line); border-radius: 1rem; }
.stats .stats-filters :is(input,select) { background: var(--stats-surface); border-color: #817680; color: var(--stats-ink); }
.stats .stats-filters button { background: var(--stats-accent); border-color: var(--stats-accent); color: #fff; font-weight: 700; border-radius: .55rem; cursor: pointer; }
.stats .stats-filters button:hover { background: #851626; border-color: #851626; }
.stats .stats-card { position: relative; background: var(--stats-surface); border-color: var(--stats-line); border-radius: 1rem; box-shadow: 0 10px 28px rgb(43 21 34 / .045); }
.stats .stats-cards > .stats-card { border-block-start: .3rem solid var(--stats-accent); }
.stats .stats-card .stats-value { color: var(--stats-ink); font-variant-numeric: tabular-nums; }
.stats :is(th,td,.stats-method,.stats-chart,.stats-estimate-chart) { border-color: var(--stats-line); }
.stats .stats-bar { background: var(--stats-accent); }
.stats .stats-chart-prior .stats-bar { background: var(--stats-prior); }
.stats .stats-estimate-bar { background: var(--stats-accent); }
.stats .stats-missing { border-color: var(--stats-line); background: repeating-linear-gradient(135deg,var(--stats-wash),var(--stats-wash) 6px,var(--stats-line) 6px,var(--stats-line) 7px); }
.stats .stats-empty-chart { border-color: var(--stats-line); background: var(--stats-wash); color: var(--stats-ink); }
.stats .stats-empty-chart :is(strong,p) { color: var(--stats-ink); }
.stats .stats-state--illustrated { display: grid; grid-template-columns: minmax(0,1fr) minmax(11rem,18rem); align-items: center; gap: 1rem; }
.stats .stats-state--illustrated .stats-state-copy { min-width: 0; }
.stats .stats-state--illustrated .stats-state-scene { width: 100%; margin: 0; align-self: end; }
.stats .stats-state--illustrated .stats-state-scene img { display: block; width: 100%; height: auto; }
.stats .stats-page { align-items: baseline; padding: .3rem 0; }
.stats .stats-page strong { color: var(--stats-accent); font-variant-numeric: tabular-nums; white-space: nowrap; }
.stats .stats-periods a { font-weight: 650; }
.stats .site-navigation { --site-link-ink: var(--stats-accent); --site-link-paper: var(--stats-surface); --site-link-current: var(--stats-accent-soft); --dash-muted: var(--stats-muted); --dash-subtle: var(--stats-wash); }
@media (min-width: 768px) {
    .stats .site-navigation .site-navigation-wide { display: grid; grid-template-columns: repeat(auto-fit,minmax(min(100%,18rem),1fr)); gap: 1rem; }
    .stats .site-navigation-group { padding: 1rem; border: 1px solid var(--stats-line); border-radius: .85rem; background: var(--stats-surface); }
    .stats .site-navigation .site-navigation-group-links { flex-direction: row; flex-wrap: wrap; gap: .25rem; }
    .stats .site-navigation .site-link { width: auto; padding: .4rem .65rem; font-size: .9rem; }
    .stats .site-navigation .site-link[aria-current] { background: var(--stats-accent-soft); }
}
@media (max-width: 700px) {
    .stats .stats-head { display: grid; gap: .5rem; }
    .stats .stats-filters { gap: .8rem; padding: 1rem; }
    .stats .stats-filters label { flex-basis: min(100%, 11rem); }
    .stats .stats-card { padding: 1.2rem; }
    .stats .stats-state--illustrated { grid-template-columns: minmax(0,1fr); }
    .stats .stats-state--illustrated .stats-state-scene { max-width: 13rem; justify-self: end; }
}
@media (max-width: 540px) {
    .stats .stats-filters button { width: 100%; }
    .stats .stats-page { flex-wrap: wrap; }
}
@media (prefers-color-scheme: dark) {
    :root:not([data-bs-theme]) .stats {
        --stats-ink: #f6f1f3; --stats-muted: #d1c5cd; --stats-line: #6e606a;
        --stats-surface: #29252b; --stats-wash: #302a31; --stats-canvas: #1b181c;
        --stats-accent: #ff9baa; --stats-accent-soft: #3c282f; --stats-prior: #c8b4d1;
    }
}
:root[data-bs-theme="dark"] .stats {
    --stats-ink: #f6f1f3; --stats-muted: #d1c5cd; --stats-line: #6e606a;
    --stats-surface: #29252b; --stats-wash: #302a31; --stats-canvas: #1b181c;
    --stats-accent: #ff9baa; --stats-accent-soft: #3c282f; --stats-prior: #c8b4d1;
}
:root[data-bs-theme="dark"] .stats { background: var(--stats-canvas); }
:root[data-bs-theme="dark"] .stats .site-navigation { --site-link-ink: var(--stats-accent); --site-link-paper: var(--stats-surface); --site-link-current: var(--stats-accent-soft); --dash-muted: var(--stats-muted); --dash-subtle: var(--stats-wash); }
:root[data-bs-theme="dark"] .stats,
:root[data-bs-theme="dark"] .stats :is(.stats-head a,.stats-state a,.stats-kicker,.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption,.stats-card,.stats-value,.stats-empty-chart,.stats-empty-chart strong,.stats-empty-chart p) { color: var(--stats-ink); }
:root[data-bs-theme="dark"] .stats :is(.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption) { color: var(--stats-muted); }
:root[data-bs-theme="dark"] .stats :is(.stats-head a,.stats-state a,.stats-kicker) { color: var(--stats-accent); }
:root[data-bs-theme="dark"] .stats :is(.stats-state,.stats-filters,.stats-card,.stats-empty-chart) { border-color: var(--stats-line); }
:root[data-bs-theme="dark"] .stats .stats-state { border-inline-start-color: var(--stats-accent); background: var(--stats-accent-soft); }
:root[data-bs-theme="dark"] .stats .stats-filters { background: var(--stats-wash); }
:root[data-bs-theme="dark"] .stats :is(.stats-card,.stats-empty-chart) { background: var(--stats-surface); }
:root[data-bs-theme="dark"] .stats .stats-filters button { color: #32151d; background: var(--stats-accent); border-color: var(--stats-accent); }
:root[data-bs-theme="dark"] .stats :is(.stats-bar,.stats-estimate-bar) { background: var(--stats-accent); }
:root[data-bs-theme="dark"] .stats .stats-chart-prior .stats-bar { background: var(--stats-prior); }
:root[data-bs-theme="dark"] .stats .stats-missing { border-color: var(--stats-line); background: repeating-linear-gradient(135deg,var(--stats-wash),var(--stats-wash) 6px,var(--stats-line) 6px,var(--stats-line) 7px); }
:root[data-bs-theme="dark"] .stats .stats-filters :is(input,select) { color: var(--stats-ink); background: #221e23; border-color: #a498a2; }
:root[data-bs-theme="dark"] .stats .stats-filters button:hover { background: #ffbdc6; border-color: #ffbdc6; }
@media (prefers-color-scheme: dark) {
    :root:not([data-bs-theme]) .stats,
    :root:not([data-bs-theme]) .stats :is(.stats-head a,.stats-state a,.stats-kicker,.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption,.stats-card,.stats-value,.stats-empty-chart,.stats-empty-chart strong,.stats-empty-chart p) { color: var(--stats-ink); }
    :root:not([data-bs-theme]) .stats { background: var(--stats-canvas); }
    :root:not([data-bs-theme]) .stats .site-navigation { --site-link-ink: var(--stats-accent); --site-link-paper: var(--stats-surface); --site-link-current: var(--stats-accent-soft); --dash-muted: var(--stats-muted); --dash-subtle: var(--stats-wash); }
    :root:not([data-bs-theme]) .stats :is(.stats-sub,.stats-dates,.stats-card p,.stats-range,.stats-note,caption) { color: var(--stats-muted); }
    :root:not([data-bs-theme]) .stats :is(.stats-head a,.stats-state a,.stats-kicker) { color: var(--stats-accent); }
    :root:not([data-bs-theme]) .stats :is(.stats-state,.stats-filters,.stats-card,.stats-empty-chart) { border-color: var(--stats-line); }
    :root:not([data-bs-theme]) .stats .stats-state { border-inline-start-color: var(--stats-accent); background: var(--stats-accent-soft); }
    :root:not([data-bs-theme]) .stats .stats-filters { background: var(--stats-wash); }
    :root:not([data-bs-theme]) .stats :is(.stats-card,.stats-empty-chart) { background: var(--stats-surface); }
    :root:not([data-bs-theme]) .stats .stats-filters button { color: #32151d; background: var(--stats-accent); border-color: var(--stats-accent); }
    :root:not([data-bs-theme]) .stats :is(.stats-bar,.stats-estimate-bar) { background: var(--stats-accent); }
    :root:not([data-bs-theme]) .stats .stats-chart-prior .stats-bar { background: var(--stats-prior); }
    :root:not([data-bs-theme]) .stats .stats-missing { border-color: var(--stats-line); background: repeating-linear-gradient(135deg,var(--stats-wash),var(--stats-wash) 6px,var(--stats-line) 6px,var(--stats-line) 7px); }
    :root:not([data-bs-theme]) .stats .stats-filters :is(input,select) { color: var(--stats-ink); background: #221e23; border-color: #a498a2; }
    :root:not([data-bs-theme]) .stats .stats-filters button:hover { background: #ffbdc6; border-color: #ffbdc6; }
}

/* Exact dates are a second step; the preset and timezone fit on one row. */
.stats .stats-custom-dates{display:flex;flex:1 1 100%;flex-wrap:wrap;gap:14px}
.stats .stats-custom-dates label{flex:1 1 150px}
.stats .stats-custom-dates[hidden]{display:none}
.stats .stats-page-ranking{list-style:none;counter-reset:rank;margin:1rem 0;padding:0}
.stats .stats-page-ranking li{counter-increment:rank;position:relative;padding:0 0 .9rem 2rem;margin:0 0 .9rem;border-bottom:1px solid var(--stats-line)}
.stats .stats-page-ranking li::before{content:counter(rank, decimal-leading-zero);position:absolute;inset-inline-start:0;inset-block-start:0;color:var(--stats-muted);font-size:.8rem;font-weight:750;font-variant-numeric:tabular-nums}
.stats .stats-page-ranking .stats-page{align-items:baseline;min-width:0}
.stats .stats-page-ranking .stats-page strong{margin-inline-start:auto}
.stats .stats-page-track,.stats .stats-coverage-track{display:flex;overflow:hidden;block-size:.5rem;border-radius:99px;background:var(--stats-wash);margin-block-start:.55rem}
.stats .stats-page-fill{display:block;background:var(--stats-accent);border-radius:99px}
.stats .stats-coverage-track{block-size:1rem;margin-block:.75rem 1rem}
.stats .stats-coverage-track span{display:block;min-inline-size:0}
.stats .stats-coverage-listed{background:var(--stats-accent)}
.stats .stats-coverage-other{background:var(--stats-prior)}
.stats .stats-coverage-unassigned{background:var(--stats-line)}
.stats .stats-coverage-list{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.7rem;margin:0}
.stats .stats-coverage-list div{padding:.75rem;border:1px solid var(--stats-line);border-radius:.65rem;min-width:0}
.stats .stats-coverage-list dt{font-size:.8rem;line-height:1.35;color:var(--stats-muted)}
.stats .stats-coverage-list dd{margin:.35rem 0 0;font-size:1.2rem;font-weight:750;font-variant-numeric:tabular-nums}
.stats .stats-coverage-card{margin-top:1.2rem;padding:1.2rem}
.stats .stats-coverage-card > summary{font-weight:700}
@media(max-width:540px){.stats .stats-coverage-list{grid-template-columns:1fr}}
</style>
<script src="/assets/statistics-filters.js" defer></script>
<section class="stats" id="statistics" aria-labelledby="statistics-title">
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <header class="stats-head"><div><div class="stats-kicker">Website insights</div><h1 id="statistics-title">Statistics</h1><p class="stats-sub"><?= e($site['website_name'] ?? $site['name']) ?><?php if ($site['website_name'] !== null): ?> · <?= e($site['name']) ?><?php endif; ?></p></div><a href="/services/<?= e($site['id']) ?>">← Website overview</a></header>
    <?php if (isset($workspaceHasSiteRecord) && !$workspaceHasSiteRecord): ?>
    <section class="stats-state" id="statistics-custom-hosting" aria-labelledby="statistics-custom-hosting-title">
        <h2 id="statistics-custom-hosting-title">Statistics for your custom website</h2>
        <p>You can keep your existing website; using Builder is not required. <?= $savedPilot ? 'This pilot can show verified saved daily totals without installing anything on your website.' : 'Visitor collection is not connected, so this screen cannot show traffic yet.' ?></p>
        <p>Domain and HTTPS checks are separate from visitor statistics. Review your hosting setup or open the connection checks for this website.</p>
        <p class="d-flex flex-wrap gap-3 mb-0"><a href="/services/<?= e($site['id']) ?>#site-health">Review hosting setup</a><a href="/services/<?= e($site['id']) ?>/connection">Check website connection</a></p>
    </section>
    <?php endif; ?>
    <?php if (!empty($syntheticPreview)): ?><p class="stats-warning"><strong>Synthetic preview — not real traffic.</strong> Test fixtures only. Live collection is unavailable.</p><?php endif; ?>
    <?php if ($notice !== ''): ?><p class="stats-warning" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <form class="stats-filters" method="get" action="/services/<?= e($site['id']) ?>/statistics" aria-label="Statistics date filters" data-statistics-filters>
        <label><span id="statistics-period-label">Period</span><select name="period" aria-labelledby="statistics-period-label"><?php foreach (['7'=>'Last 7 completed days','30'=>'Last 30 completed days','custom'=>'Custom range'] as $value=>$label): ?><option value="<?= e($value) ?>" <?= $period->preset === (string) $value ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
        <div class="stats-custom-dates" data-statistics-custom-dates>
            <label>Start (custom only)<input type="date" name="start" value="<?= e($period->start->format('Y-m-d')) ?>"></label>
            <label>End (custom only)<input type="date" name="end" value="<?= e($period->end->format('Y-m-d')) ?>"></label>
        </div>
        <label>Reporting timezone<input name="timezone" value="<?= e($period->timezone) ?>" list="statistics-zones" maxlength="100" required></label>
        <datalist id="statistics-zones"><?php foreach (['UTC','Europe/London','America/New_York','America/Los_Angeles','Asia/Tokyo','Australia/Sydney'] as $zone): ?><option value="<?= e($zone) ?>"><?php endforeach; ?></datalist>
        <button type="submit">Apply dates</button>
    </form>
    <nav class="stats-periods" aria-label="Report periods">
        <?php if (($previousQuery = $period->adjacentQuery(false)) !== null): ?>
            <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($previousQuery) ?>">Previous period</a>
        <?php endif; ?>
        <?php if (($nextQuery = $period->adjacentQuery(true)) !== null): ?>
            <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($nextQuery) ?>">Next period</a>
        <?php else: ?>
            <span>No later completed period</span>
        <?php endif; ?>
    </nav>
    <p class="stats-dates"><?= e($period->start->format('d M Y')) ?> – <?= e($period->end->format('d M Y')) ?> · <?= e($period->timezone) ?> calendar days (1–31 completed days). Reporting timezone is not a saved site setting.<br>Previous period: <?= e($period->previousStart->format('d M Y')) ?> – <?= e($previousEnd->format('d M Y')) ?>.<br>Last update: <?= $report['updated'] === null ? 'Not available' : e($report['updated']) . ' (UTC)' ?> · Sampling: <?= $savedPilot ? 'Not supplied' : ($state === 'unavailable' ? 'Unknown' : 'None in this contract') ?></p>
    <?php
    $missingPeriods = [];
    if (!$blankChart) {
        foreach (['Selected period' => $report['daily'], 'Previous period' => $previousDaily] as $label => $rows) {
            $missingDates = [];
            foreach ($rows as $day) {
                if ($day['views'] === null) { $missingDates[] = $day['date']; }
            }
            if ($missingDates !== []) { $missingPeriods[$label] = $missingDates; }
        }
    }
    ?>
    <section class="stats-state<?= $state === 'unavailable' ? ' stats-state--illustrated' : '' ?>" aria-labelledby="statistics-status">
        <div class="stats-state-copy">
        <h2 id="statistics-status"><?= e($stateTitle) ?></h2>
        <?php if ($missingPeriods !== []): ?>
            <details class="mt-1">
                <summary>See dates without verified totals</summary>
                <p>These dates use <?= e($period->timezone) ?>. A missing total does not mean zero traffic.</p>
                <?php foreach ($missingPeriods as $label => $missingDates): ?>
                    <div class="mt-2 mb-2">
                        <h3 class="h6 mb-1"><?= e($label) ?></h3>
                        <ul class="list-inline mb-0" aria-label="<?= e($label . ' dates without verified totals') ?>">
                            <?php foreach ($missingDates as $date): ?>
                                <li class="list-inline-item my-1"><time datetime="<?= e($date) ?>"><?= e($date) ?></time></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endforeach; ?>
            </details>
        <?php endif; ?>
        <p><?= e($stateText) ?></p>
        <?php if (isset($statisticsSourceRecovery)): ?>
            <p><a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsSourceRecovery['query']) ?>"><?= e($statisticsSourceRecovery['label']) ?></a></p>
        <?php endif; ?>
        <p id="statistics-coverage"><strong>Data coverage:</strong> <?= e($coverage) ?></p>
        <?php if (isset($statisticsCompleteSubrange)): ?>
            <p><a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsCompleteSubrange['query']) ?>">Show complete dates: <?= e($statisticsCompleteSubrange['label']) ?></a></p>
            <p>See totals for this shorter period. The missing days are not counted as zero.</p>
        <?php elseif (isset($statisticsPreviousSubrange)): ?>
            <p><a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsPreviousSubrange['query']) ?>">Show earlier complete dates: <?= e($statisticsPreviousSubrange['label']) ?></a></p>
            <p>Open a separate report for the verified dates from the previous period.</p>
        <?php endif; ?>
        </div>
        <?php if ($state === 'unavailable'): ?>
            <figure class="stats-state-scene" aria-hidden="true">
                <img src="/assets/scenes/sitecritter-statistics-guide-v1-512.webp"
                     srcset="/assets/scenes/sitecritter-statistics-guide-v1-512.webp 512w, /assets/scenes/sitecritter-statistics-guide-v1-1024.webp 1024w, /assets/scenes/sitecritter-statistics-guide-v1-1536.webp 1536w"
                     sizes="(min-width: 44rem) 18rem, 13rem" width="1536" height="1024" alt="" loading="lazy" decoding="async">
            </figure>
        <?php endif; ?>
    </section>
    <?php if (isset($report['olderSavedDay']) || isset($report['newerSavedDay'])): ?>
        <nav class="stats-note" aria-label="Saved days outside this period">
            <div class="d-flex flex-wrap gap-3">
                <?php foreach (['olderSavedDay'=>'an older', 'newerSavedDay'=>'a newer'] as $outsideKey=>$outsideLabel): ?>
                    <?php if (isset($report[$outsideKey])): ?>
                        <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($report[$outsideKey]['query']) ?>">Open <?= e($outsideLabel) ?> saved day: <?= e($report[$outsideKey]['label']) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
            <p>This opens a separate report in <?= e($period->timezone) ?>. It does not fill missing dates.</p>
        </nav>
    <?php endif; ?>
    <section class="stats-cards" aria-label="Traffic summaries">
        <article class="stats-card"><h2>Estimated visitors</h2><div class="stats-value"><?= $number($report['visitors']) ?></div><p><?= e($compare($report['visitors'], $report['previousVisitors'])) ?></p><?php if ($savedPilot && $report['views'] !== null && $report['visitors'] === null): ?><p>The saved source did not supply visitor estimates for every selected day. Page views are still available.</p><?php else: ?><p>Sum of daily visitor estimates. A returning browser can count again on another day; this is not unique people.</p><?php endif; ?><?php if ($daysWithVisitorEstimates !== []): ?><a href="#statistics-estimated-visitors">See the daily visitor chart</a><?php endif; ?></article>
        <article class="stats-card"><h2>Page views</h2><div class="stats-value"><?= $number($report['views']) ?></div><p><?= e($compare($report['views'], $report['previousViews'])) ?></p></article>
    </section>
    <div class="stats-grid">
        <section class="stats-card" aria-labelledby="statistics-trend"><h2 id="statistics-trend">Traffic over time</h2><p>Page views by local date.</p>
            <?php if (is_string($statisticsDailyExportQuery ?? null)): ?>
                <p class="stats-note">
                    <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsDailyExportQuery) ?>">Download daily totals (CSV)</a>
                    <span>Includes only saved totals for these dates, not individual visits or page paths.</span>
                </p>
            <?php endif; ?>
            <?php if (is_string($statisticsComparisonExportQuery ?? null)): ?>
                <p class="stats-note">
                    <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsComparisonExportQuery) ?>">Download both periods (CSV)</a>
                    <span>Includes one row per saved day, labeled Selected or Previous.</span>
                </p>
            <?php endif; ?>
            <?php if ($blankChart): ?>
                <div class="stats-empty-chart"><strong>No traffic history to chart</strong><p><?= $savedPilot ? 'No verified figures are available for this view.' : 'Traffic has not been collected for this website. Changing the dates only changes which days are shown; it does not import data.' ?></p></div>
            <?php else: ?>
                <p class="stats-note">Hatching means unavailable; a short line at the baseline means zero.</p>
                <?php if ($hasPreviousDaily): ?><p class="stats-note">Both charts use the same scale: 0 to <?= $number($maximum) ?> views.</p><?php endif; ?>
                <h3 class="stats-note stats-chart-label">Selected period</h3>
                <div class="stats-chart" role="img" aria-label="Selected period page views by day. Exact values and missing days are in the Traffic data table below."><?php foreach ($report['daily'] as $row): ?><div class="stats-day"><?php if ($row['views'] === null): ?><div class="stats-missing"></div><?php elseif ($row['views'] === 0): ?><div class="stats-zero"></div><?php else: ?><div class="stats-bar" style="height:<?= (int) round($row['views'] / $maximum * 100) ?>%"></div><?php endif; ?></div><?php endforeach; ?></div>
                <div class="stats-range"><span><?= e($period->start->format('d M')) ?></span><span><?= e($period->end->format('d M')) ?></span></div>
                <?php if ($hasPreviousDaily): ?>
                    <h3 class="stats-note stats-chart-label">Previous period</h3>
                    <div class="stats-chart stats-chart-prior" role="img" aria-label="Previous period page views by day, on the same scale as the selected period. Exact values and missing days are in the Previous period daily totals table below."><?php foreach ($previousDaily as $row): ?><div class="stats-day"><?php if ($row['views'] === null): ?><div class="stats-missing"></div><?php elseif ($row['views'] === 0): ?><div class="stats-zero"></div><?php else: ?><div class="stats-bar" style="height:<?= (int) round($row['views'] / $maximum * 100) ?>%"></div><?php endif; ?></div><?php endforeach; ?></div>
                    <div class="stats-range"><span><?= e($period->previousStart->format('d M')) ?></span><span><?= e($previousEnd->format('d M')) ?></span></div>
                <?php endif; ?>
            <?php endif; ?>
            <details id="statistics-traffic-table" tabindex="-1"<?= $blankChart ? '' : ' open' ?>><summary>Traffic data table</summary><table><caption>Daily totals · <?= e($period->timezone) ?>. — means unavailable.</caption><thead><tr><th scope="col">Date</th><th scope="col">Estimated visitors</th><th scope="col">Views</th></tr></thead><tbody><?php foreach ($report['daily'] as $row): ?><tr><th scope="row"><?= e($row['date']) ?><?php if (($finalized = $dailyFinalized($row)) !== null): ?><br><small class="stats-note">Finalized <time datetime="<?= e($finalized->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($finalized->format('d M Y H:i:s')) ?> UTC</time></small><?php endif; ?></th><td><?= $number($row['visitors']) ?></td><td><?= $number($row['views']) ?></td></tr><?php endforeach; ?></tbody></table></details>
            <?php if ($hasPreviousDaily): ?>
                <details id="statistics-previous-daily">
                    <summary>Previous period daily totals</summary>
                    <table>
                        <caption><?= e($period->previousStart->format('d M Y')) ?> – <?= e($previousEnd->format('d M Y')) ?> · <?= e($period->timezone) ?>. — means unavailable, not zero.</caption>
                        <thead><tr><th scope="col">Date</th><th scope="col">Estimated visitors</th><th scope="col">Views</th></tr></thead>
                        <tbody><?php foreach ($previousDaily as $row): ?><tr><th scope="row"><?= e($row['date']) ?><?php if (($finalized = $dailyFinalized($row)) !== null): ?><br><small class="stats-note">Finalized <time datetime="<?= e($finalized->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($finalized->format('d M Y H:i:s')) ?> UTC</time></small><?php endif; ?></th><td><?= $number($row['visitors']) ?></td><td><?= $number($row['views']) ?></td></tr><?php endforeach; ?></tbody>
                    </table>
                </details>
            <?php endif; ?>
            <?php if ($canPairDays): ?>
                <details id="statistics-paired-days">
                    <summary>Compare page views day by day</summary>
                    <table>
                        <caption>Views for the first day of each period, then the second, and so on. Dates use <?= e($period->timezone) ?>.</caption>
                        <thead><tr><th scope="col">Selected day</th><th scope="col">Previous day</th><th scope="col">View change</th></tr></thead>
                        <tbody>
                        <?php foreach ($report['daily'] as $index => $day):
                            $prior = $previousDaily[$index] ?? null;
                            $difference = is_int($day['views']) && is_int($prior['views'] ?? null) ? $day['views'] - $prior['views'] : null; ?>
                            <tr>
                                <th scope="row"><time datetime="<?= e($day['date']) ?>"><?= e($day['date']) ?></time><br><?= $number($day['views']) ?> views</th>
                                <td><?php if ($prior !== null): ?><time datetime="<?= e($prior['date']) ?>"><?= e($prior['date']) ?></time><br><?= $number($prior['views']) ?> views<?php else: ?>Unavailable<?php endif; ?></td>
                                <td><?= $difference === null ? 'Unavailable' : ($difference === 0 ? 'No change' : $number(abs($difference)) . ($difference > 0 ? ' more' : ' fewer')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </details>
            <?php endif; ?>
        </section>
        <section class="stats-card" aria-labelledby="statistics-pages"><h2 id="statistics-pages">Popular pages</h2><p><?= $savedPilot && empty($report['pageBreakdownAvailable']) ? 'Not included in saved daily totals.' : ($report['pages'] === [] ? 'Ranked by eligible page views.' : 'Ranked by eligible page views. Bar lengths compare with the leading page.') ?></p><?php if ($report['pages'] === []): ?><p class="stats-note" style="margin-top:24px"><?= !empty($report['pageBreakdownAvailable']) ? 'No eligible public page views in this completed period.' : ($savedPilot ? 'Page rankings need a complete, currently verified public-page breakdown for the selected dates.' : ($report['views'] === 0 ? 'No eligible page views in this completed period.' : 'Page rankings are unavailable until complete traffic history is connected.')) ?></p><?php else: ?><ol class="stats-page-ranking"><?php foreach ($report['pages'] as $page): ?><li><div class="stats-page"><span>Public page <?= e($page['page']) ?></span><strong><?= $number($page['views']) ?> views</strong></div><div class="stats-page-track" aria-hidden="true"><span class="stats-page-fill" style="width:<?= e((string) round($page['views'] / max(1, $report['pages'][0]['views']) * 100, 1)) ?>%"></span></div></li><?php endforeach; ?></ol><p class="stats-note">Only approved public page identifiers are shown. No URLs, queries or private page paths.</p><?php endif; ?><?php if ($savedPilot && !empty($report['pageBreakdownAvailable']) && is_int($report['views'])):
            $rankedViews = array_sum(array_column($report['pages'], 'views'));
            $otherViews = $report['views'] - $rankedViews;
            if ($report['views'] > 0 && $otherViews >= 0): ?>
            <p class="stats-note" id="statistics-rank-coverage"><?= $number($rankedViews) ?> of <?= $number($report['views']) ?> page views are shown in this ranking.<?php if ($otherViews > 0): ?>
                The other <?= $number($otherViews) ?> are included in the site total, not in this list.<?php endif; ?></p>
            <?php endif; ?>
        <?php endif; ?></section>
    </div>
    <?php if (isset($report['pageViewCoverage'])): ?>
        <details class="stats-card stats-coverage-card" id="statistics-page-coverage">
            <summary>Where the selected period’s page views went</summary>
            <?php if ($report['views'] > 0): ?>
                <div class="stats-coverage-track" aria-hidden="true">
                    <span class="stats-coverage-listed" style="width:<?= e((string) round($report['pageViewCoverage']['listedViews'] / $report['views'] * 100, 1)) ?>%"></span>
                    <span class="stats-coverage-other" style="width:<?= e((string) round($report['pageViewCoverage']['otherPublicViews'] / $report['views'] * 100, 1)) ?>%"></span>
                    <span class="stats-coverage-unassigned" style="width:<?= e((string) round($report['pageViewCoverage']['unassignedViews'] / $report['views'] * 100, 1)) ?>%"></span>
                </div>
            <?php endif; ?>
            <dl class="stats-coverage-list">
                <div><dt>Views of pages listed above</dt><dd><?= $number($report['pageViewCoverage']['listedViews']) ?></dd></div>
                <div><dt>Views of other eligible public pages</dt><dd><?= $number($report['pageViewCoverage']['otherPublicViews']) ?></dd></div>
                <div><dt>Views not assigned to an approved public page</dt><dd><?= $number($report['pageViewCoverage']['unassignedViews']) ?></dd></div>
            </dl>
            <p>These counts add up to the selected period’s saved page views. Unassigned views do not reveal the page or the visitor.</p>
        </details>
    <?php endif; ?>
    <?php if ($daysWithVisitorEstimates !== []): ?>
        <section class="stats-card stats-estimate-card" id="statistics-estimated-visitors" tabindex="-1" aria-labelledby="statistics-estimated-visitors-title">
            <h2 id="statistics-estimated-visitors-title">Estimated visitors by day</h2>
            <p>Selected period · <?= e($period->timezone) ?>. A dashed outline is unavailable; a short line at the baseline is a recorded zero.</p>
            <p><?= $visitorScale === 0 ? 'All recorded days have zero estimated visitors.' : 'Scale: 0 to ' . $number($visitorScale) . ' estimated visitors.' ?></p>
            <div class="stats-estimate-chart" role="img" aria-label="Estimated visitors for each selected day. Exact values and unavailable days are in the Traffic data table above.">
                <?php foreach ($report['daily'] as $day): ?>
                    <div class="stats-estimate-day" aria-hidden="true">
                        <?php if ($day['visitors'] === null): ?><div class="stats-estimate-missing"></div>
                        <?php elseif ($day['visitors'] === 0): ?><div class="stats-estimate-zero"></div>
                        <?php else: ?><div class="stats-estimate-bar" style="height:<?= (int) round($day['visitors'] / $visitorScale * 100) ?>%"></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
            <div class="stats-range"><span><?= e($period->start->format('d M')) ?></span><span><?= e($period->end->format('d M')) ?></span></div>
            <a href="#statistics-traffic-table">Go to the Traffic data table</a>
            <?php if ($canPairVisitorDays): ?>
                <details id="statistics-visitor-comparison">
                    <summary>Compare visitor estimates day by day</summary>
                    <table>
                        <caption>First day of each period, then second, and so on. Dates use <?= e($period->timezone) ?>. These are daily estimates, not unique people across the period.</caption>
                        <thead><tr><th scope="col">Selected day</th><th scope="col">Previous day</th><th scope="col">Change</th></tr></thead>
                        <tbody>
                        <?php foreach ($report['daily'] as $index => $day):
                            $prior = $previousDaily[$index];
                            $difference = $day['visitors'] - $prior['visitors']; ?>
                            <tr>
                                <th scope="row"><time datetime="<?= e($day['date']) ?>"><?= e($day['date']) ?></time><br><?= $number($day['visitors']) ?> estimated</th>
                                <td><time datetime="<?= e($prior['date']) ?>"><?= e($prior['date']) ?></time><br><?= $number($prior['visitors']) ?> estimated</td>
                                <td><?= $difference === 0 ? 'No change' : $number(abs($difference)) . ($difference > 0 ? ' more' : ' fewer') ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </details>
            <?php endif; ?>
        </section>
    <?php endif; ?>
    <details class="stats-method"><summary>How these figures are defined</summary><?php if ($savedPilot): ?><p>The pilot reads finalized daily totals from a separate source; this screen does not collect or verify individual visits. Daily visitor estimates are added together, so the same visitor may count on several dates. A missing date is not zero.</p><p>No tracker, URL, page path, visitor identifier or cookie is written by the dashboard. Sampling and filtering details are not available in these saved totals.</p><?php else: ?><p>A view is one distinct eligible event for an approved public page. Repeated event IDs count once; conflicting duplicates invalidate the report. Known bots and internal traffic are excluded according to trusted source flags, not inferred by this dashboard.</p><p>Estimated visitors count distinct site-local, day-scoped tokens each day, then sum the daily counts. Tokens do not identify people. Missing source coverage is unknown, even when no events were supplied. A verified complete day with no eligible events is zero. Rankings and totals use the same filtered events.</p><p>No tracker, cookies, visitor logs or provider are enabled here. Actual filtering accuracy, retention, consent/privacy notice, custom-site and builder-site collection, abuse limits and runtime acceptance remain unverified before any live collection is approved.</p><?php endif; ?></details>
</section>
