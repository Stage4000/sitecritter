<?php
$healthPolicy = new \App\Services\SiteHealthChecklist();
$healthChecks = $healthPolicy->checks($service, managedRenewalWindow: $managedRenewalWindow ?? null);
$uncoveredBackup = null;
foreach ($healthChecks as $check) {
    if ($check['title'] === 'Backup record and coverage' && $check['state'] === 'not covered') {
        $uncoveredBackup = $check;
        break;
    }
}
$savedPublicAddress = $healthPolicy->savedPublicAddress($service);
$healthSetup = $onboarding['steps'][0] ?? null;
$reviewFirst = null;
$reviewPriority = ['on hold' => 6, 'failed' => 5, 'withdrawn' => 4, 'expiring soon' => 3, 'stale' => 2, 'pending' => 1];
$highest = 0;
foreach ($healthChecks as $check) {
    $rank = $reviewPriority[$check['state']] ?? 0;
    if ($rank > $highest) {
        $highest = $rank;
        $reviewFirst = $check;
    }
}
$connectionUrl = '/services/' . (int) $service['id'] . '/connection';
$canOpenConnection = ($service['connection_workspace_available'] ?? false) === true;
$checkEligible = \App\Services\SiteConnectionService::mayOfferCheck($service);
$connectionHeld = !$checkEligible
    && in_array($service['status'] ?? null, ['active', 'suspending', 'suspended', 'on_hold', 'reactivating'], true);
$canCheckConnection = $canOpenConnection && $checkEligible;
if (!$canCheckConnection) {
    // Do not carry an actionable result into a read-only or restricted view.
    $savedConnectionObservation = null;
}

