<?php
$guideIdentity = implode(':', [
    (int) $authUser['id'], (int) ($service['customer_id'] ?? $authUser['customer_id'] ?? 0),
    (int) $service['id'], (int) $website['id'],
]);
?>
<button type="button" class="btn btn-outline-secondary" data-start-guide aria-haspopup="dialog" hidden>
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="10"/><path d="m17 7-3 7-7 3 3-7z"/></svg>
    Guided setup
</button>
<span role="status" class="small" data-guide-unavailable hidden></span>
<template data-homepage-guide>
    <dialog class="homepage-guide" aria-labelledby="homepage-guide-title">
        <header class="hg-bar">
            <div class="hg-brand">
                <svg width="32" height="32" viewBox="0 0 32 32" fill="currentColor" aria-hidden="true">
                    <path d="M1 12 16 1l15 11v18H20V16H12v14H1z"/><path d="M14 30V18h4v12z" opacity=".32"/>
                </svg>
                <div>
                    <h2 id="homepage-guide-title">Homepage setup</h2>
                    <span><?= e((string) ($website['name'] ?? $service['name'] ?? 'Your website')) ?></span>
                </div>
            </div>
            <ol aria-label="Setup progress">
                <li aria-current="step"><span>1</span>Design</li>
                <li><span>2</span>Content</li>
                <li><span>3</span>Contact</li>
            </ol>
            <button type="button" data-close aria-label="Close setup" title="Close setup">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 5l14 14M5 19 19 5"/></svg>
            </button>
        </header>
        <section class="hg-stage" aria-label="Private page preview">
            <div class="hg-tools">
                <span class="hg-summary"></span>
                <div role="group" aria-label="Preview width">
                    <button type="button" data-width="1200" aria-label="Desktop preview" title="Desktop preview" aria-pressed="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="2" y="3" width="20" height="14" rx="2"/><path d="M7 21h10m-5-4v4"/></svg>
                    </button>
                    <button type="button" data-width="390" aria-label="Phone preview" title="Phone preview" aria-pressed="false">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2"/><path d="M10 18h4"/></svg>
                    </button>
                </div>
                <button type="button" data-find-copy aria-haspopup="dialog" aria-label="Find page text" title="Find page text" hidden>
                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                    <span>Find</span>
                </button>
                <button type="button" data-expand aria-expanded="false">Expand</button>
            </div>
            <div class="hg-sheet">
                <div data-guide-preview aria-busy="true"></div>
                <span role="status" class="hg-loading">Preparing preview…</span>
            </div>
        </section>
        <div class="hg-panel">
            <div class="hg-scroll">
                <section data-step="0">
                    <h3 tabindex="-1">Choose a starting point</h3>
                    <p>Pick a layout, then add your words. You can change every section in Builder.</p>
                    <label class="hg-search">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
                        <input type="search" aria-label="Find a design" autocomplete="off" placeholder="Search designs or activities">
                    </label>
                    <p class="hg-results" role="status" aria-atomic="true"></p>
                    <div class="hg-choices" role="radiogroup" aria-label="Homepage designs">
                        <?php foreach (\App\Services\BuilderPageDesigns::directory() as $guideKey => $guideDesign): ?>
                            <button type="button" role="radio" data-design="<?= e($guideKey) ?>"
                                    data-terms="<?= e(\App\Services\BuilderPageDesigns::SEARCH_TERMS[$guideKey] ?? '') ?>"
                                    aria-checked="false" title="<?= e($guideDesign['description']) ?>">
                                <img src="/assets/builder-demos/start-<?= e($guideKey) ?>.webp" width="800" height="500" alt="" loading="lazy" decoding="async">
                                <span><?= e($guideDesign['label']) ?></span>
                                <small><?= e($guideDesign['title']) ?></small>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section data-step="1" hidden>
                    <div data-opening>
                        <h3 tabindex="-1">Make it yours</h3>
                        <p>Write your opening below. <span data-copy-tip>Use Find to jump to any section.</span></p>
                        <button type="button" data-edit-sections hidden>
                            <svg width="23" height="23" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round" stroke-linecap="round" aria-hidden="true">
                                <path d="m3 7 9-5 9 5-9 5zM3 12l9 5 9-5M3 17l9 5 9-5"/>
                            </svg>
                            <span>Edit sample sections<span data-section-summary></span></span>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                        </button>
                        <div class="hg-reuse" hidden>
                            <div>
                                <strong data-reuse-title></strong>
                                <span id="hg-reuse-summary"></span>
                            </div>
                            <button type="button" data-reuse-opening aria-describedby="hg-reuse-summary"></button>
                        </div>
                        <label>Page title <input data-field="title" maxlength="100" required></label>
                        <label>Short line <small>Optional</small><input data-field="hero_subheading" maxlength="800"></label>
                        <label>Headline <input data-field="hero_heading" maxlength="300" required></label>
                        <label>Introduction <small>Optional</small><textarea data-field="hero_body" rows="4" maxlength="16000"></textarea></label>
                        <hr>
                        <label>Button text <input data-field="button_label" maxlength="120" required></label>
                        <label>Button action
                            <select data-field="destination">
                                <option value="contact">Go to the contact form</option>
                                <option value="web">Open a booking or website link</option>
                                <option value="phone">Call a number</option>
                                <option value="email">Write an email</option>
                            </select>
                        </label>
                        <label hidden><span data-address-label></span><input autocomplete="off" data-field="address" maxlength="2048" required></label>
                        <p data-public-warning hidden>This destination will be public after publishing. The contact form stays on your page.</p>
                    </div>
                    <div data-section-editor hidden>
                        <button type="button" data-to-opening>
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M21 12H4m7-7-7 7 7 7"/></svg>
                            Back to opening
                        </button>
                        <h3 tabindex="-1">Page sections</h3>
                        <label>Editing section<select data-section-select></select></label>
                        <p>Replace the examples with your own details. You can remove items or change photos in Builder.</p>
                        <div data-section-fields></div>
                    </div>
                </section>
                <section data-step="2" hidden>
                    <h3 tabindex="-1">Invite a reply</h3>
                    <p>Messages will arrive in your website inbox after you publish. You can edit the questions in Builder.</p>
                    <label>Form heading <input data-field="form_heading" maxlength="300" required></label>
                    <label>Form introduction <small>Optional</small><textarea data-field="form_intro" rows="4" maxlength="4000"></textarea></label>
                    <label class="hg-check"><input type="checkbox" data-field="form_phone"> Include an optional phone number</label>
                    <div data-contact-fields></div>
                    <label>Send button text <input data-field="form_submit_label" maxlength="120" required></label>
                    <label>Thank you message <textarea data-field="form_success_message" rows="3" maxlength="1200" required></textarea></label>
                    <div class="hg-handoff">
                        <img src="/assets/scenes/sitecritter-builder-red-v2-512.webp" alt="" width="512" height="341" loading="lazy">
                        <span><strong>Still private</strong>Review the other sections in Builder. Choose Create page to save your draft.</span>
                    </div>
                </section>
            </div>
            <div class="hg-feedback" hidden>
                <div>
                    <span role="alert" id="homepage-issue"></span>
                    <a data-check-pages hidden href="/services/<?= (int) $service['id'] ?>/builder"
                       target="_blank" rel="noopener">Review pages in a new tab</a>
                </div>
                <div class="hg-actions">
                    <button type="button" data-collect aria-haspopup="dialog" hidden>Collect edits</button>
                    <button type="button" data-retry>Try again</button>
                </div>
            </div>
            <footer>
                <button type="button" data-back>Back</button>
                <button type="button" data-next disabled>
                    <span>Next</span>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 12h17m-7-7 7 7-7 7"/></svg>
                </button>
            </footer>
        </div>
        <dialog class="hg-finder" aria-labelledby="hg-find-heading">
            <header>
                <h3 id="hg-find-heading">Find page text</h3>
                <button type="button" aria-label="Close text search">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M5 5l14 14M5 19 19 5"/></svg>
                </button>
            </header>
            <input type="search" autocomplete="off" placeholder="Try a price, heading or phrase" aria-label="Search page text" enterkeyhint="search">
            <span role="status"></span>
            <div class="hg-hits"></div>
        </dialog>
        <dialog class="hg-recovery" aria-labelledby="hg-recovery-title">
            <header>
                <h3 id="hg-recovery-title">Your edits</h3>
                <button type="button" data-return>Done</button>
            </header>
            <p id="hg-recovery-note">Only changes to this design are included. Copy the text somewhere private before closing setup.</p>
            <textarea readonly autocomplete="off" dir="auto" spellcheck="false" aria-label="Text to keep"
                      aria-describedby="hg-recovery-note"></textarea>
            <button type="button" data-select-edits>Select all text</button>
        </dialog>
        <form method="post" action="/services/<?= (int) $service['id'] ?>/builder/homepage/prepare#design" autocomplete="off" hidden>
            <?= csrf_input() ?>
            <input type="hidden" name="identity" value="<?= e($guideIdentity) ?>">
            <input type="hidden" name="operation" value="open">
            <input type="hidden" name="version">
            <input type="hidden" name="design">
            <input type="hidden" name="design_sections">
            <input type="hidden" name="design_style">
            <input type="hidden" name="personalization">
            <input type="hidden" name="section_edits">
        </form>
    </dialog>
</template>
<script type="module">
    const start = document.querySelector('[data-start-guide]');
    if (start && window.HTMLDialogElement?.prototype.showModal) {
        const notice = document.querySelector('[data-guide-unavailable]');
        const kept = document.querySelector('.kept-design');
        const pick = kept?.querySelector('[data-use-kept]');
        const blank = document.querySelector('[data-start-blank]');
        if (pick && blank) {
            const place = () => kept.hidden ? blank.before(start, notice) : pick.after(start, notice);
            new MutationObserver(place).observe(kept, {attributes: true, attributeFilter: ['hidden']});
            place();
        }
        start.hidden = false;
        start.addEventListener('click', async () => {
            if (start.getAttribute('aria-busy') === 'true') return;
            notice.hidden = true;
            start.setAttribute('aria-busy', 'true');
            try {
                const guide = await import('/assets/builder-homepage-guide.js?v=photo-stack-guide-composed-20261231');
                await guide.openGuide(start);
            } catch {
                notice.textContent = 'Setup could not load. Try again or open a design directly.';
                notice.hidden = false;
            } finally {
                start.removeAttribute('aria-busy');
            }
        });
    }
</script>
