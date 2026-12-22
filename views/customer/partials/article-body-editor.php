<?php
use App\Services\BlogArticleBody;
$bodyRich=($values['body_mode']??null)==='structured'||is_array($values['body']??null);
$bodyRows=$values['body_blocks']??($bodyRich?BlogArticleBody::editorRows($values['body']??''):[]);
$bodyUndo=is_string($values['body_undo']??null)?$values['body_undo']:'';
$bodyLabels=['paragraph'=>'Paragraph','h2'=>'Section heading','h3'=>'Subheading','ul'=>'Bullet list','ol'=>'Numbered list','image'=>'Inline photo'];
?>
<?php if(!$bodyRich): ?>
<input type="hidden" name="body_mode" value="plain">
<label for="article-body">Your article</label><textarea class="article-body" id="article-body" name="body" maxlength="50000" aria-describedby="body-help"><?= e((string)($values['body']??'')) ?></textarea>
<small id="body-help">Write in plain text. Use a blank line between paragraphs. Text limit: 50,000 bytes; accented letters and emoji may use more than one byte each.<?php if(!$recoveryRequired): ?> You can save an unfinished draft.<?php endif; ?></small>
<?php if(!$recoveryRequired): ?><details><summary>Headings, lists and inline photos</summary><p>Write with sections to add headings, lists and photos from this website. Your current words become one paragraph, with no automatic formatting. This only changes this unsaved editor; your saved versions remain unchanged.</p><button type="submit" name="body_action" value="convert" formnovalidate>Write with sections</button></details><?php endif; ?>
<?php else: ?>
<link rel="stylesheet" href="/assets/article-body.css?v=article-sections-2">
<input type="hidden" name="body_mode" value="structured"><input type="hidden" name="body_undo" value="<?= e($bodyUndo) ?>">
<section id="article-body" class="article-body-editor" aria-labelledby="article-body-heading" data-article-body-editor>
<h2 id="article-body-heading">Your article sections</h2>
<p id="body-help">All sections share one 50,000-byte document limit, including lists, photo descriptions and structure. Use up to 30 sections, eight inline photos and 100 list items. Save draft keeps the complete article; preview and publication use saved content.</p>
<p data-body-budget aria-live="polite">The document limit is checked when you save.</p>
<?php if(!empty($values['bodyInvalid'])): ?><p role="alert">This body could not be safely retained. Keep the original tab, use browser Back to recover your text, or compare the latest saved draft. No body sections have been saved.</p><?php endif; ?>
<p data-body-empty<?= $bodyRows !== [] ? ' hidden' : '' ?>>No sections yet. Add a paragraph or heading to begin.</p>
<ol class="article-body-sections">
    <?php foreach ($bodyRows as $bodyIndex => $bodyRow): ?>
        <?php $bodyPrefix = 'body-' . $bodyIndex; require __DIR__ . '/article-body-section.php'; ?>
    <?php endforeach; ?>
</ol>
<?php if (!$recoveryRequired && empty($values['bodyInvalid'])): ?>
    <template data-article-photos><?php foreach ($assets as $bodyAsset): ?>
        <?php if (isset($inlinePhotos[$bodyAsset['id']])): ?><span data-asset="<?= (int) $bodyAsset['id'] ?>" data-path="<?= e($inlinePhotos[$bodyAsset['id']]) ?>"></span><?php endif; ?>
    <?php endforeach; ?></template>
    <?php // Inert copies of the native fields. Only live sections submit values. ?>
    <?php foreach ($bodyLabels as $bodyType => $bodyLabel): ?>
        <template data-body-template="<?= e($bodyType) ?>" data-label="<?= e($bodyLabel) ?>">
            <?php
            $bodyIndex = 0;
            $bodyPrefix = 'body-template-' . $bodyType;
            $bodyRow = ['type'=>$bodyType, 'text'=>'', 'asset_id'=>'', 'alt_text'=>'', 'caption'=>''];
            require __DIR__ . '/article-body-section.php';
            ?>
        </template>
    <?php endforeach; ?>
<?php endif; ?>
<?php if(!$recoveryRequired): ?>
<?php if($bodyUndo!==''): ?><p><button type="submit" name="body_action" value="undo" formnovalidate>Undo last section removal</button> This returns that section while keeping your newer edits.</p><?php endif; ?>
<details class="article-body-add"><summary>Add an article section</summary><p>Adding or arranging sections keeps every field on this page. It does not save a revision or change a publication plan.</p><div class="article-body-controls"><?php foreach($bodyLabels as $bodyType=>$bodyLabel): ?><button type="submit" name="body_action" value="add:<?= e($bodyType) ?>" formnovalidate>Add <?= e(strtolower($bodyLabel)) ?></button><?php endforeach; ?></div></details>
<?php endif; ?>
</section><script src="/assets/article-body.js?v=article-sections-2" defer></script>
<?php endif; ?>
