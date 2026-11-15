<?php
$articleId=isset($article['id'])?(int)$article['id']:null;
$base='/services/'.(int)$service['id'].'/articles';
$recoveryRequired=$recoveryRequired??false;
$savedTopic = $article['content']['category'] ?? '';
$photoId = filter_var($values['asset_id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$photoPath = '';
foreach ($assets as $asset) {
    if ((int) $asset['id'] === $photoId) {
        $photoPath = (string) ($asset['public_path'] ?? '');
        break;
    }
}
$photoUnavailable = $photoId !== false && $photoPath === '';
?>
<div class="site-workspace"><p><?= e($website['name']) ?></p><h1><?= $articleId===null?'Write an article':'Edit article draft' ?></h1>
<?php require __DIR__.'/partials/site-navigation.php';require __DIR__.'/partials/article-style.php'; ?>
<p><strong>Private draft — not published.</strong><?php if(!$recoveryRequired): ?> Saving here does not change your live website.<?php endif; ?></p>
<?php if($notice!==''): ?><div class="article-notice" role="alert"><strong><?= e($notice) ?></strong></div><?php endif; ?>
<?php if($unsaved): ?><p><strong>Your edits are not confirmed saved.</strong> Keep this page open until you have checked them.</p><?php endif; ?>
<?php if($recoveryRequired): ?>
<a class="site-link" target="_blank" rel="noopener" href="<?= e($articleId===null?$base:$base.'/'.$articleId) ?>"><?= $articleId===null?'Check your article list (new tab)':'Open latest saved draft (new tab)' ?></a>
<div class="article-form" data-article-draft data-unsaved="true" data-save-paused="true">
<?php else: ?>
<form class="article-form" data-article-draft data-unsaved="<?= $unsaved?'true':'false' ?>" method="post" action="<?= e($base.'/'.($articleId??'new')) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="revision" value="<?= e((string)$revision) ?>">
<?php endif; ?>
<label for="article-title">Article title</label><input id="article-title" name="title" maxlength="200" required value="<?= e((string)($values['title']??'')) ?>">
<label for="article-body">Your article</label><textarea class="article-body" id="article-body" name="body" maxlength="50000" aria-describedby="body-help"><?= e((string)($values['body']??'')) ?></textarea><small id="body-help">Write in plain text. Use a blank line between paragraphs.<?php if(!$recoveryRequired): ?> You can save an unfinished draft.<?php endif; ?></small>
<label for="article-summary">Short introduction (optional)</label><textarea id="article-summary" name="summary" maxlength="500"><?= e((string)($values['summary']??'')) ?></textarea>
<details<?= $photoUnavailable ? ' open' : '' ?>><summary>Photo and article details</summary>
<label for="article-photo">Photo from this website</label>
<select id="article-photo" name="asset_id" aria-describedby="article-photo-help article-photo-unavailable">
    <option value="">No photo</option>
    <?php if ($photoUnavailable): ?><option value="<?= e((string) $photoId) ?>" data-photo-unavailable selected>Selected photo unavailable</option><?php endif; ?>
    <?php foreach ($assets as $asset): ?>
        <option value="<?= e((string) $asset['id']) ?>" data-photo-path="<?= e((string) ($asset['public_path'] ?? '')) ?>"<?= (int) $asset['id'] === $photoId && !$photoUnavailable ? ' selected' : '' ?>><?= e((string) $asset['original_name']) ?></option>
    <?php endforeach; ?>
</select>
<p class="small mt-2 mb-0" id="article-photo-unavailable"<?= $photoUnavailable ? '' : ' hidden' ?>>The previously selected photo is unavailable. Choose another photo or select No photo to remove it.</p>
<figure class="mt-3 mb-0" id="article-photo-preview"<?= $photoPath === '' ? ' hidden' : '' ?>>
    <img class="article-photo article-photo-choice" id="article-photo-image"<?= $photoPath === '' ? '' : ' src="' . e($photoPath) . '"' ?> alt="<?= e((string) ($values['alt_text'] ?? '')) ?>" loading="lazy">
    <figcaption class="small mt-1">Selected photo preview</figcaption>
    <noscript><p class="small mb-0">This preview shows the photo selected when this page opened.</p></noscript>
</figure>
<p class="small mt-2 mb-0" id="article-photo-help">
    <a class="site-link" target="_blank" rel="noopener" href="<?= e('/services/' . (int) $service['id'] . '/builder#builder-media-library') ?>">Open media library (new tab)</a>
    <?php if (!$recoveryRequired): ?><span class="d-block">After uploading a photo, save your draft before reloading the editor to see it here.</span><?php endif; ?>
</p>
<?php foreach(['alt_text'=>['Describe the photo for someone who cannot see it',255],'author_name'=>['Author name (optional)',120],'category'=>['Topic (optional)',80]] as $field=>$info): ?><label for="article-<?= e($field) ?>"><?= e($info[0]) ?></label><input id="article-<?= e($field) ?>" name="<?= e($field) ?>" maxlength="<?= e((string)$info[1]) ?>" value="<?= e((string)($values[$field]??'')) ?>"<?= $field === 'category' ? ' aria-describedby="article-topic-help"' : '' ?>><?php endforeach; ?>
<small id="article-topic-help">Use the same spelling and capitalization to group drafts in a topic archive.</small>
</details>
<details><summary>Web address and search appearance</summary>
<label for="article-slug">Article web address</label><input id="article-slug" name="slug" maxlength="150" value="<?= e((string)($values['slug']??'')) ?>" aria-describedby="slug-help"><small id="slug-help">Use lowercase words separated by dashes, such as garden-care. Leave blank to use your title. This does not publish the article.</small>
<label for="article-seo-title">Search title (optional)</label><input id="article-seo-title" name="seo_title" maxlength="200" value="<?= e((string)($values['seo_title']??'')) ?>"><small>Leave blank to use the article title.</small>
<label for="article-seo-description">Search description (optional)</label><textarea id="article-seo-description" name="seo_description" maxlength="500"><?= e((string)($values['seo_description']??'')) ?></textarea><small>Leave blank to use your short introduction.</small>
</details>
<?php if($recoveryRequired): ?>
<p id="article-save-status" aria-live="polite">Your edits stay on this page while you check what was saved.</p></div>
<?php else: ?>
<p id="article-save-status" aria-live="polite"><?= $unsaved?'Your edits are not confirmed saved.':($articleId===null?'Start your draft, then choose Save draft.':'Showing your last saved draft.') ?></p>
<div class="article-actions"><button type="submit">Save draft</button><?php if($articleId!==null): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/preview') ?>">Preview saved draft (new tab)</a><?php endif; ?>
<?php if ($savedTopic !== ''): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e('/services/' . (int) $service['id'] . '/builder/blog-layout/preview?topic=' . rawurlencode($savedTopic)) ?>">Preview saved topic archive (new tab)</a><?php endif; ?></div>
<p>Save first to include your latest changes in the preview. Unsaved changes stay only on this page.</p></form>
<?php endif; ?>
<?php if(!$recoveryRequired||$articleId!==null): ?>
<a class="site-link" target="_blank" rel="noopener" href="<?= e($base) ?>">Article list (new tab)</a>
<?php endif; ?>
<?php if(($revisions??[])!==[]): ?><details><summary>Saved versions</summary><p>The 50 most recent versions are shown. Open a version to review it before restoring. Times use server time.</p><ul><?php foreach($revisions as $saved): ?><li><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/versions/'.(int)$saved['revision']) ?>">Review version <?= e((string)$saved['revision']) ?> (new tab)</a> · <?= e((string)$saved['created_at']) ?></li><?php endforeach; ?></ul></details><?php endif; ?>
</div><script src="/assets/article-draft.js" defer></script>
