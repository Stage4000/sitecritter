import {canEditPreview} from './builder-canvas-preview-controls.js?v=photo-compare-composed-20270101';

// Some scriptless frames won't dispatch even listeners installed by the
// parent. Use the snapshot's already resolved targets in the parent instead.
// Never turn a visitor URL into a platform link or request an external site.
export function websiteLinks(dialog, visit) {
    const button = dialog.querySelector('[data-website-links]');
    const help = dialog.querySelector('#website-preview-help');
    const originalHelp = help.textContent;
    const template = dialog.querySelector('[data-website-links-template]');
    const batch = 30;
    let entries = [], panel;

    function close() {
        if (!panel) return;
        panel.close();
        panel.remove();
        panel = null;
    }

    function reset() {
        close();
        entries = [];
        button.hidden = true;
        help.textContent = originalHelp;
    }

    button.addEventListener('click', () => {
        if (!entries.length || panel || dialog.hasAttribute('data-picking')) return;
        panel = template.content.firstElementChild.cloneNode(true);
        const search = panel.querySelector('input');
        const list = panel.querySelector('ul');
        const status = panel.querySelector('[role=status]');
        const more = panel.querySelector('[data-links-more]');
        let results, count;

        function append() {
            const end = Math.min(count + batch, results.length);
            for (; count < end; count++) {
                const entry = results[count];
                const item = document.createElement('li');
                const action = document.createElement('button');
                action.type = 'button';
                const label = document.createElement('bdi');
                label.textContent = entry.label;
                const subtitle = document.createElement('small');
                subtitle.dir = 'auto';
                subtitle.textContent = entry.path;
                action.append(label, subtitle);
                action.addEventListener('click', () => {
                    if (!list.isConnected || !panel?.open) return;
                    close();
                    visit(entry.target, true);
                });
                item.append(action);
                list.append(item);
            }
            more.hidden = count === results.length;
            status.textContent = !count ? 'No matches. Try a link label or page address.'
                : count < results.length ? count + ' of ' + results.length + ' links'
                : count + (count === 1 ? ' link' : ' links');
        }

        function filter() {
            const words = search.value.toLowerCase().trim().split(/\s+/);
            results = entries.filter(entry => words.every(word => entry.search.includes(word)));
            count = 0;
            list.replaceChildren();
            append();
        }

        panel.querySelector('[data-links-close]').addEventListener('click', close);
        panel.addEventListener('cancel', event => {
            event.preventDefault();
            event.stopPropagation();
            close();
        });
        panel.addEventListener('keydown', event => {
            event.stopPropagation();
            if (event.isComposing) return;
            if (event.key === 'Escape') {
                event.preventDefault();
                close();
            } else if (event.target === search && event.key === 'ArrowDown') {
                event.preventDefault();
                list.querySelector('button')?.focus();
            } else if (event.target === search && event.key === 'Enter' && results.length === 1) {
                event.preventDefault();
                list.querySelector('button').click();
            } else if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 's') {
                event.preventDefault();
            }
        });
        search.addEventListener('input', filter);
        more.addEventListener('click', () => {
            const start = count;
            append();
            list.children[start]?.querySelector('button').focus();
        });
        filter();
        dialog.append(panel);
        panel.showModal();
    });

    function attach(doc, links, phone = false) {
        const interactive = canEditPreview(doc);
        for (const anchor of doc.querySelectorAll('a[data-preview-link]')) {
            const target = links[Number(anchor.dataset.previewLink)];
            if (!target) continue;
            if (!interactive) {
                anchor.removeAttribute('tabindex');
                anchor.setAttribute('aria-disabled', 'true');
                anchor.title = 'Use Page links below the preview.';
                anchor.style.cursor = 'default';
            }
            if (phone) continue; // The comparison frame shows the same page.
            const path = target.page.path + (target.fragment ? '#' + target.fragment : '');
            const label = anchor.getAttribute('aria-label') || anchor.textContent.trim().replace(/\s+/g, ' ')
                || anchor.querySelector('img')?.alt || target.page.title;
            entries.push({label, path, target, search: (label + ' ' + path + ' ' + target.page.title).toLowerCase()});
        }
        button.hidden = !entries.length;
        if (!interactive && entries.length) {
            help.textContent = 'Use Page links to navigate. External links and forms are off.';
        }
    }

    return {reset, attach};
}
