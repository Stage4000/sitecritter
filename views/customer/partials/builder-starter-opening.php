<?php
// Errors return to the chooser. Only explicit revisions change a review.
foreach ($option['opening'] as $part => $copy):
    $key = $part . '_' . $id;
    $field = $review ? 'revise_' . $key : $key;
    [$label, $limit, $required] = match ($part) {
        'headline' => ['Opening heading', 300, true],
        'subhead' => ['Opening subheading', 800, false],
        'intro' => ['Introduction', 800, false],
        'button' => ['Opening button text', 120, true],
    };
    ?>
    <div class="si-copy">
        <label for="<?= e($field) ?>"><?= e($label) ?>
            <span class="visually-hidden"> for <?= e($option['sample']) ?></span>
        </label>
        <textarea id="<?= e($field) ?>" name="<?= e($field) ?>" rows="<?= $part === 'intro' ? 4 : 2 ?>"
                  maxlength="<?= $limit ?>"<?= $required ? ' required' : '' ?> data-measure="<?= $part === 'intro' ? 'characters' : 'bytes' ?>"
                  aria-describedby="size-<?= e($field) ?><?= isset($errors[$key]) ? ' error-' . e($key) : '' ?>"
                  <?= isset($errors[$key]) ? 'aria-invalid="true"' : '' ?>><?= e($copy) ?></textarea>
        <small id="size-<?= e($field) ?>">
            <span data-size-used>Up to</span> <?= $limit ?> <?= $part === 'intro' ? 'characters' : 'bytes' ?><?= $part === 'button' ? ' · Changing the text keeps the link' : '' ?>
        </small>
        <?php if (isset($errors[$key])): ?><p class="si-error" id="error-<?= e($key) ?>"><?= e($errors[$key]) ?></p><?php endif; ?>
    </div>
<?php endforeach; ?>
