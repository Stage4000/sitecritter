<?php
$activity = $serviceActivity ?? \App\Services\ServiceActivity::browse((array) ($service['events'] ?? []), $activityCategoryInput ?? null, $activityPageInput ?? null);
$activityBase = '/services/' . (int) $service['id'];
$activityUtc = new \DateTimeZone('UTC');
$activityNow = new \DateTimeImmutable('now', $activityUtc);
$activityLink = static function (int $page) use ($activity, $activityBase): string {
    $query = $activity['category'] !== '' ? ['activity_category'=>$activity['category']] : [];
    if ($page > 1) { $query['activity_page'] = $page; }
    return $activityBase . ($query === [] ? '' : '?' . http_build_query($query)) . '#service-activity';
};
?>
<section class="card table-card" id="service-activity" aria-labelledby="service-activity-heading" tabindex="-1">
    <div class="card-body">
        <h2 class="h5 mb-3" id="service-activity-heading">Service activity</h2>
        <?php if (!$activity['unavailable'] && ($activity['count'] > 0 || $activity['invalid'] || $activity['category'] !== '')): ?>
            <form method="get" action="<?= e($activityBase) ?>#service-activity" class="mb-3">
                <label for="activity-category" class="form-label">Type of update</label>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <select name="activity_category" id="activity-category" class="form-select w-auto mw-100" style="min-height:44px">
                        <?php foreach ($activity['categories'] as $value => $label): ?>
                            <option value="<?= e($value) ?>"<?= $activity['category'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-outline-primary" style="min-height:44px" type="submit">Filter activity</button>
                    <?php if ($activity['invalid'] || $activity['category'] !== ''): ?>
                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($activityBase) ?>#service-activity">Show all activity</a>
                    <?php endif; ?>
                </div>
            </form>
        <?php endif; ?>
        <?php if ($activity['unavailable']): ?>
            <p class="mb-0" role="status">Saved service updates are temporarily unavailable. Reload this page to try again.</p>
        <?php elseif ($activity['invalid']): ?>
            <p class="mb-0" role="alert">Choose one of the listed activity types.</p>
        <?php elseif ($activity['count'] === 0): ?>
            <p class="text-muted mb-0"><?= $activity['category'] === '' ? 'No service updates recorded yet.' : 'No service updates match this activity type.' ?></p>
        <?php else: ?>
            <p class="small text-muted"><?= $activity['count'] ?> saved <?= $activity['count'] === 1 ? 'update' : 'updates' ?>. Showing latest recorded updates first.</p>
            <div class="vstack gap-3">
                <?php foreach ($activity['rows'] as $event):
                    $isDateOnly = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $event['at']) === 1;
                    $recordedAt = \App\Support\SavedTimestamp::parse($isDateOnly ? $event['at'] . ' 00:00:00' : $event['at'])
                        ?->setTimezone($activityUtc);
                    ?>
                    <article class="border rounded p-3 bg-white">
                        <div class="d-flex flex-wrap gap-2 justify-content-between align-items-start">
                            <div class="text-break">
                                <h3 class="h6 mb-1"><?= e($event['type']) ?></h3>
                                <p class="text-muted small mb-0"><?= e($event['type'] === 'Backup completed'
                                    ? \App\Services\BackupActivityCopy::display('backup_completed', $event['message']) : $event['message']) ?></p>
                            </div>
                            <div class="small text-muted">
                                <?php if ($recordedAt === null || $recordedAt > $activityNow): ?>
                                    Recorded time unavailable
                                <?php elseif ($isDateOnly): ?>
                                    <time datetime="<?= e($recordedAt->format('Y-m-d')) ?>"><?= e($recordedAt->format('Y-m-d')) ?></time>
                                <?php else: ?>
                                    <time datetime="<?= e($recordedAt->format('Y-m-d\TH:i:s\Z')) ?>"><?= e($recordedAt->format('Y-m-d H:i:s')) ?> UTC</time>
                                <?php endif; ?>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if ($activity['pages'] > 1): ?>
                <nav class="d-flex flex-wrap gap-2 align-items-center mt-3" aria-label="Service activity pages">
                    <?php if ($activity['page'] > 1): ?><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($activityLink($activity['page'] - 1)) ?>">Newer updates</a><?php endif; ?>
                    <span>Page <?= $activity['page'] ?> of <?= $activity['pages'] ?></span>
                    <?php if ($activity['page'] < $activity['pages']): ?><a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($activityLink($activity['page'] + 1)) ?>">Older updates</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</section>
