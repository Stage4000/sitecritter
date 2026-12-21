<?php
use App\Services\BuilderDesignStyle;
?>
<div class="layout-views" role="group" aria-label="Customize page">
    <button type="button" data-show-sections aria-pressed="true" aria-controls="layout-sections">
        <svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="3" width="18" height="7" rx="2"/><rect x="3" y="14" width="18" height="7" rx="2"/></svg>
        Sections
    </button>
    <button type="button" data-show-styles aria-pressed="false" aria-controls="layout-styles">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 3a9 9 0 1 0 0 18c4 0-1-5 3-5h2c7 0 5-13-5-13Z"/><circle cx="7" cy="12" r=".75"/><circle cx="10" cy="8" r=".75"/><circle cx="15" cy="9" r=".75"/></svg>
        Styles
        <span data-style-dot hidden></span>
    </button>
</div>
<div id="layout-styles" class="layout-styles" hidden>
    <div class="layout-label">
        <h3>Page style</h3>
        <button type="button" data-reset-style disabled>Reset style</button>
    </div>
    <div class="layout-presets" role="toolbar" aria-label="Style presets">
        <?php foreach (BuilderDesignStyle::PRESETS as $name => $preset):
            [$color, $surface, $headings, $spacing] = explode('.', $preset);
        ?>
            <button type="button" data-preset="<?= e($preset) ?>" data-look="<?= e($name) ?>" aria-pressed="false"
                    title="<?= e(ucfirst($color) . ' · ' . BuilderDesignStyle::SURFACES[$surface] . ' · ' . BuilderDesignStyle::HEADINGS[$headings] . ' · ' . BuilderDesignStyle::SPACING[$spacing]) ?>">
                <span aria-hidden="true" class="layout-specimen" style="--pigment: <?= e(BuilderDesignStyle::ACCENTS[$color]) ?>">
                    <b>Aa</b><i></i>
                </span>
                <span><?= e($name) ?></span>
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="layout-ink">
        <h3>Accent color</h3>
        <span data-style-color></span>
    </div>
    <div class="layout-colors" role="toolbar" aria-label="Accent color">
        <?php foreach (BuilderDesignStyle::ACCENTS as $id => $hex):
            $label = $id === 'base' ? 'Design default' : ucfirst($id);
        ?>
            <button type="button" data-color="<?= e($id) ?>" aria-label="<?= e($label) ?>" aria-pressed="false"
                    title="<?= e($label) ?>" style="--pigment: <?= e($hex ?: 'var(--original-ink)') ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m5 12 5 5L20 7"/></svg>
            </button>
        <?php endforeach; ?>
    </div>
    <p data-site-ink hidden></p>
    <div class="layout-tuning">
        <?php foreach ([
            'Backgrounds' => BuilderDesignStyle::SURFACES,
            'Headings' => BuilderDesignStyle::HEADINGS,
            'Spacing' => BuilderDesignStyle::SPACING,
        ] as $field => $values): ?>
            <div>
                <label for="layout-<?= e($field) ?>"><?= e($field) ?></label>
                <select id="layout-<?= e($field) ?>" data-style-field>
                    <?php foreach ($values as $id => $text): ?>
                        <option value="<?= e($id) ?>"><?= e($text) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        <?php endforeach; ?>
    </div>
    <p>Try a preset or mix your own. You can adjust each section in Builder.</p>
    <button type="button" data-compare-style aria-pressed="false" disabled>Preview original style</button>
</div>
