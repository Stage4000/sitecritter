<?php
$setupStatus = $service['status'] ?? '';
$setupInvoiceUrl = !empty($showServiceInvoices) ? '/dashboard?invoice_service=' . (int) $service['id'] . '#invoices' : null;
[$setupTitle, $setupCopy, $setupUrl, $setupAction] = match ($setupStatus) {
    'awaiting_payment' => ['Payment is needed', 'Open your invoices to review the amount due. Website setup starts after payment is confirmed.', $setupInvoiceUrl, 'View invoices for this service'],
    'queued', 'provisioning', 'reactivating' => ['Your website is being prepared', 'You do not need to upload files or change your domain yet. Check this page again for updates.', null, null],
    'runtime_ready' => ['Your website is not public yet', 'Hosting has been prepared, but public access still needs to be verified.', '#site-health', 'Review the launch checklist'],
    'suspended', 'suspending' => ['Website setup is on hold', 'Review the service hold before changing website settings.', !empty($service['suspension_reason']) ? '#service-hold' : null, 'Review the service hold'],
    'active' => ['Your hosting service is active', 'If you use a custom website, you don’t need Builder. An active hosting service doesn’t confirm that your site is reachable. The launch checklist shows what’s on record for your domain, HTTPS, and website delivery.', '#site-health', 'Review the launch checklist'],
    'failed', 'provisioning_failed', 'activation_failed' => ['Website setup needs attention', 'Website details are not available. Contact SiteCritter support with the service name shown above before placing a new order.', null, null],
    default => ['Website details are not available yet', 'Check this page again for updates. If you expected the website to be ready, contact SiteCritter support with the service name shown above.', null, null],
};
$setupStage = match ($setupStatus) {
    'awaiting_payment' => 'payment',
    'queued', 'provisioning', 'reactivating' => 'hosting',
    'runtime_ready' => 'verification',
    default => null,
};
$setupSteps = [
    'payment' => ['Payment', match (true) {
        $setupStage === 'payment' => 'Needed',
        ($service['billing_status'] ?? null) === 'paid' => 'Confirmed on record',
        default => 'Not confirmed here',
    }],
    'hosting' => ['Hosting preparation', match ($setupStage) {
        'payment' => 'Not started',
        'hosting' => 'In progress',
        default => 'Prepared on record',
    }],
    'verification' => ['Public access', $setupStage === 'verification' ? 'Still needs verification' : 'Not verified'],
];
?>
<h3 class="h6"><?= e($setupTitle) ?></h3>
<p class="text-muted mb-<?= $setupUrl === null ? '0' : '2' ?>"><?= e($setupCopy) ?></p>
<?php if ($setupUrl !== null && $setupAction !== null): ?>
    <a class="d-inline-flex align-items-center" style="min-height:44px" href="<?= e($setupUrl) ?>"><?= e($setupAction) ?></a>
<?php endif; ?>

<?php if ($setupStage !== null): ?>
    <ol class="small d-flex flex-wrap gap-2 list-unstyled mt-3 mb-0" aria-label="Website setup progress">
        <?php foreach ($setupSteps as $step => [$label, $state]): ?>
            <li class="border rounded px-2 py-1"<?= $step === $setupStage ? ' aria-current="step"' : '' ?>>
                <strong><?= e($label) ?>:</strong> <?= e($state) ?>
            </li>
        <?php endforeach; ?>
    </ol>
<?php endif; ?>
