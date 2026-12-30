// The wire format counts Unicode code points in the trimmed paragraph.
// Editor operations use the native textarea's UTF-16 offsets, including
// leading spaces. Never use rendered HTML as an editing source.
function bodyRanges(block) {
    if (!block.body_marks?.length) return [];
    const body = block.body;
    const offsets = [body.match(/^[ \t\r\n]*/)[0].length];
    for (const point of body.slice(offsets[0])) offsets.push(offsets.at(-1) + point.length);
    const ranges = [];
    for (const mark of block.body_marks) {
        const start = offsets[mark.start];
        if (start === undefined || !body.startsWith(mark.text, start)) continue;
        ranges.push({...mark, start, end: start + mark.text.length, source: mark});
    }
    return ranges;
}

// A link spanning different weights is one destination, both for the
// inspector's list and when following or renaming a section address.
export function bodyPhrases(block) {
    const phrases = [];
    for (const range of bodyRanges(block)) {
        const previous = phrases.at(-1);
        if (range.href && previous?.href === range.href && previous.end === range.start) {
            previous.parts.push(range);
            previous.end = range.end;
            previous.text += range.text;
        } else {
            phrases.push({start: range.start, end: range.end, text: range.text, href: range.href, parts: [range]});
        }
    }
    return phrases;
}

// Bulk tools can replace words inside a link, but cannot decide whether
// a replacement spanning the boundary should be linked. Comparing only
// destinations would miss a link left on the tail of a partially hit label.
export function replaceBodyCopy(block, value, edits = difference(block.body, value)) {
    const links = bodyPhrases(block).filter(item => item.href);
    for (const {start, end} of edits) {
        if (links.some(link => start < link.end && end > link.start
            && (start < link.start || end > link.end))) return false;
    }
    const candidate = {...block};
    updateBody(candidate, value, undefined, edits);
    const after = bodyPhrases(candidate).filter(item => item.href);
    if (links.length !== after.length || links.some((item, i) => item.href !== after[i].href)) return false;
    block.body = value;
    if (candidate.body_marks) block.body_marks = candidate.body_marks;
    else delete block.body_marks;
    return true;
}

const same = (a, b) => a?.bold === b?.bold && a?.italic === b?.italic && a?.href === b?.href;
const splitPoint = (text, index) => /[\uDC00-\uDFFF]/.test(text.charAt(index));

function styles(block) {
    const result = Array(block.body.length).fill(null);
    for (const range of bodyRanges(block)) result.fill(range, range.start, range.end);
    return result;
}

// Adjacent identical runs collapse, including after a selection is cleared.
// Only the exact current words and the three supported properties survive.
function write(block, marks) {
    const text = block.body;
    const start = text.match(/^[ \t\r\n]*/)[0].length;
    let last = text.length;
    while (last > start && /[ \t\r\n]/.test(text[last - 1])) last--;
    // Deleting or unlinking the last words can leave a separator
    // between styles. Never publish a blank tab stop for that space.
    for (let i = start; i < last;) {
        const href = marks[i]?.href;
        if (!href) {
            i++;
            continue;
        }
        let end = i + 1;
        while (end < last && marks[end]?.href === href) end++;
        if (!/[^\p{Z}\p{C}]/u.test(text.slice(i, end))) {
            for (let j = i; j < end; j++) marks[j] = {...marks[j], href: undefined};
        }
        i = end;
    }
    const runs = [];
    let offset = 0;
    for (let i = start; i < last;) {
        const style = marks[i];
        let end = i + 1;
        while (end < last && same(style, marks[end])) end++;
        const words = text.slice(i, end);
        if (style?.bold || style?.italic || style?.href) {
            const run = {start: offset, text: words};
            if (style.bold) run.bold = true;
            if (style.italic) run.italic = true;
            if (style.href) run.href = style.href;
            runs.push(run);
        }
        offset += [...words].length;
        i = end;
    }
    if (runs.length) block.body_marks = runs;
    else delete block.body_marks;
}

// Preserve only properties shared by the entire replaced passage. At a
// caret between a link and plain text, new typing stays outside the link.
function shared(marks, start, end) {
    if (start === end) {
        if (!start || end === marks.length) return {};
        start--;
        end++;
    }
    const style = {};
    for (const key of ['bold', 'italic', 'href']) {
        const value = marks[start]?.[key];
        if (value && marks.slice(start, end).every(mark => mark?.[key] === value)) style[key] = value;
    }
    return style;
}

