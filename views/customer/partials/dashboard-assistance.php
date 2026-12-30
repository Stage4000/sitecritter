<?php
// The dashboard query for assistance contains service statuses, not domain or mailbox counts.
$reviewSites = array_filter($websiteServices, static fn (array $site): bool =>
    \App\Services\DashboardWebsiteFilter::bucket($siteHealth->displayStatus($site)) === 'attention');
// Other service cards already expose their lifecycle status; surface only that
// same read-only evidence here, never mailbox addresses or private hold reasons.
$reviewOtherServices = array_filter($emailServices + $otherServices, static fn (array $service): bool =>
    in_array($siteHealth->displayStatus($service), ['failed', 'provisioning_failed', 'activation_failed', 'on_hold', 'suspended'], true));
$openInvoices = $canOrder ? $invoicesNeedingPayment : 0;
$editableSites = $canOrder ? array_filter($visibleWebsites, static fn (array $site): bool =>
    ($site['status'] ?? '') === 'active' && \App\Services\BuilderEnrollmentPolicy::allows($site)) : [];
// A warning outside the current results must lead to a real target, preserving unrelated billing filters.
$allServicesUrl = '/dashboard' . ($invoiceParams === [] ? '' : '?' . http_build_query($invoiceParams, '', '&', PHP_QUERY_RFC3986));
?>
<style>
    .dashboard-assisted { overflow-wrap: anywhere; }
    .dashboard-assisted :is(.site-dashboard-service-list, .assistance-grid) {
        display: grid;
        gap: 1rem;
        grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr));
    }
    .dashboard-assisted .site-dashboard-service,
    .dashboard-assisted .assistance-grid > * { min-inline-size: 0; }
    .dashboard-assisted .site-dashboard-service { display: flex; flex-direction: column; gap: .75rem; }
    .dashboard-assisted .dashboard-service-controls {
        display: flex;
        flex-wrap: wrap;
        align-items: baseline;
        justify-content: space-between;
        gap: .75rem 1.5rem;
        padding-block-end: 1rem;
        border-block-end: 1px solid var(--dash-edge);
    }
    .dashboard-assisted .dashboard-find-service { flex: 1 1 20rem; min-inline-size: 0; max-inline-size: 32rem; }
    .dashboard-assisted .dashboard-find-service label { font-size: .925rem; font-weight: 650; }
    .dashboard-assisted .dashboard-find-service input { flex: 1 1 10rem; min-inline-size: 0; }
    .dashboard-assisted .site-dashboard-tabs { display: flex; flex-wrap: wrap; gap: .375rem; }
    .dashboard-assisted .site-dashboard-tabs a {
        display: inline-flex;
        align-items: center;
        padding: .3rem .75rem;
        border: 1px solid var(--dash-edge);
        border-radius: .6rem;
        text-decoration: none;
        font-size: .925rem;
    }
    .dashboard-assisted .site-dashboard-tabs a[aria-current] {
        background: var(--dash-next);
        color: var(--dash-action);
        border-color: currentColor;
        font-weight: 700;
    }
    .dashboard-assisted .site-dashboard-tabs a:hover { text-decoration: underline; }
    .dashboard-assisted :is(.site-dashboard-tabs a,.dashboard-find-service :is(input, button, a)) { min-block-size: 44px; }
    .dashboard-assisted .site-dashboard-links { margin: 0; }
    .dashboard-assisted .site-dashboard-service-actions { display: flex; flex-wrap: wrap; gap: .5rem; }
    .dashboard-assisted .site-dashboard-service-actions .btn { white-space: normal; }
    .dashboard-assisted :is(.site-dashboard-links a,.site-dashboard-service-actions a,.assistance-grid a) {
        display: inline-flex;
        align-items: center;
        min-block-size: 44px;
        max-inline-size: 100%;
    }
    .dashboard-assisted :is(.assistance-grid a, .site-dashboard-more summary) { color: var(--dash-action); font-weight: 650; }
    .dashboard-assisted :is(a, summary):focus-visible { outline: 3px solid var(--dash-action); outline-offset: 3px; }
    .dashboard-assisted .assist-summary {
        padding: clamp(.9rem, 2.5vw, 1.6rem);
        margin-block-end: 1.5rem;
        background: linear-gradient(110deg, var(--dash-next), var(--dash-surface) 80%);
        border: 1px solid var(--dash-edge);
        border-radius: 1.1rem;
    }
    .assist-summary h2 { font-size: clamp(1.25rem, 2.5vw, 1.65rem); letter-spacing: -.035em; font-weight: 720; }
    .assist-summary p, .dashboard-assisted .assist-step { color: var(--dash-muted); margin: 0; max-inline-size: 65ch; }
    .assist-summary nav { display: flex; flex-wrap: wrap; gap: .4rem; margin-block: .85rem .15rem; }
    .assist-summary nav a {
        display: inline-flex;
        align-items: center;
        min-block-size: 44px;
        max-inline-size: 100%;
        padding: .4rem .8rem;
        border: 1px solid var(--dash-edge);
        border-radius: .65rem;
        background: var(--dash-surface);
        color: var(--dash-ink);
        font-size: .925rem;
        font-weight: 600;
        text-decoration: none;
    }
    .assist-summary nav a:is(:focus-visible, :hover) { border-color: var(--dash-action); color: var(--dash-action); }
    .assist-summary .assistance-grid { margin-block-start: .9rem; }
    .assist-summary .assist-jobs {
        background: var(--dash-surface);
        padding: .85rem 1rem;
        border: 1px solid var(--dash-edge);
        border-radius: .85rem;
    }
    .assist-jobs h3 { display: flex; align-items: center; gap: .5rem; font-size: 1rem; margin: 0 0 .35rem; }
    .assist-jobs h3 svg { color: var(--dash-action); flex-shrink: 0; }
    .assist-jobs h3 .assist-count { margin-inline-start: auto; font-size: .8rem; color: var(--dash-muted); font-weight: 650; }
    .assist-jobs ul { list-style: none; padding: 0; margin: 0; }
    .assist-jobs li + li, .assist-jobs details { border-block-start: 1px solid var(--dash-edge); }
    .assist-jobs a { width: 100%; flex-wrap: wrap; gap: .15rem .75rem; justify-content: space-between; }
    .assist-jobs a span { color: var(--dash-muted); font-weight: 500; font-size: .875rem; }
    .assist-summary a { text-underline-offset: .18rem; }
    .assist-summary aside { margin-block: .65rem .25rem; }
    .assist-summary summary { min-block-size: 44px; padding-block: .65rem; cursor: pointer; font-weight: 600; }
    .assist-summary aside p { max-inline-size: 85ch; font-size: .925rem; }
    .dashboard-assisted .assist-step { font-size: .925rem; }
    .dashboard-assisted .site-dashboard-service-actions { margin-block-start: auto; }
