<script>
window.addEventListener('DOMContentLoaded', () => {
    'use strict';
    const studio = document.getElementById('block-studio');
    const outline = studio?.querySelector('[data-stack-outline]');
    const list = outline?.querySelector('[data-stack-outline-list]');
    const summary = outline?.querySelector('[data-stack-outline-label]');
    const search = outline?.querySelector('[data-outline-search]');
    const status = outline?.querySelector('[data-outline-results]');
    if (!studio || !outline || !list || !summary || !search || !status) return;

    const normalize = value => value.normalize('NFD').replace(/\p{Diacritic}/gu, '').toLowerCase();
    function refresh() {
        const terms = normalize(search.value).trim().split(/\s+/).filter(Boolean);
        let matches = 0;
        for (const item of list.children) {
            const text = normalize(item.textContent || '');
            item.hidden = !terms.every(term => text.includes(term));
            if (!item.hidden) matches++;
        }
        const result = matches === 0 ? 'No blocks match.' : matches === 1 ? '1 block matches.' : matches + ' blocks match.';
        if (status.textContent !== result) status.textContent = result;
    }
    search.addEventListener('input', refresh);
    search.addEventListener('keydown', event => {
        if (event.isComposing) return;
        const first = list.querySelector('li:not([hidden]) button');
        if (event.key === 'Enter') {
            event.preventDefault();
            first?.click();
        } else if (event.key === 'ArrowDown' && first) {
            event.preventDefault();
            first.focus();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            if (search.value) {
                search.value = '';
                refresh();
            } else {
                outline.open = false;
                summary.focus();
            }
        }
    });
    studio.addEventListener('keydown', event => {
        if (event.defaultPrevented || event.isComposing || outline.hidden || !event.altKey || !event.shiftKey || event.ctrlKey || event.metaKey || event.code !== 'KeyJ') return;
        event.preventDefault();
        outline.open = true;
        search.focus();
        search.select();
    });
    new MutationObserver(refresh).observe(list, { childList: true, subtree: true, characterData: true });
    refresh();
}, { once: true });
</script>
