import {fit, loadFrame} from './saved-page-preview.js?v=protected-photos-20261231';

const groupSize = 4;
const heights = {1200: 760, 768: 1024, 390: 844};

function savedSource(row, button) {
    const builder = new URL(document.getElementById('builder-page-filters').action);
    const id = row.querySelector('th').id.replace(/^builder-page-title-/, '');
    const revision = button?.dataset.previewRevision;
    if (builder.origin !== location.origin || !/^\/services\/[1-9]\d*\/builder$/.test(builder.pathname)
        || !/^[1-9]\d*$/.test(id) || !/^[1-9]\d*$/.test(revision)) return null;
    const path = builder.pathname + '/pages/' + id;
    const preview = path + '/preview?embedded=1&reviewed_revision=' + revision;
    if (row.dataset.pageCover !== preview || row.querySelector('[data-preview-page]')?.getAttribute('href') !== path + '/preview'
        || row.querySelector('[data-edit-page]')?.getAttribute('href') !== path + '#design') return null;
    return location.origin + preview;
}

export function mountPreviews(table, toolbar) {
    const template = document.getElementById('builder-page-cover');
    const devices = toolbar.querySelectorAll('[data-device]');
    const steps = toolbar.querySelector('.page-preview-steps');
    const bottom = steps.cloneNode(true);
    bottom.querySelector('span').removeAttribute('role');
    table.parentElement.after(bottom);
    const active = new Map();
    const sizes = new ResizeObserver(entries => {
        for (const {target} of entries) resize(target);
    });
    let width = 1200;
    let offset = 0;
    let matches = [];
    let enabled = false;

    function resize(shot) {
        const screen = shot.querySelector('.page-shot-screen');
        const frame = screen.querySelector('iframe');
        if (!frame || !shot.querySelector('.page-shot-info').hidden) return;
        const height = heights[width];
        const margin = width === 1200 ? 0 : 32;
        const available = Math.min(shot.clientWidth - margin, (shot.clientHeight - margin) * width / height);
        if (available <= 0) return;
        frame.width = width;
        frame.height = height;
        const scale = fit(frame, width, available);
        screen.style.width = Math.ceil(width * scale) + 'px';
        screen.style.height = Math.ceil(height * scale) + 'px';
    }

    function mount(row) {
        const shot = template.content.firstElementChild.cloneNode(true);
        const screen = shot.querySelector('.page-shot-screen');
        const info = shot.querySelector('.page-shot-info');
        const status = info.querySelector('span');
        const retry = info.querySelector('button');
        const button = row.querySelector('[data-preview-revision]');
        const name = row.querySelector('.builder-row-name');
        const title = name.querySelector('[data-page-title]').textContent;
        let cancel;
        row.querySelector('th').prepend(shot);
        active.set(row, () => {
            sizes.unobserve(shot);
            cancel?.();
            if (shot.contains(button)) name.prepend(button);
            shot.remove();
        });

        if (!row.hasAttribute('data-page-cover')) {
            const members = row.dataset.pageFeatures.split(' ').includes('members');
            if (members) info.querySelector('use').setAttribute('href', '#map-lock');
            status.textContent = members ? 'Protected page' : 'No preview to show';
            return;
        }

        function load() {
            const url = savedSource(row, button);
            if (!url) {
                status.textContent = 'Preview unavailable. Refresh Builder to check this draft.';
                return;
            }
            status.textContent = 'Loading saved draft…';
            if (document.activeElement === retry) {
                status.tabIndex = -1;
                status.focus({preventScroll: true});
            }
            retry.hidden = true;
            cancel = loadFrame(screen, url, frame => {
                const restore = document.activeElement === status || document.activeElement === button;
                if (!frame) {
                    status.textContent = 'Preview unavailable. If the draft changed, refresh Builder.';
                    retry.hidden = false;
                    if (document.activeElement === status) retry.focus({preventScroll: true});
                    return;
                }
                // Keep one keyboard stop and the same dialog opener in every layout.
                shot.append(button);
                info.hidden = true;
                sizes.observe(shot);
                resize(shot);
                if (restore) button.focus({preventScroll: true});
            }, 'Saved draft of ' + title);
        }
        retry.setAttribute('aria-label', 'Try again for ' + title);
        retry.addEventListener('click', load);
        load();
    }

    function releaseExcept(group) {
        for (const [row, dispose] of active) {
            if (group.includes(row)) continue;
            dispose();
            active.delete(row);
        }
    }

    function render() {
        const group = matches.slice(offset, offset + groupSize);
        releaseExcept(group);
        // Keep row.hidden reserved for the search filters so the dialog can traverse
        // the entire result. Page through it without moving any live frames.
        for (const row of table.tBodies[0].rows) {
            row.toggleAttribute('data-preview-outside', !row.hidden && !group.includes(row));
        }
        toolbar.hidden = matches.length === 0;
        table.dataset.device = width;
        toolbar.querySelector('[data-device-size]').textContent = width + ' × ' + heights[width];
        for (const nav of [steps, bottom]) {
            nav.hidden = matches.length <= groupSize;
            nav.querySelector('span').textContent = (offset + 1) + '–' + (offset + group.length) + ' of ' + matches.length;
            nav.querySelector('[data-move="-1"]').disabled = !offset;
            nav.querySelector('[data-move="1"]').disabled = offset + groupSize >= matches.length;
        }
        for (const row of group) {
            if (!active.has(row)) mount(row);
        }
    }

    for (const device of devices) {
        device.addEventListener('click', () => {
            width = Number(device.dataset.device);
            for (const other of devices) other.setAttribute('aria-pressed', String(device === other));
            render();
            for (const shot of table.querySelectorAll('.page-shot')) resize(shot);
        });
    }
    for (const nav of [steps, bottom]) {
        for (const button of nav.querySelectorAll('button')) {
            button.addEventListener('click', () => {
                offset += groupSize * Number(button.dataset.move);
                render();
                const same = steps.querySelector('[data-move="' + button.dataset.move + '"]');
                (same.disabled ? steps.querySelector('button:enabled') : same).focus({preventScroll: true});
                toolbar.scrollIntoView({block: 'nearest'});
            });
        }
    }

    function filter(rows) {
        if (!enabled) return;
        matches = rows;
        offset = 0;
        render();
    }

    return {
        filter,
        show(rows) {
            if (enabled) return;
            enabled = true;
            filter(rows);
        },
        close() {
            enabled = false;
            releaseExcept([]);
            toolbar.hidden = bottom.hidden = true;
            delete table.dataset.device;
            for (const row of table.querySelectorAll('[data-preview-outside]')) row.removeAttribute('data-preview-outside');
        },
    };
}
