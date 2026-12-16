const paths = {
    'Move up': 'M5 12l7-7 7 7M12 5v14',
    'Move down': 'M5 12l7 7 7-7M12 19V5',
    Remove: 'M6 6l12 12M18 6 6 18',
};

function action(name, title, callback) {
    const button = document.createElement('button');
    button.type = 'button';
    button.title = name;
    button.setAttribute('aria-label', name + ' · ' + title);
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    for (const [key, value] of Object.entries({
        width: 18, height: 18, viewBox: '0 0 24 24', fill: 'none', stroke: 'currentColor',
        'stroke-width': 1.8, 'stroke-linecap': 'round', 'stroke-linejoin': 'round', 'aria-hidden': true,
    })) svg.setAttribute(key, String(value));
    const path = document.createElementNS(ns, 'path');
    path.setAttribute('d', paths[name]);
    svg.append(path);
    button.append(svg);
    button.addEventListener('click', callback);
    return button;
}

// Reordering affects the proposed entries only. Keep the same item focused
// after a move, including when its up or down button becomes unavailable.
export function selectionOrder({list, entries, thumbnail, move, remove, locate}) {
    let drag = null;
    function end() {
        drag = null;
        for (const row of list.children) delete row.dataset.drop;
    }
    function rowFor(entry) {
        const row = document.createElement('li');
        const preview = document.createElement('button');
        preview.type = 'button';
        preview.className = 'selection-item';
        preview.setAttribute('aria-keyshortcuts', 'Alt+ArrowUp Alt+ArrowDown');
        preview.title = 'Show on page. Drag or use Alt + arrow keys to reorder.';
        const title = document.createElement('strong');
        title.textContent = entry.title;
        preview.append(thumbnail(entry), title);
        const position = () => entries.indexOf(entry);
        preview.addEventListener('click', () => locate(position()));
        preview.addEventListener('keydown', event => {
            if (!event.altKey || event.isComposing || !['ArrowUp', 'ArrowDown'].includes(event.key)) return;
            event.preventDefault();
            const from = position();
            move(from, from + (event.key === 'ArrowUp' ? -1 : 1));
        });
        preview.draggable = true;
        preview.addEventListener('dragstart', event => {
            drag = entry;
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setData('text/plain', 'SiteCritter block');
        });
        preview.addEventListener('dragend', end);
        row.addEventListener('dragover', event => {
            if (!drag || drag === entry) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = 'move';
            row.dataset.drop = entries.indexOf(drag) < position() ? 'after' : 'before';
        });
        row.addEventListener('dragleave', event => {
            if (!row.contains(event.relatedTarget)) delete row.dataset.drop;
        });
        row.addEventListener('drop', event => {
            if (!drag) return;
            event.preventDefault();
            const from = entries.indexOf(drag);
            end();
            move(from, position());
        });
        const tools = document.createElement('div');
        tools.dataset.kind = entry.kind;
        tools.append(
            action('Move up', entry.title, () => move(position(), position() - 1)),
            action('Move down', entry.title, () => move(position(), position() + 1)),
            action('Remove', entry.title, () => remove(position()))
        );
        row.append(preview, tools);
        return row;
    }

    const rows = new Map();
    function highlight(index) {
        entries.forEach((entry, i) => {
            rows.get(entry).querySelector('.selection-item').setAttribute('aria-pressed', String(i === index));
        });
    }
    function update(index, focus) {
        end();
        for (const [entry, row] of rows) {
            if (!entries.includes(entry)) {
                row.remove();
                rows.delete(entry);
            }
        }
        entries.forEach((entry, i) => {
            if (!rows.has(entry)) rows.set(entry, rowFor(entry));
            const row = rows.get(entry);
            if (list.children[i] !== row) list.insertBefore(row, list.children[i] || null);
            const [show, up, down] = row.querySelectorAll('button');
            show.dataset.number = String(i + 1);
            show.setAttribute('aria-label', 'Preview block ' + (i + 1) + ' · ' + entry.title + ' · ' + entry.kind);
            up.disabled = i === 0;
            down.disabled = i === entries.length - 1;
        });
        highlight(index);
        const active = list.children[index];
        if (focus) active?.querySelector('button').focus({preventScroll: true});
        if (active && !list.hidden) active.scrollIntoView({block: 'nearest'});
    }
    return {update, highlight};
}
