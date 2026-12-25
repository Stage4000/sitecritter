// Only these pairs are editable here. Keep links, pictures, styles and pricing
// details attached to their original row. The regular inspector owns those.
const heading = {key: 'heading', name: 'Heading', limit: 120};
const body = {key: 'body', name: 'Description', limit: 1000, multi: true};
const descriptions = [heading, body];
export const lists = new Map([
    ['faq', {key: 'entries', limit: 8, columns: [
        {key: 'question', name: 'Question', limit: 160},
        {key: 'answer', name: 'Answer', limit: 1800, multi: true},
    ]}],
    ['facts', {key: 'facts', limit: 6, columns: [
        {key: 'value', name: 'Value', limit: 30},
        {key: 'label', name: 'Label', limit: 60},
    ]}],
    ['cards', {key: 'items', limit: 6, columns: descriptions}],
    ['process', {key: 'steps', limit: 6, columns: descriptions}],
    ['testimonials', {key: 'quotes', limit: 6, columns: [
        {key: 'quote', name: 'Quote', limit: 1000, multi: true},
        {key: 'name', name: 'Attribution', limit: 80},
    ]}],
    ['pricing', {key: 'plans', limit: 6, columns: [
        {...heading, name: 'Name'},
        {key: 'price', name: 'Price', limit: 60},
    ]}],
]);

export function problem(column, value) {
    if (!value.trim()) return 'Enter the ' + column.name.toLowerCase() + '.';
    if (value.length > column.limit) return 'Shorten the ' + column.name.toLowerCase() + ' to ' + column.limit + ' characters.';
    if (/[\u0000-\u0008\u000b\u000c\u000e-\u001f\u007f]/.test(value)) return 'Remove the control characters.';
    return '';
}

// Pasting is explicit. Never read a clipboard, infer a URL, run a formula or
// discard overflow. Validate the entire range before proposing a single edit.
export function readRows(text, spec, start) {
    if (text.length > 32768) return {error: 'Copy just the two columns for this list.'};
    const lines = text.replace(/\r\n?/g, '\n').split('\n');
    if (lines.at(-1) === '') lines.pop();
    if (!text.trim()) return {error: 'Paste two columns first.'};
    const room = spec.limit - start;
    if (lines.length > room) return {error: !room ? 'This list is full. Choose “Starting at row 1” to update it.'
        : 'There is room for ' + room + (room === 1 ? ' row.' : ' rows.') + ' Shorten the list before trying again.'};
    const separator = text.includes('\t') ? '\t' : '|';
    const rows = [];
    for (const [i, line] of lines.entries()) {
        const cells = line.split(separator);
        const prefix = 'Line ' + (i + 1) + ' · ';
        if (cells.length !== 2) return {error: prefix + 'Use two columns on each line.'};
        const row = {};
        for (const [index, column] of spec.columns.entries()) {
            const value = cells[index].trim();
            const error = problem(column, value);
            if (error) return {error: prefix + error};
            row[column.key] = value;
        }
        rows.push(row);
    }
    return {rows};
}
