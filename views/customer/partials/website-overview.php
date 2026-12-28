<?php
$serviceNextStep = $onboarding['next_step'] ?? null;
$websiteActive = !$websiteHeld && $service['status'] === 'active';
$selectedVersion = ($builderSelection ?? null) instanceof \App\Services\BuilderLaunchSelection
    && $builderSelection->matches($service) ? $builderSelection : null;
$selectionDifferences = $selectedVersion?->differences() ?? '';
$canOpenConnectionCheck = $websiteActive && $primaryId !== null
    && ($service['connection_workspace_available'] ?? false) === true
    && \App\Services\SiteConnectionService::mayOfferCheck($service);
$websiteEnrolled = in_array($service['website']['builder_enrolled'] ?? null, [1, '1', true], true);
$launchStep = is_array($serviceNextStep) && empty($serviceNextStep['optional']) ? $serviceNextStep : null;

// A connected domain needs a review of its own record, never another attachment.
if ($websiteActive && $primaryId !== null && $launchStep !== null) {
    $stepUrl = $launchStep['action_url'] ?? null;
    if (in_array($stepUrl, [$primaryDomainPath, $siteNavigationBase . '#domains'], true)) {
        if ($stepUrl === $siteNavigationBase . '#domains') {
            $launchStep['description'] = 'Check your registrar’s nameservers and review any saved DNS result for this domain.';
        }
        $launchStep['title'] = 'Finish DNS setup';
        $launchStep['action_url'] = $primaryDomainPath;
    } elseif ($stepUrl === $siteNavigationBase . '#ssl' || ($stepUrl === null && ($launchStep['status'] ?? null) === 'waiting')) {
        // Opening the saved details does not request a certificate.
        $launchStep['action_url'] = $siteNavigationBase . '#ssl';
        $launchStep['action_label'] = 'Review HTTPS details';
    }
}
?>
<div class="site-service-tasks site-launch">
    <section class="card site-launch-panel" id="website" aria-label="Website overview" tabindex="-1">
        <div class="card-body">
            <?php if ($websiteHeld): ?>
                <h2><?= $service['status'] === 'reactivating' ? 'Reactivation is in progress' : 'Website delivery is on hold' ?></h2>
                <p>Wait for the hold to clear before sharing your address or changing website settings.</p>
                <div class="site-launch-links">
                    <a class="btn btn-primary" href="#service-hold">Review the service hold</a>
                    <a href="#backups">Review backup coverage</a>
                </div>
            <?php elseif (!$websiteActive): ?>
                <?php require __DIR__ . '/website-setup-pending.php'; ?>
            <?php elseif (!$websiteEnrolled): ?>
                <?php require __DIR__ . '/custom-website-operations.php'; ?>
            <?php elseif (!$canEdit): ?>
                <?php if (in_array($launchStep['action_url'] ?? null, [$primaryDomainPath, $siteNavigationBase . '#primary-domain', $siteNavigationBase . '#ssl'], true)): ?>
                    <h2><?= e($launchStep['title']) ?></h2>
                    <p><?= e($launchStep['description']) ?></p>
                    <div class="site-launch-links">
                        <a class="btn btn-primary" href="<?= e($launchStep['action_url']) ?>"><?= e($launchStep['action_label']) ?></a>
                    </div>
                <?php else: ?>
                    <h2>Review your website settings</h2>
                <?php endif; ?>
            <?php elseif (isset($serviceNextStep['homepages'])): ?>
                <?php $homepageStep = $serviceNextStep; require __DIR__ . '/first-homepage.php'; ?>
            <?php else: ?>
                <?php
                    $builderUrl = $siteNavigationBase . '/builder';
                    $published = ($service['website']['publish_status'] ?? '') === 'published';
                    $leadAction = $launchStep['action_url'] ?? null;
                    $leadLabel = $launchStep['action_label'] ?? null;
                    if ($launchStep === null && $published && $canOpenConnectionCheck) {
                        $leadAction = $siteNavigationBase . '/connection';
                        $leadLabel = 'Check public access';
                    }
                    $builderFirst = !$leadAction || $leadAction === $builderUrl;
                ?>
                <?php if ($launchStep !== null): ?>
                    <h2><?= e($launchStep['title']) ?></h2>
                    <p><?= e($launchStep['description']) ?></p>
                <?php elseif ($published): ?>
                    <h2><?= $selectedVersion !== null ? 'Release selected in Builder' : 'Published in Builder' ?></h2>
                    <p>A saved publication doesn’t confirm that visitors can reach your website. Check public access before sharing it.</p>
                <?php else: ?>
                    <h2>Review your website in Builder</h2>
                <?php endif; ?>
                <div class="site-launch-links">
                    <?php if (!$builderFirst): ?>
                        <a class="btn btn-primary" href="<?= e($leadAction) ?>"><?= e($leadLabel) ?></a>
                    <?php endif; ?>
                    <a<?= $builderFirst ? ' class="btn btn-primary"' : '' ?>
                       href="<?= e($builderUrl) ?>"><?= $selectedVersion !== null ? 'Open Builder' : 'Manage pages and publish settings' ?></a>
                    <?php if (!empty($siteNavigationGroupLinks['content'])): ?>
                        <a href="#site-content-hub-heading">Manage content</a>
                    <?php endif; ?>
                    <?php if ($selectionDifferences !== ''): ?>
                        <a href="#site-health-drafts" class="site-compare-drafts">Compare pages <span><?= e($selectionDifferences) ?></span></a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($canEdit): ?>
                <details class="site-service-advanced">
                    <?php if ($selectedVersion !== null): ?>
                        <summary>Saved pages <span>· <?= $selectedVersion->selected ?> selected</span></summary>
                    <?php else: ?>
                        <summary>Saved pages and publication <span>· <?= e(ucfirst((string) ($service['website']['publish_status'] ?? 'Unknown'))) ?></span></summary>
                    <?php endif; ?>
                    <?php if (!$websiteActive || isset($serviceNextStep['homepages'])): ?>
                        <div class="site-launch-links">
                            <a href="<?= e($siteNavigationBase) ?>/builder">Manage pages and publish settings</a>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($service['website']['pages'])): ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead><tr><th>Page</th><th>Slug</th><th>Homepage</th><th>Updated</th></tr></thead>
                                <tbody>
                                    <?php foreach ($service['website']['pages'] as $page): ?>
                                        <tr>
                                            <td><?= e($page['title']) ?></td>
                                            <td><code><?= e($page['slug']) ?></code></td>
                                            <td><?= (int) $page['is_homepage'] === 1 ? 'Yes' : 'No' ?></td>
                                            <td><?= e((string) $page['updated_at']) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <p>No saved pages yet.</p>
                    <?php endif; ?>
                    <?php if (!empty($service['website']['site_path'])): ?>
                        <p><strong>Site path:</strong> <code><?= e($service['website']['site_path']) ?></code></p>
                    <?php endif; ?>
                </details>
                <?php if ($websiteActive && !empty($serviceNextStep['optional'])): ?>
                    <details class="site-service-advanced">
                        <summary>Optional · <?= e($serviceNextStep['title']) ?></summary>
                        <p><?= e($serviceNextStep['description']) ?></p>
                        <?php if (!empty($serviceNextStep['action_url']) && !empty($serviceNextStep['action_label'])): ?>
                            <div class="site-launch-links">
                                <a href="<?= e($serviceNextStep['action_url']) ?>"><?= e($serviceNextStep['action_label']) ?></a>
                            </div>
                        <?php endif; ?>
                    </details>
                <?php endif; ?>
            <?php elseif ($websiteEnrolled): ?>
                <p>This website is enrolled in Builder, but Builder editing isn’t available on this plan.</p>
                <div class="site-launch-links">
                    <a href="#site-health">Review the saved publication status</a>
                </div>
            <?php elseif ($websiteActive && !empty($service['builder_enabled']) && is_array($service['website'] ?? null)): ?>
                <details class="site-service-advanced">
                    <summary>Optional: use Builder for an empty website</summary>
                    <p>Only an empty website directory can be enrolled here. Existing website files are not converted automatically. If you already have files or old Builder content, contact support to plan a backed-up migration instead. Enrollment lets Builder manage future published output.</p>
                    <form method="post" action="/services/<?= e((string) $service['id']) ?>/enroll-builder">
                        <?= csrf_input() ?>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="confirm_builder_enrollment" value="1" id="confirm-builder-enrollment" required>
                            <label class="form-check-label" for="confirm-builder-enrollment">I want to enroll this empty website and let the builder manage its published output.</label>
                        </div>
                        <button class="btn btn-outline-primary" type="submit">Enable website builder</button>
                    </form>
                </details>
            <?php endif; ?>
            <?php if ($websiteActive && ($serviceActivity['counts'][''] ?? 0) > 0): ?>
                <div class="site-launch-links">
                    <a href="<?= e($siteNavigationBase) ?>#service-activity">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 10a9 9 0 1 1 2 8M3 4v6h6m3-3v6l3 2"/></svg>
                        View service activity (<?= $serviceActivity['counts'][''] ?>)
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>
