<?php
// Named inputs for this view and the fixed partials it includes.
if (($template ?? null) === 'customer/article-editor' && isset($scope) && $scope instanceof \App\View\ViewScope) {
    [$article, $articleDraftListContext, $articleId, $articleListReturnPath, $articleSourcePhotosOmitted] = $scope('article', 'articleDraftListContext', 'articleId', 'articleListReturnPath', 'articleSourcePhotosOmitted');
    [$articleSourcePreview, $asset, $assets, $authUser, $base] = $scope('articleSourcePreview', 'asset', 'assets', 'authUser', 'base');
    [$bodyAsset, $bodyChosen, $bodyIndex, $bodyLabel, $bodyLabels] = $scope('bodyAsset', 'bodyChosen', 'bodyIndex', 'bodyLabel', 'bodyLabels');
    [$bodyPhotoFound, $bodyPrefix, $bodyRich, $bodyRow, $bodyRows] = $scope('bodyPhotoFound', 'bodyPrefix', 'bodyRich', 'bodyRow', 'bodyRows');
    [$bodyType, $bodyUndo, $canEdit, $draftCopySource, $draftIdentity] = $scope('bodyType', 'bodyUndo', 'canEdit', 'draftCopySource', 'draftIdentity');
    [$inlinePhotos] = $scope('inlinePhotos');
    [$draftListContext, $field, $info, $message, $nextVersionBefore] = $scope('draftListContext', 'field', 'info', 'message', 'nextVersionBefore');
    [$notice, $recoveryRequired, $revision, $revisions, $saved] = $scope('notice', 'recoveryRequired', 'revision', 'revisions', 'saved');
    [$savedTopic, $savedTopics, $savedTopicsLimited, $service, $siteNavCurrentAttribute] = $scope('savedTopic', 'savedTopics', 'savedTopicsLimited', 'service', 'siteNavCurrentAttribute');
    [$siteNavDescendant, $siteNavGroup, $siteNavGroupKey, $siteNavGroupMarkup, $siteNavLabel] = $scope('siteNavDescendant', 'siteNavGroup', 'siteNavGroupKey', 'siteNavGroupMarkup', 'siteNavLabel');
    [$siteNavOwnerModule, $siteNavPath, $siteNavRequiresBuilder, $siteNavSection, $siteNavigationBase] = $scope('siteNavOwnerModule', 'siteNavPath', 'siteNavRequiresBuilder', 'siteNavSection', 'siteNavigationBase');
    [$siteNavigationCurrent, $siteNavigationGroupLinks, $siteNavigationGroups, $siteNavigationItems, $siteNavigationLinks] = $scope('siteNavigationCurrent', 'siteNavigationGroupLinks', 'siteNavigationGroups', 'siteNavigationItems', 'siteNavigationLinks');
    [$siteNavigationSection, $structuredBody, $topicChoice, $unsaved, $values] = $scope('siteNavigationSection', 'structuredBody', 'topicChoice', 'unsaved', 'values');
    [$versionHistoryOpen, $versionsBefore, $website, $workspaceArticleIndex, $workspaceBuilderEditor] = $scope('versionHistoryOpen', 'versionsBefore', 'website', 'workspaceArticleIndex', 'workspaceBuilderEditor');
    [$workspaceForumEditor, $workspaceHasSiteRecord, $workspaceOfferIndex, $workspaceProductsIndex, $workspaceSection] = $scope('workspaceForumEditor', 'workspaceHasSiteRecord', 'workspaceOfferIndex', 'workspaceProductsIndex', 'workspaceSection');
}
?><?php
$articleId=isset($article['id'])?(int)$article['id']:null;
$base='/services/'.(int)$service['id'].'/articles';
$recoveryRequired=$recoveryRequired??false;
$draftListContext = $articleDraftListContext ?? '';
$structuredBody=($values['body_mode']??null)==='structured'||is_array($values['body']??null);
$savedTopic = $article['content']['category'] ?? '';
$addressError = !$recoveryRequired && $unsaved && $notice === \App\Services\BlogDraftValidation::ADDRESS;
$overLimit = !$recoveryRequired && $unsaved && $notice === \App\Services\BlogDraftValidation::INVALID_TEXT
    ? \App\Services\BlogDraftValidation::overLimit($values) : [];
