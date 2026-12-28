<div class="visual-style-tools" hidden>
    <div role="group" aria-label="Reuse background, spacing and animation">
        <button type="button" data-style-copy title="Copy background, spacing and animation" aria-describedby="visual-style-note">
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="M8 3h11a2 2 0 0 1 2 2v4H7V4a1 1 0 0 1 1-1Zm-1 3H3v8h11v3m-2 0h4v5h-4z"/></svg>
            Copy style
        </button>
        <button type="button" data-style-paste aria-describedby="visual-style-note" disabled>
            <svg aria-hidden="true" viewBox="0 0 24 24"><rect x="8" y="2" width="8" height="5" rx="1"/><path d="M8 5H5a1 1 0 0 0-1 1v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a1 1 0 0 0-1-1h-3M8 12h8m-8 5h5"/></svg>
            Paste style
        </button>
        <button type="button" data-match-open aria-haspopup="dialog" title="Apply selected settings to other blocks on this page" hidden>
            <svg aria-hidden="true" viewBox="0 0 24 24"><path d="m12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5"/></svg>
            Match styles
        </button>
    </div>
    <small id="visual-style-note" role="status">Background, spacing and animation</small>
</div>
<template data-type-palette>
    <div class="visual-type-palette">
        <div role="group" aria-label="Text to style" data-type-fields></div>
        <div class="visual-type-example">
            <p data-type-excerpt dir="auto"></p>
            <button type="button" data-type-locate title="Show this text on the canvas" aria-label="Show this text on the canvas" hidden>
                <svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round">
                    <path d="M8 4H4v4m12-4h4v4M4 16v4h4m12-4v4h-4M9 9h6m-3 0v6"/>
                </svg>
            </button>
        </div>
        <div role="group" aria-label="Choose a text style" data-type-choices>
            <button type="button" data-type-role="">
                <span class="visual-type-specimen" aria-hidden="true">↶</span>
                <span>Page style</span>
                <small>Inherit</small>
            </button>
            <?php foreach (\App\Services\BuilderTextTypography::ROLES as $typeRole => $typeLabel): ?>
                <button type="button" data-type-role="<?= e($typeRole) ?>">
                    <span class="visual-type-specimen" aria-hidden="true">Aa</span>
                    <span><?= e($typeLabel) ?></span>
                    <small></small>
                </button>
            <?php endforeach; ?>
        </div>
        <p data-type-note role="status"></p>
        <details class="studio-entry" data-type-all>
            <summary>Edit all text styles</summary>
        </details>
        <template data-type-measures>
            <?php foreach (\App\Services\BuilderTextTypography::ROLES as $typeRole => $typeLabel): ?>
                <span data-measure="<?= e($typeRole) ?>" style="<?= e(\App\Services\BuilderTextTypography::roleStyle($typeRole)) ?>"></span>
            <?php endforeach; ?>
        </template>
    </div>
</template>
<div class="visual-spacing" role="group" aria-label="Adjust section spacing" hidden>
    <div class="visual-spacing-tools">
        <button type="button" data-space-guides aria-pressed="false" aria-describedby="visual-spacing-note">
            <svg aria-hidden="true" viewBox="0 0 24 24">
                <path d="M3 3h18M3 21h18M12 6v12M8 10l4-4 4 4M8 14l4 4 4-4"/>
            </svg>
            Show guides
        </button>
        <button type="button" data-space-link aria-label="Link top and bottom spacing" title="Adjust both edges together" aria-pressed="false">
            <svg aria-hidden="true" viewBox="0 0 24 24">
                <path d="m14 4 1-1a5 5 0 0 1 7 7l-3 3a5 5 0 0 1-7 0M10 20l-1 1a5 5 0 0 1-7-7l3-3a5 5 0 0 1 7 0"/>
                <path class="visual-unlinked" d="M4 4 1 1m8 4V1M1 9h4m15 11 3 3m-8-4v4m8-8h-4"/>
            </svg>
            Link edges
        </button>
    </div>
    <?php foreach (['top' => 'Top', 'bottom' => 'Bottom'] as $edge => $label): ?>
        <div class="visual-spacing-row">
            <label>
                <span><?= e($label) ?></span>
                <input type="range" data-space="<?= e($edge) ?>" aria-label="<?= e($label) ?> spacing" aria-describedby="visual-spacing-note">
                <span data-size aria-hidden="true"></span>
            </label>
            <button type="button" data-space-reset aria-label="Reset <?= e($edge) ?> spacing" title="Reset <?= e($edge) ?> spacing to the preset">
                <svg aria-hidden="true" viewBox="0 0 24 24">
                    <path d="M3 4v6h6M3.5 10A8.5 8.5 0 1 1 6 18"/>
                </svg>
            </button>
        </div>
    <?php endforeach; ?>
    <small id="visual-spacing-note">Sizes adapt to the preview width.</small>
    <template data-space-overlay>
        <div class="visual-space-layer" hidden>
            <?php foreach (['top' => 'Top', 'bottom' => 'Bottom'] as $edge => $label): ?>
                <div data-space-band="<?= e($edge) ?>">
                    <button type="button" tabindex="-1" aria-label="Edit <?= e($edge) ?> spacing" title="Drag to adjust <?= e($edge) ?> spacing or select to use the slider">
                        <span>
                            <svg width="16" height="16" aria-hidden="true" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round" stroke-linecap="round">
                                <path d="M5 5l3-3 3 3M5 11l3 3 3-3M8 2v12"/>
                            </svg>
                            <span data-space-size></span>
                        </span>
                    </button>
                </div>
            <?php endforeach; ?>
        </div>
    </template>
</div>
