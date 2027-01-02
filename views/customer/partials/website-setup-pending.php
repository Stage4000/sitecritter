<?php
$setupStatus = $service['status'] ?? '';
$setupInvoiceUrl = !empty($showServiceInvoices) ? '/dashboard?invoice_service=' . (int) $service['id'] . '#invoices' : null;
[$setupTitle, $setupCopy, $setupUrl, $setupAction] = match ($setupStatus) {
    'awaiting_payment' => ['Payment is needed', 'Website setup starts after payment is confirmed.', $setupInvoiceUrl, 'View invoices for this service'],
    'queued', 'provisioning', 'reactivating' => ['Your website is being prepared', 'Check back for updates. No new order, file upload or domain change is needed.', null, null],
    'runtime_ready' => ['Your website is not public yet', 'SiteCritter still needs to verify public access. Check your domain and HTTPS settings before sharing your site.', '#site-health', 'Review the launch checklist'],
    'suspended', 'suspending', 'on_hold' => ['Website setup is on hold', 'Wait for the hold to clear before changing website settings.', '#service-hold', 'Review the service hold'],
    'active' => ['Your hosting service is active', 'If you use a custom website, you don’t need Builder. An active hosting service doesn’t confirm that your site is reachable. The launch checklist shows what’s on record for your domain, HTTPS, and website delivery.', '#site-health', 'Review the launch checklist'],
    'failed', 'provisioning_failed', 'activation_failed' => ['Website setup needs attention', 'Contact SiteCritter support with the service name shown above before placing a new order.', null, null],
    default => ['Website details are not available yet', 'Check back for updates. If you expected your website to be ready, contact SiteCritter support with the service name shown above.', null, null],
};
$setupStage = match ($setupStatus) {
    'awaiting_payment' => 'payment',
    'queued', 'provisioning', 'reactivating' => 'hosting',
    'runtime_ready' => 'verification',
    default => null,
};
$setupServiceId = \App\Services\PlatformSuperAdmin::id($service['id'] ?? null);
$directWebsite = ($service['service_type'] ?? null) === 'website_hosting' && $setupServiceId !== null
    && ($directSetupRecovery ?? (empty($inCustomerSupport) && \App\Services\PlatformSuperAdmin::isDirectSession()));
$setupProgress = $directWebsite && in_array($setupStatus, ['queued', 'provisioning'], true)
    ? ($service['setup_progress'] ?? null) : null;
$hostingProgress = 'In progress';
if ($setupProgress === \App\Services\WebsiteSetupProgress::Stopped) {
    $setupTitle = 'Website setup needs attention';
} elseif ($setupProgress === \App\Services\WebsiteSetupProgress::Retry) {
    $setupTitle = 'Another setup attempt is queued';
    $setupCopy = 'The last attempt didn’t finish. You can leave this page and check back later. Keep your current domain settings and don’t place another order.';
    $hostingProgress = 'Waiting to retry';
} elseif ($setupProgress === \App\Services\WebsiteSetupProgress::Waiting) {
    $setupTitle = 'Your website is queued for setup';
    $hostingProgress = 'Waiting to start';
} elseif ($setupProgress === \App\Services\WebsiteSetupProgress::Unconfirmed) {
    $setupTitle = 'Waiting for a setup update';
    $setupCopy = 'We couldn’t confirm recent progress. Check your service activity or ask SiteCritter support about service #' . $setupServiceId . '. Don’t place another order or change your domain settings.';
    $hostingProgress = 'Not confirmed';
}
if (($directSetupRecovery ?? null) === false && in_array($setupStatus, ['queued', 'provisioning'], true)) {
    $setupTitle = 'Website setup is pending';
    $setupCopy = 'This view shows the saved service status. Recent setup attempts are available to the account owner.';
    $hostingProgress = 'Awaiting confirmation';
}
if ($directWebsite && !empty($websiteSetupFailed)) {
    require __DIR__ . '/website-setup-recovery.php';
    return;
}
$canRefreshSetup = $setupStage === 'hosting' && $directWebsite;
$setupBilling = $setupStage === 'payment' ? null : ($service['billing_status'] ?? null);
$setupSteps = [
    'payment' => ['Payment', match (true) {
        $setupStage === 'payment' => 'Needed',
        $setupBilling === 'paid' => 'Confirmed on record',
        $setupBilling === 'not_required' => 'Not required',
        default => 'Not confirmed here',
    }, in_array($setupBilling, ['paid', 'not_required'], true)],
    'hosting' => ['Hosting preparation', match ($setupStage) {
        'payment' => 'Not started',
        'hosting' => $hostingProgress,
        default => 'Prepared on record',
    }, $setupStage === 'verification'],
    'verification' => ['Public access', $setupStage === 'verification' ? 'Still needs verification' : 'Not verified', false],
];
?>
<div class="site-launch-setup">
    <div>
        <h2><?= e($setupTitle) ?></h2>
        <p><?= e($setupCopy) ?></p>
        <div class="site-launch-links">
            <?php if ($canRefreshSetup): ?>
                <a class="btn btn-primary" href="/services/<?= $setupServiceId ?>">Check progress</a>
            <?php endif; ?>
            <?php if ($setupUrl !== null && $setupAction !== null): ?>
                <a class="btn btn-primary" href="<?= e($setupUrl) ?>"><?= e($setupAction) ?></a>
            <?php endif; ?>
            <?php if ($setupStage === 'verification' && isset($hasSavedWebsiteDomains)): ?>
                <?php if (!$hasSavedWebsiteDomains): ?>
                    <a href="#primary-domain">Connect a domain</a>
                <?php elseif ($primaryId === null): ?>
                    <a href="<?= e($primaryDomainPath) ?>">Review connected domains</a>
                <?php elseif ($primaryDelegationFailed || ($primaryTlsDomain['status'] ?? null) === 'pending_dns'): ?>
                    <a href="<?= e($primaryDomainPath) ?>">Review domain DNS</a>
                <?php else: ?>
                    <a href="#ssl">Review HTTPS details</a>
                <?php endif; ?>
            <?php elseif ($setupUrl === null && ($service['service_type'] ?? null) === 'website_hosting'): ?>
                <a href="#service-activity">View service activity</a>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($setupStage !== null): ?>
        <ol class="site-launch-progress" aria-label="Website setup progress">
            <?php foreach ($setupSteps as $step => [$label, $state, $recorded]): ?>
                <li<?= $recorded ? ' class="recorded"' : '' ?><?= $step === $setupStage ? ' aria-current="step"' : '' ?>>
                    <strong><?= e($label) ?>:</strong> <?= e($state) ?>
                </li>
            <?php endforeach; ?>
        </ol>
    <?php endif; ?>
</div>
