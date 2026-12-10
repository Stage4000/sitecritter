<div class="site-workspace site-messages">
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
        <p id="retention-date-help" class="small text-muted mt-2 mb-0">Uses saved receipt dates, excluding the selected date. Nothing is deleted or scheduled.</p>
    </form>
    <?php if ($cutoff !== null): ?>
    <section class="card card-body" aria-labelledby="retention-counts">
        <h2 id="retention-counts" class="h5">Saved messages before <?= e($cutoff) ?></h2>
        <dl class="mb-2">
            <dt>Older messages</dt><dd><?= (int) $counts['older'] ?></dd>
            <dt>With a settled or stopped alert</dt><dd><?= (int) $counts['clear'] ?></dd>
            <dt>With an alert to review</dt><dd><?= (int) $counts['needsReview'] ?></dd>
        </dl>
        <p class="small text-muted mb-0">The review count includes queued, uncertain or missing alert records. Counts don’t include copies in email, exports or backups.</p>
    </section>
    <?php endif; ?>
</div>
