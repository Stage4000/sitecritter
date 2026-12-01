<?php
$healthChecks = (new \App\Services\SiteHealthChecklist())->checks($service);
$healthSetup = $onboarding['steps'][0] ?? null;
?>
<section class="card mb-4 site-health" aria-labelledby="site-health-heading" id="site-health" tabindex="-1">
    <div class="card-body">
        <h2 class="h5" id="site-health-heading">Launch checklist</h2>
        <p>See what’s on record for your domain, HTTPS, publication, and backups. This checklist does not test your live site or change anything.</p>
        <p class="small">For backups, Healthy means a recent completed backup has coverage and checksum details on record. Pending means another step or result is needed. Failed needs attention. Unknown means there’s no verification available; Stale means the evidence is old. Withdrawn means a publication withdrawal is on record. These statuses don’t confirm that your site is ready to launch.</p>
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
.site-health { overflow-wrap: anywhere; scroll-margin-top: 5rem; }
.site-health:target:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-health .badge { white-space: normal; }
.site-health .health-next { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 2px; text-decoration: underline; }
.site-health .health-next:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
</style>
