<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-preview' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$approvalInboxMode, $approvalLabels, $article, $articleBase, $articleListReturnPath, $articleDraftListContext] = $scope('approvalInboxMode', 'approvalLabels', 'article', 'articleBase', 'articleListReturnPath', 'articleDraftListContext');
    [$articlePlannerReturnPath] = $scope('articlePlannerReturnPath');
    [$authUser, $blogAccent, $blogLayout, $builderPath, $canEdit] = $scope('authUser', 'blogAccent', 'blogLayout', 'builderPath', 'canEdit');
    [$chronicleLayout, $collision, $content, $count, $counts] = $scope('chronicleLayout', 'collision', 'content', 'count', 'counts');
    [$draftPath, $dueCount, $entries, $entry, $featurePhoto] = $scope('draftPath', 'dueCount', 'entries', 'entry', 'featurePhoto');
    [$inboxBase, $inlinePhotos, $label, $magazineLayout, $message] = $scope('inboxBase', 'inlinePhotos', 'label', 'magazineLayout', 'message');
    [$needsAttention, $nextAfter, $notice, $pagePaths, $photo] = $scope('needsAttention', 'nextAfter', 'notice', 'pagePaths', 'photo');
    [$photoPath, $query, $reason, $releaseCheck, $releaseReviewAvailable] = $scope('photoPath', 'query', 'reason', 'releaseCheck', 'releaseReviewAvailable');
    [$selectedAsset, $service, $servicePath, $showDetails, $siteNavCurrentAttribute] = $scope('selectedAsset', 'service', 'servicePath', 'showDetails', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $state, $total, $uncheckablePageId, $website] = $scope('siteNavigationSection', 'state', 'total', 'uncheckablePageId', 'website');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php if (!empty($approvalInboxMode)): ?>
<?php
$articleBase = '/services/' . (int)$service['id'] . '/articles';
$inboxBase = $articleBase . '?view=approvals';
$approvalLabels = ['all'=>'All records','pending'=>'Pending records','needs_review'=>'Needs review',
    'cancelled'=>'Cancelled or unavailable plan','selected'=>'Selection recorded','due'=>'Time reached'];
