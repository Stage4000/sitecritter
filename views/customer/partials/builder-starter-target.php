<?php
// Both the chooser and the review submit a path. Titles are display text only.
$targetId = $review ? 'sr-target-' . $option['id'] : 'link_' . $option['id'];
$field = $review ? 'revise_link_' . $option['id'] : $targetId;
$invalid = !$review && isset($errors[$field]);
?>
<?php if (count($plan['addresses']) <= 50): ?>
    <select name="<?= e($field) ?>" id="<?= e($targetId) ?>"<?= $invalid ? ' aria-invalid="true" aria-describedby="error-' . e($field) . '"' : '' ?>>
        <option value="">Keep <?= e($option['from']) ?></option>
        <?php foreach ($plan['addresses'] as $address): ?>
            <option value="<?= e($address) ?>"<?= $option['link'] === $address ? ' selected' : '' ?>><?= e($plan['pageTitles'][$address]) ?> · <?= e($address) ?></option>
        <?php endforeach; ?>
    </select>
<?php else: ?>
    <input type="text" id="<?= e($targetId) ?>" name="<?= e($field) ?>" value="<?= e($option['link']) ?>" list="si-addresses"
           placeholder="Keep <?= e($option['from']) ?>" maxlength="255" spellcheck="false" autocapitalize="none"
           <?= $invalid ? 'aria-invalid="true" aria-describedby="error-' . e($field) . '"' : '' ?>>
<?php endif; ?>
<?php if ($canFind): ?>
    <button type="button" class="si-find" data-find-page="<?= e($targetId) ?>" aria-haspopup="dialog" hidden>
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
        <span>Find page<span class="visually-hidden"> for <?= e($option['sample']) ?></span></span>
    </button>
<?php endif; ?>
