// Field paths come from textFields, including nested cards, steps and plans.
// Never infer a category from a translated label or the words in the preview.
function category(field) {
    const {path} = field;
    if (field.description) return 'Image descriptions';
    if (path.at(-1) === 'heading' || path[0] === 'subheading') return 'Headings';
    if (path.at(-2) === 'button' || path[0] === 'submit_label') return 'Buttons';
    if (path[0] === 'facts' || ['price', 'unit', 'badge'].includes(path.at(-1))) return 'Prices & facts';
    if (path[0] === 'entries') return 'Questions & answers';
    if (path[0] === 'quotes') return 'Testimonials';
    if (path[0] === 'photo_settings') return 'Captions';
    if (['choice', 'intro', 'message_label', 'message_hint', 'success_message'].includes(path[0])) return 'Form text';
    return 'Body & lists';
}

function options(select, title, labels, counts) {
    const value = select.value;
    const items = [new Option(title, '')];
    for (const [key, label] of labels) {
        const suffix = counts.size && key !== value ? ' (' + (counts.get(key) || 0) + ')' : '';
        items.push(new Option(label + suffix, key));
    }
    select.replaceChildren(...items);
    select.value = value;
    select.title = labels.get(value) || title;
}

export function findScope({find, fields, summary, blocks, refresh}) {
    const block = find('block');
    const kind = find('kind');
    const reset = find('reset');
    const groups = new Map(fields.map(field => [field, category(field)]));
    const sameBlock = field => !block.value || String(field.index) === block.value;
    const sameKind = field => !kind.value || groups.get(field) === kind.value;
    const includes = field => sameBlock(field) && sameKind(field);
    for (const select of [block, kind]) select.addEventListener('change', refresh);
    reset.addEventListener('click', () => {
        block.value = kind.value = '';
        refresh();
        block.focus();
    });

    function filter(matches, {drafts, descriptions}) {
        const names = new Map(), kinds = new Map();
        for (const [field, category] of groups) {
            const {index, draft, description} = field;
            const id = String(index);
            // A disabled opt-in may narrow to zero, but should never silently
            // switch a replacement from one draft block to the entire page.
            if (draft && !drafts) {
                if (block.value === id) names.set(id, (index + 1) + '. Draft only');
                continue;
            }
            if (description && !descriptions && block.value !== id) continue;
            const heading = blocks[index].heading?.trim() || summary[index].type;
            names.set(id, (index + 1) + '. ' + heading + (draft ? ' · Draft only' : ''));
            if (!description || descriptions) kinds.set(category, category);
        }
        if (kind.value) kinds.set(kind.value, kind.value);
        const byBlock = new Map(), byKind = new Map();
        for (const {field} of matches) {
            const id = String(field.index), category = groups.get(field);
            if (sameKind(field)) byBlock.set(id, (byBlock.get(id) || 0) + 1);
            if (sameBlock(field)) byKind.set(category, (byKind.get(category) || 0) + 1);
        }
        options(block, 'All blocks', names, byBlock);
        options(kind, 'All text', kinds, byKind);
        for (const select of [block, kind]) select.toggleAttribute('data-filtered', Boolean(select.value));
        reset.hidden = !block.value && !kind.value;
        find('scope').hidden = !fields.length;
        return matches.filter(hit => includes(hit.field));
    }
    function hint() {
        if (block.value && blocks[block.value].draft_only && !find('drafts').checked) {
            return 'Turn on Draft-only blocks to search this block, or choose another block.';
        }
        if (kind.value === 'Image descriptions' && !find('descriptions').checked) {
            return 'Turn on Image descriptions to search them, or choose another text type.';
        }
        return '';
    }
    return {filter, includes, hint};
}
