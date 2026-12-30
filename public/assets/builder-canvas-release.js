// This dialog is a handoff to the site's existing review. It never approves a
// release or constructs a publication request. Only the form can save a draft.
export function connectReleasePanel({form, dialog, saving, read, frame, prepare, select, signal, summarizeLinks, summarizeImages, starterText, payload, textFields, pickMatch}) {
    const find = selector => dialog.querySelector(selector);
    const start = find('[data-canvas-publish]');
    const panel = find('[data-release-panel]');
    const close = find('[data-release-close]');
    const status = find('[data-release-state]');
    const note = find('[data-release-note]');
    const longText = find('[data-release-long-text]');
    const omitted = find('[data-release-omitted]');
    const summary = omitted.querySelector('summary');
    const preview = find('[data-release-preview]');
    const website = find('[data-release-website]');
    const action = find('[data-release-action]');
    const review = find('[data-release-review]');
    const source = form.querySelector('[data-preview-review]');
    const setup = find('[data-canvas-setup]');
    const field = name => form.elements.namedItem(name);
    const isNew = form.dataset.pageId === '0';
    const access = () => field('access_visibility')?.value === 'members';
    const missing = () => !field('title').value.trim() || !field('slug').value.trim();
    let websiteLoad = null;
    const clearWebsiteLoad = () => {
        websiteLoad = null;
        website?.removeAttribute('aria-disabled');
    };

    // Recheck the authoritative form synchronously even if a state change
    // happened between keyboard focus and activation of the link.
    function destination() {
        const {kind} = saving.snapshot();
        if (isNew || !['clean', 'saved'].includes(kind) || missing() || access()
            || !source || source.hidden || !/^[1-9]\d*$/.test(field('access_revision')?.value || '')) return null;
        const path = '/services/' + form.dataset.serviceId + '/builder/releases';
        return source.getAttribute('href') === path ? path : null;
    }

    function back() {
        clearWebsiteLoad();
        panel.close();
        if (!signal.aborted) start.focus({preventScroll: true});
    }

    function openSettings() {
        back();
        if (setup.getAttribute('aria-pressed') !== 'true') setup.click();
        const invalid = ['title', 'slug'].find(name => field(name).getAttribute('aria-invalid') === 'true');
        const key = invalid || (!field('title').value.trim() ? 'title' : !field('slug').value.trim() ? 'slug'
            : find('[data-sample-title]').dataset.sampleTitle || 'title');
        const input = find('[data-page-field="' + key + '"]');
        if (key === 'seo_title') input.closest('details').open = true;
        input.focus();
    }

    function pageSummary() {
        find('[data-release-title]').textContent = field('title').value.trim() || 'Untitled page';
        find('[data-release-path]').textContent = field('slug').value.trim() || 'No address yet';
        const home = field('is_homepage').checked || field('slug').value.trim() === '/';
        const hidden = form.querySelector('#builder-page-hide-navigation').checked;
        find('[data-release-menu]').textContent = access() ? 'Members only' : home ? 'Homepage'
            : hidden ? 'Hidden from the site menu' : 'Shown in the site menu';
    }

    // Highlight the first long word in ordinary block copy. Do not scan
    // destinations, descriptions or incomplete repeaters as visible text.
    // BuilderQualityPolicy still checks the entire saved site on the server.
    function reviewWord() {
        const blocks = JSON.parse(payload.value);
        const limit = Number(longText.dataset.releaseLongText);
        const encoder = new TextEncoder();
        for (const field of textFields(blocks)) {
            const block = blocks[field.index];
            const [key] = field.path;
            if (field.draft || (block.type === 'form' && !block.enabled)) continue;
            if (!(field.path.length === 1 && ['heading', 'subheading', 'body', 'intro'].includes(key))
                && !(block.type === 'features' && key === 'items')) continue;
            if (block.type === 'pricing' && key === 'body'
                && !block.plans?.some(plan => plan.heading?.trim() && plan.price?.trim())) continue;
            // PHP splits on ASCII whitespace and counts cleaned UTF-8 bytes.
            for (const match of field.value.matchAll(/[^ \t\r\n\f\v]+/gu)) {
                if (match[0].length * 3 <= limit) continue;
                const clean = match[0].replace(/[^\p{L}\p{N}_-]/gu, '');
                if (encoder.encode(clean).length <= limit) continue;
                return {field, start: match.index, end: match.index + match[0].length};
            }
        }
        return null;
    }

    longText.addEventListener('click', () => {
        if (!panel.open || longText.hidden) return;
        const hit = reviewWord();
        if (!hit) return blockSummary();
        back();
        pickMatch(hit.field.index, hit);
    }, {signal});

    // Use the actual canvas positions. A block can be absent because it is
    // draft-only or because its required content is incomplete.
    function blockSummary() {
        const {blocks, labels} = read();
        const doc = frame();
        summarizeLinks(doc);
        summarizeImages();
        starterText.refresh();
        const hit = reviewWord();
        longText.hidden = !hit;
        if (hit) longText.querySelector('strong').textContent =
            'Review block ' + (hit.field.index + 1) + ' · ' + hit.field.label;
        const skipped = [];
        blocks.forEach((block, index) => {
            if (!block.draft && (!doc || doc.querySelector('[data-canvas-block="' + index + '"]'))) return;
            const jump = document.createElement('button');
            jump.type = 'button';
            jump.textContent = labels[index] + (block.draft ? ' · Draft only' : ' · Check content');
            jump.addEventListener('click', () => { back(); select(index); });
            skipped.push(jump);
        });
        const count = blocks.length;
        find('[data-release-blocks]').textContent = count + (count === 1 ? ' block' : ' blocks');
        preview.textContent = count ? 'Preview page' : 'Add a block';
        omitted.hidden = !skipped.length;
        summary.textContent = skipped.length + (skipped.length === 1 ? ' block left out' : ' blocks left out');
        omitted.querySelector('div').replaceChildren(...skipped);
    }

    function update() {
        if (!panel.open) return;
        pageSummary();
        const {kind, label, disabled, paused, busy, rejected} = saving.snapshot();
        const saved = !isNew && ['clean', 'saved'].includes(kind);
        const path = destination();
        const focused = [action, review, status].includes(document.activeElement);
        status.toggleAttribute('data-confirmed', saved);
        status.textContent = saved ? 'Draft saved' : label;
        action.hidden = Boolean(path);
        review.hidden = !path;
        if (website) website.hidden = !path;
        if (path) review.setAttribute('href', path);
        else review.removeAttribute('href');

        let command = 'save';
        let text = isNew ? 'Create page' : 'Save draft';
        let detail = isNew ? 'Create this page to include it in your website review.'
            : 'Save your latest edits before reviewing the website. Saving leaves the public site unchanged.';
        if (busy) {
            text = 'Saving…';
            detail = 'Wait for the save to finish before reviewing the website.';
        } else if (rejected && ['title', 'slug'].some(name => field(name).getAttribute('aria-invalid') === 'true')) {
            command = 'setup';
            text = 'Fix page settings';
            detail = find('[data-canvas-save-message]').textContent;
        } else if (paused || rejected) {
            command = 'issue';
            text = paused ? 'Compare drafts' : 'Check edits';
            detail = find('[data-canvas-save-message]').textContent;
        } else if (missing()) {
            command = 'setup';
            text = 'Finish page setup';
            detail = 'Give the page a title and an address before saving.';
        } else if (access()) {
            command = 'back';
            text = 'Back to editing';
            detail = 'Members-only pages are available for owner preview. They cannot be published here.';
        } else if (path && review.hasAttribute('data-check-domain')) {
            detail = 'Connect a domain before previewing the whole website. You can still preview this page and save edits.';
        } else if (path && review.hasAttribute('data-check-address')) {
            detail = 'We can’t confirm the publishing address for a full website preview. You can still preview this page and save edits.';
        } else if (path) {
            detail = 'Next, check all saved pages and links together. You’ll approve the release separately.';
        } else if (saved) {
            command = 'back';
            text = 'Back to editing';
            detail = 'Website review is unavailable for this page. Return to Builder to check the saved site.';
        }
        action.dataset.command = command;
        action.textContent = text;
        // Keep keyboard focus in the dialog while the form disables its save
        // control. Follow the receipt only if the owner hasn't moved elsewhere.
        if (focused && busy) status.focus({preventScroll: true});
        action.disabled = busy || (command === 'save' && disabled);
        note.textContent = websiteLoad ? 'Opening saved website preview…' : detail;
        if (focused && path) review.focus();
        else if (focused && !action.disabled) action.focus();
    }

    function open() {
        clearWebsiteLoad();
        prepare();
        panel.showModal();
        omitted.open = false;
        blockSummary();
        update();
        panel.scrollTop = 0;
        close.focus({preventScroll: true});
    }

    // Firefox can leave most of a tall, partly visible control below the
    // dialog edge when focus advances at large text sizes. Scroll only this
    // dialog, and leave pointer activation and the page underneath alone.
    panel.addEventListener('focusin', event => {
        const control = event.target;
        if (!control.matches('a,button,summary') || control.matches(':active')) return;
        const viewport = panel.getBoundingClientRect();
        const box = control.getBoundingClientRect();
        const gap = 6;
        if (box.top >= viewport.top + gap && box.bottom <= viewport.bottom - gap) return;
        panel.scrollTop += box.top + box.height / 2 - viewport.top - viewport.height / 2;
    }, {signal});

    action.addEventListener('click', () => {
        const command = action.dataset.command;
        if (!panel.open || action.hidden || saving.snapshot().busy) return;
        if (command === 'setup') return openSettings();
        if (command === 'issue') {
            back();
            find('[data-canvas-review-save]').click();
        } else if (command === 'back') back();
        else if (command === 'save') {
            // New pages, native validation and fallback saves need their original form.
            const native = isNew || form.dataset.inlineActive !== 'true' || form.matches(':invalid');
            if (native) back();
            saving.save();
        }
    });
    website?.addEventListener('click', async () => {
        const base = destination();
        if (websiteLoad) return;
        if (!base || !panel.open) return update();
        const operation = {};
        websiteLoad = operation;
        website.setAttribute('aria-disabled', 'true');
        update();
        let failed = false;
        try {
            const {openWebsitePreview} = await import('./builder-website-preview.js?v=photo-stack-release-composed-20261230');
            if (websiteLoad !== operation || !panel.open || signal.aborted || base !== destination()) return;
            openWebsitePreview({
                root: panel, trigger: website, base, signal,
                pageId: form.dataset.pageId, revision: field('access_revision').value,
                onEditBlock(revision, index) {
                    if (signal.aborted || !panel.open) return;
                    const block = read().blocks[index];
                    if (destination() !== base || field('access_revision').value !== revision
                        || !block || block.draft || !frame()?.querySelector('[data-canvas-block="' + index + '"]')) {
                        update();
                        note.textContent = 'The editor changed. Check the page and reopen the saved preview to choose a block.';
                        return;
                    }
                    back();
                    select(index);
                },
                onReview(id) {
                    if (panel.open && destination() === base) {
                        location.assign(id ? base + '?from_preview=' + encodeURIComponent(id) : base);
                    } else update();
                },
            });
        } catch {
            if (websiteLoad === operation && panel.open && !signal.aborted && base === destination()) {
                failed = true;
                note.textContent = 'Website preview is unavailable. Choose Review website to check the pages individually.';
            }
        } finally {
            // Closing and reopening the review must not revive an old asynchronous launch.
            if (websiteLoad === operation) {
                clearWebsiteLoad();
                if (!failed) update();
            }
        }
    });
    review.addEventListener('click', event => {
        const path = destination();
        if (!panel.open || !path || path !== review.getAttribute('href')) {
            event.preventDefault();
            update();
        }
    });
    preview.addEventListener('click', () => {
        back();
        if (!read().blocks.length) {
            find('[data-blank-add]').click();
            return;
        }
        const controls = dialog.querySelectorAll('[data-canvas-review]');
        Array.from(controls).find(button => button.getClientRects().length)?.click();
    });
    panel.addEventListener('keydown', event => {
        event.stopPropagation();
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    panel.addEventListener('cancel', event => {
        event.preventDefault();
        event.stopPropagation();
        back();
    });
    start.addEventListener('click', open);
    close.addEventListener('click', back);
    find('[data-release-setup]').addEventListener('click', openSettings);
    const changes = new MutationObserver(update);
    changes.observe(find('[data-canvas-save-state]'), {attributeFilter: ['data-state']});
    const renders = new MutationObserver(() => { if (panel.open) blockSummary(); });
    renders.observe(find('[data-canvas-preview]'), {attributeFilter: ['aria-busy']});
    signal.addEventListener('abort', () => {
        clearWebsiteLoad();
        changes.disconnect();
        renders.disconnect();
        if (panel.open) panel.close();
    }, {once: true});
    return open;
}
