<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/forms-retention-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$counts, $cutoff, $folder, $historyThrough, $label] = $scope('counts', 'cutoff', 'folder', 'historyThrough', 'label');
    [$notice, $query, $serviceId, $dateShortcuts] = $scope('notice', 'query', 'serviceId', 'dateShortcuts');
}
?><div class="site-workspace site-messages forms-retention-preview">
    <style>
        .forms-retention-preview { container: retention-preview / inline-size; }
        /* Give the heading a useful minimum before the Back action wraps. */
        .site-product-panel .forms-retention-preview .site-module-header > div:first-child {
            flex-basis: min(100%, 7.6rem);
        }
        @container retention-preview (max-width: 16rem) {
            .forms-retention-preview .retention-count-groups > div { width: 100%; }
        }
        @container retention-preview (max-width: 8rem) {
            .site-product-panel .forms-retention-preview .card-body { padding-inline: 8px; }
            .forms-retention-preview .border.rounded-3 { padding-inline: 8px !important; }
            .site-product-panel .forms-retention-preview .btn { max-width: 100%; padding-inline: 8px; white-space: normal; }
        }
    </style>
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
        <dl class="border rounded-3 p-3 mb-3">
            <dt class="small text-muted mb-1">Older messages</dt>
            <dd class="h3 fw-semibold mb-0" style="overflow-wrap:anywhere;font-variant-numeric:tabular-nums"><?= (int) $counts['older'] ?></dd>
        </dl>
        <p class="small text-muted mb-3">Two views of the same older messages: where they are saved and their email alert status. Do not add the groups together.</p>
        <div class="row g-3 mb-3 retention-count-groups">
            <div class="col-lg-6">
                <section class="border rounded-3 p-3 h-100" aria-labelledby="retention-folder-counts">
                    <h3 class="h6 mb-3" id="retention-folder-counts">Where older messages are saved</h3>
                    <dl class="mb-0" style="overflow-wrap:anywhere;font-variant-numeric:tabular-nums">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1 border-top py-2">
                            <dt class="fw-normal">In the inbox</dt><dd class="fw-semibold mb-0"><?= (int) $counts['inbox'] ?></dd>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1 border-top py-2">
                            <dt class="fw-normal">In the archive</dt><dd class="fw-semibold mb-0"><?= (int) $counts['archive'] ?></dd>
                        </div>
                    </dl>
                </section>
            </div>
            <div class="col-lg-6">
                <section class="border rounded-3 p-3 h-100" aria-labelledby="retention-alert-counts">
                    <h3 class="h6 mb-3" id="retention-alert-counts">Email alert status</h3>
                    <dl class="mb-2" style="overflow-wrap:anywhere;font-variant-numeric:tabular-nums">
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1 border-top py-2">
                            <dt class="fw-normal">With a settled or stopped alert</dt><dd class="fw-semibold mb-0"><?= (int) $counts['clear'] ?></dd>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1 border-top py-2">
                            <dt class="fw-normal">With an alert to review</dt><dd class="fw-semibold mb-0"><?= (int) $counts['needsReview'] ?></dd>
                        </div>
                    </dl>
                    <h4 class="h6 small mt-3 mb-2">Breakdown of alerts to review</h4>
                    <dl class="mb-0 small" style="overflow-wrap:anywhere;font-variant-numeric:tabular-nums">
                        <div class="d-flex flex-wrap justify-content-between gap-1">
                            <dt class="fw-normal">Alerts to review in the inbox</dt><dd class="fw-semibold mb-1"><?= (int) $counts['inboxNeedsReview'] ?></dd>
                        </div>
                        <div class="d-flex flex-wrap justify-content-between gap-1">
                            <dt class="fw-normal">Alerts to review in the archive</dt><dd class="fw-semibold mb-1"><?= (int) $counts['archiveNeedsReview'] ?></dd>
                        </div>
                    </dl>
                </section>
            </div>
        </div>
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
