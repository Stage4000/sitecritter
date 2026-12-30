import {sitePreview} from './builder-canvas-site-preview.js?v=photo-stack-release-composed-20261230';
import {siteStore, sameDesign} from './builder-canvas-site-store.js?v=photo-stack-release-composed-20261230';
import {designPages} from './builder-canvas-preview-pages.js?v=2';
import {styleFields, exampleBlocks} from './builder-canvas-styles.js?v=photo-stack-release-composed-20261230';
import {headerFields} from './builder-canvas-header.js?v=photo-stack-release-composed-20261230';
import {footerFields} from './builder-canvas-footer.js?v=1';
import {connectAccent} from './builder-canvas-page.js?v=12';

export function connectSiteDesign(context) {
    const {dialog, signal, commit} = context;
    function open(part, opener) {
        const template = dialog.querySelector('[data-site-design="' + part + '"]');
        if (!template || dialog.querySelector('.site-design-editor[open]')) return;
        commit();
        const panel = template.content.firstElementChild.cloneNode(true);
        dialog.append(panel);
        editDesign(context, part, panel, opener);
    }
    for (const part of ['header','footer','styles']) {
        for (const opener of dialog.querySelectorAll('[data-site-' + part + ']')) {
            opener.addEventListener('click', () => open(part, opener), {signal});
        }
    }
    for (const opener of dialog.querySelectorAll('[data-site-icon]')) {
        opener.addEventListener('click', () => open('styles', opener), {signal});
    }
    return open;
}

