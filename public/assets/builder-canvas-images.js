// This is an alternate presentation of the native uploaded-image select.
// Keep its duplicate checks, gallery limits, history, and draft serialization.
export function connectImageChoices(dialog, signal, service) {
    const fields = dialog.querySelector('.visual-fields');
    const template = dialog.querySelector('[data-site-images]');
    const rows = new Map();
    const local = new RegExp('^/uploads/service-' + service + '/[A-Za-z0-9_-]+\\.(png|jpe?g|gif|webp)$', 'i');

    function choices(details) {
        const select = details.querySelector('select');
        if (!select) return;
        const input = details.querySelector('input,textarea');
        const gallery = input.tagName === 'TEXTAREA';
        const assets = Array.from(select.options).filter(option => local.test(option.value));
        if (!assets.length) return;

        const panel = template.content.firstElementChild.cloneNode(true);
        const grid = panel.querySelector('[data-image-grid]');
        const note = panel.querySelector('[data-image-note]');
        const turn = panel.querySelector('[data-image-turn]');
        const [prev, next] = turn.querySelectorAll('button');
        const paths = () => input.value.split('\n').map(path => path.trim()).filter(Boolean);
        const pageSize = 6;
        let start = 0;

        function mark() {
            const used = paths();
            const full = gallery && used.length >= 12;
            for (const tile of grid.children) {
                const chosen = used.includes(tile.dataset.siteImage);
                tile.setAttribute('aria-pressed', String(chosen));
                tile.setAttribute('aria-disabled', String(chosen || full));
            }
            if (full) note.textContent = 'Remove an image before adding another.';
            else if (!turn.hidden) note.textContent = (start + 1) + '–' + (start + grid.childElementCount) + ' of ' + assets.length;
            else note.textContent = '';
        }

        function show(offset) {
            start = offset;
            grid.replaceChildren();
            for (const option of assets.slice(start, start + pageSize)) {
                const tile = document.createElement('button');
                tile.type = 'button';
                tile.dataset.siteImage = option.value;
                tile.title = option.label;
                tile.setAttribute('aria-label', (gallery ? 'Add ' : 'Use ') + option.label);
                const image = document.createElement('img');
                image.alt = '';
                image.loading = 'lazy';
                image.addEventListener('error', () => { tile.textContent = option.label; }, {once: true});
                image.src = option.value;
                tile.append(image);
                tile.addEventListener('click', () => {
                    if (tile.getAttribute('aria-disabled') === 'true') return;
                    select.value = option.value;
                    select.dispatchEvent(new Event('change', {bubbles: true}));
                    mark();
                    if (paths().includes(option.value)) {
                        note.textContent = gallery ? 'Added to gallery.' : 'Image changed. Check its description below.';
                    }
                });
                grid.append(tile);
            }
            prev.disabled = !start;
            next.disabled = start + pageSize >= assets.length;
            mark();
        }

        function turnPage(offset) {
            show(offset);
            grid.firstElementChild.focus();
        }

        turn.hidden = assets.length <= pageSize;
        prev.addEventListener('click', () => turnPage(start - pageSize));
        next.addEventListener('click', () => turnPage(start + pageSize));
        details.querySelector('summary').after(panel);
        show(0);
        rows.set(details, {panel, mark});
    }

    function sync() {
        for (const [details, row] of rows) {
            if (!details.open || !fields.contains(details)) {
                row.panel.remove();
                rows.delete(details);
            } else row.mark();
        }
        for (const details of fields.querySelectorAll('.studio-media-controls[open]')) {
            if (!rows.has(details)) choices(details);
        }
    }

    function release() {
        for (const row of rows.values()) row.panel.remove();
        rows.clear();
    }

    fields.addEventListener('toggle', event => {
        if (event.target.matches('.studio-media-controls')) sync();
    }, {capture: true, signal});
    return {sync, release};
}
