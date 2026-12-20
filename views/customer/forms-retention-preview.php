<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forms-retention-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$counts, $cutoff, $folder, $historyThrough, $label] = $scope('counts', 'cutoff', 'folder', 'historyThrough', 'label');
    [$notice, $query, $serviceId, $dateShortcuts] = $scope('notice', 'query', 'serviceId', 'dateShortcuts');
}
?><div class="site-workspace site-messages">
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow">Website messages</p>
            <h1>Preview older messages</h1>
            <p class="site-module-description">Count messages in this website’s inbox and archive before a date.</p>
        </div>
        <a class="btn btn-outline-secondary" href="/services/<?= (int) $serviceId ?>/forms">Back to website messages</a>
    </header>
    <?php if ($notice !== null): ?><p class="alert alert-warning" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <form method="get" action="/services/<?= (int) $serviceId ?>/forms/retention-preview" class="card card-body mb-3">
        <label class="form-label" for="retention-before">Count messages received before</label>
        <div class="d-flex flex-wrap align-items-end gap-2">
            <input class="form-control w-auto mw-100" style="min-height:44px" required type="date" id="retention-before" name="before" value="<?= e($cutoff ?? '') ?>" aria-describedby="retention-date-help">
            <button class="btn btn-primary" style="min-height:44px" type="submit">Preview message counts</button>
        </div>
        <p id="retention-date-help" class="small text-muted mt-2 mb-0">Uses saved receipt dates in UTC, excluding the selected date. Nothing is deleted or scheduled.</p>
    </form>
    <?php if (!empty($dateShortcuts)): ?>
        <nav aria-label="Quick cutoff dates" class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <span>Quick cutoff:</span>
            <?php foreach ($dateShortcuts as $shortcut): ?>
                <?php $selected = $cutoff === $shortcut['before']; ?>
                <a class="btn btn-outline-secondary d-inline-flex align-items-center<?= $selected ? ' active' : '' ?>"
                   style="min-height:44px"<?= $selected ? ' aria-current="true"' : '' ?>
                   href="/services/<?= (int) $serviceId ?>/forms/retention-preview?before=<?= e(rawurlencode($shortcut['before'])) ?>">
                    <?= (int) $shortcut['days'] ?> days ago
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>
    <?php if ($cutoff !== null): ?>
    <section class="card card-body" aria-labelledby="retention-counts">
        <h2 id="retention-counts" class="h5">Saved messages before <?= e($cutoff) ?></h2>
        <dl class="mb-2">
            <dt>Older messages</dt><dd><?= (int) $counts['older'] ?></dd>
            <dt>In the inbox</dt><dd><?= (int) $counts['inbox'] ?></dd>
            <dt>In the archive</dt><dd><?= (int) $counts['archive'] ?></dd>
            <dt>With a settled or stopped alert</dt><dd><?= (int) $counts['clear'] ?></dd>
            <dt>With an alert to review</dt><dd><?= (int) $counts['needsReview'] ?></dd>
            <dt class="ps-3">Alerts to review in the inbox</dt><dd class="ps-3"><?= (int) $counts['inboxNeedsReview'] ?></dd>
            <dt class="ps-3">Alerts to review in the archive</dt><dd class="ps-3"><?= (int) $counts['archiveNeedsReview'] ?></dd>
        </dl>
        <?php if ($historyThrough !== null && $counts['older'] > 0): ?>
            <div class="d-flex flex-wrap gap-2 mb-2">
                <?php foreach (['inbox'=>'View older inbox messages','archive'=>'View older archived messages'] as $folder=>$label): ?>
                    <?php if ($counts[$folder] > 0): ?>
                        <?php $query = http_build_query(['view'=>$folder === 'archive' ? 'archived' : null,'received_through'=>$historyThrough]); ?>
                        <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $serviceId ?>/forms?<?= e($query) ?>"><?= e($label) ?></a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <p class="small text-muted mb-0">The review count includes queued, uncertain or missing alert records. The folder links show all older messages in each folder, not just alerts to review. Counts don’t include copies in email, exports or backups.</p>
    </section>
    <?php endif; ?>
</div>