$searchError = isset($overLimit['slug']) || isset($overLimit['seo_title']) || isset($overLimit['seo_description']);
$detailsError = isset($overLimit['author_name']) || isset($overLimit['alt_text']) || isset($overLimit['category']);
$lengthAttributes = static fn(string $field): string => isset($overLimit[$field])
    ? ' aria-invalid="true" aria-errormessage="article-limit-' . e($field) . '"' : '';
// A fragment targeting an input can receive focus without a text caret in
// WebKit. Land on its label so the next native Tab enters the editable field.
$correctionLabel = static fn(string $field): string => isset($overLimit[$field]) || ($field === 'slug' && $addressError)
    ? ' tabindex="-1" id="article-correct-' . e($field) . '"' : '';
$addressReserved = \App\Services\BlogReleaseRenderer::isReservedArticleSlug(
    (string) ($values['slug'] ?? ''), checked: true
);
?>
<div class="site-workspace blog-editor-workspace">
<header class="site-module-header">
    <div>
        <p class="site-module-eyebrow"><?= e($website['name']) ?> · Articles</p>
        <a class="site-workspace-home" href="<?= e($articleListReturnPath ?? $base) ?>">Back to saved drafts</a>
        <h1><?= $articleId===null?'Write an article':'Edit article draft' ?></h1>
        <p class="site-module-description">Write and save your story here. Preview uses the last saved draft; publishing has a separate review.</p>
    </div>
</header>
<?php require __DIR__.'/partials/site-navigation.php';require __DIR__.'/partials/article-style.php'; ?>
<nav class="site-module-tabs" aria-label="Article workspace">
    <a class="site-link" href="<?= e($articleListReturnPath ?? $base) ?>">Saved drafts</a>
    <a class="site-link" href="<?= e($base.'/planner') ?>">Planner</a>
    <a class="site-link" href="<?= e($base.'/topics') ?>">Topics</a>
    <a class="site-link" href="<?= e('/services/'.(int)$service['id'].'/builder/blog-layout') ?>">Blog layout</a>
</nav>
<script src="/assets/article-text-limits.js?v=article-text-limits-3" defer></script>
<div class="blog-editor-workspace__draft-note"><strong>Private draft — not published.</strong><?php if(!$recoveryRequired): ?> Saving here does not change your live website.<?php endif; ?></div>
<?php if (!empty($articleSourcePreview)): ?>
<div class="article-notice">
    <strong>Unsaved import from a SiteCritter article source.</strong>
    Review the text, destination web address and search details. Choose Save draft to create a separate private article. No existing article or live page was changed.
    <?php if (($articleSourcePhotosOmitted ?? 0) > 0): ?>
    <p>Photos and their descriptions were omitted (<?= (int) $articleSourcePhotosOmitted ?>). Choose replacement photos from this website’s Media library if needed.</p>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if (isset($draftCopySource)): ?>
<div class="article-notice"><strong>Unsaved copy of saved version <?= (int)$draftCopySource['revision'] ?>: <?= e($draftCopySource['title']) ?>.</strong>
Review the copied text, title, web address and search details, then choose Save draft to create a separate article. Your original draft, time plans and published articles stay unchanged.
<?php if (!empty($draftCopySource['inlinePhotosUnavailable'])): ?><p>Some inline photos are unavailable. Their section positions, descriptions and captions are retained. Choose replacement photos before saving this copy.</p><?php endif; ?>
<?php if ($draftCopySource['photoOmitted']): ?><p>The saved photo is no longer available. This copy starts without that photo or its description. Choose another photo if needed.</p><?php endif; ?>
<a class="site-link" href="<?= e($base . '/' . (int)$draftCopySource['id'] . '/versions/' . (int)$draftCopySource['revision']) ?>" target="_blank" rel="noopener">Review the original saved version (new tab)</a></div>
<?php endif; ?>
<?php if ($notice !== ''): ?>
<div class="article-notice" data-article-native-notice role="alert">
    <?php if ($overLimit): ?>
        <strong>Shorten the highlighted text to save this draft.</strong>
        Some characters take more than one byte.
        <ul class="article-length-errors">
            <?php foreach ($overLimit as $textKey => $usedBytes):
                $fieldName = \App\Services\BlogDraftSaveNotice::label($textKey);
            ?>
            <li><a class="site-link" href="#article-correct-<?= e($textKey) ?>" id="article-limit-<?= e($textKey) ?>">
                <?= e($fieldName) ?> · <?= (int) $usedBytes ?> of <?= (int) \App\Services\BlogDraftValidation::BYTE_LIMITS[$textKey] ?> bytes
            </a></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <strong><?= e($notice) ?></strong>
        <?php if ($addressError): ?><a class="site-link" href="#article-correct-slug">Correct the article address</a><?php endif; ?>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php if($unsaved): ?><p data-article-native-notice><strong>Your edits are not confirmed saved.</strong> Keep this page open until you have checked them.</p><?php endif; ?>
