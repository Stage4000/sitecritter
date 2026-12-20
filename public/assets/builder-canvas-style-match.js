import {sharedStyle, matchStyle} from './builder-canvas-block-style.js?v=1';
import {draftPreview} from './builder-canvas-draft-preview.js?v=1';
import {orderGuard, orderPhoto} from './builder-canvas-order-tools.js?v=1';

const labelsBySetting = {tone: 'Background', spacing: 'Spacing', animation: 'Animation'};
const backgrounds = {light: 'Light', tint: 'Soft tint', dark: 'Dark'};
const spacing = {normal: 'Standard', compact: 'Compact', roomy: 'Roomy'};
const animations = {'soft-fade': 'Soft fade', rise: 'Gentle rise'};

function spacingLabel(style, sizes) {
    if (!style.space_top && !style.space_bottom) return spacing[style.spacing];
    const edge = value => value ? sizes[value] + ' px' : 'Auto';
    return 'Top ' + edge(style.space_top) + ' · Bottom ' + edge(style.space_bottom);
}

function makeRow(list, meta, index) {
    const row = document.createElement('li');
    const label = document.createElement('label');
    const input = document.createElement('input');
    input.type = 'checkbox';
    input.disabled = true;
    const number = document.createElement('span');
    number.textContent = String(index + 1);
    const title = document.createElement('strong');
    title.textContent = meta.title || meta.type;
    title.title = title.textContent;
    const detail = document.createElement('small');
    label.append(input, number, title, detail);
    row.append(label);
    list.append(row);
    return {index, row, label, input, detail};
}

// Confirm the actual render before committing a change. Empty sections can
// disappear from a preview, so always use the original stack position.
function section(doc, index) {
    return doc.querySelector('[data-canvas-block="' + index + '"]');
}

function rendered(doc, index, block) {
    const element = section(doc, index);
    if (!element) return false;
    const style = sharedStyle(block);
    return Object.entries(style).every(([key, value]) =>
        element.getAttribute('data-' + key.replace('_', '-')) === (value ?? null));
}

export function connectStyleMatch(tools, sizes) {
    const {dialog, signal} = tools;
    const source = dialog.querySelector('[data-style-match]');
    const trigger = dialog.querySelector('[data-match-open]');
    trigger.addEventListener('click', () => {
        tools.prepare();
        const {index, labels, blocks} = tools.read();
        if (blocks.length < 2 || !blocks[index] || blocks[index].draft) return;
        const panel = source.content.querySelector('dialog').cloneNode(true);
        dialog.append(panel);
        match(tools, sizes, panel, index, labels, blocks);
    }, {signal});
}

