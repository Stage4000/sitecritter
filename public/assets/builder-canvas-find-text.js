// A block has several strings that are NOT copy (paths, layouts, asset
// references, link destinations). Only visit the typed, editable text fields.
// The inspector limits input length; BuilderBlockStack also checks UTF-8 bytes.
export function textFields(blocks) {
    const fields = [];
    for (const [index, block] of blocks.entries()) {
        function add(path, label, max, bytes, description = false) {
            const value = path.reduce((obj, key) => obj?.[key], block);
            if (typeof value !== 'string' || !value.trim()) return;
            fields.push({index, path, label, value, max, bytes, description, draft: block.draft_only === true});
        }
        function each(key, name, visit) {
            if (!Array.isArray(block[key])) return;
            block[key].forEach((entry, i) => {
                visit(entry, (field, label, max, bytes, description) =>
                    add([key, i, ...field], name + ' ' + (i + 1) + ' · ' + label, max, bytes, description));
            });
        }

        add(['heading'], 'Heading', 96, 300);
        if (block.type === 'hero') add(['subheading'], 'Subheading', 220, 800);
        if (['hero', 'content', 'cta'].includes(block.type)) add(['body'], 'Body text', 5000, 16000);
        if (['hero', 'cta'].includes(block.type)) add(['button', 'label'], 'Button', 26, 120);
        if (['hero', 'content'].includes(block.type)) add(['image_alt'], 'Image description', 255, 400, true);
        switch (block.type) {
            case 'features':
                each('items', 'Point', (_, field) => field([], 'Text', 500, 500));
                break;
            case 'gallery':
                each('photo_settings', 'Photo', (_, field) => {
                    field(['caption'], 'Caption', 180, 400);
                    field(['alt'], 'Image description', 180, 400, true);
                });
                break;
            case 'faq':
                each('entries', 'FAQ', (_, field) => {
                    field(['question'], 'Question', 160, 240);
                    field(['answer'], 'Answer', 1800, 6000);
                });
                break;
            case 'facts':
                each('facts', 'Fact', (_, field) => {
                    field(['value'], 'Value', 30, 120);
                    field(['label'], 'Label', 60, 240);
                });
                break;
            case 'cards':
            case 'process': {
                const card = block.type === 'cards';
                each(card ? 'items' : 'steps', card ? 'Card' : 'Step', (_, field) => {
                    field(['heading'], 'Heading', 120, 240);
                    field(['body'], 'Description', 1000, 4000);
                    if (card) {
                        field(['button', 'label'], 'Button', 60, 120);
                        field(['image_alt'], 'Image description', 255, 400, true);
                    }
                });
                break;
            }
            case 'testimonials':
                each('quotes', 'Quote', (_, field) => {
                    field(['quote'], 'Text', 1000, 4000);
                    field(['name'], 'Attribution', 80, 160);
                    field(['role'], 'Role', 120, 240);
                    field(['image_alt'], 'Image description', 255, 400, true);
                });
                break;
            case 'pricing':
                add(['body'], 'Introduction', 1000, 16000);
                each('plans', 'Package', (plan, field) => {
                    field(['heading'], 'Name', 120, 240);
                    field(['price'], 'Price', 60, 120);
                    field(['unit'], 'Price note', 60, 120);
                    field(['body'], 'Description', 1000, 4000);
                    if (Array.isArray(plan?.features)) plan.features.forEach((_, i) =>
                        field(['features', i], 'Feature ' + (i + 1), 400, 400));
                    field(['badge'], 'Badge', 60, 120);
                    field(['button', 'label'], 'Button', 60, 120);
                });
                break;
            case 'form':
                add(['intro'], 'Introduction', 1000, 4000);
                add(['choice', 'label'], 'Choice question', 100, 400);
                if (Array.isArray(block.choice?.options)) {
                    block.choice.options.forEach((_, i) => add(['choice', 'options', i], 'Answer ' + (i + 1), 60, 240));
                }
                add(['message_label'], 'Message label', 80, 320);
                add(['message_hint'], 'Help text', 180, 720);
                add(['submit_label'], 'Submit button', 60, 120);
                add(['success_message'], 'After-submit message', 500, 1200);
                break;
        }
    }
    return fields;
}

