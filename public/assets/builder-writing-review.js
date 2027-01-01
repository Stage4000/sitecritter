import {textFields} from './builder-canvas-find-text.js?v=6';
import {textGroupError} from './builder-canvas-text-limits.js?v=1';

// Only plain editorial fields with an existing destination. Keep linked or
// formatted paragraphs, destinations, photos and private blocks in their tab.
function indexWriting(blocks) {
    const fields = new Map();
    const occurrences = new Map();
    for (const field of textFields(blocks)) {
        const block = blocks[field.index];
        if (field.draft || field.description || (block.type === 'form' && !block.enabled)
            || field.path[0] === 'photo_settings' || field.path.includes('button')
            || (field.path[0] === 'body' && block.body_marks?.length)) continue;
        const key = JSON.stringify([field.index, block.type, ...field.path]);
        const family = field.path.map(key => typeof key === 'number' ? '#' : key);
        const match = JSON.stringify([block.type, ...family, field.value]);
        occurrences.set(match, (occurrences.get(match) || 0) + 1);
        fields.set(key, {...field, match});
    }
    return {fields, occurrences};
}

const shape = blocks => JSON.stringify(blocks.map(block => block.draft_only ? '-' : block.type));

// A position is not a persistent ID. Never guess where a moved section,
// repeated price or renamed question went. Include only changed passages.
export function collectWriting(before, local) {
    if (!Array.isArray(local) || before.length > 30 || shape(before) !== shape(local)) return null;
    const old = indexWriting(before);
    const now = indexWriting(local);
    const passages = [];
    for (const [key, current] of now.fields) {
        const previous = old.fields.get(key);
        if (!previous || previous.value === current.value) continue;
        if (old.occurrences.get(previous.match) !== 1 || old.occurrences.has(current.match)
            || now.occurrences.has(previous.match)) continue;
        passages.push({key, previous:previous.value, value:current.value});
    }
    return passages.length ? {shape:shape(local), passages} : null;
}

export function compareWriting(blocks, packet) {
    if (shape(blocks) !== packet?.shape || !Array.isArray(packet.passages)) return [];
    const {fields, occurrences} = indexWriting(blocks);
    const rows = [];
    const encoder = new TextEncoder();
    for (const {key, previous, value} of packet.passages) {
        const field = fields.get(key);
        if (!field || typeof previous !== 'string' || typeof value !== 'string' || !value.trim()) continue;
        fields.delete(key);
        let reason = '';
        if (value === field.value) reason = 'Already saved';
        else if (previous !== field.value) reason = 'Changed in both tabs';
        else if (occurrences.get(field.match) !== 1) reason = 'Repeated wording';
        else if (value.length > field.max || encoder.encode(value).length > field.bytes
            || /[\x00-\x08\x0b-\x1f\x7f]/.test(value)) reason = 'Edit this text by hand';
        rows.push({field, value, reason});
    }
    return rows;
}

// Only use paths rebuilt from the new tab. The other tab cannot supply a
// property to write, an access setting, a revision, or a whole block.
export function proposeWriting(blocks, selected) {
    const next = structuredClone(blocks);
    const changed = new Set();
    for (const {field, value} of selected) {
        const parent = field.path.slice(0, -1).reduce((item, key) => item[key], next[field.index]);
        parent[field.path.at(-1)] = value;
        changed.add(field.index);
    }
    for (const index of changed) {
        const problem = textGroupError(next[index], index);
        if (problem) return {problem};
    }
    return {next};
}