export function phrase(block, start, end) {
    const value = block.body || '';
    if (start === end) {
        const current = bodyPhrases(block).find(range => range.start <= start && start < range.end);
        if (!current) return null;
        start = current.start;
        end = current.end;
    }
    while (start < end && /\s/.test(value[start])) start++;
    while (end > start && /\s/.test(value[end - 1])) end--;
    if (start >= end || end > value.length || splitPoint(value, start) || splitPoint(value, end)) return null;
    if (!/[^\p{Z}\p{C}]/u.test(value.slice(start, end))) return null;
    const marks = styles(block);
    const selected = marks.slice(start, end);
    return {start, end, text: value.slice(start, end), ...shared(marks, start, end),
        linked: selected.some(mark => mark?.href), marked: selected.some(Boolean)};
}

export function formatBody(block, {start, end}, key, value) {
    const marks = styles(block);
    for (let i = start; i < end; i++) {
        marks[i] = key === 'clear' ? null : {...marks[i], [key]: value || undefined};
    }
    write(block, marks);
}

// A browser edit usually replaces a single interval. Prefer the actual
// caret when repeated words make several equally good differences possible.
function difference(before, after, caret) {
    let start = 0;
    let oldEnd = before.length, newEnd = after.length;
    if (Number.isInteger(caret) && caret >= 0 && caret <= newEnd && oldEnd >= newEnd - caret
        && before.endsWith(after.slice(caret))) {
        oldEnd -= newEnd - caret;
        newEnd = caret;
    }
    while (start < Math.min(oldEnd, newEnd) && before[start] === after[start]) start++;
    while (start < Math.min(oldEnd, newEnd) && before[oldEnd - 1] === after[newEnd - 1]) {
        oldEnd--;
        newEnd--;
    }
    if (splitPoint(before, start) || splitPoint(after, start)) start--;
    if (splitPoint(before, oldEnd) || splitPoint(after, newEnd)) {
        oldEnd++;
        newEnd++;
    }
    return [{start, end: oldEnd, length: newEnd - start}];
}

// When an owner selects a linked phrase and retypes it, the browser
// replaces the selection with the first letter and inserts the rest one
// character at a time. Track that single gesture in the native field.
// A new caret at the same boundary must still type outside the link.
export function bodyTyping(input, block) {
    let pending, replacement;
    function stop() {
        pending = replacement = null;
    }
    for (const name of ['blur', 'pointerdown', 'select']) input.addEventListener(name, stop);
    input.addEventListener('keydown', event => {
        if (event.key.startsWith('Arrow') || ['Home', 'End', 'PageUp', 'PageDown'].includes(event.key)) stop();
    });
    input.addEventListener('beforeinput', event => {
        const {selectionStart: start, selectionEnd: end} = input;
        const from = start !== end ? start : replacement?.end === start ? replacement.start : null;
        stop();
        if (from !== null && event.inputType === 'insertText' && !event.isComposing
            && block.body_marks?.length && input.value === block.body
            // Whole-field replacement can include unchanged links at both
            // ends. Only continue typing within one selected phrase.
            && bodyPhrases(block).some(part => part.start <= from && end <= part.end)) {
            pending = {start: from, end};
        }
    });
    return value => {
        const caret = input.selectionEnd;
        const range = pending;
        stop();
        if (range && caret > range.start
            && block.body.slice(0, range.start) === value.slice(0, range.start)
            && block.body.slice(range.end) === value.slice(caret)) {
            updateBody(block, value, caret, [{...range, length: caret - range.start}]);
            replacement = {start: range.start, end: caret};
        } else {
            updateBody(block, value, caret);
        }
    };
}

// Find & replace supplies all offsets against the same opening snapshot.
export function updateBody(block, value, caret, edits) {
    if (block.body === value) return;
    if (!block.body_marks?.length) {
        block.body = value;
        return;
    }
    const before = styles(block);
    const after = [];
    let cursor = 0;
    for (const {start, end, length} of edits || difference(block.body, value, caret)) {
        after.push(...before.slice(cursor, start));
        const inherited = shared(before, start, end);
        for (let i = 0; i < length; i++) after.push(inherited);
        cursor = end;
    }
    after.push(...before.slice(cursor));
    block.body = value;
    write(block, after);
}
