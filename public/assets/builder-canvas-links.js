import {mountFormatting} from './builder-canvas-format.js?v=photo-stack-release-composed-20261230';
import {storePicker} from './builder-canvas-store.js?v=1';
import {sectionPicker} from './builder-canvas-section-picker.js?v=photo-stack-release-composed-20261230';
import {emailDestination} from './builder-canvas-email.js?v=1';

// The page form owns the URL, validation and Undo history. Only Apply writes
// to the draft. Browsing never follows or requests a link.
const unsafe = value => /[\u0000-\u0020\u007f\\]/.test(value) || value.startsWith('//');

function candidate(kind, field) {
    const value = field.value.trim();
    if (kind === 'phone') {
        const number = value.replace(/^tel:/i, '').replace(/[ ().-]/g, '');
        return /^\+?[0-9]+$/.test(number) ? 'tel:' + number : '';
    }
    if (!value || unsafe(value)) return '';
    if (value.startsWith('/')) return value;
    if (!/^https?:\/\/[^/]/i.test(value)) return '';
    try {
        const address = new URL(value);
        if (address.username || address.password) return '';
        // URL accepts host labels that the saved draft will refuse. Keep
        // valid ASCII links exact and show the encoded form for Unicode.
        const host = address.hostname.replace(/\.$/, '');
        if (!host.startsWith('[') && (host.length > 253 || !host.split('.').every(
            part => /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/i.test(part)))) return '';
        return /[^\x00-\x7f]/.test(value) ? address.href : value;
    } catch {
        return '';
    }
}

function optionTitle(option) {
    const suffix = ' · ' + option.value;
    return option.label.endsWith(suffix) ? option.label.slice(0, -suffix.length) : option.label;
}

