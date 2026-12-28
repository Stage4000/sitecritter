<div data-design-content="icon" class="site-icon" hidden>
    <h3>Site icon</h3>
    <p>Help visitors spot your site in tabs and bookmarks.</p>
    <div class="site-icon-preview" data-icon-preview aria-label="Browser tab preview" role="group">
        <div class="site-icon-tile">
            <svg aria-hidden="true" viewBox="0 0 24 24" width="32" height="32" fill="none" stroke="currentColor" stroke-width="1.4">
                <circle cx="12" cy="12" r="10"/><ellipse cx="12" cy="12" rx="4" ry="10"/><path d="M2 12h20"/>
            </svg>
            <img alt="" width="64" height="64" hidden>
        </div>
        <?php foreach (['light', 'dark'] as $iconScheme): ?>
            <div class="site-icon-tab site-icon-<?= $iconScheme ?>" aria-hidden="true">
                <span><img width="16" height="16" alt="" hidden></span><b></b>
                <svg width="12" height="12" viewBox="0 0 12 12" stroke="currentColor"><path d="m2 2 8 8M2 10l8-8"/></svg>
            </div>
        <?php endforeach; ?>
    </div>
    <div class="site-icon-line">
        <p role="status" data-icon-status></p>
        <button type="button" data-icon-dismiss hidden>Cancel</button>
        <button type="button" data-icon-remove hidden>Remove icon</button>
    </div>
    <div class="site-design-switch" role="group" aria-label="Create an icon">
        <button type="button" data-icon-mode="initials" aria-pressed="true">Initials</button>
        <button type="button" data-icon-mode="symbol" aria-pressed="false">Symbol</button>
        <button type="button" data-icon-mode="picture" aria-pressed="false">Image</button>
    </div>
    <div data-icon-section="initials">
        <div class="site-icon-line">
            <label class="studio-field">One or two letters or digits
                <input type="text" data-icon-text autocomplete="off" spellcheck="false" dir="auto">
            </label>
            <button type="button" class="site-icon-action" data-icon-use>Use initials</button>
        </div>
    </div>
    <div data-icon-section="symbol" hidden>
        <div class="site-icon-symbols" role="group" aria-label="Choose a symbol">
            <?php foreach (\App\Services\BuilderSiteIcon::SYMBOLS as $iconName => $iconPath): ?>
                <button type="button" data-icon-symbol="<?= e($iconName) ?>" aria-pressed="false" aria-label="<?= e(ucfirst($iconName)) ?>" title="<?= e(ucfirst($iconName)) ?>">
                    <svg width="24" height="24" viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" fill-rule="evenodd" d="<?= e($iconPath) ?>"/></svg>
                </button>
            <?php endforeach; ?>
        </div>
    </div>
    <div data-icon-background>
        <h3>Shape</h3>
        <div class="site-design-switch" role="group" aria-label="Icon shape">
            <?php foreach (['soft' => 'Rounded', 'square' => 'Square', 'circle' => 'Circle'] as $shape => $shapeLabel): ?>
                <button type="button" data-icon-shape="<?= $shape ?>" aria-pressed="false"><i aria-hidden="true"></i><?= $shapeLabel ?></button>
            <?php endforeach; ?>
        </div>
        <h3>Background</h3>
        <div class="site-icon-line site-icon-colors">
            <button type="button" data-icon-accent aria-pressed="true"><i aria-hidden="true"></i>Site accent</button>
            <button type="button" data-icon-page aria-pressed="false"><i aria-hidden="true"></i>Page color</button>
            <label><input type="color" data-icon-color>Custom</label>
        </div>
        <p data-icon-color-note></p>
    </div>
    <div data-icon-section="picture" hidden>
        <input type="file" data-icon-file accept="image/png,image/jpeg,image/webp" aria-label="Icon image" hidden>
        <button type="button" class="site-icon-action" data-icon-browse>Choose image</button>
        <p>PNG, JPEG or WebP, up to 5 MB. Only the finished 64 × 64 icon leaves your device. Choose the original again to recrop after saving.</p>
        <div data-icon-crop hidden>
            <canvas width="192" height="192" tabindex="0" role="group" aria-label="Position image" aria-describedby="icon-move-help"></canvas>
            <p id="icon-move-help">Drag or use arrow keys to position. Hold Shift for larger steps.</p>
            <label class="site-icon-zoom">Zoom <input type="range" min="100" max="400" step="5" value="100" data-icon-zoom><output>100%</output></label>
            <div class="site-design-switch" role="group" aria-label="Image fit">
                <button type="button" data-icon-fit="cover" aria-pressed="true">Fill</button>
                <button type="button" data-icon-fit="contain" aria-pressed="false">Fit</button>
                <button type="button" data-icon-center>Center</button>
            </div>
        </div>
    </div>
    <p data-icon-error role="alert" hidden></p>
</div>