<?php if($recoveryRequired): ?>
<a class="site-link" target="_blank" rel="noopener" href="<?= e($articleId===null?$base:$base.'/'.$articleId) ?>"><?= $articleId===null?'Check your article list (new tab)':'Open latest saved draft (new tab)' ?></a>
<div class="article-form" data-article-draft data-unsaved="true" data-save-paused="true">
<?php else: ?>
<form class="article-form" data-article-draft data-inline-article="<?= $articleId!==null && !empty($draftIdentity) && !$structuredBody?'true':'false' ?>" data-service-id="<?= e((string)$service['id']) ?>" data-article-id="<?= e((string)($articleId??'')) ?>" data-unsaved="<?= $unsaved?'true':'false' ?>" method="post" action="<?= e($base.'/'.($articleId??'new').$draftListContext) ?>">
<input type="hidden" name="_csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="revision" value="<?= e((string)$revision) ?>">
<?php if ($articleId!==null): ?><input type="hidden" name="draft_identity" value="<?= e($draftIdentity??'') ?>"><?php endif; ?>
<?php endif; ?>
<label for="article-title"<?= $correctionLabel('title') ?>>Article title</label><input id="article-title" name="title" maxlength="200"<?= $lengthAttributes('title') ?> required value="<?= e((string)($values['title']??'')) ?>">
<?php if (!$recoveryRequired): ?><button class="article-implicit-save" type="submit" tabindex="-1" aria-hidden="true">Save draft</button><?php endif; ?>
<details class="article-address" data-article-address
    data-reserved="<?= e(implode(' ', \App\Services\BlogReleaseRenderer::CHECKED_RESERVED_SLUGS)) ?>"<?= $addressError || $addressReserved || $searchError ? ' open' : '' ?>>
    <summary id="article-web-address">
        <span>Web address and search appearance</span>
        <span class="article-address-path" data-article-path dir="ltr" hidden></span>
    </summary>
    <label for="article-slug"<?= $correctionLabel('slug') ?>>Article web address</label>
    <div class="article-address-input" dir="ltr">
        <span aria-hidden="true">/blog/</span>
        <input id="article-slug" name="slug" maxlength="150" spellcheck="false" autocapitalize="none" dir="ltr"
            value="<?= e((string)($values['slug']??'')) ?>" aria-describedby="slug-help article-address-note"<?= $addressError ? ' aria-invalid="true"' : $lengthAttributes('slug') ?>>
    </div>
    <small id="slug-help">Leave blank to use the a–z letters and numbers from your title, or enter a name like garden-care.</small>
    <p id="article-address-note" role="status"<?= $addressError || $addressReserved ? '' : ' hidden' ?>><?php
        if ($addressError) echo 'Keep your title. Enter a short address with lowercase a–z, 0–9 and single dashes.';
        elseif ($addressReserved) echo 'This address is reserved. You can save the draft, but choose another address before publishing.';
    ?></p>
    <div class="article-search-pair">
        <div class="article-search-fields">
            <label for="article-seo-title"<?= $correctionLabel('seo_title') ?>>Search title (optional)</label>
            <input id="article-seo-title" name="seo_title" maxlength="200"<?= $lengthAttributes('seo_title') ?> value="<?= e((string)($values['seo_title']??'')) ?>" aria-describedby="article-search-title-help">
            <small id="article-search-title-help">Leave blank to use the article title.</small>
            <label for="article-seo-description"<?= $correctionLabel('seo_description') ?>>Search description (optional)</label>
            <textarea id="article-seo-description" name="seo_description" maxlength="500"<?= $lengthAttributes('seo_description') ?> aria-describedby="article-search-description-help"><?= e((string)($values['seo_description']??'')) ?></textarea>
            <small id="article-search-description-help">Leave blank to use your short introduction.</small>
        </div>
        <section class="article-listing" data-article-listing aria-labelledby="article-listing-heading" hidden>
            <h2 id="article-listing-heading">
                    <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/>
                    </svg>
                    Search preview
                </h2>
            <div class="article-listing-copy">
                <bdi class="article-listing-url" dir="ltr" data-listing-path></bdi>
                <strong dir="auto" data-listing-title></strong>
                <p dir="auto" data-listing-description></p>
            </div>
            <small>Search engines may show different details.</small>
        </section>
    </div>
