<template data-dialog-stylesheet="/assets/builder-canvas-footer.css?v=1"></template>
<div class="site-design-tabs" role="group" aria-label="Footer settings">
    <button type="button" data-design-tab="design" aria-pressed="true">Design</button>
    <button type="button" data-design-tab="details" aria-pressed="false">Details</button>
    <button type="button" data-design-tab="links" aria-pressed="false">Links</button>
</div>
<div data-design-content="design">
    <h3>Layout</h3>
    <div role="group" class="site-design-models" aria-label="Footer layout">
        <?php foreach (['original' => 'Original', 'columns' => 'Columns', 'spotlight' => 'Spotlight', 'card' => 'Card'] as $layoutKey => $layoutName): ?>
            <button type="button" data-design-layout="<?= $layoutKey ?>" aria-pressed="false">
                <span class="footer-example" aria-hidden="true"><span><i></i><i></i><i></i></span></span>
                <span><?= $layoutName ?></span>
            </button>
        <?php endforeach; ?>
    </div>
    <p data-design-original>Original uses your current Website settings. Editing a field starts the Columns layout.</p>
    <label class="studio-field">
        <span class="studio-label">Headline</span>
        <input type="text" data-footer-field="headline" maxlength="100" autocomplete="off">
    </label>
    <label class="studio-field">
        <span class="studio-label">Short description</span>
        <textarea data-footer-field="summary" rows="3" maxlength="280" placeholder="Give visitors a reason to get in touch."></textarea>
    </label>
    <h3>Background</h3>
    <div role="group" class="site-design-switch" aria-label="Footer background">
        <button type="button" data-design-tone="paper">Paper</button>
        <button type="button" data-design-tone="ink">Ink</button>
        <button type="button" data-design-tone="color">Brand</button>
    </div>
    <?php $headerAccent = true; require __DIR__ . '/builder-accent-controls.php'; ?>
    <button type="button" class="footer-add" data-match-header hidden>
        <span aria-hidden="true"></span>Match header color
    </button>
</div>
<div data-design-content="details" hidden>
    <h3>Business details</h3>
    <p>These public details are shared with Website settings. Use information visitors can see.</p>
    <label class="studio-field">
        <span class="studio-label">Business name</span>
        <input type="text" data-footer-detail="business_name" maxlength="255" autocomplete="off">
    </label>
    <label class="footer-toggle"><input type="checkbox" data-footer-toggle="showContact"> Show contact details and hours</label>
    <div data-footer-contacts>
        <label class="studio-field">
            <span class="studio-label">Phone</span>
            <input type="tel" data-footer-detail="business_phone" maxlength="80" autocomplete="off">
        </label>
        <label class="studio-field">
            <span class="studio-label">Public email</span>
            <input type="email" data-footer-detail="business_email" maxlength="254" autocomplete="off" aria-describedby="footer-email-help">
        </label>
        <p class="footer-error" id="footer-email-help" hidden>Enter a public email address, like hello@example.com.</p>
        <label class="studio-field">
            <span class="studio-label">Address</span>
            <textarea data-footer-detail="business_address" maxlength="500" rows="3"></textarea>
        </label>
        <label class="studio-field">
            <span class="studio-label">Opening hours</span>
            <textarea data-footer-field="hours" maxlength="200" rows="3" placeholder="Monday to Friday, 9 am to 5 pm"></textarea>
        </label>
    </div>
    <label class="studio-field">
        <span class="studio-label">Footer note</span>
        <textarea data-footer-detail="footer_text" maxlength="1000" rows="2" placeholder="Copyright or a short sign-off"></textarea>
    </label>
