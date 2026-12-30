<?php
// Opening text can be corrected in the chooser after a failed review.
// During review, only explicit revisions may change the proposed content.
foreach ($option['opening'] as $part => $copy):
    $key = $part . '_' . $id;
    $field = $review ? 'revise_' . $key : $key;
    $heading = $part === 'headline';
    ?>
    <div class="si-copy">
        <label for="<?= e($field) ?>"><?= $heading ? 'Opening heading' : 'Introduction' ?>
            <span class="visually-hidden"> for <?= e($option['sample']) ?></span>
        </label>
        <textarea id="<?= e($field) ?>" name="<?= e($field) ?>" rows="<?= $heading ? 2 : 4 ?>"
                  maxlength="<?= $heading ? 300 : 800 ?>"<?= $heading ? ' required' : '' ?>
                  <?= isset($errors[$key]) ? 'aria-invalid="true" aria-describedby="error-' . e($key) . '"' : '' ?>><?= e($copy) ?></textarea>
        <?php if (isset($errors[$key])): ?><p class="si-error" id="error-<?= e($key) ?>"><?= e($errors[$key]) ?></p><?php endif; ?>
    </div>
<?php endforeach; ?>
