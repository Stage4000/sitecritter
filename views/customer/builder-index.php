<?php
use App\View\BuilderPageVersion;
use App\View\BuilderPageOutline;
use App\View\BuilderSearchListings;

// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/builder-index' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$authUser, $available_google_fonts, $blockingPages, $builderPageQuality, $builderPageRows] = $scope('authUser', 'available_google_fonts', 'blockingPages', 'builderPageQuality', 'builderPageRows');
    [$builder_starter_pages_allowed] = $scope('builder_starter_pages_allowed');
    [$builderPageSearch, $builderPagesUrl, $builderVisiblePages, $builder_content_export_allowed, $builder_project_export_allowed] = $scope('builderPageSearch', 'builderPagesUrl', 'builderVisiblePages', 'builder_content_export_allowed', 'builder_project_export_allowed');
    [$builderChangesOnly, $checkedPublicationHeld, $builderReleaseChoices] = $scope('builderChangesOnly', 'checkedPublicationHeld', 'builderReleaseChoices');
    [$canEdit, $candidateSlug, $caption, $errors, $field] = $scope('canEdit', 'candidateSlug', 'caption', 'errors', 'field');
    [$fontInput, $homepageCandidate, $homepageMarkers, $homepageTarget, $homepageTargets] = $scope('fontInput', 'homepageCandidate', 'homepageMarkers', 'homepageTarget', 'homepageTargets');
    [$id, $isHomepage, $issue, $job, $key] = $scope('id', 'isHomepage', 'issue', 'job', 'key');
    [$kind, $label, $languageCode, $languageInput, $languageLabel] = $scope('kind', 'label', 'languageCode', 'languageInput', 'languageLabel');
    [$link_review, $link_review_input, $matches, $matchesSearch, $message] = $scope('link_review', 'link_review_input', 'matches', 'matchesSearch', 'message');
    [$name, $option, $page, $pageErrorCount, $pageQuality] = $scope('name', 'option', 'page', 'pageErrorCount', 'pageQuality');
    [$pageWarningCount, $quality, $qualitySummary, $reviewErrors, $reviewIssues] = $scope('pageWarningCount', 'quality', 'qualitySummary', 'reviewErrors', 'reviewIssues');
    [$reviewPages, $reviewRedirects, $role, $rule, $savedHomepage] = $scope('reviewPages', 'reviewRedirects', 'role', 'rule', 'savedHomepage');
    [$service, $settingsErrors, $settingsInput, $settingsScope, $settingsSnapshot] = $scope('service', 'settingsErrors', 'settingsInput', 'settingsScope', 'settingsSnapshot');
    [$settings_comparison, $settings_errors, $settings_input, $settings_unsaved, $settings_version] = $scope('settings_comparison', 'settings_errors', 'settings_input', 'settings_unsaved', 'settings_version');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $styleChoices, $submission, $support_widget_enabled] = $scope('siteNavigationLinks', 'siteNavigationSection', 'styleChoices', 'submission', 'support_widget_enabled');
    [$templatePageOptions, $text_style_choices, $token, $totalErrors, $totalWarnings] = $scope('templatePageOptions', 'text_style_choices', 'token', 'totalErrors', 'totalWarnings');
    [$value, $warnings, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('value', 'warnings', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
$directSiteVisit = \App\View\SiteNavigationView::isDirectVisit($authUser ?? null);
$listingOwner = BuilderSearchListings::owner($authUser ?? null, $service, $website);
$builderListings = $listingOwner ? BuilderSearchListings::rows($website) : [];
?><div class="container py-4 site-workspace site-builder-overview">
    <?php
        $checkedPublicationHeld = ($checkedPublicationHeld ?? false) === true;
        $qualitySummary = (array) ($website['quality_summary'] ?? ['errors' => 0, 'warnings' => 0, 'blocking_pages' => 0]);
        $blockingPages = (int) ($qualitySummary['blocking_pages'] ?? 0);
        $totalErrors = (int) ($qualitySummary['errors'] ?? 0);
        $totalWarnings = (int) ($qualitySummary['warnings'] ?? 0);
    ?>
    <link rel="stylesheet" href="/assets/block-studio.css?v=builder-product-1">
    <?php require __DIR__ . '/partials/builder-overview-style.php'; ?>
    <div class="builder-desk">
        <header class="site-module-header site-builder-overview-header">
            <div>
                <p class="site-module-eyebrow"><?= e($service['product_name']) ?></p>
                <h1>Website Builder</h1>
                <p class="site-module-description" data-settings-site-name><?= e($website['name']) ?></p>
            </div>
            <?php if ($website['pages']): ?>
                <button class="btn btn-outline-secondary" type="button" data-browse-pages aria-haspopup="dialog" hidden>
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="2" y="4" width="20" height="14" rx="2" /><path d="M8 21h8M12 18v3M2 8h20" />
                    </svg>
                    Preview pages
                </button>
            <?php else: ?>
                <a class="btn btn-outline-secondary" href="#builder-designs" data-show-designs>Preview designs</a>
            <?php endif; ?>
            <a class="btn btn-primary" href="/services/<?= (int) $service['id'] ?>/builder/pages/create#design">Create page</a>
        </header>
        <?php if (!$website['pages'] && $directSiteVisit): ?>
            <?php require dirname(__DIR__) . '/public/partials/kept-design.php'; ?>
        <?php endif; ?>
        <?php if (!empty($website['pages']) && $directSiteVisit): ?>
            <?php require __DIR__ . '/partials/builder-continue.php'; ?>
        <?php endif; ?>
        <dl class="site-builder-overview-status" aria-label="Saved Builder status">
            <div><dt>Publish status</dt><dd><?php if ($checkedPublicationHeld): ?>Review needed<?php else: ?><span class="<?= e(status_class($website['publish_status'])) ?>"><?= e($website['publish_status']) ?></span><?php endif; ?></dd></div>
            <div><dt>Pages</dt><dd><?= count($website['pages']) ?></dd></div>
            <div><dt><?= ($website['publish_status'] ?? '') === 'unpublished' ? 'Unpublished' : 'Last published' ?></dt><dd><?= e((string) ($website['published_at'] ?: 'Not published yet')) ?></dd></div>
        </dl>
        <?php if ($checkedPublicationHeld): ?>
            <?php require __DIR__ . '/partials/builder-publishing-held.php'; ?>
        <?php endif; ?>
        <nav class="site-builder-overview-tools" aria-label="Builder tools">
            <?php if ($website['pages']): ?><a href="#builder-designs" data-show-designs>One-page designs</a><?php endif; ?>
            <?php if ($website['available_templates']): ?><a href="#builder-starters" data-open-starters>Browse page starters</a><?php endif; ?>
            <?php if ($builderListings): ?><a href="#builder-search-listings" data-open-listings>Search listings</a><?php endif; ?>
            <?php if ($listingOwner): ?>
                <a href="/services/<?= (int) $service['id'] ?>/builder/sections">My sections</a>
            <?php endif; ?>
            <a href="#link-review">Review links</a>
            <?php if ($directSiteVisit): ?>
            <a href="/services/<?= (int) $service['id'] ?>/builder/releases">Redirects and publish review</a>
            <a href="/services/<?= (int) $service['id'] ?>/builder/blog-layout">Blog layout</a>
            <?php endif; ?>
            <a href="#builder-tools" data-open-site-tools>Site tools</a>
            <?php if (isset($recentDraft)): ?>
                <button type="button" data-design-shortcuts aria-expanded="false" aria-controls="builder-site-design" hidden>
                    Site design
                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m6 9 6 6 6-6"/></svg>
                </button>
            <?php endif; ?>
        </nav>
        <?php if (isset($recentDraft)): ?>
            <?php require __DIR__ . '/partials/builder-design-links.php'; ?>
        <?php endif; ?>
    </div>
    <?php
        $canEdit = true;
        $workspaceSection = 'builder';
        require __DIR__ . '/partials/site-navigation.php';
    ?>

    <style>
        .site-builder-overview .builder-review {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: .8rem 1.25rem;
            margin-block-end: 1rem;
            padding: 1rem 1.2rem;
            border: 1px solid var(--dash-edge);
            border-inline-start: .25rem solid var(--dash-action);
            border-radius: .8rem;
            background: var(--dash-surface);
            color: var(--dash-ink);
            overflow-wrap: anywhere;
        }
        .site-builder-overview .builder-review:has([data-review-quality="warnings"]) {
            border-inline-start-color: #cd801c;
        }
        .builder-review > div { flex: 1 1 20rem; min-inline-size: 0; }
        .builder-review h2 { font-weight: 700; }
        .builder-review p { color: var(--dash-muted); }
        .builder-review .btn { min-block-size: 44px; max-inline-size: 100%; white-space: normal; }
        .site-builder-overview .builder-page-choice-link {
            display: flex;
            gap: .45rem;
            min-height: 44px;
            align-items: center;
            justify-content: space-between;
            padding: .45rem .7rem;
            border-radius: .55rem;
            background: var(--dash-subtle);
            text-underline-offset: .2em;
            font-weight: 600;
        }
        .builder-page-choice-link svg { flex-shrink: 0; }
        .builder-page-checks { margin-block: .4rem .7rem; border: 1px solid var(--dash-edge); border-radius: .55rem; }
        .builder-page-checks summary {
            min-block-size: 44px;
            padding: .7rem;
            border-radius: inherit;
            cursor: pointer;
            color: var(--dash-ink);
            background: var(--dash-subtle);
        }
        .builder-page-checks summary:focus-visible { outline-offset: -3px !important; }
        .builder-page-checks > div { padding: .65rem .75rem 0; overflow-wrap: anywhere; }
        @media (max-width: 767.98px) {
            .site-builder-overview .builder-page-row > td {
                display: flex;
                align-items: baseline;
                justify-content: space-between;
                flex-wrap: wrap;
                column-gap: .6rem;
                padding-block: .3rem;
            }
            .site-builder-overview .builder-page-row code { max-inline-size: 100%; }
        }
    </style>
    <?php if ($blockingPages > 0 || $totalWarnings > 0): ?>
        <section class="builder-review" aria-labelledby="builder-review-heading">
            <div>
                <?php if ($blockingPages): ?>
                    <h2 class="h6 mb-1" id="builder-review-heading">Fix <?= $totalErrors ?> <?= $totalErrors === 1 ? 'issue' : 'issues' ?> before publishing</h2>
                    <p class="small mb-0"><?= $blockingPages ?> <?= $blockingPages === 1 ? 'page needs' : 'pages need' ?> changes. Open the page checks to see what to fix.</p>
                <?php else: ?>
                    <h2 class="h6 mb-1" id="builder-review-heading">Review <?= $totalWarnings ?> <?= $totalWarnings === 1 ? 'warning' : 'warnings' ?></h2>
                    <p class="small mb-0">These suggestions won’t block publishing. Preview the affected drafts on mobile and desktop.</p>
                <?php endif; ?>
            </div>
            <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center"
               data-review-quality="<?= $blockingPages ? 'blocked' : 'warnings' ?>"
               href="/services/<?= (int) $service['id'] ?>/builder?page_quality=<?= $blockingPages ? 'blocked' : 'warnings' ?>#builder-pages-heading"><?= $blockingPages ? 'Show blocked pages' : 'Show pages with warnings' ?></a>
        </section>
    <?php elseif ($website['pages'] !== []): ?>
        <p class="builder-review-clear">Draft checks passed. Preview your pages before publishing.</p>
    <?php endif; ?>

    <?php require __DIR__ . '/partials/builder-site-examples.php'; ?>
    <section class="card table-card mb-4" id="builder-pages" aria-labelledby="builder-pages-heading" tabindex="-1">
        <div class="card-body">
            <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
                <h2 class="h5 mb-0" id="builder-pages-heading" tabindex="-1">Pages</h2>
                <?php if ($website['pages'] !== [] && !$checkedPublicationHeld): ?><div class="d-flex gap-2">
                    <?php if (!empty($website['checked_release_binding'])): ?>
                    <?php if ($directSiteVisit): ?>
                    <a class="btn btn-primary btn-sm" href="/services/<?= e((string) $service['id']) ?>/builder/releases"><?= !empty($website['checked_preview_unavailable']) ? 'Check publishing' : 'Publish reviewed release' ?></a>
                    <?php else: ?><span class="small">The customer can review and publish a release when signed in directly.</span><?php endif; ?>
                    <?php else: ?>
                    <form method="post" action="/services/<?= e((string) $service['id']) ?>/builder/publish" class="m-0">
                        <?= csrf_input() ?>
                        <button class="btn btn-primary btn-sm" type="submit">Publish website</button>
                    </form>
                    <?php endif; ?>
                </div><?php endif; ?>
            </div>
            <?php if (!$website['pages']): ?>
                <div class="builder-empty-start" data-builder-empty-pages>
                    <img class="builder-welcome-scene" src="/assets/scenes/sitecritter-builder-red-v2-512.webp" width="512" height="341" alt="" decoding="async">
                    <p class="fw-semibold mb-1">Start with a homepage</p>
                    <p class="text-muted mb-2">Start from scratch or customize one of the designs below. Your homepage starts as a draft. Saving does not change the live site.</p>
                    <div class="builder-first-actions">
                        <?php if (\App\Services\PlatformSuperAdmin::isDirectSession() && !empty($authUser['id'])
                            && ($service['status'] ?? null) === 'active' && !isset($service['parent_hold_service_id'])): ?>
                            <?php require __DIR__ . '/partials/builder-homepage-guide.php'; ?>
                        <?php endif; ?>
                        <a class="btn btn-primary" data-start-blank href="/services/<?= e((string) $service['id']) ?>/builder/pages/create#design">Create your first page</a>
                        <a class="btn btn-outline-secondary" href="#builder-designs" data-show-designs>View one-page designs</a>
                    </div>
                    <div class="builder-first-options">
                        <?php if ($website['available_templates']): ?>
                            <a href="#builder-starters" data-open-starters>Choose a starter design</a>
                        <?php endif; ?>
                        <?php if ($directSiteVisit): ?>
                        <a href="/services/<?= (int) $service['id'] ?>/builder/project-preview">Preview a SiteCritter project</a>
                        <?php endif; ?>
                    </div>
                    <details class="border rounded bg-body text-body px-3 mt-2">
                        <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Help: plan your homepage</summary>
                        <div class="d-flex flex-column flex-sm-row align-items-start gap-2 mt-2">
                            <img class="flex-shrink-0" src="/assets/sitecritter-guide-mascot.webp" width="48" height="48" alt="" loading="lazy" decoding="async">
                            <ol class="mb-3 ps-3">
                                <li>Give the page a recognizable title, such as your business name.</li>
                                <li>Select <strong>Set as homepage</strong> so this is the page visitors will see first after publishing.</li>
                                <li>Use the saved draft preview to check the page before deciding to publish.</li>
                            </ol>
                        </div>
                    </details>
                </div>
            <?php else: ?>
            <?php
            // Describe the exact saved pages; the POST rechecks this scope and both revisions under locks.
            $savedHomepage = null;
            $homepageMarkers = 0;
            $homepageTargets = [];
            foreach ($website['pages'] as $homepageCandidate) {
                $candidateSlug = (string) ($homepageCandidate['slug'] ?? '');
                $isHomepage = (int) ($homepageCandidate['is_homepage'] ?? 0) === 1;
                if ($isHomepage || $candidateSlug === '/') { ++$homepageMarkers; }
                if ($isHomepage && $candidateSlug === '/' && (int) ($homepageCandidate['current_revision_id'] ?? 0) > 0) {
                    $savedHomepage = $homepageCandidate;
                } elseif (!$isHomepage && $candidateSlug !== '/' && (int) ($homepageCandidate['current_revision_id'] ?? 0) > 0) {
                    $homepageTargets[] = $homepageCandidate;
                }
            }
            ?>
            <?php
            $builderChangesOnly = $builderChangesOnly ?? false;
            $builderPageSearch = $builderPageSearch ?? '';
            $builderPageQuality = $builderPageQuality ?? '';
            $builderPagesUrl = '/services/' . (int) $service['id'] . '/builder#builder-pages-heading';
            $builderVisiblePages = 0;
            $builderPageRows = [];
            $outlineCounts = [];
            foreach ($website['pages'] as $page) {
                $pageQuality = (array) ($page['quality_report'] ?? ['errors'=>[], 'warnings'=>[]]);
                $errors = count((array) ($pageQuality['errors'] ?? []));
                $warnings = count((array) ($pageQuality['warnings'] ?? []));
                $quality = $errors > 0 ? 'blocked' : ($warnings > 0 ? 'warnings' : 'ready');
                $matchesSearch = $builderPageSearch === '' || mb_stripos((string) $page['title'], $builderPageSearch, 0, 'UTF-8') !== false
                    || mb_stripos((string) $page['slug'], $builderPageSearch, 0, 'UTF-8') !== false;
                $pageVersion = BuilderPageVersion::fromPage($page);
                $matches = $matchesSearch && ($builderPageQuality === '' || $builderPageQuality === $quality)
                    && (!$builderChangesOnly || $pageVersion->hasUnpublishedChanges());
                $builderVisiblePages += (int) $matches;
                $outline = BuilderPageOutline::fromPage($page);
                foreach ($outline->filters() as $feature) {
                    $outlineCounts[$feature] = ($outlineCounts[$feature] ?? 0) + 1;
                }
                $builderPageRows[] = [$page, $errors, $warnings, $quality, $pageVersion, $matches, $outline];
            }
            ?>
            <?php
            $hasPageChoices = $directSiteVisit && ($builderReleaseChoices ?? null) instanceof \App\View\BuilderReleaseChoices;
            if ($hasPageChoices):
                $exclusions = $builderReleaseChoices->excluded;
                $choicesUrl = '/services/' . (int) $service['id'] . '/builder/releases?choose_pages=1';
            ?>
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 rounded-3 border px-3 py-2 mb-3" data-page-plan>
                    <div class="small text-break">
                        <strong class="d-block">Next release</strong>
                        <?php if ($exclusions === null): ?>
                            The saved page choices could not be verified.
                        <?php else: ?>
                            <?= count($exclusions) === 0 ? 'No pages left out.' : count($exclusions) . (count($exclusions) === 1 ? ' page left out.' : ' pages left out.') ?>
                            <?php if ($homepageMarkers === 1 && $savedHomepage !== null && isset($exclusions[(int) $savedHomepage['id']])): ?>
                                <strong>The saved homepage is left out.</strong>
                                <a href="<?= e($choicesUrl) ?>#release-choice-page-<?= (int) $savedHomepage['id'] ?>">Review the homepage before publishing</a>
                            <?php else: ?>
                                Hiding a page from the menu does not make it private.
                            <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <a class="btn btn-sm btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($choicesUrl) ?>#release-page-choices">Choose pages</a>
                </div>
            <?php endif; ?>
            <form id="builder-page-filters" class="mb-3" method="get" action="<?= e($builderPagesUrl) ?>"
                  role="search" aria-label="Filter saved Builder pages">
            <div class="builder-filter-fields">
                    <div>
                        <label for="builder-page-filter" class="form-label small mb-1">Find by title or slug</label>
                        <input id="builder-page-filter" class="form-control form-control-sm" type="search" name="page_search" maxlength="120"
                               value="<?= e($builderPageSearch) ?>" style="min-height:44px">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="builder-page-refine" hidden
                            aria-expanded="false" aria-controls="builder-page-quality-field builder-page-feature-field builder-page-changes-field">
                        <svg width="16" height="16" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                            <path d="M1 5h3m4 0h7M1 11h7m4 0h3"/><circle cx="6" cy="5" r="2"/><circle cx="10" cy="11" r="2"/>
                        </svg>
                        Filters<span></span>
                    </button>
                    <div id="builder-page-quality-field">
                        <label for="builder-page-quality" class="form-label small mb-1">Draft quality</label>
                        <select id="builder-page-quality" class="form-select form-select-sm" name="page_quality" style="min-height:44px">
                            <option value="">All quality states</option>
                            <option value="blocked"<?= $builderPageQuality === 'blocked' ? ' selected' : '' ?>>Blocked</option>
                            <option value="warnings"<?= $builderPageQuality === 'warnings' ? ' selected' : '' ?>>Warnings</option>
                            <option value="ready"<?= $builderPageQuality === 'ready' ? ' selected' : '' ?>>Ready</option>
                        </select>
                    </div>
                    <div id="builder-page-feature-field" hidden data-outline-control>
                        <label for="builder-page-feature" class="form-label small mb-1">Pages with</label>
                        <select id="builder-page-feature" class="form-select form-select-sm">
                            <option value="">All drafts</option>
                            <?php if ($hasPageChoices && !empty($exclusions)): ?>
                                <option value="excluded">Left out of next release (<?= count($exclusions) ?>)</option>
                            <?php endif; ?>
                            <?php foreach (BuilderPageOutline::FILTERS as $feature => $featureLabel): ?>
                                <?php if (isset($outlineCounts[$feature])): ?>
                                    <option value="<?= e($feature) ?>"><?= e($featureLabel) ?> (<?= $outlineCounts[$feature] ?>)</option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <label class="builder-changes-filter" id="builder-page-changes-field" for="builder-changes-only">
                        <input class="form-check-input" type="checkbox" id="builder-changes-only" name="page_changes" value="1"<?= $builderChangesOnly ? ' checked' : '' ?>>
                        <span>Unpublished changes</span>
                    </label>
                </div>
                <div class="builder-filter-actions">
                    <button type="submit" class="btn btn-sm btn-outline-primary" style="min-height:44px">Apply page filters</button>
                    <div class="page-view-switch" role="group" aria-label="Page layout" hidden>
                        <button type="button" data-page-layout="cards" aria-pressed="true">
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" fill="currentColor">
                                <path d="M1 1h6v6H1zM9 1h6v6H9zM1 9h6v6H1zM9 9h6v6H9z"/>
                            </svg>
                            Cards
                        </button>
                        <button type="button" data-page-layout="previews" aria-pressed="false" hidden>
                            <svg width="17" height="17" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                                <rect x="1.5" y="3" width="17" height="14" rx="2"/><path d="m2 14 5-5 4 4 3-3 4 4"/><circle cx="13.5" cy="7" r="1"/>
                            </svg>
                            Previews
                        </button>
                        <button type="button" data-page-layout="list" aria-pressed="false">
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" stroke="currentColor" stroke-width="2">
                                <path d="M1 3h14M1 8h14M1 13h14"/>
                            </svg>
                            List
                        </button>
                    </div>
                    <select id="builder-page-order" aria-label="Sort pages" class="form-select form-select-sm" hidden>
                        <option value="">Default order</option>
                        <option value="recent">Recently updated</option>
                        <option value="title">Title A–Z</option>
                        <option value="changes">Unpublished first</option>
                    </select>
                    <button id="builder-page-filters-clear" type="button" class="btn btn-sm btn-outline-secondary" style="min-height:44px" hidden disabled>Clear filters</button>
                    <?php if ($builderPageSearch !== '' || $builderPageQuality !== '' || $builderChangesOnly): ?>
                        <noscript><a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px" href="<?= e($builderPagesUrl) ?>">Clear filters</a></noscript>
                    <?php endif; ?>
                    <p class="small text-muted mb-0" id="builder-page-filter-state" role="status"><?= $builderVisiblePages === 0 ? 'No pages match these filters.'
                        : $builderVisiblePages . ' of ' . count($builderPageRows) . (count($builderPageRows) === 1 ? ' page' : ' pages') ?></p>
                </div>
            </form>
            <?php require __DIR__ . '/partials/builder-page-map.php'; ?>
            <?php require __DIR__ . '/partials/builder-page-previews.php'; ?>
            <div class="table-responsive">
                <table class="table align-middle mb-0 builder-page-table" role="table" aria-labelledby="builder-pages-heading">
                    <thead role="rowgroup"><tr role="row"><th id="builder-page-column-title" scope="col" role="columnheader">Page</th><th id="builder-page-column-slug" scope="col" role="columnheader">Slug</th><th id="builder-page-column-homepage" scope="col" role="columnheader">Homepage</th><th id="builder-page-column-published" scope="col" role="columnheader">Version</th><th id="builder-page-column-quality" scope="col" role="columnheader">Quality</th><th id="builder-page-column-updated" scope="col" role="columnheader">Updated</th></tr></thead>
                    <tbody role="rowgroup">
                        <?php foreach ($builderPageRows as [$page, $pageErrorCount, $pageWarningCount, $quality, $pageVersion, $matches, $outline]):
                            $draftRevision = BuilderPageVersion::revision($page['current_revision_id'] ?? null);
                        ?>
                            <tr role="row" class="builder-page-row" data-page-quality="<?= e($quality) ?>"
                                data-page-updated="<?= e((string) $page['updated_at']) ?>"
                            <?php if ($outline->readable && !$outline->members && $outline->sections !== [] && $draftRevision !== null): ?>
                            data-page-cover="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>/preview?embedded=1&amp;reviewed_revision=<?= $draftRevision ?>"
                            <?php endif; ?>
                            data-page-features="<?= e(implode(' ', $outline->filters())) ?><?= $hasPageChoices && isset($exclusions[(int) $page['id']]) ? ' excluded' : '' ?>"
                                data-page-changes="<?= $pageVersion->hasUnpublishedChanges() ? '1' : '0' ?>"<?= $matches ? '' : ' hidden' ?>>
                                <th id="builder-page-title-<?= (int) $page['id'] ?>" scope="row" role="rowheader" class="fw-normal">
                                    <?php if ($outline->canPreview() && $outline->sections !== []): ?>
                                        <div class="page-map" aria-hidden="true">
                                            <?php foreach (array_slice($outline->sections, 0, 4) as $sectionType): ?>
                                                <svg viewBox="0 0 40 28" width="40" height="28" focusable="false">
                                                    <use href="#map-<?= e($sectionType) ?>"/>
                                                </svg>
                                            <?php endforeach; ?>
                                            <?php if (count($outline->sections) > 4): ?>
                                                <span>+<?= count($outline->sections) - 4 ?></span>
                                            <?php endif; ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="builder-row-name">
                                        <?php if ($draftRevision !== null): ?>
                                            <button type="button" class="builder-quick-view" data-preview-revision="<?= $draftRevision ?>" hidden
                                                    aria-label="Quick preview of <?= e($page['title']) ?>" aria-haspopup="dialog" title="Quick preview">
                                                <svg width="22" height="22" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7">
                                                    <path d="M2 12c3-5 6-7 10-7s7 2 10 7c-3 5-6 7-10 7S5 17 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                                </svg>
                                            </button>
                                        <?php endif; ?>
                                        <span data-page-title class="d-block fw-semibold text-break"><?= e($page['title']) ?></span>
                                    </div>
                                    <div class="page-outline-info">
                                        <?php if ($outline->members): ?>
                                            <strong><svg viewBox="0 0 40 28" width="22" height="18" aria-hidden="true"><use href="#map-lock"/></svg> Members only</strong>
                                            <span>Copying is off for protected pages.</span>
                                        <?php elseif (!$outline->readable): ?>
                                            <strong>Outline unavailable</strong>
                                            <span>Check the saved revision before publishing.</span>
                                        <?php else: ?>
                                            <?php if ($outline->unlisted): ?><strong>Hidden from menu</strong><?php endif; ?>
                                            <?php if ($outline->held > 0): ?><strong><?= $outline->held ?> draft-only <?= $outline->held === 1 ? 'block' : 'blocks' ?></strong><?php endif; ?>
                                            <span class="page-structure">
                                                <?php if ($outline->sections !== []): ?>
                                                    <span class="visually-hidden">Draft outline</span>
                                                    <?= e(implode(' · ', array_map(static fn (string $type): string => BuilderPageOutline::SECTIONS[$type], array_slice($outline->sections, 0, 4)))) ?>
                                                    <?php if (count($outline->sections) > 4): ?>+<?= count($outline->sections) - 4 ?> more<?php endif; ?>
                                                <?php else: ?>
                                                    No visible sections
                                                <?php endif; ?>
                                            </span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($hasPageChoices && $exclusions !== null && (isset($exclusions[(int) $page['id']]) || $outline->unlisted)): ?>
                                        <a class="small text-break builder-page-choice-link"
                                           href="<?= e($choicesUrl) ?>#release-choice-page-<?= (int) $page['id'] ?>">
                                            <?= isset($exclusions[(int) $page['id']]) ? 'Left out of the next release' : 'Still in the release draft' ?>
                                            <span class="visually-hidden"> — Review <?= e($page['title']) ?></span>
                                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 16 16" fill="none">
                                                <path d="M2 8h12m-5-5 5 5-5 5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                                            </svg>
                                        </a>
                                    <?php endif; ?>
                                    <?php if ($pageErrorCount || $pageWarningCount): ?>
                                        <details class="builder-page-checks small text-break">
                                            <summary class="fw-semibold">Page checks<span class="visually-hidden"> for <?= e($page['title']) ?></span></summary>
                                            <?php foreach (['errors' => 'Required fixes', 'warnings' => 'Suggestions'] as $kind => $label): ?>
                                                <?php if (empty($page['quality_report'][$kind])) { continue; } ?>
                                                <div>
                                                    <strong><?= e($label) ?></strong>
                                                    <ul class="mb-2 ps-3">
                                                        <?php foreach ($page['quality_report'][$kind] as $message): ?>
                                                            <li><?= e((string) $message) ?></li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                </div>
                                            <?php endforeach; ?>
                                        </details>
                                    <?php endif; ?>
                                    <div class="builder-row-actions">
                                        <a data-edit-page class="btn btn-sm btn-outline-primary d-inline-flex align-items-center" style="min-height:44px" href="/services/<?= e((string) $service['id']) ?>/builder/pages/<?= e((string) $page['id']) ?>" aria-label="Edit page <?= e($page['title']) ?>">Edit</a>
                                        <a data-preview-page class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center text-start" style="min-height:44px"
                                           href="/services/<?= (int) $service['id'] ?>/builder/pages/<?= (int) $page['id'] ?>/preview" target="_blank" rel="noopener noreferrer"
                                           aria-label="Preview saved draft: <?= e($page['title']) ?> (new tab)">Preview saved draft</a>
                                        <?php if ($outline->canCopy()): ?>
                                            <a class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                                               href="/services/<?= (int) $service['id'] ?>/builder/pages/create?copy_page_id=<?= (int) $page['id'] ?>&amp;copy_revision=<?= (int) $page['current_revision_id'] ?>#builder-copy"
                                               aria-label="Copy saved draft: <?= e($page['title']) ?>">Copy draft</a>
                                        <?php elseif ($outline->privatePictures): ?>
                                            <span class="small text-body-secondary">Private project pictures stay on this page. Copy is unavailable.</span>
                                        <?php endif; ?>
                                    </div>
                                </th>
                                <td data-page-slug role="cell" headers="builder-page-column-slug builder-page-title-<?= (int) $page['id'] ?>">
                                    <span class="builder-page-field-label" aria-hidden="true">Slug</span>
                                    <?php if ((int) $page['is_homepage'] === 1): ?>
                                        <strong class="page-home-label" aria-hidden="true">
                                            <svg width="15" height="15" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                                <path d="m2 9 8-7 8 7v9h-6v-6H8v6H2Z"/>
                                            </svg>
                                            Homepage
                                        </strong>
                                    <?php endif; ?>
                                    <code><?= e($page['slug']) ?></code>
                                </td>
                                <td data-page-home role="cell" headers="builder-page-column-homepage builder-page-title-<?= (int) $page['id'] ?>"><span class="builder-page-field-label" aria-hidden="true">Homepage</span><?= (int) $page['is_homepage'] === 1 ? 'Yes' : 'No' ?></td>
                                <td role="cell" headers="builder-page-column-published builder-page-title-<?= (int) $page['id'] ?>"><span class="builder-page-field-label" aria-hidden="true">Version</span><span class="builder-revision"><?= e($pageVersion->value) ?></span></td>
                                <td role="cell" headers="builder-page-column-quality builder-page-title-<?= (int) $page['id'] ?>"><span class="builder-page-field-label" aria-hidden="true">Quality</span>
                                    <?php if ($pageErrorCount > 0): ?>
                                        <span class="badge text-bg-danger">Blocked (<?= e((string) $pageErrorCount) ?>)</span>
                                    <?php elseif ($pageWarningCount > 0): ?>
                                        <span class="badge text-bg-warning">Warnings (<?= e((string) $pageWarningCount) ?>)</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-success">Ready</span>
                                    <?php endif; ?>
                                </td>
                                <td role="cell" headers="builder-page-column-updated builder-page-title-<?= (int) $page['id'] ?>"><span class="builder-page-field-label" aria-hidden="true">Updated</span><?= e((string) $page['updated_at']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($directSiteVisit && $homepageTargets !== []): ?>
                <details class="border rounded bg-body text-body px-3 mb-3" id="builder-homepage-switch">
                    <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Change the saved homepage</summary>
                    <?php if ($homepageMarkers === 1 && $savedHomepage !== null): ?>
                    <p id="builder-homepage-switch-help">The new homepage moves to <strong>/</strong>. Give <strong><?= e($savedHomepage['title']) ?></strong> a different, unused address. This changes saved drafts only.</p>
                    <form method="post" action="/services/<?= (int) $service['id'] ?>/builder/homepage" class="mb-3" aria-describedby="builder-homepage-switch-help builder-homepage-switch-review">
                        <?= csrf_input() ?>
                        <input type="hidden" name="home" value="<?= (int) $savedHomepage['id'] ?>:<?= (int) $savedHomepage['current_revision_id'] ?>">
                        <label class="form-label" for="builder-homepage-target">New homepage</label>
                        <select class="form-select mb-3" id="builder-homepage-target" name="target" required style="min-height:44px">
                            <option value="">Choose a saved page</option>
                            <?php foreach ($homepageTargets as $homepageTarget): ?>
                                <option value="<?= (int) $homepageTarget['id'] ?>:<?= (int) $homepageTarget['current_revision_id'] ?>"><?= e($homepageTarget['title']) ?> (<?= e($homepageTarget['slug']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <label class="form-label" for="builder-former-home-address">New address for the current homepage</label>
                        <input class="form-control mb-3" id="builder-former-home-address" name="old_address" type="text" inputmode="url" autocapitalize="off" spellcheck="false" required maxlength="190" placeholder="/our-story" style="min-height:44px">
                        <p id="builder-homepage-switch-review">The old address of your new homepage may stop working after publishing. No redirect is added automatically. Review links and redirects before publishing.</p>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="builder-homepage-confirm" name="confirm" value="1" required>
                            <label class="form-check-label d-inline-flex align-items-center" for="builder-homepage-confirm" style="min-height:44px">Change both saved page addresses</label>
                        </div>
                        <button class="btn btn-primary" type="submit" style="min-height:44px">Save homepage switch</button>
                    </form>
                    <?php else: ?><p>Builder needs exactly one saved homepage at <strong>/</strong> before switching. Review the page addresses below.</p><?php endif; ?>
                </details>
            <?php endif; ?>
            <?php endif; ?>
            <?php if (!$checkedPublicationHeld && empty($website['checked_release_binding']) && ($website['publish_status'] ?? null) === 'published'): ?>
                <details class="border rounded bg-body text-body px-3 mb-3" id="unpublish-homepage" style="scroll-margin-top:5rem">
                    <summary class="fw-semibold py-2" style="min-height:44px;cursor:pointer">Unpublish Builder homepage</summary>
                    <p id="unpublish-homepage-effect">Visitors to the published homepage will see an unpublished notice. Your saved drafts stay in Builder. This does not confirm that copies of other pages are gone.</p>
                    <form method="post" action="/services/<?= (int) $service['id'] ?>/builder/unpublish" class="mb-3">
                        <?= csrf_input() ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" id="confirm-unpublish-homepage" name="confirm_unpublish" value="1" required aria-describedby="unpublish-homepage-effect">
                            <label class="form-check-label d-inline-flex align-items-center" style="min-height:44px" for="confirm-unpublish-homepage">I want to unpublish the Builder homepage</label>
                        </div>
                        <button class="btn btn-outline-danger d-inline-flex align-items-center" style="min-height:44px" type="submit">Unpublish homepage</button>
                    </form>
                </details>
            <?php endif; ?>

        </div>
    </section>

    <?php require __DIR__ . '/partials/builder-search-listings.php'; ?>
    <?php require __DIR__ . '/partials/builder-page-designs.php'; ?>
    <?php require __DIR__ . '/partials/builder-quick-preview.php'; ?>

    <?php if ($website['available_templates']): ?>
        <?php require __DIR__ . '/partials/builder-starters.php'; ?>
    <?php endif; ?>

    <section class="card table-card mb-4" id="link-review" aria-labelledby="link-review-heading" tabindex="-1">
        <div class="card-body">
            <h2 class="h5 mb-2" id="link-review-heading">Link and redirect review</h2>
            <p>Check links in saved Builder drafts that are available to everyone. You can also see where a proposed redirect would lead. The review skips external links and leaves your drafts and live website as they are.</p>
            <form id="link-review-form" method="post" action="/services/<?= e((string) $service['id']) ?>/builder#link-review-results">
                <?= csrf_input() ?>
                <div class="mb-3">
                    <label class="form-label" for="link-review-redirects">Proposed redirects (optional)</label>
                    <textarea class="form-control" id="link-review-redirects" name="redirects" rows="3" maxlength="8192" spellcheck="false" aria-describedby="link-review-redirect-help"><?= e((string) ($link_review_input ?? '')) ?></textarea>
                    <div class="form-text text-break" id="link-review-redirect-help">Enter up to 20 rules, one per line. For example, <code>/old-page -&gt; /new-page</code>. Leave this blank to check links without a redirect preview.</div>
                </div>
                <button class="btn btn-primary" type="submit" style="min-height:44px">Check links</button>
            </form>

            <?php if (isset($link_review)): ?>
                <?php
                    $reviewErrors = $link_review['errors'];
                    $reviewIssues = $link_review['issues'];
                    $reviewRedirects = $link_review['redirects'];
                    $reviewPages = (int) $link_review['scanned_pages'];
                    $reviewPageRevisions = [];
                    foreach (($website['pages'] ?? []) as $reviewPage) {
                        $reviewPageRevisions[(int) $reviewPage['id']] = (int) ($reviewPage['current_revision_id'] ?? 0);
                    }
                ?>
                <section class="mt-4 pt-3 border-top" aria-labelledby="link-review-results">
                    <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mb-2">
                        <h3 class="h5 fw-semibold mb-0" id="link-review-results" tabindex="-1" style="scroll-margin-top:7rem">Review results</h3>
                        <button class="btn btn-outline-secondary" type="submit" form="link-review-form" style="min-height:44px">Check again</button>
                    </div>
                    <p role="status" class="mb-3">
                        <?= e($reviewPages === 1 ? 'Checked 1 saved page.' : 'Checked ' . $reviewPages . ' saved pages.') ?>
                        <?php if (!$link_review['complete']): ?>
                            These results are partial. Review the items below before relying on them.
                        <?php elseif ($reviewPages > 0 && $reviewErrors === [] && $reviewIssues === []): ?>
                            No broken links found in the pages checked.
                        <?php endif; ?>
                    </p>

                    <?php if ($reviewErrors !== []): ?>
                        <div class="alert alert-warning text-break" id="link-review-errors">
                            <h4 class="h6">Items to review</h4>
                            <ul class="mb-0">
                                <?php foreach ($reviewErrors as $message): ?>
                                    <li><?= e((string) $message) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php if ($directSiteVisit && $link_review['complete'] && $reviewErrors === []
                        && in_array('customer', (array) ($authUser['roles'] ?? []), true)
                        && !array_intersect((array) $authUser['roles'], ['admin', 'support', 'support_agent'])): ?>
                        <?= \App\View\BuilderVisitorPathsView::render($link_review['paths'] ?? null, (int) $service['id'], $reviewPageRevisions) ?>
                    <?php endif; ?>

                    <?php if ($reviewRedirects !== []): ?>
                        <h4 class="h6">Redirect preview</h4>
                        <ul class="list-group mb-3">
                            <?php foreach ($reviewRedirects as $rule): ?>
                                <li class="list-group-item text-break">
                                    <code><?= e((string) $rule['from']) ?></code> to <code><?= e((string) $rule['to']) ?></code>
                                    <?php if ((int) $rule['hops'] > 1): ?>
                                        <div>Final destination <code><?= e((string) $rule['final']) ?></code> after <?= e((string) $rule['hops']) ?> redirects.</div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>

                    <?php if ($reviewIssues !== []): ?>
                        <h4 class="h6 fw-semibold mt-4">Links to fix (<?= count($reviewIssues) ?>)</h4>
                        <?php if ($listingOwner): ?>
                            <p class="small" id="link-review-help">Edit a block in a new tab, save, then check again here. You may find another use of the same address.</p>
                        <?php endif; ?>
                        <ul class="list-group">
                            <?php foreach ($reviewIssues as $issueIndex => $issue):
                                $isStoreAdvisory = in_array($issue['reason'] ?? null, [
                                    \App\Services\BuilderStoreLinkReview::WITHDRAWN, \App\Services\BuilderStoreLinkReview::REMOVED,
                                ], true);
                                $reviewIssuePage = (int) $issue['page_id'];
                                $reviewIssueRevision = $reviewPageRevisions[$reviewIssuePage] ?? 0;
                                $reviewIssueBlock = (int) ($issue['block'] ?? 0);
                                $reviewFragment = ($isStoreAdvisory || $listingOwner)
                                    ? \App\View\BuilderLinkRepair::fragment($reviewIssueRevision, $reviewIssueBlock, $issue['text_link'] ?? null)
                                    : '';
                                $reviewPageUrl = '/services/' . (string) $service['id'] . '/builder/pages/' . $reviewIssuePage;
                                $reviewIssueTitle = (string) $issue['page_title'];
                                $reviewItemId = 'review-link-' . (int) $issueIndex;
                            ?>
                                <li class="list-group-item py-3 text-break">
                                    <?php if ($isStoreAdvisory): ?><p class="mb-2 small text-body-secondary">Store advisory · Does not block publishing.</p><?php endif; ?>
                                    <div class="row g-3">
                                        <div class="col-lg">
                                            <p class="small mb-2">
                                                <span class="visually-hidden">Page</span>
                                                <bdi><?= e($reviewIssueTitle) ?></bdi> <code><?= e((string) $issue['path']) ?></code>
                                            </p>
                                            <p class="d-flex align-items-center flex-wrap gap-2 mb-2" id="<?= e($reviewItemId) ?>">
                                                <span class="visually-hidden">Link text</span>
                                                <strong class="mw-100 text-break"><bdi><?= e((string) $issue['label']) ?></bdi></strong>
                                                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M2 10h15m-6-6 6 6-6 6"/></svg>
                                                <span class="visually-hidden">Destination</span>
                                                <code dir="ltr" class="mw-100 text-break"><?= e((string) $issue['destination']) ?></code>
                                            </p>
                                            <p class="small mb-0"><?= e((string) $issue['reason']) ?> <?= e((string) $issue['repair']) ?></p>
                                        </div>
                                        <div class="review-actions col-lg-auto d-flex flex-wrap flex-lg-column align-items-center gap-2">
                                            <?php if ($reviewFragment !== ''): ?>
                                                <a class="btn btn-outline-primary d-inline-flex align-items-center gap-2" style="min-height:44px"
                                                   target="_blank" rel="noopener noreferrer" aria-describedby="<?= e($reviewItemId) ?><?= $listingOwner ? ' link-review-help' : '' ?>"
                                                   href="<?= e($reviewPageUrl . $reviewFragment) ?>" aria-label="<?= e('Edit block ' . $reviewIssueBlock . ' ' . $reviewIssueTitle) ?>">Edit block <?= e((string) $reviewIssueBlock) ?>
                                                    <svg aria-hidden="true" width="16" height="16" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6v6m0-6-7 7M6 4H3v11h11v-3"/></svg>
                                                </a>
                                            <?php endif; ?>
                                            <a class="btn btn-outline-secondary d-inline-flex align-items-center" style="min-height:44px"
                                               aria-describedby="<?= e($reviewItemId) ?>" href="<?= e($reviewPageUrl) ?>" aria-label="<?= e('Edit page ' . $reviewIssueTitle) ?>">Edit page</a>
                                        </div>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            <?php endif; ?>
        </div>
    </section>

    <details class="builder-tools-panel"<?= !empty($settings_unsaved) || !empty($settings_errors) ? ' open' : '' ?>><summary id="builder-tools">Site tools: settings, media and starters</summary>
        <?php require __DIR__ . '/partials/builder-content-export.php'; ?>
    <p class="text-body-secondary">These tools update saved drafts or site settings. Review publication separately.</p>
    <div class="row g-4">
        <div class="col-lg-5" style="flex:1 1 20rem">
            <div class="card table-card mb-4 builder-site-options">
                <div class="card-body">
                    <h2 class="h5 mb-3">Site settings</h2>
                    <?php $settingsInput = (array) ($settings_input ?? []); $settingsErrors = (array) ($settings_errors ?? []); ?>
                    <?php if ($settingsErrors !== []): ?>
                        <div class="alert alert-danger" role="alert" id="builder-settings-errors">
                            <h3 class="h6">Review your submitted settings</h3>
                            <ul><?php foreach ($settingsErrors as $message): ?><li><?= e((string) $message) ?></li><?php endforeach; ?></ul>
                            <a href="/services/<?= e((string) $service['id']) ?>/builder" target="_blank" rel="noopener noreferrer">Review saved settings in another tab</a>
                        </div>
                    <?php endif; ?>
                    <?php
                        $settingsSnapshot = \App\Services\BuilderSettingsSnapshot::forWebsite($website, (int) $service['id']);
                        $settingsScope = ($authUser['id'] ?? 0) . ':' . ($service['customer_id'] ?? $authUser['customer_id'] ?? 0) . ':' . $settingsSnapshot['identity'];
                    ?>
                    <div id="builder-settings-feedback" class="alert site-notice" hidden></div>
                    <details id="builder-settings-comparison" class="border rounded-3 my-3"<?= isset($settings_comparison) ? ' open' : ' hidden' ?>>
                        <summary class="fw-semibold py-2" style="min-height:44px">Currently saved settings</summary>
                        <p class="small text-body-secondary mt-2">Another tab saved changes. Review before saving again.</p>
                        <dl class="mb-0">
                            <?php foreach (($settings_comparison['values'] ?? []) as $field => $value): ?>
                                <?php if (($settingsInput[$field] ?? null) === $value) continue; ?>
                                <dt class="pt-3 border-top"><?= e(ucfirst(str_replace('_', ' ', $field))) ?></dt>
                                <dd class="text-break" style="white-space:pre-wrap"><?= $value === '' ? 'Empty' : e($value) ?></dd>
                            <?php endforeach; ?>
                        </dl>
                    </details>
                    <form id="builder-site-settings" data-unsaved="<?= !empty($settings_unsaved) ? 'true' : 'false' ?>" data-settings-snapshot="<?= e(json_encode($settingsSnapshot, JSON_THROW_ON_ERROR)) ?>" method="post" action="/services/<?= e((string) $service['id']) ?>/builder/settings">
                        <?= csrf_input() ?>
                        <input type="hidden" name="settings_identity" value="<?= e($settingsScope) ?>">
                        <input type="hidden" name="settings_version" value="<?= e($settings_version ?? $settingsSnapshot['version']) ?>">
                        <div class="mb-3">
                            <label class="form-label" for="settings-website_name">Website name</label>
                            <input class="form-control" type="text" name="website_name" id="settings-website_name" value="<?= e((string) ($settingsInput['website_name'] ?? $website['name'])) ?>" maxlength="255" required <?= isset($settingsErrors['website_name']) ? 'aria-invalid="true" aria-describedby="settings-name-error"' : '' ?>>
                            <?php if (isset($settingsErrors['website_name'])): ?><div class="invalid-feedback d-block" id="settings-name-error"><?= e((string) $settingsErrors['website_name']) ?></div><?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-content_language">Website content language</label>
                            <?php $languageInput = (string) ($settingsInput['content_language'] ?? $settingsSnapshot['values']['content_language']); ?>
                            <select class="form-select" name="content_language" id="settings-content_language" style="min-height:44px" aria-describedby="settings-language-help<?= isset($settingsErrors['content_language']) ? ' settings-language-error' : '' ?>"<?= isset($settingsErrors['content_language']) ? ' aria-invalid="true"' : '' ?>>
                                <?php foreach (\App\Services\BuilderSiteSettings::documentLanguages() as $languageCode => $languageLabel): ?>
                                    <option value="<?= e($languageCode) ?>"<?= $languageCode === $languageInput ? ' selected' : '' ?>><?= e($languageLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" id="settings-language-help">Choose the main language of the text you write on Builder pages so screen readers pronounce it correctly. This does not translate your pages or change the control panel language. Publish separately to update the live site.</div>
                            <?php if (isset($settingsErrors['content_language'])): ?><div class="invalid-feedback d-block" id="settings-language-error"><?= e((string) $settingsErrors['content_language']) ?></div><?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-accent_color">Accent color</label>
                            <input class="form-control form-control-color" type="color" name="accent_color" id="settings-accent_color" aria-describedby="settings-accent-help" value="<?= e((string) ($settingsInput['accent_color'] ?? $settingsSnapshot['values']['accent_color'])) ?>">
                            <div class="form-text" id="settings-accent-help">
                                <?php if (($website['theme']['site_styles']['source'] ?? '') === 'site'): ?>
                                    Site styles use this color across the website. Choose Page accents in the visual editor to use each page’s saved color.
                                <?php else: ?>
                                    Pages can use their own accent. Open Site styles in the visual editor to use one color across the website.
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-font_pair">Page typography</label>
                            <?php $fontInput = (string) ($settingsInput['font_pair'] ?? $settingsSnapshot['values']['font_pair']); ?>
                            <select class="form-select" name="font_pair" id="settings-font_pair" aria-describedby="settings-font-help<?= isset($settingsErrors['font_pair']) ? ' settings-font-error' : '' ?>"<?= isset($settingsErrors['font_pair']) ? ' aria-invalid="true"' : '' ?>>
                                <?php if (!\App\Services\BuilderTypography::valid($fontInput)): ?><option value="" selected disabled>Choose an available style</option><?php endif; ?>
                                <?php foreach (\App\Services\BuilderTypography::choices() as $token => $label): ?>
                                    <option value="<?= e($token) ?>"<?= $fontInput === $token ? ' selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text" id="settings-font-help">Applies to Builder pages. Uses fonts on your device; no font downloads. Save settings, then preview a page. Publishing stays separate. Blog and other modules keep their own typography.</div>
                            <?php if (isset($settingsErrors['font_pair'])): ?><div class="invalid-feedback d-block" id="settings-font-error"><?= e((string) $settingsErrors['font_pair']) ?></div><?php endif; ?>
                        </div>
                        <?php require __DIR__ . '/partials/builder-text-style-settings.php'; ?>
                        <div class="mb-4">
                            <label class="form-label" for="website-footer-text">Footer text (optional)</label>
                            <textarea class="form-control" id="website-footer-text" name="footer_text" rows="3"><?= e((string) ($settingsInput['footer_text'] ?? ($website['theme']['footer_text'] ?? ''))) ?></textarea>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-default_seo_title">Default SEO title</label>
                            <input class="form-control" type="text" name="default_seo_title" id="settings-default_seo_title" value="<?= e((string) ($settingsInput['default_seo_title'] ?? ($website['theme']['default_seo_title'] ?? ''))) ?>" placeholder="Used as a fallback suffix for page titles">
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="settings-default_seo_description">Default SEO description</label>
                            <textarea class="form-control" name="default_seo_description" id="settings-default_seo_description" rows="3" placeholder="Used when a page does not define its own description"><?= e((string) ($settingsInput['default_seo_description'] ?? ($website['theme']['default_seo_description'] ?? ''))) ?></textarea>
                        </div>
                        <h3 class="h6 text-uppercase text-muted mb-3">Business info</h3>
                        <div class="mb-3">
                            <label class="form-label" for="settings-business_name">Business name</label>
                            <input class="form-control" type="text" name="business_name" id="settings-business_name" value="<?= e((string) ($settingsInput['business_name'] ?? (($website['theme']['business_name'] ?: $website['name'])))) ?>" placeholder="Displayed in the published footer">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-business_phone">Phone</label>
                            <input class="form-control" type="text" name="business_phone" id="settings-business_phone" value="<?= e((string) ($settingsInput['business_phone'] ?? ($website['theme']['business_phone'] ?? ''))) ?>" placeholder="(555) 010-0000">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="settings-business_email">Email</label>
                            <input class="form-control" type="email" name="business_email" id="settings-business_email" value="<?= e((string) ($settingsInput['business_email'] ?? ($website['theme']['business_email'] ?? ''))) ?>" placeholder="hello@example.com">
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="settings-business_address">Address</label>
                            <textarea class="form-control" name="business_address" id="settings-business_address" rows="3" placeholder="123 Main Street&#10;Suite 200"><?= e((string) ($settingsInput['business_address'] ?? ($website['theme']['business_address'] ?? ''))) ?></textarea>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="social-links">Social links</label>
                            <textarea id="social-links" class="form-control" name="social_links" rows="4" placeholder="Facebook | https://facebook.com/example&#10;Instagram | https://instagram.com/example" aria-describedby="settings-social-links-help<?= isset($settingsErrors['social_links']) ? ' settings-social-links-error' : '' ?>"<?= isset($settingsErrors['social_links']) ? ' aria-invalid="true"' : '' ?>><?= e((string) ($settingsInput['social_links'] ?? $settingsSnapshot['values']['social_links'])) ?></textarea>
                            <div class="form-text" id="settings-social-links-help">Use one link per line in the format <code>Label | URL</code>. If you only enter a URL, the platform will derive the label.</div>
                            <?php if (isset($settingsErrors['social_links'])): ?><div class="invalid-feedback d-block" id="settings-social-links-error"><?= e((string) $settingsErrors['social_links']) ?></div><?php endif; ?>
                        </div>
                        <p id="builder-settings-status" class="small text-muted" role="status"><?= !empty($settings_unsaved) ? 'Unsaved settings changes. Save before leaving this page.' : 'No unsaved settings changes.' ?></p>
                        <div class="d-grid d-sm-flex flex-wrap gap-2">
                            <button class="btn btn-primary" type="submit" style="min-height:44px">Save settings</button>
                            <a class="btn btn-outline-secondary d-inline-flex align-items-center justify-content-center" style="min-height:44px" href="/services/<?= e((string) $service['id']) ?>/builder" target="_blank" rel="noopener noreferrer">Review saved settings</a>
                        </div>
                    </form>
                    <?php require __DIR__ . '/partials/builder-font-catalog.php'; ?>
                </div>
            </div>

            <?php if ($directSiteVisit && !empty($support_widget_enabled)) { require __DIR__ . '/builder-support-widget.php'; } ?>
            <div class="card table-card" id="builder-media">
                <div class="card-body">
                    <h2 class="h5 mb-3">Media library</h2>
                    <?php if ($directSiteVisit): ?>
                    <p>Upload, preview and find this website’s images in the shared Media workspace. The same images are available in page design and Articles.</p>
                    <a class="btn btn-outline-primary" href="/services/<?= e((string) $service['id']) ?>/media">Open Media</a>
                    <?php else: ?>
                    <p class="mb-0">The customer can manage media, import content and read form messages when signed in directly.</p>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($directSiteVisit): ?>
            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Site import</h2>
                    <?php if ($checkedPublicationHeld): ?>
                        <p>Imports are paused while the <a href="#publishing-setup">publishing setup</a> needs review.</p>
                    <?php elseif (!empty($website['checked_release_binding'])): ?>
                        <p class="mb-3">Imports are unavailable on this site because it uses reviewed releases. To bring in pages from another site, use a separate empty Builder site before it uses reviewed releases. Previous import reports remain below.</p>
                    <?php else: ?>
                    <form method="post" action="/services/<?= e((string) $service['id']) ?>/builder/imports" enctype="multipart/form-data" class="mb-4">
                        <?= csrf_input() ?>
                        <div class="mb-3">
                            <label class="form-label" for="builder-import-file">Upload site export</label>
                            <input class="form-control" id="builder-import-file" type="file" name="import_file" accept=".json,.html,.htm,.zip" required aria-describedby="builder-import-file-help">
                            <div class="form-text" id="builder-import-file-help">
                                <p class="mb-2"><strong>HTML ZIP:</strong> Export the site's HTML with index.html or index.htm at the top level or inside one shared export folder. Use an empty, unpublished Builder site. Page text and nested URLs become drafts; review links and re-create unsupported features before publishing.</p>
                                <p class="mb-2"><strong>Other supported files:</strong> Compatible Builder JSON (alone or in a ZIP) and single HTML files can replace existing Builder drafts.</p>
                                <p class="mb-2"><strong>File limits:</strong> Up to 1 MB for HTML, 4 MB for JSON, or 32 MB for ZIP. A ZIP can contain up to 100 HTML or JSON files, each up to 1 MB and 8 MB combined when unpacked. Smaller server upload limits may apply.</p>
                                <p class="mb-0"><strong>Not accepted here:</strong> Site.pro Backup/Restore archives are not HTML exports. Use an HTML export, or ask support about migration if you only have a backup. Editable .sitecritter project files need a separate importer.</p>
                            </div>
                        </div>
                        <button class="btn btn-outline-primary" type="submit">Queue import</button>
                    </form>
                    <?php endif; ?>
                    <div class="vstack gap-3">
                        <h3 class="h6 mb-0" id="builder-import-history">Import history</h3>
                        <?php if (!$website['import_jobs']): ?>
                            <p class="text-muted mb-0">No imports uploaded yet.</p>
                        <?php endif; ?>
                        <?php foreach ($website['import_jobs'] as $job): ?>
                            <div class="border rounded p-3 bg-body-tertiary">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <div class="fw-semibold"><?= e($job['original_filename']) ?></div>
                                        <div class="small text-muted">Stage <?= e($job['stage']) ?></div>
                                    </div>
                                    <span class="<?= e(status_class($job['status'])) ?>"><?= e($job['status']) ?></span>
                                </div>
                                <div class="small text-muted mb-2">Pages imported: <?= e((string) $job['imported_pages']) ?></div>
                                <?php if (!empty($job['report']['unsupported_or_missing'])): ?>
                                    <div class="small text-muted mb-2">Unsupported: <?= e(implode('; ', $job['report']['unsupported_or_missing'])) ?></div>
                                <?php endif; ?>
                                <?php if ($job['last_error']): ?>
                                    <div class="small text-danger"><?= e($job['last_error']) ?></div>
                                <?php endif; ?>
                                <?php if (!empty($builder_content_export_allowed) && $job['status'] === 'queued'): ?>
                                    <form method="post" action="/services/<?= e((string) $service['id']) ?>/builder/imports/<?= (int) $job['id'] ?>/cancel">
                                        <?= csrf_input() ?>
                                        <button type="submit" class="btn btn-outline-secondary btn-sm" aria-label="Cancel queued import: <?= e((string) $job['original_filename']) ?>">Cancel queued import</button>
                                    </form>
                                <?php elseif ($job['status'] === 'cancelled'): ?>
                                    <p class="small text-muted mb-0">This upload was cancelled before processing. The record stays here for reference.</p>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <div class="card table-card mt-4">
                <div class="card-body">
                    <h2 class="h5 mb-3">Recent inbox messages</h2>
                    <div class="vstack gap-3">
                        <?php if (!$website['recent_submissions']): ?>
                            <p class="text-muted mb-0">Your inbox is empty.</p>
                        <?php endif; ?>
                        <?php foreach ($website['recent_submissions'] as $submission): ?>
                            <a class="border rounded p-3 bg-body-tertiary d-block text-break" href="/services/<?= (int) $service['id'] ?>/forms/<?= (int) $submission['id'] ?>">
                                <strong class="d-block"><?= e($submission['submitted_name']) ?></strong>
                                <span class="small text-muted"><?= e((string) $submission['created_at']) ?> · <?= e($submission['page_title']) ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <div class="col-lg-7" style="flex:1 1 20rem">
            <div class="card table-card mb-4">
                <div class="card-body">
                    <h2 class="h5 mb-2">Start with blocks</h2>
                    <p class="text-muted">Create a page, choose structured blocks, then edit the text, images, and style.</p>
                    <a class="btn btn-primary" href="/services/<?= (int) $service['id'] ?>/builder/pages/create#design">Build a page with blocks</a>
                    <?php if ($website['available_templates']): ?>
                        <a class="btn btn-outline-primary" href="#builder-starters" data-open-starters>Browse page starters</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    </details>
</div>

<script>
    (function () {
        const form = document.getElementById('builder-site-settings');
        const status = document.getElementById('builder-settings-status');
        if (!form) {
            return;
        }
        let dirty = form.dataset.unsaved === 'true';
        let submitting = false;
        const markDirty = () => {
            dirty = true;
            if (status) {
                status.textContent = 'Unsaved settings changes. Save before leaving this page.';
            }
        };
        form.addEventListener('input', markDirty);
        form.addEventListener('change', markDirty);
        form.addEventListener('submit', () => {
            if (form.dataset.inlineActive !== 'true') submitting = true;
        });
        window.addEventListener('pageshow', () => {
            submitting = false;
        });
        window.addEventListener('beforeunload', (event) => {
            if (form.dataset.inlineActive !== 'true' && dirty && !submitting) {
                event.preventDefault();
                event.returnValue = '';
            }
        });
    })();

    (function () {
        const input = document.getElementById('builder-page-filter');
        const controls = document.getElementById('builder-page-filters');
        const changes = document.getElementById('builder-changes-only');
        const quality = document.getElementById('builder-page-quality');
        const feature = document.getElementById('builder-page-feature');
        const preview = document.querySelector('[data-browse-pages]');
        // Preserve ordinary page setup links when the visual workspace is unsupported.
        const visualEditing = window.HTMLDialogElement?.prototype.showModal && window.ResizeObserver
            && window.CSS?.supports('container-type: size');
        if (visualEditing) {
            for (const edit of document.querySelectorAll('[data-edit-page]')) {
                edit.setAttribute('href', edit.getAttribute('href') + '#design');
            }
        }
        const tools = document.querySelector('.builder-tools-panel');
        document.querySelector('[data-open-site-tools]')?.addEventListener('click', () => {
            if (tools) tools.open = true;
        });
        const state = document.getElementById('builder-page-filter-state');
        const clear = document.getElementById('builder-page-filters-clear');
        let rows = Array.from(document.querySelectorAll('.builder-page-row'));

        if (!input || !controls || !changes || !quality || !feature || !state || !clear || rows.length === 0) {
            return;
        }

        const refine = document.getElementById('builder-page-refine');
        refine.hidden = false;
        refine.setAttribute('aria-expanded', String(Boolean(quality.value || feature.value || changes.checked)));
        refine.addEventListener('click', () => {
            refine.setAttribute('aria-expanded', String(refine.getAttribute('aria-expanded') !== 'true'));
        });

        let previews;
        const update = () => {
            const term = input.value.trim().toLowerCase();
            const selected = quality.value;
            const filter = feature.value;
            const count = [selected, filter, changes.checked].filter(Boolean).length;
            refine.querySelector('span').textContent = count ? ' (' + count + ')' : '';
            let visible = 0;
            let previewable = false;

            rows.forEach((row) => {
                if (!(row instanceof HTMLTableRowElement)) {
                    return;
                }

                const matchesSearch = term === '' || ['[data-page-title]', '[data-page-slug] code'].some(selector =>
                    row.querySelector(selector)?.textContent?.toLowerCase().includes(term));
                const matches = matchesSearch && (selected === '' || row.dataset.pageQuality === selected)
                    && (!filter || row.dataset.pageFeatures.split(' ').includes(filter))
                    && (!changes.checked || row.dataset.pageChanges === '1');
                row.hidden = !matches;

                if (matches) {
                    visible++;
                    if (!previewable && row.querySelector('[data-preview-revision]')) previewable = true;
                }
            });

            if (preview) preview.disabled = !previewable;
            previews?.filter(rows.filter(row => !row.hidden));
            clear.disabled = input.value === '' && selected === '' && !filter && !changes.checked;
            state.textContent = visible === 0 ? 'No pages match these filters.'
                : visible + ' of ' + rows.length + (rows.length === 1 ? ' page' : ' pages');
        };

        const table = document.querySelector('.builder-page-table');
        const layout = controls.querySelector('.page-view-switch');
        const views = layout.querySelectorAll('[data-page-layout]');
        const visual = layout.querySelector('[data-page-layout=previews]');
        const notice = document.getElementById('builder-preview-notice');
        const toolbar = document.getElementById('builder-page-previews');
        let requested;
        const selectLayout = async mode => {
            requested = mode;
            notice.textContent = '';
            if (mode === 'previews' && !previews) {
                notice.textContent = 'Opening page previews…';
                try {
                    const {mountPreviews} = await import('/assets/builder-page-previews.js?v=1');
                    if (requested !== mode || previews) return;
                    previews = mountPreviews(table, toolbar);
                } catch {
                    if (requested === mode) notice.textContent = 'Previews could not load. You can still preview individual pages.';
                    return;
                }
                notice.textContent = '';
            }
            table.dataset.layout = mode === 'list' ? 'list' : 'cards';
            views.forEach(view => view.setAttribute('aria-pressed', String(view.dataset.pageLayout === mode)));
            if (mode === 'previews') previews.show(rows.filter(row => !row.hidden));
            else previews?.close();
        };
        if (visualEditing && preview && !preview.hidden && table.querySelector('[data-page-cover]')) visual.hidden = false;
        views.forEach(view => view.addEventListener('click', () => selectLayout(view.dataset.pageLayout)));
        selectLayout('cards');
        window.addEventListener('pagehide', () => {
            if (requested === 'previews') selectLayout('cards');
        });

        const order = document.getElementById('builder-page-order');
        const original = rows.slice();
        const collator = new Intl.Collator(document.documentElement.lang || 'en', {numeric: true, sensitivity: 'base'});
        const compare = {
            title: (a, b) => collator.compare(a.querySelector('[data-page-title]').textContent, b.querySelector('[data-page-title]').textContent),
            recent: (a, b) => b.dataset.pageUpdated.localeCompare(a.dataset.pageUpdated),
            changes: (a, b) => Number(b.dataset.pageChanges) - Number(a.dataset.pageChanges),
        };
        order.hidden = rows.length < 2;
        order.value = '';
        order.addEventListener('change', () => {
            // Moving a mounted iframe between rows would navigate it again.
            previews?.close();
            rows = original.slice();
            if (compare[order.value]) rows.sort(compare[order.value]);
            table.tBodies[0].append(...rows);
            if (visual.getAttribute('aria-pressed') === 'true') previews.show(rows.filter(row => !row.hidden));
        });
        layout.hidden = false;
        controls.querySelector('[data-outline-control]').hidden = feature.options.length <= 1;
        feature.addEventListener('change', update);
        input.addEventListener('input', update);
        quality.addEventListener('change', update);
        changes.addEventListener('change', update);
        // Live filtering must not reload the editor or discard unsaved site settings.
        controls.addEventListener('submit', event => {
            event.preventDefault();
            update();
        });
        controls.querySelector('button[type="submit"]').hidden = true;
        // Keep unsaved site settings intact. The same link runs the private GET filter without scripts.
        const review = document.querySelector('[data-review-quality]');
        review?.addEventListener('click', event => {
            if (event.defaultPrevented || event.button !== 0 || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
            const first = rows.find(row => row.dataset.pageQuality === review.dataset.reviewQuality);
            const checks = first?.querySelector('details');
            if (!checks) return;
            event.preventDefault();
            input.value = '';
            changes.checked = false;
            feature.value = '';
            quality.value = review.dataset.reviewQuality;
            refine.setAttribute('aria-expanded', 'true');
            update();
            checks.open = true;
            checks.querySelector('summary').focus();
            checks.scrollIntoView({block: 'center'});
        });
        clear.addEventListener('click', () => {
            input.value = '';
            quality.value = '';
            changes.checked = false;
            feature.value = '';
            const url = new URL(window.location.href);
            if (url.searchParams.has('page_search') || url.searchParams.has('page_quality') || url.searchParams.has('page_changes')) {
                url.searchParams.delete('page_search');
                url.searchParams.delete('page_quality');
                url.searchParams.delete('page_changes');
                window.history.replaceState(window.history.state, '', url);
            }
            input.focus();
            update();
        });
        update();
        clear.hidden = false;
    })();
</script>

<script src="/assets/settings-save.js?v=8" defer></script>
<script src="/assets/builder-font-catalog.js?v=2" defer></script>
