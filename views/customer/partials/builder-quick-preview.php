<style>
    .builder-quick-preview [hidden] { display: none !important; }
    /* One sandboxed visitor preview at a time, with controls outside the frame. */
    html:has(dialog.builder-quick-preview[open]) { overflow: hidden; }
    .builder-quick-preview {
        color-scheme: inherit;
        color: var(--dash-ink);
        background: var(--dash-surface);
        padding: 0;
        margin: auto;
        width: min(84rem, calc(100% - 2rem));
        height: min(60rem, calc(100dvh - 2rem));
        max-width: none;
        max-height: none;
        border: 1px solid var(--dash-edge);
        border-radius: 1rem;
        overflow: auto;
        overscroll-behavior: contain;
        box-shadow: 0 20px 70px #14091f40;
    }
    .builder-quick-preview::backdrop { background: rgb(17 13 18 / .66); }
    .builder-quick-preview[open] {
        display: grid;
        grid-template-rows: auto minmax(15rem,1fr) auto;
    }
    .builder-quick-preview > * { min-width: 0; }
    .builder-quick-preview :is(.quick-toolbar, footer) {
        display: flex;
        flex-wrap: wrap;
        gap: .55rem .9rem;
        align-items: center;
        justify-content: space-between;
        padding: .9rem 1.2rem;
    }
    .builder-quick-preview .quick-toolbar h2 { font-size: 1.1rem; font-weight: 700; margin: 0; }
    .builder-quick-preview .quick-shortlist { order: 1; margin-inline-start: auto; }
    .builder-quick-preview .quick-shortlist svg,
    .builder-quick-preview .quick-pick[aria-pressed=true] svg { fill: currentColor; }
    .builder-quick-preview :is(.quick-shortlist, .quick-pick) { min-height: 44px; }
    .builder-quick-preview .quick-close { order: 1; }
    .builder-quick-preview .quick-page-choice {
        display: flex;
        flex: 1 1 19rem;
        gap: .4rem;
        min-width: 0;
        max-width: 35rem;
    }
    .builder-quick-preview .quick-page-choice .btn { flex: 0 0 44px; padding: 0; }
    .quick-page-choice select { min-width: 0; white-space: normal; text-overflow: ellipsis; min-height: 44px; }
    .builder-quick-preview .quick-size { width: auto; min-width: 0; min-height: 44px; max-width: 100%; }
    .builder-quick-preview :is(.quick-phone, .quick-pick)[aria-pressed="true"] {
        background: var(--dash-next);
        border-color: var(--dash-action);
        color: var(--dash-action);
    }
    .builder-quick-preview .quick-canvas {
        display: grid;
        grid-template: minmax(0, 1fr) / minmax(0, 1fr);
        place-items: center;
        background: radial-gradient(var(--dash-edge) .9px, transparent 1px) 0 0/14px 14px, var(--dash-canvas);
        border-block: 1px solid var(--dash-edge);
        overflow: hidden;
    }
    .builder-quick-preview .quick-placeholder {
        padding: 1.25rem;
        max-width: 33rem;
        background: var(--dash-surface);
        text-align: center;
        max-height: 100%;
        overflow: auto;
        border-radius: .75rem;
    }
    .builder-quick-preview iframe {
        border: 0;
        display: block;
        background: white;
        width: 100%;
        min-width: 0;
        height: 100%;
        box-shadow: 0 0 0 1px var(--dash-edge);
    }
    .builder-quick-preview:has(.quick-phone[aria-pressed="true"]) iframe { max-width: 390px; }
    .builder-quick-preview footer > div { min-width: 0; flex: 1 1 13rem; }
    .builder-quick-preview footer p { font-size: .85rem; color: var(--dash-muted); margin: 0; }
    .builder-quick-preview footer strong { font-size: .9rem; }
    .builder-quick-preview footer :is([data-edit-preview], [data-review-set]) {
        min-height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        white-space: normal;
        overflow-wrap: anywhere;
    }
    @media (max-width: 52rem) {
        .builder-quick-preview .quick-page-choice { order: 2; max-width: none; flex-basis: 100%; }
        .builder-quick-preview :is(.quick-toolbar, footer) { padding: .6rem .8rem; gap: .5rem; }
    }
    @media (max-width: 36rem) {
        .builder-quick-preview { width: 100%; height: 100dvh; border: 0; border-radius: 0; }
        .builder-quick-preview .quick-toolbar .quick-phone { display: none; }
        .builder-quick-preview .quick-toolbar:has(.quick-shortlist:not([hidden])) { column-gap: .35rem; }
        .builder-quick-preview .quick-toolbar:has(.quick-shortlist:not([hidden])) h2 { font-size: 1rem; }
        .builder-quick-preview .quick-toolbar :is(.quick-shortlist, .quick-close) { min-width: 44px; padding-inline: .4rem; }
        .builder-quick-preview footer > .btn { flex-grow: 1; }
    }
