<?php
// Keep the checklist's specific DNS or HTTPS action ahead of a general visit to the connection screen.
$connectionUrl = $siteNavigationBase . '/connection';
$customAction = $launchStep['action_url'] ?? null;
[$setupUrl, $setupAction, $setupCopy] = match (true) {
    $primaryId === null && $hasSavedWebsiteDomains => [$siteNavigationBase . '#domains', 'Review connected domains',
        'Confirm which connected domain visitors should use before changing DNS.'],
    $primaryId === null => ['#primary-domain', 'Connect your domain', 'Attach a domain you own or register a new one.'],
    $customAction === $primaryDomainPath, $customAction === $siteNavigationBase . '#ssl' =>
        [$customAction, $launchStep['action_label'], $launchStep['description']],
    $canOpenConnectionCheck => [$connectionUrl, 'Check public website access', null],
    default => ['#site-health', 'Review the launch checklist', null],
};
?>
<section aria-labelledby="custom-website-operations-heading">
    <h2 id="custom-website-operations-heading">Your hosting service is active</h2>
    <p>This status doesn’t confirm that your site is reachable.<?= $setupCopy ? ' ' . e($setupCopy) : '' ?></p>
    <div class="site-launch-links" role="group" aria-label="Custom website next steps">
        <a class="btn btn-primary" href="<?= e($setupUrl) ?>"><?= e($setupAction) ?></a>
        <?php if ($canOpenConnectionCheck && $setupUrl !== $connectionUrl): ?>
            <a href="<?= e($connectionUrl) ?>">Check public website access</a>
        <?php elseif ($primaryId !== null && $setupUrl !== '#site-health'): ?>
            <a href="#site-health">Review the launch checklist</a>
        <?php endif; ?>
        <a href="#backups">Review backup coverage</a>
    </div>
    <details class="site-service-advanced">
        <summary>Using an existing website</summary>
        <p>Builder isn’t required for a custom website. Use your existing deployment method. This dashboard does not provide file uploads or a database editor.</p>
        <?php if ($canOpenConnectionCheck): ?>
            <p>The connection screen explains how to check public DNS, HTTPS and your verification file. Opening it does not run checks or change your site.</p>
        <?php endif; ?>
        <p>Keep a separate copy of your website files, uploads and database before making changes. A saved backup record doesn’t guarantee a complete copy.</p>
    </details>
</section>