export function findMatches(fields, term, {sensitive, whole, drafts, descriptions, onePerBlock, onePerField}) {
    if (!term.trim()) return [];
    const literal = term.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const word = '[\\p{L}\\p{M}\\p{N}\\p{Pc}]';
    const pattern = new RegExp(whole ? '(?<!' + word + ')' + literal + '(?!' + word + ')' : literal, sensitive ? 'gu' : 'giu');
    const matches = [];
    for (const field of fields) {
        // textFields visits each block once, in source order. The Layers
        // drawer needs just the first hit, even for a one-letter search.
        if (onePerBlock && matches.at(-1)?.field.index === field.index) continue;
        if ((field.draft && !drafts) || (field.description && !descriptions)) continue;
        for (const {index, 0: text} of field.value.matchAll(pattern)) {
            matches.push({field, start: index, end: index + text.length});
            if (onePerBlock || onePerField) break;
        }
    }
    return matches;
}

// All offsets refer to the opening snapshot. Build from the original strings
// in one pass so inserted text (including dollar signs) is never matched again.
export function proposeChanges(original, selected, replacement) {
    if (!replacement.trim()) return {};
    if (/[\x00-\x1f\x7f]/.test(replacement)) return {issue: 'Use a single line of plain text.'};
    const grouped = new Map();
    let count = 0;
    for (const hit of selected) {
        if (hit.field.value.slice(hit.start, hit.end) === replacement) continue;
        if (!grouped.has(hit.field)) grouped.set(hit.field, []);
        grouped.get(hit.field).push(hit);
        count++;
    }
    if (!count) return {};
    const blocks = structuredClone(original);
    const encoder = new TextEncoder();
    const changed = new Set();
    for (const [field, matches] of grouped) {
        const {index, path, label, value, bytes, max} = field;
        const prefix = 'Block ' + (index + 1) + ' · ' + label;
        // Avoid allocating a very large expansion for a repeated one-letter match.
        const length = matches.reduce((n, hit) => n + replacement.length - (hit.end - hit.start), value.length);
        if (length > Math.max(max, value.length)) return {issue: prefix + ' needs to fit in ' + max + ' characters.'};
        let result = '', tail = 0;
        for (const {start, end} of matches) {
            result += value.slice(tail, start) + replacement;
            tail = end;
        }
        result += value.slice(tail);
        if (encoder.encode(result).length > bytes) return {issue: prefix + ' is too long. Use a shorter replacement.'};
        const parent = path.slice(0, -1).reduce((object, key) => object[key], blocks[index]);
        parent[path.at(-1)] = result;
        changed.add(index);
    }
    for (const index of changed) {
        const block = blocks[index];
        if (block.type === 'form' && Array.isArray(block.choice?.options)) {
            const names = block.choice.options.map(value => value.trim().replace(/\s+/g, ' ').toLowerCase());
            if (new Set([...names, 'skip this question']).size !== names.length + 1) {
                return {issue: 'Give each answer in block ' + (index + 1) + ' a different name.'};
            }
        }
        if (block.type === 'features' && Array.isArray(block.items) && block.items.join('\n').length > 2000) {
            return {issue: 'Shorten the bullet points in block ' + (index + 1) + ' to 2,000 characters.'};
        }
        if (block.type === 'pricing' && Array.isArray(block.plans)
            && block.plans.some(plan => Array.isArray(plan?.features) && plan.features.join('\n').length > 4000)) {
            return {issue: 'Shorten the package features in block ' + (index + 1) + ' to 4,000 characters.'};
        }
    }
    return {blocks, count, changed};
}
