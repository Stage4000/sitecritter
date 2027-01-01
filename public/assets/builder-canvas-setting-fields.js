// Read the controls currently mounted in the inspector. A saved block can
// have a different set of fields from its draft, even within the same type.
const aliases = [
    [/heading|title/i, 'title headline'],
    [/style/i, 'typography font typeface size'],
    [/body|introduction/i, 'paragraph copy text'],
    [/spacing/i, 'space padding gap margin'],
    [/animation/i, 'motion effect'],
    [/background/i, 'color colour tone'],
    [/layout/i, 'columns arrangement'],
    [/image|photo|caption|accessibility/i, 'photo image picture'],
    [/button/i, 'cta action'],
    [/link/i, 'url destination href'],
    [/after-submit/i, 'success receipt confirmation thank you'],
];

function normalize(value) {
    return value.toLowerCase().normalize('NFD').replace(/\p{M}/gu, '')
        .replace(/[-_/()]+/g, ' ').replace(/\s+/g, ' ').trim();
}

function readControl(control) {
    if (control.matches('.visual-choices')) {
        const selected = control.querySelector('button[aria-pressed=true]');
        return {
            title: control.querySelector('legend').textContent,
            value: selected?.textContent || 'Custom',
            control: selected || control.querySelector('button'),
            icon: control.dataset.kind,
        };
    }
    if (control.matches('.photo-focus > summary')) {
        return {title: 'Image focus', value: control.querySelector('span')?.textContent, icon: 'focus', control};
    }
    if (control.matches('[data-address-open]')) {
        return {title: 'Section link', value: control.querySelector('small')?.textContent, icon: 'link', control};
    }
    if (control.matches('.studio-question > summary')) {
        return {title: 'Form question', value: control.textContent, icon: 'text', control};
    }
    const label = control.labels?.[0];
    const title = control.getAttribute('aria-label') || label?.querySelector('.studio-label')?.textContent
        || (label?.classList.contains('studio-check') ? label.textContent : '');
    if (!title) return null;

    let value = control.value;
    let icon = 'text';
    if (control.type === 'checkbox') {
        value = control.checked ? 'On' : 'Off';
        icon = 'toggle';
    } else if (control.matches('[data-space]')) {
        value = control.getAttribute('aria-valuetext') || value + ' px';
        icon = 'spacing';
    } else if (control.matches('select')) {
        value = control.selectedOptions[0]?.label;
        icon = 'choice';
    }
    if (control.closest('.studio-media')) icon = 'photo';
    else if (control.closest('.studio-destination')) icon = 'link';
    else if (/style$/i.test(title)) icon = 'type';
    else if (/animation/i.test(title)) icon = 'motion';
    else if (/heading/i.test(title)) icon = 'heading';
    return {title, value, icon, control};
}

function groupName(control, view) {
    const entry = control.closest('[data-editor-entry]');
    if (!entry) return view === 'design' ? 'Design' : 'Content';
    const list = entry.parentElement;
    const item = Number(entry.dataset.editorEntry);
    const name = entry.querySelector('[data-entry-property="name"]') || entry.querySelector('[data-entry-property]');
    const prefix = list.dataset.itemName + ' ' + (item + 1);
    return name?.value.trim() ? prefix + ' · ' + name.value.trim() : prefix;
}

// The inactive tab and other list entries are reachable through reveal().
// A disabled field or one hidden by a conditional setting is not.
export function available(fields, control) {
    return fields.contains(control) && !control.matches(':disabled')
        && !control.closest('[hidden]:not([data-panel-body], [data-editor-entry])');
}

export function blockSettings(fields, {writing = false} = {}) {
    const controls = fields.querySelectorAll([
        '.studio-field input:not([type=hidden])', '.studio-field textarea',
        '.studio-field:not([data-studio-uploads]) select', '.studio-check input',
        'input[data-space]', '.visual-choices', '.photo-focus > summary',
        '.studio-question > summary', '[data-address-open]',
    ].join(','));
    const entries = [];
    for (const element of controls) {
        const item = readControl(element);
        if (!item?.control || !available(fields, item.control)) continue;
        const view = element.closest('[data-panel-body]')?.dataset.panelBody || 'content';
        const group = groupName(element, view);
        const title = item.title.trim().replace(/ \(optional\)$/i, '');
        const value = item.value?.trim() || '';
        const synonyms = aliases.filter(([match]) => match.test(title)).map(([, words]) => words);
        // A card's title is also its group name. Searching for the words
        // on the page should not turn every other field into a false match.
        const terms = normalize((writing ? [title, value] : [view, group, title, value, ...synonyms]).join(' '));
        entries.push({...item, title, value, group, view, terms});
    }
    return entries;
}

export function filterSettings(entries, query, view) {
    const phrase = normalize(query);
    const words = phrase.split(' ');
    // Prefer an exact control name over the same words in a customer's copy.
    // Preserve the inspector order within each group, including repeated rows.
    const exact = [], content = [], design = [];
    for (const item of entries) {
        if (view && item.view !== view) continue;
        if (!words.every(word => item.terms.includes(word))) continue;
        if (phrase && normalize(item.title) === phrase) exact.push(item);
        else if (item.view === 'content') content.push(item);
        else design.push(item);
    }
    return [...exact, ...content, ...design];
}
