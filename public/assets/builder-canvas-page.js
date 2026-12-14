// Keep validation, duplicate checkbox fallbacks and draft recovery on the
// original form. These unnamed controls never participate in a submission.
export function createPageSettings({form, dialog, signal, refresh, back, advanced}) {
    const panel = dialog.querySelector('[data-visual-page]');
    const find = selector => panel.querySelector(selector);
    const fields = Object.fromEntries(Array.from(panel.querySelectorAll('[data-page-field]'),
        field => [field.dataset.pageField, field]));
    const sources = Object.fromEntries(Object.keys(fields).map(name =>
        [name, form.querySelector('[name="' + name + '"]:not([type=hidden])')]));
    const heading = dialog.querySelector('[data-canvas-page]');
    const addressHelp = find('#visual-address-help');
    const menuHelp = find('#visual-menu-help');
    const result = find('.visual-page-result');
    let previousAddress = '';

    function updateAddress() {
        const home = sources.is_homepage.checked;
        const root = sources.slug.value.trim() === '/';
        const alwaysListed = home || root;
        // Mirror BuilderPageNavigation::visible without overwriting a saved
        // preference when someone tries the homepage switch and changes back.
        fields.hide_from_navigation.checked = alwaysListed || !sources.hide_from_navigation.checked;
        fields.hide_from_navigation.disabled = alwaysListed;
        menuHelp.hidden = !alwaysListed && fields.hide_from_navigation.checked;
        menuHelp.textContent = alwaysListed ? 'The homepage always appears in the menu.'
            : 'Hiding this page still lets visitors open it by its address.';

        fields.slug.readOnly = home && root;
        fields.is_homepage.disabled = panel.dataset.home === 'other' ? !home
            : panel.dataset.home === 'current' && home && root;
        if (panel.dataset.home === 'other' && home) {
            addressHelp.textContent = 'Another page is your homepage. Turn off “Set as homepage” before saving.';
        } else if (panel.dataset.home === 'other' && root) {
            addressHelp.textContent = 'Another page already uses /. Enter a different address.';
        } else if (fields.is_homepage.disabled) {
            addressHelp.textContent = 'To switch homepages, use “Change the saved homepage” in Builder.';
        } else if (home && root) {
            addressHelp.textContent = 'Visitors land here when they open your site.';
        } else if (home || root) {
            addressHelp.textContent = 'Your homepage needs the address / before publishing.';
        } else {
            addressHelp.textContent = 'Use a short path, like /about or /our-work.';
        }
    }

    function reflect(name) {
        const title = sources.title.value.trim();
        if (!name || name === 'title') {
            heading.textContent = title || 'Untitled page';
            fields.seo_title.placeholder = title;
        }
        if (!name || name === 'accent_color') {
            const accent = sources.accent_color.value;
            dialog.style.setProperty('--site-accent', accent);
            find('[data-page-hex]').textContent = accent.toUpperCase();
        }
        if (!name || ['slug', 'is_homepage', 'hide_from_navigation'].includes(name)) updateAddress();
        if (!name || name === 'title' || name === 'seo_title') {
            find('[data-page-result-title]').textContent = sources.seo_title.value.trim() || title;
        }
        if (!name || name === 'seo_description') {
            find('[data-page-result-description]').textContent = sources.seo_description.value.trim();
        }
        if (!name || name === 'slug' || name === 'is_homepage') {
            find('[data-page-result-path]').textContent = sources.slug.value.trim();
        }
        result.hidden = sources.exclude_from_search.checked || !title;
    }

    function read() {
        for (const [name, field] of Object.entries(fields)) {
            if (field.type === 'checkbox') field.checked = sources[name].checked;
            else if (field.value !== sources[name].value) field.value = sources[name].value;
        }
        reflect();
    }

    // The shared save notice announces the reason. Mark the corresponding
    // setting as the form applies or clears its server-side validation.
    function reflectErrors() {
        for (const [name, field] of Object.entries(fields)) {
            if (sources[name].getAttribute('aria-invalid') === 'true') field.setAttribute('aria-invalid', 'true');
            else field.removeAttribute('aria-invalid');
        }
    }
    const errors = new MutationObserver(reflectErrors);
    for (const source of Object.values(sources)) errors.observe(source, {attributeFilter: ['aria-invalid']});
    signal.addEventListener('abort', () => errors.disconnect(), {once: true});

    function write(name, value, type) {
        const source = sources[name];
        const property = source.type === 'checkbox' ? 'checked' : 'value';
        const changed = source[property] !== value;
        source[property] = value;
        source.dispatchEvent(new Event(type, {bubbles: true}));
        if (!changed) return;
        reflect(name);
        if (name === 'title' || name === 'accent_color') refresh();
    }

    function edit(event) {
        const field = event.target;
        const name = field.dataset.pageField;
        if (!name || field.disabled) return;
        const value = field.type === 'checkbox' ? field.checked : field.value;
        if (name === 'is_homepage' && value !== sources.is_homepage.checked) {
            const address = sources.slug.value;
            if (value) previousAddress = address.trim() === '/' ? '' : address;
            fields.slug.value = value ? '/' : (address.trim() === '/' ? previousAddress : address);
            write('slug', fields.slug.value, 'input');
        }
        write(name, name === 'hide_from_navigation' ? !value : value, event.type);
    }

    panel.addEventListener('input', edit, {signal});
    panel.addEventListener('change', edit, {signal});
    // The editor and inspector can both scroll on a short screen. A save
    // notice can shrink the inspector after focus has already settled.
    function revealFocusedField() {
        const field = panel.querySelector('[data-page-field]:focus');
        field?.scrollIntoView({block: 'nearest', inline: 'nearest'});
    }
    panel.addEventListener('focusin', revealFocusedField, {signal});
    const size = new ResizeObserver(revealFocusedField);
    size.observe(panel);
    signal.addEventListener('abort', () => size.disconnect(), {once: true});
    find('[data-page-back]').addEventListener('click', back, {signal});
    find('[data-page-advanced]').addEventListener('click', advanced, {signal});
    // A save receipt can normalize the address and fill an empty search title.
    // Read the form after it reconciles the receipt with any newer typing.
    form.addEventListener('builder:draft-saved', read, {signal});

    function open() {
        read();
        reflectErrors();
        panel.hidden = false;
        panel.scrollTop = 0;
        fields.title.focus({preventScroll: true});
    }

    function close() {
        panel.hidden = true;
    }

    function report(name) {
        read();
        fields[name].focus();
        fields[name].scrollIntoView({block: 'nearest'});
        fields[name].reportValidity();
    }

    return {open, close, report};
}
