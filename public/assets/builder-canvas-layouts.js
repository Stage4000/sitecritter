import {fitPreview, makeReadOnly, previewFrame} from './builder-canvas-preview.js?v=6';

// Try one layout on the author's block. A catalog row is display metadata,
// never a replacement for the text, images, items or links in the draft.
function withLayout(block, layout) {
    const style = {...block.style, layout};
    if (!['hero-editorial-masthead', 'hero-document-cover', 'hero-consultation-title-rail'].includes(layout)) {
        delete style.illustrated;
    }
    const result = {...block, style};
    if (block.type === 'form') result.layout = layout;
    return result;
}

function connectResults(panel, choices, current, choose) {
    const results = panel.querySelector('[data-layout-results]');
    const count = panel.querySelector('[data-layout-count]');
    const search = panel.querySelector('[data-layout-search]');
    const previous = panel.querySelector('[data-layout-prev]');
    const next = panel.querySelector('[data-layout-next]');
    const pageSize = 8;
    let offset = 0;
    let selected = current;

    function mark() {
        for (const button of results.querySelectorAll('button')) {
            button.setAttribute('aria-pressed', String(button.dataset.layoutId === selected));
        }
    }

    function show(start) {
        const words = search.value.toLowerCase().trim().split(/\s+/);
        const matches = choices.filter(choice => words.every(word => choice.search.includes(word)));
        offset = start;
        results.replaceChildren();
        for (const choice of matches.slice(offset, offset + pageSize)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'studio-preset';
            button.dataset.layoutId = choice.id;
            const title = document.createElement('span');
            title.textContent = choice.title;
            button.append(choice.graphic(), title);
            if (choice.id === current || choice.favorite) {
                const tag = document.createElement('small');
                tag.textContent = choice.id === current ? 'Current' : 'Favorite';
                button.append(tag);
            }
            button.addEventListener('click', () => {
                selected = choice.id;
                mark();
                choose(choice.id === current ? null : choice);
            });
            results.append(button);
        }
        mark();
        previous.disabled = offset === 0;
        next.disabled = offset + pageSize >= matches.length;
        count.textContent = matches.length
            ? (offset + 1) + '–' + (offset + results.childElementCount) + ' of ' + matches.length
            : 'No matches';
        if (!matches.length) {
            const clear = document.createElement('button');
            clear.type = 'button';
            clear.className = 'studio-button';
            clear.textContent = 'Clear search';
            clear.addEventListener('click', () => { search.value = ''; show(0); search.focus(); });
            results.append(clear);
        }
        results.scrollTop = 0;
    }

    search.addEventListener('input', () => show(0));
    search.addEventListener('keydown', event => {
        if (event.key !== 'ArrowDown' || event.isComposing) return;
        event.preventDefault();
        results.firstElementChild?.focus();
    });
    function turn(by) {
        show(offset + by);
        results.firstElementChild.focus();
    }
    previous.addEventListener('click', () => turn(-pageSize));
    next.addEventListener('click', () => turn(pageSize));
    show(0);
}

