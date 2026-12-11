<?php
$canOpenConnectionCheck = $primaryTlsDomain !== null && ($service['connection_workspace_available'] ?? false) === true
    && empty($service['parent_hold_service_id']);
?>
<section aria-labelledby="custom-website-operations-heading">
    <h3 class="h6" id="custom-website-operations-heading">Your hosting service is active</h3>
    <p class="text-muted mb-3">Builder isn’t required for a custom website. An active hosting service doesn’t confirm that your site is reachable.</p>
    <div class="d-flex flex-wrap gap-2 mb-3" role="group" aria-label="Custom website next steps">
        <?php if ($primaryTlsDomain === null && $hasSavedWebsiteDomains): ?>
            <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= (int) $service['id'] ?>#domains">Review connected domains</a>
        <?php elseif ($primaryTlsDomain === null): ?>
            <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="#primary-domain">Connect your domain</a>
        <?php elseif ($canOpenConnectionCheck): ?>
            <a class="btn btn-outline-primary d-inline-flex align-items-center" style="min-height:44px"
               href="/services/<?= (int) $service['id'] ?>/connection">Check public website access</a>
            <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="#site-health">Review the launch checklist</a>
        <?php else: ?>
            <a class="btn btn-outline-primary d-inline-flex align-items-center" href="#site-health">Review the launch checklist</a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary d-inline-flex align-items-center" href="#backups">Review backup coverage</a>
    </div>
    <?php if ($canOpenConnectionCheck): ?>
        <p class="small text-muted">The connection screen explains how to check public DNS, HTTPS and your verification file. Opening it does not run checks or change your site.</p>
    <?php endif; ?>
    <details class="site-service-advanced">
        <summary>Using an existing website</summary>
        <p class="mb-2">Keep a separate copy of your website files, uploads and database before making changes. The backup history shows what SiteCritter recorded for each backup, not proof of a complete copy.</p>
        <p class="mb-0">Use your existing deployment method for this site. This dashboard does not provide file uploads or a database editor.</p>
    </details>
</section>
