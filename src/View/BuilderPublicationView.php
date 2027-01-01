<?php

declare(strict_types=1);

namespace App\View;

use App\Services\BuilderLinkReview;
use App\Services\BuilderPageAccess;
use App\Services\BuilderReleaseAssets;
use App\Services\BuilderReleaseImpact;
use App\Services\BuilderReleasePhotoReview;
use App\Support\CsrfToken;
use RuntimeException;

/** The release workspace binds presentation fields without importing a context into scope. */
final class BuilderPublicationView
{
    /**
     * @param array<mixed> $context
     * @param array<mixed>|null $actor
     * @param array{rules:string,omitted:list<int>,revision?:int}|null $submitted
     */
    public static function body(array $context, ?array $actor, ?string $publication_error, ?string $publication_notice, ?array $submitted): string
    {
        $service = self::map($context['service'] ?? null);
        $website = self::map($context['website'] ?? null);
        $draft = self::map($context['redirect_state'] ?? null);
        $serviceId = self::integer($service['id'] ?? null);
        if ($serviceId < 1 || !is_string($website['name'] ?? null) || !is_string($draft['rules_text'] ?? null)
            || !is_string($draft['omitted_json'] ?? null)) {
            throw new RuntimeException('The saved release workspace details are unavailable.');
        }
        $websiteName = $website['name'];
        $serviceType = self::text($service['service_type'] ?? null);
        $draftRevision = self::integer($draft['revision'] ?? null);
        $draftRules = $draft['rules_text'];
        // HTML removes a single newline immediately after the textarea tag.
        $rulesText = $submitted['rules'] ?? $draftRules;
        if (str_starts_with($rulesText, "\n") || str_starts_with($rulesText, "\r")) {
            $rulesText = "\n" . $rulesText;
        }
        $selectedId = self::text($draft['selected_release_id'] ?? null);
        $savedOmitted = self::omissions($draft['omitted_json']);
        $omitted = $submitted['omitted'] ?? $savedOmitted;
        $stale = $submitted !== null && ($submitted['revision'] ?? $draftRevision) !== $draftRevision;
        $candidate = self::map($context['candidate'] ?? null);
        $candidateId = self::text($candidate['id'] ?? null);
        $reviewManifest = self::decode(self::text($candidate['manifestJson'] ?? null));
        $reviewSite = self::map($reviewManifest['site'] ?? null);
        $reviewOrigin = self::text($reviewSite['origin'] ?? null);
        $reviewPageBindings = self::bindings($reviewManifest['pages'] ?? null, 'page_id', 'revision_id');
        $nextPagePaths = array_flip(array_map(static fn (array $page): string => $page['path'], $reviewPageBindings));
        $nextRedirects = self::redirects($reviewManifest['redirects'] ?? null);
        $selected_page_bindings = is_array($context['selected_page_bindings'] ?? null)
            ? self::bindings($context['selected_page_bindings'], null, 'revision') : null;
        $selectedOnlyPaths = self::strings($context['selected_only_page_paths'] ?? null);
        $routing = self::map($context['selected_routing'] ?? null);
        $selectedOrigin = self::text($routing['origin'] ?? null);
        $suggestions = self::strings($context['suggestions'] ?? null);
        $suggestionChoices = self::choices($context['suggestion_tokens'] ?? null);
        $selected_error = self::text($context['selected_error'] ?? null);
        $restoreAttempt = ($context['restore_attempt'] ?? false) === true
            && !$stale && $selectedId !== null && $selected_error === null;
        $release_error = self::text($context['release_error'] ?? null);
        $releases = self::releases($context['releases'] ?? null);
        $report = self::report($context['report'] ?? null);
        $releaseIssues = $report['issues'] ?? [];
        $checked = $candidateId !== null && $reviewManifest !== null && $release_error === null;
        $canSelect = $checked && $submitted === null;
        $roles = (array) ($actor['roles'] ?? []);
        $directCustomer = ($service['status'] ?? null) === 'active'
            && !isset($service['parent_hold_service_id']) && in_array('customer', $roles, true)
            && array_intersect($roles, ['admin', 'support', 'support_agent']) === []
            && ($actor['support_mode'] ?? null) !== 'admin_switch' && !($context['in_customer_support'] ?? false)
            && !array_key_exists(\App\Services\CustomerSupportGrants::SESSION_KEY, $_SESSION ?? []);
        $canPreviewWebsite = $canSelect && $directCustomer;
        $savedPages = self::savedPages($website['pages'] ?? null,
            $canPreviewWebsite && $selected_page_bindings !== null && $selected_error === null);
        $linkRevisions = array_column($savedPages, 'current_revision_id', 'id');
        $canPlanPages = !$stale && $savedPages !== [] && \App\Services\BuilderRedirectPublication::mayPlanPages(
            $actor ?? [], $service, ($context['in_customer_support'] ?? false) === true
        );
        $openPageChoices = $canPlanPages && ($context['open_page_choices'] ?? false) === true;
        $customerId = self::integer($actor['customer_id'] ?? null);
        $ownerGuidance = $directCustomer && $submitted === null && $selected_error === null
            && $release_error !== null && ($context['candidate'] ?? null) === null
            && $customerId > 0 && $customerId === self::integer($service['customer_id'] ?? null);
        $missingDomain = ($service['domains'] ?? null) === [] && ($service['status'] ?? null) === 'active'
            && empty($service['parent_hold_service_id']) && $serviceType === 'website_hosting';
        $primaryHelp = $ownerGuidance && ($context['primary_unavailable'] ?? false) === true;
        $addressHelp = $primaryHelp || ($ownerGuidance && ($context['destination_unavailable'] ?? false) === true);
        $photoReview = $context['photo_review'] ?? null;
        if (!$photoReview instanceof BuilderReleasePhotoReview || !$ownerGuidance
            || !$photoReview->matches($customerId, $serviceId, self::integer($website['id'] ?? null), $linkRevisions)) {
            $photoReview = null;
        }
        $showCover = $canPreviewWebsite && $selected_error === null && isset($nextPagePaths['/'])
            && $customerId > 0 && self::integer($service['customer_id'] ?? null) === $customerId
            && ($reviewSite['customer_id'] ?? null) === $customerId && ($reviewSite['service_id'] ?? null) === $serviceId
            && ($reviewSite['website_id'] ?? null) === self::integer($website['id'] ?? null);
        $firstReview = $showCover && $selectedId === null && $releases === [] && $submitted === null;
        $siteExamples = $firstReview ? BuilderSiteExamples::hints($website) : [];
        $alreadySelected = $checked && $selected_error === null && $candidateId === $selectedId;
        $previewMatches = ($context['preview_matches'] ?? false) === true;
        $startPreview = $showCover && !$alreadySelected && !$previewMatches && $releaseIssues === [];
        // Only acknowledge the submitted version here if the fresh review
        // still matches it. New edits and link warnings keep their own actions.
        $selectionReceipt = $alreadySelected && $releaseIssues === [] && $submitted === null
            && $publication_error === null && ($context['confirmed_candidate'] ?? null) === $candidateId;
        $pageCount = count($reviewPageBindings);
        $redirectCount = count($nextRedirects);
        // Compare only verified manifests. An unchecked draft is not an empty replacement.
        $comparePages = $checked && $selected_error === null && $selected_page_bindings !== null;
        $impact = $comparePages && !$alreadySelected && $submitted === null && ($context['impact'] ?? null) instanceof BuilderReleaseImpact
            ? $context['impact'] : null;
        $changedAreas = $impact->pages ?? [];
        $outputOnly = 0;
        $originChanged = $comparePages && $selectedOrigin !== null && $reviewOrigin !== $selectedOrigin;
        $affected = $moves = [];
        $uncovered = 0;
        $added = $updated = $removed = 0;
        if ($comparePages) {
            $removed = count(array_diff_key($selected_page_bindings, $reviewPageBindings));
            foreach ($reviewPageBindings as $pageId => $binding) {
                if (!isset($selected_page_bindings[$pageId])) {
                    ++$added;
                } elseif ($selected_page_bindings[$pageId] !== $binding) {
                    ++$updated;
                } elseif (isset($changedAreas[$pageId])) {
                    ++$outputOnly;
                }
            }
            // Compare actual routes, independently of the page counts. A new revision at
            // the same path is safe, a removed redirect can strand an old link by itself.
            foreach ($selected_page_bindings as $pageId => $prior) {
                $path = $prior['path'];
                if (($nextPagePaths[$path] ?? null) !== $pageId) {
                    $affected[$path] = null;
                    $movedTo = $reviewPageBindings[$pageId]['path'] ?? null;
                    if (!$stale && !$originChanged && $movedTo !== null && !isset($nextPagePaths[$path]) && !isset($nextRedirects[$path])) {
                        $token = array_search($path . ' -> ' . $movedTo, $suggestionChoices, true);
                        if ($token !== false) {
                            $moves[$path] = ['token' => $token, 'to' => $movedTo];
                        }
                    }
                }
            }
            foreach (self::redirects($routing['redirects'] ?? null) as $path => $target) {
                if (($nextRedirects[$path] ?? null) !== $target) {
                    $affected[$path] = $target;
                }
            }
            $uncovered = count(array_diff_key($affected, $nextPagePaths, $nextRedirects));
        }
        // Pages no longer in the editor appear in the separate history section.
        $changedRows = $added + $updated + $removed - count($selectedOnlyPaths);
        $addressChanges = array_diff_key($affected, array_flip($selectedOnlyPaths));

        // One route can be used by several buttons. Show its remedy once, retaining
        // each source page and link label so an editor can also fix the links directly.
        $linkGroups = $pageLinks = [];
        $blockingCount = 0;
        usort($releaseIssues, static fn (array $left, array $right): int => $left['optional'] <=> $right['optional']);
        foreach ($releaseIssues as $issue) {
            $path = $issue['destination'];
            if (!$issue['optional']) { ++$blockingCount; }
            if (!isset($linkGroups[$path])) {
                $linkGroups[$path] = [
                    'id' => 'release-link-' . (count($linkGroups) + 1), 'destination' => $path,
                    'optional' => $issue['optional'],
                    'reason' => $issue['reason'], 'repair' => $issue['repair'], 'sources' => [], 'move' => null,
                ];
            }
            $linkGroups[$path]['sources'][] = $issue;
            $pageLinks[$issue['page_id']][] = [
                'id' => $linkGroups[$path]['id'], 'label' => $issue['label'], 'destination' => $path, 'optional' => $issue['optional'],
            ];
        }
        $prioritizeLinks = $blockingCount > 0 && !$checked && $submitted === null && $selected_error === null;
        if ($prioritizeLinks && $selectedId !== null && $report !== null && $report['complete'] && !$report['hasErrors']) {
            foreach (self::choices($context['link_repair_tokens'] ?? null) as $token => $line) {
                if (($suggestionChoices[$token] ?? null) !== $line) {
                    continue;
                }
                $parts = explode(' -> ', $line, 2);
                if (count($parts) === 2 && isset($linkGroups[$parts[0]]) && !$linkGroups[$parts[0]]['optional']) {
                    $linkGroups[$parts[0]]['move'] = ['token' => $token, 'to' => $parts[1]];
                }
            }
        }
        $issueCount = count($releaseIssues);
        $basePath = '/services/' . $serviceId . '/builder';
        ob_start();
        try {
            // Surface blocking links first. Otherwise retain the normal pages → checks → confirmation order.
            require __DIR__ . '/../../views/customer/partials/builder-release-checks.php';
            $linkCheckMarkup = (string) ob_get_contents();
            ob_clean();
?>
<div class="container py-4 site-workspace publication-workspace" data-workspace-unsaved="<?= $submitted !== null ? 'true' : 'false' ?>" data-redirect-revision="<?= self::escape((string) $draftRevision) ?>">
    <?php require __DIR__ . '/../../views/customer/partials/builder-release-style.php'; ?>
    <?php if ($canPlanPages): ?>
        <?php require __DIR__ . '/../../views/customer/partials/builder-release-choice-style.php'; ?>
        <script defer src="/assets/builder-release-choices.js?v=1"></script>
    <?php endif; ?>
    <?= SiteNavigationView::render($serviceId, $serviceType, $actor, 'redirects', true, false, false, false, false, false, null, false) ?>
    <header class="site-module-header site-builder-release-header release-review-heading">
        <div>
            <a class="release-back" href="<?= self::escape($basePath) ?>">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 10H3m6 6-6-6 6-6"/></svg>
                Back to Builder
            </a>
            <h1>Review saved website</h1>
            <p><?php if (!$showCover): ?><?= self::escape($websiteName) ?> · <?php endif; ?>Only saved changes are included.</p>
        </div>
        <img src="/assets/scenes/sitecritter-release-scene-v1-640.webp" width="640" height="427" alt="" loading="lazy">
    </header>
    <?php if ($publication_error !== null && !$restoreAttempt): ?><div role="alert" class="alert alert-danger"><?= self::escape($publication_error) ?></div><?php endif; ?>
    <?php if ($publication_notice !== null && !$selectionReceipt && !$restoreAttempt): ?><p role="status" class="alert alert-info"><?= self::escape($publication_notice) ?></p><?php endif; ?>
    <?php if ($selected_error !== null): ?><p role="alert" class="alert alert-danger">The selected release failed verification: <?= self::escape($selected_error) ?> Its bytes must not be served. Select a prior verified release below.</p><?php endif; ?>
    <?php if ($canPreviewWebsite): ?><link rel="stylesheet" href="/assets/builder-release-pages.css?v=5"><?php endif; ?>
    <section id="builder-review-result" tabindex="-1" class="site-builder-release-summary" aria-labelledby="builder-release-state"
        data-needs-review="<?= !$checked || $submitted !== null || $selected_error !== null ? 'true' : 'false' ?>">
        <div class="release-overview">
            <?php if ($showCover):
                $photo = BuilderReleaseCover::picture($candidate['files'] ?? null); ?>
                <div class="release-cover">
                    <?php if ($photo !== null): ?>
                        <img src="<?= self::escape($photo) ?>" decoding="async" alt="">
                    <?php else: ?>
                        <svg class="release-cover-art" width="330" height="220" viewBox="0 0 330 220" fill="none" aria-hidden="true">
                            <g transform="rotate(-12 165 110)" stroke="currentColor" stroke-linejoin="round" stroke-width="2">
                                <rect x="102" y="18" width="200" height="134" rx="11" fill="currentColor" fill-opacity=".1"/>
                                <path d="M102 41h200m-181-12h1m8 0h1m8 0h1" stroke-linecap="round" stroke-width="3"/>
                                <path d="M119 66h65m-65 12h49m-49 12h58m-58 18h26" stroke-linecap="round" stroke-width="5"/>
                                <rect x="199" y="56" width="87" height="73" rx="6"/>
                                <path d="m199 108 24-24 28 28 13-13 22 22"/><circle cx="262" cy="74" r="7"/>
                            </g>
                        </svg>
                    <?php endif; ?>
                    <div class="release-cover-progress" hidden></div>
                    <div class="release-cover-caption">
                        <strong dir="auto"><?= self::escape($websiteName) ?></strong>
                        <button type="button" data-review-walk aria-haspopup="dialog" hidden>
                            <span>Open site preview</span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/></svg>
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            <div class="release-decision">
                <div class="release-next">
                    <?php if ($selected_error !== null): ?>
                        <h2 id="builder-release-state">Check your release history</h2>
                        <a href="#release-history">See recovery options</a>
                    <?php elseif (isset($context['page_choice_report']) || isset($context['page_choice_error'])): ?>
                        <h2 id="builder-release-state">Review unsaved page choices</h2>
                        <a href="#release-page-choices">Return to your choices</a>
                    <?php elseif ($submitted !== null): ?>
                        <h2 id="builder-release-state">Your redirect edits are unsaved</h2>
                        <a href="#redirect-draft">Return to your edits</a>
                    <?php elseif ($savedPages === []): ?>
                        <h2 id="builder-release-state">Start with a homepage</h2>
                        <a href="/services/<?= $serviceId ?>/builder/pages/create#design">Create your first page</a>
                    <?php elseif ($prioritizeLinks): ?>
                        <h2 id="builder-release-state"><?= $blockingCount ?> saved <?= $blockingCount === 1 ? 'link needs' : 'links need' ?> review</h2>
                        <a href="#saved-link-checks">See what needs fixing</a>
                    <?php elseif ($addressHelp): ?>
                        <h2 id="builder-release-state">Check the publishing address</h2>
                        <a href="#release-address-help">See next steps</a>
                    <?php elseif ($photoReview !== null): ?>
                        <h2 id="builder-release-state">Reduce this release by at least <?= number_format($photoReview->reduceKB) ?> KB</h2>
                        <a href="#release-photos">Review large photos</a>
                    <?php elseif ($ownerGuidance && $missingDomain && $releaseIssues === []): ?>
                        <h2 id="builder-release-state">No domain connected</h2>
                        <a href="#release-domain-help">Review domain setup</a>
                    <?php elseif (!$checked): ?>
                        <h2 id="builder-release-state">Review needs attention</h2>
                        <a href="#saved-link-checks">See what needs fixing</a>
                    <?php elseif ($releaseIssues !== []): ?>
                        <h2 id="builder-release-state"><?= $issueCount ?> <?= $issueCount === 1 ? 'link uses a redirect' : 'links use redirects' ?></h2>
                        <a href="#saved-link-checks">Inspect links</a>
                    <?php elseif ($alreadySelected): ?>
                        <h2 id="builder-release-state" class="release-selected">
                            <svg aria-hidden="true" width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="m6 12 4 4 8-8"/>
                            </svg>
                            <?php if ($selectionReceipt): ?><span role="status">Checked release selected</span>
                            <?php else: ?>This version is already selected<?php endif; ?>
                        </h2>
                        <a href="/services/<?= $serviceId ?>#site-health">View launch checklist</a>
                    <?php elseif ($previewMatches): ?>
                        <h2 id="builder-release-state">This version matches your preview</h2>
                        <a href="#saved-link-checks">Continue to link checks</a>
                    <?php else: ?>
                        <h2 id="builder-release-state">Ready for your review</h2>
                        <?php if ($startPreview): ?>
                            <a href="#saved-link-checks" data-review-next hidden>Continue to link checks</a>
                        <?php else: ?>
                            <a href="#release-saved-pages" data-preview-pages>Preview pages first</a>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
                <?php if ($canPreviewWebsite): ?>
                    <div class="release-next" data-review-hold hidden>
                        <h2 id="release-hold-state"></h2>
                        <a href="#redirect-draft"></a>
                    </div>
                <?php endif; ?>
                <?php if ($checked): ?>
                    <ul class="release-counts" aria-label="Checked release contents">
                        <li><strong><?= $pageCount ?></strong> <?= $pageCount === 1 ? 'page' : 'pages' ?> included</li>
                        <li><strong><?= $redirectCount ?></strong> <?= $redirectCount === 1 ? 'redirect' : 'redirects' ?></li>
                        <?php if ($comparePages && !$alreadySelected): ?>
                            <?php if (!$outputOnly || $added + $updated + $removed > 0): ?>
                                <li class="release-changes"><span>Page edits vs. selection</span> · <?= $added ?> added · <?= $updated ?> updated · <?= $removed ?> removed</li>
                            <?php endif; ?>
                            <?php if ($outputOnly > 0): ?>
                                <li><a href="#release-output">See changes on <?= count($changedAreas) ?> <?= count($changedAreas) === 1 ? 'page' : 'pages' ?></a></li>
                            <?php endif; ?>
                        <?php endif; ?>
                    </ul>
                    <?php $size = $showCover
                        ? BuilderReleaseSize::measure($reviewManifest['files'] ?? null, $candidate['files'] ?? null)
                        : null; ?>
                    <?php if ($size !== null): ?>
                        <details class="release-size">
                            <summary>Release size · <?= self::escape(BuilderReleaseSize::remaining($size['remaining'])) ?></summary>
                            <meter min="0" max="<?= BuilderReleaseAssets::SNAPSHOT_LIMIT ?>" value="<?= $size['used'] ?>"
                                aria-label="Space used in this release"></meter>
                            <p><?= number_format($size['used']) ?> of <?= number_format(BuilderReleaseAssets::SNAPSHOT_LIMIT) ?> bytes used.
                                This limit covers all included pages and files together.</p>
                            <?php if ($size['images'] > 0): ?>
                                <dl>
                                    <div><dt><?= $size['images'] ?> image <?= $size['images'] === 1 ? 'file' : 'files' ?></dt>
                                        <dd><?= number_format($size['imageBytes']) ?> bytes</dd></div>
                                    <div><dt>Pages and other files</dt><dd><?= number_format($size['used'] - $size['imageBytes']) ?> bytes</dd></div>
                                </dl>
                                <p>The largest image uses <?= number_format($size['largest']) ?> bytes. A reused file counts once.
                                    To save space, replace it everywhere it appears with a smaller file. Cropping keeps the original.</p>
                            <?php endif; ?>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($originChanged || $affected !== []): ?>
                    <div class="release-impact<?= $uncovered || $originChanged ? ' needs-review' : '' ?>">
                        <strong>
                            <?php if ($originChanged): ?>The website address will change
                            <?php elseif ($uncovered): ?><?= $uncovered ?> previous <?= $uncovered === 1 ? 'address has' : 'addresses have' ?> no destination
                            <?php else: ?><?= count($affected) ?> previous <?= count($affected) === 1 ? 'address will change' : 'addresses will change' ?>
                            <?php endif; ?>
                        </strong>
                        <a href="#release-addresses">Review address changes</a>
                    </div>
                <?php endif; ?>
                <dl class="release-review-status" aria-label="Website release status">
                    <?php if ($reviewOrigin !== null): ?>
                    <div>
                        <dt>Website address</dt>
                        <dd><span><?= self::escape($reviewOrigin) ?></span></dd>
                    </div>
                    <?php endif; ?>
                    <div>
                        <?php if ($alreadySelected && $submitted === null && $releaseIssues === []): ?>
                            <dt>Next step</dt>
                            <dd>Review your domain, HTTPS and backups.</dd>
                        <?php else: ?>
                            <dt>Current selection</dt>
                            <dd><?= $selectedId === null ? 'No release selected' : ($selected_error !== null ? 'Selection needs attention' : (!$checked ? 'A saved release is selected' : ($alreadySelected ? 'The reviewed release is selected' : 'A different release is selected'))) ?></dd>
                        <?php endif; ?>
                    </div>
                </dl>
                <p class="release-scope"><?= $selectionReceipt
                    ? 'This selects the saved files and redirects. Activating hosting and deploying the live site are separate steps.'
                    : 'Selecting a release does not activate hosting or check the live site.' ?></p>
            </div>
        </div>
        <nav class="release-steps" aria-label="Publishing steps">
            <ol role="list">
                <?php if ($startPreview): ?>
                    <li><a href="#release-saved-pages" data-preview-pages>Preview pages first</a></li>
                <?php elseif (!$prioritizeLinks): ?>
                    <li><a href="#release-saved-pages">Saved pages</a></li>
                <?php endif; ?>
                <li><a href="#saved-link-checks" aria-label="Jump to saved link checks">Link checks</a></li>
                <?php if ($prioritizeLinks): ?><li><a href="#release-saved-pages">Saved pages</a></li><?php endif; ?>
                <li><?php if ($submitted !== null): ?><a href="#redirect-draft">Save or discard unsaved redirects</a>
                    <?php elseif ($canSelect): ?><a href="#checked-release-confirmation">Review checked release</a>
                    <?php else: ?><span>No checked release ready</span><?php endif; ?>
                </li>
            </ol>
            <?php if ($canPlanPages): ?><a href="#release-page-choices">Choose pages</a><?php endif; ?>
            <a href="#redirect-draft">Edit redirect draft</a>
        </nav>
    </section>
    <?php if ($addressHelp && $release_error !== null) {
        require __DIR__ . '/../../views/customer/partials/builder-release-address.php';
    } ?>
    <?php if ($photoReview !== null) {
        require __DIR__ . '/../../views/customer/partials/builder-release-photos.php';
    } ?>
    <?php if (array_key_exists('blog_selection', $context) && $context['blog_selection'] !== false): ?>
        <section class="release-blog" aria-labelledby="release-blog-heading">
            <div>
                <h2 id="release-blog-heading"><?= $context['blog_selection'] === null
                    ? 'Blog selection could not be checked'
                    : ($selectionReceipt ? 'Next, check your Blog' : 'Your Blog has a separate release') ?></h2>
                <p>Changing or withdrawing the website release can pause article delivery. Check the Blog after a change and before sharing links. Your drafts stay saved.</p>
            </div>
            <a class="site-link" href="/services/<?= $serviceId ?>/articles?check_release=1#article-selected-release" target="_blank" rel="noopener noreferrer">Check Blog release <span>(new tab)</span></a>
        </section>
    <?php endif; ?>
    <?php if ($prioritizeLinks): ?><?= $linkCheckMarkup ?><?php endif; ?>
    <section class="release-pages" aria-labelledby="release-saved-pages">
        <div class="release-pages-heading">
            <div>
                <h2 id="release-saved-pages" tabindex="-1">Saved pages in this review</h2>
                <?php if ($savedPages !== [] && !$stale): ?>
                    <p>Page edits open in a new tab. After saving, <a href="#saved-link-checks">recheck saved pages</a>.</p>
                <?php endif; ?>
            </div>
            <?php if ($canPreviewWebsite): ?>
                <button type="button" data-preview-candidate="<?= self::escape($candidateId) ?>"
                        data-comparison="<?= self::escape($impact?->comparison) ?>"
                        data-service="<?= $serviceId ?>" aria-haspopup="dialog" hidden>
                    <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round">
                        <path d="M21 12V4H3v16h9M3 9h18M13 13l8 3-3 1.5L16.5 21z"/><circle cx="6.5" cy="6.5" r=".5"/>
                    </svg>
                    Preview website
                </button>
                <?php require __DIR__ . '/../../views/customer/partials/builder-website-preview.php'; ?>
                <link rel="stylesheet" href="/assets/builder-website-preview.css?v=5">
                <script type="module" src="/assets/builder-release-pages.js?v=photo-compare-composed-20270101"></script>
            <?php endif; ?>
        </div>
        <?php if ($savedPages === []): ?><p>No saved pages yet. Start in Builder to add your first page.</p><?php else: ?>
        <?php if ($changedAreas !== []): ?>
            <?php require __DIR__ . '/../../views/customer/partials/builder-release-impact.php'; ?>
        <?php endif; ?>
        <div class="release-page-tools">
            <?php if ($canPreviewWebsite): ?>
                <div data-release-views role="group" aria-label="Saved page view" hidden>
                    <?php foreach ([
                        'list' => ['List', 'M8 5h13M8 12h13M8 19h13M3 5h.7M3 12h.7M3 19h.7'],
                        '1200' => ['Desktop', 'M3 4h18v13H3zM12 17v3m-4 0h8'],
                        '390' => ['Phone', 'M7 3h10v18H7zM11 18h2'],
                    ] as $size => [$name, $icon]): ?>
                        <button type="button" data-release-view="<?= $size ?>" aria-controls="release-page-list"
                                aria-pressed="<?= $size === 'list' ? 'true' : 'false' ?>" aria-label="<?= $name ?>" title="<?= $name ?>">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="1.8"><path d="<?= $icon ?>"/></svg>
                            <span><?= $name ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
                <button type="button" data-release-compare aria-haspopup="dialog" hidden>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M11 17H3V4h17v4M9 17v3m-3 0h5"/><rect x="14" y="10" width="8" height="12" rx="1.5"/>
                    </svg>
                    Compare screens
                </button>
                <span class="release-view-count" hidden></span>
                <?php if (count($savedPages) > 4): ?>
                    <div class="release-page-search" hidden>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                        <input type="search" placeholder="Find a page or path" aria-label="Find a page or path" autocomplete="off" aria-controls="release-page-list">
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($comparePages && $changedRows > 0 && count($savedPages) > $changedRows): ?>
                <label class="release-filter"><input type="checkbox" aria-controls="release-page-list"> Show changed pages only<?= $outputOnly ? ' (direct edits)' : '' ?></label>
            <?php endif; ?>
        </div>
        <?php if ($canPreviewWebsite): ?>
            <p class="release-view-status" aria-live="polite" aria-atomic="true"></p>
            <div class="release-filter-empty" hidden>
                <p>No saved pages match these filters.</p>
                <button type="button">Clear filters</button>
            </div>
        <?php endif; ?>
        <ul class="release-review-pages" id="release-page-list" role="list">
            <?php foreach ($savedPages as $page):
                $id = $page['id'];
                $leftOut = in_array($id, $savedOmitted, true);
                $pageBinding = $reviewPageBindings[$id] ?? null;
                $previewRevision = ($pageBinding['revision'] ?? $page['current_revision_id']);
                $selectedPage = $selected_page_bindings[$id] ?? null;
                $savedMatches = $selectedPage !== null && $selectedPage['revision'] === $page['current_revision_id']
                    && $selectedPage['path'] === $page['slug'];
                $changed = $comparePages && $selectedPage !== $pageBinding;
                $areas = $changedAreas[$id] ?? [];
                $labels = array_column($impact?->steps($id) ?? [], 'label');
                $areaText = count($labels) > 4
                    ? implode(' · ', array_map(static fn (string $area): string => BuilderReleaseImpact::AREAS[$area], $areas))
                    : implode(' · ', $labels);
                $badge = match (true) {
                    $changed && $pageBinding === null => 'Removed',
                    $leftOut => 'Excluded',
                    !$checked => 'Awaiting checks',
                    $pageBinding === null => 'Not included',
                    !$comparePages => 'Included',
                    $selectedPage === null => 'Added',
                    $selectedPage['path'] !== $pageBinding['path'] => 'Moved',
                    $changed => 'Updated',
                    $submitted !== null => 'Saved revision',
                    $areas !== [] => 'Output changed',
                    default => 'Unchanged',
                };
            ?>
            <li<?= $changed ? ' data-page-change' : '' ?><?= $areas !== [] ? ' data-output-change' : '' ?> id="release-page-<?= $id ?>" tabindex="-1">
                <?php if ($canPreviewWebsite && $pageBinding !== null): ?>
                    <div class="release-tile" data-release-page="<?= $id ?>" data-path="<?= self::escape($pageBinding['path']) ?>" hidden>
                        <div class="release-screen" inert aria-hidden="true"></div>
                        <button type="button" aria-haspopup="dialog" aria-label="Open <?= self::escape($page['title']) ?> in website preview">
                            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9V4h5m6 0h5v5m0 6v5h-5m-6 0H4v-5"/></svg>
                        </button>
                    </div>
                <?php elseif ($canPreviewWebsite): ?>
                    <div class="release-tile release-outside" hidden>Outside this release</div>
                <?php endif; ?>
                <div class="release-page-copy">
                    <div>
                        <strong><?= self::escape($page['title']) ?></strong>
                        <span class="release-page-tag"><?= $badge ?></span>
                        <?php if ($canPreviewWebsite && $pageBinding !== null): ?>
                            <span class="release-viewed" hidden>
                                <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                                    <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                </svg>
                                Viewed
                            </span>
                        <?php endif; ?>
                    </div>
                    <?php if ($changed): ?>
                    <dl class="release-page-diff">
                        <div>
                            <dt>Selected</dt>
                            <dd><?php if ($selectedPage === null): ?>Not included
                                <?php else: ?><code><?= self::escape($selectedPage['path']) ?></code> <small>Revision <?= $selectedPage['revision'] ?></small><?php endif; ?>
                            </dd>
                        </div>
                        <div>
                            <dt>In this review</dt>
                            <dd><?php if ($pageBinding === null): ?>Not included
                                <?php else: ?><code><?= self::escape($pageBinding['path']) ?></code> <small>Revision <?= $pageBinding['revision'] ?></small><?php endif; ?>
                            </dd>
                        </div>
                    </dl>
                    <?php else: ?>
                    <p><code><?= self::escape($page['slug']) ?></code>
                        <?php if ($pageBinding !== null): ?> · Saved revision <?= $pageBinding['revision'] ?><?php endif; ?>
                    </p>
                    <?php endif; ?>
                    <?php
                    $example = !$leftOut && $pageBinding !== null && $pageBinding['path'] === $page['slug']
                        && ($siteExamples[$id]['revision'] ?? null) === $previewRevision ? $siteExamples[$id] : null;
                    $reminder = $firstReview && !$leftOut && $example === null && ($pageBinding['path'] ?? null) === '/'
                        ? BuilderListingReminder::forPage($website, $id, $previewRevision) : null;
                    if ($example !== null): ?>
                        <div class="release-starter-review">
                            <strong>Check the starter details.</strong>
                            <?php if ($example['topics'] !== []): ?>
                                <p>Examples still in this draft · <?= self::escape(implode(', ', $example['topics'])) ?></p>
                                <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>#design-<?= $example['block'] ?>-samples-<?= $previewRevision ?>" target="_blank" rel="noopener noreferrer">
                                    Personalize text <span class="visually-hidden">on <?= self::escape($page['title']) ?> (new tab)</span>
                                    <span aria-hidden="true">↗</span>
                                </a>
                            <?php endif; ?>
                            <?php if ($example['search'] !== null): ?>
                                <p>The search listing still uses starter text.</p>
                                <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>#builder-page-seo-<?= self::escape($example['search']) ?>" target="_blank" rel="noopener noreferrer">
                                    Review search listing <span class="visually-hidden">for <?= self::escape($page['title']) ?> (new tab)</span>
                                    <span aria-hidden="true">↗</span>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php elseif ($reminder !== null): ?>
                        <div class="release-starter-review">
                            <strong><?= self::escape($reminder['heading']) ?></strong>
                            <p><?= self::escape($reminder['details']) ?></p>
                            <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>#design-1-samples-<?= $previewRevision ?>" target="_blank" rel="noopener noreferrer">
                                Personalize text <span class="visually-hidden">on <?= self::escape($page['title']) ?> (new tab)</span>
                                <span aria-hidden="true">↗</span>
                            </a>
                        </div>
                    <?php endif; ?>
                    <?php if ($areas !== [] && $areas !== ['new']): ?>
                        <p class="release-area-list">
                            <?php if ($canPreviewWebsite): ?>
                                <button type="button" data-review-page="<?= $id ?>" aria-haspopup="dialog" hidden>
                                    <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7S2 12 2 12Z"/><circle cx="12" cy="12" r="3"/>
                                    </svg>
                                    <span>Inspect <?= lcfirst($areaText) ?><span class="visually-hidden"> on <?= self::escape($page['title']) ?></span></span>
                                </button>
                            <?php endif; ?>
                            <span>Changed · <?= $areaText ?></span>
                        </p>
                    <?php endif; ?>
                    <?php if ($selected_page_bindings !== null): ?>
                        <p class="<?= !$changed && $selectedPage !== null && !$savedMatches ? 'release-page-prior' : 'visually-hidden' ?>" data-release-page-state="<?= $selectedPage === null ? 'absent' : (!$savedMatches ? 'different' : ($areas !== [] ? 'output' : 'matches')) ?>">
                            <?php if ($selectedPage === null): ?>Not in the selected release.
                            <?php elseif ($savedMatches && $areas !== []): ?>The same saved revision produces a different page.
                            <?php elseif ($savedMatches && (!$checked || $submitted !== null)): ?>The selected release uses this saved revision.
                            <?php elseif ($savedMatches): ?>This saved draft matches the selected release.
                            <?php else: ?>The selected release uses a different saved version at <code><?= self::escape($selectedPage['path']) ?></code>.
                            <?php endif; ?>
                        </p>
                    <?php endif; ?>
                    <?php if (isset($pageLinks[$id][1])): ?>
                        <details class="release-page-issues">
                            <summary><?= count($pageLinks[$id]) ?> link checks</summary>
                            <?php foreach ($pageLinks[$id] as $link): ?>
                                <a class="release-page-links" href="#<?= self::escape($link['id']) ?>">
                                    <bdi><?= self::escape($link['label']) ?></bdi> · <code><?= self::escape($link['destination']) ?></code>
                                </a>
                            <?php endforeach; ?>
                        </details>
                    <?php elseif (isset($pageLinks[$id][0])): ?>
                        <a class="release-page-links" href="#<?= self::escape($pageLinks[$id][0]['id']) ?>">
                            1 link <?= $pageLinks[$id][0]['optional'] ? 'using a redirect' : 'to review' ?><span class="visually-hidden"> on <?= self::escape($page['title']) ?></span>
                        </a>
                    <?php endif; ?>
                </div>
                <div class="release-page-actions">
                    <?php if ($canPreviewWebsite && $canPlanPages && $changed && !$leftOut
                        && $selectedPage !== null && $pageBinding !== null
                        && $pageBinding['revision'] === $page['current_revision_id']
                        && $selectedPage['revision'] === $page['prior_for_comparison']):
                        $wordingUrl = '/websites?' . http_build_query([
                            'view' => 'pages', 'from' => 'release', 'version' => 'changed', 'site' => $serviceId,
                            'compare' => $id, 'saved' => $pageBinding['revision'], 'published' => $selectedPage['revision'],
                        ], '', '&', PHP_QUERY_RFC3986);
                    ?>
                        <a href="<?= self::escape($wordingUrl) ?>" target="_blank" rel="noopener noreferrer">Compare wording<span class="visually-hidden"> for <?= self::escape($page['title']) ?> (new tab)</span></a>
                    <?php endif; ?>
                    <?php if ($canPlanPages && ($page['slug'] !== '/' || in_array($id, $omitted, true))): ?>
                        <a href="#release-choice-page-<?= $id ?>">Page choice<span class="visually-hidden"> for <?= self::escape($page['title']) ?></span></a>
                    <?php endif; ?>
                <?php if ($previewRevision > 0): ?>
                    <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>/preview?reviewed_revision=<?= $previewRevision ?>" target="_blank" rel="noopener noreferrer" class="release-preview">Preview<span class="visually-hidden"> saved <?= self::escape($page['title']) ?> (new tab)</span>
                        <svg aria-hidden="true" width="16" height="16" viewBox="0 0 18 18" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M9 3h6v6m0-6-7 7M6 4H3v11h11v-3"/></svg>
                    </a>
                <?php else: ?><p>No saved revision to preview.</p><?php endif; ?>
                    <a href="/services/<?= $serviceId ?>/builder/pages/<?= $id ?>" target="_blank" rel="noopener noreferrer">Edit page<span class="visually-hidden"> <?= self::escape($page['title']) ?> (new tab)</span></a>
                </div>
            </li>
            <?php endforeach; ?>
        </ul><?php endif; ?>
    </section>
    <?php if ($originChanged || $addressChanges !== [] || $selectedOnlyPaths !== []): ?>
    <section class="site-builder-release-stage release-addresses" aria-labelledby="release-addresses">
        <h2 id="release-addresses" tabindex="-1">What happens to existing addresses</h2>
        <?php if ($originChanged): ?>
            <p class="alert alert-warning">The selected release uses <strong><?= self::escape($selectedOrigin) ?></strong>.
                The review uses <strong><?= self::escape($reviewOrigin) ?></strong>. Matching paths do not forward visitors between websites.</p>
        <?php endif; ?>
        <?php if ($addressChanges !== []): ?>
            <p>Compare the selected release with the saved changes. A missing destination can break bookmarks and shared links.</p>
            <ul role="list" class="release-address-list">
                <?php foreach ($addressChanges as $path => $was): ?>
                    <li>
                        <div>
                            <code><?= self::escape($path) ?></code>
                            <?php if ($was !== null): ?><small>Previously redirected to <code><?= self::escape($was) ?></code></small><?php endif; ?>
                        </div>
                        <div>
                            <?php if (isset($nextPagePaths[$path])): ?>
                                <?= $was !== null ? 'Now opens a page' : 'Opens a different page' ?>
                            <?php elseif (isset($nextRedirects[$path])): ?>
                                Redirects to <code><?= self::escape($nextRedirects[$path]) ?></code>
                            <?php else: ?>
                                <strong>No destination</strong>
                                <?php if (isset($moves[$path])): ?>
                                    <button form="release-edit" class="btn btn-outline-secondary" type="submit" name="stage_move" formnovalidate
                                        value="<?= self::escape($moves[$path]['token']) ?>" formaction="/services/<?= $serviceId ?>/builder/releases#redirect-draft">
                                        Draft redirect<span class="visually-hidden"> from <?= self::escape($path) ?></span> to <?= self::escape($moves[$path]['to']) ?>
                                    </button>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
            <a href="#redirect-draft" class="release-redirect-link">Review redirects and exclusions</a>
        <?php endif; ?>
        <?php if ($selectedOnlyPaths !== []): ?>
            <section class="release-review-advanced" aria-labelledby="release-selected-old-pages">
                <h3 class="h6" id="release-selected-old-pages">Previous pages still in the selected release</h3>
                <p>These pages are no longer in the saved draft. They remain in the selected release until you select a different one. This does not check the live site.</p>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($selectedOnlyPaths as $selectedOnlyPath): ?>
                        <li class="mb-2"><code><?= self::escape($selectedOnlyPath) ?></code>:
                            <?php if (!$checked): ?>No checked replacement is ready to review.
                            <?php elseif (isset($nextPagePaths[$selectedOnlyPath])): ?>The next checked release includes a different page at this address.
                            <?php elseif (isset($nextRedirects[$selectedOnlyPath])): ?>The next checked release redirects to <code><?= self::escape($nextRedirects[$selectedOnlyPath]) ?></code>.
                            <?php else: ?>The next checked release has no page or redirect at this address.
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <a class="d-inline-flex align-items-center" href="#redirect-draft">Review redirect options</a>
            </section>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if (!$prioritizeLinks): ?><?= $linkCheckMarkup ?><?php endif; ?>
    <?php if ($canSelect): ?><section class="release-review-select site-builder-release-stage site-builder-release-commit" aria-labelledby="checked-release-confirmation">
        <h2 id="checked-release-confirmation" tabindex="-1"><?= $alreadySelected ? 'Keep or reselect this release' : 'Select this saved website release' ?></h2>
        <?php if ($alreadySelected): ?>
            <p>This release is already selected. No further action is needed here.</p>
        <?php endif; ?>
        <nav class="release-inventory" aria-label="Review before selecting">
            <a href="#release-saved-pages"><?= $pageCount ?> <?= $pageCount === 1 ? 'page' : 'pages' ?> included</a>
            <?php if ($canPreviewWebsite): ?><small data-finish-review hidden></small><?php endif; ?>
            <?php if ($changedAreas !== []): ?>
                <a href="#release-output">Review page changes</a>
            <?php endif; ?>
            <?php if ($addressChanges !== [] || $selectedOnlyPaths !== [] || $originChanged): ?>
                <a href="#release-addresses">Address changes</a>
            <?php endif; ?>
            <a href="#saved-link-checks"><?= $issueCount === 0 ? 'Saved link checks' : ($issueCount === 1 ? '1 redirected link' : $issueCount . ' redirected links') ?></a>
        </nav>
        <p>This selects the reviewed files and saved redirects together. It does not activate hosting or deploy a live site.</p>
        <?php if (!$alreadySelected && ($context['blog_selection'] ?? false) === true): ?>
            <p class="release-impact needs-review">You may need to <a href="#release-blog-heading">review the Blog</a> again after selecting.</p>
        <?php endif; ?>
        <?php if ($uncovered || $originChanged): ?>
            <div class="release-impact needs-review">
                <strong><?= $originChanged ? 'Check the new website address before selecting.' : 'Some old links will have no destination.' ?></strong>
                <a href="#release-addresses">See affected addresses</a>
            </div>
        <?php endif; ?>
        <?php if ($nextRedirects !== []): ?>
            <details class="release-review-advanced">
                <summary>Check address changes (<?= $redirectCount ?>)</summary>
                <ul>
                    <?php foreach ($nextRedirects as $from => $to): ?>
                        <li><code><?= self::escape($from) ?></code> redirects to <code><?= self::escape($to) ?></code></li>
                    <?php endforeach; ?>
                </ul>
            </details>
        <?php endif; ?>
        <div class="release-pause" data-approval-hold hidden>
            <strong></strong>
            <a href="#redirect-draft">Review unsaved edits</a>
        </div>
        <input form="release-edit" type="hidden" name="candidate" value="<?= self::escape($candidateId) ?>">
        <div class="release-approval">
            <label><input form="release-edit" type="checkbox" name="confirm" value="1" required autocomplete="off"> I approve selecting this reviewed release.</label>
            <button form="release-edit" type="submit" name="action" value="publish" class="btn <?= $alreadySelected ? 'btn-outline-secondary' : 'btn-primary' ?>">Publish checked release</button>
        </div>
    </section><?php endif; ?>
    <details class="release-review-advanced" id="redirect-draft-options" <?= $openPageChoices || $submitted !== null || $suggestions !== [] || $restoreAttempt ? 'open' : '' ?>>
        <summary>Redirect draft and page exclusions</summary>
        <p>Use these settings when a page address changes or a page should be left out. Changes apply only after you save the draft and select a fresh reviewed release.</p>
    <?php if ($suggestions !== [] && $suggestionChoices === []): ?><section><h2>Changed page addresses</h2><p>No current verified suggestions are available. Review saved addresses before entering a redirect.</p></section><?php endif; ?>
    <form id="release-edit" class="site-builder-release-stage" aria-labelledby="redirect-draft" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) ($submitted['revision'] ?? $draftRevision)) ?>">
        <h2 id="redirect-draft" tabindex="-1">Redirect draft</h2>
        <?php if ($submitted !== null): ?>
            <div class="release-retained">
                <?php if ($stale): ?>
                    <h3>Another save changed this draft</h3>
                    <p>We've kept your entries below for comparison. Open the latest draft to apply the changes you want to keep.</p>
                    <a target="_blank" rel="noopener noreferrer" href="/services/<?= $serviceId ?>/builder/releases#redirect-draft">Open latest draft in a new tab</a>
                <?php endif; ?>
                <details<?= $stale ? ' open' : '' ?>>
                    <summary>Compare with saved draft</summary>
                    <?php if ($draftRules !== ''): ?><pre><?= self::escape($draftRules) ?></pre><?php else: ?><p>No saved redirects.</p><?php endif; ?>
                    <?php if ($savedOmitted === []): ?><p>No pages excluded.</p><?php else: ?>
                        <p>Excluded pages</p>
                        <ul>
                            <?php foreach ($savedPages as $page): ?>
                                <?php if (in_array($page['id'], $savedOmitted, true)): ?>
                                    <li><?= self::escape($page['title']) ?> (<code><?= self::escape($page['slug']) ?></code>)</li>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </details>
                <a href="/services/<?= $serviceId ?>/builder/releases#redirect-draft">Discard my edits and reload</a>
            </div>
        <?php endif; ?>
        <?php if (!$stale && $suggestionChoices !== []): ?>
        <div class="mb-3">
            <label for="redirect-suggestion">Suggested address change</label>
            <select class="form-select" name="suggestion" id="redirect-suggestion" aria-describedby="redirect-suggestion-help">
                <option value="">Choose an address change</option>
                <?php foreach ($suggestionChoices as $suggestionToken=>$suggestionLine): ?><option value="<?= self::escape($suggestionToken) ?>"><?= self::escape($suggestionLine) ?></option><?php endforeach; ?>
            </select>
            <p class="small mb-1" id="redirect-suggestion-help">Add a checked address change to the text below. Nothing is saved or published by this step.</p>
            <button class="btn btn-secondary" type="submit" name="action" value="stage_suggestion" formnovalidate formaction="/services/<?= $serviceId ?>/builder/releases#redirect-draft">Add to unsaved redirects</button>
        </div>
        <?php endif; ?>
        <?php if ($canPreviewWebsite): ?><p class="release-edit-state" aria-live="polite"></p><?php endif; ?>
        <label for="redirect-rules"><?= $stale ? 'Your unsaved redirects' : 'Same-site redirects' ?></label>
        <textarea class="form-control" id="redirect-rules" name="redirects" rows="5" maxlength="8192"<?= $stale ? ' readonly' : ' aria-describedby="redirect-help"' ?>><?= self::escape($rulesText) ?></textarea>
        <?php if (!$stale): ?>
            <p id="redirect-help">Enter one rule per line, such as <code>/old-page -&gt; /new-page</code>. Use up to 20 rules and five hops on this website. Avoid loops, reserved paths and existing page addresses.</p>
        <?php endif; ?>
        <?php if ($canPlanPages): ?>
            <?php require __DIR__ . '/../../views/customer/partials/builder-release-page-choices.php'; ?>
        <?php else: ?>
        <fieldset<?= $stale ? ' disabled' : '' ?>><legend>Pages to leave out of the next release</legend><p>Editor drafts are retained. A removed address needs a redirect to a remaining public page if old links should continue working.</p>
        <?php foreach ($savedPages as $page): ?><label class="d-block"><input type="checkbox" name="omitted[]" value="<?= self::escape((string) $page['id']) ?>" <?= in_array($page['id'], $omitted, true) ? 'checked' : '' ?>> Leave out <?= self::escape($page['title']) ?> (<?= self::escape($page['slug']) ?>)</label><?php endforeach; ?></fieldset>
        <?php endif; ?>
        <?php if (!$stale): ?>
        <button class="btn btn-primary" type="submit" name="action" value="save" formnovalidate>Save redirect draft</button>
        <?php if (($selectedId ?? null) !== null && $selected_error === null): ?>
            <?php require __DIR__ . '/../../views/customer/partials/builder-redirect-restore.php'; ?>
        <?php else: ?>
            <p class="text-muted small mb-0">There is no verified selected release to restore from. Your saved redirect draft is still editable.</p>
        <?php endif; ?>
        <?php endif; ?>
    </form>
    </details>
    <details class="release-review-advanced" id="release-history"><summary>Previous releases and withdrawal</summary>
        <p>Return to preserved files or remove the current selection. These actions leave your current editor drafts in place.</p>
    <?php if ($releases !== []): ?><form class="site-builder-release-stage" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <h2>Return to a verified release</h2><p>Rollback selects the preserved files and redirects together. It does not replace editor drafts. Changed ownership, origin or invalid bytes block selection.</p>
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) $draftRevision) ?>">
        <label for="release-choice">Release</label><select id="release-choice" class="form-select" name="release" required><option value="" disabled selected>Choose a prior release</option><?php foreach ($releases as $release): ?><option value="<?= self::escape($release['id']) ?>"><?= self::escape($release['created_at'] . ' · ' . substr($release['id'], 0, 12)) ?></option><?php endforeach; ?></select>
        <label><input type="checkbox" name="confirm" value="1" required> I approve selecting this previous release.</label><button type="submit" name="action" value="rollback" class="btn btn-outline-primary">Select previous release</button>
    </form><?php endif; ?>
    <?php if ($selectedId !== null): ?><form class="site-builder-release-stage" method="post" action="/services/<?= self::escape((string) $serviceId) ?>/builder/releases">
        <h2>Withdraw selected release</h2><p>This removes the release selection. It preserves drafts and release history.</p>
        <?= CsrfToken::input() ?><input type="hidden" name="revision" value="<?= self::escape((string) $draftRevision) ?>">
        <label><input type="checkbox" name="confirm" value="1" required> I approve withdrawing this release.</label><button name="action" value="withdraw" type="submit" class="btn btn-outline-secondary">Withdraw release</button>
    </form><?php endif; ?>
        <?php if ($releases === [] && $selectedId === null): ?><p>There is no selected release or release history yet.</p><?php endif; ?>
    </details>
    <?php if ($selectedId !== null || $candidateId !== null): ?><details class="release-review-advanced"><summary>Release identifiers</summary><dl><?php if ($selectedId !== null): ?><dt>Selected release</dt><dd><code><?= self::escape($selectedId) ?></code></dd><?php endif; ?><?php if ($candidateId !== null): ?><dt>Reviewed release</dt><dd><code><?= self::escape($candidateId) ?></code></dd><?php endif; ?></dl></details><?php endif; ?>