export function browseLayouts({dialog, render, signal, payload, index, block, size, choices, apply}) {
    const panel = dialog.querySelector('[data-layout-dialog]').content.firstElementChild.cloneNode(true);
    const find = selector => panel.querySelector(selector);
    const viewport = find('.visual-preview');
    const name = find('[data-layout-name]');
    const notice = find('[data-layout-notice]');
    const retry = find('[data-layout-retry]');
    const use = find('[data-layout-apply]');
    const compare = find('[data-layout-original]');
    const devices = panel.querySelectorAll('[data-layout-width]');
    const snapshot = payload.value;
    const blocks = JSON.parse(snapshot);
    const source = blocks[index];
    const current = source.style?.layout || (source.type === 'form' && source.layout) || 'stacked';
    const observer = new ResizeObserver(resize);
    let width = size === 'fit' ? (dialog.clientWidth < 640 ? '390' : '1200') : size;
    let candidate;
    let original;
    let request;
    let target;

    function stop() {
        request?.abort();
        request = null;
        target = null;
        viewport.replaceChildren();
    }

    function close() {
        stop();
        observer.disconnect();
        signal.removeEventListener('abort', close);
        panel.close();
        panel.remove();
    }

    function resize() {
        fitPreview(viewport, width);
        if (target) target.ownerDocument.defaultView.scrollTo(0, target.offsetTop);
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            close();
        } else if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
        }
    }

    function fail(message, canRetry = false) {
        stop();
        viewport.setAttribute('aria-busy', 'false');
        notice.hidden = false;
        notice.querySelector('p').textContent = message;
        retry.hidden = !canRetry;
        use.disabled = true;
    }

    async function preview(showOriginal) {
        stop();
        const loading = new AbortController();
        request = loading;
        const choice = showOriginal ? null : candidate;
        const layout = choice?.id ?? current;
        compare.disabled = !candidate;
        compare.setAttribute('aria-pressed', String(Boolean(candidate && showOriginal)));
        use.disabled = true;
        name.textContent = choice ? choice.title : 'Current layout';
        viewport.setAttribute('aria-busy', 'true');
        notice.hidden = false;
        notice.querySelector('p').textContent = 'Preparing layout…';
        if (document.activeElement === retry) find('[data-layout-search]').focus();
        retry.hidden = true;
        const timeout = setTimeout(() => {
            if (request === loading) fail('The preview timed out. Your block is unchanged.', true);
        }, 12000);
        loading.signal.addEventListener('abort', () => clearTimeout(timeout), {once: true});
        try {
            const page = blocks.slice();
            if (choice) page[index] = choice.block;
            const result = (choice ? choice.result : original) ??
                await render(loading.signal, {blocks: JSON.stringify(page)});
            if (request !== loading) return;
            if (result.issue) return fail(result.issue);
            const frame = previewFrame('Page with selected layout');
            frame.style.visibility = 'hidden';
            frame.addEventListener('load', () => {
                if (request !== loading) return;
                clearTimeout(timeout);
                const doc = frame.contentDocument;
                const section = doc?.querySelector('[data-canvas-block="' + index + '"]');
                if (!section) return fail('Complete this block in Content to preview its layouts.');
                if (section.dataset.layout !== layout) return fail('This layout is unavailable for this block.');
                makeReadOnly(doc);
                doc.addEventListener('keydown', shortcuts);
                if (choice) choice.result = result;
                else original = result;
                target = section;
                frame.style.visibility = '';
                resize();
                notice.hidden = true;
                viewport.setAttribute('aria-busy', 'false');
                use.disabled = !choice;
            }, {once: true});
            frame.srcdoc = result.html;
            viewport.append(frame);
        } catch {
            if (request === loading) fail('Couldn’t preview this layout. Your block is unchanged.', true);
        }
    }

    for (const button of devices) {
        const choose = () => {
            width = button.dataset.layoutWidth;
            for (const device of devices) device.setAttribute('aria-pressed', String(device === button));
            resize();
        };
        button.addEventListener('click', choose);
        button.setAttribute('aria-pressed', String(button.dataset.layoutWidth === width));
    }
    connectResults(panel, choices, current, choice => {
        if (!choice) candidate = null;
        else if (candidate?.id !== choice.id) candidate = {...choice, block: withLayout(source, choice.id)};
        preview(!candidate);
    });
    compare.addEventListener('click', () => preview(compare.getAttribute('aria-pressed') !== 'true'));
    retry.addEventListener('click', () => preview(!candidate || compare.getAttribute('aria-pressed') === 'true'));
    find('[data-layout-block]').textContent = block.type + (block.title ? ' · ' + block.title : '');
    find('[data-layout-cancel]').addEventListener('click', close);
    use.addEventListener('click', () => {
        if (use.disabled || !candidate?.result) return;
        if (payload.value !== snapshot) return fail('Your page changed. Close this preview and choose a layout again.');
        close();
        apply(candidate.block);
    });
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => {
        event.stopPropagation();
        event.preventDefault();
        close();
    });
    signal.addEventListener('abort', close, {once: true});
    dialog.append(panel);
    panel.showModal();
    observer.observe(viewport);
    preview(true);
}
