<dialog class="builder-quick-preview" aria-labelledby="builder-preview-title" aria-describedby="builder-preview-note">
    <div class="quick-toolbar">
        <h2 id="builder-preview-title">Saved preview</h2>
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
    const canvas = dialog.querySelector('.quick-canvas');
    const placeholder = canvas.querySelector('.quick-placeholder');
    const message = placeholder.querySelector('[role="status"]');
    const retry = placeholder.querySelector('button');
    const edit = dialog.querySelector('[data-edit-preview]');
    let pages = [];
    let designMode = false;
    let opener;
    let timeout;

    function discardFrame() {
        clearTimeout(timeout);
        canvas.querySelector('iframe')?.remove();
    }

    function render(index) {
        if (!pages[index]) return;
        discardFrame();
        const row = pages[index];
        select.selectedIndex = index;
        const label = select.options[index].text;
        position.textContent = (index + 1) + ' of ' + pages.length + ' · ' + label;
        edit.href = row.querySelector(designMode ? '[data-use-design]' : '[data-edit-page]').href;
        for (const step of steps) {
            step.disabled = !pages[index + Number(step.dataset.step)];
            if (step.disabled && document.activeElement === step) select.focus();
        }

        // Pin the request to the revision the owner chose. The existing visitor
        // endpoint rechecks access and rejects stale revisions before rendering.
        const source = new URL(row.querySelector(designMode ? '.design-preview' : '[data-preview-page]').href);
        if (!designMode) {
            source.searchParams.set('reviewed_revision', row.querySelector('[data-preview-revision]').dataset.previewRevision);
        }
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
            if (!doc?.querySelector('body > .preview-banner') || !doc.querySelector('body > main')) {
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
        }, {once: true});
        timeout = setTimeout(unavailable, 15000);
        frame.src = source.href;
        canvas.append(frame);
    }

    function open(button, design = null) {
        // Only navigate the matching pages. Nothing loads until the owner asks.
        designMode = design !== null;
        pages = (designMode ? designs : triggers.map(trigger => trigger.closest('tr')))
            .filter(row => !row.hidden);
        const index = button === browse ? 0 : pages.indexOf(design || button.closest('tr'));
        if (!pages[index]) return;
        title.textContent = designMode ? 'Design preview' : 'Saved preview';
        edit.textContent = designMode ? 'Use design' : 'Edit page';
        note.textContent = designMode ? 'Edit a new page before saving. Other pages stay in place.'
            : 'Visitor view of saved drafts. Links and forms are inactive.';
        select.setAttribute('aria-label', designMode ? 'Design to preview' : 'Page to preview');
        select.replaceChildren(...pages.map(row => new Option(designMode
            ? row.querySelector('h3').textContent
            : row.querySelector('[data-page-title]').textContent + ' · ' + row.querySelector('[data-page-slug] code').textContent
        )));
        opener = button;
        phone.setAttribute('aria-pressed', 'false');
        dialog.showModal();
        render(index);
    }

    dialog.querySelector('.quick-close').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        discardFrame();
        pages = [];
        select.replaceChildren();
        opener.focus({preventScroll: true});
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
            open(link, design);
        });
    }
    if (!browse || !triggers.length) return;
    for (const button of [browse, ...triggers]) {
        button.addEventListener('click', () => open(button));
        button.hidden = false;
    }
})();
</script>
