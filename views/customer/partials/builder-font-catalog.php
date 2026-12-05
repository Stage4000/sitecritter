<details class="mt-3 border rounded p-3" id="builder-font-picker" data-builder-font-catalog
    data-font-available="<?= e(json_encode($available_google_fonts ?? [], JSON_THROW_ON_ERROR)) ?>">
    <summary class="fw-semibold">Explore Google Fonts</summary>
    <p class="small text-muted mt-2 mb-2"><?php if (!empty($available_google_fonts)): ?>Browse every family. To apply an installed font, open this picker from a reusable text style, then save settings.<?php else: ?>Browse the full catalog and open specimens on Google Fonts. Applying a Google font to this site isn’t available yet.<?php endif; ?></p>
    <p class="fw-semibold mt-2" data-font-target hidden></p>
    <button class="btn btn-sm btn-outline-secondary mb-2" type="button" style="min-height:44px" data-font-cancel hidden>Return to text style</button>
    <div data-font-controls hidden>
        <label class="form-label" for="builder-font-query">Search by family name</label>
        <input class="form-control mb-2" id="builder-font-query" type="search" maxlength="160" autocomplete="off">
        <label class="form-label" for="builder-font-category">Style</label>
        <select class="form-select mb-2" id="builder-font-category">
            <option value="">All styles</option>
            <option value="sans-serif">Sans serif</option>
            <option value="serif">Serif</option>
            <option value="display">Display</option>
            <option value="handwriting">Handwriting</option>
            <option value="monospace">Monospace</option>
        </select>
        <p class="small mt-2" role="status" data-font-status></p>
        <ul class="list-unstyled d-grid gap-2" data-font-results></ul>
        <div class="d-flex flex-wrap gap-2">
            <button class="btn btn-sm btn-outline-secondary" type="button" data-font-previous>Previous 20</button>
            <button class="btn btn-sm btn-outline-secondary" type="button" data-font-next>Next 20</button>
        </div>
    </div>
    <p class="small mt-2 mb-0"><a href="https://fonts.google.com/" target="_blank" rel="noopener noreferrer">Browse on Google Fonts (opens in a new tab)</a></p>
</details>
