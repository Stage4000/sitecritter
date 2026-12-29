<div class="style-palette">
    <div class="palette-proof" aria-hidden="true">
        <svg viewBox="0 0 300 88" preserveAspectRatio="xMidYMid slice" width="300" height="88">
            <rect width="300" height="88" fill="var(--paper)"/>
            <rect x="150" width="150" height="88" fill="var(--ink)"/>
            <path d="M120 0h90v88h-90z" fill="var(--tint)"/>
            <path d="M233 0a82 82 0 0 0-82 82v6h82z" fill="var(--muted)"/>
            <circle cx="235" cy="44" r="28" fill="var(--paper)"/>
            <path d="M114 80Q180 32 240 75T330 54v40H95z" fill="var(--ink)"/>
            <path d="M150 84Q212 63 252 81T320 60" stroke="var(--tint)" fill="none" stroke-width="1.5"/>
            <text data-typeface="original" x="15" y="54" font-size="48" font-weight="bold" letter-spacing="-3" fill="var(--ink)">Aa</text>
            <path d="M16 68h73" stroke="var(--muted)" stroke-width="4"/>
        </svg>
    </div>
    <div class="palette-label">
        <strong data-palette-name></strong>
        <button type="button" aria-expanded="false" aria-controls="style-palette-fields" data-palette-edit>Edit colors</button>
    </div>
    <div class="palette-fields" id="style-palette-fields" hidden>
        <?php foreach (['paper' => 'Light background', 'tint' => 'Tinted background', 'ink' => 'Headings & dark blocks', 'muted' => 'Body text'] as $role => $label): ?>
            <div class="palette-field" data-palette-field="<?= $role ?>">
                <label for="palette-<?= $role ?>"><?= e($label) ?></label>
                <input type="color" aria-label="Pick <?= e(strtolower($label)) ?> color" aria-describedby="palette-hint">
                <input type="text" id="palette-<?= $role ?>" aria-describedby="palette-hint palette-issue" maxlength="9"
                       autocomplete="off" autocapitalize="none" spellcheck="false" dir="ltr">
            </div>
        <?php endforeach; ?>
        <p id="palette-hint">Use six hex digits, like #25493A. Dark blocks reverse the colors.</p>
        <p class="palette-ratio" data-palette-ratio></p>
        <p id="palette-issue" role="status"></p>
        <button type="button" data-palette-repair hidden>Adjust contrast</button>
    </div>
    <details class="palette-photos">
        <summary>
            <svg aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.6" width="20" height="20" viewBox="0 0 22 22">
                <rect width="18" height="16" x="2" y="3" rx="3"/><circle cx="8" cy="8" r="1.7"/>
                <path d="m3 16 5-4 3 2 4-5 5 5"/>
            </svg>
            Palettes from photos
        </summary>
        <div data-palette-local hidden>
            <input type="file" accept="image/png,image/jpeg,image/webp" hidden>
            <button type="button" data-palette-photo-file aria-describedby="palette-file-note">Choose from device</button>
            <p id="palette-file-note">JPG, PNG or WebP up to 2 MB. The photo stays on this device.</p>
            <p data-palette-file-status role="status"></p>
        </div>
        <div data-palette-samples hidden>
            <canvas width="360" height="144" aria-hidden="true"></canvas>
            <label for="palette-source">Source photo</label>
            <select id="palette-source"></select>
            <label class="palette-include"><input type="checkbox" data-palette-include>Also use the sampled color as one site accent</label>
            <div data-palette-options role="group" aria-label="Choose a photo palette"></div>
        </div>
        <p data-palette-empty role="status"></p>
        <button type="button" data-palette-refresh hidden>Refresh photo list</button>
    </details>
    <button type="button" data-palette-build>
        <svg aria-hidden="true" width="20" height="20" viewBox="0 0 20 20">
            <rect x="1" y="1" width="18" height="18" rx="6" fill="var(--palette-seed)" stroke="currentColor" stroke-opacity=".35"/>
        </svg>
        <span></span>
    </button>
</div>
<p data-palette-help>Use your own colors on light, tinted and dark blocks. Some designs keep their own color pairs.</p>
<div class="palette-review" hidden>
    <button type="button" data-palette-show aria-describedby="palette-position">
        <svg width="18" height="18" aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6">
            <rect x="2" y="3" width="16" height="14" rx="2"/><path d="M2 7h16m-8 0v10"/>
        </svg>
        <span>Show on page</span>
    </button>
    <p id="palette-position" role="status"></p>
</div>
<p class="visually-hidden" role="status" data-palette-announce></p>
