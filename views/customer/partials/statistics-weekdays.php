<?php
/** @var \App\Services\StatisticsPeriod $period */
$weekdayScale = max(array_column([...$weekdayViews, ...$previousWeekdays], 'average'));
// Reserve a common value column so every bar measures against the same width.
$weekdayWidth = max(4, strlen(number_format($weekdayScale, 1)));
?>
<section class="stats-card stats-weekdays" id="statistics-weekdays" tabindex="-1"
    style="--weekday-width: <?= $weekdayWidth ?>ch" aria-labelledby="statistics-weekdays-title">
    <h2 id="statistics-weekdays-title">Views by day of the week</h2>
    <p>Average page views in <?= e($period->timezone) ?>. Open a weekday to see the dates behind its average.</p>
    <div class="stats-weekday-key">
        <b>Selected period</b>
        <?php if ($previousWeekdays !== []): ?><b>Previous period</b><?php endif; ?>
    </div>
    <?php foreach ($weekdayViews as $weekday => $selectedGroup): ?>
        <?php
        $weekdayKey = 'weekday-' . $weekday;
        $weekdayGroups = [$selectedGroup];
        if (isset($previousWeekdays[$weekday])) {
            $weekdayGroups[] = $previousWeekdays[$weekday];
        }
        ?>
        <details<?= ($statisticsOpenTable ?? null) === $weekdayKey ? ' open' : '' ?>>
            <summary id="statistics-<?= e($weekdayKey) ?>">
                <span class="stats-weekday-name"><?= e($selectedGroup['name']) ?></span>
                <span class="stats-weekday-chart">
                    <?php foreach ($weekdayGroups as $isPrior => $group): ?>
                        <?php $fill = $weekdayScale > 0 ? round($group['average'] / $weekdayScale * 100, 2) : 0; ?>
                        <span class="stats-weekday-series">
                            <span class="stats-weekday-track" aria-hidden="true"><span style="width:<?= e((string) $fill) ?>%"></span></span>
                            <span class="stats-weekday-value">
                                <span class="visually-hidden"><?= $isPrior ? 'Previous period' : 'Selected period' ?> average page views </span><?= number_format($group['average'], 1) ?>
                            </span>
                        </span>
                    <?php endforeach; ?>
                </span>
            </summary>
            <div class="stats-weekday-dates">
                <?php foreach ($weekdayGroups as $isPrior => $group): ?>
                    <p><strong><?= $isPrior ? 'Previous period' : 'Selected period' ?></strong> · <?= $number($group['views']) ?> <?= $group['views'] === 1 ? 'view' : 'views' ?> over <?= count($group['samples']) ?> <?= e($group['name']) ?>s</p>
                    <ul>
                        <?php foreach ($group['samples'] as $sample): ?>
                            <?php $query = $savedPilot ? $period->singleDayWithRangeQuery($sample['index'], (bool) $isPrior) : null; ?>
                            <li>
                                <?php if ($query !== null): ?>
                                    <a href="/services/<?= e($site['id']) ?>/statistics?<?= e($query . '&range_table=' . $weekdayKey) ?>">
                                        <span class="visually-hidden">Open day report for </span><time datetime="<?= e($sample['date']) ?>"><?= e($sample['label']) ?></time>
                                    </a>
                                <?php else: ?>
                                    <time datetime="<?= e($sample['date']) ?>"><?= e($sample['label']) ?></time>
                                <?php endif; ?>
                                <span><?= $number($sample['views']) ?> <?= $sample['views'] === 1 ? 'view' : 'views' ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endforeach; ?>
            </div>
        </details>
    <?php endforeach; ?>
</section>