</details>
<?php require __DIR__.'/partials/article-body-editor.php'; ?>
<label for="article-summary"<?= $correctionLabel('summary') ?>>Short introduction (optional)</label><textarea id="article-summary" name="summary" maxlength="500"<?= $lengthAttributes('summary') ?>><?= e((string)($values['summary']??'')) ?></textarea>
<details<?= $detailsError ? ' open' : '' ?>><summary>Photo and article details</summary>
<label for="article-photo">Photo from this website</label><select id="article-photo" name="asset_id"><option value="">No photo</option><?php foreach($assets as $asset): ?><option value="<?= e((string)$asset['id']) ?>" <?= (string)($values['asset_id']??'')===(string)$asset['id']?'selected':'' ?>><?= e((string)$asset['original_name']) ?></option><?php endforeach; ?></select>
<?php if (!$recoveryRequired): ?><p><a class="site-link" href="/services/<?= e((string) $service['id']) ?>/media" target="_blank" rel="noopener" data-media-picker data-media-service="<?= e((string) $service['id']) ?>" data-media-input="article-photo" data-media-alt="article-alt_text">Choose or upload an image (new tab)</a></p><?php endif; ?>
<small>Choose from this website’s Media library while your article edits stay here. Save this draft after choosing an image. Without JavaScript, save your draft before opening Media, then reopen the draft to choose a newly uploaded image.</small>
<?php foreach(['alt_text'=>['Describe the photo for someone who cannot see it',255],'author_name'=>['Author name (optional)',120],'category'=>['Topic (optional)',80]] as $field=>$info): ?><label for="article-<?= e($field) ?>"<?= $correctionLabel($field) ?>><?= e($info[0]) ?></label><input id="article-<?= e($field) ?>" name="<?= e($field) ?>" maxlength="<?= e((string)$info[1]) ?>"<?= $lengthAttributes($field) ?> value="<?= e((string)($values[$field]??'')) ?>"<?= $field === 'category' ? ' aria-describedby="article-topic-help"' . (!empty($savedTopics) ? ' list="article-saved-topics"' : '') : '' ?>><?php endforeach; ?>
<small id="article-topic-help">Use the same spelling and capitalization to group drafts in a topic archive.
<?php if (!empty($savedTopics)): ?><?= !empty($savedTopicsLimited) ? 'Suggestions include the first 50 saved topics for this website.' : 'Suggestions use topics already saved on this website, including drafts on older pages.' ?> You can also type a new topic or another exact saved topic.<?php endif; ?></small>
<?php if (!empty($savedTopics)): ?><datalist id="article-saved-topics"><?php foreach ($savedTopics as $topicChoice): ?><option value="<?= e($topicChoice) ?>"></option><?php endforeach; ?></datalist><?php endif; ?>
<?php if ($articleId!==null): ?><a class="site-link" href="<?= e('/services/' . (int)$service['id'] . '/articles/topics') ?>" target="_blank" rel="noopener">Organize saved topics (new tab)</a><?php endif; ?>
</details>
<?php if($recoveryRequired): ?>
<p id="article-save-status" aria-live="polite">Your edits stay on this page while you check what was saved.</p></div>
<?php else: ?>
<p id="article-save-status" aria-live="polite"><?= $unsaved?'Your edits are not confirmed saved.':($articleId===null?'Start your draft, then choose Save draft.':'Showing your last saved draft.') ?></p>
<?php if ($articleId!==null): ?>
<div class="alert site-notice" data-article-feedback tabindex="-1" hidden><p id="article-save-message" data-article-message></p>
<button type="button" data-article-correct aria-describedby="article-save-message" hidden>Go to field</button>
<a class="site-link" data-article-recovery href="<?= e($base.'/'.$articleId) ?>" target="_blank" rel="noopener noreferrer" hidden>Open latest saved draft (new tab) to compare</a></div>
<p data-article-loaded-guidance hidden>Preview opens saved content; save newer edits first. The version list below was loaded when this editor opened. <a href="<?= e($base.'/'.$articleId) ?>" target="_blank" rel="noopener noreferrer">Open a fresh saved draft (new tab)</a> to refresh it.</p>
<?php endif; ?>
<div class="article-actions"><button type="submit">Save draft</button><?php if ($articleId!==null): ?><button type="button" data-article-discard aria-describedby="article-discard-help" hidden>Discard unsaved edits</button><?php endif; ?><?php if($articleId!==null): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/preview'.$draftListContext) ?>">Preview saved draft (new tab)</a><?php endif; ?>
<?php if ($articleId!==null): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/download') ?>" aria-describedby="article-text-copy-help">Download latest saved text</a><a class="site-link" download target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/download?format=json') ?>" aria-describedby="article-text-copy-help">Download saved article source (JSON)</a><?php endif; ?>
<?php if ($articleId!==null): ?><a class="site-link" data-article-copy-link href="<?= e($base . '/new?from_article=' . $articleId . '&from_version=' . (int)($article['revision']??$revision)) ?>" target="_blank" rel="noopener">Start another article from saved text (new tab)</a><?php endif; ?>
<?php if ($articleId!==null): ?><a class="site-link" data-article-topic-preview target="_blank" rel="noopener" href="<?= e('/services/' . (int) $service['id'] . '/builder/blog-layout/preview?topic=' . rawurlencode($savedTopic)) ?>"<?= $savedTopic===''?' hidden':'' ?>>Preview saved topic archive (new tab)</a><?php endif; ?></div>
<?php if ($articleId!==null): ?><p id="article-discard-help" data-article-discard-help hidden>Discard restores the last saved values confirmed in this tab. It does not save or check changes made elsewhere. You will be asked to confirm.</p><?php endif; ?>
<p>Save first to include your latest changes in the preview. Unsaved changes stay only on this page.</p></form>
<?php if ($articleId!==null): ?><p id="article-text-copy-help">Downloads use the saved draft. Save first to include newer edits. Image files and live publication state are not included. The text link opens a new tab. If a download fails, keep this editor open and check your sign-in in another tab.</p><?php endif; ?>
<?php endif; ?>
<p><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/planner') ?>">Open editorial planner (new tab)</a> — Save and preview your draft first; plan its time from the original planner tab.</p>
<section aria-labelledby="article-time-heading">
<h2 id="article-time-heading">Publication time preview</h2>
<p id="article-time-help">Check a date, local time and timezone in a separate tab. Your article edits stay here. This does not save a schedule or publish anything.</p>
<a class="site-link" target="_blank" rel="noopener" aria-describedby="article-time-help" href="<?= e($base.'/time-preview'.($articleId===null?'':'?article='.$articleId)) ?>">Check a publication time (new tab)</a>
</section>
<?php if(!$recoveryRequired||$articleId!==null): ?>
<a class="site-link" target="_blank" rel="noopener" href="<?= e($base) ?>">Article list (new tab)</a>
<?php endif; ?>
<?php if ($articleId !== null && (($revisions ?? []) !== [] || ($versionsBefore ?? null) !== null)): ?>
<details id="article-saved-versions"<?= (($versionsBefore ?? null) !== null || !empty($versionHistoryOpen)) ? ' open' : '' ?>>
<summary>Saved versions</summary>
<p>Up to 50 saved versions are shown per page. Open a version to review it before restoring. Times use server time. History links open in a new tab so your article edits stay here.</p>
<?php if (($revisions ?? []) === []): ?><p>No saved versions before version <?= (int) $versionsBefore ?>.</p><?php endif; ?>
<ul><?php foreach ($revisions as $saved): ?><li><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'/versions/'.(int)$saved['revision']) ?>">Review version <?= e((string)$saved['revision']) ?> (new tab)</a> · <?= e((string)$saved['created_at']) ?></li><?php endforeach; ?></ul>
<nav class="article-actions" aria-label="Saved version pages">
<?php if (($versionsBefore ?? null) !== null): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'?versions=latest#article-saved-versions') ?>">Open newest saved versions (new tab)</a><?php endif; ?>
<?php if (($nextVersionBefore ?? null) !== null): ?><a class="site-link" target="_blank" rel="noopener" href="<?= e($base.'/'.$articleId.'?versions_before='.(int)$nextVersionBefore.'#article-saved-versions') ?>">Open older saved versions (new tab)</a><?php endif; ?>
</nav>
</details>
<?php endif; ?>
</div><script src="/assets/article-draft.js?v=article-address-5" defer></script>

<script src="/assets/media-picker.js" defer></script>
