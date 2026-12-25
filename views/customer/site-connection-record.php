<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/site-connection-record' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$recordBase, $recordCheckId, $recordHistoryUrl, $recordServiceId, $recordStep, $recordSummary] = $scope('recordBase', 'recordCheckId', 'recordHistoryUrl', 'recordServiceId', 'recordStep', 'recordSummary');
}
?><?php $recordBase = '/services/' . (int) $recordServiceId; ?>
<article class="container py-4" style="max-width:50rem" aria-labelledby="saved-connection-record-title">
    <a class="btn btn-outline-primary mb-3" style="min-height:44px" href="<?= e($recordBase) ?>#site-health">Back to launch checklist</a>
    <?php if (!empty($recordHistoryUrl)): ?>
        <a class="btn btn-outline-primary mb-3" style="min-height:44px" href="<?= e($recordHistoryUrl) ?>">Back to saved checks</a>
    <?php endif; ?>
    <header class="mb-4">
        <p class="site-module-eyebrow text-body-secondary mb-1">Website connection · Saved evidence</p>
        <h1 id="saved-connection-record-title">Saved connection check #<?= (int) $recordCheckId ?></h1>
        <section class="card card-body mt-3">
            <dl class="row mb-2">
                <dt class="col-sm-3">Website:</dt><dd class="col-sm-9 text-break"><?= e($recordSummary['hostname']) ?></dd>
                <dt class="col-sm-3">Recorded:</dt><dd class="col-sm-9"><?= e($recordSummary['recorded']) ?></dd>
            </dl>
            <p class="mb-3">This saved observation does not confirm current availability or launch readiness.</p>
            <div><a class="btn btn-outline-primary d-inline-flex align-items-center text-start" style="min-height:44px" href="<?= e($recordBase . '/connection?summary_check=' . (int)$recordCheckId) ?>">Download summary for check #<?= (int)$recordCheckId ?></a></div>
            <p class="small text-body-secondary mb-0 mt-2">Download the recorded result for this check, not a new live observation.</p>
        </section>
    </header>
    <?php if ($recordSummary['prior']): ?><p>This check belongs to an earlier target or verification file. Open the current website connection before changing anything.</p><?php endif; ?>
    <?php if ($recordSummary['stale']): ?><p>This observation is over 15 minutes old.</p><?php endif; ?>
    <?php if (($recordSummary['addressCoverage'] ?? null) !== null): ?>
        <p><?= e($recordSummary['addressCoverage']) ?></p>
    <?php endif; ?>
    <?php if (($recordSummary['certificateExpiry'] ?? null) !== null): ?>
        <p><strong>Certificate expiry at this check:</strong>
            <time datetime="<?= e($recordSummary['certificateExpiry']['dateTime']) ?>"><?= e($recordSummary['certificateExpiry']['label']) ?></time>.
            This does not verify which certificate the site serves now.</p>
        <?php if ($recordSummary['observedCertificateExpired']): ?>
            <p><strong>The observed certificate has since expired.</strong> This does not tell you which certificate visitors get now.</p>
        <?php endif; ?>
    <?php endif; ?>
    <section class="mb-4" aria-labelledby="saved-connection-steps">
        <h2 class="h4" id="saved-connection-steps">Recorded results</h2>
        <dl class="d-grid gap-2 mb-0">
            <?php foreach ($recordSummary['steps'] as $recordStep): ?>
                <div class="card card-body">
                    <dt class="text-body-secondary small mb-1"><?= e($recordStep['label']) ?></dt>
                    <dd class="mb-0">
                        <strong class="d-block text-break"><?= e($recordStep['status']) ?></strong>
                        <?php if ($recordStep['next'] !== null): ?>
                            <a class="d-inline-flex align-items-center text-break mt-2" style="min-height:44px" href="<?= e($recordBase . $recordStep['anchor']) ?>"><?= e($recordStep['next']) ?></a>
                        <?php endif; ?>
                    </dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>
    <a class="btn btn-primary" style="min-height:44px" href="<?= e($recordBase) ?>/connection">Open current website connection</a>
</article>
