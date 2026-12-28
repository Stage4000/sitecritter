<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-version' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$article, $authUser, $base, $canEdit, $canRestore] = $scope('article', 'authUser', 'base', 'canEdit', 'canRestore');
    [$changedFields, $comparisonLabels, $content, $currentArticleContent, $currentRevision] = $scope('changedFields', 'comparisonLabels', 'content', 'currentArticleContent', 'currentRevision');
    [$field, $inlinePhotos, $key, $label, $message] = $scope('field', 'inlinePhotos', 'key', 'label', 'message');
    [$notice, $photo, $photoPath, $selectedAsset, $service] = $scope('notice', 'photo', 'photoPath', 'selectedAsset', 'service');
    [$siteNavCurrentAttribute, $siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup] = $scope('siteNavCurrentAttribute', 'siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup');
    [$siteNavLabel, $siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection] = $scope('siteNavLabel', 'siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection');
    [$siteNavigationBase, $siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems] = $scope('siteNavigationBase', 'siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems');
    [$siteNavigationLinks, $siteNavigationSection, $sourcePhotoUnavailable, $sourceRevision, $website] = $scope('siteNavigationLinks', 'siteNavigationSection', 'sourcePhotoUnavailable', 'sourceRevision', 'website');
    [$sourceCoverUnavailable, $sourceInlinePhotosUnavailable] = $scope('sourceCoverUnavailable', 'sourceInlinePhotosUnavailable');
    [$workspaceArticleIndex, $workspaceBuilderEditor, $workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex] = $scope('workspaceArticleIndex', 'workspaceBuilderEditor', 'workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex');
    [$workspaceProductsIndex, $workspaceSection] = $scope('workspaceProductsIndex', 'workspaceSection');
}
?><?php $content=(array)$article['content'];$base='/services/'.(int)$service['id'].'/articles/'.(int)$article['id'];$photo=$selectedAsset??null;$photoPath=is_array($photo)?(string)($photo['public_path']??''):'';if(!preg_match('~^/[A-Za-z0-9/_.,-]+$~D',$photoPath)||str_starts_with($photoPath,'//')||str_contains($photoPath,'..')){$photoPath='';} ?>
<div class="site-workspace article-version-review"><p><?= e($website['name']) ?></p><h1>Review saved version <?= e((string)$sourceRevision) ?></h1>
<p class="text-muted mb-1">Article #<?= (int) $article['id'] ?></p>
<p class="fw-semibold text-break"><?= e((string) $content['title']) ?></p>
<?php require __DIR__.'/partials/site-navigation.php';require __DIR__.'/partials/article-style.php'; ?>
<style>
.article-version-review .article-version-comparison { overflow-wrap: anywhere; container: article-version-comparison / inline-size; }
.article-version-review .article-version-index,
.article-version-review .article-version-field {
    border: 1px solid var(--dash-edge, var(--bs-border-color));
    border-radius: .75rem;
    background: var(--dash-surface, var(--bs-body-bg));
    color: var(--dash-ink, var(--bs-body-color));
}
.article-version-review .article-version-index { padding: 1rem; }
.article-version-review .article-version-index .site-link,
.article-version-review .article-version-field .site-link {
    display: inline-flex; align-items: center; min-height: 44px; max-width: 100%; padding-block: .35rem;
}
.article-version-review .article-version-index ul { display: flex; flex-wrap: wrap; gap: .25rem 1rem; }
.article-version-review .article-version-values {
    display: grid; grid-template-columns: minmax(0, 1fr); gap: .75rem; margin-bottom: 1rem;
}
.article-version-review .article-version-values > div {
    min-width: 0; padding: .85rem; border-radius: .5rem;
    background: var(--dash-subtle, var(--bs-tertiary-bg));
}
.article-version-review .article-version-values dd { margin-bottom: 0; }
.article-version-review .article-version-values img { max-width: 100%; height: auto; }
.article-version-review :is(.article-version-field, #article-version-changes) { scroll-margin-top: 1rem; }
.article-version-review :is(.article-version-comparison summary, .article-version-comparison a, .article-version-field, #article-version-changes):focus-visible,
.article-version-review :is(.article-version-field, #article-version-changes):target {
    outline: 3px solid var(--dash-action, var(--bs-emphasis-color)); outline-offset: 3px;
}
@media (min-width: 48rem) {
    @container article-version-comparison (min-width: 20rem) {
        .article-version-review .article-version-values { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }
}
@container article-version-comparison (max-width: 9rem) {
    .article-version-review .article-version-field.p-3 { padding-inline: 8px !important; }
    .article-version-review .article-version-values > div { padding-inline: 8px; }
}
@media (forced-colors: active) {
    .article-version-review :is(.article-version-index, .article-version-field, .article-version-values > div) { border: 1px solid CanvasText; }
}
</style>
<?php if(is_array($content['body']??null)||is_array($currentArticleContent['body']??null)): ?><link rel="stylesheet" href="/assets/article-body.css?v=structured-body-1"><?php endif; ?>
<p><strong>Private saved-version review.</strong> Opening this page does not change your current draft or verify what is published.</p>
<?php if($sourceRevision===$currentRevision): ?><p><strong>This is your current saved draft.</strong> There is nothing to restore from this version.</p><?php endif; ?>
<?php if($notice!==''): ?><div class="article-notice" role="alert"><?= e($notice) ?></div><?php endif; ?>
<a class="site-link" href="<?= e($base) ?>">Open current draft (last loaded: version <?= e((string)$currentRevision) ?>)</a>
<p><a class="site-link" href="<?= e('/services/' . (int)$service['id'] . '/articles/new?from_article=' . (int)$article['id'] . '&from_version=' . (int)$sourceRevision) ?>" target="_blank" rel="noopener">Start another article from this saved version (new tab)</a></p>
<?php if(isset($currentArticleContent)): ?>
<?php
$comparisonLabels=['title'=>'Title','body'=>'Article text','summary'=>'Summary','author_name'=>'Author','category'=>'Topic','slug'=>'Web address','seo_title'=>'Search title','seo_description'=>'Search description','alt_text'=>'Photo description','asset_id'=>'Image choice'];
$changedFields=[];
foreach($comparisonLabels as $field=>$label){if(($content[$field]??null)!==($currentArticleContent[$field]??null)){$changedFields[$field]=$label;}}
?>
<details class="my-4 article-version-comparison" aria-labelledby="article-version-comparison-heading">
    <summary id="article-version-comparison-heading" style="min-height:48px">Compare with current saved draft</summary>
    <p>Compared with saved draft version <?= (int)$currentRevision ?> loaded when you opened this page. Unsaved editor changes are not included. Reviewing this comparison does not restore or publish anything.</p>
    <?php if($changedFields===[]): ?><p>No saved field differences were found.</p><?php else: ?>
        <nav class="article-version-index mb-3" aria-label="Changed saved fields">
            <h2 class="h5 mb-1" id="article-version-changes" tabindex="-1"><?= count($changedFields) ?> saved <?= count($changedFields) === 1 ? 'field differs' : 'fields differ' ?></h2>
            <p class="small mb-1">Jump to a change, then return here to review the rest.</p>
            <ul class="list-unstyled mb-0">
                <?php foreach($changedFields as $field=>$label): ?>
                    <li><a class="site-link" href="#version-field-<?= e($field) ?>"><?= e($label) ?></a></li>
                <?php endforeach; ?>
            </ul>
        </nav>
        <?php foreach($changedFields as $field=>$label): ?>
            <section class="article-version-field p-3 mb-3" id="version-field-<?= e($field) ?>" tabindex="-1" aria-labelledby="version-difference-<?= e($field) ?>">
                <h3 class="h5 mb-3" id="version-difference-<?= e($field) ?>"><?= e($label) ?></h3>
                <?php if($field==='body'&&(is_array($content['body'])||is_array($currentArticleContent['body']))): ?>
                    <dl class="article-version-values">
                        <div><dt>Saved version <?= (int)$sourceRevision ?></dt><dd class="<?= is_array($content['body'])?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($content['body'],$inlinePhotos??[]) ?></dd></div>
                        <div><dt>Current saved draft <?= (int)$currentRevision ?></dt><dd class="<?= is_array($currentArticleContent['body'])?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($currentArticleContent['body'],$inlinePhotos??[]) ?></dd></div>
                    </dl>
                <?php elseif($field==='asset_id'): ?><p>The saved image choices differ. Review each version’s image before restoring.</p><?php else: ?>
                    <dl class="article-version-values">
                        <div><dt>Saved version <?= (int)$sourceRevision ?></dt><dd class="article-preview-body"><?= e(($content[$field]??'')!==''?(string)$content[$field]:'No text saved') ?></dd></div>
                        <div><dt>Current saved draft <?= (int)$currentRevision ?></dt><dd class="article-preview-body"><?= e(($currentArticleContent[$field]??'')!==''?(string)$currentArticleContent[$field]:'No text saved') ?></dd></div>
                    </dl>
                <?php endif; ?>
                <a class="site-link" href="#article-version-changes">Back to changed fields</a>
            </section>
        <?php endforeach; ?>
    <?php endif; ?>
</details>
<?php endif; ?>
<?php if ($sourcePhotoUnavailable): ?>
    <div class="article-notice" data-version-photo-guidance>
        <?php if (!empty($sourceCoverUnavailable) && !empty($sourceInlinePhotosUnavailable)): ?>
            <p>The cover photo and one or more photos in the article body are unavailable for this saved version.</p>
        <?php elseif (!empty($sourceCoverUnavailable)): ?>
            <p>The cover photo is unavailable for this saved version.</p>
        <?php elseif (!empty($sourceInlinePhotosUnavailable)): ?>
            <p>One or more photos in the article body are unavailable for this saved version.</p>
        <?php else: ?>
            <p>One or more photos are unavailable for this saved version.</p>
        <?php endif; ?>
        <p class="mb-0">This version cannot be restored while those photos are unavailable. You can still download its text below and copy what you need into your current draft.</p>
    </div>
<?php endif; ?>
<p><a class="site-link" href="<?= e($base.'/versions/'.(int)$sourceRevision.'/download') ?>">Download text from version <?= (int) $sourceRevision ?></a><br><small>This copy contains this saved version’s text. Image files, unsaved edits and live publication state are not included.</small></p>
<p><a class="site-link" href="<?= e($base.'/versions/'.(int)$sourceRevision.'/download?format=json') ?>">Download exact saved article source (JSON)</a> — Keeps section structure, photo descriptions and captions. Image files are not included; this is not an import, restore or backup.</p>
<article><h2><?= e((string)$content['title']) ?></h2>
<?php if($photoPath!==''): ?><img class="article-photo" src="<?= e($photoPath) ?>" alt="<?= e((string)($content['alt_text']??'')) ?>"><?php endif; ?>
<p><?= e((string)($content['summary']??'')) ?></p><div class="<?= is_array($content['body']??null)?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($content['body']??'', $inlinePhotos??[]) ?></div>
<details><summary>Details saved with this version</summary><dl><?php foreach(['slug'=>'Web address','author_name'=>'Author','category'=>'Topic','alt_text'=>'Photo description','seo_title'=>'Search title','seo_description'=>'Search description'] as $key=>$label): ?><dt><?= e($label) ?></dt><dd><?= e((string)($content[$key]??'')) ?></dd><?php endforeach; ?></dl></details></article>
<?php if($canRestore&&!$sourcePhotoUnavailable&&$sourceRevision!==$currentRevision): ?>
<form class="article-form" method="post" action="<?= e($base.'/versions/'.(int)$sourceRevision.'/restore') ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="current_revision" value="<?= e((string)$currentRevision) ?>">
<h2>Use this version as your draft?</h2><p>This creates a new private draft from version <?= e((string)$sourceRevision) ?>. Your current draft remains in saved versions. Nothing will be published.</p>
<label style="display:flex;gap:12px;align-items:center;min-height:48px"><input type="checkbox" style="width:24px;min-height:24px;flex:none" name="confirm_restore" value="1" required>Yes, use this saved version as my new draft.</label>
<div class="article-actions"><button type="submit">Restore as a new draft</button><a class="site-link" href="<?= e($base) ?>">Keep current draft</a></div></form>
<?php endif; ?></div>
