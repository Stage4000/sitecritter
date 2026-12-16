<div class="site-design-tabs" role="group" aria-label="Header settings">
    <button type="button" data-design-tab="design" aria-pressed="true">Design</button>
    <button type="button" data-design-tab="menu" aria-pressed="false">Menu links</button>
    <button type="button" data-design-tab="notice" aria-pressed="false">Notice</button>
</div>
<div data-design-content="design">
    <h3>Layout</h3>
    <div role="group" class="site-design-models" aria-label="Header layout">
        <?php foreach (['original' => 'Original', 'studio' => 'Studio', 'journal' => 'Journal', 'island' => 'Island'] as $key => $name): ?>
            <button type="button" data-design-layout="<?= $key ?>" aria-pressed="false">
                <span class="header-example" aria-hidden="true">
                    <span class="header-example-nav"><i></i><i></i><i></i></span>
                    <span class="header-example-body"></span>
                </span>
                <span><?= $name ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <p data-design-original>Original uses your site name and page titles. Editing a setting starts a Studio layout.</p>
    <label class="studio-field">
        <span class="studio-label">Brand name</span>
        <input type="text" data-header-brand maxlength="80" autocomplete="off">
    </label>
    <h3>Brand mark</h3>
    <div role="group" class="site-design-switch" aria-label="Brand mark">
        <button type="button" data-header-mark="text">Text</button>
        <button type="button" data-header-mark="initials">Initials</button>
        <button type="button" data-header-mark="logo" aria-haspopup="dialog">Logo</button>
    </div>
    <div class="header-logo" hidden>
        <button type="button" class="studio-button" data-header-logo aria-haspopup="dialog">
            <img alt="" width="52" height="36">Replace logo
        </button>
        <label><input type="checkbox" data-header-only> Show logo only</label>
        <p>Use the brand name to describe the logo for screen readers.</p>
    </div>
    <h3>Background</h3>
    <div role="group" class="site-design-switch" aria-label="Header background">
        <button type="button" data-design-tone="paper">Paper</button>
        <button type="button" data-design-tone="ink">Ink</button>
        <button type="button" data-design-tone="color">Brand</button>
    </div>
    <?php $headerAccent = true; require __DIR__ . '/builder-accent-controls.php'; ?>
</div>
<div data-design-content="menu" hidden>
    <h3>Site menu</h3>
    <p>Change the order and link names here. Page titles and addresses stay the same.</p>
    <p data-header-empty hidden>Save a public page and turn on “Show in site menu” in Page setup to add it here.</p>
    <div data-header-links>
        <label class="studio-field">
            <span class="studio-label">Highlight as a button</span>
            <select data-header-action></select>
        </label>
        <p data-header-feature hidden>The button appears last in the menu.</p>
        <ol data-header-items aria-label="Saved menu links"></ol>
        <p>Use the arrows or Alt + ↑ and Alt + ↓ to move links. Only saved pages appear in this list.</p>
    </div>
</div>
<div data-design-content="notice" hidden>
    <h3>Announcement bar</h3>
    <p>Share a short update above the menu on every page. Leave the message empty to hide the bar.</p>
    <label class="studio-field">
        <span class="studio-label">Message</span>
        <input data-header-notice type="text" maxlength="120" placeholder="Winter dates are open for booking" autocomplete="off">
    </label>
    <label class="studio-field" data-header-destination>
        <span class="studio-label">Link to a page (optional)</span>
        <select data-header-notice-page></select>
    </label>
    <p data-header-notice-help hidden>The bar is hidden if this link leaves the site menu.</p>
</div>
<template data-header-row>
    <li>
        <label class="studio-field">
            <span></span>
            <input type="text" autocomplete="off" maxlength="48">
        </label>
        <div class="header-move">
            <button type="button" data-direction="-1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
            </button>
            <button type="button" data-direction="1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v16m-7-7 7 7 7-7"/></svg>
            </button>
        </div>
    </li>
</template>
