<details class="border rounded p-3 mb-4"<?= array_intersect_key($settingsErrors, \App\Services\BuilderTextTypography::settingChoices()) !== [] ? ' open' : '' ?>>
    <summary class="fw-semibold">Reusable text styles</summary>
    <p class="form-text mt-2">Set the font and size for each style. In the editor, apply a style to a text area without changing whether it’s a heading or paragraph. Existing text that inherits page typography keeps its look.</p>
    <?php $styleChoices = $text_style_choices ?? \App\Services\BuilderTextTypography::settingChoices(); ?>
    <?php foreach (\App\Services\BuilderTextTypography::ROLES as $role => $label): ?>
        <fieldset class="mb-3">
            <legend class="fs-6 fw-semibold"><?= e($label) ?></legend>
            <div class="row g-2">
                <?php foreach (['family'=>'font', 'size'=>'size'] as $kind => $caption): ?>
                    <?php $key = 'text_' . $role . '_' . $kind; $value = (string) ($settingsInput[$key] ?? $settingsSnapshot['values'][$key] ?? ''); ?>
                    <div class="col-12 col-sm-6">
                        <label class="form-label" for="<?= e($key) ?>"><?= e($label . ' ' . $caption) ?></label>
                        <select class="form-select" id="<?= e($key) ?>" name="<?= e($key) ?>"<?= isset($settingsErrors[$key]) ? ' aria-invalid="true" aria-describedby="' . e($key) . '-error"' : '' ?>>
                            <?php foreach ($styleChoices[$key] as $id => $name): ?>
                                <option value="<?= e($id) ?>"<?= $id === $value ? ' selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($kind === 'family' && !empty($available_google_fonts)): ?>
                            <button class="btn btn-sm btn-outline-secondary mt-2" type="button" style="min-height:44px" hidden
                                data-font-choose="<?= e($key) ?>" data-font-role="<?= e($label) ?>"
                                aria-controls="builder-font-picker">Choose a Google font for <?= e($label) ?></button>
                            <p class="form-text mb-0" data-font-choice-note="<?= e($key) ?>" role="status"></p>
                        <?php endif; ?>
                        <?php if (isset($settingsErrors[$key])): ?><div class="invalid-feedback d-block" id="<?= e($key) ?>-error"><?= e((string) $settingsErrors[$key]) ?></div><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>
    <?php endforeach; ?>
</details>
