(() => {
    const panel = document.querySelector('[data-search-edit]');
    const form = panel?.closest('form');
    if (!form) return;
    const find = name => panel.querySelector('[data-' + name + ']');
    const field = name => form.elements.namedItem(name);
    const title = field('seo_title');
    const description = field('seo_description');
    const suffix = document.getElementById('builder-page-seo-title').dataset.suffix;
    const fallback = panel.dataset.defaultDescription;
    const excluded = document.getElementById('builder-page-exclude-search');
    const defaults = [
        [find('default-title'), title, 'Use default title', 'Restore custom title'],
        [find('default-copy'), description, 'Use site description', 'Restore custom description'],
    ];
    // Restores last until typing, saving or leaving, and never enter storage.
    const restore = new Map();

    function refresh() {
        const restricted = field('access_visibility')?.value === 'members';
        panel.hidden = restricted;
        if (restricted) return;
        find('listing-live').hidden = false;
        find('listing-skip').hidden = !excluded.checked;
        find('listing-copy').hidden = excluded.checked;
        const pageTitle = field('title').value.trim();
        find('listing-address').textContent = field('slug').value.trim();
        find('listing-heading').textContent = title.value.trim() || [pageTitle, suffix].filter(Boolean).join(' | ');
        const text = description.value.trim() || fallback;
        find('listing-summary').textContent = text || 'No description yet. Add a short summary of this page.';
        for (const [button, input, use, undo] of defaults) {
            button.textContent = restore.has(input) ? undo : use;
            button.hidden = excluded.checked || (input === description && !fallback)
                || (!restore.has(input) && !input.value.trim());
        }
    }

    for (const [button, input] of defaults) {
        button.addEventListener('click', () => {
            const original = input.value;
            const resetting = !restore.has(input);
            input.value = resetting ? '' : restore.get(input);
            input.dispatchEvent(new Event('input', {bubbles: true}));
            if (resetting) restore.set(input, original);
            refresh();
            button.focus();
        });
    }
    function changed(event) {
        if (!['title', 'slug', 'seo_title', 'seo_description', 'exclude_from_search', 'access_visibility'].includes(event.target.name)) return;
        restore.delete(event.target);
        refresh();
    }
    form.addEventListener('input', changed);
    form.addEventListener('change', changed);
    form.addEventListener('builder:draft-saved', () => {
        restore.clear();
        refresh();
    });
    window.addEventListener('pageshow', refresh);
    refresh();
})();
