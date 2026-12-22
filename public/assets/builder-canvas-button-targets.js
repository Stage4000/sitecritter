// Positions refer to the editor stack, including hidden and incomplete
// blocks. Never infer a card's identity from its displayed text or URL.
export function buttonRows({original, labels}) {
    const rows = [];
    original.forEach((block, index) => {
        if (block.draft_only) return;
        const key = block.type === 'cards' ? 'items' : block.type === 'pricing' ? 'plans' : '';
        if (!key && block.type !== 'hero' && block.type !== 'cta') return;
        const entries = key ? block[key] || [] : [block];
        entries.forEach((item, entry) => {
            const label = item.button?.label?.trim();
            const url = item.button?.url?.trim();
            if (!label || !url) return;
            if (key && (!item.heading?.trim() || !(key === 'items' ? item.body : item.price)?.trim())) return;
            const detail = key ? (key === 'items' ? 'Card ' : 'Plan ') + (entry + 1) + ' · ' + item.heading : '';
            const source = [labels[index], detail].filter(Boolean).join(' · ');
            rows.push({index, key, entry, label, url, source});
        });
    });
    return rows;
}

// Keep existing longer drafts editable. The inspector limits characters and
// BuilderBlockStack also validates the encoded byte length of each label.
export function labelLimit(row) {
    return Math.max(row.key ? 60 : 26, row.label.length);
}

export function labelProblem(row, label) {
    if (label === undefined) return '';
    if (!label) return 'Enter button text.';
    if (label.length > labelLimit(row)) return 'Use up to ' + labelLimit(row) + ' characters.';
    if (new TextEncoder().encode(label).length > 120) return 'Shorten the text. Some characters take more space.';
    if (/[\u0000-\u001f\u007f]/.test(label)) return 'Remove the control characters.';
    return '';
}

export function buttonProposal(json, changes) {
    const blocks = JSON.parse(json);
    for (const [row, {label, target}] of changes) {
        const block = blocks[row.index];
        const item = row.key ? block[row.key][row.entry] : block;
        if (label !== undefined) item.button.label = label;
        if (!target) continue;
        item.button.url = target.url;
        if (target.create) blocks[target.index].anchor = target.url.slice(1);
    }
    return blocks;
}

// The saved destinations come from the same public-page options as Content.
// Only offer current-page sections that actually rendered. A suggested address
// is committed only when a changed button points to it.
export function destinations(snapshot, saved, doc) {
    const {original, labels, names} = snapshot;
    const targets = new Map();
    for (const section of doc?.querySelectorAll('main [data-canvas-block]') || []) {
        const index = Number(section.dataset.canvasBlock);
        const block = original[index];
        if (!block || block.draft_only || !names[index]) continue;
        const form = block.type === 'form';
        if (form && (!block.enabled || section.id !== 'contact')) continue;
        const url = '#' + names[index];
        const title = form ? 'Contact form on this page' : labels[index];
        targets.set(url, {url, title, index, group: 'This page', create: !form && !block.anchor});
    }
    for (const option of saved.querySelectorAll('option')) {
        const url = option.value;
        if (!url.startsWith('/') || url.startsWith('//') || option.disabled) continue;
        targets.set(url, {url, title: option.label, group: url.includes('#') ? 'Saved sections' : 'Saved pages'});
    }
    return targets;
}

function pathKey(path) {
    return path.replace(/\/(?:index\.html)?$/, '') || '/';
}

// This is a guide to possible fixes, not the release validator. Full URLs,
// redirects, relative paths and custom anchors need the saved website check.
export function describeLinks(rows, targets, path) {
    const pages = new Map();
    for (const target of targets.values()) {
        if (target.create || !target.url.startsWith('/')) continue;
        const [page, fragment] = target.url.split('#');
        pages.set(pathKey(page) + (fragment ? '#' + fragment : ''), target);
    }

    function describe(url) {
        if (/^mailto:/i.test(url)) return {label: 'Email'};
        if (/^tel:/i.test(url)) return {label: 'Phone'};
        if (/^https?:\/\//i.test(url)) return {label: 'Web address'};
        if (!/^[#/]/.test(url) || url.startsWith('//')) return {label: 'Check on site'};
        const [address, fragment] = url.split('#');
        const page = address.split('?')[0];
        if (page.includes('%') || /\/\.\.?(?:\/|$)/.test(page)) return {label: 'Check on site'};
        const local = !page || (path && pathKey(page) === pathKey(path));
        if (!local && !pages.has(pathKey(page))) return {label: 'Page not listed', check: true};
        if (!fragment) return {label: local ? 'This page' : 'Saved page'};
        if (fragment !== 'contact' && !fragment.startsWith('section-')) return {label: 'Check on site'};
        if (!local && fragment === 'contact') return {label: 'Check on site'};
        const target = local ? targets.get('#' + fragment) : pages.get(pathKey(page) + '#' + fragment);
        if (target && !target.create) return {label: local ? 'This page' : 'Saved section', target};
        return {label: fragment === 'contact' ? 'No contact form' : 'Section not listed', check: true};
    }

    for (const row of rows) row.status = describe(row.url);
}

// Compare against the renderer before the shared sandbox removes hrefs.
// A response for a different item, link, position or target cannot authorize Apply.
export function verifyButtons(doc, rows, changes) {
    const buttons = new Map();
    const nodes = doc.querySelectorAll('main [data-canvas-block] a:is(.button,.builder-price-action)');
    if (nodes.length !== rows.length) return null;
    const text = value => value.trim().replace(/\s+/g, ' ');
    for (const row of rows) {
        const blocks = doc.querySelectorAll('main [data-canvas-block="' + row.index + '"]');
        if (blocks.length !== 1) return null;
        const scope = row.key ? '[data-canvas-entry="' + row.entry + '"] ' : '';
        const actions = blocks[0].querySelectorAll(scope + 'a:is(.button,.builder-price-action)');
        const {target, label} = changes.get(row) || {};
        const button = actions[0];
        if (actions.length !== 1 || text(button.textContent) !== text(label ?? row.label)
            || button.getAttribute('href') !== (target?.url || row.url)) return null;
        if (target?.index !== undefined &&
            doc.getElementById(target.url.slice(1))?.dataset.canvasBlock !== String(target.index)) return null;
        buttons.set(row, button);
    }
    return buttons;
}