</style>
<section class="assist-summary" aria-labelledby="assistance-title">
    <?php if (!$canOrder): ?>
        <h2 id="assistance-title">Read-only service review</h2>
        <p>Review plans and service status. Drafts, billing and settings are private.</p>
    <?php elseif (!$services): ?>
        <h2 id="assistance-title">No services on this account</h2>
        <p>Check the selected customer before reviewing available plans. Creating an account alone does not start hosting.</p>
    <?php else: ?>
        <h2 id="assistance-title">Customer workspace</h2>
        <p>Changes affect the customer’s account and are recorded under your admin login.</p>
    <?php endif; ?>
    <nav aria-label="Customer workspace shortcuts">
        <a href="#services">Services (<?= count($services) ?>)</a>
        <?php if ($canOrder): ?>
            <?php if ($websiteServices): ?>
                <a href="#websites">Websites (<?= count($websiteServices) ?>)</a>
                <a href="#domains">Domains &amp; HTTPS</a>
            <?php endif; ?>
            <?php if ($emailServices): ?><a href="#email">Email (<?= count($emailServices) ?>)</a><?php endif; ?>
            <a href="#invoices">Invoices (<?= count($invoices) ?>)</a>
        <?php endif; ?>
    </nav>
    <?php if ($reviewSites || $openInvoices || $reviewOtherServices || $editableSites): ?>
        <div class="assistance-grid">
            <?php if ($reviewSites || $openInvoices): ?>
                <section class="assist-jobs" aria-labelledby="assistance-attention">
                    <h3 id="assistance-attention">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v6m0 3v.3"/></svg>
                        Needs attention
                    </h3>
                    <ul role="list">
                        <?php if ($openInvoices): ?>
                            <li>
                                <a href="/dashboard?<?= e(http_build_query($serviceParams + ['invoice_status' => 'needs_payment'], '', '&', PHP_QUERY_RFC3986)) ?>#invoices">
                                    Review <?= $openInvoices ?> open <?= $openInvoices === 1 ? 'invoice' : 'invoices' ?>
                                </a>
                            </li>
                        <?php endif; ?>
                        <?php foreach (array_slice($reviewSites, 0, $canOrder ? 2 : null, true) as $reviewKey => $reviewSite): ?>
                            <li>
                                <a href="<?= isset($visibleWebsites[$reviewKey]) ? '' : e($allServicesUrl) ?>#dashboard-service-<?= (int) $reviewSite['id'] ?>">
                                    <bdi><?= e($reviewSite['name'] ?? $reviewSite['product_name']) ?></bdi>
                                    <span><?= e(ucfirst(str_replace('_', ' ', $siteHealth->displayStatus($reviewSite)))) ?></span>
                                </a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if ($canOrder && count($reviewSites) > 2): ?>
                        <a href="<?= e($websiteFilterUrl('attention', false)) ?>">Review all <?= count($reviewSites) ?> flagged websites</a>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
            <?php if ($reviewOtherServices): ?>
                <section class="assist-jobs" aria-labelledby="assistance-other-attention">
                    <h3 id="assistance-other-attention">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="4" y="4" width="16" height="16" rx="3"/><path d="M8 9h8m-8 5h5"/></svg>
                        Other services needing review
                        <span class="assist-count" aria-label="<?= count($reviewOtherServices) ?> services"><?= count($reviewOtherServices) ?></span>
                    </h3>
                    <?php foreach ([array_slice($reviewOtherServices, 0, 3), array_slice($reviewOtherServices, 3)] as $groupNumber => $reviewGroup): ?>
                        <?php if (!$reviewGroup) { continue; } ?>
                        <?php if ($groupNumber === 1): ?>
                            <details>
                                <summary>View <?= count($reviewGroup) ?> more <?= count($reviewGroup) === 1 ? 'service' : 'services' ?></summary>
                        <?php endif; ?>
                        <ul role="list">
                            <?php foreach ($reviewGroup as $reviewService): ?>
                                <li>
                                    <a href="<?= $matchesService($reviewService) ? '' : e($allServicesUrl) ?>#dashboard-service-<?= (int) $reviewService['id'] ?>">
                                        <bdi><?= e($reviewService['name'] ?? $reviewService['product_name']) ?></bdi>
                                        <span><?= e(match ($siteHealth->displayStatus($reviewService)) {
                                            'on_hold' => 'On hold',
                                            'suspended' => 'Access paused',
                                            default => 'Needs attention',
                                        }) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($groupNumber === 1): ?></details><?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
            <?php if ($editableSites): ?>
                <section class="assist-jobs" aria-labelledby="assistance-builder">
                    <h3 id="assistance-builder">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M10 10v10"/></svg>
                        Continue in Builder
                    </h3>
                    <?php foreach ([array_slice($editableSites, 0, 2), array_slice($editableSites, 2)] as $groupNumber => $sites): ?>
                        <?php if (!$sites) { continue; } ?>
                        <?php if ($groupNumber === 1): ?>
                            <details>
                                <summary>View <?= count($editableSites) - 2 ?> more <?= count($editableSites) === 3 ? 'site' : 'sites' ?></summary>
                        <?php endif; ?>
                        <ul role="list">
                            <?php foreach ($sites as $editableSite): ?>
                                <li>
                                    <a href="/services/<?= (int) $editableSite['id'] ?>/builder#builder-pages">
                                        <bdi><?= e($editableSite['name'] ?? $editableSite['product_name']) ?></bdi>
                                        <span>Pages · #<?= (int) $editableSite['id'] ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($groupNumber === 1): ?></details><?php endif; ?>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </div>
    <?php endif; ?>
    <?php if ($canOrder): ?>
        <aside aria-label="Direct access">
            <p><strong>Customer sign-in required</strong> for profile and security settings, subscriptions, private messages, media, publishing history and business tools.</p>
        </aside>
    <?php endif; ?>
    <p class="small">Use <strong>End support session</strong> in the menu to return to the customer record.</p>
</section>
