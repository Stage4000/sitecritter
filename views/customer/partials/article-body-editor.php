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
<link rel="stylesheet" href="/assets/article-body.css?v=structured-body-1">
<input type="hidden" name="body_mode" value="structured"><input type="hidden" name="body_undo" value="<?= e($bodyUndo) ?>">
<section id="article-body" class="article-body-editor" aria-labelledby="article-body-heading" data-article-body-editor>
<h2 id="article-body-heading">Your article sections</h2>
<p id="body-help">All sections share one 50,000-byte document limit, including lists, photo descriptions and structure. Use up to 30 sections, eight inline photos and 100 list items. Save draft keeps the complete article; preview and publication use saved content.</p>
<p data-body-budget aria-live="polite">The document limit is checked when you save.</p>
<?php if(!empty($values['bodyInvalid'])): ?><p role="alert">This body could not be safely retained. Keep the original tab, use browser Back to recover your text, or compare the latest saved draft. No body sections have been saved.</p><?php endif; ?>
<?php if($bodyRows===[]): ?><p>No sections yet. Add a paragraph or heading to begin.</p><?php endif; ?>
<ol class="article-body-sections">
<?php foreach($bodyRows as $bodyIndex=>$bodyRow): $bodyType=$bodyRow['type'];$bodyPrefix='body-'.(int)$bodyIndex; ?>
<li class="article-body-section" data-body-section="<?= (int)$bodyIndex ?>"><h3><?= (int)$bodyIndex+1 ?>. <?= e($bodyLabels[$bodyType]) ?></h3>
<input type="hidden" name="body_blocks[<?= (int)$bodyIndex ?>][type]" value="<?= e($bodyType) ?>">
<?php if($bodyType==='image'): ?>
<label for="<?= e($bodyPrefix) ?>-photo">Photo for section <?= (int)$bodyIndex+1 ?></label><select id="<?= e($bodyPrefix) ?>-photo" name="body_blocks[<?= (int)$bodyIndex ?>][asset_id]" required><option value="">Choose a photo from this website</option>
<?php $bodyPhotoFound=false;foreach($assets as $bodyAsset):$bodyChosen=(string)$bodyAsset['id']===(string)$bodyRow['asset_id'];$bodyPhotoFound=$bodyPhotoFound||$bodyChosen; ?><option value="<?= (int)$bodyAsset['id'] ?>"<?= $bodyChosen?' selected':'' ?>><?= e($bodyAsset['original_name']) ?></option><?php endforeach; ?>
<?php if(!$bodyPhotoFound && $bodyRow['asset_id']!==''): ?><option value="<?= e($bodyRow['asset_id']) ?>" selected>Saved photo unavailable — choose a replacement</option><?php endif; ?></select>
<p><a class="site-link" target="_blank" rel="noopener" href="<?= e('/services/'.(int)$service['id'].'/media') ?>">Open this website’s Media library (new tab)</a></p><small>Keep this draft open. After uploading in Media, return here and refresh photo choices. Your unsaved text and expected draft version are retained.</small><?php if(!$recoveryRequired): ?><button type="submit" name="body_action" value="photos" formnovalidate>Refresh photo choices</button><?php endif; ?>
<label for="<?= e($bodyPrefix) ?>-alt">Photo description for section <?= (int)$bodyIndex+1 ?></label><input id="<?= e($bodyPrefix) ?>-alt" name="body_blocks[<?= (int)$bodyIndex ?>][alt_text]" value="<?= e($bodyRow['alt_text']) ?>" maxlength="255">
<label for="<?= e($bodyPrefix) ?>-caption">Caption for section <?= (int)$bodyIndex+1 ?> (optional)</label><textarea id="<?= e($bodyPrefix) ?>-caption" name="body_blocks[<?= (int)$bodyIndex ?>][caption]" maxlength="500"><?= "\n" . e($bodyRow['caption']) ?></textarea>
<?php else: ?>
<label for="<?= e($bodyPrefix) ?>-text"><?= e($bodyLabels[$bodyType]) ?> text for section <?= (int)$bodyIndex+1 ?></label>
<?php if($bodyType==='h2'||$bodyType==='h3'): ?><input id="<?= e($bodyPrefix) ?>-text" name="body_blocks[<?= (int)$bodyIndex ?>][text]" value="<?= e($bodyRow['text']) ?>" maxlength="300">
<?php else: ?><textarea id="<?= e($bodyPrefix) ?>-text" name="body_blocks[<?= (int)$bodyIndex ?>][text]"<?php if($bodyType!=='paragraph'): ?> aria-describedby="<?= htmlspecialchars($bodyPrefix, ENT_QUOTES, 'UTF-8') ?>-help"<?php endif; ?>><?= "\n" . e($bodyRow['text']) ?></textarea><?php endif; ?>
<?php if($bodyType==='ul'||$bodyType==='ol'): ?><small id="<?= e($bodyPrefix) ?>-help">One item per line, up to 20 in this list. The article can contain 100 list items in total.</small><?php endif; ?>
<?php endif; ?>
<?php if(!$recoveryRequired): ?><div class="article-body-controls" aria-label="Arrange section <?= (int)$bodyIndex+1 ?>">
<?php if($bodyIndex>0): ?><button type="submit" name="body_action" value="up:<?= (int)$bodyIndex ?>" formnovalidate>Move section <?= (int)$bodyIndex+1 ?> up</button><?php endif; ?>
<?php if($bodyIndex<count($bodyRows)-1): ?><button type="submit" name="body_action" value="down:<?= (int)$bodyIndex ?>" formnovalidate>Move section <?= (int)$bodyIndex+1 ?> down</button><?php endif; ?>
<button type="submit" name="body_action" value="remove:<?= (int)$bodyIndex ?>" formnovalidate>Remove section <?= (int)$bodyIndex+1 ?></button></div><?php endif; ?>
</li><?php endforeach; ?></ol>
<?php if(!$recoveryRequired): ?>
<?php if($bodyUndo!==''): ?><p><button type="submit" name="body_action" value="undo" formnovalidate>Undo last section removal</button> This returns that section while keeping your newer edits.</p><?php endif; ?>
<details class="article-body-add"><summary>Add an article section</summary><p>Adding or arranging sections keeps every field on this page. It does not save a revision or change a publication plan.</p><div class="article-body-controls"><?php foreach($bodyLabels as $bodyType=>$bodyLabel): ?><button type="submit" name="body_action" value="add:<?= e($bodyType) ?>" formnovalidate>Add <?= e(strtolower($bodyLabel)) ?></button><?php endforeach; ?></div></details>
<?php endif; ?>
</section><script src="/assets/article-body.js?v=structured-body-2" defer></script>
<?php endif; ?>
