import {openShareCard} from './builder-share-card.js?v=2';

import {addressConflict, suggestPageAddress} from './builder-page-address.js?v=1';

// Match BuilderService::accentTextColor for text on a solid accent background.
function foreground(hex) {
    const [r, g, b] = hex.slice(1).match(/../g).map(channel => {
        const n = parseInt(channel, 16) / 255;
        return n <= .04045 ? n / 12.92 : ((n + .055) / 1.055) ** 2.4;
    });
    const luminance = .2126 * r + .7152 * g + .0722 * b;
    const white = 1.05 / (luminance + .05);
    const black = (luminance + .05) / .05;
    return white >= black ? {ink: 'White', ratio: white} : {ink: 'Black', ratio: black};
}

export function connectAccent(panel, picker, opening, {
    form, part, signal, previewDocument, resetLabel = 'Restore the opening color',
}) {
    const choices = Array.from(panel.querySelectorAll('[data-accent-choice]'));
    const reset = panel.querySelector('[data-accent-reset]');
    const hex = panel.querySelector('[data-page-hex]');
    const help = panel.querySelector('[data-accent-help]');
    const inkLabel = panel.querySelector('[data-accent-ink]');
    const ratioLabel = panel.querySelector('[data-accent-ratio]');
    const current = () => picker.value.toUpperCase();
    const parsed = () => /^#?([0-9a-f]{6})$/i.exec(hex.value.trim())?.[1];

    // Only the native color control writes to the underlying form. Incomplete
    // input must never be coerced to black by assigning it to a color input.
    function choose(value) {
        if (picker.value === value) return;
        picker.value = value;
        picker.dispatchEvent(new Event('input', {bubbles: true}));
    }

    const launch = panel.querySelector('[data-accent-photo]');
    async function pickPhoto(photo, thumbnail, reveal) {
        if (photo.hasAttribute('aria-busy')) return;
        photo.setAttribute('aria-busy', 'true');
        try {
            const {openPhotoColors, loadPhotoStyles} = await import('./builder-canvas-photo-colors.js?v=4');
            await loadPhotoStyles();
            if (signal.aborted || !photo.getClientRects().length || photo.matches(':disabled')) return;
            help.textContent = '';
            openPhotoColors({
                photo, signal, form, part, previewDocument, foreground, current, thumbnail,
                applyColor(value) {
                    choose(value);
                    reveal?.();
                },
            });
        } catch {
            if (signal.aborted || !photo.getClientRects().length) return;
            reveal?.();
            help.textContent = 'Photo colors are unavailable. Try a preset or enter a hex color.';
        } finally {
            photo.removeAttribute('aria-busy');
        }
    }
    launch.addEventListener('click', () => pickPhoto(launch), {signal});

    reset.title = resetLabel + ' ' + opening.toUpperCase();
    reset.addEventListener('click', () => choose(opening), {signal});
    for (const [index, choice] of choices.entries()) {
        const value = choice.dataset.accentChoice;
        choice.style.setProperty('--swatch', value);
        choice.style.setProperty('--check', foreground(value).ink);
        choice.addEventListener('click', () => choose(value), {signal});
        choice.addEventListener('keydown', event => {
            const offsets = {ArrowLeft: -1, ArrowUp: -1, ArrowRight: 1, ArrowDown: 1};
            if (event.altKey || event.metaKey || event.ctrlKey || !Object.hasOwn(offsets, event.key)) return;
            event.preventDefault();
            const next = choices[(index + offsets[event.key] + choices.length) % choices.length];
            next.focus();
            choose(next.dataset.accentChoice);
        }, {signal});
    }

    function syncHex() {
        const invalid = hex.getAttribute('aria-invalid') === 'true';
        hex.value = current();
        hex.removeAttribute('aria-invalid');
        help.textContent = invalid ? 'Kept ' + current() + '. Enter six hex digits to change it.' : '';
    }
    hex.addEventListener('input', () => {
        const digits = parsed();
        if (!digits) {
            if (hex.getAttribute('aria-invalid') === 'true') return;
            hex.setAttribute('aria-invalid', 'true');
            help.textContent = 'Enter six hex digits, like #2456D3. Still using ' + current() + '.';
            return;
        }
        hex.removeAttribute('aria-invalid');
        help.textContent = '';
        choose('#' + digits.toLowerCase());
    }, {signal});
    hex.addEventListener('blur', syncHex, {signal});
    hex.addEventListener('keydown', event => {
        if (event.isComposing) return;
        if (event.key === 'Escape' && !parsed()) {
            event.preventDefault();
            syncHex();
            hex.select();
        } else if (event.key === 'Enter') {
            event.preventDefault();
            if (parsed()) syncHex();
            hex.select();
        }
    }, {signal});

    function sync() {
        // A save receipt may arrive halfway through the next hex value.
        if (!hex.matches(':focus')) syncHex();
        const selected = choices.find(choice => choice.dataset.accentChoice === picker.value);
        for (const choice of choices) {
            choice.setAttribute('aria-checked', String(choice === selected));
            choice.tabIndex = choice === (selected || choices[0]) ? 0 : -1;
        }
        reset.setAttribute('aria-disabled', String(opening === picker.value));
        const {ink, ratio} = foreground(picker.value);
        panel.style.setProperty('--sample-ink', ink);
        inkLabel.textContent = ink + ' text';
        ratioLabel.textContent = ratio.toFixed(1) + ':1';
    }
    return {sync, pickPhoto};
}

