<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/blog-release-review' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$approval, $article, $authUser, $canEdit, $candidate] = $scope('approval', 'article', 'authUser', 'canEdit', 'candidate');
    [$count, $describeLayout, $details, $entry, $freshReviewPath] = $scope('count', 'describeLayout', 'details', 'entry', 'freshReviewPath');
    [$item, $layout, $message, $name, $notice] = $scope('item', 'layout', 'message', 'name', 'notice');
    [$path, $photoId, $photoPath, $plan, $planPath] = $scope('path', 'photoId', 'photoPath', 'plan', 'planPath');
    [$previewPath, $review, $reviewPath, $reviewPhotos, $rollback] = $scope('previewPath', 'review', 'reviewPath', 'reviewPhotos', 'rollback');
    [$schedule, $scheduleApproval, $scheduleReviewReason, $service, $servicePath] = $scope('schedule', 'scheduleApproval', 'scheduleReviewReason', 'service', 'servicePath');
    [$siteNavCurrentAttribute] = $scope('siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $topic, $version, $website, $websiteAppearance] = $scope('siteNavigationSection', 'topic', 'version', 'website', 'websiteAppearance');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php
$servicePath = '/services/' . (int) $service['id'];
$previewPath = $servicePath . '/articles/' . (int) $article['id'] . '/preview';
$planPath = $servicePath . '/articles/time-preview?article=' . (int) $article['id'];
$candidate = $review['candidate'] ?? null;
$schedule = $review['schedule'] ?? null;
$plan = $review['schedulePlan'] ?? null;
$describeLayout = static function (?array $layout): string {
    if ($layout === null) {
        return 'Original saved appearance';
    }
    $name = \App\Services\BlogLayoutSnapshot::LABELS[$layout['layout']] ?? 'Unrecognized layout';
    $version = $layout['revision'] === 0 ? 'Default layout' : 'Layout version ' . $layout['revision'];
    $details = $layout['showDetails'] ? 'Author and topic shown' : 'Author and topic hidden';
    return $name . ' · ' . $version . ' · ' . $details;
};
?>
<div class="site-workspace">
    <p><?= e($website['name']) ?></p>
    <h1><?= $rollback ? 'Review a previous Blog release' : 'Review Blog release' ?></h1>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <div class="article-actions">
        <a class="site-link" href="<?= e($previewPath) ?>">Back to saved draft preview</a>
        <?php if (!$rollback && $review !== null): ?>
            <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout') ?>">Edit saved Blog layout</a>
        <?php endif; ?>
        <?php if ($rollback || $review === null): ?><a class="site-link" href="<?= e($freshReviewPath ?? $reviewPath) ?>">Open a fresh release review</a><?php endif; ?>
    </div>
    <p>Select the Blog release you want your website to use. Live delivery requires a separate hosting check.</p>
    <?php if ($notice !== null): ?><p class="article-notice" role="alert"><?= e($notice) ?></p><?php endif; ?>
    <?php if ($review !== null): ?>
        <section class="mb-4" aria-labelledby="current-blog-release">
            <h2 class="h4" id="current-blog-release">Selected release</h2>
            <?php if ($review['current'] === null): ?><p>Choose a checked release to start publishing your Blog.</p>
            <?php else: ?>
                <p><code><?= e(substr($review['current'], 0, 12)) ?></code> · <?= e(match ($review['currentState']) {
                    'verified' => 'Verified against the selected website release',
                    'builder-changed' => 'Held because the selected website release changed',
                    default => 'Could not be verified',
                }) ?></p>
                <?php if ($review['currentState'] === 'verified'): ?>
                    <p><?= e($describeLayout($review['currentLayout'] ?? null)) ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </section>
        <?php if ($schedule !== null && !$rollback): ?>
            <section class="article-notice" aria-labelledby="blog-schedule-status">
                <h2 class="h4" id="blog-schedule-status">Scheduled release</h2>
                <?php if ($schedule['status'] === 'scheduled'): ?>
                    <p><?= ($schedule['dueWaiting'] ?? false) ? 'This release was scheduled for' : 'This release is scheduled for' ?>
                        <time datetime="<?= e($schedule['utc']) ?>"><?= e($schedule['localTime'] !== null
                            ? str_replace('T', ' ', $schedule['localTime']) : str_replace(['T', 'Z'], [' ', ' UTC'], $schedule['utc'])) ?></time>
                        <?php if ($schedule['timezone'] !== null): ?> in <?= e(str_replace('_', ' ', $schedule['timezone'])) ?><?php endif; ?>.
                    </p>
                    <?php if ($schedule['dueWaiting'] ?? false): ?>
                        <p>The planned time has passed, but this release has not been recorded as selected.
                            Check the selected release above before sharing your Blog or changing the planned time.
                            This does not check what visitors can see.</p>
                    <?php endif; ?>
                    <a class="site-link" href="<?= e($planPath) ?>">Change or cancel the planned time</a>
                <?php elseif ($schedule['status'] === 'selected'): ?>
                    <p>The scheduler selected this release<?php if ($schedule['resolved'] !== null): ?> at
                        <time datetime="<?= e($schedule['resolved']) ?>"><?= e(str_replace(['T', 'Z'], [' ', ' UTC'], $schedule['resolved'])) ?></time><?php endif; ?>.</p>
                <?php elseif ($schedule['status'] === 'cancelled'): ?>
                    <p>The planned time was cancelled. Save a new time to schedule another release.</p>
                    <a class="site-link" href="<?= e($planPath) ?>">Plan a publication time</a>
                <?php else: ?>
                    <?php $scheduleReviewReason = match ($schedule['reviewReason'] ?? null) {
                        'plan_changed' => 'The saved publication plan differs from the plan that was approved.',
                        'draft_changed' => 'The current saved draft is a different version from the approved draft.',
                        'selection_changed' => 'The saved Blog release selection changed after this approval.',
                        'candidate_unverified' => 'The prepared Blog release could not be verified during this review.',
                        'candidate_changed' => 'The current prepared release differs from the approved release.',
                        default => null,
                    }; ?>
                    <?php if ($scheduleReviewReason !== null): ?><p><?= e($scheduleReviewReason) ?></p><?php endif; ?>
                    <p>This schedule needs a fresh release review. Check the current release and planned time before scheduling again.</p>
                    <a class="site-link" href="<?= e($planPath) ?>">Review the planned time</a>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($review['blocked'] !== null): ?><p class="article-notice" role="status"><?= e($review['blocked']) ?></p><?php endif; ?>
        <?php if ($candidate !== null): ?>
            <section class="card card-body mb-4" aria-labelledby="candidate-blog-release">
                <h2 class="h4" id="candidate-blog-release"><?= $rollback ? 'Release to restore' : 'Prepared release' ?></h2>
                <p><strong><?= e($candidate['article']['title']) ?></strong> · Article version <?= (int) $candidate['article']['revision'] ?></p>
                <dl>
                    <dt>Blog layout</dt>
                    <dd><?= e($describeLayout($candidate['layout'] ?? null)) ?></dd>
                </dl>
                <?php if (($candidate['websiteAppearance'] ?? null) !== null): ?>
                    <?php $websiteAppearance = $candidate['websiteAppearance']; ?>
                    <details class="article-form mb-3">
                        <summary class="d-flex align-items-center">Published website appearance</summary>
                        <dl class="mb-0">
                            <dt>Site name</dt>
                            <dd><?= e($websiteAppearance['name']) ?></dd>
                            <dt>Accent color</dt>
                            <dd><code><?= e($websiteAppearance['accent']) ?></code></dd>
                            <?php if ($websiteAppearance['footer_text'] !== ''): ?>
                                <dt>Footer</dt>
                                <dd class="text-break"><?= e($websiteAppearance['footer_text']) ?></dd>
                            <?php endif; ?>
                        </dl>
                    </details>
                <?php else: ?>
                    <p>Standard Blog appearance</p>
                <?php endif; ?>
                <details class="article-form mb-3">
                    <summary class="d-flex align-items-center">Read this article version</summary>
                    <?php if ($candidate['article']['summary'] !== ''): ?><p><?= e($candidate['article']['summary']) ?></p><?php endif; ?>
                    <?php if(is_array($candidate['article']['body'])): ?>
                        <link rel="stylesheet" href="/assets/article-body.css?v=structured-body-1">
                        <?php $reviewPhotos=[];foreach($candidate['article']['inlinePhotos'] as $photoId=>$photoPath) {$reviewPhotos[$photoId]=$reviewPath.'?'.http_build_query(['preview_release'=>$candidate['id'],'photo'=>basename($photoPath),'revision'=>$article['revision']]+($rollback?['previous'=>$candidate['id']]:[]));} ?>
                        <div class="article-body-structured"><?= \App\Services\BlogArticleBody::html($candidate['article']['body'],$reviewPhotos,true) ?></div>
                        <p>These inline photos are checked against the exact reviewed release. A changed source requires a fresh review.</p>
                    <?php else: ?><p class="article-preview-body"><?= e($candidate['article']['body']) ?></p><?php endif; ?>
                </details>
                <p>Blog index <code class="text-break"><?= e($candidate['origin'] . '/blog/') ?></code></p>
                <ul>
                    <?php foreach ($candidate['articles'] as $item): ?>
                        <li class="mb-2"><strong><?= e($item['title']) ?></strong> · Version <?= (int) $item['revision'] ?><br>
                            <code class="text-break"><?= e($item['path']) ?></code>
                            <?php if ($item['photo'] !== null): ?><br>Photo <code class="text-break"><?= e($item['photo']) ?></code><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php if (($candidate['topics'] ?? []) !== []): ?>
                    <h3 class="h5">Topic archives</h3>
                    <ul>
                        <?php foreach ($candidate['topics'] as $path => $topic): ?>
                            <?php $count = count($topic['article_ids']); ?>
                            <li class="mb-2"><strong><?= e($topic['label']) ?></strong> · <?= $count ?> <?= $count === 1 ? 'article' : 'articles' ?><br>
                                <code class="text-break"><?= e($path) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($approval !== null): ?>
                    <form class="blog-release-confirmation" method="post" action="<?= e($reviewPath) ?>">
                        <?= csrf_input() ?>
                        <input type="hidden" name="approval" value="<?= e($approval) ?>">
                        <label class="d-flex gap-2 align-items-start py-2 mb-2" for="blog-release-confirm">
                            <input class="form-check-input flex-shrink-0" id="blog-release-confirm" type="checkbox" name="confirm" value="1" required>
                            <span><?= $rollback ? 'I reviewed this previous release and want to select it again.' : 'I reviewed the layout, article versions and addresses in this release.' ?></span>
                        </label>
                        <button type="submit" class="btn btn-primary"><?= $rollback ? 'Restore previous release' : 'Select checked release' ?></button>
                    </form>
                <?php else: ?><p>This release is already selected.</p><?php endif; ?>
                <?php if (($scheduleApproval ?? null) !== null && $plan !== null): ?>
                    <details class="article-form mt-3">
                        <summary class="d-flex align-items-center">Schedule for the planned time</summary>
                        <p><strong><?= e(str_replace('T', ' ', $plan['localTime'])) ?></strong> in <strong><?= e(str_replace('_', ' ', $plan['timezone'])) ?></strong>
                            (<time datetime="<?= e($plan['utc']) ?>"><?= e($plan['utc']) ?></time>).</p>
                        <p>The scheduler can select this exact release on or after that time. Changes to the draft, layout, or selected release require a fresh review.</p>
                        <form class="blog-release-confirmation" method="post" action="<?= e($reviewPath) ?>">
                            <?= csrf_input() ?>
                            <input type="hidden" name="approval" value="<?= e($scheduleApproval) ?>">
                            <input type="hidden" name="release_action" value="schedule">
                            <label class="d-flex gap-2 align-items-start py-2 mb-2" for="blog-schedule-confirm">
                                <input class="form-check-input flex-shrink-0" id="blog-schedule-confirm" type="checkbox" name="confirm" value="1" required>
                                <span>I approve this release for the planned time.</span>
                            </label>
                            <button type="submit" class="btn btn-primary">Schedule release</button>
                        </form>
                    </details>
                <?php endif; ?>
            </section>
        <?php endif; ?>
        <?php if ($review['history'] !== []): ?>
            <section class="mt-4" aria-labelledby="blog-release-history">
                <h2 class="h4" id="blog-release-history">Recent checked releases</h2>
                <ul>
                    <?php foreach ($review['history'] as $entry): ?>
                        <li><code><?= e(substr($entry['id'], 0, 12)) ?></code> · <?= e($entry['created_at']) ?>
                            <?php if ($entry['id'] === $review['current']): ?> · Selected
                            <?php else: ?><a class="site-link" href="<?= e($reviewPath . '?previous=' . $entry['id']) ?>">Review release <?= e(substr($entry['id'], 0, 12)) ?></a><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
<style>
.blog-release-confirmation label, .blog-release-confirmation button { min-height: 44px; }
.blog-release-confirmation :focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
.site-workspace summary:focus-visible { outline: 3px solid #124a83; outline-offset: 3px; }
</style>