function editDesign({dialog, form, render, signal, sameOriginImage, rememberUpload, saved, read}, part, panel, opener) {
    const footer = part === 'footer';
    const styles = part === 'styles';
    const lifetime = new AbortController();
    const find = selector => panel.querySelector(selector);
    const all = selector => panel.querySelectorAll(selector);
    const settings = find('fieldset');
    const save = find('[data-design-save]');
    const notice = find('[data-design-message]');
    const confirmation = find('[data-design-confirm]');
    const compare = find('[data-design-compare]');
    const conflict = find('[data-design-conflict]');
    const custom = find('[data-design-custom]');
    const pageColor = (!styles && form.dataset.siteAccent) || form.elements.namedItem('accent_color').value;
    const store = siteStore(form, panel.dataset.identity, part, panel, sameOriginImage);
    const fields = ({header: headerFields, footer: footerFields, styles: styleFields})[part]({
        dialog, form, panel, signal: lifetime.signal, rememberUpload, store,
        find, all, choose, edit, message, controls, selectTab, previewDocument, active: () => panel.open && !pending,
    });
    const sample = styles && read().blocks.every(block => block.draft);
    const pages = designPages({panel, form, sample, signal: lifetime.signal, change: () => update(true)});
    const preview = sitePreview({
        panel, part, pages, signal: lifetime.signal, shortcuts, connect: fields.connect,
        render(request, design, target) {
            return target ? store.request(request, current, design, {target})
                : render(request, {view: 'page', blocks: sample ? exampleBlocks : undefined, [part]: design});
        },
        ready(value, failed) {
            rendered = value;
            fields.ready?.(value, failed, comparing, !comparing && !!invalid && !failed);
            controls();
        },
    });
    let current;
    let draft;
    let pending = false;
    let rendered = false;
    let comparing = false;
    let uncertain = false;
    let blocked = false;
    let invalid = '';
    const {sync: syncColor} = connectAccent(panel, custom, pageColor, {
        form, part, signal: lifetime.signal, resetLabel: 'Match page accent', previewDocument,
    });
    function previewDocument() {
        return rendered && !pending && !blocked && (!sample || pages.target)
            ? find('[data-design-preview] iframe:not([hidden])')?.contentDocument : null;
    }
    const dirty = () => !!draft && (uncertain || !sameDesign(current.design, draft));

    function message(text, error = false) {
        notice.textContent = text;
        notice.classList.toggle('site-design-warning', error);
    }

    function controls() {
        const changed = dirty();
        save.disabled = !rendered || !!invalid || fields.busy?.() || (!changed && !current?.logoUnavailable) || pending || comparing || blocked;
        settings.disabled = pending || !current;
        fields.lock?.(pending || !current || blocked || uncertain);
        pages.disable(pending || !current);
        find('[data-design-retry]').disabled = pending;
        compare.hidden = !changed || current?.logoUnavailable;
        compare.disabled = pending;
        compare.textContent = comparing ? 'Show changes' : 'Show saved';
        compare.setAttribute('aria-pressed', String(comparing));
        conflict.hidden = !blocked;
        find('[data-design-reload]').disabled = pending;
    }

    function close() {
        signal.removeEventListener('abort', close);
        lifetime.abort();
        panel.close();
        panel.remove();
        if (!signal.aborted) opener.focus({preventScroll: true});
    }

    function back() {
        if (pending && current) return;
        pages.collapse();
        if (!dirty()) return close();
        if (!confirmation.hidden) return keep();
        confirmation.hidden = false;
        message('Discard your ' + part + ' changes? Your page edits will stay here.');
        find('[data-design-keep]').focus();
    }

    function keep() {
        confirmation.hidden = true;
        describe();
        find('[data-design-close]').focus();
    }

    function shortcuts(event) {
        event.stopPropagation();
        if (event.isComposing || event.defaultPrevented) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            if (pages.expanded) return pages.collapse();
            back();
        } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
            event.preventDefault();
            if (!save.disabled) save.click();
        } else {
            fields.shortcut?.(event);
        }
    }

    function describe() {
        if (blocked) message('The saved site changed. Load the latest ' + part + ' to replace your edits.', true);
        else if (uncertain) message('Save not confirmed. Check the preview and retry.', true);
        else if (comparing) message('Showing the saved ' + part + (sample && !pages.target ? ' on the sample page.' : ' on this page.'));
        else if (invalid) message(invalid, true);
        else if (styles && dirty()) message('Save styles to use this look across your site. Publishing is separate.');
        else if (sample && !pages.target) message('This sample shows your styles on a blank page. Its content won’t be saved.');
        else if (dirty() && draft.layout === 'original') message(footer
            ? 'Saving Original removes the custom footer. Saved business details and profiles will remain.'
            : 'Saving Original removes custom branding, menu labels and announcements across the site.', true);
        else if (current.logoUnavailable && draft.mark === 'text') message('The saved logo is unavailable. Choose a new logo or save the brand name instead.', true);
        else if (dirty()) message('Unsaved ' + part + '. Publish a checked release to update all pages.');
        else message('Shared by all pages. Page edits are saved separately.');
    }

    function choose(selector, attribute, value) {
        for (const button of all(selector)) {
            button.setAttribute('aria-pressed', String(button.dataset[attribute] === value));
        }
    }

    function sync() {
        choose('[data-design-layout]', 'designLayout', draft.layout);
        choose('[data-design-tone]', 'designTone', draft.tone);
        custom.value = draft.color;
        panel.style.setProperty('--site-accent', draft.color);
        syncColor();
        if (!styles) find('[data-design-original]').hidden = draft.layout !== 'original';
        fields.sync();
        invalid = draft.layout === 'original' ? '' : fields.validation?.() || '';
    }

    function update(immediate, anchor) {
        if (invalid && !comparing) preview.pause();
        else preview.update(comparing ? current.design : draft, immediate, anchor);
        describe();
    }

    function edit(immediate = true, layout = false, anchor = '') {
        if (!layout && draft.layout === 'original') draft.layout = footer ? 'columns' : 'studio';
        confirmation.hidden = true;
        comparing = false;
        fields.record?.(immediate);
        sync();
        update(immediate, anchor);
    }

    function install(snapshot) {
        // A design save returns only the design receipt. Keep the original
        // page revision pins until an explicit refresh or a new read.
        if (!snapshot.previews) snapshot.previews = current?.previews ?? [];
        pages.install(snapshot.previews);
        current = snapshot;
        draft = structuredClone(current.design);
        if (draft.layout === 'original') draft.color = current.headerColor || pageColor;
        uncertain = comparing = blocked = false;
        confirmation.hidden = true;
        fields.install(snapshot, draft, new Map(current.pages.map(page => [page.id, page])));
        sync();
        update(true);
    }

    async function load() {
        if (pending) return;
        pending = true;
        controls();
        const result = await store.request(lifetime.signal);
        if (lifetime.signal.aborted) return;
        pending = false;
        if (result.snapshot) {
            if (current) saved(part, result.snapshot.design);
            install(result.snapshot);
            return;
        }
        controls();
        if (!current) preview.failed(result.issue);
        message(result.issue, true);
    }

    async function refreshPages() {
        if (pending) return;
        pending = true;
        controls();
        const result = await store.request(lifetime.signal);
        if (lifetime.signal.aborted) return;
        pending = false;
        if (!result.snapshot) return preview.failed(result.issue, true);
        if (result.snapshot.version !== current.version) {
            blocked = true;
            pages.collapse();
            preview.failed('The saved design changed. Check your settings before continuing.');
            describe();
            find('[data-design-reload]').focus();
            return;
        }
        current.previews = result.snapshot.previews ?? [];
        pages.install(current.previews);
        update(true);
        const button = pages.target ? find('[data-design-page]') : find('[data-design-close]');
        button.focus({preventScroll: true});
    }

    async function submit() {
        if (save.disabled) return;
        pages.collapse();
        pending = true;
        confirmation.hidden = true;
        controls();
        message('Saving the site ' + part + '…');
        const result = await store.request(lifetime.signal, current, draft, {reviewed: pages.target});
        if (lifetime.signal.aborted) return;
        pending = false;
        if (result.snapshot) {
            install(result.snapshot);
            saved(part, current.design);
            const label = styles ? 'Site styles' : footer ? 'Footer' : 'Header';
            message(label + ' saved. Publish a checked release to update the visitor site.');
            find('[data-design-close]').focus();
            return;
        }
        if (result.stale) {
            preview.failed(result.issue, true);
            message('Your design is still here. Review the updated page before saving.', true);
            find('[data-design-retry]').focus();
            return;
        }
        blocked = !!result.conflict;
        uncertain = !blocked;
        controls();
        if (blocked) {
            describe();
            find('[data-design-reload]').focus();
        } else {
            message(result.issue, true);
            save.focus();
        }
    }

    function selectTab(name) {
        choose('[data-design-tab]', 'designTab', name);
        for (const content of all('[data-design-content]')) content.hidden = content.dataset.designContent !== name;
        if (styles) {
            settings.scrollTop = 0;
            settings.parentElement.scrollTop = 0;
        }
    }
    for (const tab of all('[data-design-tab]')) {
        tab.addEventListener('click', () => selectTab(tab.dataset.designTab));
    }
    for (const button of all('[data-design-layout]')) {
        button.addEventListener('click', () => {
            draft.layout = button.dataset.designLayout;
            edit(true, true);
        });
    }
    for (const button of all('[data-design-tone]')) {
        button.addEventListener('click', () => { draft.tone = button.dataset.designTone; edit(); });
    }
    custom.addEventListener('input', () => { draft.color = custom.value; edit(false); });
    find('[data-design-close]').addEventListener('click', back);
    find('[data-design-keep]').addEventListener('click', keep);
    find('[data-design-discard]').addEventListener('click', close);
    find('[data-design-reload]').addEventListener('click', load);
    find('[data-design-retry]').addEventListener('click', () => {
        if (!current) load();
        else if (preview.stale) refreshPages();
        else update(true);
    });
    compare.addEventListener('click', () => {
        comparing = !comparing;
        update(true);
    });
    save.addEventListener('click', submit);
    panel.addEventListener('keydown', shortcuts);
    panel.addEventListener('cancel', event => { event.preventDefault(); back(); });
    window.addEventListener('beforeunload', event => {
        if (!dirty()) return;
        event.preventDefault();
        event.returnValue = true;
    }, {signal: lifetime.signal});
    signal.addEventListener('abort', close, {once: true});
    if (styles && opener.matches('[data-site-icon]')) selectTab('icon');
    panel.showModal();
    load();
}
