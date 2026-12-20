import {draftPreview} from './builder-canvas-draft-preview.js?v=1';
import {organizeStack} from './builder-canvas-organize-stack.js?v=1';

export function connectOrganizer(options, limit) {
    const {dialog, signal} = options;
    const opener = dialog.querySelector('[data-organize-open]');
    const source = dialog.querySelector('[data-organizer]');
    if (!opener || !source) return;
    opener.hidden = false;
    opener.addEventListener('click', () => {
        const panel = source.content.querySelector('dialog').cloneNode(true);
        dialog.append(panel);
        organize(options, limit, panel);
    }, {signal});
}

function organize({form, payload, read, render, saving, recovery, apply, signal}, limit, panel) {
    const find = key => panel.querySelector('[data-organize-' + key + ']');
    const field = key => form.elements.namedItem(key)?.value;
    const list = find('list');
    const all = find('all');
    const target = find('target');
    const move = find('move');
    const visibility = find('visibility');
    const note = find('note');
    const lifetime = new AbortController();
    const original = payload.value;
    const {blocks: labels, index} = read();
    const stack = organizeStack({blocks: JSON.parse(original), labels, limit, slug: field('slug')?.trim() || ''});
    const preview = draftPreview({
        panel, render, signal: lifetime.signal, shortcuts, update, decorate, reveal,
        name: 'organize', title: 'Proposed page order',
    });
    let current = index;
    let value = original, problem = '';

    function identity() {
        return JSON.stringify([form.dataset.serviceId, form.dataset.pageId, field('access_revision'),
            field('access_visibility'), field('slug'), field('title'), field('accent_color'),
            form.querySelector('#builder-page-hide-navigation')?.checked]);
    }
    const initial = identity();

    function blocked() {
        const {busy, paused} = saving.snapshot();
        if (busy) return 'Wait for the page to finish saving.';
        if (paused || payload.value !== original || identity() !== initial) {
            return 'The page changed. Close and reopen Organize to use the latest draft.';
        }
        return '';
    }

    function update() {
        const issue = blocked() || problem || preview.issue;
        const changed = value !== original;
        const pending = value !== preview.verified;
        find('apply').disabled = !changed || pending || Boolean(issue);
        find('undo').disabled = !stack.canUndo;
        find('retry').hidden = !preview.issue || Boolean(blocked());
        note.classList.toggle('has-issue', Boolean(issue));
        find('summary').textContent = changed && !issue ? stack.summary() : '';
        note.textContent = issue || (changed ? pending ? 'Checking your changes…'
            : 'Apply as one edit, then save in Builder.' : 'Select blocks to move, duplicate or change visibility.');
        const empty = find('empty');
        empty.hidden = !issue && (pending || Boolean(find('frame').querySelector('iframe')?.contentDocument?.querySelector('[data-canvas-block]')));
        empty.textContent = issue ? 'Preview paused' : 'No blocks are visible to visitors.';
    }

    function check(retry = false) {
        const blocks = stack.rows.map(row => row.block);
        value = JSON.stringify(blocks);
        problem = blocked() || (value !== original && (stack.linkIssue() || recovery.problem(blocks)));
        preview.show(problem ? null : value, {retry, defer: !retry && value !== original});
        update();
    }

    function decorate(doc) {
        const style = doc.createElement('style');
        style.textContent = '[data-canvas-block]:hover{outline:2px dashed #be1e38;outline-offset:-2px}' +
            '[data-canvas-block][data-picked]{outline:2px solid #be1e38;outline-offset:-2px;box-shadow:inset 0 0 0 3px white}';
        doc.head.append(style);
        for (const block of doc.querySelectorAll('[data-canvas-block]')) {
            const label = list.children[Number(block.dataset.canvasBlock)]?.querySelector('label');
            const photo = block.querySelector('img');
            if (!photo || !label) continue;
            // Draw only an image already rendered in this sandbox. Never
            // resolve a URL from block data or make another image request.
            const thumbnail = () => {
                if (doc !== find('frame').querySelector('iframe')?.contentDocument || !photo.naturalWidth) return;
                const canvas = document.createElement('canvas');
                canvas.width = 112;
                canvas.height = 80;
                canvas.setAttribute('aria-hidden', 'true');
                const scale = Math.max(canvas.width / photo.naturalWidth, canvas.height / photo.naturalHeight);
                const w = photo.naturalWidth * scale, h = photo.naturalHeight * scale;
                canvas.getContext('2d')?.drawImage(photo, (canvas.width - w) / 2, (canvas.height - h) / 2, w, h);
                label.querySelector('canvas')?.remove();
                label.append(canvas);
            };
            if (photo.complete) thumbnail();
            else photo.addEventListener('load', thumbnail, {once: true});
        }
        doc.addEventListener('click', event => {
            event.preventDefault();
            const block = event.target.closest('[data-canvas-block]');
            if (!block) return;
            const i = Number(block.dataset.canvasBlock);
            if (stack.rows[i]) choose(i, !stack.selected.has(i), event.shiftKey);
        });
    }

    function reveal(doc, caption) {
        for (const node of doc.querySelectorAll('[data-canvas-block]')) {
            node.toggleAttribute('data-picked', stack.selected.has(Number(node.dataset.canvasBlock)));
        }
        const block = doc.querySelector('[data-canvas-block="' + current + '"]');
        const row = stack.rows[current];
        if (!block) {
            caption.textContent = (current + 1) + '. ' + row.title + (row.block.draft_only
                ? ' · Draft only. Hidden from visitors.' : ' · No visible content in this block.');
            return;
        }
        caption.textContent = 'Select blocks here or in the list. Links and forms are off.';
        const {top, height} = block.getBoundingClientRect();
        const win = doc.defaultView;
        win.scrollTo(0, win.scrollY + top - Math.max(0, (win.innerHeight - height) / 2));
    }

    function controls() {
        const {group, form, destinations, include, remaining} = stack.choices();
        const count = group.length;
        const total = stack.rows.length;
        all.checked = count === total;
        all.indeterminate = count > 0 && count < total;
        find('count').textContent = count ? count + ' of ' + total + ' selected'
            : 'Select all · ' + total + (total === 1 ? ' block' : ' blocks');
        find('clear').disabled = !count;
        for (const [i, input] of list.querySelectorAll('input').entries()) input.checked = stack.selected.has(i);
        const options = destinations.map(({title, at}) => new Option(title, at));
        target.replaceChildren(new Option('Move to…', ''), ...options);
        target.disabled = !options.length;
        move.disabled = true;
        find('copy').disabled = !count || form || count > remaining;
        visibility.disabled = !count || form;
        visibility.querySelector('span').textContent = include ? 'Include' : 'Draft only';
        find('slash').style.display = include ? 'none' : '';
        let hint = 'Use Shift to select a range. Blocks keep their order.';
        if (form) hint = 'You can move a form. Deselect it to duplicate or change visibility.';
        else if (count > remaining) hint = 'Up to ' + limit + ' blocks per page. Room for ' + remaining + ' more.';
        else if (count) hint = include ? 'Include returns these blocks to the next publish.'
            : 'Draft only keeps blocks editable and hides them from the next publish.';
        find('guidance').textContent = hint;
        preview.focus();
    }

    function choose(i, checked, range) {
        stack.select(i, checked, range);
        current = i;
        controls();
        list.children[i].scrollIntoView({block: 'nearest'});
    }

    function draw() {
        list.replaceChildren();
        stack.rows.forEach((row, i) => {
            const item = document.createElement('li');
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            const number = document.createElement('span');
            number.textContent = String(i + 1).padStart(2, '0');
            const title = document.createElement('strong');
            title.textContent = row.title;
            const detail = document.createElement('small');
            detail.textContent = row.type + (row.copy ? ' · Copy' : '') + (row.block.draft_only ? ' · Draft only' : '');
            input.addEventListener('click', event => choose(i, input.checked, event.shiftKey));
            input.addEventListener('keydown', event => {
                if (event.shiftKey && event.key === ' ') {
                    event.preventDefault();
                    choose(i, !input.checked, true);
                }
            });
            label.append(input, number, title, detail);
            label.title = row.title;
            item.append(label);
            list.append(item);
        });
        check();
        controls();
        list.children[current].scrollIntoView({block: 'nearest'});
    }

    function action(kind) {
        if (kind === 'undo') {
            if (!stack.canUndo) return;
            stack.undo();
        } else if (!stack.change(kind, target.value ? Number(target.value) : null)) return;
        current = stack.focus;
        draw();
        const input = list.children[current].querySelector('input');
        if (input.offsetWidth) input.focus({preventScroll: true});
        else find('view').focus();
    }

    function close() {
        lifetime.abort();
        state.disconnect();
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
        } else if (event.ctrlKey || event.metaKey) {
            const key = event.key.toLowerCase();
            if (['s', 'z', 'y'].includes(key)) event.preventDefault();
            if (key === 'z' && !event.shiftKey) action('undo');
        }
    }

    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); close(); });
    for (const type of ['input', 'change']) panel.addEventListener(type, event => event.stopPropagation());
    target.addEventListener('change', () => { move.disabled = target.value === ''; });
    all.addEventListener('change', () => { stack.chooseAll(all.checked); controls(); });
    find('clear').addEventListener('click', () => { stack.chooseAll(false); controls(); all.focus(); });
    for (const key of ['move', 'copy', 'visibility', 'undo']) find(key).addEventListener('click', () => action(key));
    find('close').addEventListener('click', close);
    find('view').addEventListener('click', event => {
        const show = panel.dataset.view === 'blocks';
        panel.dataset.view = show ? 'preview' : 'blocks';
        event.currentTarget.textContent = show ? 'Blocks' : 'Preview';
        event.currentTarget.setAttribute('aria-expanded', String(show));
        if (!show) list.children[current].scrollIntoView({block: 'nearest'});
    });
    find('retry').addEventListener('click', () => check(true));
    find('apply').addEventListener('click', () => {
        // Check the live page and undo budget again, even if nothing in
        // the modal changed since the last successful render.
        check();
        if (problem || value === original || preview.verified !== value) return;
        close();
        apply(JSON.parse(value), stack.focus);
    });
    const state = new MutationObserver(() => check());
    state.observe(form, {attributes: true, attributeFilter: ['aria-busy', 'data-draft-paused']});
    form.addEventListener('builder:block-change', () => check(), {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    find('page').textContent = field('title') || 'Untitled page';
    panel.showModal();
    draw();
    list.children[index].querySelector('input').focus();
}
