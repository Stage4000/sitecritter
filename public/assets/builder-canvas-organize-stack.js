import {localLinks, sectionPath} from './builder-canvas-section-links.js?v=2';

// Indices always refer to the current proposal, including blocks omitted
// from the preview. The original and every history snapshot stay immutable.
export function organizeStack({blocks, labels, limit, slug}) {
    const path = sectionPath(slug);
    const history = [];
    const future = [];
    const hiddenAtOpen = new Set(blocks.filter(block => block.draft_only).map(block => block.anchor));
    let rows = blocks.map((block, i) => ({
        block, source: i, title: labels[i].title || labels[i].type, type: labels[i].type,
    }));
    let selected = new Set();
    let focus = 0;
    let last;

    function select(index, checked, range = false) {
        const start = range && last !== undefined ? last : index;
        for (let i = Math.min(start, index); i <= Math.max(start, index); i++) {
            if (checked) selected.add(i);
            else selected.delete(i);
        }
        if (start === index) last = index;
    }

    function chooseAll(checked) {
        selected = new Set(checked ? rows.keys() : []);
        last = undefined;
    }

    // Dragging an unchecked row moves that row alone. Do not change the
    // checkboxes until the user commits to an actual destination.
    function moving(index) {
        return index === undefined || selected.has(index) ? selected : new Set([index]);
    }

    function choices(index) {
        const selection = moving(index);
        const group = rows.filter((_, i) => selection.has(i));
        const others = rows.filter((_, i) => !selection.has(i));
        const form = group.some(row => row.block.type === 'form');
        const include = group.length > 0 && group.every(row => row.block.draft_only);
        const remaining = limit - rows.length;
        const destinations = [];
        // Offer only places that change the order. The insertion point is
        // measured after lifting out the whole selection, never mid-move.
        if (group.length && others.length) {
            for (let at = 0; at <= others.length; at++) {
                if (group.every((row, offset) => row === rows[at + offset])) continue;
                const before = others[at];
                const title = !at ? 'Top of page' : !before ? 'End of page'
                    : 'Before ' + (rows.indexOf(before) + 1) + ' · ' + before.title;
                destinations.push({at, title});
            }
        }
        return {group, others, destinations, form, include, remaining};
    }

    function change(action, position, from) {
        const {group, others, destinations, form, include, remaining} = choices(action === 'move' ? from : undefined);
        if (!group.length) return false;
        let next, picked;
        if (action === 'move' && destinations.some(item => item.at === position)) {
            next = others;
            next.splice(position, 0, ...group);
            picked = group;
        } else if (action === 'copy' && !form && group.length <= remaining) {
            // Copies have no inbound addresses. Their outbound buttons,
            // including links back to the originals, stay as written.
            picked = group.map(row => {
                const block = {...row.block};
                delete block.anchor;
                return {...row, block, copy: true};
            });
            next = rows.slice();
            next.splice(Math.max(...selected) + 1, 0, ...picked);
        } else if (action === 'visibility' && !form) {
            next = rows.map((row, index) => {
                if (!selected.has(index)) return row;
                // Restore the original object on a round trip, including its
                // key order, so it cannot turn into a phantom history entry.
                const original = blocks[row.source];
                if (!row.copy && Boolean(original.draft_only) === !include) return {...row, block: original};
                const block = {...row.block};
                if (include) delete block.draft_only;
                else block.draft_only = true;
                return {...row, block};
            });
            picked = next.filter((_, i) => selected.has(i));
        } else return false;

        future.length = 0;
        const moved = rows[from];
        history.push({rows, selected, focus: from ?? focus, last});
        if (history.length > 30) history.shift();
        rows = next;
        selected = new Set(picked.map(row => rows.indexOf(row)));
        focus = moved ? rows.indexOf(moved) : Math.min(...selected);
        last = undefined;
        return true;
    }

    function restore(source, destination) {
        if (!source.length) return false;
        destination.push({rows, selected, focus, last});
        ({rows, selected, focus, last} = source.pop());
        return true;
    }

    function summary() {
        const changes = [];
        const copies = rows.length - blocks.length;
        if (rows.filter(row => !row.copy).some((row, i) => i !== row.source)) changes.push('New block order');
        if (copies) changes.push(copies === 1 ? '1 copy' : copies + ' copies');
        const hidden = rows.filter(row => row.block.draft_only && (row.copy || !blocks[row.source].draft_only)).length;
        const included = rows.filter(row => !row.block.draft_only && !row.copy && blocks[row.source].draft_only).length;
        if (hidden) changes.push(hidden + ' draft only');
        if (included) changes.push(included + ' included');
        return changes.join(' · ');
    }

    function linkIssue() {
        const next = rows.map(row => row.block);
        const hidden = new Set(next.filter(block => block.anchor && block.draft_only).map(block => block.anchor));
        if (!hidden.size) return '';
        const link = localLinks(next, path).find(({source, name}) => {
            if (next[source].draft_only || !hidden.has(name)) return false;
            // Leave a pre-existing issue to the release checker unless this
            // operation exposes a new button pointing at a hidden section.
            const row = rows[source];
            return !hiddenAtOpen.has(name) || row.copy || blocks[row.source].draft_only;
        });
        if (!link) return '';
        return 'Block ' + (link.source + 1) + ' links to #' + link.name + '. Include that section or keep both blocks in draft.';
    }

    return {
        get rows() { return rows; },
        get selected() { return selected; },
        get focus() { return focus; },
        get canUndo() { return history.length > 0; },
        get canRedo() { return future.length > 0; },
        undo: () => restore(history, future),
        redo: () => restore(future, history),
        select, chooseAll, moving, choices, change, linkIssue, summary,
    };
}