</style>
<dialog class="builder-quick-preview" aria-labelledby="builder-preview-title" aria-describedby="builder-preview-note">
    <div class="quick-toolbar">
        <h2 id="builder-preview-title">Saved preview</h2>
        <button class="btn btn-outline-secondary quick-shortlist" type="button" title="View shortlist on this page" hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4Z"/>
            </svg>
            <span class="d-none d-lg-inline">View shortlist</span> <span data-pick-count></span>
        </button>
        <button class="btn btn-outline-secondary quick-close" type="button" autofocus>Close</button>
        <div class="quick-page-choice">
            <button class="btn btn-outline-secondary" type="button" data-step="-1" aria-label="Previous page">
                <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 4-6 6 6 6"/></svg>
            </button>
            <select aria-label="Page to preview" class="form-select"></select>
            <button class="btn btn-outline-secondary" type="button" data-step="1" aria-label="Next page">
                <svg viewBox="0 0 20 20" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m8 4 6 6-6 6"/></svg>
            </button>
        </div>
        <button type="button" class="btn btn-outline-secondary quick-phone" aria-pressed="false">
            <svg aria-hidden="true" viewBox="0 0 18 22" width="16" height="18" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect x="3" y="1" width="12" height="20" rx="2"/><path d="M7 18h4"/>
            </svg>
            Phone width
        </button>
    </div>
    <div class="quick-canvas">
        <div class="quick-placeholder">
            <p role="status"></p>
            <button class="btn btn-outline-secondary" type="button" hidden>Try again</button>
        </div>
    </div>
    <footer>
        <div>
            <strong class="quick-position" aria-live="polite"></strong>
            <p id="builder-preview-note">Visitor view of saved drafts. Links and forms are inactive.</p>
        </div>
        <?php if (isset($designCreate)): ?>
            <button type="button" class="btn btn-outline-primary" data-mix-design="dashboard" aria-haspopup="dialog" hidden>Customize</button>
        <?php endif; ?>
        <button type="button" class="btn btn-outline-secondary quick-pick" aria-pressed="false" hidden>
            <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round" aria-hidden="true">
                <path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4-6 4Z"/>
            </svg>
            Shortlist
        </button>
        <a class="btn btn-outline-secondary" data-review-set hidden></a>
        <a class="btn btn-primary" data-edit-preview>Edit page</a>
    </footer>
</dialog>