?>
<div class="site-workspace">
<header class="site-module-header"><div><p class="site-module-eyebrow"><?= e($website['name']) ?></p><h1>Recorded release approvals</h1><p class="site-module-description">Review saved approval records and the drafts they refer to.</p></div></header>
<?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
<p class="article-notice"><strong>These are saved approval records, not proof of live publication.</strong>
A pending record still needs the existing publication checks and processing. A recorded selection can be replaced by a later release.
Opening this page does not publish, create an approval, or run a job.</p>
<p><a class="site-link" href="<?= e($articleBase) ?>">Back to saved drafts</a></p>
<?php if ($notice !== ''): ?><p class="article-notice" role="alert"><?= e($notice) ?></p><?php endif; ?>
<form class="site-filter-toolbar" method="get" action="<?= e($articleBase) ?>" aria-label="Filter recorded approvals">
<input type="hidden" name="view" value="approvals">
<div class="site-filter-field"><label for="approval-state">Recorded state</label><select class="form-select" id="approval-state" name="state">
<?php foreach ($approvalLabels as $state=>$label): ?><option value="<?= e($state) ?>"<?= $query->state===$state ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="site-filter-field"><label for="approval-title">Saved title contains</label><input class="form-control" id="approval-title" name="q" type="search" maxlength="80" value="<?= e($query->title) ?>"></div>
<div class="site-filter-field"><label for="approval-topic">Exact saved topic (optional)</label><input class="form-control" id="approval-topic" name="topic" maxlength="80" value="<?= e($query->topic ?? '') ?>" aria-describedby="approval-topic-help"></div>
<div class="site-module-actions"><button class="btn btn-outline-primary" type="submit">Show approval records</button><a class="site-link" href="<?= e($inboxBase) ?>">Clear filters</a></div>
<p class="small mb-0" id="approval-topic-help">Use the spelling, accents and capitalization in the current saved draft.</p>
</form>
<nav class="article-actions" aria-label="Recorded approval states">
<?php foreach ($counts + ['due'=>$dueCount] as $state=>$count): ?><a class="site-link" href="<?= e($query->url((int)$service['id'],['state'=>$state,'after'=>null])) ?>"><?= e($approvalLabels[$state]) ?> (<?= (int)$count ?>)</a><?php endforeach; ?>
</nav>
<p><?= (int)$total ?> matching records. Showing <?= count($entries) ?>, up to 50 per page, ordered by recorded UTC time and article.
Counts use your title and topic filters before paging. Labels and topics come from current saved drafts.</p>
<?php if ($query->state === 'due'): ?><p>These records are still pending and their recorded time has been reached. Processing and live publication are not confirmed.</p><?php endif; ?>
<?php if ($entries === []): ?>
<div class="article-notice site-empty-state"><p>No matching approval records are on this page. Choose another state, clear filters or return to the first page.</p>
<p>A private time plan alone does not create a release approval. Open a saved draft preview to find the release review when it is available for this website.</p>
<a class="site-link" href="<?= e($query->url((int)$service['id'],['after'=>null])) ?>">First approval page</a></div>
<?php endif; ?>
<div class="d-grid gap-3">
<?php foreach ($entries as $entry): ?>
<article class="message-card" style="overflow-wrap:anywhere" aria-labelledby="approval-title-<?= (int)$entry['id'] ?>">
<h2 class="h4" id="approval-title-<?= (int)$entry['id'] ?>"><?= e($entry['title']) ?></h2>
<p><strong><?= e($approvalLabels[$entry['state']]) ?></strong></p>
<p>Approved saved version <?= (int)$entry['articleRevision'] ?> · Current saved version <?= (int)$entry['currentRevision'] ?> · Recorded plan version <?= (int)$entry['planVersion'] ?></p>
<p>Recorded time: <time datetime="<?= e($entry['utc']) ?>"><?= e($entry['utc']) ?></time></p>
<?php if ($entry['localTime'] !== null): ?><p>Matching saved plan: <?= e(str_replace('T',' ',$entry['localTime'])) ?> in <?= e($entry['timezone']) ?>.</p><?php endif; ?>
<?php if ($entry['topic'] !== ''): ?><p>Current topic: <?= e($entry['topic']) ?></p><?php endif; ?>
<?php if ($entry['due']): ?><p class="article-notice">The recorded time has been reached. Processing and live publication are not confirmed by this record.</p><?php endif; ?>
<?php if ($entry['reasons'] !== []): ?><ul><?php foreach ($entry['reasons'] as $reason): ?><li><?= e($reason) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($entry['resolved'] !== null): ?><p>Record updated: <time datetime="<?= e($entry['resolved']) ?>"><?= e($entry['resolved']) ?></time></p><?php endif; ?>
<?php if ($entry['state'] === 'selected'): ?><p>A selection was recorded. This does not verify the current selected release or the live website.</p><?php endif; ?>
<div class="article-actions"><a class="site-link" href="<?= e($articleBase . '/' . (int)$entry['id'] . '/preview') ?>" aria-label="Review saved draft: <?= e($entry['title']) ?>">Review saved draft</a>
<a class="site-link" href="<?= e($articleBase . '/time-preview?article=' . (int)$entry['id']) ?>" aria-label="Check time plan: <?= e($entry['title']) ?>">Check time plan</a></div>
</article>
<?php endforeach; ?>
</div>
<nav class="article-actions" aria-label="Recorded approval pages">
<?php if ($nextAfter !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'],['after'=>$nextAfter])) ?>">More approval records</a><?php endif; ?>
<?php if ($query->after !== null): ?><a class="site-link" href="<?= e($query->url((int)$service['id'],['after'=>null])) ?>">First approval page</a><?php endif; ?>
</nav>
</div>

<?php else: ?>
<?php
$content = (array) ($article['content'] ?? []);
$photo = $selectedAsset ?? null;
$photoPath = is_array($photo) ? (string) ($photo['public_path'] ?? '') : '';
if (!preg_match('~^/[A-Za-z0-9/_.,-]+$~D', $photoPath) || str_starts_with($photoPath, '//') || str_contains($photoPath, '..')) {
    $photoPath = '';
}
$featurePhoto = ($blogLayout['layout'] ?? 'reading') === 'feature' && $photoPath !== '';
$showDetails = $blogLayout['showDetails'] ?? true;
$servicePath = '/services/' . (int) $service['id'];
?>
<div class="site-workspace article-preview-workspace">
    <header class="site-module-header">
        <div>
            <p class="site-module-eyebrow"><?= e((string) $website['name']) ?></p>
            <h1>Preview saved draft</h1>
            <p class="site-module-description"><strong>Private preview.</strong> Saved version <?= (int)$article['revision'] ?>. Save newer edits before refreshing this preview.</p>
        </div>
        <div class="site-module-actions">
            <?php if (isset($articlePlannerReturnPath)): ?>
                <a class="site-link" href="<?= e($articlePlannerReturnPath) ?>">Back to editorial planner</a>
            <?php else: ?>
                <a class="site-link" href="<?= e($articleListReturnPath ?? $servicePath . '/articles') ?>">Back to saved drafts</a>
            <?php endif; ?>
            <a class="btn <?= ($releaseReviewAvailable ?? false) ? 'btn-outline-primary' : 'btn-primary' ?>" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . ($articleDraftListContext ?? '')) ?>">Back to draft</a>
            <?php if ($releaseReviewAvailable ?? false): ?>
                <a class="btn btn-primary" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . '/release') ?>">Review Blog release</a>
            <?php endif; ?>
        </div>
    </header>
    <?php require __DIR__ . '/partials/site-navigation.php'; require __DIR__ . '/partials/article-style.php'; ?>
    <p class="site-module-help">This preview does not publish your article. A release review checks the saved articles before any publication step.</p>

    <?php if (($canEdit ?? false) && isset($blogLayout['layout'])): ?>
        <p class="article-actions">
            <span>Blog layout · <?= e(\App\Services\BlogLayoutSnapshot::LABELS[$blogLayout['layout']] ?? 'Saved style') ?></span>
            <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout?story=' . (int) $article['id']) ?>">Try layouts with this story</a>
        </p>
    <?php endif; ?>

    <?php if (isset($releaseCheck)): ?>
        <?php
        $pagePaths = $releaseCheck['pagePaths'];
        $collision = $pagePaths['collision'] ?? null;
        $uncheckablePageId = $pagePaths['uncheckablePageId'] ?? null;
        $needsAttention = $releaseCheck['missingBody'] || $releaseCheck['reservedSlug']
            || $pagePaths === null || $collision !== null || $uncheckablePageId !== null;
        $draftPath = $servicePath . '/articles/' . (int) $article['id'];
        $builderPath = $servicePath . '/builder';
        ?>
        <details class="mb-4"<?= $needsAttention ? ' open' : '' ?>>
            <summary>Checks for this saved draft</summary>
            <p class="mt-2">Saved revision <?= e((string) $article['revision']) ?>. Checks cover article text, reserved web addresses, and existing Builder page addresses under <code>/blog</code>. Hosting files and live publication need a separate check.</p>
            <?php if ($needsAttention): ?>
                <ul class="d-grid gap-2">
                    <?php if ($releaseCheck['missingBody']): ?>
                        <li>Add article text. <a href="<?= e($draftPath . '#article-body') ?>">Edit the article body</a></li>
                    <?php endif; ?>
                    <?php if ($releaseCheck['reservedSlug']): ?>
                        <li>The web address <code><?= e((string) $content['slug']) ?></code> is reserved. <a href="<?= e($draftPath . ($articleDraftListContext ?? '') . '#article-web-address') ?>">Choose another article web address</a></li>
                    <?php endif; ?>
                    <?php if ($collision !== null): ?>
                        <li>A website page already uses <code class="text-break"><?= e($collision['path']) ?></code>. <a href="<?= e($builderPath . '/pages/' . $collision['id']) ?>">Review the conflicting page</a></li>
                    <?php endif; ?>
                    <?php if ($uncheckablePageId !== null): ?>
                        <li>A stored page address could not be checked. <a href="<?= e($builderPath . '/pages/' . $uncheckablePageId) ?>">Review that page address</a></li>
                    <?php endif; ?>
                    <?php if ($pagePaths === null): ?>
                        <li>Builder page addresses could not be checked. <a href="<?= e($builderPath) ?>">Review pages in Edit website</a></li>
                    <?php endif; ?>
                </ul>
            <?php else: ?>
                <p>No issues found in these checks.</p>
            <?php endif; ?>
        </details>
    <?php endif; ?>

    <?php $magazineLayout = ($blogLayout['layout'] ?? 'reading') === 'magazine'; $chronicleLayout = ($blogLayout['layout'] ?? 'reading') === 'chronicle'; ?>
    <?php $lookbookLayout = ($blogLayout['layout'] ?? 'reading') === 'lookbook'; ?>
    <?php if ($lookbookLayout): ?><style><?= \App\Services\BlogLookbookLayout::styles() ?></style><?php endif; ?>
    <?php if ($magazineLayout): ?><style><?= \App\Services\BlogMagazineLayout::styles() ?></style><?php endif; ?>
    <?php if ($chronicleLayout): ?><style><?php readfile(dirname(__DIR__, 2) . '/public/assets/blog-chronicle.css'); ?></style><?php endif; ?>
    <article class="article-draft-preview<?= $magazineLayout ? ' blog-article-magazine' : '' ?><?= $chronicleLayout ? ' blog-article-chronicle' : '' ?><?= $lookbookLayout ? ' blog-article-lookbook' : '' ?>" style="border-top:4px solid <?= e($blogAccent ?? '#124a83') ?><?php if ($lookbookLayout): ?>;--blog-accent:<?= e($blogAccent ?? '#124a83') ?><?php endif; ?>">
        <div class="article-preview-intro<?= $featurePhoto ? ' article-preview-intro-feature' : '' ?><?= $magazineLayout ? ' blog-magazine-intro' : '' ?><?= $chronicleLayout ? ' blog-chronicle-intro' : '' ?><?= $lookbookLayout ? ' blog-lookbook-intro' : '' ?>">
            <div>
                <h2><?= e((string) ($content['title'] ?? '')) ?></h2>
                <?php if ($showDetails && ($content['author_name'] ?? '') !== ''): ?>
                    <p>By <?= e((string) $content['author_name']) ?></p>
                <?php endif; ?>
                <?php if ($showDetails && ($content['category'] ?? '') !== ''): ?>
                    <p>Topic: <a class="blog-topic-link" href="<?= e($servicePath . '/builder/blog-layout/preview?topic=' . rawurlencode($content['category'])) ?>"><?= e($content['category']) ?></a></p>
                <?php endif; ?>
            </div>
            <?php if ($photoPath !== ''): ?>
                <img class="article-photo" src="<?= e($photoPath) ?>" alt="<?= e((string) ($content['alt_text'] ?? $photo['alt_text'] ?? '')) ?>">
            <?php endif; ?>
        </div>
        <?php if (($content['summary'] ?? '') !== ''): ?><p><?= e((string) $content['summary']) ?></p><?php endif; ?>
        <?php if(is_array($content['body']??null)): ?><link rel="stylesheet" href="/assets/article-body.css?v=structured-body-1"><?php endif; ?>
        <div class="<?= is_array($content['body']??null)?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($content['body']??'', $inlinePhotos??[]) ?></div>
    </article>
    <details class="site-module-help">
        <summary>Plan and review publication</summary>
        <div class="article-actions">
            <a class="site-link" href="<?= e($servicePath . '/articles/time-preview?article=' . (int) $article['id']) ?>">Plan a publication time</a>
            <a class="site-link" href="<?= e($servicePath . '/articles/planner') ?>">Open editorial planner</a>
            <a class="site-link" href="<?= e($servicePath . '/articles?view=approvals') ?>">Recorded release approvals</a>
        </div>
        <p>A saved time plan or approval record does not confirm live publication. Use the existing release review when it is available for this website.</p>
    </details>
    <details class="site-module-help">
        <summary>Export, reuse and saved versions</summary>
        <div class="article-actions">
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . '/download') ?>">Download latest saved text</a>
            <a class="site-link" href="<?= e($servicePath . '/articles/new?from_article=' . (int)$article['id'] . '&from_version=' . (int)$article['revision']) ?>" target="_blank" rel="noopener">Start another article from this saved draft (new tab)</a>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int)$article['id'] . '?versions=latest#article-saved-versions') ?>">Review saved versions</a>
        </div>
    </details>
    <details class="site-module-help">
        <summary>Blog appearance</summary>
        <div class="article-actions">
            <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout/preview') ?>">Preview article list</a>
            <a class="site-link" href="<?= e($servicePath . '/builder/blog-layout') ?>">Change Blog layout</a>
        </div>
    </details>
    <details class="mt-4">
        <summary>Search appearance preview</summary>
        <div class="article-listing-copy">
            <?php if (!\App\Services\BlogReleaseRenderer::isReservedArticleSlug((string) $content['slug'], checked: true)): ?>
                <bdi class="article-listing-url" dir="ltr"><?= e('/blog/' . $content['slug'] . '/') ?></bdi>
            <?php endif; ?>
            <strong dir="auto"><?= e((string) (($content['seo_title'] ?? '') ?: ($content['title'] ?? ''))) ?></strong>
            <p dir="auto"><?= e((string) (($content['seo_description'] ?? '') ?: ($content['summary'] ?? ''))) ?></p>
        </div>
        <p>Search engines may display these details differently.</p>
        <?php if ($canEdit ?? false): ?>
            <a class="site-link" href="<?= e($servicePath . '/articles/' . (int) $article['id'] . ($articleDraftListContext ?? '') . '#article-web-address') ?>">Edit address and search details</a>
        <?php endif; ?>
    </details>
</div>

<?php endif; ?>
