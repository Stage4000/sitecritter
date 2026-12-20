<?php
$shareChoice = (string) ($page['share_card'] ?? \App\Services\BuilderShareCard::setting($page['current_content'] ?? null));
$sharePhoto = \App\Services\BuilderShareCard::localPhoto($shareChoice, (int) $service['id']);
?>
<div class="mb-3">
    <label class="form-label" for="builder-page-share">Link preview</label>
    <select id="builder-page-share" class="form-select" name="share_card" aria-describedby="builder-share-hint<?= isset($draftErrors['share_card']) ? ' builder-share-error' : '' ?>"
            <?= isset($draftErrors['share_card']) ? 'aria-invalid="true"' : '' ?>>
        <option value="">Off</option>
        <option value="text"<?= $shareChoice === 'text' ? ' selected' : '' ?>>Title and description</option>
        <?php if ($sharePhoto): ?>
            <option value="<?= e($shareChoice) ?>" selected>Title, description and selected page photo</option>
        <?php endif; ?>
    </select>
    <p class="form-text" id="builder-share-hint">For shared links to public pages. To choose a picture, open Page settings → Link preview in the visual editor.</p>
    <?php if (isset($draftErrors['share_card'])): ?>
        <div class="invalid-feedback d-block" id="builder-share-error"><?= e((string) $draftErrors['share_card']) ?></div>
    <?php endif; ?>
</div>
