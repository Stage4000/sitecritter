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
    [$statisticsOpenTable, $statisticsRejectedDates, $statisticsSourceRangeQuery, $statisticsSourceRangeTable] = $scope('statisticsOpenTable', 'statisticsRejectedDates', 'statisticsSourceRangeQuery', 'statisticsSourceRangeTable');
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
    'unavailable'=>['Collection not connected', 'There’s no traffic source connected to this report yet. Dashes mean figures are unavailable. Your website may still have visitors.'],
    'noSavedDays'=>['No saved totals for these dates', 'No finalized daily totals match this date range. Try a different period. Missing data is not zero traffic.'],
    'savedZoneMismatch'=>['Choose the source reporting timezone', 'Saved totals use ' . ($statisticsSourceZone ?? '') . ' calendar days. Totals cannot be converted from one timezone to another.'],
    'savedDaysError'=>['Saved totals are temporarily unavailable', 'Reload this page to try again. Your website is unaffected; no traffic figures are shown while the saved report cannot be verified.'],
    'partial'=>['History incomplete', 'Some days are missing or unverified. Totals, comparison and rankings are withheld until the whole selected period is complete.'],
    'stale'=>['Update overdue', 'These are the last available figures. The source has not updated for more than 24 hours.'],
    'ready'=>['Completed-day report', 'Figures cover completed calendar days. Today is excluded.'],
];
[$stateTitle, $stateText] = $messages[$state];
if ($savedPilot && $state === 'stale') { $stateTitle = 'Historical saved totals'; $stateText = 'The latest total for these dates was finalized over 24 hours ago.'; }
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

$maximum = max([0, ...array_map(static fn (array $day): int => (int) ($day['views'] ?? 0), [...$report['daily'], ...$previousDaily])]);

$complete = in_array($state, ['ready', 'stale'], true);
$peak = $complete ? $period->busiestDay($report['daily'], $report['views']) : null;
$weekdayViews = $complete ? $period->weekdayViews($report['daily'], $report['views']) : [];
$previousWeekdays = $weekdayViews !== [] && $canPairDays
    ? $period->weekdayViews($previousDaily, $report['previousViews'], true) : [];
