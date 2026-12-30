import {previewFrame, makeReadOnly, fitPreview} from './builder-canvas-preview.js?v=photo-stack-release-composed-20261230';

// Read the same revision-pinned document as the shared design editor. A page
// switch cancels the previous request. Moving between its blocks is local.
export function pickMenuSections({panel, signal, store, snapshot, form, sections, apply}) {
    const picker = panel.querySelector('[data-menu-picker]').content.firstElementChild.cloneNode(true);
    const find = key => picker.querySelector('[data-section-' + key + ']');
    const page = find('page');
    const all = find('all');
    const list = find('options');
    const submit = find('apply');
    const paper = find('paper');
    const status = find('state');
    const retry = find('retry');
    const toggle = find('toggle');
    const selected = new Set();
    const capacity = snapshot.sectionLimit - (snapshot.sections.length - sections.length);
    const groups = new Map();
    for (const section of sections) {
        const [id] = section.id.split('#');
        if (!groups.has(id)) groups.set(id, []);
        groups.get(id).push(section);
    }
    const targets = new Map();
    for (const target of snapshot.previews || []) {
        if (!groups.has(target.id) || target.hidden) continue;
        targets.set(target.id, target);
        page.add(new Option(target.title + ' · ' + target.path, target.id));
    }
    if (targets.has(form.dataset.pageId)) page.value = form.dataset.pageId;
    let request, frame, shown, timeout;
    const resize = () => fitPreview(paper, paper.clientWidth < 380 ? '390' : '800');
    const observer = new ResizeObserver(resize);
    const close = () => picker.close();
    const cancel = () => {
        clearTimeout(timeout);
        request?.abort();
        frame?.remove();
        frame = null;
    };
    signal.addEventListener('abort', close, {once: true});
    picker.addEventListener('close', () => {
        cancel();
        observer.disconnect();
        signal.removeEventListener('abort', close);
        picker.remove();
    }, {once: true});
    picker.addEventListener('keydown', event => {
        event.stopPropagation();
        if (event.key === 'Escape' && !event.isComposing) {
            event.preventDefault();
            close();
        }
        if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
    });
    find('close').onclick = close;
    find('cancel').onclick = close;
    panel.append(picker);
    picker.showModal();
    observer.observe(paper);

    function previewMode(enabled) {
        toggle.setAttribute('aria-pressed', String(enabled));
        toggle.textContent = enabled ? 'List' : 'Preview';
        picker.classList.toggle('show-preview', enabled);
    }

    function highlight(input) {
        shown?.removeAttribute('data-current');
        shown = input;
        shown.dataset.current = '';
        const name = input.value.split('#')[1];
        find('title').textContent = input.closest('label').querySelector('strong').textContent;
        for (const block of frame.contentDocument.querySelectorAll('main section[data-builder-block]')) {
            block.style.setProperty('display', block.id === name ? '' : 'none', 'important');
        }
        frame.contentWindow.scrollTo(0, 0);
    }

    function update() {
        const inputs = Array.from(list.querySelectorAll('input'));
        const complete = inputs.every(input => selected.has(input.value));
        for (const input of inputs) {
            input.checked = selected.has(input.value);
            input.disabled = !input.checked && selected.size >= capacity;
        }
        all.textContent = complete ? 'Clear page' : 'Select all';
        all.disabled = !inputs.length || (!complete && inputs.filter(input => !input.checked).length > capacity - selected.size);
        const count = selected.size;
        submit.disabled = !count;
        submit.textContent = count === 1 ? 'Add 1 link' : count ? 'Add ' + count + ' links' : 'Add links';
        find('count').textContent = count === capacity ? count + ' selected · limit reached' : count + ' selected';
    }

    function choices(blocks) {
        for (const section of blocks) {
            const label = document.createElement('label');
            const input = document.createElement('input');
            input.type = 'checkbox';
            input.value = section.id;
            const text = document.createElement('span');
            const title = document.createElement('strong');
            title.dir = 'auto';
            title.textContent = section.title;
            const detail = document.createElement('small');
            detail.dir = 'auto';
            detail.textContent = section.heading && section.heading !== section.title ? section.heading : section.path;
            text.append(title, detail);
            label.append(input, text);
            const show = () => highlight(input);
            input.onfocus = show;
            input.onchange = () => {
                if (input.checked) selected.add(input.value);
                else selected.delete(input.value);
                show();
                update();
            };
            list.append(label);
        }
        update();
        highlight(list.querySelector('input'));
    }

    async function load() {
        cancel();
        previewMode(true);
        toggle.disabled = all.disabled = submit.disabled = true;
        retry.hidden = true;
        status.hidden = false;
        status.querySelector('p').textContent = 'Loading saved page…';
        find('title').textContent = '';
        list.replaceChildren();
        shown = null;
        const target = targets.get(page.value);
        const blocks = groups.get(page.value);
        const unavailable = message => {
            cancel();
            status.querySelector('p').textContent = message || 'Could not check these sections. Try again or reopen the header.';
            retry.hidden = false;
            previewMode(true);
        };
        if (!target || !blocks?.length) return unavailable();
        const current = new AbortController();
        request = current;
        const result = await store.request(current.signal, snapshot, snapshot.design, {target});
        if (current.signal.aborted || !picker.open) return;
        if (!result.html) return unavailable(result.stale ? 'This page changed. Close and reopen the header to use the latest version.' : result.issue);

        timeout = setTimeout(() => unavailable(), 15000);
        frame = previewFrame('Saved section preview');
        frame.hidden = true;
        frame.srcdoc = result.html;
        frame.addEventListener('load', () => {
            if (current.signal.aborted || !picker.open) return;
            clearTimeout(timeout);
            const doc = frame.contentDocument;
            if (!doc || doc.querySelector('script,form') ||
                !blocks.every(section => doc.getElementById(section.id.split('#')[1])?.matches('main section[data-builder-block]'))) {
                return unavailable();
            }
            doc.querySelectorAll('body > header,body > footer').forEach(element => element.remove());
            makeReadOnly(doc, result.photos);
            doc.addEventListener('keydown', event => {
                if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') event.preventDefault();
                if (event.key === 'Escape' && !event.isComposing) {
                    event.preventDefault();
                    close();
                }
            });
            frame.hidden = false;
            toggle.disabled = false;
            status.hidden = true;
            previewMode(false);
            choices(blocks);
            resize();
        }, {once: true});
        paper.append(frame);
    }

    page.onchange = load;
    retry.onclick = load;
    toggle.onclick = () => previewMode(toggle.getAttribute('aria-pressed') !== 'true');
    all.onclick = () => {
        const ids = groups.get(page.value).map(section => section.id);
        const clear = ids.every(id => selected.has(id));
        for (const id of ids) {
            if (clear) selected.delete(id);
            else selected.add(id);
        }
        update();
    };
    submit.onclick = () => {
        if (!selected.size || selected.size > capacity) return;
        close();
        apply(sections.filter(section => selected.has(section.id)));
    };
    load();
}
