<?php
// Curated combinations of the same controls available on the other tabs.
// Only the individual values are saved, so a look can always be customized.
$styleLooks = [
    'grove' => ['Grove', 'editorial', 'pill', 'standard', '#21634e', 'studio-hero'],
    'coast' => ['Cobalt', 'modern', 'soft', 'wide', '#2456d3', ''],
    'clay'  => ['Ember', 'modern', 'square', 'wide', '#b63720', 'table-detail'],
    'iris'  => ['Iris', 'humanist', 'pill', 'standard', '#7443ba', ''],
    'linen' => ['Linen', 'editorial', 'soft', 'narrow', '#815329', 'stay-hero'],
    'slate' => ['Graphite', 'modern', 'square', 'standard', '#24272e', ''],
];
$stylePalettes = \App\Services\BuilderSiteStyles::PALETTES;
?>
<div class="site-style-navigation">
    <div class="site-design-tabs" role="group" aria-label="Style settings">
        <button type="button" data-design-tab="looks" aria-pressed="true">Looks</button>
        <button type="button" data-design-tab="colors" aria-pressed="false">Colors</button>
        <button type="button" data-design-tab="details" aria-pressed="false">Type &amp; layout</button>
        <button type="button" data-design-tab="icon" aria-label="Site icon" aria-pressed="false">Icon</button>
    </div>
</div>
<?php require __DIR__ . '/builder-canvas-icon.php'; ?>
<div data-design-content="looks">
    <h3>Choose a look</h3>
    <p>Try a palette, accent, font and layout together. Fine-tune any part in the other tabs.</p>
    <div class="site-looks" role="group" aria-label="Coordinated styles">
        <?php foreach ($styleLooks as $palette => [$lookName, $font, $buttons, $width, $color, $image]):
            [$paper, $tint, $ink] = $stylePalettes[$palette];
            $look = compact('palette', 'font', 'buttons', 'width', 'color') + ['source' => 'site'];
            ?>
            <button type="button" data-style-look="<?= $palette ?>" data-look-values="<?= e(json_encode($look, JSON_THROW_ON_ERROR)) ?>"
                    aria-pressed="false" aria-label="<?= $lookName ?>, <?= $font ?>, <?= $buttons ?> buttons, <?= $width ?> width">
                <span class="site-look-art" aria-hidden="true" data-typeface="<?= $font ?>">
                    <svg width="160" height="88" viewBox="0 0 160 88" preserveAspectRatio="xMidYMid slice">
                        <rect width="160" height="88" fill="<?= $tint ?>"/>
                        <?php if ($palette === 'coast'): ?>
                            <path fill="<?= $color ?>" d="M76 88 140 0h24v88z"/>
                            <path fill="<?= $ink ?>" d="m112 88 48-65v65z"/>
                            <circle cx="111" cy="30" r="13" fill="<?= $paper ?>"/>
                        <?php elseif ($palette === 'iris'): ?>
                            <g fill="<?= $color ?>" transform="translate(129 44)">
                                <?php for ($rotation = 0; $rotation < 180; $rotation += 30): ?>
                                    <rect x="-7" y="-45" width="14" height="90" rx="7" transform="rotate(<?= $rotation ?>)"/>
                                <?php endfor; ?>
                                <circle r="12" fill="<?= $paper ?>"/>
                            </g>
                        <?php elseif ($palette === 'slate'): ?>
                            <g fill="none" stroke="<?= $ink ?>" stroke-width="4">
                                <?php for ($radius = 16; $radius < 80; $radius += 8): ?>
                                    <circle cx="160" cy="74" r="<?= $radius ?>"/>
                                <?php endfor; ?>
                            </g>
                        <?php endif; ?>
                        <text x="10" y="52" font-size="43" letter-spacing="-3" fill="<?= $ink ?>">Aa</text>
                        <rect x="13" y="64" width="38" height="10" rx="<?= $buttons === 'square' ? 0 : ($buttons === 'pill' ? 5 : 2) ?>" fill="<?= $color ?>"/>
                    </svg>
                    <?php if ($image !== ''): ?>
                        <img src="/assets/builder-demos/<?= $image ?>-thumb.webp" alt="" width="88" height="88">
                    <?php endif; ?>
                </span>
                <span class="site-look-name"><?= $lookName ?>
                    <svg width="46" height="18" aria-hidden="true" viewBox="0 0 46 18" stroke="currentColor" stroke-opacity=".18">
                        <circle cx="9" cy="9" r="8" fill="<?= $tint ?>"/>
                        <circle cx="23" cy="9" r="8" fill="<?= $ink ?>"/>
                        <circle cx="37" cy="9" r="8" fill="<?= $color ?>"/>
                    </svg>
                </span>
            </button>
        <?php endforeach; ?>
    </div>
    <p>Looks use one accent across the site. Choose <strong>Page accents</strong> in Colors to bring back individual page colors.</p>
    <button type="button" data-style-reset>Use original styles</button>
</div>
<div data-design-content="colors" hidden>
    <h3>Accent color</h3>
    <div class="site-design-switch" role="group" aria-label="Accent source">
        <button type="button" data-style-source="page" aria-pressed="false">Page accents</button>
        <button type="button" data-style-source="site" aria-pressed="false">One site accent</button>
    </div>
    <p data-style-source-note></p>
    <?php $headerAccent = true; require __DIR__ . '/builder-accent-controls.php'; ?>
    <h3>Block palette</h3>
    <?php require __DIR__ . '/builder-style-palette.php'; ?>
    <h3>Preset palettes</h3>
    <div class="site-palette-list" role="group" aria-label="Block palette">
        <?php foreach ($stylePalettes as $palette => [$paper, $tint, $ink]): ?>
            <button type="button" data-style-palette="<?= $palette ?>" aria-pressed="false"
                    data-style-colors="<?= e(json_encode($stylePalettes[$palette], JSON_THROW_ON_ERROR)) ?>">
                <svg aria-hidden="true" width="54" height="24" viewBox="0 0 54 24">
                    <path d="M0 0h18v24H0z" fill="<?= $paper ?>"/>
                    <path d="M18 0h18v24H18z" fill="<?= $tint ?>"/>
                    <path d="M36 0h18v24H36z" fill="<?= $ink ?>"/>
                </svg>
                <?= ucfirst($palette) ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>
<div data-design-content="details" hidden>
    <h3>Typography</h3>
    <div class="site-type-list" role="group" aria-label="Font pair">
        <?php foreach (\App\Services\BuilderTypography::choices() as $font => $label): ?>
            <button type="button" data-style-font="<?= $font ?>" aria-pressed="false">
                <span aria-hidden="true" data-typeface="<?= $font ?>">Aa</span>
                <span><?= e($label) ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <p>Individual text settings take priority over this font pair.</p>
    <h3>Page buttons</h3>
    <div class="site-shape-list" role="group" aria-label="Button shape">
        <?php foreach (['original', 'square', 'soft', 'pill'] as $shape): ?>
            <button type="button" data-style-buttons="<?= $shape ?>" aria-pressed="false">
                <span aria-hidden="true"></span><?= ucfirst($shape) ?>
            </button>
        <?php endforeach; ?>
    </div>
    <h3>Content width</h3>
    <div class="site-design-switch" role="group" aria-label="Maximum content width">
        <?php foreach (['narrow', 'standard', 'wide'] as $width): ?>
            <button type="button" data-style-width="<?= $width ?>" aria-pressed="false"><?= ucfirst($width) ?></button>
        <?php endforeach; ?>
    </div>
    <p>Sets the maximum width on larger screens. Content still fits the screen on mobile.</p>
</div>
