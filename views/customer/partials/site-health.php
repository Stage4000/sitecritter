<?php
$healthPolicy = new \App\Services\SiteHealthChecklist();
$healthChecks = $healthPolicy->checks($service, managedRenewalWindow: $managedRenewalWindow ?? null,
    builderSelection: $builderSelection ?? null);
$selectionRecord = null;
$healthTone = static fn (string $state): string => match ($state) {
    'failed', 'on hold', 'withdrawn' => 'danger',
    'pending', 'stale', 'expiring soon', 'not covered' => 'warning',
    'healthy' => 'success',
    default => 'neutral',
};
$uncoveredBackup = null;
$savedPublicAddress = $healthPolicy->savedPublicAddress($service);
// An active provisioning record can coexist with a delivery hold.
$deliveryHeld = $healthPolicy->deliveryHeld($service);
$healthSetup = $deliveryHeld ? null : ($onboarding['steps'][0] ?? null);
$reviewFirst = null;
$reviewPriority = ['on hold' => 6, 'failed' => 5, 'withdrawn' => 4, 'expiring soon' => 3, 'stale' => 2, 'pending' => 1];
$highest = 0;
foreach ($healthChecks as $check) {
    if (isset($check['draft_differences'])) {
        $selectionRecord = $check;
    }
    if (isset($check['coverage_notice'])) {
        $uncoveredBackup = $check;
    }
    $rank = $reviewPriority[$check['state']] ?? 0;
    if ($rank > $highest) {
        $highest = $rank;
        $reviewFirst = $check;
    }
}
$connectionUrl = '/services/' . (int) $service['id'] . '/connection';
$canOpenConnection = ($service['connection_workspace_available'] ?? false) === true;
$checkEligible = !$deliveryHeld && \App\Services\SiteConnectionService::mayOfferCheck($service);
$connectionHeld = !$checkEligible
    && in_array($service['status'] ?? null, ['active', 'suspending', 'suspended', 'on_hold', 'reactivating'], true);
$canCheckConnection = $canOpenConnection && $checkEligible && $healthPolicy->connectionTarget($service) !== null;
if (!$canCheckConnection || !is_array($savedConnectionObservation ?? null)
    || !$healthPolicy->matchesPrimaryDomain($service, $savedConnectionObservation)) {
    // Never suggest a visit, follow-up or historical result for a different domain.
    $savedConnectionObservation = null;
}

$connectionRecordId = \App\Services\CustomerSupportGrants::id($savedConnectionObservation['id'] ?? null);
$connectionRecordUrl = $connectionRecordId !== null ? $connectionUrl . '?review_check=' . $connectionRecordId : null;
$savedAddressBlocked = $savedPublicAddress !== null && $healthPolicy->savedAddressHasRecentFailure(
    $service,
    $savedConnectionObservation
);
$connectionChecks = ['dns' => 'Public DNS', 'tls' => 'HTTPS connection', 'content' => 'Verification file'];
$failedConnectionChecks = [];
$verificationExpired = ($savedConnectionObservation['verificationExpired'] ?? false) === true;
$observedCertificateExpired = ($savedConnectionObservation['observedCertificateExpired'] ?? false) === true;
if ($savedConnectionObservation !== null
    && $savedConnectionObservation['stale'] === false && !$verificationExpired) {
    foreach ($connectionChecks as $kind => $label) {
        if ($savedConnectionObservation[$kind] === 'failed') {
            $failedConnectionChecks[] = $label;
        }
    }
}
if ($highest < $reviewPriority['failed'] && $failedConnectionChecks !== []) {
    $reviewFirst = [
        'title' => 'Website connection',
        'state' => 'failed',
        'description' => 'Needs attention in the saved check: ' . implode(', ', $failedConnectionChecks) . '.',
        'action_label' => 'Review website connection',
        'action_url' => $connectionRecordUrl ?? $connectionUrl,
    ];
}
if ($highest < $reviewPriority['failed'] && $failedConnectionChecks === [] && $observedCertificateExpired
    && ($savedConnectionObservation['tlsExpiryAttention'] ?? false) === true) {
    $reviewFirst = [
        'title' => 'HTTPS connection',
        'state' => 'recorded',
        'description' => 'The certificate seen by the saved check has expired. Recheck to see what visitors get now.',
        'action_label' => 'Check website connection again',
        'action_url' => $connectionUrl,
    ];
}
$nextReview = $reviewFirst ?? $healthPolicy->suggestedStep($service, $savedConnectionObservation);
$connectionIsPrimary = $selectionRecord !== null && ($nextReview['action_url'] ?? null) === $connectionUrl;
$backupBeforeVisit = false;
if ($uncoveredBackup !== null && ($nextReview['title'] ?? null) === 'See what visitors see') {
    $backupBeforeVisit = true;
    $nextReview = [
        'title' => 'Make a separate backup before sharing',
        'description' => $uncoveredBackup['coverage_notice'],
        'action_label' => $uncoveredBackup['action_label'],
        'action_url' => $uncoveredBackup['action_url'],
    ];
}
$reviewSummary = $reviewFirst !== null
    ? $reviewFirst['title'] . ' · ' . ucfirst((string) $reviewFirst['state'])
    : ($nextReview['title'] ?? 'Saved records for DNS, HTTPS, delivery and backups');