$inspectDays = !$blankChart && $daysWithData > 0 && $selectedDays > 1;
$lastUpdate = \App\Support\SavedTimestamp::parse($report['updated']);
// Decorative trends duplicate verified daily values only. Do not interpolate missing days.
$trend = static function (array $daily, string $metric, ?int $total): ?string {
    if ($total === null || $total === 0 || count($daily) < 3) { return null; }
    $values = array_column($daily, $metric);
    if (count($values) !== count($daily) || in_array(null, $values, true) || array_sum($values) !== $total) {
        return null;
    }
    $scale = max($values);
    $last = count($values) - 1;
    $points = [];
    foreach ($values as $index => $value) {
        $points[] = (3 + (int) round($index * 104 / $last)) . ',' . (33 - (int) round($value * 30 / $scale));
    }
    return implode(' ', $points);
};
require __DIR__ . '/partials/statistics-style.php';
?>
<script src="/assets/statistics-filters.js?v=traffic-focus-20261225" defer></script>
<section class="stats" id="statistics" aria-labelledby="statistics-title">
    <?php require __DIR__ . '/partials/site-navigation.php'; ?>
    <header class="stats-head">
        <div class="stats-heading">
            <svg class="stats-symbol" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-width="2.2" aria-hidden="true">
                <path d="M4 20V11 M12 20V4 M20 20V8"/>
            </svg>
            <div>
                <h1 id="statistics-title">Statistics</h1>
                <p class="stats-sub"><?= e($site['website_name'] ?? $site['name']) ?><?php if ($site['website_name'] !== null && $site['website_name'] !== $site['name']): ?> · <?= e($site['name']) ?><?php endif; ?></p>
            </div>
        </div>
        <a href="/services/<?= e($site['id']) ?>">← Website overview</a>
    </header>
    <?php if (!empty($syntheticPreview)): ?><p class="stats-warning"><strong>Synthetic preview — not real traffic.</strong> Test fixtures only. Live collection is unavailable.</p><?php endif; ?>
    <?php if ($notice !== ''): ?><p class="stats-warning" role="alert"><?= e($notice) ?></p><?php endif; ?>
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
    <section class="stats-state<?= $state === 'unavailable' ? ' stats-state--illustrated' : ($complete ? ' stats-complete' : '') ?>" aria-labelledby="statistics-status">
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
        <?php if ($state === 'unavailable' && isset($workspaceHasSiteRecord) && !$workspaceHasSiteRecord): ?>
            <p><a href="#statistics-custom-hosting">Statistics for custom websites</a></p>
        <?php endif; ?>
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
    <div class="stats-window">
        <p class="stats-dates">
            <strong><?= e($period->start->format('d M Y')) ?> – <?= e($period->end->format('d M Y')) ?></strong>
            <span><?= e($period->timezone) ?> calendar days · Previous period: <?= e($period->previousStart->format('d M Y')) ?> – <?= e($previousEnd->format('d M Y')) ?></span>
            <span>Last update: <?= $lastUpdate === null ? 'Not available' : e($lastUpdate->setTimezone(new \DateTimeZone('UTC'))->format('j M Y, H:i')) . ' UTC' ?> · Sampling: <?= $savedPilot ? 'Not supplied' : ($state === 'unavailable' ? 'Unknown' : 'None in this contract') ?></span>
        </p>
        <nav class="stats-periods" aria-label="Report periods">
            <?php if (($statisticsSourceRangeQuery ?? null) !== null): ?>
                <?php [$tableQuery, $tableAnchor] = match ($statisticsSourceRangeTable ?? null) {
                    'previous' => ['&table=previous', 'statistics-previous-daily'],
                    'paired' => ['&table=paired', 'statistics-paired-days'],
                    default => str_starts_with($statisticsSourceRangeTable ?? '', 'weekday-')
                        ? ['&table=' . $statisticsSourceRangeTable, 'statistics-' . $statisticsSourceRangeTable]
                        : ['', 'statistics-traffic-table'],
                }; ?>
                <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsSourceRangeQuery . $tableQuery) ?>#<?= e($tableAnchor) ?>">Back to the original date range</a>
            <?php endif; ?>
            <?php if (($previousQuery = $period->adjacentQuery(false)) !== null): ?>
                <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($previousQuery) ?>">Previous period</a>
            <?php endif; ?>
            <?php if (($nextQuery = $period->adjacentQuery(true)) !== null): ?>
                <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($nextQuery) ?>">Next period</a>
            <?php else: ?>
                <span>No later completed period</span>
            <?php endif; ?>
            <button type="button" hidden class="stats-toggle" aria-expanded="true" aria-controls="statistics-filters" data-statistics-toggle>Change dates</button>
        </nav>
        <form id="statistics-filters" class="stats-filters" method="get" action="/services/<?= e($site['id']) ?>/statistics" aria-label="Statistics date filters" data-statistics-filters<?= !$blankChart && $notice === '' ? ' data-has-report' : '' ?>>
            <label>
                <span id="statistics-period-label">Period</span>
                <select name="period" aria-labelledby="statistics-period-label">
                    <?php foreach (['7'=>'Last 7 days','30'=>'Last 30 days','custom'=>'Custom range'] as $value=>$label): ?>
                        <option value="<?= e($value) ?>" <?= (($statisticsRejectedDates ?? null) !== null ? 'custom' : $period->preset) === (string) $value ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
            <div class="stats-custom-dates" data-statistics-custom-dates>
                <label>Start (custom only)<input type="date" name="start" value="<?= e($statisticsRejectedDates['start'] ?? $period->start->format('Y-m-d')) ?>"></label>
                <label>End (custom only)<input type="date" name="end" value="<?= e($statisticsRejectedDates['end'] ?? $period->end->format('Y-m-d')) ?>"></label>
            </div>
            <label>Reporting timezone
                <input name="timezone" value="<?= e($period->timezone) ?>" list="statistics-zones" maxlength="100" required>
            </label>
            <datalist id="statistics-zones">
                <?php foreach (['UTC','Europe/London','America/New_York','America/Los_Angeles','Asia/Tokyo','Australia/Sydney'] as $zone): ?>
                    <option value="<?= e($zone) ?>"><?php endforeach; ?>
            </datalist>
            <button type="submit">Apply dates</button>
            <p class="stats-filter-hint">Choose 1–31 completed days. The timezone applies to this report only.</p>
        </form>
    </div>
    <section class="stats-cards<?= $peak !== null ? ' stats-cards--peak' : '' ?>" aria-label="Traffic summaries">
        <?php foreach (['visitors'=>'Estimated visitors', 'views'=>'Page views'] as $metric => $label):
            $total = $report[$metric];
            $baseline = $metric === 'views' ? $report['previousViews'] : $report['previousVisitors'];
            $points = $trend($report['daily'], $metric, $total); ?>
            <article class="stats-card">
                <h2><?= e($label) ?></h2>
                <div class="stats-reading">
                    <div class="stats-value"><?= $number($total) ?></div>
                    <?php if ($points !== null): ?>
                        <svg class="stats-spark" viewBox="0 0 110 36" aria-hidden="true" fill="none">
                            <polygon points="3,35 <?= e($points) ?> 107,35" fill="currentColor" fill-opacity=".1"/>
                            <polyline points="<?= e($points) ?>" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <p><?= e($compare($total, $baseline)) ?></p>
            </article>
        <?php endforeach; ?>
        <?php if ($peak !== null): ?>
            <article class="stats-card stats-peak">
                <h2>Busiest day</h2>
                <strong><?= e($peak['label']) ?></strong>
                <small><?= $number($peak['views']) ?> <?= $peak['views'] === 1 ? 'page view' : 'page views' ?><?php if ($peak['ties'] > 1): ?> · Latest of <?= (int) $peak['ties'] ?> tied days<?php endif; ?></small>
                <?php if ($savedPilot): ?>
                    <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($period->singleDayWithRangeQuery($peak['index'])) ?>">Open day report</a>
                <?php endif; ?>
            </article>
        <?php endif; ?>
    </section>
    <div class="stats-caption">
        <?php if ($savedPilot && $report['views'] !== null && $report['visitors'] === null): ?>
            <p>The saved source did not supply visitor estimates for every selected day. Page views are still available.</p>
        <?php elseif ($daysWithVisitorEstimates !== []): ?>
            <p>Estimates add up each day’s visitors. Someone returning on another day may count again.</p>
        <?php endif; ?>
        <?php if ($weekdayViews !== []): ?>
            <a href="#statistics-weekdays">Compare days of the week</a>
        <?php elseif (str_starts_with($statisticsOpenTable ?? '', 'weekday-')): ?>
            <p id="statistics-<?= e($statisticsOpenTable) ?>" tabindex="-1">Weekday averages need at least two verified dates for every day of the week and a complete report.</p>
        <?php endif; ?>
        <?php if ($daysWithVisitorEstimates !== []): ?>
            <a href="#statistics-estimated-visitors">See the daily visitor chart</a>
        <?php endif; ?>
    </div>
    <div class="stats-grid">
        <section class="stats-card stats-traffic" aria-labelledby="statistics-trend">
            <div class="stats-chart-head">
                <div>
                    <h2 id="statistics-trend">Traffic over time</h2>
                    <p>Page views by local date.</p>
                    <?php if (!$blankChart): ?>
                        <a href="#statistics-traffic-table">See exact daily page views</a>
                    <?php endif; ?>
                </div>
                <?php if ($inspectDays): ?>
                    <div class="stats-day-controls" data-day-controls hidden>
                        <button type="button" aria-label="Earlier day" data-step="-1">←</button>
                        <select aria-label="Inspect traffic by day" aria-describedby="statistics-inspect-hint">
                            <?php foreach ($report['daily'] as $index => $row):
                                $prior = $canPairDays ? $previousDaily[$index] : null;
                                $singleDay = $savedPilot && $row['views'] !== null ? $period->singleDayWithRangeQuery($index) : null; ?>
                                <option value="<?= (int) $index ?>"
                                    data-views="<?= $row['views'] === null ? 'Unavailable' : e($number($row['views'])) ?>"
                                    data-visitors="<?= $row['visitors'] === null ? 'Unavailable' : e($number($row['visitors'])) ?>"
                                    <?php if ($prior !== null):
                                        $change = $row['views'] - $prior['views']; ?>
                                        data-reference="<?= e((new \DateTimeImmutable($prior['date'], $period->zone))->format('j M Y')) ?>"
                                        data-previous="<?= e($number($prior['views'])) ?>"
                                        data-change="<?= $change === 0 ? 'No change' : $number(abs($change)) . ($change > 0 ? ' more' : ' fewer') ?>"
                                    <?php endif; ?>
                                    <?php if ($singleDay !== null): ?>
                                        data-report="/services/<?= e($site['id']) ?>/statistics?<?= e($singleDay) ?>"
                                    <?php endif; ?>
                                    <?= $index === ($peak['index'] ?? $selectedDays - 1) ? 'selected' : '' ?>
                                ><?= e((new \DateTimeImmutable($row['date'], $period->zone))->format('j M Y')) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" aria-label="Later day" data-step="1">→</button>
                    </div>
                <?php endif; ?>
            </div>
            <?php if ($blankChart): ?>
                <div class="stats-empty-chart">
                    <strong>No traffic history to chart</strong>
                    <p><?= $savedPilot ? 'No verified figures are available for this view.' : 'This report can only show traffic after collection is connected.' ?></p>
                </div>
            <?php else: ?>
                <?php if ($inspectDays): ?>
                    <div class="stats-legend" data-day-legend hidden>
                        <b>Selected period</b>
                        <?php if ($canPairDays): ?><b>Previous period</b><?php endif; ?>
                        <span><?= $maximum === 0 ? '0 views on every verified day' : '0–' . $number($maximum) . ($maximum === 1 ? ' view' : ' views') ?></span>
                    </div>
                <?php endif; ?>
                <div class="stats-chart-wrap">
                    <?php foreach (['Selected period' => $report['daily'], 'Previous period' => $previousDaily] as $label => $rows):
                        $isPrevious = $label === 'Previous period';
                        if ($isPrevious && !$hasPreviousDaily) { continue; } ?>
                        <h3 class="stats-note stats-chart-label"><?= e($label) ?></h3>
                        <div class="stats-chart<?= $isPrevious ? ' stats-chart-prior' : '' ?>" role="img"
                             aria-label="<?= $isPrevious ? 'Previous period page views by day, on the same scale as the selected period. Exact values and missing days are in the Previous period daily totals table below.' : 'Selected period page views by day. Exact values and missing days are in the Traffic data table below.' ?>">
                            <?php foreach ($rows as $row): ?>
                                <div class="stats-day">
                                    <?php if ($row['views'] === null): ?>
                                        <div class="stats-missing"></div>
                                    <?php elseif ($row['views'] === 0): ?>
                                        <div class="stats-zero"></div>
                                    <?php else: ?>
                                        <div class="stats-bar" style="height:<?= (int) round($row['views'] / $maximum * 100) ?>%"></div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php if (!$isPrevious && $inspectDays && $selectedDays >= 3 && $selectedDays <= 7): ?>
                            <div class="stats-ticks" aria-hidden="true">
                                <?php foreach ($rows as $row):
                                    $date = new \DateTimeImmutable($row['date'], $period->zone); ?>
                                    <span><?= e($date->format('D')) ?> <small><?= e($date->format('j')) ?></small></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <div class="stats-range<?= $isPrevious ? ' stats-prior-range' : '' ?>">
                            <span><?= e(($isPrevious ? $period->previousStart : $period->start)->format('d M')) ?></span>
                            <?php if ($selectedDays > 1): ?>
                                <span><?= e(($isPrevious ? $previousEnd : $period->end)->format('d M')) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($inspectDays): ?>
                    <div class="stats-inspector" data-day-caption hidden>
                        <div class="stats-inspection" role="status" aria-atomic="true">
                            <strong class="visually-hidden" data-day-label></strong>
                            <dl>
                                <div><dt>Page views</dt><dd data-day-views></dd></div>
                                <div><dt>Estimated visitors</dt><dd data-day-visitors></dd></div>
                                <?php if ($canPairDays): ?>
                                    <div><dt>View change</dt><dd data-day-change></dd></div>
                                <?php endif; ?>
                            </dl>
                            <?php if ($canPairDays): ?>
                                <p>Compared with <span data-day-previous></span> <span data-day-unit></span> on <span data-day-reference></span>.</p>
                            <?php endif; ?>
                        </div>
                        <div class="stats-day-help">
                            <p id="statistics-inspect-hint">Pick a date or select a bar.<?= $canPairDays ? ' Days are paired by position in each period.' : '' ?></p>
                            <a data-day-report hidden>View this day only</a>
                        </div>
                    </div>
                <?php endif; ?>
                <?php if ($missingPeriods !== []): ?>
                    <p class="stats-note">Hatching means unavailable. A short line at the baseline means zero.</p>
                <?php elseif (in_array(0, array_column([...$report['daily'], ...$previousDaily], 'views'), true)): ?>
                    <p class="stats-note">A short line at the baseline means zero.</p>
                <?php endif; ?>
                <?php if ($hasPreviousDaily): ?>
                    <p class="stats-note stats-chart-description">
                        <?= $maximum === 0 ? 'Every verified day has zero views.' : 'Both charts use the same scale from 0 to ' . $number($maximum) . ($maximum === 1 ? ' view.' : ' views.') ?>
                    </p>
                <?php endif; ?>
            <?php endif; ?>
            <?php if (is_string($statisticsDailyExportQuery ?? null)): ?>
                <div class="stats-exports">
                    <p class="stats-note">
                        <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsDailyExportQuery) ?>">Download daily totals (CSV)</a>
                        <span>Includes only saved totals for these dates, not individual visits or page paths.</span>
                    </p>
                    <?php if (is_string($statisticsComparisonExportQuery ?? null)): ?>
                        <p class="stats-note">
                            <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($statisticsComparisonExportQuery) ?>">Download both periods (CSV)</a>
                            <span>Includes one row per saved day, labeled Selected or Previous.</span>
                        </p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php foreach (['Selected period' => $report['daily'], 'Previous period' => $previousDaily] as $label => $rows):
                $isPrevious = $label === 'Previous period';
                if ($isPrevious && !$hasPreviousDaily) { continue; } ?>
                <details id="<?= $isPrevious ? 'statistics-previous-daily' : 'statistics-traffic-table' ?>"
                         tabindex="-1"<?= ($isPrevious ? ($statisticsOpenTable ?? null) === 'previous' : !$blankChart) ? ' open' : '' ?>>
                    <summary><?= $isPrevious ? 'Previous period daily totals' : 'Traffic data table' ?></summary>
                    <table>
                        <?php if ($isPrevious): ?>
                            <caption><?= e($period->previousStart->format('d M Y')) ?> – <?= e($previousEnd->format('d M Y')) ?> · <?= e($period->timezone) ?>. — means unavailable, not zero.</caption>
                        <?php else: ?>
                            <caption>Selected period: <?= e($period->start->format('d M Y')) ?> – <?= e($period->end->format('d M Y')) ?> · <?= e($period->timezone) ?>. — means unavailable, not zero.</caption>
                        <?php endif; ?>
                        <thead><tr><th scope="col">Date</th><th scope="col">Estimated visitors</th><th scope="col">Views</th></tr></thead>
                        <tbody>
                        <?php foreach ($rows as $index => $row):
                            $singleDay = $savedPilot && $row['views'] !== null
                                ? $period->singleDayWithRangeQuery($index, $isPrevious) : null; ?>
                            <tr>
                                <th scope="row">
                                    <?php if ($singleDay !== null): ?>
                                        <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($singleDay . ($isPrevious ? '&range_table=previous' : '')) ?>"><time datetime="<?= e($row['date']) ?>"><?= e($row['date']) ?></time><span class="visually-hidden">, open day report</span></a>
                                    <?php else: ?>
                                        <time datetime="<?= e($row['date']) ?>"><?= e($row['date']) ?></time>
                                    <?php endif; ?>
                                    <?php if (($finalized = $dailyFinalized($row)) !== null): ?><br><small class="stats-note">Finalized <time datetime="<?= e($finalized->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($finalized->format('d M Y H:i:s')) ?> UTC</time></small><?php endif; ?>
                                </th>
                                <td data-metric="Estimated visitors"><?= $number($row['visitors']) ?></td>
                                <td data-metric="Views"><?= $number($row['views']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </details>
            <?php endforeach; ?>
            <?php if ($canPairDays): ?>
                <details id="statistics-paired-days" tabindex="-1"<?= ($statisticsOpenTable ?? null) === 'paired' ? ' open' : '' ?>>
                    <summary>Compare page views day by day</summary>
                    <table>
                        <caption>Views for the first day of each period, then the second, and so on. Dates use <?= e($period->timezone) ?>.</caption>
                        <thead><tr><th scope="col">Selected day</th><th scope="col">Previous day</th><th scope="col">View change</th></tr></thead>
                        <tbody>
                        <?php foreach ($report['daily'] as $index => $day):
                            $prior = $previousDaily[$index] ?? null;
                            $selectedDayQuery = $savedPilot && $day['views'] !== null ? $period->singleDayWithRangeQuery($index) : null;
                            $previousDayQuery = $savedPilot && ($prior['views'] ?? null) !== null ? $period->singleDayWithRangeQuery($index, true) : null;
                            $difference = is_int($day['views']) && is_int($prior['views'] ?? null) ? $day['views'] - $prior['views'] : null; ?>
                            <tr>
                                <th scope="row"><?php if ($selectedDayQuery !== null): ?><a href="/services/<?= e($site['id']) ?>/statistics?<?= e($selectedDayQuery . '&range_table=paired') ?>"><time datetime="<?= e($day['date']) ?>"><?= e($day['date']) ?></time><span class="visually-hidden">, open day report</span></a><?php else: ?><time datetime="<?= e($day['date']) ?>"><?= e($day['date']) ?></time><?php endif; ?><br><?= $number($day['views']) ?> views</th>
                                <td data-metric="Previous day"><?php if ($prior !== null): ?><?php if ($previousDayQuery !== null): ?><a href="/services/<?= e($site['id']) ?>/statistics?<?= e($previousDayQuery . '&range_table=paired') ?>"><time datetime="<?= e($prior['date']) ?>"><?= e($prior['date']) ?></time><span class="visually-hidden">, open day report</span></a><?php else: ?><time datetime="<?= e($prior['date']) ?>"><?= e($prior['date']) ?></time><?php endif; ?><br><?= $number($prior['views']) ?> views<?php else: ?>Unavailable<?php endif; ?></td>
                                <td data-metric="Change"><?= $difference === null ? 'Unavailable' : ($difference === 0 ? 'No change' : $number(abs($difference)) . ($difference > 0 ? ' more' : ' fewer')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </details>
            <?php endif; ?>
        </section>
        <div class="stats-related">
            <section class="stats-card" aria-labelledby="statistics-pages">
                <h2 id="statistics-pages">Popular pages</h2>
                <p><?= $savedPilot && empty($report['pageBreakdownAvailable'])
                    ? 'Not included in saved daily totals.'
                    : 'Ranked by eligible page views.' . ($report['pages'] === [] ? '' : ' Bar lengths compare with the leading page.') ?></p>
                <?php if ($report['pages'] === []): ?>
                    <p class="stats-note"><?= match (true) {
                        !empty($report['pageBreakdownAvailable']) => 'No eligible public page views in this completed period.',
                        $savedPilot => 'Page rankings need a complete, currently verified public-page breakdown for the selected dates.',
                        $report['views'] === 0 => 'No eligible page views in this completed period.',
                        default => 'Page rankings are unavailable until complete traffic history is connected.',
                    } ?></p>
                <?php else: ?>
                    <ol class="stats-page-ranking">
                        <?php foreach ($report['pages'] as $page): ?>
                            <li>
                                <div class="stats-page">
                                    <span>Public page <?= e($page['page']) ?></span>
                                    <strong><?= $number($page['views']) ?> <?= $page['views'] === 1 ? 'view' : 'views' ?></strong>
                                </div>
                                <div class="stats-page-track" aria-hidden="true">
                                    <span class="stats-page-fill" style="width:<?= e((string) round($page['views'] / max(1, $report['pages'][0]['views']) * 100, 1)) ?>%"></span>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <p class="stats-note">Only approved public page identifiers are shown. No URLs, queries or private page paths.</p>
                <?php endif; ?>
                <?php if ($savedPilot && !empty($report['pageBreakdownAvailable']) && is_int($report['views'])):
                    $rankedViews = array_sum(array_column($report['pages'], 'views'));
                    $otherViews = $report['views'] - $rankedViews;
                    if ($report['views'] > 0 && $otherViews >= 0): ?>
                        <p class="stats-note" id="statistics-rank-coverage"><?= $number($rankedViews) ?> of <?= $number($report['views']) ?> page views are shown in this ranking.<?php if ($otherViews > 0): ?>
                            The other <?= $number($otherViews) ?> are included in the site total, not in this list.<?php endif; ?></p>
                    <?php endif; ?>
                <?php endif; ?>
            </section>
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
            <?php if ($weekdayViews !== []): ?>
                <?php require __DIR__ . '/partials/statistics-weekdays.php'; ?>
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
                                        <td data-metric="Previous day"><time datetime="<?= e($prior['date']) ?>"><?= e($prior['date']) ?></time><br><?= $number($prior['visitors']) ?> estimated</td>
                                        <td data-metric="Change"><?= $difference === 0 ? 'No change' : $number(abs($difference)) . ($difference > 0 ? ' more' : ' fewer') ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </details>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </div>
    <?php if (isset($workspaceHasSiteRecord) && !$workspaceHasSiteRecord): ?>
    <section class="stats-card stats-custom-site" id="statistics-custom-hosting" tabindex="-1" aria-labelledby="statistics-custom-hosting-title">
        <h2 id="statistics-custom-hosting-title">Statistics for your custom website</h2>
        <p>You can keep your existing website; using Builder is not required. <?= $savedPilot ? 'This pilot can show verified saved daily totals without installing anything on your website.' : 'Visitor collection is not connected, so this screen cannot show traffic yet.' ?></p>
        <p>Domain and HTTPS checks are separate from visitor statistics. Review your hosting setup or open the connection checks for this website.</p>
        <p class="stats-state-actions"><a href="/services/<?= e($site['id']) ?>#site-health">Review hosting setup</a><a href="/services/<?= e($site['id']) ?>/connection">Check website connection</a></p>
    </section>
    <?php endif; ?>
    <details class="stats-method"><summary>How these figures are defined</summary><?php if ($savedPilot): ?><p>The pilot reads finalized daily totals from a separate source; this screen does not collect or verify individual visits. Daily visitor estimates are added together, so the same visitor may count on several dates. A missing date is not zero.</p><p>No tracker, URL, page path, visitor identifier or cookie is written by the dashboard. Sampling and filtering details are not available in these saved totals.</p><?php else: ?><p>A view is one distinct eligible event for an approved public page. Repeated event IDs count once; conflicting duplicates invalidate the report. Known bots and internal traffic are excluded according to trusted source flags, not inferred by this dashboard.</p><p>Estimated visitors count distinct site-local, day-scoped tokens each day, then sum the daily counts. Tokens do not identify people. Missing source coverage is unknown, even when no events were supplied. A verified complete day with no eligible events is zero. Rankings and totals use the same filtered events.</p><p>No tracker, cookies, visitor logs or provider are enabled here. Actual filtering accuracy, retention, consent/privacy notice, custom-site and builder-site collection, abuse limits and runtime acceptance remain unverified before any live collection is approved.</p><?php endif; ?></details>
</section>