function describe(input, caption, picker, sections) {
    const url = input.value.trim();
    if (!url) return caption ? 'Add a link to show this button.' : '';
    if (unsafe(url) || (/^[^/?#]*:/.test(url) && !/^(https?:\/\/|mailto:|tel:)/i.test(url))) {
        return 'Use a page, web address, email or phone link.';
    }
    if (!caption) return 'Add button text to show this link.';
    if (url.startsWith('#section-')) return sections.describe(url);
    if (url.startsWith('/') && url.includes('#section-')) {
        picker.dispatchEvent(new Event('builder:link-options'));
        const saved = [...picker.options].find(option => option.value === url);
        if (saved) return 'On this site · ' + optionTitle(saved);
    }
    if (url === '#contact') {
        picker.dispatchEvent(new Event('builder:link-options'));
        return picker.dataset.contact === 'true' ? 'Contact form on this page'
            : 'Add or enable a contact form on this page, or choose another link.';
    }
    if (/^mailto:/i.test(url)) return 'Opens a new email';
    if (/^tel:/i.test(url)) return 'Starts a phone call';
    if (/^https?:\/\//i.test(url)) return 'Web address';
    return '';
}

function chooseLink(dialog, input, caption, picker, sections, storeNames, phrase) {
    const panel = dialog.querySelector('[data-link-dialog]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const search = find('[data-link-search]');
    const list = find('[data-link-results]');
    const help = find('#visual-link-help');
    const apply = find('[data-link-apply]');
    const original = phrase?.href ?? input.value;
    const source = input.value;
    if (phrase) {
        find('#visual-link-title').textContent = 'Link selected text';
        find('[data-link-fragment] span').textContent = 'Text links to';
    }
    const url = original.trim();
    const fields = Object.fromEntries([...panel.querySelectorAll('[data-link-field]')]
        .map(label => [label.dataset.linkField, label.querySelector('input')]));
    find('#visual-link-label').textContent = caption || 'Choose where visitors go when they select the button.';
    // Reuse the form's filtered list, including its current contact setting.
    picker.dispatchEvent(new Event('builder:link-options'));
    const choices = [...picker.options].filter(option => option.value && !option.disabled);
    const local = choices.some(option => option.value === url);
    let kind = url.startsWith('#section-') ? 'section' : local || url === '#contact' || (!url && choices.length) ? 'page'
        : /^mailto:/i.test(url) ? 'email' : /^tel:/i.test(url) ? 'phone' : 'web';
    if (fields[kind] && kind !== 'email') fields[kind].value = url.replace(/^tel:/i, '');
    const hints = {
        web: 'Include https:// for a web address or start a site path with /.',
        phone: 'Include the country code so visitors can call from abroad.',
    };
    const corrections = {
        web: 'Enter a valid web address without sign-in details or a path starting with /.',
        phone: 'Use digits with an optional + at the start.',
    };
    let pending = '';
    const section = sectionPicker({panel, sections, picker, original, update, close, shortcuts, phrase});
    const store = storePicker(panel, url, update);
    const email = emailDestination(panel, fields.email, url, update);
    const destinations = {section, store, email};
    function currentField() {
        if (kind === 'email') return email.field();
        if (kind === 'section') return section.search;
        if (kind === 'store') return store.heading;
        return fields[kind] || search;
    }

    function update() {
        if (destinations[kind]) {
            const {url, hint} = destinations[kind].choice();
            pending = url;
            help.textContent = hint;
        } else if (kind === 'page') {
            const selected = list.querySelector('input:checked');
            pending = selected?.value || '';
            help.textContent = !choices.length ? 'No page or form available here. Try another link type.'
                : !list.childElementCount ? 'No matches. Try a different name or page address.'
                : list.childElementCount + (list.childElementCount === 1 ? ' destination' : ' destinations');
        } else {
            const field = fields[kind];
            pending = candidate(kind, field);
            const invalid = Boolean(field.value.trim()) && !pending;
            field.setAttribute('aria-invalid', String(invalid));
            help.textContent = invalid ? corrections[kind] : pending ? 'Links to ' + pending : hints[kind];
        }
        const tooLong = pending.length > input.maxLength || new TextEncoder().encode(pending).length > 2048;
        if (tooLong) help.textContent = kind === 'email'
            ? 'This email is too long for a link. Shorten the subject or message.'
            : 'Shorten the destination before applying this link.';
        apply.disabled = !pending || pending === original || tooLong;
    }

    function filter() {
        const selected = list.querySelector('input:checked')?.value ?? url;
        const words = search.value.trim().toLowerCase().split(/\s+/);
        list.replaceChildren();
        for (const option of choices) {
            const text = (option.label + ' ' + option.value).toLowerCase();
            if (!words.every(word => text.includes(word))) continue;
            const row = document.createElement('label');
            const radio = document.createElement('input');
            radio.type = 'radio';
            radio.name = 'visual-link-target';
            radio.value = option.value;
            radio.checked = option.value === selected;
            const title = document.createElement('strong');
            const path = document.createElement('span');
            title.textContent = optionTitle(option);
            path.textContent = option.value;
            row.append(radio, title, path);
            list.append(row);
        }
        update();
    }

    function show(next) {
        kind = next;
        for (const button of panel.querySelectorAll('[data-link-kind]')) {
            button.setAttribute('aria-pressed', String(button.dataset.linkKind === kind));
        }
        for (const [key, field] of Object.entries(fields)) field.parentElement.hidden = key !== kind;
        find('[data-link-page]').hidden = kind !== 'page';
        section.show(kind === 'section');
        store?.show(kind === 'store');
        email.show(kind === 'email');
        update();
    }

    function close() {
        section.stop();
        store?.stop();
        sections.signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function valid() {
        if (!input.isConnected || input.value !== source || dialog.classList.contains('visual-no-links')) {
            help.textContent = 'The link changed. Cancel and reopen the current link.';
            apply.disabled = true;
            return false;
        }
        return true;
    }

    async function use() {
        if (kind === 'email') update();
        if (apply.disabled || !valid()) return;
        if (kind === 'store') {
            const destination = pending;
            if (!await store.verify(destination) || !panel.open || kind !== 'store' || pending !== destination || !valid()) return;
            if (!phrase) storeNames.set(input, {url: destination, name: store.choice().name});
        }
        if (kind === 'section' || phrase) {
            const issue = kind === 'section' ? section.apply() : phrase.apply(pending, close);
            if (issue) {
                help.textContent = issue;
                apply.disabled = true;
            }
            return;
        }
        close();
        input.value = pending;
        input.dispatchEvent(new InputEvent('input', {bubbles: true, inputType: 'insertReplacementText'}));
    }

    for (const button of panel.querySelectorAll('[data-link-kind]')) {
        button.addEventListener('click', () => {
            show(button.dataset.linkKind);
            currentField().focus();
        });
    }
    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['ArrowDown', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        (list.querySelector(':checked') || list.querySelector('input'))?.focus();
    });
    list.addEventListener('change', update);
    for (const field of Object.values(fields)) field.addEventListener('input', update);
    find('[data-link-cancel]').addEventListener('click', close);
    apply.addEventListener('click', use);
    panel.addEventListener('cancel', event => {
        event.stopPropagation();
        event.preventDefault();
        close();
    });
    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        } else if (event.key === 'Enter' && event.target.type === 'radio' && !event.target.checked) {
            event.preventDefault();
            event.target.click();
        } else if (event.key === 'Enter' && event.target.matches('input:not([type=search])')) {
            event.preventDefault();
            use();
        }
    }
    panel.addEventListener('keydown', shortcuts);
    sections.signal.addEventListener('abort', close, {once: true});
    filter();
    show(kind);
    currentField().autofocus = true;
    dialog.append(panel);
    panel.showModal();
}

export function connectLinkSettings(dialog, content, signal, sections, {paragraphs, problem}) {
    let formatting;
    const template = dialog.querySelector('[data-link-tools]');
    // A short label for a confirmed choice, scoped to this field and editor.
    // A pasted address never triggers a Store request.
    const storeNames = new WeakMap();
    const groups = () => content.querySelectorAll('.studio-destination');
    const caption = group => group.previousElementSibling?.querySelector('input')?.value.trim() || '';
    content.addEventListener('click', event => {
        const button = event.target.closest('[data-edit-link]');
        if (!button) return;
        const group = button.closest('.studio-destination');
        chooseLink(dialog, group.querySelector('input'), caption(group), group.querySelector('select'), sections, storeNames);
    }, {signal});
    return {
        sync() {
            const input = content.querySelector('.studio-body-field textarea');
            const binding = paragraphs.get(input);
            if (binding && !formatting) {
                formatting = mountFormatting({dialog, input, binding, sections, problem,
                    choose: (field, label, picker, phrase) => chooseLink(dialog, field, label, picker, sections, storeNames, phrase)});
            }
            formatting?.refresh();
            if (!template || dialog.classList.contains('visual-no-links')) return;
            for (const group of groups()) {
                const picker = group.querySelector('select');
                if (!group.querySelector('[data-edit-link]')) {
                    group.append(template.content.cloneNode(true));
                    picker.options[0].label = 'Site links…';
                }
                const note = group.querySelector('[data-link-summary]');
                const input = group.querySelector('input');
                const store = storeNames.get(input);
                const label = caption(group);
                const message = label && store?.url === input.value ? 'Store · ' + store.name : describe(input, label, picker, sections);
                if (note.textContent !== message) note.textContent = message;
            }
        },
        release() {
            formatting?.release();
            formatting = null;
            for (const group of groups()) {
                group.querySelector('[data-edit-link]')?.remove();
                group.querySelector('[data-link-summary]')?.remove();
                group.querySelector('select').options[0].removeAttribute('label');
            }
        },
    };
}
