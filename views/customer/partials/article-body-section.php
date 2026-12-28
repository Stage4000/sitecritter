<?php
$bodyType = $bodyRow['type'];
$bodyLabel = $bodyLabels[$bodyType];
$bodyNumber = $bodyIndex + 1;
?>
<li class="article-body-section" data-body-section="<?= (int) $bodyIndex ?>">
    <h3><span data-body-number><?= (int) $bodyNumber ?></span>. <?= e($bodyLabel) ?></h3>
    <div class="article-body-fields">
        <input type="hidden" name="body_blocks[<?= (int) $bodyIndex ?>][type]" value="<?= e($bodyType) ?>">
        <?php if ($bodyType === 'image'): ?>
            <label for="<?= e($bodyPrefix) ?>-photo">Photo for section <span data-body-number><?= (int) $bodyNumber ?></span></label>
            <select id="<?= e($bodyPrefix) ?>-photo" name="body_blocks[<?= (int) $bodyIndex ?>][asset_id]" required>
                <option value="">Choose a photo from this website</option>
                <?php $bodyPhotoFound = false; ?>
                <?php foreach ($assets as $bodyAsset): ?>
                    <?php
                    $bodyChosen = (string) $bodyAsset['id'] === (string) $bodyRow['asset_id'];
                    $bodyPhotoFound = $bodyPhotoFound || $bodyChosen;
                    ?>
                    <option value="<?= (int) $bodyAsset['id'] ?>"<?= $bodyChosen ? ' selected' : '' ?>><?= e($bodyAsset['original_name']) ?></option>
                <?php endforeach; ?>
                <?php if (!$bodyPhotoFound && $bodyRow['asset_id'] !== ''): ?>
                    <option value="<?= e($bodyRow['asset_id']) ?>" selected>Saved photo unavailable — choose a replacement</option>
                <?php endif; ?>
            </select>
            <p><a class="site-link" target="_blank" rel="noopener" href="<?= e('/services/' . (int) $service['id'] . '/media') ?>">Open this website’s Media library (new tab)</a></p>
            <small>Keep this draft open. After uploading in Media, return here and refresh photo choices. Your unsaved text and expected draft version are retained.</small>
            <?php if (!$recoveryRequired): ?>
                <button type="submit" name="body_action" value="photos" formnovalidate>Refresh photo choices</button>
            <?php endif; ?>
            <label for="<?= e($bodyPrefix) ?>-alt">Photo description for section <span data-body-number><?= (int) $bodyNumber ?></span></label>
            <input id="<?= e($bodyPrefix) ?>-alt" name="body_blocks[<?= (int) $bodyIndex ?>][alt_text]" value="<?= e($bodyRow['alt_text']) ?>" maxlength="255">
            <label for="<?= e($bodyPrefix) ?>-caption">Caption for section <span data-body-number><?= (int) $bodyNumber ?></span> (optional)</label>
            <textarea id="<?= e($bodyPrefix) ?>-caption" name="body_blocks[<?= (int) $bodyIndex ?>][caption]" maxlength="500"><?= "\n" . e($bodyRow['caption']) ?></textarea>
        <?php else: ?>
            <label for="<?= e($bodyPrefix) ?>-text"><?= e($bodyLabel) ?> text for section <span data-body-number><?= (int) $bodyNumber ?></span></label>
            <?php if ($bodyType === 'h2' || $bodyType === 'h3'): ?>
                <input id="<?= e($bodyPrefix) ?>-text" name="body_blocks[<?= (int) $bodyIndex ?>][text]" value="<?= e($bodyRow['text']) ?>" maxlength="300">
            <?php else: ?>
                <textarea id="<?= e($bodyPrefix) ?>-text" name="body_blocks[<?= (int) $bodyIndex ?>][text]"<?= $bodyType === 'paragraph' ? '' : ' aria-describedby="' . e($bodyPrefix) . '-help"' ?>><?= "\n" . e($bodyRow['text']) ?></textarea>
                <?php if ($bodyType === 'ul' || $bodyType === 'ol'): ?>
                    <small id="<?= e($bodyPrefix) ?>-help">One item per line, up to 20 in this list. The article can contain 100 list items in total.</small>
                <?php endif; ?>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if (!$recoveryRequired): ?>
        <div class="article-body-controls" aria-label="Arrange section <?= (int) $bodyNumber ?>">
            <?php if ($bodyIndex > 0): ?>
                <button type="submit" name="body_action" value="up:<?= (int) $bodyIndex ?>" formnovalidate>Move section <?= (int) $bodyNumber ?> up</button>
            <?php endif; ?>
            <?php if ($bodyIndex < count($bodyRows) - 1): ?>
                <button type="submit" name="body_action" value="down:<?= (int) $bodyIndex ?>" formnovalidate>Move section <?= (int) $bodyNumber ?> down</button>
            <?php endif; ?>
            <button type="submit" name="body_action" value="remove:<?= (int) $bodyIndex ?>" formnovalidate>Remove section <?= (int) $bodyNumber ?></button>
        </div>
    <?php endif; ?>
</li>
