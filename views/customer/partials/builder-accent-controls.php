<div class="visual-page-accent">
    <div class="visual-accent-head">
        <label for="<?= $headerAccent ? 'site-brand-color' : 'visual-page-color' ?>"><?= $headerAccent ? 'Brand color' : 'Accent color' ?></label>
        <button type="button" data-accent-reset>
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 4v6h6M3 10a9 9 0 1 1 2 8"/></svg>
            <?= $headerAccent ? 'Match page' : 'Reset' ?>
        </button>
    </div>
    <div class="visual-accent-options" role="radiogroup" aria-label="Accent presets">
        <?php foreach ([
            'Crimson' => '#b42339', 'Tangerine' => '#f68a42', 'Saffron' => '#f3bf47',
            'Evergreen' => '#15705c', 'Cobalt' => '#2456d3', 'Violet' => '#7443ba',
        ] as $accentName => $accentValue): ?>
            <button type="button" role="radio" aria-checked="false" tabindex="-1"
                    data-accent-choice="<?= e($accentValue) ?>" aria-label="<?= e($accentName) ?>"
                    title="<?= e($accentName . ' ' . strtoupper($accentValue)) ?>">
                <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 5 5L20 7"/></svg>
            </button>
        <?php endforeach; ?>
    </div>
    <div class="visual-accent-controls">
        <div class="visual-accent-custom">
            <input type="color" <?= $headerAccent ? 'data-design-custom' : 'data-page-field="accent_color"' ?> id="<?= $headerAccent ? 'site-brand-color' : 'visual-page-color' ?>" title="Pick a custom color">
            <input type="text" data-page-hex aria-label="<?= $headerAccent ? 'Brand hex color' : 'Hex color' ?>" aria-describedby="<?= $headerAccent ? 'site-color-help' : 'visual-color-help' ?>"
                   autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="#2456D3">
        </div>
        <div class="visual-accent-sample">
            <span aria-hidden="true">Aa</span>
            <span role="status" aria-label="Text contrast" data-accent-contrast>
                <strong data-accent-ink></strong>
                <span data-accent-ratio></span>
            </span>
        </div>
    </div>
    <button type="button" data-accent-photo aria-haspopup="dialog">
        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="m12 7 5-5a3.54 3.54 0 0 1 5 5l-5 5M9 5l10 10M10 7 3 14v4l-1 4 4-1h4l7-7"/>
        </svg>
        Pick from photo
    </button>
    <p data-accent-help id="<?= $headerAccent ? 'site-color-help' : 'visual-color-help' ?>" role="status"></p>
</div>
