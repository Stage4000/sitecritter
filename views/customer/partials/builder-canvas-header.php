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
    <div class="menu-overview">
        <h3>Site menu</h3>
        <select data-menu-jump hidden aria-label="Jump to a link"></select>
        <button type="button" data-menu-undo hidden>
            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M8 4 3 9l5 5M4 9h10a6 6 0 1 1 0 12h-4"/>
            </svg>
            Undo move
        </button>
    </div>
    <p data-header-empty hidden>Save a public page and turn on “Show in site menu” in Page setup to add it here.</p>
    <div data-header-links>
        <p>To make a submenu, choose “Under…” below a link. Editing a label leaves its page title and address unchanged.</p>
        <label class="studio-field">
            <span class="studio-label">Highlight as a button</span>
            <select data-header-action></select>
        </label>
        <p data-header-feature hidden>The button always comes last.</p>
        <p data-menu-help hidden>Only top-level links without submenus can be buttons.</p>
        <div class="menu-tally">
            <span data-menu-count></span>
            <span data-menu-nested></span>
        </div>
        <ol data-header-items aria-label="Saved menu links"></ol>
        <p>Use Alt + ↑ or ↓ to reorder links. Alt + → groups a main link under the previous main link. Alt + ← brings it back to the main menu.</p>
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
            <span class="menu-address"><bdi dir="ltr"></bdi><small data-menu-tag></small></span>
            <input type="text" autocomplete="off" maxlength="48">
        </label>
        <div class="header-move">
            <div class="menu-placement">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M6 4v11a2 2 0 0 0 2 2h9M3 4h6M14 12l5 5-5 5"/>
                </svg>
                <select data-menu-parent></select>
            </div>
            <button type="button" data-menu-ungroup hidden>Ungroup</button>
            <button type="button" data-direction="-1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
            </button>
            <button type="button" data-direction="1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v16m-7-7 7 7 7-7"/></svg>
            </button>
        </div>
    </li>
</template>
