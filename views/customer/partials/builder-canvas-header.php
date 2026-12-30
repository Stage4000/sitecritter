<div class="site-design-tabs" role="group" aria-label="Header settings">
    <button type="button" data-design-tab="design" aria-pressed="true">Design</button>
    <button type="button" data-design-tab="menu" aria-pressed="false">Menu links</button>
    <button type="button" data-design-tab="notice" aria-pressed="false">Notice</button>
</div>
<div data-design-content="design">
    <h3>Layout</h3>
    <div role="group" class="site-design-models" aria-label="Header layout">
        <?php foreach ([
            'original' => ['Original', 'Site name & page titles'],
            'studio' => ['Studio', 'Inline brand & links'],
            'journal' => ['Journal', 'Centered masthead'],
            'island' => ['Island', 'Inset navigation bar'],
        ] as $key => [$name, $description]): ?>
            <button type="button" data-design-layout="<?= $key ?>" aria-pressed="false"
                    aria-label="<?= $name ?>" aria-describedby="header-layout-<?= $key ?>">
                <span class="header-example" aria-hidden="true">
                    <span class="header-example-nav"><i></i><i></i><i></i></span>
                    <span class="header-example-body"></span>
                </span>
                <span class="header-example-title"><?= $name ?></span>
                <small id="header-layout-<?= $key ?>"><?= e($description) ?></small>
            </button>
        <?php endforeach; ?>
    </div>
    <p data-design-original>Editing a setting starts the Studio layout. Choose Original to use the site name and page titles again.</p>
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
            <span>Undo move</span>
        </button>
    </div>
    <p data-header-empty hidden>Save a public page and turn on “Show in site menu” in Page setup to add it here.</p>
    <div data-header-links>
        <button type="button" data-menu-sections aria-haspopup="dialog">
            <svg aria-hidden="true" width="26" height="26" viewBox="0 0 26 26" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="3.5" width="17" height="19" rx="3"/><path d="M2 10h17M6 7h2m3 0h4M6 14h6m-6 4h4"/>
                <path d="M16 17h8m-4-4v8" stroke-width="2"/>
            </svg>
            <span>Add section links<small data-menu-summary></small></span>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m9 6 6 6-6 6"/></svg>
        </button>
        <p data-menu-guide hidden>To link to a block, choose <strong>Design → Section link</strong> on the block and save the page. Enabled contact form blocks already have a link.</p>
        <p>Choose “Under…” to group links. Menu labels leave your page titles and addresses unchanged.</p>
        <label class="studio-field">
            <span class="studio-label">Highlight as a button</span>
            <select data-header-action></select>
        </label>
        <p data-header-feature hidden>The button comes last. On large menus it stays visible even when the menu is closed.</p>
        <p data-menu-help hidden>Only top-level links without submenus can be buttons.</p>
        <div class="menu-tally">
            <span data-menu-count></span>
            <span data-menu-nested></span>
            <button type="button" data-menu-arrange aria-pressed="false" hidden>Arrange links</button>
        </div>
        <p data-arrange-help hidden>Drag a handle or use the arrows to reorder links at the same level. Groups move together. Select a name to edit it.</p>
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
<template data-menu-picker>
    <dialog class="menu-sections" aria-labelledby="menu-sections-title">
        <div class="menu-sections-title">
            <div>
                <h2 id="menu-sections-title">Add section links</h2>
                <p>Pick the places visitors should reach from your menu.</p>
            </div>
            <button type="button" data-section-close aria-label="Close section picker">
                <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </div>
        <div class="menu-sections-source">
            <label class="studio-field">
                <span class="studio-label">Saved page</span>
                <select data-section-page autofocus></select>
            </label>
            <button type="button" data-section-toggle aria-pressed="false">Preview</button>
        </div>
        <div class="menu-sections-body">
            <div class="menu-sections-choices">
                <div class="menu-sections-all">
                    <strong>On this page</strong>
                    <button type="button" data-section-all>Select all</button>
                </div>
                <div data-section-options></div>
                <p>Missing a block? Open <strong>Design → Section link</strong> on the block and save the page.</p>
            </div>
            <div class="menu-sections-sample">
                <div class="menu-sections-caption">
                    <span>Saved preview</span>
                    <strong data-section-title dir="auto"></strong>
                </div>
                <div data-section-paper>
                    <div data-section-state>
                        <p role="status">Loading saved page…</p>
                        <button type="button" data-section-retry hidden>Try again</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="menu-sections-actions">
            <p role="status" data-section-count></p>
            <button type="button" data-section-cancel>Cancel</button>
            <button type="button" class="studio-primary" data-section-apply disabled>Add links</button>
        </div>
    </dialog>
</template>
<template data-header-row>
    <li>
        <label class="studio-field">
            <span class="menu-address"><bdi dir="ltr"></bdi><small data-menu-tag></small></span>
            <input type="text" autocomplete="off" maxlength="48">
        </label>
        <div class="menu-compact">
            <span data-menu-grip aria-hidden="true">
                <svg width="20" height="22" viewBox="0 0 20 22" stroke="currentColor" stroke-width="3.5" stroke-linecap="round">
                    <path d="M7 5h0m6 0h0M7 11h0m6 0h0M7 17h0m6 0h0"/>
                </svg>
            </span>
            <button type="button" data-menu-edit><strong dir="auto"></strong><small dir="ltr"></small></button>
        </div>
        <div class="header-move">
            <div class="menu-placement">
                <svg width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M6 4v11a2 2 0 0 0 2 2h9M3 4h6M14 12l5 5-5 5"/>
                </svg>
                <select data-menu-parent></select>
            </div>
            <button type="button" data-menu-ungroup hidden>Ungroup</button>
            <button type="button" data-menu-remove hidden title="Remove section link">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                    <path d="m6 6 12 12M18 6 6 18"/>
                </svg>
            </button>
            <button type="button" data-direction="-1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20V4m-7 7 7-7 7 7"/></svg>
            </button>
            <button type="button" data-direction="1">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v16m-7-7 7 7 7-7"/></svg>
            </button>
        </div>
    </li>
</template>
