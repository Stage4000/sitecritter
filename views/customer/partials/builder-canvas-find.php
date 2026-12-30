<template data-page-find>
    <dialog class="visual-find" aria-labelledby="find-heading" data-view="matches">
        <header class="find-header">
            <h2 id="find-heading">Find &amp; replace</h2>
            <span data-find-page></span>
            <button type="button" class="studio-button" data-find-view aria-controls="find-preview" aria-expanded="false">Preview</button>
            <button type="button" class="studio-button" data-find-close title="Close" aria-label="Close find and replace">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </button>
        </header>
        <section class="find-sidebar" aria-label="Page text">
            <div class="find-fields">
                <div class="find-term studio-field">
                    <div>
                        <label for="find-term" class="studio-label">Find</label>
                        <?php
                        $findOwner = $sectionLibraryAllowed && ($access_policy ?? null) === null
                            ? \App\View\BuilderTextSearch::identity($authUser ?? null, $service, $website) : null;
                        if ($findOwner !== null):
                        ?>
                            <button type="button" data-find-site data-identity="<?= e($findOwner) ?>"
                                    data-action="/services/<?= (int) $service['id'] ?>/builder/find" disabled
                                    aria-describedby="find-site-help">
                                Search saved pages<span class="visually-hidden"> (new tab)</span>
                                <svg width="16" height="16" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" fill="none" aria-hidden="true"><path d="M5 19 19 5M6 5h13v13"/></svg>
                            </button>
                        <?php endif; ?>
                    </div>
                    <input type="search" id="find-term" data-find-query autofocus placeholder="Name, date or phrase" maxlength="500" autocomplete="off" spellcheck="false" aria-describedby="find-help">
                    <?php if ($findOwner !== null): ?>
                        <span id="find-site-help" class="visually-hidden">Search this phrase across saved pages with the same case and word options. Changes stay in this editor.</span>
                        <small data-find-length hidden>Use up to 120 characters to search saved pages.</small>
                    <?php endif; ?>
                </div>
                <label class="studio-field">
                    <span class="studio-label">Replace with</span>
                    <input type="text" data-find-replacement placeholder="New text" maxlength="1000" autocomplete="off">
                </label>
                <div class="find-scope" data-find-scope role="group" aria-label="Where to search" hidden>
                    <select data-find-block aria-label="Search in block"></select>
                    <select data-find-kind aria-label="Search in text type"></select>
                    <button type="button" data-find-reset aria-label="Search all blocks and text types" title="Search all blocks and text types" hidden>
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 10a8 8 0 1 1 2 8M4 4v6h6"/></svg>
                    </button>
                </div>
                <div class="find-options">
                    <label><input type="checkbox" data-find-sensitive> Match case</label>
                    <label><input type="checkbox" data-find-whole> Whole words</label>
                    <label><input type="checkbox" data-find-descriptions> Image descriptions</label>
                    <label><input type="checkbox" data-find-drafts> Draft-only blocks</label>
                </div>
                <span id="find-help" class="visually-hidden">Search text in blocks on this page. Press Enter to move through matches or Shift and Enter to go back.</span>
            </div>
            <div class="find-matches">
                <div class="find-count">
                    <label><input type="checkbox" data-find-all aria-label="Select all matches"></label>
                    <strong data-find-count role="status"></strong>
                    <button type="button" data-find-prev aria-label="Previous match" title="Previous match (Shift + Enter)">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 15 7-7 7 7"/></svg>
                    </button>
                    <button type="button" data-find-next aria-label="Next match" title="Next match (Enter)">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m5 9 7 7 7-7"/></svg>
                    </button>
                </div>
                <p data-find-guide></p>
                <div data-find-results></div>
                <div class="find-paging" hidden>
                    <button type="button" data-find-earlier>Previous results</button>
                    <span data-find-range></span>
                    <button type="button" data-find-later>Next results</button>
                </div>
            </div>
        </section>
        <section class="find-stage" id="find-preview" aria-label="Page preview">
            <div class="find-toolbar">
                <div role="group" aria-label="Preview text">
                    <button type="button" data-find-mode="before" aria-pressed="true">Current</button>
                    <button type="button" data-find-mode="after" aria-pressed="false" disabled>With changes</button>
                </div>
                <span data-find-width></span>
                <div role="group" aria-label="Preview size">
                    <button type="button" data-find-size="fit" aria-pressed="true">Fit</button>
                    <button type="button" data-find-size="1200" aria-pressed="false" aria-label="Desktop" title="Desktop">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="2" y="4" width="20" height="13" rx="2"/><path d="M12 17v4m-5 0h10"/></svg>
                    </button>
                    <button type="button" data-find-size="390" aria-pressed="false" aria-label="Phone" title="Phone">
                        <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M11 18h2"/></svg>
                    </button>
                </div>
            </div>
            <div class="find-paper">
                <div data-find-frame></div>
                <p data-find-loading hidden>Preparing preview…</p>
            </div>
            <p data-find-context></p>
        </section>
        <footer class="find-footer">
            <p data-find-note role="status"></p>
            <button type="button" data-find-retry class="studio-button" hidden>Retry preview</button>
            <button type="button" data-find-edit class="studio-button" disabled>Edit block</button>
            <button type="button" data-find-apply class="studio-button studio-primary" disabled>Apply changes</button>
        </footer>
    </dialog>
</template>
