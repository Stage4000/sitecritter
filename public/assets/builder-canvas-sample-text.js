import {replaceBodyCopy} from './builder-body-text.js?v=1';
import {textFields} from './builder-canvas-find-text.js?v=4';

function layoutKey(block) {
    const layout = block?.style?.layout || (block?.type === 'form' && block.layout);
    return typeof layout === 'string' && layout && layout !== 'default' ? block.type + '/' + layout : null;
}

// Ignore item positions during matching. A price moved to another package
// is still worth checking. A number in a heading is never a price match.
const slot = field => field.path.filter(key => typeof key !== 'number').join('.');
const amount = field => field.path.at(-1) === 'price';
const detail = field => amount(field) || ['quotes', 'facts'].includes(field.path[0])
    || /[0-9]|\b(?:sample|example|replace)\b/i.test(field.value);

// The picker already holds the typed catalog. Index its layout references
// once and read the text of only those layouts actually used in this page.
export function sampleIndex(catalog, designs) {
    const sources = new Map();
    const cache = new Map();
    const titles = new Set();
    function remember(block, title, design) {
        const key = layoutKey(block);
        if (!key) return;
        if (!sources.has(key)) sources.set(key, []);
        sources.get(key).push({block, title, design});
    }
    for (const sample of designs) {
        titles.add(sample.title);
        for (const block of sample.blocks) remember(block, sample.title, true);
    }
    for (const {type, title, content} of catalog) remember({type, ...content}, title, false);

    function examples(block) {
        const key = layoutKey(block);
        if (!sources.has(key)) return;
        if (cache.has(key)) return cache.get(key);
        const fields = new Map();
        for (const source of sources.get(key)) {
            for (const field of textFields([source.block])) {
                if (field.description) continue;
                const where = slot(field);
                if (!fields.has(where)) fields.set(where, new Map());
                const values = fields.get(where);
                if (!values.has(field.value)) values.set(field.value, source.title);
            }
        }
        cache.set(key, fields);
        return fields;
    }

    return {
        titleMatches(blocks, title) {
            return titles.has(title) && blocks.some(block => !block.draft_only
                && sources.get(layoutKey(block))?.some(source => source.design));
        },
        matches(blocks) {
            const matches = [];
            for (const field of textFields(blocks)) {
                if (field.draft || field.description) continue;
                const block = blocks[field.index];
                const source = examples(block)?.get(slot(field))?.get(field.value);
                if (!source) continue;
                matches.push({...field, source, price: amount(field), detail: detail(field),
                    id: field.index + '/' + field.path.join('/')});
            }
            return matches;
        },
    };
}

const encoder = new TextEncoder();
const forbidden = /[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/;
export function sampleError(field, value) {
    if (!value.trim()) return 'Enter text or restore the example. To remove a field, use Block settings.';
    if (forbidden.test(value)) return 'Remove control characters.';
    if (value.length > field.max) return 'Use up to ' + field.max + ' characters.';
    if (encoder.encode(value).length > field.bytes) return 'Shorten this text to fit. Some characters take more space.';
    return '';
}

// Paths come exclusively from textFields on the opening snapshot. Do not
// replace the rest of a block with catalog data or rewrite a similar string.
export function sampleChanges(blocks, fields, edits) {
    if (edits.size === 0) return {blocks, value: JSON.stringify(blocks)};
    const next = structuredClone(blocks);
    for (const field of fields) {
        if (!edits.has(field.id)) continue;
        const value = edits.get(field.id);
        const issue = sampleError(field, value);
        if (issue) return {field, issue};
        const parent = field.path.slice(0, -1).reduce((node, key) => node[key], next[field.index]);
        if (field.path.length === 1 && field.path[0] === 'body' && parent.body_marks) {
            if (!replaceBodyCopy(parent, value.trim())) {
                return {field, issue: 'This change crosses a text link. Edit those words in Block settings.'};
            }
        } else parent[field.path.at(-1)] = value.trim();
    }
    return {blocks: next, value: JSON.stringify(next)};
}
