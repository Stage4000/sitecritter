<?php
$activity = $serviceActivity ?? \App\Services\ServiceActivity::browse((array) ($service['events'] ?? []), $activityCategoryInput ?? null, $activityPageInput ?? null);
$activityBase = '/services/' . (int) $service['id'];
$activityUtc = new \DateTimeZone('UTC');
$activityNow = new \DateTimeImmutable('now', $activityUtc);
// Group consecutive saved updates by their recorded UTC day without sorting
// them again. A later record may have an earlier or unavailable timestamp.
$activityGroups = [];
foreach ($activity['rows'] as $event) {
    $isDateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $event['at']) === 1;
    $recordedAt = \App\Support\SavedTimestamp::parse($isDateOnly ? $event['at'] . ' 00:00:00' : $event['at'])
        ?->setTimezone($activityUtc);
    if ($recordedAt !== null && $recordedAt > $activityNow) { $recordedAt = null; }
    $day = $recordedAt?->format('Y-m-d');
    $label = $recordedAt === null ? 'Recorded date unavailable' : $recordedAt->format('M j, Y') . ' · UTC';
    $groupIndex = count($activityGroups) - 1;
    if ($groupIndex < 0 || $activityGroups[$groupIndex]['day'] !== $day) {
        $activityGroups[] = ['day'=>$day, 'label'=>$label, 'updates'=>[]];
        ++$groupIndex;
    }
    $activityGroups[$groupIndex]['updates'][] = ['event'=>$event, 'dateOnly'=>$isDateOnly, 'recordedAt'=>$recordedAt];
}
$activityLink = static function (string $category, int $page = 1) use ($activityBase): string {
    $query = $category !== '' ? ['activity_category'=>$category] : [];
    if ($page > 1) { $query['activity_page'] = $page; }
    return $activityBase . ($query === [] ? '' : '?' . http_build_query($query)) . '#service-activity';
};
// Only offer tools that the current website menu already makes available.
$activityTool = empty($websiteActive) ? null : match (true) {
    $activity['category'] === 'web' && isset($siteNavigationGroupLinks['overview']['health']) =>
        ['#site-health', 'Review launch checklist'],
    $activity['category'] === 'pages' && isset($siteNavigationGroupLinks['design']['builder']) =>
        [$activityBase . $siteNavigationItems['builder'][0], 'Review pages in Builder'],
    $activity['category'] === 'forms' && isset($siteNavigationGroupLinks['content']['messages']) =>
        [$activityBase . $siteNavigationItems['messages'][0], 'Open form inbox'],
    $activity['category'] === 'domains' && isset($siteNavigationGroupLinks['hosting']['domains']) =>
        ['#domains', 'Review connected domains'],
    $activity['category'] === 'backup' && isset($siteNavigationGroupLinks['hosting']['backups']) =>
        ['#backups', 'Review backup coverage'],
    default => null,
};
$activityIcons = [
    'web' => 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0M3 12h18M12 3c-5 4-5 14 0 18 5-4 5-14 0-18Z',
    'pages' => 'M6 3h8l5 5v13H6zM14 3v5h5M9 12h7m-7 4h5',
    'domains' => 'M8 10h8a3 3 0 0 1 3 3v7H5v-7a3 3 0 0 1 3-3Zm0 0V7a4 4 0 0 1 8 0v3m-4 4v2',
    'backup' => 'M3 10a9 9 0 1 1 2 8M3 4v6h6m3-3v6l3 2',
    'forms' => 'M4 4h16v13H9l-5 4zM8 9h8m-8 4h5',
    'mail' => 'M3 5h18v14H3zM3 6l9 7 9-7',
    'billing' => 'M3 5h18v14H3zM3 10h18M7 15h3',
    'other' => 'M3 12a9 9 0 1 0 18 0 9 9 0 1 0-18 0M12 11v5m0-9v.5',
];
require __DIR__ . '/service-activity-style.php';
?>
<section class="card table-card" id="service-activity" aria-labelledby="service-activity-heading" tabindex="-1">
    <div class="card-body">
        <div class="activity-head">
            <div>
                <h2 id="service-activity-heading">Service activity</h2>
                <?php if (!empty($service['name'])): ?><p><?= e($service['name']) ?></p><?php endif; ?>
            </div>
            <?php if ($activityTool !== null): ?>
                <a href="<?= e($activityTool[0]) ?>"><?= e($activityTool[1]) ?> <span aria-hidden="true">→</span></a>
            <?php endif; ?>
        </div>
        <?php if (!$activity['unavailable'] && ($activity['count'] > 0 || $activity['invalid'] || $activity['category'] !== '')): ?>
            <?php if (!$activity['invalid']): ?>
                <nav class="activity-types" aria-label="Filter service activity">
                    <?php foreach ($activity['categories'] as $value => $label): ?>
                        <?php if ($value !== '' && !$activity['counts'][$value] && $activity['category'] !== $value) { continue; } ?>
                        <a href="<?= e($activityLink($value)) ?>"<?= $activity['category'] === $value ? ' aria-current="true"' : '' ?>>
                            <?= e($label) ?> <span><?= $activity['counts'][$value] ?></span>
                        </a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>
            <form method="get" action="<?= e($activityBase) ?>#service-activity" class="activity-select">
                <label for="activity-category">Type of update</label>
                <select name="activity_category" id="activity-category" class="form-select">
                    <?php foreach ($activity['categories'] as $value => $label): ?>
                        <option value="<?= e($value) ?>"<?= $activity['category'] === $value ? ' selected' : '' ?>><?= e($label) ?><?= $activity['invalid'] ? '' : ' (' . $activity['counts'][$value] . ')' ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="btn btn-primary" type="submit">Filter activity</button>
                <?php if ($activity['invalid'] || $activity['category'] !== ''): ?>
                    <a href="<?= e($activityLink('')) ?>">Show all activity</a>
                <?php endif; ?>
            </form>
        <?php endif; ?>
        <?php if ($activity['unavailable']): ?>
            <p class="mb-0" role="status">Saved service updates are temporarily unavailable. Reload this page to try again.</p>
        <?php elseif ($activity['invalid']): ?>
            <p class="mb-0" role="alert">Choose one of the listed activity types.</p>
        <?php elseif ($activity['count'] === 0): ?>
            <p class="text-muted mb-0"><?= $activity['category'] === '' ? 'No service updates recorded yet.' : 'No service updates match this activity type.' ?></p>
        <?php else: ?>
            <div class="activity-meta">
                <p class="activity-range">
                    <?php if ($activity['pages'] > 1): ?><?= $activity['offset'] + 1 ?>–<?= $activity['offset'] + count($activity['rows']) ?> of <?php endif; ?>
                    <?= $activity['count'] ?> <?= $activity['count'] === 1 ? 'update' : 'updates' ?><?= $activity['count'] > 1 ? ' · Newest first' : '' ?>
                </p>
                <?php if ($activity['pages'] > 2): ?>
                    <form method="get" action="<?= e($activityBase) ?>#service-activity" class="activity-jump">
                        <?php if ($activity['category'] !== ''): ?>
                            <input type="hidden" name="activity_category" value="<?= e($activity['category']) ?>">
                        <?php endif; ?>
                        <label for="activity-page"><span class="visually-hidden">Activity </span>Page</label>
                        <input type="number" class="form-control" name="activity_page" id="activity-page" inputmode="numeric"
                               min="1" max="<?= $activity['pages'] ?>" value="<?= $activity['page'] ?>" required>
                        <span>of <?= $activity['pages'] ?></span>
                        <button type="submit" class="btn btn-outline-primary">Go<span class="visually-hidden"> to activity page</span></button>
                    </form>
                <?php endif; ?>
            </div>
            <ol class="list-unstyled vstack gap-4 mb-0" aria-label="Recorded activity timeline">
                <?php foreach ($activityGroups as $activityGroup): ?>
                    <li>
                        <h3 class="activity-day"><?= e($activityGroup['label']) ?></h3>
                        <ol class="list-unstyled mb-0">
                            <?php foreach ($activityGroup['updates'] as $activityUpdate):
                                $event = $activityUpdate['event'];
                                $recordedAt = $activityUpdate['recordedAt'];
                                ?>
                                <li>
                                    <article class="activity-entry" data-group="<?= e($event['category']) ?>">
                                        <span class="activity-icon">
                                            <svg aria-hidden="true" viewBox="0 0 24 24" width="20" height="20"><path d="<?= e($activityIcons[$event['category']]) ?>"/></svg>
                                        </span>
                                        <div>
                                            <h4><?= e($event['type']) ?></h4>
                                            <p><?= e($event['type'] === 'Backup completed'
                                                ? \App\Services\BackupActivityCopy::display('backup_completed', $event['message']) : $event['message']) ?></p>
                                        </div>
                                        <div class="activity-time">
                                            <?php if ($recordedAt === null): ?>
                                                Recorded time unavailable
                                            <?php elseif ($activityUpdate['dateOnly']): ?>
                                                <time datetime="<?= e($recordedAt->format('Y-m-d')) ?>">Date only</time>
                                            <?php else: ?>
                                                <time datetime="<?= e($recordedAt->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($recordedAt->format('H:i:s')) ?> UTC</time>
                                            <?php endif; ?>
                                        </div>
                                    </article>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php if ($activity['pages'] > 1): ?>
                <nav class="activity-pager" aria-label="Service activity pages">
                    <?php if ($activity['page'] > 1): ?>
                        <a href="<?= e($activityLink($activity['category'], $activity['page'] - 1)) ?>"><span aria-hidden="true">←</span> Newer updates</a>
                    <?php endif; ?>
                    <span>Page <?= $activity['page'] ?> of <?= $activity['pages'] ?></span>
                    <?php if ($activity['page'] < $activity['pages']): ?>
                        <a href="<?= e($activityLink($activity['category'], $activity['page'] + 1)) ?>">Older updates <span aria-hidden="true">→</span></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
            <?php if (!empty($isWebsiteService)): ?>
                <a class="activity-return" href="#website"><span aria-hidden="true">↑</span> Back to website overview</a>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