<script>
(() => {
    const browse = document.querySelector('[data-browse-pages]');
    const dialog = document.querySelector('.builder-quick-preview');
    const triggers = Array.from(document.querySelectorAll('#builder-pages [data-preview-revision]'));
    const designs = Array.from(document.querySelectorAll('[data-page-design]'));
    if (!dialog?.showModal) return;

    const title = dialog.querySelector('h2');
    const note = dialog.querySelector('#builder-preview-note');

    const select = dialog.querySelector('select');
    const steps = dialog.querySelectorAll('[data-step]');
    const position = dialog.querySelector('.quick-position');
    const phone = dialog.querySelector('.quick-phone');
    // The design picker shares this dialog. Only attach width choices when
    // expanding a saved draft from the grid.
    const size = document.createElement('select');
    size.className = 'form-select quick-size';
    size.setAttribute('aria-label', 'Preview width');
    for (const device of document.querySelectorAll('#builder-page-previews button[data-device]')) {
        size.add(new Option(device.textContent.trim() + ' · ' + device.dataset.device + ' px', device.dataset.device));
    }
    const canvas = dialog.querySelector('.quick-canvas');
    const placeholder = canvas.querySelector('.quick-placeholder');
    const message = placeholder.querySelector('[role="status"]');
    const retry = placeholder.querySelector('button');
    const edit = dialog.querySelector('[data-edit-preview]');
    const review = dialog.querySelector('[data-review-set]');
    let pages = [];
    let designMode = false;
    let opener;
    let timeout;

    // Keep the chosen CSS viewport even when the dialog itself is narrower.
    function fitSavedDraft() {
        const frame = canvas.querySelector('iframe:not([hidden])');
        if (!frame || !size.isConnected || !canvas.clientWidth) return;
        const width = Number(size.value);
        const scale = Math.min(1, canvas.clientWidth / width);
        frame.style.width = width + 'px';
        frame.style.height = Math.ceil(canvas.clientHeight / scale) + 'px';
        frame.style.transform = 'scale(' + scale + ')';
    }
    const resize = window.ResizeObserver && new ResizeObserver(fitSavedDraft);
    size.addEventListener('change', fitSavedDraft);

    function discardFrame() {
        resize?.disconnect();
        clearTimeout(timeout);
        canvas.querySelector('iframe')?.remove();
    }

    function render(index) {
        if (!pages[index]) return;
        discardFrame();
        const page = pages[index];
        select.selectedIndex = index;
        const label = select.options[index].text;
        position.textContent = (index + 1) + ' of ' + pages.length + ' · ' + label;
        // Do not leave a previous design actionable while the next one loads.
        review.hidden = true;
        review.removeAttribute('href');
        edit.hidden = designMode;
        if (designMode) edit.removeAttribute('href');
        else edit.href = page.edit;
        for (const step of steps) {
            step.disabled = !pages[index + Number(step.dataset.step)];
            if (step.disabled && document.activeElement === step) select.focus();
        }

        const source = new URL(page.preview, location.href);
        placeholder.hidden = false;
        retry.hidden = true;
        message.textContent = designMode ? 'Opening design…' : 'Opening saved preview…';
        const frame = document.createElement('iframe');
        frame.title = title.textContent + ' of ' + label;
        frame.sandbox = 'allow-same-origin';
        frame.referrerPolicy = 'no-referrer';
        frame.hidden = true;
        const unavailable = () => {
            if (!frame.isConnected) return;
            discardFrame();
            message.textContent = designMode ? 'This design could not be loaded. Please try again.'
                : 'This version is unavailable. If the page changed, reopen Builder for the latest draft.';
            retry.hidden = false;
        };
        frame.addEventListener('load', () => {
            if (!frame.isConnected) return;
            clearTimeout(timeout);
            const doc = frame.contentDocument;
            // Installed templates use the whole-page canvas renderer. It marks
            // each structured block and deliberately omits the saved preview banner.
            const marker = page.template ? 'body > main [data-builder-block]' : 'body > .preview-banner';
            if (doc?.URL !== source.href || !doc.querySelector(marker) || !doc.querySelector('body > main')
                || (designMode && doc.querySelector('form, script'))) {
                unavailable();
                return;
            }
            // Keep the frame scrollable but prevent clicks or focus from
            // navigating it away from the selected page.
            doc.querySelectorAll('a, button, input, select, textarea, summary').forEach(node => node.inert = true);
            doc.addEventListener('keydown', event => {
                if (event.key === 'Escape') dialog.close();
            });
            placeholder.hidden = true;
            frame.hidden = false;
            if (size.isConnected) {
                doc.querySelector('body > .preview-banner').remove();
                fitSavedDraft();
                resize.observe(canvas);
            }
            if (page.set) {
                review.href = page.set.href;
                review.textContent = page.set.label;
                review.hidden = false;
            }
            edit.href = page.edit;
            edit.hidden = false;
        }, {once: true});
        timeout = setTimeout(unavailable, 15000);
        frame.src = source.href;
        canvas.append(frame);
    }

    function open(button, choices, index, isDesign, width) {
        if (!choices[index]) return;
        pages = choices;
        designMode = isDesign;
        title.textContent = designMode ? 'Design preview' : 'Saved preview';
        edit.textContent = designMode ? 'Use design' : 'Edit page';
        note.textContent = designMode ? 'Edit a new page before saving. Other pages stay in place.'
            : 'Visitor view of saved drafts. Links and forms are inactive.';
        if (pages[index].template) note.textContent = 'Only this page will open. Check links to other pages before publishing.';
        select.setAttribute('aria-label', designMode ? 'Design to preview' : 'Page to preview');
        select.replaceChildren(...pages.map(page => new Option(page.title)));
        opener = button;
        phone.hidden = Boolean(width);
        size.remove();
        if (width) {
            phone.before(size);
            size.value = width;
        }
        phone.setAttribute('aria-pressed', 'false');
        dialog.showModal();
        render(index);
    }

    dialog.querySelector('.quick-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        discardFrame();
        size.remove();
        pages = [];
        select.replaceChildren();
        if (document.activeElement === document.body || dialog.contains(document.activeElement)) {
            // Removing the opener from a filtered shortlist can hide its card.
            if (opener.closest('[data-page-design][hidden]')) {
                document.querySelector('.page-designs .design-search input')?.focus();
            } else opener.focus({preventScroll: true});
        }
    });
    select.addEventListener('change', () => render(select.selectedIndex));
    for (const button of steps) {
        button.addEventListener('click', () => render(select.selectedIndex + Number(button.dataset.step)));
    }
    phone.addEventListener('click', () => {
        phone.setAttribute('aria-pressed', String(phone.getAttribute('aria-pressed') !== 'true'));
    });
    retry.addEventListener('click', () => {
        select.focus();
        render(select.selectedIndex);
    });
    for (const design of designs) {
        const link = design.querySelector('.design-preview');
        link.setAttribute('aria-haspopup', 'dialog');
        link.setAttribute('aria-label', 'Preview ' + design.querySelector('h3').textContent);
        link.addEventListener('click', event => {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
            event.preventDefault();
            const visible = designs.filter(row => !row.hidden);
            const choices = visible.map(row => ({
                title: row.querySelector('h3').textContent,
                preview: row.querySelector('.design-preview').href,
                edit: row.querySelector('[data-use-design]').href,
            }));
            // Only the three featured dashboard designs need images and interactive cards.
            const extra = document.querySelector('template[data-more-designs]')?.content;
            for (const entry of extra?.querySelectorAll('[data-preview]') ?? []) {
                choices.push({title: entry.textContent, preview: entry.dataset.preview,
                    edit: new URL(entry.getAttribute('href'), location.href).href});
            }
            open(link, choices, visible.indexOf(design), true);
        });
    }
    const starters = document.querySelector('#first-homepage-choice');
    const previewTemplate = document.querySelector('.first-homepage-preview');
    if (starters && previewTemplate) {
        const sets = document.querySelector('.first-homepage-set a');
        const outline = document.querySelector('[data-set-outline]');
        const summary = outline?.textContent;
        const directory = sets?.getAttribute('href');
        const browseLabel = sets?.textContent;
        function fullDesign(option) {
            if (!directory || !option?.dataset.setId) return null;
            return {
                href: directory.split('#')[0] + '#starter-set-' + option.dataset.setId,
                label: 'Review all ' + option.dataset.pages + ' pages',
            };
        }
        const refresh = () => {
            previewTemplate.hidden = !starters.value;
            if (!sets) return;
            const selected = fullDesign(starters.selectedOptions[0]);
            sets.href = selected?.href ?? directory;
            sets.textContent = selected?.label ?? browseLabel;
            if (outline) outline.textContent = selected ? starters.selectedOptions[0].dataset.outline : summary;
        };
        starters.addEventListener('change', refresh);
        window.addEventListener('pageshow', refresh);
        refresh();
        previewTemplate.addEventListener('click', () => {
            const options = Array.from(starters.options).filter(option => /^[1-9]\d*$/.test(option.value));
            const choices = options.map(option => {
                const url = new URL(starters.form.action);
                url.searchParams.set('template_page_id', option.value);
                const edit = url.href;
                url.hash = '';
                url.searchParams.set('design_preview', '1');
                return {title: option.text, preview: url.href, edit, template: true, set: fullDesign(option)};
            });
            open(previewTemplate, choices, options.indexOf(starters.selectedOptions[0]), true);
        });
    }
    if (!browse || !triggers.length) return;
    for (const button of [browse, ...triggers]) {
        button.addEventListener('click', () => {
            // Follow the current sort across the entire filtered result, including other groups.
            const width = button.closest('.page-shot')?.closest('table')?.dataset.device;
            const rows = width ? 'tr[data-page-cover]' : 'tr';
            const visible = [...document.querySelectorAll('#builder-pages ' + rows + ':not([hidden]) [data-preview-revision]')];
            const choices = visible.map(trigger => {
                const row = trigger.closest('tr');
                // The visitor endpoint rechecks access and rejects stale revisions.
                const source = new URL(row.querySelector('[data-preview-page]').href);
                if (width) source.searchParams.set('embedded', '1');
                source.searchParams.set('reviewed_revision', trigger.dataset.previewRevision);
                if (width && source.href !== location.origin + row.dataset.pageCover) return null;
                return {
                    trigger,
                    title: row.querySelector('[data-page-title]').textContent + ' · ' + row.querySelector('[data-page-slug] code').textContent,
                    preview: source.href, edit: row.querySelector('[data-edit-page]').href,
                };
            }).filter(Boolean);
            open(button, choices, button === browse ? 0 : choices.findIndex(page => page.trigger === button), false, width);
        });
        button.hidden = false;
    }
})();
</script>
