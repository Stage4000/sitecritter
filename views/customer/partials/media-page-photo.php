<?php
// The empty row is inert template content. Its controls receive names only on selection.
$id = isset($chosen) ? (int) $chosen['id'] : null;
$name = (string) ($chosen['original_name'] ?? '');
$caption = (string) ($chosen['caption'] ?? '');
$alternative = (string) ($chosen['alternative'] ?? '');
$default = (string) ($chosen['alt_text'] ?? '');
?>
<li class="photo-selection" data-selection>
    <input type="hidden" data-photo-id <?= isset($id) ? 'name="photos[]"' : '' ?> value="<?= (int) $id ?>">
    <img alt="" width="52" height="52" <?php if (isset($id)): ?>src="<?= e($mediaBase . '/' . $id . '/image') ?>"<?php endif; ?>>
    <div class="photo-file">
        <span data-position><?= (int) $position + 1 ?></span>
        <bdi data-filename title="<?= e($name) ?>"><?= e($name) ?></bdi>
    </div>
    <div class="photo-actions">
        <?php foreach (['earlier' => 'Move earlier', 'later' => 'Move later', 'remove' => 'Remove'] as $key => $label): ?>
            <button type="submit" name="action" data-move="<?= e($key) ?>"
                    value="<?= e($key . ':' . $id) ?>" formaction="<?= e($url) ?>#selection"
                    <?= ($key === 'earlier' && $position === 0) || ($key === 'later' && $position === $count - 1) ? 'disabled' : '' ?>>
                <span class="visually-hidden"><?= e($label) ?> <span data-subject><?= e($name) ?></span></span>
                <svg aria-hidden="true" viewBox="0 0 20 20" width="18" height="18" fill="none"
                     stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="<?= e(['earlier' => 'M5 9l5-5 5 5m-5-5v12', 'later' => 'M5 11l5 5 5-5m-5 5V4', 'remove' => 'M5 5l10 10M5 15 15 5'][$key]) ?>"/>
                </svg>
            </button>
        <?php endforeach; ?>
    </div>
    <details <?= $caption !== '' || $alternative !== '' ? 'open' : '' ?>>
        <summary>Caption &amp; alt text<span class="visually-hidden"> for <span data-subject><?= e($name) ?></span></span></summary>
        <?php foreach (['caption' => ['Caption', $caption], 'alternative' => ['Alt text', $alternative]] as $field => [$label, $text]):
            $invalid = \App\Services\BuilderPhotoPage::tooLong($text);
            $errorId = 'error-' . $field . '-' . $id;
            ?>
            <label>
                <?= e($label) ?><span class="visually-hidden"> for <span data-subject><?= e($name) ?></span></span>
                <input data-text="<?= e($field) ?>" type="text" <?= isset($id) ? 'name="' . e($field) . '[' . $id . ']"' : '' ?>
                       maxlength="400" class="form-control" value="<?= e($text) ?>"
                       <?php if ($field === 'caption'): ?>placeholder="Shown under this photo"<?php endif; ?>
                       <?php if ($invalid): ?>aria-invalid="true" aria-describedby="<?= e($errorId) ?>"<?php endif; ?>>
            </label>
            <?php if ($invalid): ?>
                <p class="text-danger-emphasis" id="<?= e($errorId) ?>">Shorten this <?= e(strtolower($label)) ?> to fit the 400-byte limit.</p>
            <?php endif; ?>
        <?php endforeach; ?>
        <p class="photo-hint">Leave alt text empty to use the Media default: <bdi data-default><?= e($default === '' ? 'No description' : $default) ?></bdi></p>
    </details>
</li>
