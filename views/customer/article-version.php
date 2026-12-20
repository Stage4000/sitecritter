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
<div class="site-workspace"><p><?= e($website['name']) ?></p><h1>Review saved version <?= e((string)$sourceRevision) ?></h1>
<?php require __DIR__.'/partials/site-navigation.php';require __DIR__.'/partials/article-style.php'; ?>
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
<details class="my-4" aria-labelledby="article-version-comparison-heading">
    <summary id="article-version-comparison-heading" style="min-height:48px">Compare with current saved draft</summary>
    <p>Compared with saved draft version <?= (int)$currentRevision ?> loaded when you opened this page. Unsaved editor changes are not included. Reviewing this comparison does not restore or publish anything.</p>
    <?php if($changedFields===[]): ?><p>No saved field differences were found.</p><?php else: ?>
        <?php foreach($changedFields as $field=>$label): ?>
            <section class="border rounded p-3 mb-3" aria-labelledby="version-difference-<?= e($field) ?>">
                <h3 class="h6" id="version-difference-<?= e($field) ?>"><?= e($label) ?></h3>
                <?php if($field==='body'&&(is_array($content['body'])||is_array($currentArticleContent['body']))): ?>
                    <dl><dt>Saved version <?= (int)$sourceRevision ?></dt><dd class="<?= is_array($content['body'])?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($content['body'],$inlinePhotos??[]) ?></dd><dt>Current saved draft <?= (int)$currentRevision ?></dt><dd class="<?= is_array($currentArticleContent['body'])?'article-body-structured':'article-preview-body' ?>"><?= \App\Services\BlogArticleBody::html($currentArticleContent['body'],$inlinePhotos??[]) ?></dd></dl>
                <?php elseif($field==='asset_id'): ?><p>The saved image choices differ. Review each version’s image before restoring.</p><?php else: ?>
                    <dl class="mb-0">
                        <dt>Saved version <?= (int)$sourceRevision ?></dt><dd class="article-preview-body"><?= e(($content[$field]??'')!==''?(string)$content[$field]:'No text saved') ?></dd>
                        <dt>Current saved draft <?= (int)$currentRevision ?></dt><dd class="article-preview-body"><?= e(($currentArticleContent[$field]??'')!==''?(string)$currentArticleContent[$field]:'No text saved') ?></dd>
                    </dl>
                <?php endif; ?>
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