function match({form, payload, render, saving, recovery, apply, signal}, sizes, panel, source, labels, meta) {
    const original = payload.value;
    const blocks = JSON.parse(original);
    const sample = sharedStyle(blocks[source]);
    const blocked = orderGuard({form, payload, saving}, 'Match styles');
    const find = key => panel.querySelector('[data-match-' + key + ']');
    const list = find('list');
    const viewport = panel.querySelector('[data-organize-frame]');
    const empty = panel.querySelector('[data-organize-empty]');
    const toggle = panel.querySelector('[data-organize-view]');
    const properties = Array.from(panel.querySelectorAll('[data-match-property]'));
    const all = find('all');
    const compare = find('original');
    const note = find('note');
    const rows = new Map();
    const lifetime = new AbortController();
    const preview = draftPreview({
        panel, render, signal: lifetime.signal, shortcuts, update, decorate, reveal,
        name: 'organize', title: 'Block style preview',
    });
    let current = source;
    let proposal = original;
    let changes = [];
    let before = false;
    let issue = '';
    let invalid = false;
    let initialized = false;

    function guidance(waiting, available, count) {
        if (waiting) return 'Checking the preview…';
        if (before) return 'Show changes to apply the new styles.';
        if (!available) return 'There are no other visible blocks on this page.';
        if (!properties.some(p => p.checked)) return 'Select at least one setting to copy.';
        if (changes.length) return 'Apply as one edit, then save in Builder.';
        if (count) return 'The selected settings already match.';
        return 'Your draft stays unchanged until you apply.';
    }

    function update() {
        const warning = blocked() || issue || preview.issue || (invalid && 'The preview did not match the selected styles. Try again.');
        const waiting = preview.verified !== (before ? original : proposal);
        const eligible = [...rows.values()].filter(row => !row.input.disabled);
        const count = eligible.filter(row => row.input.checked).length;
        all.disabled = !eligible.length;
        all.checked = count > 0 && count === eligible.length;
        all.indeterminate = count > 0 && !all.checked;
        compare.disabled = !changes.length;
        compare.textContent = before ? 'Show changes' : 'Show original';
        compare.setAttribute('aria-pressed', String(before));
        find('apply').disabled = !changes.length || waiting || before || Boolean(warning);
        find('retry').hidden = !(invalid || preview.issue) || Boolean(blocked());
        find('count').textContent = before ? 'Original styles' : changes.length
            ? changes.length + (changes.length === 1 ? ' block will change' : ' blocks will change')
            : count ? 'No changes' : 'Choose blocks';
        note.classList.toggle('has-issue', Boolean(warning));
        note.textContent = warning || guidance(waiting, eligible.length, count);
        empty.hidden = !warning && (waiting || Boolean(viewport.querySelector('iframe')?.contentDocument?.querySelector('[data-canvas-block]')));
        empty.textContent = warning ? 'Preview paused' : 'No visible blocks on this page.';
        viewport.style.visibility = warning ? 'hidden' : '';
    }

    function check(retry = false) {
        const keys = properties.filter(p => p.checked).map(p => p.dataset.matchProperty);
        const next = blocks.slice();
        changes = [];
        for (const {index, input, detail} of rows.values()) {
            if (meta[index].draft || (initialized && input.disabled)) {
                detail.textContent = meta[index].draft ? 'Draft only' : 'No visible content';
                continue;
            }
            const match = matchStyle(blocks[index], sample, keys);
            detail.textContent = keys.length && !match ? 'Already matches' : meta[index].type;
            if (input.checked && match) {
                next[index] = {...blocks[index], style: match.style};
                changes.push(index);
                detail.textContent = match.changed.map(name => labelsBySetting[name]).join(' · ');
            }
        }
        proposal = changes.length ? JSON.stringify(next) : original;
        issue = blocked() || (changes.length ? recovery.problem(next) : '');
        const value = before ? original : proposal;
        if (retry || preview.verified !== value) invalid = false;
        preview.show(issue ? null : value, {retry, defer: !before && !retry && changes.length > 0});
        preview.focus();
        update();
    }

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]:not([data-match-source]) {cursor:pointer}' +
            '[data-canvas-block]:not([data-match-source]):hover {outline:2px dashed #be1e38;outline-offset:-3px}' +
            '[data-match-picked] {outline:3px solid #be1e38 !important;outline-offset:-3px;box-shadow:inset 0 0 0 5px white}' +
            '[data-match-source] {outline:2px dashed #555963;outline-offset:-3px}';
        doc.head.append(style);
        section(doc, source)?.setAttribute('data-match-source', '');
        if (!initialized) {
            // Only explicitly rendered destinations can participate. Never
            // silently restyle a draft-only block with Select all.
            for (const {index, label, input, detail} of rows.values()) {
                const node = section(doc, index);
                input.disabled = meta[index].draft || !node;
                if (!node && !meta[index].draft) detail.textContent = 'No visible content';
                const image = node?.querySelector('img');
                if (image) orderPhoto(viewport, label, image);
            }
            initialized = true;
        }
        const shown = before ? blocks : JSON.parse(proposal);
        invalid = changes.some(i => !rendered(doc, i, shown[i]));
        doc.addEventListener('click', event => {
            event.preventDefault();
            if (doc !== viewport.querySelector('iframe')?.contentDocument) return;
            const target = event.target.closest('[data-canvas-block]');
            if (!target) return;
            const row = rows.get(Number(target.dataset.canvasBlock));
            if (!row || row.input.disabled) return;
            row.input.checked = !row.input.checked;
            row.row.scrollIntoView({block: 'nearest'});
            (row.input.getClientRects().length ? row.input : toggle).focus({preventScroll: true});
            select(row.index);
        });
    }

    function reveal(doc, caption) {
        for (const {index, input} of rows.values()) {
            section(doc, index)?.toggleAttribute('data-match-picked', input.checked);
        }
        caption.textContent = before ? 'Original settings · Select a block to return to your changes.'
            : 'Select blocks here or in the list. Links and forms are off.';
        const node = section(doc, current);
        if (node) node.scrollIntoView({block: node.offsetHeight > doc.defaultView.innerHeight ? 'start' : 'center', behavior: 'instant'});
    }

    function select(index) {
        before = false;
        current = index;
        check();
    }

    function close() {
        state.disconnect();
        lifetime.abort();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.ctrlKey || event.metaKey) && ['s', 'z', 'y'].includes(event.key.toLowerCase())) {
            event.preventDefault();
        }
    }

    panel.querySelector('[data-organize-page]').textContent = form.elements.namedItem('title')?.value || 'Untitled page';
    find('source').textContent = labels[source];
    find('source').title = labels[source];
    find('tone').textContent = backgrounds[sample.tone];
    find('spacing').textContent = spacingLabel(sample, sizes);
    find('animation').textContent = animations[sample.animation] || 'None';
    for (const [i, block] of meta.entries()) {
        if (i === source) continue;
        const row = makeRow(list, block, i);
        row.input.addEventListener('change', () => select(i));
        rows.set(i, row);
    }
    for (const p of properties) p.addEventListener('change', () => select(current));
    all.addEventListener('change', () => {
        let first;
        for (const {index, input} of rows.values()) {
            if (input.disabled) continue;
            input.checked = all.checked;
            first ??= index;
        }
        select(all.checked ? first : source);
    });
    toggle.addEventListener('click', () => {
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        toggle.textContent = show ? 'Settings' : 'Preview';
        toggle.setAttribute('aria-expanded', String(show));
        if (!show) rows.get(current)?.row.scrollIntoView({block: 'nearest'});
    });
    compare.addEventListener('click', () => { before = !before; check(); });
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        check();
        if (find('apply').disabled) return;
        close();
        apply(JSON.parse(proposal), changes[0], 'design');
    });
    find('close').addEventListener('click', close);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    for (const type of ['input', 'change']) panel.addEventListener(type, event => event.stopPropagation());
    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    panel.showModal();
    check();
    properties[0].focus();
}
