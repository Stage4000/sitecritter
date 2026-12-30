import {localLinks, sectionPath} from './builder-canvas-section-links.js?v=3';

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

    // A named destination can be reached from a different page or the site
    // menu, neither of which is included in this draft. Keep it and the
    // site's form out of bulk removal, even when a caller skips the review.
    function protection(row) {
        if (row.block.type === 'form') return 'Contact form';
        if (row.block.anchor) return 'Section link · #' + row.block.anchor;
        return '';
    }

    function removalIssue(removing) {
        if (!removing.size) return 'Choose at least one block to remove.';
        const remaining = rows.filter(row => !removing.has(row));
        if (!remaining.length) return 'Keep at least one block on this page.';
        if (remaining.every(row => row.block.draft_only) && rows.some(row => !row.block.draft_only)) {
            return 'Keep at least one block that isn’t draft only.';
        }
        return '';
    }

    // Retain the original blocks for Undo remove. Discarding a copy created
    // here must not add it to the editor's recovery list. Pop in page order
    // so restoring several originals preserves their starting positions.
    function removed() {
        const retained = new Set(rows.filter(row => !row.copy).map(row => row.source));
        return blocks.flatMap((block, index) => retained.has(index) ? [] : [{block, index}]).reverse();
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

        return commit(next, picked, from);
    }

    function remove(removing) {
        if (removalIssue(removing)) return false;
        for (const row of removing) {
            if (!selected.has(rows.indexOf(row)) || protection(row)) return false;
        }
        const next = rows.filter(row => !removing.has(row));
        const first = rows.findIndex(row => removing.has(row));
        return commit(next, [], first, Math.min(first, next.length - 1));
    }

    function commit(next, picked, from, nearest) {
        future.length = 0;
        const moved = rows[from];
        history.push({rows, selected, focus: from ?? focus, last});
        if (history.length > 30) history.shift();
        rows = next;
        selected = new Set(picked.map(row => rows.indexOf(row)));
        focus = nearest ?? (moved ? rows.indexOf(moved) : Math.min(...selected));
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
        const originals = rows.filter(row => !row.copy);
        const copies = rows.length - originals.length;
        if (originals.some((row, i) => i > 0 && row.source < originals[i - 1].source)) changes.push('New block order');
        if (originals.length < blocks.length) changes.push((blocks.length - originals.length) + ' removed');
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
        select, chooseAll, moving, choices, change, linkIssue, summary, protection, removalIssue, remove, removed,
    };
}