$connectionRecordId = \App\Services\CustomerSupportGrants::id($savedConnectionObservation['id'] ?? null);
$connectionRecordUrl = $connectionRecordId !== null ? $connectionUrl . '?review_check=' . $connectionRecordId : null;
$savedAddressBlocked = $savedPublicAddress !== null && $healthPolicy->savedAddressHasRecentFailure(
    $service,
    is_array($savedConnectionObservation ?? null) ? $savedConnectionObservation : null
);
$connectionChecks = ['dns' => 'Public DNS', 'tls' => 'HTTPS connection', 'content' => 'Verification file'];
$failedConnectionChecks = [];
$verificationExpired = ($savedConnectionObservation['verificationExpired'] ?? false) === true;
$observedCertificateExpired = ($savedConnectionObservation['observedCertificateExpired'] ?? false) === true;
if (($service['service_type'] ?? null) === 'website_hosting' && is_array($savedConnectionObservation ?? null)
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
        'detail' => 'Needs attention in the saved check: ' . implode(', ', $failedConnectionChecks) . '.',
        'action_label' => 'Review website connection',
        'action_url' => $connectionRecordUrl ?? $connectionUrl,
    ];
}
if ($highest < $reviewPriority['failed'] && $failedConnectionChecks === [] && $observedCertificateExpired
    && ($savedConnectionObservation['tlsExpiryAttention'] ?? false) === true) {
    $reviewFirst = [
        'title' => 'HTTPS connection',
        'state' => 'recorded',
        'detail' => 'The certificate seen by the saved check has expired. Recheck to see what visitors get now.',
        'action_label' => 'Check website connection again',
        'action_url' => $connectionUrl,
    ];
}
?>
<section class="card mb-4 site-health" aria-labelledby="site-health-heading" id="site-health" tabindex="-1">
    <div class="card-body">
        <h2 class="h5" id="site-health-heading">Launch checklist</h2>
        <p>See what’s on record for your domain, HTTPS, website delivery, and backups. This checklist does not test your live site or change anything.</p>
        <?php if ($reviewFirst !== null): ?>
            <section class="site-health-priority border rounded p-3 mb-3" aria-labelledby="site-health-review-first">
                <h3 class="h6" id="site-health-review-first">Review first: <?= e($reviewFirst['title']) ?></h3>
                <p class="mb-1">Recorded status: <strong><?= e(ucfirst((string) $reviewFirst['state'])) ?></strong>. This is not a live test.</p>
                <?php if (isset($reviewFirst['detail'])): ?><p class="mb-1"><?= e($reviewFirst['detail']) ?></p><?php endif; ?>
                <?php if (isset($reviewFirst['description'])): ?><p class="mb-1"><?= e($reviewFirst['description']) ?></p><?php endif; ?>
                <a class="health-next" href="<?= e($reviewFirst['action_url']) ?>"><?= e($reviewFirst['action_label']) ?></a>
            </section>
        <?php endif; ?>
        <?php if ($uncoveredBackup !== null): ?>
            <section class="site-health-coverage-notice border rounded p-3 mb-3" aria-labelledby="site-health-coverage-notice">
                <h3 class="h6" id="site-health-coverage-notice">Also check before launch: custom-site backups</h3>
                <p class="mb-1">SiteCritter backups do not protect this custom website’s files, uploads, or application database. Keep a separate copy and confirm you can restore it before launch.</p>
                <a class="health-next" href="<?= e($uncoveredBackup['action_url']) ?>"><?= e($uncoveredBackup['action_label']) ?></a>
            </section>
        <?php endif; ?>
        <details class="site-health-status-guide border rounded p-3 mb-3">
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
            <?php if ($canCheckConnection): ?>
                <p class="mb-1"><a class="health-next" href="<?= e($connectionUrl) ?>">Check website connection</a></p>
            <?php elseif ($canOpenConnection): ?>
                <p class="small mb-1"><?= $connectionHeld ? 'New connection checks are paused while this hosting service is on hold.' : 'New connection checks are available after hosting is active.' ?></p>
                <p><a class="health-next" href="<?= e($connectionUrl . '?history=1') ?>">Review connection history</a></p>
            <?php else: ?>
                <p class="small">Only the website owner can open connection checks. The saved launch checklist is still available here.</p>
            <?php endif; ?>
            <?php if (is_array($savedConnectionObservation ?? null)): ?>
                <section class="border rounded p-3 mb-3" aria-labelledby="saved-connection-observation-heading">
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
            <?php elseif ($canCheckConnection): ?>
                <p class="small">Run a separate DNS, HTTPS and verification-file check. Its results are recorded in the connection workspace.</p>
            <?php endif; ?>
        <?php endif; ?>
        <nav class="mb-3" aria-label="Jump to a recorded check">
            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0">
                <?php foreach ($healthChecks as $healthCheckIndex => $check): ?>
                    <li><a class="health-next border rounded px-2" href="#site-health-check-<?= (int) $healthCheckIndex ?>"><?= e($check['title']) ?>: <?= e(ucfirst((string) $check['state'])) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php if ($healthPolicy->deliveryHeld($service)): ?>
            <p>Wait for this website’s hold to clear before sharing its address. <a class="health-next" href="/services/<?= (int) $service['id'] ?>#website">Review website status</a>.</p>
        <?php else: ?>
        <details class="border rounded p-3 mb-4">
            <summary class="health-manual-summary">Check your site before sharing it</summary>
            <p class="mt-2">Do these checks yourself. SiteCritter does not run them or record the results here.</p>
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
        <ul class="list-unstyled mb-0" aria-label="Recorded check details">
            <?php foreach ($healthChecks as $healthCheckIndex => $check): ?>
                <li class="border rounded p-3 mb-3">
                    <h3 class="h6 health-check-target" id="site-health-check-<?= (int) $healthCheckIndex ?>" tabindex="-1"><?= e($check['title']) ?> <span class="badge text-bg-light border"><?= e(ucfirst((string) $check['state'])) ?></span></h3>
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
.site-health .site-health-priority { border-inline-start: 4px solid var(--dash-action, #b42332) !important; background: var(--bs-tertiary-bg, #f7f5f2); }
.site-health .site-health-coverage-notice { border-inline-start: 4px solid var(--dash-action, #b42332) !important; background: var(--bs-tertiary-bg, #f7f5f2); }
.site-health .health-check-target, #site-dns-nameservers { scroll-margin-top: 5rem; }
#site-dns-nameservers:target:focus-visible { outline: 3px solid var(--dash-action, #b42332); outline-offset: 3px; }
.site-health:target:focus-visible, .site-health .health-check-target:target:focus-visible { outline: 3px solid var(--health-focus, var(--dash-action, #b42332)); outline-offset: 3px; }
.site-health .badge { white-space: normal; }
.site-health .health-next, .site-health .health-manual-next { display: inline-flex; align-items: center; min-height: 44px; padding: 8px 2px; text-decoration: underline; }
.site-health .health-manual-summary { min-height: 44px; padding: 8px 2px; cursor: pointer; font-weight: 600; }
.site-health .health-status-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 15rem), 1fr)); gap: .5rem; }
.site-health .health-status-grid > div { border: 1px solid var(--bs-border-color, #d0d5dd); border-inline-start: 3px solid var(--dash-action, #b42332); border-radius: .5rem; padding: .75rem; }
.site-health .health-status-grid dt { margin-bottom: .25rem; }
.site-health .health-status-grid dd { margin-bottom: 0; font-size: .875rem; }
.site-health .health-next:focus-visible,
.site-health .health-manual-next:focus-visible,
.site-health .health-manual-summary:focus-visible { outline: 3px solid var(--health-focus, var(--dash-action, #b42332)); outline-offset: 3px; }

/* Keep this read-only checklist legible without changing other workspace panels. */
@media (prefers-color-scheme: dark) {
:root:not([data-bs-theme]) .site-health.card{
        --bs-border-color: var(--dash-edge, #655c68);
        --bs-card-border-color: var(--bs-border-color);
        --health-focus: var(--dash-action, #ff9ba8);
        color: var(--dash-ink, #f6f3f5);
        background-color: var(--dash-surface, #242227);
    }
:root:not([data-bs-theme]) .site-health :is(.health-next, .health-manual-next){
        color: var(--dash-action, #ff9ba8);
    }
:root:not([data-bs-theme]) .site-health :is(.health-next, .health-manual-next):hover{
        color: var(--dash-action-hover, #ffbdc6);
    }
:root:not([data-bs-theme]) .site-health .badge.text-bg-light{
        background-color: var(--dash-subtle, #302b33) !important;
        color: var(--dash-ink, #f6f3f5) !important; /* Match Bootstrap's text-bg utility priority. */
    }
}

:root[data-bs-theme="dark"] .site-health.card{
        --bs-border-color: var(--dash-edge, #655c68);
        --bs-card-border-color: var(--bs-border-color);
        --health-focus: var(--dash-action, #ff9ba8);
        color: var(--dash-ink, #f6f3f5);
        background-color: var(--dash-surface, #242227);
    }
:root[data-bs-theme="dark"] .site-health :is(.health-next, .health-manual-next){
        color: var(--dash-action, #ff9ba8);
    }
:root[data-bs-theme="dark"] .site-health :is(.health-next, .health-manual-next):hover{
        color: var(--dash-action-hover, #ffbdc6);
    }
:root[data-bs-theme="dark"] .site-health .badge.text-bg-light{
        background-color: var(--dash-subtle, #302b33) !important;
        color: var(--dash-ink, #f6f3f5) !important; /* Match Bootstrap's text-bg utility priority. */
    }

</style>
