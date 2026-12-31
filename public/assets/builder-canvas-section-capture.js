// This shortcut opens the existing, independently authorized capture review.
// The server reads the saved block. Never transfer editor text or a local draft.
export function connectSectionCapture({dialog, form, saving, signal, read}) {
    const link = dialog.querySelector('[data-capture-section]');
    if (!link) return;
    const revision = form.elements.namedItem('access_revision');
    const access = form.elements.namedItem('access_visibility');
    const caption = link.querySelector('small');

    function sync(state = read()) {
        const position = state.index;
        const block = state.blocks[position];
        const {kind} = saving.snapshot();
        const saved = kind === 'clean' || kind === 'saved';
        const available = saved && form.dataset.inlineActive === 'true'
            && /^[1-9]\d*$/.test(revision?.value) && /^[1-9]\d*$/.test(form.dataset.pageId);
        link.hidden = !block || !!block.draft || access?.value === 'members';
        if (link.hidden || !available) {
            link.removeAttribute('href');
            link.setAttribute('aria-disabled', 'true');
            caption.textContent = kind === 'saving' ? 'Waiting for the draft to save…'
                : 'Save this draft before reusing a block.';
            return false;
        }
        const query = new URLSearchParams({page: form.dataset.pageId, position, from_revision: revision.value});
        link.setAttribute('href', link.dataset.captureSection + '?' + query);
        link.removeAttribute('aria-disabled');
        caption.textContent = 'Review block ' + (position + 1) + ' in a new tab';
        return true;
    }

    const refresh = () => sync();
    const observer = new MutationObserver(refresh);
    observer.observe(form, {attributes: true, attributeFilter: ['data-unsaved', 'data-draft-paused', 'aria-busy', 'data-inline-active']});
    observer.observe(dialog.querySelector('[data-canvas-save-state]'), {attributes: true, attributeFilter: ['data-state']});
    signal.addEventListener('abort', () => observer.disconnect(), {once: true});
    access?.addEventListener('change', refresh, {signal});
    for (const event of ['click', 'auxclick']) {
        link.addEventListener(event, e => {
            const expected = link.getAttribute('href');
            if (!sync() || link.getAttribute('href') !== expected) e.preventDefault();
        }, {signal});
    }
    return sync;
}