?>
<?php if (!empty($isWebsiteService)): ?>
<details class="site-service-guidance site-launch-checklist mb-4">
    <summary>
        <?= $selectionRecord !== null ? 'Launch checklist' : 'Review the launch checklist' ?>
        <span class="health-preview" data-health-tone="<?= $healthTone($reviewFirst['state'] ?? '') ?>"><?= e($reviewSummary) ?></span>
    </summary>
<?php endif; ?>
<section class="card mb-4 site-health" aria-labelledby="site-health-heading" id="site-health" tabindex="-1">
    <div class="card-body">
        <?php if (!empty($isWebsiteService)): ?>
            <h2 class="visually-hidden" id="site-health-heading">Launch checklist</h2>
        <?php else: ?>
            <h2 class="h5" id="site-health-heading">Launch checklist</h2>
        <?php endif; ?>
        <div class="health-overview">
            <div>
                <?php if (!empty($isWebsiteService)): ?>
                    <p class="health-site"><?= e($service['name']) ?></p>
                <?php endif; ?>
                <p class="health-intro">This review uses saved records and does not test your live site.</p>
            </div>
        </div>
        <?php if ($selectionRecord !== null): ?>
            <div class="health-launch-pair">
                <section class="health-selection" aria-labelledby="health-selection-heading">
                    <div class="health-selection-lead">
                        <svg aria-hidden="true" width="100" height="88" viewBox="0 0 100 88" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-width="1.8">
                            <path d="M8 73 31 9h58L66 73Z" fill="currentColor" opacity=".09" stroke="none"/>
                            <g transform="rotate(-10 44 46)">
                                <rect x="14" y="16" width="60" height="56" rx="5" fill="var(--selection-paper)"/>
                                <path d="M20 23h25m-25 6h9" stroke-linecap="round"/>
                            </g>
                            <rect x="24" y="21" width="62" height="55" rx="5" fill="var(--selection-paper)"/>
                            <path d="M24 33h62m-55-6h1m5 0h1m5 0h1" stroke-linecap="round"/>
                            <path d="M31 40h48v19H31z" fill="currentColor" opacity=".12" stroke="none"/>
                            <path d="m31 59 15-16 9 10 6-5 12 11Z" fill="currentColor" stroke="none"/>
                            <path d="M32 65h28m-28 5h16" stroke-linecap="round"/>
                            <path d="M64 16h13v27l-6.5-5-6.5 5Z" fill="currentColor"/>
                            <path d="M89 13v-3m4 9h3m-5-4 3-3" stroke-linecap="round"/>
                        </svg>
                        <div>
                            <h3 id="health-selection-heading"><?= e($selectionRecord['summary']) ?> in Builder</h3>
                            <p><?= e(ucfirst($selectionRecord['recorded_age'])) ?></p>
                        </div>
                    </div>
                    <?php if (($nextReview['action_url'] ?? null) !== $selectionRecord['action_url']): ?>
                        <a class="health-next" href="<?= e($selectionRecord['action_url']) ?>">Open publish review
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                        </a>
                    <?php endif; ?>
                </section>
        <?php endif; ?>
        <?php if ($nextReview !== null): ?>
            <section class="site-health-priority" aria-labelledby="site-health-review-first">
                <div>
                    <h3 class="h6" id="site-health-review-first"><?= $reviewFirst !== null ? 'Review first: ' : '' ?><?= e($nextReview['title']) ?></h3>
                    <?php if ($reviewFirst !== null): ?>
                        <p class="health-context">Recorded status: <strong><?= e(ucfirst((string) $reviewFirst['state'])) ?></strong>. This is not a live test.</p>
                    <?php endif; ?>
                    <p><?= e($nextReview['description']) ?></p>
                    <?php if ($backupBeforeVisit): ?><a class="health-next" href="#site-health-manual-steps">See manual checks</a><?php endif; ?>
                </div>
                <a class="health-next" href="<?= e($nextReview['action_url']) ?>">
                    <span><?= e($nextReview['action_label']) ?></span>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 12h16m-7-7 7 7-7 7"/></svg>
                </a>
            </section>
        <?php endif; ?>
        <?php if ($selectionRecord !== null): ?>
                <?php require __DIR__ . '/site-health-selection.php'; ?>
            </div>
        <?php endif; ?>
        <nav class="health-check-index mb-3" id="site-health-check-index" tabindex="-1" aria-label="Jump to a recorded check">
            <ul class="list-unstyled mb-0">
                <?php foreach ($healthChecks as $healthCheckIndex => $check):
                    $healthLabel = ucfirst((string) $check['state']);
                    $healthIcon = match ($check['title']) {
                        'Domain and DNS' => 'M22 12a10 10 0 1 1-20 0 10 10 0 1 1 20 0M2 12h20M12 2Q4 12 12 22Q20 12 12 2',
                        'HTTPS' => 'M5 10h14v11H5zM8 10V7a4 4 0 0 1 8 0v3M12 14v3',
                        'Backup record and coverage' => 'M3 4h18v5H3zM5 9v11h14V9M10 13h4',
                        default => 'M3 4h18v16H3zM3 9h18M7 6.5h.5M8 13h8M8 16h4',
                    };
                ?>
                    <li>
                        <a class="health-next" href="#site-health-check-<?= (int) $healthCheckIndex ?>"
                           aria-label="<?= e($check['title'] . ': ' . $healthLabel) ?>"
                           aria-describedby="health-summary-<?= (int) $healthCheckIndex ?>">
                            <svg aria-hidden="true" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                 stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($healthIcon) ?>"/></svg>
                            <span><?= e($check['title']) ?></span>
                            <small id="health-summary-<?= (int) $healthCheckIndex ?>"><?= e($check['summary']) ?></small>
                            <strong data-health-tone="<?= $healthTone($check['state']) ?>"><?= e($healthLabel) ?></strong>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php if ($uncoveredBackup !== null && !$backupBeforeVisit): ?>
            <section class="site-health-coverage-notice" aria-labelledby="site-health-coverage-notice">
                <div>
                    <h3 class="h6" id="site-health-coverage-notice">Also check before launch: custom-site backups</h3>
                    <p><?= e($uncoveredBackup['coverage_notice']) ?></p>
                </div>
                <a class="health-next" href="<?= e($uncoveredBackup['action_url']) ?>"><?= e($uncoveredBackup['action_label']) ?></a>
            </section>
        <?php endif; ?>
        <details class="site-health-status-guide health-resource">
            <summary class="health-manual-summary">What do these statuses mean?</summary>
            <p class="small mt-2 mb-2">Status labels describe saved information. None confirms that your site is ready to launch.</p>
            <dl class="health-status-grid mb-0">
                <div><dt>Healthy</dt><dd>For backups, a recent completed copy has coverage and checksum details on record.</dd></div>
                <div><dt>Pending</dt><dd>Another step or result is needed.</dd></div>
                <div><dt>On hold</dt><dd>The service has not returned to active delivery.</dd></div>
                <div><dt>Failed</dt><dd>A saved check or operation needs attention.</dd></div>
                <div><dt>Unknown</dt><dd>No usable verification is available here.</dd></div>
                <div><dt>Stale</dt><dd>The saved evidence is old. Check again before relying on it.</dd></div>
                <div><dt>Not covered</dt><dd>These backups do not protect the custom site.</dd></div>
                <div><dt>Withdrawn</dt><dd>A publication withdrawal is on record.</dd></div>
                <div><dt>Recorded</dt><dd>Information is saved, but live delivery is unverified.</dd></div>
                <div><dt>Expiring soon</dt><dd>The saved certificate is close enough to expiry to review renewal.</dd></div>
            </dl>
        </details>
        <?php if (($service['service_type'] ?? null) === 'website_hosting'): ?>
            <details class="site-health-share-summary health-resource">
                <summary class="health-manual-summary">Copy a launch summary</summary>
                <?php
                    // Copy reviewed status labels, saved times and fixed coverage guidance. Keep
                    // addresses, IDs, URLs, verification details and hold reasons
                    // in the private workspace, not in text meant to be shared.
                    $shareLines = [
                        'Website launch checklist',
                        'Saved records only. This is not a live website check or proof of a restore.',
                        '',
                    ];
                    if ($reviewFirst !== null) {
                        $shareLines[] = 'Review first: ' . $reviewFirst['title'] . ' (' . ucfirst((string) $reviewFirst['state']) . ')';
                    }
                    if ($failedConnectionChecks !== []) {
                        $shareLines[] = 'Saved connection check needs review: ' . implode(', ', $failedConnectionChecks) . '.';
                    }
                    foreach ($healthChecks as $shareCheck) {
                        $shareLine = $shareCheck['title'] . ': ' . ucfirst((string) $shareCheck['state']);
                        if ($shareCheck['recorded_at']) {
                            $shareLine .= ' | ' . $shareCheck['record_label'] . ': ' . $shareCheck['recorded_at'];
                        }
                        $shareLines[] = $shareLine;
                        if (isset($shareCheck['share_coverage'])) {
                            $shareLines[] = 'Backup coverage: ' . $shareCheck['share_coverage'];
                        }
                    }
                    if (($savedConnectionObservation['stale'] ?? false) === true) {
                        $shareLines[] = 'Saved website check: It was already more than 15 minutes old when this checklist loaded. Run a fresh check before relying on it.';
                    }
                    if ($verificationExpired) {
                        $shareLines[] = 'Saved verification file: The file used for the saved check has expired. Prepare a new file and check again.';
                    }
                    if ($observedCertificateExpired && ($savedConnectionObservation['tls'] ?? null) === 'passed') {
                        $shareLines[] = 'Saved HTTPS check: A previously observed certificate has expired. This saved check does not confirm the current certificate.';
                    } elseif (($savedConnectionObservation['tls'] ?? null) === 'passed'
                        && ($savedConnectionObservation['tlsExpiryAttention'] ?? false) === true) {
                        $shareLines[] = 'Saved HTTPS check: The observed certificate was within a day of expiry when this checklist loaded. Run a fresh check before relying on it.';
                    }
                    if ($nextReview !== null) {
                        $shareLines[] = '';
                        // Private action labels can contain exact backup references.
                        // The shared instructions use fixed wording, never a link label.
                        $shareLines[] = 'Next step in SiteCritter: ' . match ($nextReview['title']) {
                            'Domain and DNS', 'Start with your website address', 'Find your primary address',
                            'Check where your domain points' => 'Review the domain setup.',
                            'HTTPS', 'HTTPS connection', 'Review the saved HTTPS details' => 'Review the saved HTTPS details.',
                            'Website connection', 'Refresh the connection check', 'Check public access' => 'Review the website connection.',
                            'Publish state', 'Builder selection' => 'Review the saved publication status.',
                            'Backup record and coverage', 'Make a separate backup before sharing' => 'Review backups and coverage.',
                            'Start with your hosting setup', 'Your hosting is prepared' => 'Review the hosting setup.',
                            'See what visitors see' => 'Follow the manual website checks.',
                            default => 'Review the next step in your private launch checklist.',
                        };
                    }
                ?>
                <div class="health-share-content">
                    <label class="form-label mt-2 mb-1" for="site-launch-share-text">Launch summary</label>
                    <p class="small mb-2" id="site-launch-share-help">Select and copy this text to share it. It leaves out website addresses and private links.</p>
                    <textarea class="form-control" id="site-launch-share-text" rows="6" readonly
                              aria-describedby="site-launch-share-help"><?= e(implode("\n", $shareLines)) ?></textarea>
                </div>
            </details>
            <?php if ($canCheckConnection): ?>
                <?php if (!$connectionIsPrimary): ?>
                    <p class="mb-1"><a class="health-next" href="<?= e($connectionUrl) ?>">Check website connection</a></p>
                <?php endif; ?>
            <?php elseif ($canOpenConnection): ?>
                <p class="small mb-1"><?= match (true) {
                    $connectionHeld => 'New connection checks are paused while this hosting service is on hold.',
                    !$checkEligible => 'New connection checks are available after hosting is active.',
                    default => 'Set one primary domain before checking the website connection.',
                } ?></p>
                <p><a class="health-next" href="<?= e($connectionUrl . '?history=1') ?>">Review connection history</a></p>
            <?php else: ?>
                <p class="small">Only the website owner can open connection checks. The saved launch checklist is still available here.</p>
            <?php endif; ?>
            <?php if (is_array($savedConnectionObservation ?? null)): ?>
                <section class="health-observation border rounded p-3 mb-3" aria-labelledby="saved-connection-observation-heading">
                    <h3 class="h6" id="saved-connection-observation-heading">Last saved connection check</h3>
                    <p class="small mb-2">Recorded <time datetime="<?= e($savedConnectionObservation['completedAt']) ?>"><?= e(str_replace(['T','Z'], [' ',' UTC'], $savedConnectionObservation['completedAt'])) ?></time>.
                        This is a saved observation, not a new test of your website.</p>
                    <?php if ($savedConnectionObservation['stale']): ?>
                        <p class="small mb-2">This check is over 15 minutes old. Run a new check before relying on it.</p>
                    <?php endif; ?>
                    <?php if ($verificationExpired): ?>
                        <p class="small mb-2">The verification file for this check has expired. Prepare a new file and run the check again before relying on this result.</p>
                    <?php endif; ?>
                    <dl class="row mb-0">
                        <?php foreach ($connectionChecks as $kind => $label): ?>
                            <dt class="col-sm-6"><?= e($label) ?></dt>
                            <dd class="col-sm-6"><?= e(match ($savedConnectionObservation[$kind]) {
                                'passed'=>$kind === 'tls' && $observedCertificateExpired ? 'Passed then; observed certificate expired' : 'Passed', 'failed'=>'Needs attention', 'not_checked'=>'Not checked', default=>'Unavailable',
                            }) ?></dd>
                        <?php endforeach; ?>
                    </dl>
                    <?php if (is_string($savedConnectionObservation['tlsExpiresAt'] ?? null)): ?>
                        <p class="small mb-2">The certificate seen during this check expires
                            <time datetime="<?= e($savedConnectionObservation['tlsExpiresAt']) ?>"><?= e(str_replace(['T','Z'], [' ',' UTC'], $savedConnectionObservation['tlsExpiresAt'])) ?></time>.
                            This does not confirm which certificate visitors get now.</p>
                        <?php if ($savedConnectionObservation['tlsExpiryAttention'] ?? false): ?>
                            <p class="small mb-2"><strong>Review HTTPS now.</strong> <?= $observedCertificateExpired ? 'The previously observed certificate has expired.' : 'The date is within a day.' ?>
                                <a class="health-next" href="<?= e($connectionUrl) ?>">Check website connection again</a></p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <?php if ($connectionRecordUrl !== null): ?>
                        <a class="health-next" href="<?= e($connectionRecordUrl) ?>">Review saved check #<?= (int) $connectionRecordId ?></a>
                    <?php endif; ?>
                </section>
            <?php elseif ($canCheckConnection && !$connectionIsPrimary): ?>
                <p class="small">Run a separate DNS, HTTPS and verification-file check. Its results are recorded in the connection workspace.</p>
            <?php endif; ?>
        <?php endif; ?>
        <?php if ($deliveryHeld): ?>
            <p>Wait for this website’s hold to clear before sharing its address. <a class="health-next" href="/services/<?= (int) $service['id'] ?>#website">Review website status</a>.</p>
        <?php else: ?>
        <details class="health-resource">
            <summary class="health-manual-summary">Check your site before sharing it</summary>
            <p class="mt-2" id="site-health-manual-steps" tabindex="-1">Do these checks yourself. SiteCritter does not run them or record the results here.</p>
            <ol class="mb-0">
                <li class="mb-2">
                    <?php if ($savedAddressBlocked): ?>
                        <?php if ($observedCertificateExpired && ($savedConnectionObservation['tls'] ?? null) === 'passed' && ($savedConnectionObservation['dns'] ?? null) !== 'failed'): ?>
                            <p class="mb-0">The certificate seen during the recent check has since expired. Review the saved check and verify what the site serves now before sharing it.</p>
                        <?php else: ?>
                            <p class="mb-0">A recent check of this address found a DNS or HTTPS problem. Review the result before opening or sharing the site.</p>
                        <?php endif; ?>
                        <a class="health-manual-next" href="<?= e($connectionRecordUrl ?? $connectionUrl) ?>">Review the connection check</a>
                    <?php else: ?>
                        Open your public website address in a private browser window. Make sure the address is the one you expect
                        and starts with <strong>https://</strong>. If the browser shows a security warning, stop and don’t continue.
                        <?php if ($savedPublicAddress !== null): ?>
                            <p class="mb-0 mt-2">Saved address: <code><?= e($savedPublicAddress) ?></code>. Copy it into a private window, or
                                <a class="health-manual-next" href="<?= e($savedPublicAddress) ?>" target="_blank" rel="noopener noreferrer">open in a new tab</a>.
                                Opening this address does not run a SiteCritter check.</p>
                        <?php else: ?>
                            <p class="mb-0 mt-2">No saved HTTPS address is available to open here. Review the domain and HTTPS details below.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                    <a class="health-manual-next" href="/services/<?= (int) $service['id'] ?>#domains">Find this site’s domain</a>
                    <a class="health-manual-next" href="/services/<?= (int) $service['id'] ?>#ssl">Review this site’s HTTPS details</a>
                </li>
                <li class="mb-2">
                    <?php if ($savedAddressBlocked): ?>
                        After reviewing the connection and confirming it works, check the website on your phone.
                    <?php else: ?>
                        On your phone, open the home page and a few important pages, such as Contact.
                    <?php endif; ?>
                    Check that your menu, text, and images are easy to use without signing in. If you see an old or unexpected page, review this website’s setup.
                    <a class="health-manual-next" href="/services/<?= (int) $service['id'] ?>#website">Review this site’s setup</a>
                </li>
                <li>
                    Before changing or sharing the site, review the latest backup’s date and what it covers.
                    A saved backup record is not proof that a restore will work.
                    <a class="health-manual-next" href="/services/<?= (int) $service['id'] ?>#backups">Review this site’s backups</a>
                </li>
            </ol>
        </details>
        <?php endif; ?>
        <ul class="health-records list-unstyled mb-0" aria-label="Recorded check details">
            <?php foreach ($healthChecks as $healthCheckIndex => $check): ?>
                <li class="health-record"<?= isset($check['draft_differences']) ? ' data-selected-pages' : '' ?>>
                    <h3 class="h6 health-check-target" id="site-health-check-<?= (int) $healthCheckIndex ?>" tabindex="-1"><?= e($check['title']) ?> <span class="badge border" data-health-tone="<?= $healthTone($check['state']) ?>"><?= e(ucfirst((string) $check['state'])) ?></span></h3>
                    <p><?= e($check['description']) ?></p>
                    <p class="small mb-1">Last verification: <?= e($check['verified_at'] ?: 'Not verified here') ?></p>
                    <?php if ($check['recorded_at']): ?><p class="small mb-1"><?= e($check['record_label']) ?>: <?= e($check['recorded_age']) ?> (<?= e($check['recorded_at']) ?>)</p><?php endif; ?>
                    <a class="health-next" href="<?= e($check['action_url']) ?>"><?= e($check['action_label']) ?></a>
                    <?php if (isset($check['earlier_copy_label'], $check['earlier_copy_url'])): ?>
                        <div>
                            <a class="health-next" href="<?= e($check['earlier_copy_url']) ?>"><?= e($check['earlier_copy_label']) ?></a>
                            <p class="small mb-1">This is a saved record, not proof that the backup can be restored.</p>
                        </div>
                    <?php endif; ?>
                    <?php if (isset($check['restore_detail'])): ?>
                        <div class="mt-2">
                            <p class="small mb-1"><?= e($check['restore_detail']) ?> This history does not verify recovery for the live site.</p>
                            <?php if (isset($check['restore_label'], $check['restore_url'])): ?>
                                <a class="health-next" href="<?= e($check['restore_url']) ?>"><?= e($check['restore_label']) ?></a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($check['title'] === 'Domain and DNS'): ?>
                        <details class="health-dns-guide border rounded px-3 mt-2">
                            <summary class="health-manual-summary">Help: read your DNS check</summary>
                            <div class="d-flex flex-column flex-sm-row align-items-start gap-2 mt-2">
                                <img class="site-guide-scene flex-shrink-0" src="/assets/scenes/sitecritter-workshop-red-v2-512.webp" srcset="/assets/scenes/sitecritter-workshop-red-v2-512.webp 512w, /assets/scenes/sitecritter-workshop-red-v2-1024.webp 1024w, /assets/scenes/sitecritter-workshop-red-v2-1536.webp 1536w" sizes="180px" width="1536" height="1024" alt="" loading="lazy" decoding="async">
                                <ol class="mb-2 ps-3">
                                    <li>Look at <strong>Last delegation check</strong>. If a date is shown, that’s when your domain’s nameservers were last checked. It doesn’t tell you whether they’re correct today.</li>
                                    <li>Open this website’s domain settings and compare the nameservers listed there with the ones at your domain registrar, the company where you manage the domain.</li>
                                    <li>When you’re ready, use the check on the domain page if it’s available. Check HTTPS and the public website separately before sharing the site.</li>
                                </ol>
                            </div>
                            <?php if (!empty($service['dns_nameservers'])): ?>
                                <a class="health-manual-next" href="/services/<?= (int) $service['id'] ?>#site-dns-nameservers">Find this site’s nameservers</a>
                            <?php else: ?>
                                <a class="health-manual-next" href="<?= e($check['action_url']) ?>">Open this site’s domain settings</a>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                    <div><a class="health-next health-return" href="#site-health-check-index">Back to recorded checks</a></div>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if (is_array($healthSetup) && ($healthSetup['status'] ?? null) !== 'complete'): ?>
            <h3 class="h6">Service setup</h3>
            <p><?= e((string) $healthSetup['description']) ?> This is a saved setup record, not a live delivery check.</p>
            <p class="small">Last verification: Not verified here</p>
            <a class="health-next" href="/services/<?= (int) $service['id'] ?>#website">Review this website's setup</a>
        <?php endif; ?>
    </div>
</section>
<?php if (!empty($isWebsiteService)): ?>
</details>
<?php endif; ?>
<?php require __DIR__ . '/site-health-style.php'; ?>
