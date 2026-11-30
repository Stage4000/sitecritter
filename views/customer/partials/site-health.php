<?php
$healthChecks = (new \App\Services\SiteHealthChecklist())->checks($service);
$healthSetup = $onboarding['steps'][0] ?? null;
?>
<section class="card mb-4 site-health" aria-labelledby="site-health-heading" id="site-health">
    <div class="card-body">
        <h2 class="h5" id="site-health-heading">Launch checklist</h2>
        <p>Review the saved evidence for this website. Opening this checklist only reads records. It does not run live checks or make changes.</p>
        <p class="small">Healthy means a recent completed backup has coverage and checksum details on record. Pending needs another step or a result. Failed needs attention. Unknown means verification is unavailable; stale means the record is old. No overall launch approval is implied.</p>
        <ul class="list-unstyled mb-0">
            <?php foreach ($healthChecks as $check): ?>
                <li class="border rounded p-3 mb-3">
                    <h3 class="h6"><?= e($check['title']) ?> <span class="badge text-bg-light border"><?= e(ucfirst((string) $check['state'])) ?></span></h3>
                    <p><?= e($check['description']) ?></p>
                    <p class="small mb-1">Last verification: <?= e($check['verified_at'] ?: 'Not verified here') ?></p>
                    <?php if ($check['recorded_at']): ?><p class="small mb-1"><?= e($check['record_label']) ?>: <?= e($check['recorded_at']) ?></p><?php endif; ?>
                    <a class="health-next" href="<?= e($check['action_url']) ?>"><?= e($check['action_label']) ?></a>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (is_array($healthSetup)): ?>
            <h3 class="h6">Service setup</h3>
            <p><?= e((string) $healthSetup['description']) ?> This is a saved setup record, not a live delivery check.</p>
            <p class="small">Last verification: Not verified here</p>
            <a class="health-next" href="/services/<?= (int) $service['id'] ?>#website">Review this website's setup</a>
        <?php endif; ?>
    </div>
</section>
<style>
.site-health { overflow-wrap: anywhere; }
.site-health .badge { white-space: normal; }
.site-health .health-next { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 2px; text-decoration: underline; }
.site-health .health-next:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
</style>
