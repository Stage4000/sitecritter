import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Match the real unsaved rendering by its editor positions. Empty blocks and
// unpublished sections have no selectable node. No markup is read back on Apply.
export function sectionPicker({panel, sections, picker, original, update, close, shortcuts, phrase}) {
    const find = selector => panel.querySelector(selector);
    const controls = find('[data-link-sections]');
    const choices = find('[data-section-results]');
    const search = find('[data-section-search]');
    const retry = find('[data-section-retry]');
    const empty = find('[data-section-empty]');
    const toggle = find('[data-section-switch]');
    const footer = find('[data-link-fragment]');
    const map = find('[data-section-map]');
    const viewport = find('[data-section-viewport]');
    const page = sections.start();
    const locations = new Map();
    const observer = new ResizeObserver(resize);
    let request, timer, selected = -1, firstMatch;
    let message = '';

    function resize() {
        if (!viewport.clientWidth) return;
        fitPreview(viewport, viewport.clientWidth >= 480 ? '1024' : 'fit');
        reveal();
    }

    function reveal(scroll = true) {
        const focus = selected < 0 ? firstMatch : selected;
        for (const [i, node] of locations) {
            node.toggleAttribute('data-link-target', i === selected);
            if (scroll && i === focus) {
                const win = node.ownerDocument.defaultView;
                const box = node.getBoundingClientRect();
                win.scrollTo(0, win.scrollY + box.top - Math.max(0, (win.innerHeight - box.height) / 2));
            }
        }
    }

    function switchView(expanded) {
        controls.toggleAttribute('data-inspect', expanded);
        toggle.setAttribute('aria-pressed', String(expanded));
        toggle.textContent = expanded ? 'Show list' : 'See page';
        if (expanded) resize();
        else choices.querySelector(':checked')?.scrollIntoView({block: 'nearest'});
    }

    function row(i, block) {
        const label = document.createElement('label');
        const input = document.createElement('input');
        input.type = 'radio';
        input.name = 'visual-section-target';
        input.checked = selected === i;
        input.value = '#' + page.names[i];
        const title = document.createElement('strong');
        title.textContent = block.title || block.type;
        const position = document.createElement('span');
        position.textContent = String(i + 1).padStart(2, '0') + '  /  ' + block.type;
        const detail = document.createElement('small');
        detail.textContent = block.anchor || block.kind === 'form' ? input.value : '';
        detail.hidden = !detail.textContent;
        input.addEventListener('change', () => {
            selected = i;
            reveal();
            update();
        });
        label.append(input, position, detail, title);
        return label;
    }

    function filter() {
        const terms = search.value.toLowerCase().trim().split(/\s+/);
        const rows = [];
        firstMatch = undefined;
        for (const i of locations.keys()) {
            const text = (page.labels[i] + ' #' + page.names[i]).toLowerCase();
            if (terms.every(term => text.includes(term))) {
                firstMatch ??= i;
                rows.push(row(i, page.blocks[i]));
            } else if (i === selected) selected = -1;
        }
        choices.replaceChildren(...rows);
        empty.hidden = !!rows.length || !locations.size;
        if (!rows.length) empty.textContent = 'No matches. Try the section title or its block type.';
        reveal(selected < 0);
        update();
    }

    function pick(i) {
        selected = i;
        search.value = '';
        filter();
        choices.querySelector(':checked')?.scrollIntoView({block: 'nearest'});
    }

    function stop() {
        request?.abort();
        clearTimeout(timer);
        observer.disconnect();
        locations.clear();
        viewport.replaceChildren();
        viewport.setAttribute('aria-busy', 'false');
        choices.replaceChildren();
        selected = -1;
        toggle.disabled = true;
        footer.hidden = true;
    }

    function fail(text, canRetry = true) {
        stop();
        message = text;
        empty.hidden = true;
        retry.hidden = !canRetry;
        update();
    }

    function mount(frame, photos) {
        const doc = frame.contentDocument;
        if (!doc?.querySelector('body > main') || doc.querySelector('form,script')) {
            return fail('The page preview could not be verified.');
        }
        const issue = page.issue();
        if (issue) return fail(issue, false);
        makeReadOnly(doc, photos);
        doc.addEventListener('keydown', shortcuts);
        const style = doc.createElement('style');
        style.textContent = [
            '[data-canvas-block]:not([data-link-option]) {opacity:.48;cursor:default}',
            '[data-link-option], [data-link-option] * {cursor:pointer}',
            '[data-link-option]:hover {outline:3px solid #bf1835;outline-offset:-3px}',
            '[data-link-target], [data-link-target]:hover {outline:4px solid #bf1835;outline-offset:-5px;box-shadow:inset 0 0 0 7px white}',
        ].join('\n');
        doc.head.append(style);
        for (const [i, block] of page.blocks.entries()) {
            if (i === page.index || block.draft) continue;
            const node = doc.querySelector('main [data-canvas-block="' + i + '"]');
            if (!node || ((block.anchor || block.kind === 'form') && node.id !== page.names[i])) continue;
            node.setAttribute('data-link-option', '');
            node.addEventListener('click', event => {
                event.preventDefault();
                pick(i);
            });
            locations.set(i, node);
            if ('#' + page.names[i] === original) selected = i;
        }
        clearTimeout(timer);
        viewport.setAttribute('aria-busy', 'false');
        frame.style.visibility = 'visible';
        message = locations.size ? '' : 'No other visible sections yet. Add a block or include one from your draft.';
        toggle.disabled = !locations.size;
        observer.observe(viewport);
        filter();
        resize();
        choices.querySelector(':checked')?.scrollIntoView({block: 'nearest'});
    }

    async function load() {
        stop();
        retry.hidden = true;
        empty.hidden = true;
        const issue = page.issue();
        if (issue) return fail(issue, false);
        const controller = request = new AbortController();
        const {signal} = controller;
        message = 'Finding visible sections…';
        viewport.setAttribute('aria-busy', 'true');
        update();
        timer = setTimeout(() => fail('The preview took too long. Your link is unchanged.'), 15000);
        try {
            const result = await sections.render(signal, {view: 'editor', blocks: page.json});
            if (signal.aborted) return;
            if (result.issue) return fail(result.issue);
            const frame = previewFrame('Choose a section from the page');
            frame.style.visibility = 'hidden';
            frame.addEventListener('load', () => mount(frame, result.photos), {once: true, signal});
            frame.srcdoc = result.html;
            viewport.replaceChildren(frame);
        } catch {
            if (!signal.aborted) fail('Could not load the page. Your link is unchanged.');
        }
    }

    function show(active) {
        controls.hidden = map.hidden = !active;
        panel.toggleAttribute('data-section-mode', active);
        switchView(false);
        if (!active) {
            footer.hidden = true;
            if (!locations.size) stop();
        } else if (!locations.size) load();
        else resize();
    }

    function choice() {
        const issue = page.issue();
        const url = !issue && locations.has(selected) ? '#' + page.names[selected] : '';
        footer.hidden = !url;
        footer.querySelector('strong').textContent = url;
        if (issue || message) return {url: '', hint: issue || message};
        const block = page.blocks[selected];
        const hint = !url ? 'Choose a visible section. The current block is excluded.'
            : url === original ? 'Already linked here.'
            : block.anchor || block.kind === 'form' ? 'Uses the existing section link.'
            : 'Creates a section link that stays with the block when it moves.';
        return {url, hint};
    }

    search.addEventListener('input', filter);
    search.addEventListener('keydown', event => {
        if (event.isComposing || !['ArrowDown', 'Enter'].includes(event.key)) return;
        event.preventDefault();
        (choices.querySelector(':checked') || choices.querySelector('input'))?.focus();
    });
    toggle.addEventListener('click', () => switchView(!controls.hasAttribute('data-inspect')));
    retry.addEventListener('click', load);
    return {
        show, search, stop, choice,
        apply() {
            if (!locations.has(selected)) return 'Choose a visible section.';
            if (phrase) return phrase.apply('#' + page.names[selected], close, selected);
            return page.link(selected, picker, close);
        },
    };
}
