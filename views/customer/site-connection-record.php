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
    <h1 id="saved-connection-record-title">Saved connection check #<?= (int) $recordCheckId ?></h1>
    <p class="text-break"><strong>Website:</strong> <?= e($recordSummary['hostname']) ?></p>
    <p><strong>Recorded:</strong> <?= e($recordSummary['recorded']) ?></p>
    <p>This saved observation does not confirm current availability or launch readiness.</p>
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
    <section class="card p-3 mb-3" aria-labelledby="saved-connection-steps">
        <h2 class="h5" id="saved-connection-steps">Recorded results</h2>
        <dl class="mb-0">
            <?php foreach ($recordSummary['steps'] as $recordStep): ?>
                <dt><?= e($recordStep['label']) ?></dt>
                <dd class="mb-3">
                    <?= e($recordStep['status']) ?>
                    <?php if ($recordStep['next'] !== null): ?>
                        <br><a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($recordBase . $recordStep['anchor']) ?>"><?= e($recordStep['next']) ?></a>
                    <?php endif; ?>
                </dd>
            <?php endforeach; ?>
        </dl>
    </section>
    <a class="btn btn-primary" style="min-height:44px" href="<?= e($recordBase) ?>/connection">Open current website connection</a>
</article>