</div>
<?php
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }

    /** @return array<array-key,mixed> */
    private static function map(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }

    private static function integer(mixed $value): int
    {
        return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : 0);
    }

    /** @return array<array-key,mixed>|null */
    private static function decode(?string $json): ?array
    {
        if ($json === null) {
            return null;
        }
        /** @var mixed $value */
        $value = json_decode($json, true);
        return is_array($value) ? $value : null;
    }

    /** @return list<int> */
    private static function omissions(string $json): array
    {
        $ids = [];
        $decoded = self::decode($json) ?? [];
        foreach (array_keys($decoded) as $key) {
            if (is_int($decoded[$key]) && $decoded[$key] > 0) {
                $ids[] = $decoded[$key];
            }
        }
        return $ids;
    }

    /** @return list<array{id:int,title:string,slug:string,current_revision_id:int,prior_for_comparison:?int}> */
    private static function savedPages(mixed $value, bool $compare): array
    {
        $pages = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($row['id'] ?? null);
            if ($id < 1 || !is_string($row['title'] ?? null) || !is_string($row['slug'] ?? null)) {
                throw new RuntimeException('A saved release page could not be checked.');
            }
            $prior = null;
            if ($compare && BuilderPageVersion::fromPage([
                'is_published' => $row['is_published'] ?? null,
                'current_revision_id' => $row['current_revision_id'] ?? null,
                'published_revision_id' => $row['published_revision_id'] ?? null,
            ]) === BuilderPageVersion::Changed) {
                // A checked release can include member pages. Only offer the
                // owner a text comparison when both revisions are public copy.
                try {
                    BuilderPageAccess::publicSchema($row['current_content_json'] ?? null);
                    BuilderPageAccess::publicSchema($row['published_content_json'] ?? null);
                    $prior = BuilderPageVersion::revision($row['published_revision_id'] ?? null);
                } catch (RuntimeException) {
                    // Keep the existing review and preview for restricted pages.
                }
            }
            $pages[] = ['id' => $id, 'title' => $row['title'], 'slug' => $row['slug'],
                'prior_for_comparison' => $prior,
                'current_revision_id' => self::integer($row['current_revision_id'] ?? null)];
        }
        return $pages;
    }

    /** @return array<int,array{path:string,revision:int}> */
    private static function bindings(mixed $value, ?string $idField, string $revisionField): array
    {
        $bindings = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($idField === null ? $key : ($row[$idField] ?? null));
            if ($id > 0 && is_string($row['path'] ?? null)) {
                $bindings[$id] = ['path' => $row['path'], 'revision' => self::integer($row[$revisionField] ?? null)];
            }
        }
        return $bindings;
    }

    /** @return array<string,string> */
    private static function redirects(mixed $value): array
    {
        $redirects = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            if (is_string($row['from'] ?? null) && is_string($row['to'] ?? null)) {
                $redirects[$row['from']] = $row['to'];
            }
        }
        return $redirects;
    }

    /** @return list<string> */
    private static function strings(mixed $value): array
    {
        return array_values(array_filter(self::map($value), is_string(...)));
    }

    /** @return array<string,string> */
    private static function choices(mixed $value): array
    {
        $choices = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $token) {
            if (is_string($token) && is_string($rows[$token])) {
                $choices[$token] = $rows[$token];
            }
        }
        return $choices;
    }

    /** @return list<array{id:string,created_at:string}> */
    private static function releases(mixed $value): array
    {
        $releases = [];
        $rows = self::map($value);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            if (is_string($row['id'] ?? null) && is_string($row['created_at'] ?? null)) {
                $releases[] = ['id' => $row['id'], 'created_at' => $row['created_at']];
            }
        }
        return $releases;
    }

    /** @return array{complete:bool,hasErrors:bool,issues:list<array{page_id:int,page_title:string,path:string,label:string,destination:string,reason:string,repair:string,optional:bool,block:?int,text_link:?int}>,scanned_pages:?int}|null */
    private static function report(mixed $value): ?array
    {
        if (!is_array($value)) {
            return null;
        }
        $issues = [];
        $rows = self::map($value['issues'] ?? null);
        foreach (array_keys($rows) as $key) {
            $row = self::map($rows[$key]);
            $id = self::integer($row['page_id'] ?? null);
            if ($id < 1 || !is_string($row['page_title'] ?? null) || !is_string($row['path'] ?? null)
                || !is_string($row['destination'] ?? null) || !is_string($row['reason'] ?? null) || !is_string($row['repair'] ?? null)) {
                return ['complete' => false, 'hasErrors' => true, 'issues' => $issues, 'scanned_pages' => null];
            }
            $position = self::integer($row['block'] ?? null);
            $phrase = self::integer($row['text_link'] ?? null);
            $issues[] = ['page_id' => $id, 'page_title' => $row['page_title'], 'path' => $row['path'],
                'label' => self::text($row['label'] ?? null) ?? 'Link',
                'optional' => $row['reason'] === BuilderLinkReview::REDIRECT_ADVICE,
                'text_link' => $phrase >= 1 && $phrase <= \App\Services\BuilderInlineText::MAX_RUNS ? $phrase : null,
                'block' => $position >= 1 && $position <= 30 ? $position : null,
                'destination' => $row['destination'], 'reason' => $row['reason'], 'repair' => $row['repair']];
        }
        return ['complete' => ($value['complete'] ?? false) === true,
            'hasErrors' => ($value['errors'] ?? null) !== [] || !is_array($value['issues'] ?? null),
            'issues' => $issues, 'scanned_pages' => is_int($value['scanned_pages'] ?? null) ? $value['scanned_pages'] : null];
    }

    private static function escape(?string $value): string
    {
        return htmlspecialchars($value ?? '', ENT_QUOTES, 'UTF-8');
    }
}
