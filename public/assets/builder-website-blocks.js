// Match by position, never by heading, anchor or layout. Only a checked site
// has revision-bound links to other pages. A draft stays in its open editor.
const selector = 'body > main > section[data-builder-block]';

export function websiteBlocks(dialog, devices, {base, pageId, onEditBlock}, leave) {
    const picker = previewBlocks(dialog, devices,
        dialog.querySelector('[data-website-continue]'), dialog.querySelector('#website-preview-help'));
    return {
        ...picker,
        attach(saved, doc) {
            const {id, positions, revision} = saved;
            if (typeof revision !== 'string' || typeof id !== 'string' || !/^[1-9]\d{0,18}$/.test(revision)) return;
            if (id === pageId) {
                if (!onEditBlock) return;
                picker.attach(doc, positions, {
                    edit(index) {
                        leave();
                        onEditBlock(revision, index);
                    },
                });
            } else {
                picker.attach(doc, positions, {
                    href: position => base.replace(/\/releases$/, '/pages/') + id + '#design-' + position + '-review-' + revision,
                });
            }
        },
    };
}

export function previewBlocks(dialog, devices, finish, help) {
    const find = selector => dialog.querySelector(selector);
    const start = find('[data-website-pick]');
    const bar = find('.wpv-pick');
    const menu = find('[data-website-block]');
    const resume = find('[data-website-resume]');
    const open = find('[data-website-open-block]');
    const original = help.textContent;
    const documents = () => [...dialog.querySelectorAll('.wpv-surfaces iframe')].map(frame => frame.contentDocument).filter(Boolean);
    let page, selection;

    function paint(doc) {
        if (!doc.querySelector('style[data-block-picker]')) {
            const style = doc.createElement('style');
            style.dataset.blockPicker = '';
            style.textContent = [
                '[data-review-change] { outline: none !important; }',
                selector + ', ' + selector + ' * { cursor: pointer !important; }',
                '@media (hover: hover) { ' + selector + ':hover { outline: 3px dashed #b41e33 !important; outline-offset: -5px !important; } }',
                selector + '[data-picked] { outline: 4px solid #b41e33 !important; outline-offset: -6px !important; box-shadow: inset 0 0 0 8px white; }',
            ].join('\n');
            doc.head.append(style);
        }
        doc.querySelectorAll(selector).forEach((node, i) => node.toggleAttribute('data-picked', i === menu.selectedIndex));
    }

    function choose(index, scroll) {
        menu.selectedIndex = index;
        if (page.href) open.href = page.href(page.positions[index]);
        for (const doc of documents()) paint(doc);
        if (scroll) selection.reveal(index);
    }

    function end() {
        if (!selection) return;
        for (const doc of documents()) {
            doc.querySelector('style[data-block-picker]')?.remove();
            doc.querySelector('[data-picked]')?.removeAttribute('data-picked');
        }
        selection = null;
        open?.removeAttribute('href');
        bar.hidden = true;
        finish.disabled = false;
        help.textContent = original;
        delete dialog.dataset.picking;
    }

    function cancel() {
        if (!selection) return false;
        const {restore} = selection;
        end();
        restore();
        start.focus();
        return true;
    }

    start.addEventListener('click', () => {
        if (!page || selection) return;
        selection = devices.pickBlock();
        dialog.dataset.picking = '';
        bar.hidden = false;
        finish.disabled = true;
        help.textContent = 'Choose a block on the page or from the list.';
        resume.hidden = !page.edit;
        if (open) open.hidden = !page.href;
        choose(Math.min(selection.index, menu.options.length - 1), false);
        menu.focus();
    });
    find('[data-website-cancel-pick]').addEventListener('click', cancel);
    menu.addEventListener('change', () => choose(menu.selectedIndex, true));
    resume.addEventListener('click', () => {
        if (selection && page.edit && menu.selectedIndex >= 0) page.edit(page.positions[menu.selectedIndex] - 1);
    });

    return {
        cancel,
        reset() {
            end();
            page = null;
            start.hidden = true;
            menu.replaceChildren();
        },
        attach(doc, positions, {edit, href}) {
            const nodes = [...doc.querySelectorAll(selector)];
            if (!nodes.length || !Array.isArray(positions) || nodes.length !== positions.length
                || positions.some((n, i) => !Number.isInteger(n) || n < 1 || n > 30 || (i && n <= positions[i - 1]))) return;
            page = {positions, edit, href};
            nodes.forEach((node, i) => {
                const heading = node.querySelector('h1,h2,h3')?.textContent.trim().replace(/\s+/g, ' ').slice(0, 90);
                menu.append(new Option('Block ' + positions[i] + (heading ? ' · ' + heading : ''), String(positions[i])));
            });
            start.hidden = false;
        },
        wire(doc) {
            if (selection) paint(doc);
        },
        pick(event) {
            if (!selection) return false;
            // In this mode a button or link picks its containing section.
            // Site navigation and shared chrome have no block destination.
            event.preventDefault();
            const block = event.target.closest?.(selector);
            if (block) {
                const index = [...block.ownerDocument.querySelectorAll(selector)].indexOf(block);
                choose(index, true);
                (resume.hidden ? open : resume).focus({preventScroll: true});
            }
            return true;
        },
    };
}