</div>
<div data-design-content="links" hidden>
    <div data-footer-destinations>
        <h3>Featured button</h3>
        <label class="studio-field">
            <span class="studio-label">Link to a page</span>
            <select data-footer-action></select>
        </label>
        <label class="studio-field" data-footer-button hidden>
            <span class="studio-label">Button text</span>
            <input type="text" data-footer-field="actionLabel" maxlength="48" autocomplete="off">
        </label>
        <div class="footer-link-summary">
            <h3>Page links <span data-footer-count></span></h3>
            <button type="button" data-footer-choose aria-haspopup="dialog">
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                    <path d="M2 4l1.5 1.5L7 2M9 4h9M2 10l1.5 1.5L7 8m2 2h9M2 16l1.5 1.5L7 14m2 2h9"/>
                </svg>
                Choose pages
            </button>
        </div>
        <p data-footer-links-help>Use the arrows or Alt + Up and Alt + Down to reorder links.</p>
        <div data-footer-reserved hidden>
            <strong></strong>
            <p>This page appears only as a button. Its usual link keeps its place and label.</p>
            <button type="button" data-footer-restore>Return to links</button>
            <button type="button" data-footer-release>Free link slot</button>
        </div>
        <dialog class="footer-chooser" aria-labelledby="footer-chooser-title" aria-describedby="footer-chooser-help">
            <header>
                <h2 id="footer-chooser-title">Choose footer pages</h2>
                <button type="button" data-footer-cancel aria-label="Close page chooser">
                    <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                        <path d="M4 4l12 12M4 16 16 4"/>
                    </svg>
                </button>
            </header>
            <div class="footer-chooser-body">
                <p id="footer-chooser-help">Keep the links you want. New links follow in the order you select them.</p>
                <div class="footer-chooser-controls">
                    <input type="search" placeholder="Find a title or address" aria-label="Find footer pages" maxlength="255" autocomplete="off" data-footer-search>
                    <button type="button" data-footer-chosen aria-pressed="false">Selected only</button>
                </div>
                <p data-footer-slot-note hidden></p>
                <p role="status" data-footer-found></p>
                <div data-footer-choices role="group" aria-label="Public pages"></div>
                <button type="button" data-footer-clear hidden>Show all pages</button>
            </div>
            <div class="footer-chooser-actions">
                <strong data-footer-tally role="status"></strong>
                <button type="button" class="studio-primary" data-footer-apply>Update links</button>
            </div>
        </dialog>
        <ol data-footer-items aria-label="Footer page links"></ol>
        <label class="studio-field">
            <span class="studio-label">Add a page link</span>
            <select data-footer-add-page></select>
        </label>
    </div>
    <p data-footer-no-pages hidden>Save a public page and turn on “Show in site menu” in Page setup to link it here.</p>
    <h3>Social profiles</h3>
    <p data-footer-unavailable hidden>Some profiles need review in Website settings. Your saved links will be preserved.</p>
    <div data-footer-social-controls>
        <p>These links are shared with Website settings.</p>
        <label class="footer-toggle"><input type="checkbox" data-footer-toggle="showSocial"> Show social profiles</label>
        <div data-footer-social>
            <ol data-footer-profiles aria-label="Social profiles"></ol>
            <button type="button" class="footer-add" data-footer-add-profile>
                <svg width="18" height="18" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M10 3v14M3 10h14"/></svg>
                Add profile
            </button>
        </div>
    </div>
</div>
<template data-footer-row>
    <li>
        <div class="footer-row-tools">
            <strong></strong>
            <button type="button" data-footer-move="-1">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7" fill="none"><path d="M4 13l6-6 6 6"/></svg>
            </button>
            <button type="button" data-footer-move="1">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7" fill="none"><path d="M4 7l6 6 6-6"/></svg>
            </button>
            <button type="button" data-footer-remove>
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 20 20" stroke="currentColor" stroke-width="1.7" fill="none"><path d="M4 4l12 12M4 16 16 4"/></svg>
            </button>
        </div>
        <label class="studio-field">
            <span class="studio-label"></span>
            <input type="text" data-footer-label maxlength="48" autocomplete="off">
        </label>
        <button type="button" data-footer-feature>Use as button</button>
        <label class="studio-field" data-footer-profile-url>
            <span class="studio-label">Profile URL</span>
            <input type="url" placeholder="https://…" maxlength="1000" autocomplete="off" spellcheck="false">
        </label>
    </li>
</template>