// Keep validation, duplicate checkbox fallbacks and draft recovery on the
// original form. These unnamed controls never participate in a submission.
export function createPageSettings({form, dialog, signal, previewDocument, revealAccent, refresh, back, advanced}) {
    const panel = dialog.querySelector('[data-visual-page]');
    const find = selector => panel.querySelector(selector);
    const fields = Object.fromEntries(Array.from(panel.querySelectorAll('[data-page-field]'),
        field => [field.dataset.pageField, field]));
    const sources = Object.fromEntries(Object.keys(fields).map(name =>
        [name, form.querySelector('[name="' + name + '"]:not([type=hidden])')]));
    const heading = dialog.querySelector('[data-canvas-page]');
    const addressHelp = find('#visual-address-help');
    const suggestion = find('[data-address-suggestion]');
    const taken = new Set(Array.from(dialog.querySelectorAll('#visual-pages .visual-page-list a small'),
        address => address.textContent.trim().toLowerCase().replace(/\/+$/, '') || '/'));
    const menuHelp = find('#visual-menu-help');
    const result = find('.visual-page-result');
    const share = form.elements.namedItem('share_card');
    const opener = find('[data-share-open]');
    const template = find('[data-share-template]');

    function shareSummary() {
        opener.hidden = !share || form.elements.namedItem('access_visibility')?.value === 'members';
        if (!opener.hidden) find('[data-share-state]').textContent = !share.value ? 'Off' : share.value === 'text' ? 'Text only' : 'With photo';
    }

    dialog.addEventListener('builder:inspect-tools', () => {
        shareSummary();
        updateAddress();
    }, {signal});
    opener.addEventListener('click', () => {
        shareSummary();
        if (opener.hidden || dialog.querySelector('.share-editor[open]')) return;
        openShareCard({form, dialog, signal, opener, template, previewDocument,
            fallback: fields.seo_description.placeholder,
            fallbackTitle: fields.seo_title.placeholder,
            commit(title, description, choice) {
                if (choice && !Array.from(share.options).some(option => option.value === choice)) {
                    share.add(new Option('Title, description and selected page photo', choice));
                }
                if (share.value !== choice) {
                    share.value = choice;
                    for (const option of Array.from(share.options)) {
                        if (!option.selected && option.value.startsWith('/')) option.remove();
                    }
                    share.dispatchEvent(new Event('change', {bubbles: true}));
                }
                if (sources.seo_title.value !== title) write('seo_title', title, 'input');
                if (sources.seo_description.value !== description) write('seo_description', description, 'input');
                read();
            },
        });
    }, {signal});
    const {sync: syncAccent, pickPhoto} = connectAccent(panel, fields.accent_color, sources.accent_color.value, {
        form, part: 'page', signal, previewDocument,
    });
    let previousAddress = '';

    // A suggestion is always optional. Only an explicit click changes the URL,
    // and the server remains authoritative for conflicts and reserved paths.
    function suggestAddress() {
        if (!suggestion) return;
        const conflict = addressConflict(sources.slug.value, taken);
        const address = conflict?.alternative || (form.dataset.inlineDraft === 'true' ? '' : suggestPageAddress(sources.title.value, taken));
        suggestion.hidden = !address || sources.is_homepage.checked || sources.slug.value.trim() === address;
        suggestion.dataset.addressSuggestion = address;
        suggestion.textContent = 'Use ' + address;
    }

    suggestion?.addEventListener('click', () => {
        fields.slug.value = suggestion.dataset.addressSuggestion;
        fields.slug.focus();
        fields.slug.dispatchEvent(new Event('input', {bubbles: true}));
    }, {signal});

    function updateAddress() {
        const home = sources.is_homepage.checked;
        const root = sources.slug.value.trim() === '/';
        const alwaysListed = home || root;
        const conflict = addressConflict(sources.slug.value, taken);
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
        } else if (conflict) {
            addressHelp.textContent = 'Another page already uses ' + conflict.path + '. Choose a different address.';
        } else if (fields.is_homepage.disabled && home) {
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
            const suffix = find('#visual-search-help').dataset.searchSuffix || '';
            fields.seo_title.placeholder = title && suffix ? title + ' | ' + suffix : title || suffix;
        }
        if (!name || name === 'accent_color') {
            dialog.style.setProperty('--site-accent', sources.accent_color.value);
            syncAccent();
        }
        if (!name || ['slug', 'is_homepage', 'hide_from_navigation'].includes(name)) updateAddress();
        if (!name || ['title', 'slug', 'is_homepage'].includes(name)) suggestAddress();
        if (!name || name === 'title' || name === 'seo_title') {
            find('[data-page-result-title]').textContent = sources.seo_title.value.trim() || fields.seo_title.placeholder;
        }
        if (!name || name === 'seo_description') {
            find('[data-page-result-description]').textContent = sources.seo_description.value.trim()
                || fields.seo_description.placeholder;
        }
        if (!name || name === 'slug' || name === 'is_homepage') {
            find('[data-page-result-path]').textContent = sources.slug.value.trim();
        }
        result.hidden = sources.exclude_from_search.checked || !title;
    }

    function read() {
        shareSummary();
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
        if (['title', 'accent_color', 'hide_from_navigation', 'slug', 'is_homepage'].includes(name)) refresh(name);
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

    dialog.addEventListener('builder:photo-accent', event => {
        if (form.dataset.siteAccent || !event.detail?.naturalWidth) return;
        read();
        pickPhoto(event.target, event.detail, revealAccent);
    }, {signal});
    panel.addEventListener('input', edit, {signal});
    panel.addEventListener('change', edit, {signal});
    // The editor and inspector can both scroll on a short screen. A save
    // notice can shrink the inspector after focus has already settled.
    function revealFocusedField() {
        const field = panel.querySelector(':is([data-page-field],[data-page-hex],[data-accent-choice],[data-accent-photo]):focus');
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

    function open(focusTitle = true) {
        read();
        reflectErrors();
        panel.hidden = false;
        panel.scrollTop = 0;
        if (focusTitle) fields.title.focus({preventScroll: true});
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
